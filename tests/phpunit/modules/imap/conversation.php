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
    public function test_message_ids_search_query() {
        $this->assertEquals('', message_ids_search_query(array()));
        $this->assertEquals(
            'OR HEADER MESSAGE-ID "<a@x.com>" OR HEADER IN-REPLY-TO "<a@x.com>" HEADER REFERENCES "<a@x.com>"',
            message_ids_search_query(array('<a@x.com>'))
        );
        $query = message_ids_search_query(array('<a@x.com>', '<b@x.com>', '<a@x.com>'));
        $this->assertEquals(5, substr_count($query, 'OR '));
        $this->assertEquals(6, substr_count($query, 'HEADER '));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_ids_search_query_rejects_unsafe_ids() {
        $this->assertEquals('', message_ids_search_query(array('<a@x.com>" OR ALL "', "<a@x.com>\r\nA1 LOGOUT", 'a@x.com', null)));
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
    public function test_conversation_preview() {
        $this->assertEquals('Testing again', conversation_preview(
            'Testing again On Mon, 14 Dec 2026 21:47:20 +0000 alice723@cypht=2Etest said > Test again >=20 >=20 > On Mon'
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
}
