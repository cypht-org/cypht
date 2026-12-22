<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_Conversation extends TestCase {

    public function setUp(): void {
        require_once APP_PATH.'modules/imap/functions.php';
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_ids_search_terms() {
        $this->assertEquals(array(), message_ids_search_terms(array()));
        $this->assertEquals(
            array(array('HEADER MESSAGE-ID', '<a@x.com>'), array('HEADER IN-REPLY-TO', '<a@x.com>'), array('HEADER REFERENCES', '<a@x.com>')),
            message_ids_search_terms(array('<a@x.com>'))
        );
        $this->assertCount(6, message_ids_search_terms(array('<a@x.com>', '<b@x.com>', '<a@x.com>')));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_ids_search_terms_reject_unsafe_ids() {
        $this->assertEquals(array(), message_ids_search_terms(array('<a@x.com>" OR ALL "', "<a@x.com>\r\nA1 LOGOUT", 'a@x.com', null)));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_message_ids() {
        $this->assertEquals(array(), conversation_message_ids(array()));
        $this->assertEquals(
            array('<root@x.com>', '<mid@x.com>', '<self@x.com>'),
            conversation_message_ids(array(
                'Message-Id' => '<self@x.com>',
                'In-Reply-To' => '<mid@x.com>',
                'References' => '<root@x.com> <mid@x.com>'
            ))
        );
        $chain = implode(' ', array_map(function ($i) { return '<m'.$i.'@x.com>'; }, range(1, 30)));
        $ids = conversation_message_ids(array('Message-Id' => '<self@x.com>', 'References' => $chain));
        $this->assertCount(20, $ids);
        $this->assertEquals('<m1@x.com>', $ids[0]);
        $this->assertEquals('<self@x.com>', end($ids));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_attachments() {
        require_once APP_PATH.'modules/core/message_functions.php';
        $struct = array(
            '0' => array('type' => 'multipart', 'subtype' => 'mixed', 'subs' => array(
                '1' => array('type' => 'text', 'subtype' => 'plain', 'size' => 40),
                '2' => array('type' => 'application', 'subtype' => 'pdf', 'size' => 2500,
                    'file_attributes' => array('attachment' => array('filename', 'agenda.pdf'))),
            )),
        );
        $this->assertEquals(
            array(array('part' => '2', 'name' => 'agenda.pdf', 'size' => '2.5 KB', 'type' => 'application')),
            conversation_attachments($struct, 7)
        );
        $this->assertEquals(array(), conversation_attachments(array(), 7));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_preview() {
        $this->assertEquals('Testing again', conversation_preview(
            'Testing again On Mon, 14 Dec 2026 21:47:20 +0000 alice723@cypht=2Etest said > Test again >=20 >=20 > On Mon'
        ));
        $this->assertEquals('Jeudi 14h pour moi.', conversation_preview(
            "Jeudi 14h pour moi. Le 12/12/2026 19:53, Bob Dupont a écrit\u{a0}: > Salut à tous,"
        ));
        $this->assertEquals('Parfait, on part sur jeudi.', conversation_preview(
            'Parfait, on part sur jeudi. Le 13/12/2026 10:00, Carol a écrit : > Jeudi'
        ));
        $this->assertEquals('Caf&eacute; demain ?', htmlentities(conversation_preview('Caf=C3=A9 demain ?')));
        $this->assertEquals('Hello Bob', conversation_preview(
            '--b1_a8f3c2d1e0 Content-Type: text/plain; charset=UTF-8 Content-Transfer-Encoding: 7bit Hello Bob'
        ));
        $this->assertEquals('', conversation_preview(''));
        $this->assertEquals(143, mb_strlen(conversation_preview(str_repeat('a ', 100))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_sort_conversation_messages() {
        $messages = array(
            array('uid' => 7, 'folder' => 'INBOX', 'message_id' => '<reply@x.com>', 'date' => 'Tue, 15 Dec 2026 10:05:00 +0000'),
            array('uid' => 3, 'folder' => 'INBOX', 'message_id' => '<root@x.com>', 'date' => 'Tue, 15 Dec 2026 10:00:00 +0000'),
            array('uid' => 9, 'folder' => 'Sent', 'message_id' => '<reply@x.com>', 'date' => 'Tue, 15 Dec 2026 10:05:00 +0000'),
            array('uid' => 4, 'folder' => 'Sent', 'message_id' => '', 'date' => '', 'internal_date' => '15-Dec-2026 09:00:00 +0000'),
        );
        $sorted = sort_conversation_messages($messages);
        $this->assertCount(3, $sorted);
        $this->assertEquals(array('Sent:4', 'INBOX:3', 'INBOX:7'), array_map(function ($msg) {
            return $msg['folder'].':'.$msg['uid'];
        }, $sorted));
    }

    private function message($uid, $references = '', $extra = array()) {
        return array_merge(array(
            'uid' => $uid,
            'folder' => 'INBOX',
            'message_id' => '<m'.$uid.'@x.com>',
            'references' => $references,
            'date' => date('r', 1765000000 + $uid * 60),
            'internal_date' => date('r', 1765000000 + $uid * 60),
        ), $extra);
    }

    private function uids($groups) {
        return array_map(function ($group) { return array_values(array_column($group, 'uid')); }, $groups);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_group_conversations() {
        $messages = array(
            $this->message(3, '<m1@x.com> <m2@x.com>'),
            $this->message(5),
            $this->message(1),
            $this->message(7, '', array('thread' => 't1')),
            $this->message(6, '', array('google_thread_id' => 't1')),
            $this->message(8, '', array('message_id' => '')),
            $this->message(9, '', array('message_id' => '')),
        );
        $this->assertSame(array(array(1, 3), array(5), array(6, 7), array(8), array(9)), $this->uids(group_conversations($messages)));
        $this->assertSame(array(), group_conversations(array()));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_page_uids() {
        $uids = array('9', '8', '7', '6', '5', '4', '3', '2', '1');
        $threads = array(array('1', '9'), array('5', '6', '8'));
        $this->assertSame(array(6, array('9', '1', '8', '6', '5')), conversation_page_uids($uids, $threads, 0, 2, 20));
        $this->assertSame(array(6, array('7', '4')), conversation_page_uids($uids, $threads, 2, 2, 20));
        $this->assertSame(array(6, array()), conversation_page_uids($uids, $threads, 6, 2, 20));
        $this->assertSame(array(6, array('8', '6', '5', '9', '1')), conversation_page_uids(array_reverse($uids), $threads, 4, 2, 20, true));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_long_conversations_are_split() {
        list($total, $page) = conversation_page_uids(array('5', '4', '3', '2', '1'), array(array('1', '2', '3', '4', '5')), 0, 1, 2);
        $this->assertSame(3, $total);
        $this->assertSame(array('5', '4'), $page);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_search_ids() {
        $chain = implode(' ', array_map(function ($i) { return '<r'.$i.'@x.com>'; }, range(1, 6)));
        $messages = array($this->message(2, $chain), $this->message(1));
        $this->assertSame(array('<r1@x.com>', '<r5@x.com>', '<r6@x.com>', '<m2@x.com>', '<m1@x.com>'), conversation_search_ids($messages, 4));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_link_conversations() {
        $rows = array($this->message(3, '<m1@x.com>'), $this->message(9));
        $related = array(
            $this->message(4, '<m3@x.com>', array('folder' => 'Sent')),
            $this->message(1, '', array('folder' => 'Sent')),
            $this->message(1, '', array('folder' => 'All')),
            $this->message(3, '<m1@x.com>', array('folder' => 'All')),
            $this->message(7, '', array('folder' => 'Sent')),
        );
        $linked = link_conversations($rows, $related, 20);
        $this->assertSame(array(3, 9), array_column($linked, 'uid'));
        $this->assertSame(array('Sent 1', 'Sent 4'), array_map(function ($msg) { return $msg['folder'].' '.$msg['uid']; }, $linked[0]['conversation_related']));
        $this->assertSame(array(), $linked[1]['conversation_related']);
        $this->assertNotSame($linked[0]['conversation'], $linked[1]['conversation']);
        $this->assertFalse($linked[0]['conversation_more']);

        $linked = link_conversations($rows, $related, 2);
        $this->assertSame(array(4), array_column($linked[0]['conversation_related'], 'uid'));
        $this->assertTrue($linked[0]['conversation_more']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_rows_linked_by_a_message_of_another_folder() {
        $rows = array($this->message(1), $this->message(3, '<m2@x.com>'));
        $linked = link_conversations($rows, array($this->message(2, '<m1@x.com>', array('folder' => 'Sent'))), 20);
        $this->assertSame($linked[0]['conversation'], $linked[1]['conversation']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_add_conversation_rows() {
        $rows = array($this->message(9), $this->message(8, '<m2@x.com>'));
        $others = array($this->message(2), $this->message(5, '<m2@x.com>'));
        $this->assertSame(array(9, 8, 2, 5), array_column(add_conversation_rows($rows, $others, 20), 'uid'));
        $this->assertSame(array(9, 8, 5), array_column(add_conversation_rows($rows, $others, 2), 'uid'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversations_of_a_previous_page_are_left_out() {
        $rows = array($this->message(5), $this->message(4, '<m3@x.com>'));
        $others = array($this->message(9, '<m3@x.com>'));
        $this->assertSame(array(5), array_column(add_conversation_rows($rows, $others, 20, array('ARRIVAL', true)), 'uid'));
        $this->assertSame(array(5, 4, 9), array_column(add_conversation_rows($rows, $others, 20, array('ARRIVAL', false)), 'uid'));
        $this->assertSame(array(5, 4, 9), array_column(add_conversation_rows($rows, $others, 20, array('SUBJECT', true)), 'uid'));
        $this->assertSame(array(5, 4, 2), array_column(add_conversation_rows($rows, array($this->message(2, '<m3@x.com>')), 20, array('DATE', true)), 'uid'));

        $same_time = array('internal_date' => $rows[0]['internal_date']);
        $this->assertSame(array(5), array_column(add_conversation_rows($rows, array($this->message(6, '<m3@x.com>', $same_time)), 20, array('ARRIVAL', true)), 'uid'));
        $this->assertSame(array(5, 4, 3), array_column(add_conversation_rows($rows, array($this->message(3, '<m3@x.com>', $same_time)), 20, array('ARRIVAL', true)), 'uid'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_messages_of_other_folders_only_join_conversations() {
        $rows = array($this->message(5), $this->message(4, '<m30@x.com>'));
        $others = array($this->message(9));
        $links = array($this->message(1, '<m9@x.com>', array('folder' => 'Sent', 'message_id' => '<m30@x.com>')));
        $this->assertSame(array(5, 4), array_column(add_conversation_rows($rows, $others, 20, array('ARRIVAL', true)), 'uid'));
        $this->assertSame(array(5), array_column(add_conversation_rows($rows, $others, 20, array('ARRIVAL', true), $links), 'uid'));
        $this->assertSame(array(5, 4, 9), array_column(add_conversation_rows($rows, $others, 20, array('ARRIVAL', false), $links), 'uid'));
    }
}
