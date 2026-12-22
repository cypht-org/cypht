<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_Conversation_Search extends TestCase {

    private $specials = array('sent' => 'Sent', 'trash' => 'Trash', 'junk' => 'Spam');

    public function setUp(): void {
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/imap/functions.php';
        require_once APP_PATH.'modules/imap/hm-conversations.php';
    }

    private function message($uid, $id, $references = '', $extra = array()) {
        return array_merge(array(
            'uid' => $uid,
            'message_id' => '<'.$id.'@x.com>',
            'references' => implode(' ', array_map(function ($name) { return '<'.$name.'@x.com>'; }, array_filter(explode(' ', $references)))),
            'in_reply_to' => '',
            'date' => date('r', 1765000000 + $uid * 60),
            'internal_date' => date('r', 1765000000 + $uid * 60),
            'server_id' => 'srv1',
            'server_name' => 'Work',
        ), $extra);
    }

    private function mailbox($folders, $threads = false, $exposed = array()) {
        return new class($folders, $threads, $exposed) {
            public $searches = array();
            public $fetched = array();
            public $page = array();
            public $pages = array();
            public $delay = 0;
            public $validity = '1';
            public $conversation_page = false;
            private $folders;
            private $threads;
            private $exposed;
            public function __construct($folders, $threads, $exposed) {
                $this->folders = $folders;
                $this->threads = $threads;
                $this->exposed = $exposed;
            }
            public function get_threads($folder, $max_size) {
                return $this->threads;
            }
            public function get_conversation_messages($folder, $uids, $skip = array()) {
                return false;
            }
            public function get_special_use_mailboxes() {
                return $this->exposed;
            }
            public function get_folders() {
                return array_map(function ($messages) { return array('noselect' => $messages === null); }, $this->folders);
            }
            public function get_messages(...$args) {
                $this->page = $args;
                $this->pages[] = array($args[4], $args[5]);
                return array(count($this->folders[$args[0]]), $this->get_message_list($args[0], array_slice(array_column($this->folders[$args[0]], 'uid'), $args[4], $args[5])));
            }
            public function get_conversation_page(...$args) {
                $this->page = $args;
                return $this->conversation_page;
            }
            public function server_type() {
                return 'IMAP';
            }
            public function select_folder($folder) {
                return isset($this->folders[$folder]);
            }
            public function get_folder_state() {
                return array('uidvalidity' => $this->validity);
            }
            public function get_message_list($folder, $uids) {
                $this->fetched[] = array($folder, array_values($uids));
                return array_filter(array_column($this->folders[$folder], null, 'uid'), function ($uid) use ($uids) { return in_array($uid, $uids); }, ARRAY_FILTER_USE_KEY);
            }
            public function search($folder, $target, $terms, $sort = null, $reverse = null) {
                $this->searches[] = array($folder, $target, $terms, $sort, $reverse);
                usleep($this->delay);
                if ($sort) {
                    return array_column($this->folders[$folder], 'uid');
                }
                $values = array();
                foreach ($terms[0][1] as $term) {
                    $values[$term[0]][] = $term[1];
                }
                return array_column(array_filter($this->folders[$folder], function ($msg) use ($values) {
                    return array_intersect($values['HEADER REFERENCES'] ?? array(), explode(' ', $msg['message_id'].' '.$msg['references'])) ||
                        in_array($msg['google_thread_id'] ?? '', $values['X-GM-THRID'] ?? array(), true);
                }), 'uid');
            }
        };
    }

    private function cache() {
        return new class {
            public $data = array();
            public function get($key, $default = false) {
                return $this->data[$key] ?? $default;
            }
            public function set($key, $val, $lifetime = 600) {
                $this->data[$key] = $val;
                return true;
            }
        };
    }

    private function names($messages) {
        return array_map(function ($msg) { return $msg['folder'].' '.$msg['uid']; }, array_values($messages));
    }

    private function in_folder($messages, $folder) {
        return array_map(function ($msg) use ($folder) { return $msg + array('folder' => bin2hex($folder)); }, $messages);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_page_of_conversations() {
        $mailbox = $this->mailbox(array('INBOX' => array_map(function ($uid) { return $this->message($uid, 'm'.$uid); }, array(9, 8, 7, 1))), array(array(1, 9)));
        list($total, $messages) = (new Hm_Conversations($mailbox))->get_page('INBOX', 'ARRIVAL', true, 'UNSEEN', 0, 2, 'plan', array('bob@x.com'), true);
        $this->assertSame(3, $total);
        $this->assertSame(array(9, 1, 8), array_column($messages, 'uid'));
        $this->assertSame(array(array('INBOX', 'UNSEEN', array(array('TEXT', 'plan'), array('FROM', 'NOT bob@x.com')), 'ARRIVAL', true)), $mailbox->searches);
        $this->assertSame(array(), $mailbox->page);
        $this->assertSame(array(3, array()), (new Hm_Conversations($mailbox))->get_page('INBOX', 'ARRIVAL', true, 'ALL', 10, 2));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_page_of_messages_when_the_server_does_not_group_them() {
        $mailbox = $this->mailbox(array('INBOX' => array($this->message(9, 'm9'), $this->message(8, 'm8'), $this->message(7, 'm7'))));
        list($total, $messages) = (new Hm_Conversations($mailbox))->get_page('INBOX', 'ARRIVAL', true, 'ALL', 0, 2, false, null, true, false);
        $this->assertSame(3, $total);
        $this->assertSame(array(9, 8), array_column($messages, 'uid'));
        $this->assertSame(array('INBOX', 'ARRIVAL', true, 'ALL', 0, 2, false, null, true, false), $mailbox->page);
        $this->assertSame(array(), $mailbox->searches);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_list_is_completed_from_the_sent_folder() {
        $rows = array($this->message(9, 'c', 'a b'), $this->message(8, 'alone'));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Sent' => array($this->message(3, 'b', 'a'), $this->message(2, 'other')), 'Work' => array($this->message(4, 'd', 'a b c'))), array());
        $res = (new Hm_Conversations($mailbox, $this->specials))->complete('INBOX', $this->in_folder($rows, 'INBOX'), true);
        $this->assertSame(array(9, 8), array_column($res, 'uid'));
        $this->assertSame(array('Sent 3'), $this->names($res[0]['conversation_related']));
        $this->assertSame(array(), $res[1]['conversation_related']);
        $this->assertSame(array('Sent'), array_column($mailbox->searches, 0));
        list($any, $since) = $mailbox->searches[0][2];
        $this->assertSame('OR', $any[0]);
        $this->assertSame(array('HEADER REFERENCES', '<alone@x.com>'), end($any[1]));
        $this->assertSame(array('SINCE', date('j-M-Y', strtotime($rows[1]['date']) - Hm_Conversations::LIST_DAYS * 86400)), $since);
        $this->assertSame(array(), (new Hm_Conversations($mailbox))->complete('INBOX', array()));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_list_receives_the_messages_of_the_next_pages() {
        $rows = array($this->message(9, 'c', 'a b'), $this->message(8, 'alone'));
        $mailbox = $this->mailbox(array('INBOX' => array_merge($rows, array($this->message(2, 'b', 'a')))));
        $res = (new Hm_Conversations($mailbox))->complete('INBOX', $this->in_folder($rows, 'INBOX'), true);
        $this->assertSame(array(9, 8, 2), array_column($res, 'uid'));
        $this->assertSame(bin2hex('INBOX'), $res[2]['folder']);
        $this->assertSame($res[0]['conversation'], $res[2]['conversation']);

        $res = (new Hm_Conversations($mailbox))->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertSame(array(9, 8), array_column($res, 'uid'));
        $this->assertSame(array('INBOX 2'), $this->names($res[0]['conversation_related']));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_search_stops_after_the_time_limit() {
        $rows = array($this->message(9, 'c', 'a b'));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Sent' => array($this->message(3, 'b', 'a'))), array());
        $res = (new Hm_Conversations($mailbox, $this->specials, -1))->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertSame(array(9), array_column($res, 'uid'));
        $this->assertSame(array(), $res[0]['conversation_related']);
        $this->assertSame(array(), $mailbox->searches);
        $this->assertSame(array('INBOX 9'), $this->names((new Hm_Conversations($mailbox, $this->specials, -1))->get_messages('INBOX', 9)));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_folder_is_not_searched_when_it_would_go_beyond_the_time_limit() {
        $rows = array($this->message(9, 'c', 'a b'));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Sent' => array($this->message(3, 'b', 'a')), 'Archive' => array()), false);
        $mailbox->delay = 150000;
        (new Hm_Conversations($mailbox, array('sent' => 'Sent', 'archive' => 'Archive'), 0.25))->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertSame(array('INBOX'), array_column($mailbox->searches, 0));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_time_limit_does_not_include_the_page() {
        $rows = array($this->message(9, 'c', 'a b'));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Sent' => array($this->message(3, 'b', 'a'))), array());
        $conversations = new Hm_Conversations($mailbox, $this->specials, 0.2);
        usleep(300000);
        $res = $conversations->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertSame(array('Sent 3'), $this->names($res[0]['conversation_related']));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_messages_of_every_folder() {
        $mailbox = $this->mailbox(array(
            'INBOX' => array($this->message(9, 'c', 'b')),
            'Sent' => array($this->message(3, 'b', 'a')),
            'Work' => array($this->message(1, 'a')),
            'Parent' => null,
            'Trash' => array($this->message(5, 'd', 'a b c')),
            'Spam' => array($this->message(6, 'e', 'a b c')),
        ));
        $conversations = new Hm_Conversations($mailbox, $this->specials);
        $this->assertSame(array('INBOX 9', 'Sent 3', 'Work 1'), $this->names($conversations->get_messages('INBOX', 9)));
        $this->assertSame(array('INBOX', 'Sent', 'Work', 'INBOX', 'Sent', 'Work'), array_column($mailbox->searches, 0));
        $this->assertSame(array(), $conversations->get_messages('INBOX', 99));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_gmail_searches_its_own_threads() {
        $thread = array('google_thread_id' => '77');
        $rows = array($this->message(9, 'c', '', $thread));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Work' => array($this->message(1, 'a', '', $thread)), 'All' => array($this->message(3, 'b', '', $thread), $this->message(4, 'x', '', array('google_thread_id' => '8')))), false, array('all' => 'All'));
        $res = (new Hm_Conversations($mailbox))->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertSame(array('All 3'), $this->names($res[0]['conversation_related']));
        $this->assertSame(array('INBOX', 'All'), array_column($mailbox->searches, 0));
        $this->assertSame(array('OR', array(array('X-GM-THRID', '77'))), $mailbox->searches[0][2][0]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversations_are_cached() {
        $rows = array($this->message(9, 'c', 'a b'), $this->message(8, 'alone'));
        $mailbox = $this->mailbox(array('INBOX' => array_merge($rows, array($this->message(7, 'd', 'a'))), 'Sent' => array($this->message(3, 'b', 'a'))), array());
        $cache = $this->cache();
        $complete = function ($rows) use ($mailbox, $cache) {
            return (new Hm_Conversations($mailbox, $this->specials))->use_cache($cache, 'srv1')->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        };
        $first = $complete($rows);
        $searches = count($mailbox->searches);
        $this->assertGreaterThan(0, $searches);

        $mailbox->fetched = array();
        $again = $complete($rows);
        $this->assertSame($searches, count($mailbox->searches));
        $this->assertSame($this->names($first[0]['conversation_related']), $this->names($again[0]['conversation_related']));
        $this->assertSame(array('Sent 3'), $this->names($again[0]['conversation_related']));
        $this->assertSame(array(), $mailbox->fetched);

        $complete(array_merge($rows, array($this->message(7, 'd', 'a'))));
        $this->assertSame(array('Sent'), array_unique(array_column(array_slice($mailbox->searches, $searches), 0)));
        $searches = count($mailbox->searches);
        $complete($rows);
        $this->assertSame($searches, count($mailbox->searches));

        Hm_Conversations::cache_changed($cache);
        $complete($rows);
        $this->assertGreaterThan($searches, count($mailbox->searches));
        $searches = count($mailbox->searches);

        $mailbox->validity = '2';
        $complete($rows);
        $this->assertGreaterThan($searches, count($mailbox->searches));

        $other = $this->cache();
        $complete = function ($rows) use ($mailbox, $other) {
            return (new Hm_Conversations($mailbox, $this->specials))->use_cache($other, 'srv2')->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        };
        $searches = count($mailbox->searches);
        $complete($rows);
        $this->assertGreaterThan($searches, count($mailbox->searches));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_cached_messages_of_the_folder_are_read_again() {
        $rows = array($this->message(9, 'c', 'a b'), $this->message(8, 'alone'));
        $mailbox = $this->mailbox(array('INBOX' => array_merge($rows, array($this->message(7, 'd', 'a'))), 'Sent' => array($this->message(3, 'b', 'a'))));
        $cache = $this->cache();
        $complete = function ($add_rows) use ($mailbox, $cache, $rows) {
            return (new Hm_Conversations($mailbox, $this->specials))->use_cache($cache, 'srv1')->complete('INBOX', $this->in_folder($rows, 'INBOX'), $add_rows);
        };
        $complete(false);
        $searches = count($mailbox->searches);
        $mailbox->fetched = array();

        $again = $complete(false);
        $this->assertSame(array(), $mailbox->fetched);
        $this->assertSame(array(9, 8), array_column($again, 'uid'));

        $added = $complete(true);
        $this->assertSame($searches, count($mailbox->searches));
        $this->assertSame(array(array('INBOX', array('7'))), $mailbox->fetched);
        $this->assertSame(array(9, 8, 7), array_column($added, 'uid'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_page_of_conversations_from_the_server() {
        $rows = array($this->message(9, 'c', 'a b'), $this->message(5, 'x'));
        $mailbox = $this->mailbox(array('INBOX' => array_merge($rows, array($this->message(12, 'd', 'a'), $this->message(3, 'b', 'a'))), 'Sent' => array()));
        $mailbox->conversation_page = array(4, $rows);
        $conversations = new Hm_Conversations($mailbox, $this->specials);
        $this->assertSame(array(4, $rows), $conversations->get_page('INBOX', 'ARRIVAL', true, 'ALL', 10, 2));
        $this->assertSame(array('INBOX', 'ARRIVAL', true, 'ALL', 10, 2, false, Hm_Conversations::LIST_LIMIT), $mailbox->page);

        $res = $conversations->complete('INBOX', $this->in_folder($rows, 'INBOX'), true, array('ARRIVAL', true));
        $this->assertSame(array(9, 5, 12, 3), array_column($res, 'uid'));

        $mailbox->conversation_page = false;
        $messages = new Hm_Conversations($mailbox, $this->specials);
        $messages->get_page('INBOX', 'ARRIVAL', true, 'ALL', 10, 2);
        $res = $messages->complete('INBOX', $this->in_folder($rows, 'INBOX'), true, array('ARRIVAL', true));
        $this->assertSame(array(5), array_column($res, 'uid'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_page_is_filled_when_the_server_only_gives_messages() {
        $folder = array($this->message(9, 'm9'), $this->message(8, 'm8', 'm9'), $this->message(7, 'm7', 'm9 m8'), $this->message(6, 'm6'), $this->message(5, 'm5'), $this->message(4, 'm4'), $this->message(3, 'm3'));
        $mailbox = $this->mailbox(array('INBOX' => $folder));
        $cache = $this->cache();
        $conversations = (new Hm_Conversations($mailbox))->use_cache($cache, 'srv1');
        $this->assertSame(array(7, array_slice($folder, 0, 5)), $conversations->get_page('INBOX', 'ARRIVAL', true, 'ALL', 0, 3));
        $this->assertSame(array(array(0, 3), array(3, 2)), $mailbox->pages);

        $mailbox->pages = array();
        $this->assertSame(array(4, 3), array_column($conversations->get_page('INBOX', 'ARRIVAL', true, 'ALL', 3, 3)[1], 'uid'));
        $this->assertSame(array(array(5, 3)), $mailbox->pages);

        $mailbox->pages = array();
        Hm_Conversations::cache_changed($cache);
        usleep(1000);
        $conversations->get_page('INBOX', 'ARRIVAL', true, 'ALL', 3, 3);
        $this->assertSame(array(array(3, 3)), $mailbox->pages);

        $mailbox->pages = array();
        (new Hm_Conversations($mailbox))->get_page('INBOX', 'ARRIVAL', true, 'ALL', 3, 3);
        $this->assertSame(array(array(3, 3)), $mailbox->pages);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_page_is_filled_in_a_few_requests() {
        $folder = array_map(function ($uid) { return $this->message($uid, 'm'.$uid, 'm20'); }, range(19, 10));
        $mailbox = $this->mailbox(array('INBOX' => $folder));
        list($total, $messages) = (new Hm_Conversations($mailbox))->get_page('INBOX', 'ARRIVAL', true, 'ALL', 0, 2);
        $this->assertSame(10, $total);
        $this->assertSame(array(array(0, 2), array(2, 1), array(3, 1), array(4, 1)), $mailbox->pages);
        $this->assertCount(5, $messages);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_cache_entries_expire() {
        $rows = array($this->message(9, 'c', 'a b'));
        $mailbox = $this->mailbox(array('INBOX' => $rows, 'Sent' => array($this->message(3, 'b', 'a'))), array());
        $cache = $this->cache();
        $conversations = (new Hm_Conversations($mailbox, $this->specials))->use_cache($cache, 'srv1');
        $conversations->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $key = array_key_first(array_filter($cache->data, 'is_array'));
        $cache->data[$key]['uids']['9']['time'] -= Hm_Conversations::CACHE_LIFETIME + 1;
        $searches = count($mailbox->searches);
        $conversations->complete('INBOX', $this->in_folder($rows, 'INBOX'));
        $this->assertGreaterThan($searches, count($mailbox->searches));
    }
}
