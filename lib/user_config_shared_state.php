<?php

class Hm_Shared_State_Reauthentication_Required extends RuntimeException {}

/**
 * Encrypted, revisioned user state shared by authenticated sessions.
 */
class Hm_User_Config_Shared_State {
    private $store;
    private $username;
    private $key;
    private $generation;
    private $salt;
    private $wrapped;
    private $baseline;
    private $session_key;
    private $session_timeout = 0;

    /**
     * Create a shared-state manager for one account.
     * @param Hm_User_Config_Shared_Store $store backing store
     * @param string $username account name
     * @return void
     */
    public function __construct(Hm_User_Config_Shared_Store $store, $username) {
        $this->store = $store;
        $this->username = $username;
    }

    /**
     * Derive a password-based key for wrapping the shared-state key.
     * @param string $password account password
     * @param string $salt random derivation salt
     * @return string binary derived key
     */
    private static function derive_key($password, $salt) {
        return hash_pbkdf2('sha256', $password, $salt, 600000, 32, true);
    }

    /**
     * Encrypt the shared-state key using a key derived from the password.
     * @param string $key binary shared-state key
     * @param string $password account password
     * @return array salt and encrypted key
     * @throws Exception if secure random salt generation fails
     */
    private static function wrap_key($key, $password) {
        $salt = random_bytes(16);
        return [
            'salt' => base64_encode($salt),
            'wrapped' => Hm_Crypt::ciphertext($key, self::derive_key($password, $salt)),
        ];
    }

    /**
     * Decrypt the shared-state key from a stored record.
     * @param array $record encrypted shared-state record
     * @param string $password account password
     * @return string|false binary shared-state key, or false if decryption fails
     */
    private static function unwrap_key($record, $password) {
        $salt = base64_decode($record['salt'], true);
        if (! $salt) {
            return false;
        }
        return Hm_Crypt::plaintext($record['wrapped'], self::derive_key($password, $salt));
    }

    /**
     * Decode and validate the outer encrypted shared-state record.
     * @param string $payload serialized record payload
     * @return array validated record
     * @throws RuntimeException if the payload is malformed or has an unsupported structure
     */
    private static function decode_record($payload) {
        $record = json_decode($payload, true);
        if (!is_array($record) || !is_string($record['generation'] ?? null) ||
            !is_string($record['salt'] ?? null) ||
            !is_string($record['wrapped'] ?? null) ||
            !is_string($record['data'] ?? null) ||
            (isset($record['sessions']) && !is_array($record['sessions']))) {
            throw new RuntimeException('Invalid encrypted shared state');
        }
        $record['sessions'] = $record['sessions'] ?? [];
        foreach ($record['sessions'] as $session_id => $expires_at) {
            // Guard against malformed or tampered session entries.
            if (!is_string($session_id) || !preg_match('/^[a-f0-9]{64}$/D', $session_id) ||
                !is_int($expires_at) || $expires_at < 0) {
                throw new RuntimeException('Invalid shared-state session lease');
            }
        }
        
        return $record;
    }

    /**
     * Hash a session identifier before storing it in the shared-state record.
     * @param string|null $session_id session identifier
     * @return string|null hashed session identifier, or null when lease tracking is disabled
     * @throws InvalidArgumentException if the session identifier is empty
     */
    private static function session_key($session_id) {
        if ($session_id === null) {
            return null;
        }
        if (!is_string($session_id) || $session_id === '') {
            throw new InvalidArgumentException('A session identifier is required');
        }
        return hash('sha256', $session_id);
    }

    /**
     * Remove leases that have passed their configured session timeout.
     * @param array $sessions session lease map
     * @return array active session leases
     */
    private static function active_sessions(array $sessions) {
        $now = time();
        return array_filter($sessions, static function ($expires_at) use ($now) {
            return $expires_at === 0 || $expires_at > $now;
        });
    }

    /**
     * Calculate a session lease expiry.
     * @param int $timeout idle timeout in seconds, or zero for no timeout
     * @return int expiry timestamp, or zero for no timeout
     * @throws InvalidArgumentException if the timeout is negative or not an integer
     */
    private static function session_expiry($timeout) {
        if (!is_int($timeout) || $timeout < 0) {
            throw new InvalidArgumentException('The session timeout must be a nonnegative integer');
        }
        return $timeout === 0 ? 0 : time() + $timeout;
    }

    /**
     * Serialize and encrypt shared-state data.
     * @param array $data shared-state settings and dirty descriptions
     * @param string $key binary shared-state key
     * @return string encrypted data
     * @throws RuntimeException if the data cannot be encoded
     */
    private static function encode_data($data, $key) {
        $encoded = Hm_Transform::stringify($data);
        if (!is_string($encoded)) {
            throw new RuntimeException('Unable to encode shared-state data');
        }
        return Hm_Crypt::ciphertext($encoded, $key);
    }

    /**
     * Decrypt and validate shared-state data.
     * @param array $record encrypted shared-state record
     * @param string $key binary shared-state key
     * @return array settings and dirty descriptions
     * @throws RuntimeException if the data cannot be decrypted or validated
     */
    private static function decode_data($record, $key) {
        $data = Hm_Transform::unstringify(Hm_Crypt::plaintext($record['data'], $key));
        if (!is_array($data) || !is_array($data['config'] ?? null) ||
            !is_array($data['changed_settings'] ?? null)) {
            throw new RuntimeException('Unable to decrypt the shared state');
        }
        return $data;
    }

    /**
     * Serialize an encrypted shared-state record.
     * @param array $record shared-state record
     * @return string serialized record
     * @throws JsonException if the record cannot be encoded
     */
    private static function encode_record($record) {
        return json_encode($record, JSON_THROW_ON_ERROR);
    }

    /**
     * Open existing shared state, or replace inaccessible state with loaded permanent settings.
     * @param string $password account password
     * @param array $permanent successfully loaded permanent settings
     * @param string|null $session_id active session identifier, or null to disable lease tracking
     * @param int $session_timeout idle timeout in seconds, or zero for no timeout
     * @return array settings and dirty descriptions
     * @throws Exception if shared state cannot be read, initialized, serialized, or lease arguments are invalid
     */
    public function open($password, array $permanent, $session_id = null, $session_timeout = 0) {
        $session_key = self::session_key($session_id);
        $session_expiry = $session_key === null ? null : self::session_expiry($session_timeout);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            $record = $stored ? self::decode_record($stored['payload']) : null;
            if ($record) {
                $key = self::unwrap_key($record, $password);

                if ($key) {
                    $data = self::decode_data($record, $key);
                    if ($session_key === null) {
                        $this->key = $key;
                        $this->generation = $record['generation'];
                        $this->salt = $record['salt'];
                        $this->wrapped = $record['wrapped'];
                        $this->baseline = $data;
                        return $data;
                    }

                    $sessions = self::active_sessions($record['sessions']);
                    if ($sessions) {
                        $sessions[$session_key] = $session_expiry;
                        $record['sessions'] = $sessions;

                        if ($this->store->compare_and_swap(
                            $this->username,
                            $stored['revision'],
                            self::encode_record($record)
                        )) {
                            $this->key = $key;
                            $this->generation = $record['generation'];
                            $this->salt = $record['salt'];
                            $this->wrapped = $record['wrapped'];
                            $this->baseline = $data;
                            $this->session_key = $session_key;
                            $this->session_timeout = $session_timeout;
                            return $data;
                        }
                        continue;
                    }
                }
            }

            $key = random_bytes(32);
            $data = ['config' => $permanent, 'changed_settings' => []];
            $record = array_merge([
                'generation' => bin2hex(random_bytes(16)),
                'data' => self::encode_data($data, $key),
                'sessions' => $session_key === null ? [] : [$session_key => $session_expiry],
            ], self::wrap_key($key, $password));
            
            if ($this->store->compare_and_swap($this->username, $stored['revision'] ?? null, self::encode_record($record))) {
                $this->key = $key;
                $this->generation = $record['generation'];
                $this->salt = $record['salt'];
                $this->wrapped = $record['wrapped'];
                $this->baseline = $data;
                $this->session_key = $session_key;
                $this->session_timeout = $session_key === null ? 0 : $session_timeout;
                return $data;
            }
        }
        throw new RuntimeException('Shared-state initialization conflicted repeatedly');
    }

    /**
     * Return credentials needed to resume this shared-state generation.
     * @return array Base64 shared-state key and generation identifier
     * @throws LogicException if shared state has not been opened
     */
    public function credentials() {
        if (!is_string($this->key) || !is_string($this->generation)) {
            throw new LogicException('Shared state has not been opened');
        }
        return [
            'key' => base64_encode($this->key),
            'generation' => $this->generation,
            'salt' => $this->salt,
            'wrapped' => $this->wrapped,
        ];
    }

    /**
     * Set the caller's local baseline after a save that preserves local values.
     * @param array $data local settings and dirty descriptions
     * @return void
     * @throws LogicException if shared state has not been opened
     */
    public function rebase_local(array $data) {
        if ($this->baseline === null) {
            throw new LogicException('Shared state has not been opened');
        }
        $this->baseline = $data;
    }

    /**
     * Resume a shared state using credentials stored in an authenticated session.
     * @param array $credentials shared-state key and generation credentials
     * @param string|null $session_id active session identifier, or null to disable lease tracking
     * @param int $session_timeout idle timeout in seconds, or zero for no timeout
     * @return array settings and dirty descriptions
     * @throws Exception if credentials, session lease, or stored state are invalid or belong to another generation
     */
    public function resume(array $credentials, $session_id = null, $session_timeout = 0, array $local = []) {
        $key = base64_decode($credentials['key'] ?? '', true);
        $generation = $credentials['generation'] ?? null;

        if (!is_string($key) || strlen($key) !== 32 || !is_string($generation)) {
            throw new RuntimeException('Invalid shared-state session credentials');
        }

        $session_key = self::session_key($session_id);
        $session_expiry = $session_key === null ? null : self::session_expiry($session_timeout);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                $salt = $credentials['salt'] ?? null;
                $wrapped = $credentials['wrapped'] ?? null;
                if (!is_string($salt) || !is_string($wrapped)) {
                    throw new Hm_Shared_State_Reauthentication_Required('The shared state expired; sign in again');
                }
                $record = [
                    'generation' => $generation,
                    'salt' => $salt,
                    'wrapped' => $wrapped,
                    'data' => self::encode_data($local, $key),
                    'sessions' => $session_key === null ? [] : [$session_key => $session_expiry],
                ];
                if ($this->store->compare_and_swap(
                    $this->username,
                    null,
                    self::encode_record($record)
                )) {
                    $this->key = $key;
                    $this->generation = $generation;
                    $this->salt = $salt;
                    $this->wrapped = $wrapped;
                    $this->baseline = $local;
                    $this->session_key = $session_key;
                    $this->session_timeout = $session_key === null ? 0 : $session_timeout;
                    return $local;
                }
                continue;
            }
            $record = self::decode_record($stored['payload']);
            if (!hash_equals($record['generation'], $generation)) {
                throw new Hm_Shared_State_Reauthentication_Required('The shared state was replaced; sign in again');
            }
            $data = self::decode_data($record, $key);
            if ($session_key !== null) {
                $sessions = self::active_sessions($record['sessions']);
                if (!array_key_exists($session_key, $sessions)) {
                    if (!$sessions) {
                        if (!$this->store->delete_if_revision($this->username, $stored['revision'])) {
                            continue;
                        }
                    } elseif ($sessions !== $record['sessions']) {
                        $record['sessions'] = $sessions;
                        if (!$this->store->compare_and_swap(
                            $this->username,
                            $stored['revision'],
                            self::encode_record($record)
                        )) {
                            continue;
                        }
                    }
                    throw new Hm_Shared_State_Reauthentication_Required('The session expired; sign in again');
                }

                $sessions[$session_key] = $session_expiry;
                $record['sessions'] = $sessions;
                if (!$this->store->compare_and_swap(
                    $this->username,
                    $stored['revision'],
                    self::encode_record($record)
                )) {
                    continue;
                }
            }

            $this->key = $key;
            $this->generation = $generation;
            $this->salt = $record['salt'];
            $this->wrapped = $record['wrapped'];
            $this->baseline = $data;
            $this->session_key = $session_key;
            $this->session_timeout = $session_key === null ? 0 : $session_timeout;
            
            return $data;
        }
        throw new RuntimeException('Shared-state session update conflicted repeatedly');
    }

    /**
     * Rejoin a shared state, merging local changes made while detached.
     * @param array $credentials shared-state key and generation credentials
     * @param array $baseline last shared snapshot known to the session
     * @param array $local current session settings
     * @param string|null $session_id active session identifier
     * @param int $session_timeout idle timeout in seconds
     * @return array merged settings and dirty descriptions
     * @throws Exception if credentials or shared state are invalid
     */
    public function join(
        array $credentials,
        array $baseline,
        array $local,
        $session_id = null,
        $session_timeout = 0
    ) {
        $key = base64_decode($credentials['key'] ?? '', true);
        $generation = $credentials['generation'] ?? null;

        if (!is_string($key) || strlen($key) !== 32 || !is_string($generation)) {
            throw new RuntimeException('Invalid shared-state session credentials');
        }

        $session_key = self::session_key($session_id);
        $session_expiry = $session_key === null ? null : self::session_expiry($session_timeout);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                $salt = $credentials['salt'] ?? null;
                $wrapped = $credentials['wrapped'] ?? null;
                if (!is_string($salt) || !is_string($wrapped)) {
                    throw new Hm_Shared_State_Reauthentication_Required('The shared state expired; sign in again');
                }

                $record = [
                    'generation' => $generation,
                    'salt' => $salt,
                    'wrapped' => $wrapped,
                    'data' => self::encode_data($local, $key),
                    'sessions' => $session_key === null ? [] : [$session_key => $session_expiry],
                ];
                if (!$this->store->compare_and_swap(
                    $this->username,
                    null,
                    self::encode_record($record)
                )) {
                    continue;
                }
                $merged = $local;
                $salt = $credentials['salt'];
                $wrapped = $credentials['wrapped'];
            } else {
                $record = self::decode_record($stored['payload']);

                if (!hash_equals($record['generation'], $generation)) {
                    throw new Hm_Shared_State_Reauthentication_Required(
                        'The shared state was replaced; sign in again'
                    );
                }

                $latest = self::decode_data($record, $key);
                $merged = [
                    'config' => self::merge(
                        $baseline['config'] ?? [],
                        $local['config'],
                        $latest['config']
                    ),
                    'changed_settings' => self::merge_changes(
                        $baseline['changed_settings'] ?? [],
                        $local['changed_settings'],
                        $latest['changed_settings']
                    ),
                ];
                $record['data'] = self::encode_data($merged, $key);
                $sessions = self::active_sessions($record['sessions']);

                if ($session_key !== null) {
                    $sessions[$session_key] = $session_expiry;
                }

                $record['sessions'] = $sessions;
                if (!$this->store->compare_and_swap(
                    $this->username,
                    $stored['revision'],
                    self::encode_record($record)
                )) {
                    continue;
                }
                $salt = $record['salt'];
                $wrapped = $record['wrapped'];
            }
            $this->key = $key;
            $this->generation = $generation;
            $this->salt = $salt;
            $this->wrapped = $wrapped;
            $this->baseline = $merged;
            $this->session_key = $session_key;
            $this->session_timeout = $session_key === null ? 0 : $session_timeout;

            return $merged;
        }
        throw new RuntimeException('Shared-state join conflicted repeatedly');
    }

    /**
     * Release a session's lease and delete the draft when the last lease ends.
     * @param string $session_id session identifier
     * @return void
     * @throws Exception if shared state cannot be updated or deleted
     */
    public function release_session($session_id) {
        $session_key = self::session_key($session_id);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                return;
            }
            $record = self::decode_record($stored['payload']);
            if (!hash_equals($record['generation'], $this->generation)) {
                return;
            }
            $sessions = self::active_sessions($record['sessions']);
            unset($sessions[$session_key]);
            if (!$sessions) {
                if ($this->store->delete_if_revision($this->username, $stored['revision'])) {
                    return;
                }
                continue;
            }
            $record['sessions'] = $sessions;
            if ($this->store->compare_and_swap(
                $this->username,
                $stored['revision'],
                self::encode_record($record)
            )) {
                return;
            }
        }
        throw new RuntimeException('Shared-state session release conflicted repeatedly');
    }

    /**
     * Disable synchronization, retaining shared data until active sessions detach.
     * @param array $data local settings and dirty descriptions
     * @return array merged data
     * @throws Exception if the shared state cannot be updated
     */
    public function disable(array $data) {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                return $data;
            }
            $record = self::decode_record($stored['payload']);
            if (!hash_equals($record['generation'], $this->generation)) {
                return $data;
            }
            $latest = self::decode_data($record, $this->key);
            $merged = [
                'config' => self::merge($this->baseline['config'], $data['config'], $latest['config']),
                'changed_settings' => self::merge_changes(
                    $this->baseline['changed_settings'],
                    $data['changed_settings'],
                    $latest['changed_settings']
                ),
            ];
            $merged['config']['shared_sessions_setting'] = false;
            $sessions = self::active_sessions($record['sessions']);
            unset($sessions[$this->session_key]);
            if (!$sessions) {
                if ($this->store->delete_if_revision($this->username, $stored['revision'])) {
                    $this->baseline = $merged;
                    return $merged;
                }
                continue;
            }
            $record['data'] = self::encode_data($merged, $this->key);
            $record['sessions'] = $sessions;
            if ($this->store->compare_and_swap(
                $this->username,
                $stored['revision'],
                self::encode_record($record)
            )) {
                $this->baseline = $merged;
                return $merged;
            }
        }
        throw new RuntimeException('Shared-state disable conflicted repeatedly');
    }

    /**
     * Merge local edits against a baseline and the latest shared settings.
     * @param mixed $base prior local value
     * @param mixed $local current local value
     * @param mixed $latest latest shared value
     * @return mixed merged value
     */
    private static function merge($base, $local, $latest) {
        if ($local === $base) {
            return $latest;
        }
        if (is_array($base) && is_array($local) && is_array($latest) &&
            ($base === [] || !array_is_list($base)) &&
            ($local === [] || !array_is_list($local)) &&
            ($latest === [] || !array_is_list($latest))) {
            $result = $latest;
            foreach (array_unique(array_merge(array_keys($base), array_keys($local))) as $key) {
                $in_base = array_key_exists($key, $base);
                $in_local = array_key_exists($key, $local);
                $in_latest = array_key_exists($key, $latest);
                if ($in_base && $in_local && $local[$key] === $base[$key]) {
                    continue;
                }
                if (!$in_local) {
                    unset($result[$key]);
                } elseif (!$in_base) {
                    $result[$key] = $in_latest && is_array($local[$key]) && is_array($latest[$key])
                        ? self::merge([], $local[$key], $latest[$key])
                        : $local[$key];
                } elseif (!$in_latest) {
                    $result[$key] = $local[$key];
                } else {
                    $result[$key] = self::merge($base[$key], $local[$key], $latest[$key]);
                }
            }
            return $result;
        }
        return $local;
    }

    /**
     * Merge dirty-setting descriptions without dropping concurrent additions.
     * @param array $base prior descriptions
     * @param array $local current local descriptions
     * @param array $latest latest shared descriptions
     * @return array merged descriptions
     */
    private static function merge_changes($base, $local, $latest) {
        if ($local === $base) {
            return $latest;
        }
        if (array_slice($local, 0, count($base)) === $base) {
            return array_merge($latest, array_slice($local, count($base)));
        }
        if ($local === [] && array_slice($latest, 0, count($base)) === $base) {
            return array_slice($latest, count($base));
        }
        return $local;
    }

    /**
     * Merge local data with the latest shared state and persist it.
     * @param array $data local settings and dirty descriptions
     * @return array resulting shared settings and dirty descriptions
     * @throws Exception if shared state is unopened, missing, invalid, or repeatedly conflicts
     */
    public function update(array $data) {
        if ($this->baseline === null) {
            throw new LogicException('Shared state has not been opened');
        }
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                throw new RuntimeException('The shared state is missing');
            }
            $record = self::decode_record($stored['payload']);
            if (!hash_equals($record['generation'], $this->generation)) {
                throw new Hm_Shared_State_Reauthentication_Required('The shared state was replaced; sign in again');
            }
            $latest = self::decode_data($record, $this->key);
            $original_sessions = $record['sessions'];
            if ($this->session_key !== null) {
                $sessions = self::active_sessions($record['sessions']);
                $sessions[$this->session_key] = self::session_expiry($this->session_timeout);
                $record['sessions'] = $sessions;
            }
            $merged = [
                'config' => self::merge($this->baseline['config'], $data['config'], $latest['config']),
                'changed_settings' => self::merge_changes(
                    $this->baseline['changed_settings'],
                    $data['changed_settings'],
                    $latest['changed_settings']
                ),
            ];
            if ($merged === $latest) {
                if ($record['sessions'] !== $original_sessions &&
                    !$this->store->compare_and_swap(
                        $this->username,
                        $stored['revision'],
                        self::encode_record($record)
                    )) {
                    continue;
                }
                $this->baseline = $data;
                return $latest;
            }
            $record['data'] = self::encode_data($merged, $this->key);
            if ($this->store->compare_and_swap($this->username, $stored['revision'], self::encode_record($record))) {
                $this->baseline = $data;
                return $merged;
            }
        }
        throw new RuntimeException('Shared-state update conflicted repeatedly');
    }

    /**
     * Re-encrypt the shared-state key using a new account password.
     * @param string $password new account password
     * @return void
     * @throws Exception if shared state is missing, invalid, or repeatedly conflicts
     */
    public function change_password($password) {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $stored = $this->store->read($this->username);
            if ($stored === null) {
                throw new RuntimeException('The shared state is missing');
            }
            $record = self::decode_record($stored['payload']);
            if (!hash_equals($record['generation'], $this->generation)) {
                throw new Hm_Shared_State_Reauthentication_Required('The shared state was replaced; sign in again');
            }
            $record = array_merge($record, self::wrap_key($this->key, $password));
            if ($this->store->compare_and_swap($this->username, $stored['revision'], self::encode_record($record))) {
                return;
            }
        }
        throw new RuntimeException('Shared-state password change conflicted repeatedly');
    }

    /**
     * Save the latest merged snapshot and clear only the changes included in it.
     * @param array $data local settings and dirty descriptions
     * @param callable $save_permanently callback that persists the merged settings
     * @return array resulting settings and dirty descriptions
     * @throws Throwable if synchronization or permanent saving fails
     */
    public function save(array $data, callable $save_permanently) {
        $baseline = $this->baseline;
        try {
            return $this->store->synchronized($this->username, function () use ($data, $save_permanently) {
                $snapshot = $this->update($data);
                $this->baseline = $snapshot;
                $save_permanently($snapshot['config']);
                $snapshot['changed_settings'] = [];
                return $this->update($snapshot);
            });
        } catch (Throwable $exception) {
            $this->baseline = $baseline;
            throw $exception;
        }
    }
}
