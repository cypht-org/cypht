<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_Conversation_Imap extends TestCase {

    public function setUp(): void {
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/imap/functions.php';
        foreach (array('base', 'parser', 'cache', 'bodystructure') as $file) {
            require_once APP_PATH.'modules/imap/hm-imap-'.$file.'.php';
        }
        // the test suite replaces Hm_IMAP with a stub
        $source = file_get_contents(APP_PATH.'modules/imap/hm-imap.php');
        $start = strpos($source, 'class Hm_IMAP extends');
        eval(str_replace('class Hm_IMAP extends', 'class Hm_IMAP_Client extends', substr($source, $start, strrpos($source, '}') - $start)));
    }

    private function imap($extensions, $response) {
        $imap = new class extends Hm_IMAP_Client {
            public $sent = array();
            public function open($extensions, $response) {
                $this->supported_extensions = $extensions;
                $this->handle = fopen('php://memory', 'w+');
                fwrite($this->handle, $response);
                rewind($this->handle);
            }
            public function send_command($command, $no_prefix=false) {
                $this->command_count++;
                $this->sent[] = trim($command);
            }
        };
        $imap->open($extensions, $response);
        return $imap;
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_threads() {
        $imap = $this->imap(array('thread=references', 'thread=refs'), "* THREAD (2)(3 6 (4 23)(44 7 96))((50)(51))\r\nA1 OK done\r\n");
        $this->assertSame(array(array('3', '6', '4', '23', '44', '7', '96'), array('50', '51')), $imap->get_threads());
        $this->assertSame(array('UID THREAD REFS US-ASCII UNDELETED'), $imap->sent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_threads_grouped_by_subject_are_separated() {
        $imap = $this->imap(array('thread=references'), "* THREAD ((3)(5 6)(9 (7)(8)))(10 11)\r\nA1 OK done\r\n");
        $this->assertSame(array(array('5', '6'), array('9', '7', '8'), array('10', '11')), $imap->get_threads());
        $this->assertSame(array('UID THREAD REFERENCES US-ASCII UNDELETED'), $imap->sent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_search_with_alternatives() {
        $imap = $this->imap(array(), "* SEARCH 4 9\r\nA1 OK done\r\n");
        $terms = array(array('OR', array(array('HEADER MESSAGE-ID', '<a@x.com>'), array('HEADER REFERENCES', '<a@x.com>'), array('X-GM-THRID', '77'))), array('SINCE', '1-Dec-2026'));
        $this->assertSame(array('4', '9'), $imap->search('ALL', false, $terms));
        $this->assertSame(array('UID SEARCH (ALL) ALL OR HEADER MESSAGE-ID "<a@x.com>" OR HEADER REFERENCES "<a@x.com>" X-GM-THRID 77 SINCE "1-Dec-2026" NOT DELETED'), $imap->sent);

        $imap = $this->imap(array(), "* SEARCH 4\r\nA1 OK done\r\n");
        $imap->search('ALL', false, array(array('OR', array(array('SUBJECT', 'a "b"'))), array('FROM', 'NOT bob@x.com')));
        $this->assertSame(array('UID SEARCH (ALL) ALL SUBJECT "a \\"b\\"" NOT FROM "bob@x.com" NOT DELETED'), $imap->sent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_search_rejects_unsafe_terms() {
        foreach (array(array(array('OR', array(array('SUBJECT', "a\r\nA1 LOGOUT")))), array(array('SUBJECT', array('a'))), array(array("TEXT\r\n", 'a'))) as $terms) {
            $imap = $this->imap(array(), '');
            $this->assertSame(array(), $imap->search('ALL', false, $terms));
            $this->assertSame(array(), $imap->sent);
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_gmail_threads() {
        $imap = $this->imap(array('x-gm-ext-1'), "* 1 FETCH (X-GM-THRID 1700 UID 4)\r\n* 2 FETCH (X-GM-THRID 1800 UID 5)\r\n* 3 FETCH (UID 6 X-GM-THRID 1700)\r\nA1 OK done\r\n");
        $this->assertSame(array(array('4', '6')), $imap->get_threads());
        $this->assertSame(array('UID FETCH 1:* (X-GM-THRID)'), $imap->sent);
        $this->assertFalse($this->imap(array('x-gm-ext-1'), "A1 BAD no\r\n")->get_threads());
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_threads_without_the_extension() {
        $imap = $this->imap(array('sort', 'thread=orderedsubject'), '');
        $this->assertFalse($imap->get_threads());
        $this->assertSame(array(), $imap->sent);
        $this->assertFalse($this->imap(array('thread=refs'), "A1 BAD no\r\n")->get_threads());
        $this->assertSame(array(), $this->imap(array('thread=refs'), "* THREAD\r\nA1 OK done\r\n")->get_threads());
    }
}
