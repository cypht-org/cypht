<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_Conversation_View extends TestCase {

    public function setUp(): void {
        require_once __DIR__.'/../../helpers.php';
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/core/message_list_functions.php';
        require_once APP_PATH.'modules/imap/functions.php';
        require_once APP_PATH.'modules/imap/output_modules.php';
        require_once APP_PATH.'modules/imap/handler_modules.php';
    }

    private function message($uid, $folder = 'INBOX', $flags = '\Seen', $extra = array()) {
        return array_merge(array(
            'uid' => $uid,
            'folder' => $folder,
            'flags' => $flags,
            'subject' => ($uid > 1 ? 'Re: ' : '').'Planning',
            'from' => 'Bob <bob@x.com>',
            'to' => 'Alice <alice@x.com>',
            'date' => sprintf('Mon, %02d Dec 2025 10:00:00 +0000', $uid),
            'internal_date' => '',
            'preview_msg' => 'Preview '.$uid,
            'body' => array('text' => 'Body '.$uid, 'subtype' => 'plain'),
        ), $extra);
    }

    private function render($messages, $current, $extra = array()) {
        $test = new Output_Test('filter_message_conversation', 'imap');
        $test->handler_response = array_merge(array(
            'conversation_messages' => $messages,
            'conversation_current' => array('folder' => 'INBOX', 'uid' => $current),
            'conversation_server_id' => 'srv1',
        ), $extra);
        $test->rtype = 'AJAX';
        $html = $test->run()->output_data['conversation_display'] ?? '';
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
        return new DOMXPath($doc);
    }

    private function classes($xpath, $uid) {
        $item = $xpath->query('//article[@data-uid="'.$uid.'"]')->item(0);
        return $item ? explode(' ', $item->getAttribute('class')) : array();
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_setting_is_saved() {
        $test = new Handler_Test('process_conversation_view_setting', 'imap');
        $test->post = array('save_settings' => true, 'conversation_view' => true);
        $res = $test->run();
        $this->assertTrue($res->handler_response['new_user_settings']['conversation_view_setting']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_setting_is_cleared() {
        $test = new Handler_Test('process_conversation_view_setting', 'imap');
        $test->post = array('save_settings' => true, 'conversation_view' => false);
        $res = $test->run();
        $this->assertFalse($res->handler_response['new_user_settings']['conversation_view_setting']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_setting_output() {
        $test = new Output_Test('imap_conversation_view_setting', 'imap');
        $this->assertStringNotContainsString('checked', implode('', $test->run()->output_response));
        $test->handler_response = array('user_settings' => array('conversation_view' => true));
        $this->assertStringContainsString('checked', implode('', $test->run()->output_response));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_is_skipped_when_disabled() {
        $run = function ($post, $user_config) {
            $test = new Handler_Test('imap_message_conversation', 'imap');
            $test->post = array_merge(array('imap_server_id' => 'srv1', 'imap_msg_uid' => 1, 'folder' => bin2hex('INBOX')), $post);
            $test->user_config = $user_config;
            $test->prep();
            Hm_Handler_Modules::add('ajax_imap_message_content', 'imap_message_conversation', false, false, false, true, 'imap');
            $test->module_exec->page = 'ajax_imap_message_content';
            $test->module_exec->run_handler_modules($test->req_obj, $test->ses_obj, 'ajax_imap_message_content');
            return $test->module_exec->handler_response;
        };
        $path = 'imap_srv1_'.bin2hex('INBOX');
        $this->assertArrayNotHasKey('conversation_messages', $run(array('imap_conversation' => true), array()));
        $this->assertArrayNotHasKey('conversation_messages', $run(array(), array('conversation_view_setting' => true)));
        $this->assertArrayNotHasKey('conversation_messages', $run(array('imap_conversation' => true), array('conversation_view_setting' => true, 'conversation_list_modes' => array($path => false))));
        $this->assertArrayNotHasKey('conversation_messages', $run(array('imap_conversation' => true, 'list_path' => 'unread'), array('conversation_list_modes' => array($path => true))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_single_message_uses_the_same_layout() {
        $xpath = $this->render(array($this->message(1)), 1);
        $this->assertEquals(1, $xpath->query('//article')->length);
        $this->assertEquals(1, $xpath->query('//*[contains(@class, "msg_conversation") and contains(@class, "is_single")]')->length);
        $this->assertContains('is_open', $this->classes($xpath, 1));
        $this->assertEquals(0, $xpath->query('//*[contains(@class, "conversation_head") and @role="button"]')->length);
        $this->assertEquals(0, $xpath->query('//*[contains(@class, "conversation_people") or contains(@class, "conversation_count")]')->length);
        $this->assertEquals('', trim($xpath->query('//*[contains(@class, "conversation_tools")]')->item(0)->textContent));

        $xpath = $this->render(array($this->message(1), $this->message(2)), 1);
        $this->assertEquals(0, $xpath->query('//*[contains(@class, "is_single")]')->length);
        $this->assertGreaterThan(0, $xpath->query('//*[contains(@class, "conversation_head") and @role="button"]')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_exchange_address_lists() {
        $msg = $this->message(1, 'INBOX', '\Seen', array('from' => array('Bob <bob@x.com>'), 'to' => array('Alice <alice@x.com>', array('Carol <carol@x.com>'))));
        $to = $this->render(array($msg, $this->message(2)), 2)->query('//dt[.="To"]/following-sibling::dd[1]')->item(0)->textContent;
        $this->assertStringContainsString('Alice', $to);
        $this->assertStringContainsString('Carol', $to);
        $this->assertSame('alice@x.com, carol@x.com', conversation_addresses(array('alice@x.com', array('carol@x.com'))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_single_message_shows_that_its_conversation_is_loading() {
        $query = '//*[contains(@class, "conversation_tools")]/*[contains(@class, "conversation_loading")]';
        $this->assertEquals(1, $this->render(array($this->message(1)), 1, array('conversations_pending' => true))->query($query)->length);
        $this->assertEquals(0, $this->render(array($this->message(1)), 1)->query($query)->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_unknown_current_message_has_no_conversation() {
        $this->assertEquals(0, $this->render(array($this->message(1), $this->message(2)), 9)->query('//article')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_current_and_last_messages_are_open() {
        $xpath = $this->render(array_map(array($this, 'message'), range(1, 8)), 6);
        $this->assertEquals(8, $xpath->query('//article')->length);
        $open = array();
        $hidden = array();
        foreach (range(1, 8) as $uid) {
            if (in_array('is_open', $this->classes($xpath, $uid))) {
                $open[] = $uid;
            }
            if (in_array('is_hidden', $this->classes($xpath, $uid))) {
                $hidden[] = $uid;
            }
        }
        $this->assertEquals(array(6, 8), $open);
        $this->assertEquals(array(2, 3, 4), $hidden);
        $this->assertContains('is_current', $this->classes($xpath, 6));
        $this->assertContains('is_last', $this->classes($xpath, 8));
        $this->assertEquals(1, $xpath->query('//*[contains(@class, "conversation_gap_label")]')->length);
        $this->assertMatchesRegularExpression('/Body\s8/u', $xpath->query('//article[@data-uid="8"]')->item(0)->textContent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_every_other_message_has_all_actions() {
        $xpath = $this->render(array($this->message(1), $this->message(2, 'INBOX', ''), $this->message(3)), 1);
        foreach (array(2, 3) as $uid) {
            $item = '//article[@data-uid="'.$uid.'"]';
            foreach (array('flag', 'unflag', 'read', 'unread', 'delete', 'archive') as $action) {
                $this->assertEquals(1, $xpath->query($item.'//*[@data-conversation-action="'.$action.'"]')->length, $action);
            }
            foreach (array('copy', 'move') as $action) {
                $this->assertEquals(1, $xpath->query($item.'//*[@data-conversation-move="'.$action.'"]')->length, $action);
            }
            $this->assertEquals(1, $xpath->query($item.'//a[contains(@class, "reply_link")]')->length);
            $this->assertEquals(1, $xpath->query($item.'//a[contains(@class, "reply_all_link")]')->length);
            $this->assertEquals(1, $xpath->query($item.'//*[@class="conversation_all_headers"]')->length);
        }
        $this->assertContains('is_unread', $this->classes($xpath, 2));
        $this->assertNotContains('is_unread', $this->classes($xpath, 3));
        $ids = array();
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        $this->assertEquals($ids, array_unique($ids));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_archived_message_has_no_archive_action() {
        $xpath = $this->render(array($this->message(1), $this->message(2, 'Archive')), 1, array('conversation_archive_folder' => 'Archive'));
        $this->assertEquals(0, $xpath->query('//*[@data-conversation-action="archive"]')->length);
        $this->assertEquals('Archive', $xpath->query('//*[@class="conversation_folder"]')->item(0)->textContent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_links_use_the_configured_page_parameter() {
        $file = array('part' => '2', 'name' => 'a&b.pdf', 'size' => '2 KB', 'type' => 'application');
        $xpath = $this->render(array($this->message(1), $this->message(2, 'INBOX', '', array('attachments' => array($file)))), 1, array('page_param_name' => 'cypht_page'));
        $source = $xpath->query('//a[contains(@href, "message_source")]')->item(0)->getAttribute('href');
        $this->assertEquals('?cypht_page=message_source&imap_msg_uid=2&imap_server_id=srv1&imap_folder='.bin2hex('INBOX'), $source);
        $attachment = $xpath->query('//*[contains(@class, "download_link")]/a')->item(0);
        $this->assertEquals('?cypht_page=message&list_path=imap_srv1_'.bin2hex('INBOX').'&uid=2&imap_download_message=1&imap_msg_part=2', $attachment->getAttribute('data-src'));
        $this->assertEquals('a&b.pdf', $attachment->getAttribute('title'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_content_is_escaped() {
        $evil = '<img src=x onerror=alert(1)>';
        $xpath = $this->render(array($this->message(1), $this->message(2, 'INBOX', '', array(
            'from' => '"'.$evil.'" <bob@x.com>',
            'subject' => $evil,
            'preview_msg' => $evil,
            'body' => array('text' => '<p>ok</p><script>alert(1)</script><img src="x" onerror="alert(1)">', 'subtype' => 'html'),
        ))), 1);
        $this->assertEquals(0, $xpath->query('//script')->length);
        $this->assertEquals(0, $xpath->query('//@onerror')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_own_messages_are_never_unread() {
        $xpath = $this->render(array($this->message(1), $this->message(2, 'Sent', '', array('own' => true)), $this->message(3, 'INBOX', '')), 1);
        $this->assertContains('is_own', $this->classes($xpath, 2));
        $this->assertNotContains('is_unread', $this->classes($xpath, 2));
        $this->assertContains('is_unread', $this->classes($xpath, 3));
        $buttons = '//article[@data-uid="%d"]//*[@data-conversation-action="read" or @data-conversation-action="unread"]';
        $this->assertSame(0, $xpath->query(sprintf($buttons, 2))->length);
        $this->assertSame(2, $xpath->query(sprintf($buttons, 3))->length);
    }
}
