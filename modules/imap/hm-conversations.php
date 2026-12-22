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

    private $mailbox;
    private $specials;
    private $time_limit;
    private $deadline;
    private $slowest = 0;
    private $threads = array();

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
     * Same as Hm_Mailbox::get_messages() with a page of conversations instead of
     * a page of messages, when the server can group the messages of the folder
     * @return array - [total results found, results for a single page]
     */
    public function get_page($folder, $sort, $reverse, $filter, $offset, $limit, $keyword = false, $trusted_senders = array(), $include_preview = false, $active_body_structure = true) {
        $threads = $limit ? $this->get_threads($folder) : false;
        if (!$threads) {
            return $this->mailbox->get_messages($folder, $sort, $reverse, $filter, $offset, $limit, $keyword, $trusted_senders, $include_preview, $active_body_structure);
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
        $related = $this->mailbox->get_conversation_messages($folder, $uids, $uids);
        if ($related === false) {
            $all_mail = $this->get_all_mail_folder($rows);
            $related = $this->find_related($folder, $rows, $all_mail ? array($all_mail) : $this->get_main_folders(), false);
        }
        if ($add_rows && !$this->get_threads($folder)) {
            $first = reset($rows);
            $rows = add_conversation_rows($rows, array_filter($related, function ($msg) use ($folder) {
                return $msg['folder'] === $folder;
            }), self::LIST_LIMIT, $sort);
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
