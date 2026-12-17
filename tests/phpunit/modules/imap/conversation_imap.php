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
    public function test_threads_without_the_extension() {
        $imap = $this->imap(array('sort', 'thread=orderedsubject'), '');
        $this->assertFalse($imap->get_threads());
        $this->assertSame(array(), $imap->sent);
        $this->assertFalse($this->imap(array('thread=refs'), "A1 BAD no\r\n")->get_threads());
        $this->assertSame(array(), $this->imap(array('thread=refs'), "* THREAD\r\nA1 OK done\r\n")->get_threads());
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_search_mailboxes() {
        $imap = $this->imap(array(), "* 4 EXISTS\r\nA1 OK done\r\n* SEARCH 3 4\r\nA2 OK done\r\nA3 NO missing\r\nA4 BAD no mailbox\r\nA5 OK done\r\n* SEARCH\r\nA6 OK done\r\n");
        $found = $imap->search_mailboxes(array('INBOX', "bad\r\nname", 'Missing', 'Sent "x"'), 'ALL');
        $this->assertSame(array('INBOX' => array('3', '4')), $found);
        $this->assertCount(6, $imap->sent);
        $this->assertSame('EXAMINE "Sent \\"x\\""', $imap->sent[4]);
        $this->assertFalse($imap->selected_mailbox);
        $this->assertSame(array(), $this->imap(array(), '')->search_mailboxes(array('INBOX'), ''));
    }
}
