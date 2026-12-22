<?php

/**
 * Conversations on top of the mailbox abstraction
 * @package modules
 * @subpackage imap
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * Finds conversations with the searches every mailbox already offers. It stops
 * when it takes too long, what is missing is only not shown.
 * @subpackage imap/lib
 */
class Hm_Conversations {

    /* messages per conversation in a list and in the message page */
    const LIST_LIMIT = 20;
    const VIEW_LIMIT = 50;

    /* the server does not group the messages of larger folders */
    const MAX_FOLDER_SIZE = 100000;

    /* days before the oldest known message where the rest of a conversation is searched */
    const LIST_DAYS = 90;
    const VIEW_DAYS = 365;

    /* seconds after which no other folder is searched, a folder is not searched when the slowest one so far would go beyond */
    const TIME_LIMIT = 5;

    /* seconds the conversation of a message stays in the cache, for the changes made outside Cypht */
    const CACHE_LIFETIME = 900;

    /* messages kept in the cache for each folder */
    const CACHE_SIZE = 2000;

    /* more requests to fill a page of conversations when the server only gives messages */
    const FILL_ROUNDS = 3;

    /* fields of the other messages of a conversation kept in the cache */
    const CACHE_FIELDS = array('uid', 'folder', 'message_id', 'references', 'in_reply_to', 'thread', 'google_thread_id', 'from', 'to', 'date', 'internal_date', 'attachments');

    /* cache key of the time of the last move, deletion or sent message in Cypht */
    const CACHE_CHANGED = 'conversations_changed';

    private $mailbox;
    private $specials;
    private $time_limit;
    private $deadline;
    private $slowest = 0;
    private $threads = array();
    private $cache;
    private $collapsed = array();
    private $cache_id = '';

    /**
     * @param object $mailbox Hm_Mailbox
     * @param array $specials special folders of the account
     * @param float $time_limit seconds
     */
    public function __construct($mailbox, $specials = array(), $time_limit = self::TIME_LIMIT) {
        $this->mailbox = $mailbox;
        $this->specials = $specials;
        $this->time_limit = $time_limit;
    }

    /**
     * Keep the conversation found for each listed message
     * @param object $cache Hm_Cache
     * @param string $server_id id of the account
     * @return Hm_Conversations
     */
    public function use_cache($cache, $server_id) {
        $this->cache = $cache;
        $this->cache_id = $server_id;
        return $this;
    }

    /**
     * Forget the cached conversations after messages moved, were deleted or sent
     * @param object $cache Hm_Cache
     * @return void
     */
    public static function cache_changed($cache) {
        $cache->set(self::CACHE_CHANGED, microtime(true), self::CACHE_LIFETIME);
    }

    /**
     * Same as Hm_Mailbox::get_messages() with a page of conversations instead of
     * a page of messages, when the server can group the messages of the folder
     * @return array - [total results found, results for a single page]
     */
    public function get_page($folder, $sort, $reverse, $filter, $offset, $limit, $keyword = false, $trusted_senders = array(), $include_preview = false, $active_body_structure = true) {
        $threads = $limit ? $this->get_threads($folder) : false;
        if (!$threads) {
            $page = $limit ? $this->mailbox->get_conversation_page($folder, $sort, $reverse, $filter, $offset, $limit, $keyword, self::LIST_LIMIT) : false;
            $this->collapsed[$folder] = $page !== false;
            if ($page || !$limit) {
                return $page ?: $this->mailbox->get_messages($folder, $sort, $reverse, $filter, $offset, $limit, $keyword, $trusted_senders, $include_preview, $active_body_structure);
            }
            return $this->fill_page($folder, array($sort, $reverse, $filter, $keyword, $trusted_senders, $include_preview, $active_body_structure), $offset, $limit);
        }
        $terms = $keyword ? array(array('TEXT', $keyword)) : array();
        foreach ($trusted_senders ?: array() as $sender) {
            $terms[] = array('FROM', 'NOT '.$sender);
        }
        $uids = $this->mailbox->search($folder, $filter, $terms, $sort, $reverse);
        $oldest_first = !$reverse && in_array($sort, array('ARRIVAL', 'DATE'), true);
        list($total, $uids) = conversation_page_uids($uids, $threads, $offset, $limit, self::LIST_LIMIT, $oldest_first);
        $messages = $uids ? $this->mailbox->get_message_list($folder, $uids, true, $include_preview, $active_body_structure) : array();
        return array($total, array_replace(array_intersect_key(array_flip($uids), $messages), $messages));
    }

    /**
     * Find the rest of the conversations of a message list, in its folder and
     * in the folders holding the other side of the exchange
     * @param string $folder folder of the messages
     * @param array $rows message list rows
     * @param bool $add_rows true to add the messages of the folder to the rows
     * @param array $sort sort field and direction when the page is not the first one
     * @return array
     */
    public function complete($folder, $rows, $add_rows = false, $sort = array()) {
        if (!$rows) {
            return $rows;
        }
        $uids = array_column($rows, 'uid');
        list($related, $missing) = $this->cached_related($folder, $uids, $add_rows && !$this->get_threads($folder));
        if ($missing) {
            $searched = array_values(array_filter($rows, function ($row) use ($missing) {
                return in_array((string) $row['uid'], $missing, true);
            }));
            $found = $this->mailbox->get_conversation_messages($folder, $missing, $uids, false);
            if ($found === false) {
                $all_mail = $this->get_all_mail_folder($rows);
                $found = $this->find_related($folder, $searched, $all_mail ? array($all_mail) : $this->get_main_folders(), false);
            }
            $this->save_related($folder, $searched, $found);
            $related = array_merge($related, $found);
        }
        if ($add_rows && !$this->get_threads($folder)) {
            $first = reset($rows);
            $in_folder = array_filter($related, function ($msg) use ($folder) {
                return $msg['folder'] === $folder;
            });
            $rows = add_conversation_rows($rows, $in_folder, self::LIST_LIMIT, empty($this->collapsed[$folder]) ? $sort : array(), array_diff_key($related, $in_folder));
            $rows = array_map(function ($msg) use ($first) {
                return array_merge($msg, array('server_id' => $first['server_id'], 'server_name' => $first['server_name'], 'folder' => $first['folder']));
            }, $rows);
        }
        $uids = array_flip(array_column($rows, 'uid'));
        return link_conversations($rows, array_filter($related, function ($msg) use ($folder, $uids) {
            return $msg['folder'] !== $folder || !isset($uids[$msg['uid']]);
        }), self::LIST_LIMIT);
    }

    /**
     * Find the messages of the conversation a message belongs to, in every
     * folder except Trash and Junk
     * @param string $folder folder of the message
     * @param string $uid message UID
     * @return array list of messages with a folder key, the ones of the given folder first
     */
    public function get_messages($folder, $uid) {
        $skipped = array_filter(array($this->specials['trash'] ?? '', $this->specials['junk'] ?? ''));
        $messages = $this->mailbox->get_conversation_messages($folder, array($uid));
        if ($messages !== false) {
            $messages = array_filter($messages, function ($msg) use ($folder, $skipped) {
                return $msg['folder'] === $folder || !in_array($msg['folder'], $skipped, true);
            });
            usort($messages, function ($a, $b) use ($folder) {
                return ($b['folder'] === $folder) <=> ($a['folder'] === $folder);
            });
            return $messages;
        }
        $messages = $this->fetch($folder, array($uid), true, false);
        if (!$messages) {
            return array();
        }
        $all_mail = $this->get_all_mail_folder($messages);
        $folders = array_filter(array_merge($this->get_main_folders(), array($all_mail)));
        if (!$all_mail) {
            foreach ($this->mailbox->get_folders() ?: array() as $name => $details) {
                if (empty($details['noselect']) && !in_array($name, $skipped, true)) {
                    $folders[] = $name;
                }
            }
        }
        return array_merge($messages, $this->find_related($folder, $messages, $folders, true));
    }

    private function cache_key($folder) {
        return 'conversations_'.$this->cache_id.'_'.bin2hex($folder);
    }

    /**
     * Get messages until the page has as many conversations as asked. The next
     * page starts after them, the position is kept in the cache.
     * @param array $args sort, reverse, filter, keyword, trusted senders, preview, body structure
     * @return array - [total messages found, messages of the page]
     */
    private function fill_page($folder, $args, $offset, $limit) {
        list($sort, $reverse, $filter, $keyword, $trusted_senders, $include_preview, $active_body_structure) = $args;
        $key = $this->cache_key($folder).'_pages_'.md5(serialize(array_slice($args, 0, 5)).$limit);
        $pages = $this->cache ? $this->cache->get($key, array()) : array();
        if (!is_array($pages) || ($pages['time'] ?? 0) <= (float) ($this->cache ? $this->cache->get(self::CACHE_CHANGED, 0) : 0)) {
            $pages = array();
        }
        $start = $offset ? (int) ($pages['starts'][$offset] ?? $offset) : 0;
        $position = $start;
        $messages = array();
        $total = 0;
        for ($round = 0; $round <= self::FILL_ROUNDS; $round++) {
            $missing = $limit - count(group_conversations($messages));
            if ($missing <= 0 || ($round && $position >= $total)) {
                break;
            }
            list($total, $found) = $this->mailbox->get_messages($folder, $sort, $reverse, $filter, $position, $missing, $keyword, $trusted_senders, $include_preview, $active_body_structure);
            $messages = array_merge($messages, array_values($found));
            $position += $missing;
        }
        if ($this->cache) {
            if (($pages['total'] ?? null) !== $total) {
                $pages = array('total' => $total, 'starts' => array());
            }
            $pages['time'] = microtime(true);
            $pages['starts'][$offset + $limit] = min($position, $total);
            $this->cache->set($key, $pages, self::CACHE_LIFETIME);
        }
        if ($messages && $position >= $total) {
            $total = $offset + count(group_conversations($messages));
        }
        return array($total, $messages);
    }

    private function folder_validity($folder) {
        if ($this->mailbox->server_type() !== 'IMAP' || !$this->mailbox->select_folder($folder)) {
            return '';
        }
        return (string) (($this->mailbox->get_folder_state() ?: array())['uidvalidity'] ?? '');
    }

    /**
     * Messages of the conversations already known for some messages of a folder.
     * The list only shows what does not change in them, the ones of the folder
     * are read again when they can be added to the list.
     * @return array related messages, and the UIDs that are not in the cache
     */
    private function cached_related($folder, $uids, $fresh_folder) {
        $uids = array_map('strval', $uids);
        if (!$this->cache) {
            return array(array(), $uids);
        }
        $entry = $this->cache->get($this->cache_key($folder), array());
        if (!is_array($entry) || ($entry['validity'] ?? null) !== $this->folder_validity($folder)) {
            $entry = array();
        }
        $oldest = max((float) $this->cache->get(self::CACHE_CHANGED, 0), microtime(true) - self::CACHE_LIFETIME);
        $listed = array_flip($uids);
        $related = array();
        $reread = array();
        $missing = array();
        foreach ($uids as $uid) {
            $known = $entry['uids'][$uid] ?? null;
            if (!$known || $known['time'] <= $oldest || array_diff_key(array_flip($known['related']), $entry['messages'])) {
                $missing[] = $uid;
                continue;
            }
            foreach ($known['related'] as $id) {
                $msg = $entry['messages'][$id];
                $other = (string) $msg['uid'];
                if ($msg['folder'] === $folder && isset($listed[$other])) {
                    continue;
                }
                if ($msg['folder'] === $folder && $fresh_folder) {
                    $reread[$other] = $other;
                    continue;
                }
                $related[$id] = $msg;
            }
        }
        $related = array_merge(array_values($related), $this->fetch($folder, array_values($reread), false));
        return array($related, $missing);
    }

    private function save_related($folder, $rows, $found) {
        if (!$this->cache) {
            return;
        }
        $entry = $this->cache->get($this->cache_key($folder), array());
        $validity = $this->folder_validity($folder);
        if (!is_array($entry) || ($entry['validity'] ?? null) !== $validity) {
            $entry = array('validity' => $validity, 'uids' => array(), 'messages' => array());
        }
        $now = microtime(true);
        $rows = array_map(function ($row) use ($folder) {
            return array_merge($row, array('folder' => $folder, 'listed' => true));
        }, $rows);
        foreach (group_conversations(array_merge($rows, $found)) as $group) {
            foreach ($group as $key => $msg) {
                if (empty($msg['listed'])) {
                    continue;
                }
                $related = array();
                foreach (array_diff_key($group, array($key => true)) as $other) {
                    $id = $other['folder'].' '.$other['uid'];
                    $entry['messages'][$id] = array_intersect_key($other, array_flip(self::CACHE_FIELDS));
                    $related[] = $id;
                }
                $entry['uids'][(string) $msg['uid']] = array('time' => $now, 'related' => $related);
            }
        }
        $oldest = $now - self::CACHE_LIFETIME;
        $entry['uids'] = array_filter($entry['uids'], function ($known) use ($oldest) {
            return $known['time'] > $oldest;
        });
        uasort($entry['uids'], function ($a, $b) {
            return $b['time'] <=> $a['time'];
        });
        $entry['uids'] = array_slice($entry['uids'], 0, self::CACHE_SIZE, true);
        $entry['messages'] = array_intersect_key($entry['messages'], array_flip(array_merge(array(), ...array_column($entry['uids'], 'related'))));
        $this->cache->set($this->cache_key($folder), $entry, self::CACHE_LIFETIME);
    }

    private function get_threads($folder) {
        if (!array_key_exists($folder, $this->threads)) {
            $this->threads[$folder] = $this->mailbox->get_threads($folder, self::MAX_FOLDER_SIZE);
        }
        return $this->threads[$folder];
    }

    private function get_thread_members($threads, $uids, $limit) {
        $lookup = array_flip($uids);
        $members = array();
        foreach ($threads as $thread) {
            $thread = array_flip($thread);
            if ($listed = count(array_intersect_key($thread, $lookup))) {
                $others = array_keys(array_diff_key($thread, $lookup));
                rsort($others);
                $members = array_merge($members, array_slice($others, 0, max(1, $limit + 1 - $listed)));
            }
        }
        return $members;
    }

    private function find_related($folder, $messages, $folders, $view) {
        $this->deadline = microtime(true) + $this->time_limit;
        $limit = $view ? self::VIEW_LIMIT : self::LIST_LIMIT;
        $folders = array_diff(array_unique($folders), array($folder));
        $known = array($folder => array_column($messages, 'uid'));
        $related = array();
        $threads = $this->get_threads($folder);
        if ($threads === false) {
            array_unshift($folders, $folder);
        }
        else {
            $related = $this->fetch($folder, $this->get_thread_members($threads, $known[$folder], $limit), $view);
        }
        $times = array_filter(array_map('conversation_time', $messages)) ?: array(time());
        $since = date('j-M-Y', max(0, min($times) - ($view ? self::VIEW_DAYS : self::LIST_DAYS) * 86400));
        $gmail_threads = array_filter(array_unique(array_column($messages, 'google_thread_id')), 'ctype_digit');
        if ($gmail_threads) {
            $terms = array_map(function ($id) { return array('X-GM-THRID', $id); }, $gmail_threads);
            return array_merge($related, $this->search($folders, $terms, $since, $known, $limit, $view));
        }
        $messages = array_merge($messages, $related);
        $found = $this->search($folders, message_ids_search_terms(conversation_search_ids($messages, $view ? 20 : 4)), $since, $known, $limit, $view);
        $related = array_merge($related, $found);
        if (!$view) {
            return $related;
        }

        $parents = array_merge(array(), ...array_map('conversation_row_ids', $found));
        $parents = array_diff($parents, array_column($found, 'message_id'), ...array_map('conversation_row_ids', $messages));
        if ($parents) {
            foreach ($related as $msg) {
                $known[$msg['folder']][] = $msg['uid'];
            }
            if ($threads !== false) {
                $folders[] = $folder;
            }
            $related = array_merge($related, $this->search($folders, message_ids_search_terms($parents), $since, $known, $limit, $view));
        }
        return $related;
    }

    private function search($folders, $alternatives, $since, $known, $limit, $include_preview) {
        $messages = array();
        foreach ($alternatives ? $folders : array() as $name) {
            $start = microtime(true);
            if ($start + $this->slowest > $this->deadline) {
                break;
            }
            $uids = array_diff($this->mailbox->search($name, 'ALL', array(array('OR', $alternatives), array('SINCE', $since))) ?: array(), $known[$name] ?? array());
            rsort($uids);
            $messages = array_merge($messages, $this->fetch($name, array_slice($uids, 0, 10 * $limit), $include_preview));
            $this->slowest = max($this->slowest, microtime(true) - $start);
        }
        return $messages;
    }

    private function fetch($folder, $uids, $include_preview, $exclude_auto_bcc = true) {
        $messages = $uids ? $this->mailbox->get_message_list($folder, $uids, $exclude_auto_bcc, $include_preview) : array();
        return array_map(function ($msg) use ($folder) {
            return array_merge($msg, array('folder' => $folder));
        }, array_values($messages));
    }

    private function get_main_folders() {
        $exposed = $this->mailbox->get_special_use_mailboxes() ?: array();
        $folders = array('INBOX');
        foreach (array('sent', 'archive') as $type) {
            $folders[] = ($this->specials[$type] ?? '') ?: ($exposed[$type] ?? '');
        }
        return array_filter($folders);
    }

    private function get_all_mail_folder($messages) {
        if (!array_filter(array_column($messages, 'google_thread_id'))) {
            return '';
        }
        return $this->mailbox->get_special_use_mailboxes()['all'] ?? '';
    }
}
