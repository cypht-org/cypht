<?php

class Test_Uid_Cache {
    use Hm_Uid_Cache;
}

class Hm_Auth_None extends Hm_Auth {
    /**
     * This is the method new auth mechs need to override.
     * @param string $user username
     * @param string $pass password
     * @return bool true if the user is authenticated, false otherwise
     */
    public function check_credentials($user, $pass) {
        return true;
    }

    /*
     * Create a new user
     * @param string $user username
     * @param string $pass password
     * @return bool
     */
    public function create($user, $pass) {
        return true;
    }
}

class Hm_Handler_test_mod extends Hm_Handler_Module {
    public function process() {
        $this->out('test', 'foo');
    }
}

class Hm_Handler_Test extends Hm_Handler_Module {
    public function process() {
        return true;
    }
}

class Hm_Output_Test extends Hm_Output_Module {
    public function output() {
        return '';
    }
}

class Hm_Test_Module_List {
    use Hm_Modules;
}
class Hm_Test_Module_List_Functions {
    use Hm_Modules;
}

class Hm_Test_Server {
    public $state;
    public function disconnect() {
        return true;
    }
}

class Hm_Server_Wrapper {
    use Hm_Server_List;
    static public $connected = true;
    public static function init($user_config, $session) {
        self::initRepo('test', $user_config, $session, self::$server_list);
    }
    public static function service_connect($id, $server, $user, $pass, $cache) {
        self::$server_list[$id]['object'] = new Hm_Test_Server();
        self::$server_list[$id]['connected'] = true;
        return self::$connected;
    }
}

class Hm_Tags_Wrapper {
    use Hm_Repository;

    private static $data = array();

    public static function init($user_config, $session) {
        self::initRepo('tags', $user_config, $session, self::$data);
    }
}

class Hm_Repository_Wrapper {
    use Hm_Repository;

    private static $data = array();

    public static function init($user_config, $session) {
        self::initRepo('test_entities', $user_config, $session, self::$data);
    }
}

if (!defined("IMAP_TEST")) {
    class Hm_IMAP {
        static public $allow_connection = true;
        static public $connect_calls = 0;
        static public $allow_auth = true;
        private $connected = false;
        public $read_only = false;
        public $search_charset = '';
        public $use_cache = true;
        public $selected_mailbox = false;
        public $folder_state = false;
        public function get_state() { if (self::$allow_auth) { return $this->connected ? 'authenticated' : false; } return 'connected'; }
        public function connect() { self::$connect_calls++; if (self::$allow_connection) { $this->connected = true; return true; } return false; }
        public function show_debug() {}
        public function get_mailbox_status() { return null; }
        public function get_mailbox_list($lsub=false, $mailbox='', $keyword='*', $children_capability=true) { return null; }
        public function select_mailbox() { return null; }
        public function get_mailbox_page() { return null; }
        public function mailbox_subscription() { return null; }
        public function is_supported() { return null; }
        public function get_message_sort_order() { return null; }
        public function search() { return null; }
        public function server_support_children_capability() { return true; }
        public function get_threads() { return false; }
        public function search_mailboxes() { return array(); }
        public function get_special_use_mailboxes() { return array(); }
        public function get_message_list($uids, $raw=false, $include_content_body=false, $exclude_auto_bcc=true) { return array(); }
        public function sort_by_fetch() { return null; }
        public function message_action() { return null; }
    }
}

class Searchable_Wrapper {
    use Searchable;

    private static $dataset = [];

    public static function load(array $data): void {
        self::$dataset = $data;
    }

    protected static function getDataset(): array {
        return self::$dataset;
    }
}

class TestableScramAuthenticator extends ScramAuthenticator {
    public function hashAlgorithm(string $scramSpec): string {
        return $this->getHashAlgorithm($scramSpec);
    }
}
