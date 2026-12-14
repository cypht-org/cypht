<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_Smtp_Mime_Message extends TestCase {

    public function setUp(): void {
        require_once APP_PATH.'modules/smtp/hm-mime-message.php';
    }

    private function reply($in_reply_to = '<parent@x.com>') {
        return new Hm_MIME_Msg('to@x.com', 'Re: test', 'body', 'me@x.com', false, '', '', $in_reply_to);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_references_default_to_in_reply_to() {
        $this->assertEquals('<parent@x.com>', $this->reply()->get_headers()['References']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_set_references_ends_with_the_parent() {
        $mime = $this->reply();
        $mime->set_references('<root@x.com> <parent@x.com> <other@x.com>');
        $this->assertEquals('<root@x.com> <other@x.com> <parent@x.com>', $mime->get_headers()['References']);
        $this->assertStringContainsString("References: <root@x.com> <other@x.com> <parent@x.com>\r\n", $mime->get_mime_msg());
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_set_references_only_keeps_message_ids() {
        $mime = $this->reply();
        $mime->set_references("<root@x.com>\r\nBcc: evil@x.com");
        $this->assertEquals('<root@x.com> <parent@x.com>', $mime->get_headers()['References']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_no_references_without_in_reply_to() {
        $mime = $this->reply('');
        $mime->set_references('<root@x.com>');
        $this->assertArrayNotHasKey('References', $mime->get_headers());
    }
}
