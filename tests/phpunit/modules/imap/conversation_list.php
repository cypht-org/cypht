<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_Conversation_List extends TestCase {

    public function setUp(): void {
        require_once __DIR__.'/../../helpers.php';
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/core/message_list_functions.php';
        require_once APP_PATH.'modules/core/output_modules.php';
        require_once APP_PATH.'modules/imap/functions.php';
        require_once APP_PATH.'modules/imap/output_modules.php';
        require_once APP_PATH.'modules/imap/handler_modules.php';
    }

    private function message($extra = array()) {
        return array_merge(array(
            'uid' => 4,
            'flags' => '\Seen',
            'internal_date' => 'Mon, 01 Dec 2025 10:00:00 +0000',
            'date' => 'Mon, 01 Dec 2025 10:00:00 +0000',
            'from' => 'Bob <bob@x.com>',
            'to' => 'Alice <alice@x.com>',
            'subject' => 'Re: Planning',
            'content-type' => 'text/plain',
            'timestamp' => 0,
            'x_auto_bcc' => '',
            'message_id' => '<c@x.com>',
            'in_reply_to' => '<b@x.com>',
            'references' => '<a@x.com> <b@x.com>',
            'preview_msg' => 'See you tomorrow',
            'server_id' => 'srv1',
            'server_name' => 'Work',
            'folder' => '494e424f58',
        ), $extra);
    }

    private function row($message, $vars = array(), $path = 'imap_srv1_494e424f58') {
        $mod = new Hm_Output_Test(array_merge(array('list_path' => $path), $vars), array());
        prepare_imap_message_list(array($message), $mod, $path);
        $list = $mod->module_output()['formatted_message_list'];
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><table>'.reset($list)[0].'</table>');
        return (new DOMXPath($doc))->query('//tr')->item(0);
    }

    private function run_handler($path, $enabled = true, $page = 'message_list', $modes = array()) {
        $test = new Handler_Test('conversation_list', 'imap');
        $test->user_config = array('conversation_view_setting' => $enabled, 'conversation_list_modes' => $modes);
        $test->get = $path === null ? array() : array('list_path' => $path);
        $test->prep();
        Hm_Handler_Modules::add($page, 'conversation_list', false, false, false, true, 'imap');
        $test->module_exec->page = $page;
        $test->module_exec->run_handler_modules($test->req_obj, $test->ses_obj, $page);
        return $test->module_exec->handler_response;
    }

    private function filters($vars = array()) {
        $test = new Output_Test('imap_custom_controls', 'imap');
        $test->handler_response = array_merge(array('custom_list_controls_type' => 'remove'), $vars);
        $doc = new DOMDocument();
        @$doc->loadHTML($test->run()->output_data['custom_list_controls']);
        $options = (new DOMXPath($doc))->query('//select[@name="filter"]/option');
        return array_map(function ($option) { return $option->getAttribute('value'); }, iterator_to_array($options));
    }

    private function part($type, $name, $fields = array()) {
        return array_merge(array('type' => $type, 'subtype' => 'x', 'attributes' => array('name' => $name), 'id' => false, 'size' => '2048'), $fields);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_list_is_unchanged_when_the_setting_is_off() {
        $res = $this->run_handler('imap_srv1_494e424f58', false);
        $this->assertArrayNotHasKey('conversation_list', $res);
        $this->assertArrayNotHasKey('message_list_class', $res);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_folder_page_is_grouped() {
        $res = $this->run_handler('imap_srv1_494e424f58');
        $this->assertTrue($res['conversation_list']);
        $this->assertSame('conversation_list', $res['message_list_class']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_combined_page_is_grouped() {
        $res = $this->run_handler('combined_inbox');
        $this->assertTrue($res['conversation_list']);
        $this->assertSame('conversation_list conversation_list_combined', $res['message_list_class']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_other_lists_are_not_grouped() {
        foreach (array('feeds', 'feeds_1', 'github_all', 'imap_', null) as $path) {
            $this->assertArrayNotHasKey('conversation_list', $this->run_handler($path), var_export($path, true));
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ajax_page_is_grouped_without_a_list_class() {
        $res = $this->run_handler(null, true, 'ajax_imap_folder_display');
        $this->assertTrue($res['conversation_list']);
        $this->assertArrayNotHasKey('message_list_class', $res);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_each_list_has_its_own_mode() {
        $inbox = 'imap_srv1_494e424f58';
        $res = $this->run_handler($inbox, true, 'message_list', array($inbox => false));
        $this->assertArrayNotHasKey('conversation_list', $res);
        $this->assertSame('conversation', $res['conversation_list_toggle']);
        $res = $this->run_handler('unread', false, 'message_list', array('unread' => true));
        $this->assertTrue($res['conversation_list']);
        $this->assertSame('list', $res['conversation_list_toggle']);
        $this->assertArrayNotHasKey('conversation_list', $this->run_handler($inbox, false, 'message_list', array('unread' => true)));
        $this->assertArrayNotHasKey('conversation_list_toggle', $this->run_handler('feeds'));
        $this->assertArrayNotHasKey('conversation_list_toggle', $this->run_handler($inbox, true, 'ajax_imap_folder_display'));
        $this->assertTrue($this->run_handler($inbox, false, 'ajax_imap_tag_data', array('tag' => true))['conversation_list']);
    }

    private function change_mode($post, $user_config = array()) {
        $test = new Handler_Test('process_conversation_list_mode', 'imap');
        $test->post = $post;
        $test->user_config = $user_config;
        $handler = $test->run();
        return array($handler->handler_response['conversation_list_mode'] ?? null, $handler->user_config->get('conversation_list_modes'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_mode_is_saved_when_it_differs_from_the_setting() {
        $this->assertSame(array(true, array('unread' => true)), $this->change_mode(array('list_path' => 'unread', 'conversation_view' => true)));
        $this->assertSame(array(false, array('sent' => true)), $this->change_mode(array('list_path' => 'unread', 'conversation_view' => false), array('conversation_list_modes' => array('unread' => true, 'sent' => true))));
        $this->assertSame(array(false, array('unread' => false)), $this->change_mode(array('list_path' => 'unread', 'conversation_view' => false), array('conversation_view_setting' => true)));
        $this->assertNull($this->change_mode(array('list_path' => 'unread'))[0]);
        $this->assertNull($this->change_mode(array('conversation_view' => true))[0]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_mode_button() {
        $test = new Output_Test('conversation_list_toggle', 'imap');
        $this->assertArrayNotHasKey('list_view_control', $test->run()->output_data);
        $test->handler_response = array('conversation_list_toggle' => 'list');
        $button = $test->run()->output_data['list_view_control'];
        $this->assertStringContainsString('data-mode="list" title="Show as messages"', $button);
        $test->handler_response = array('conversation_list_toggle' => 'conversation');
        $this->assertStringContainsString('data-mode="conversation" title="Show as conversations"', $test->run()->output_data['list_view_control']);

        $test = new Output_Test('message_list_heading', 'core');
        $test->handler_response = array('list_path' => 'unread', 'list_view_control' => $button);
        $this->assertStringContainsString($button, implode('', $test->run()->output_response));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_key_is_the_same_in_every_folder() {
        $root = array('message_id' => '<a@x.com>');
        $reply = array('message_id' => '<b@x.com>', 'in_reply_to' => '<a@x.com>', 'references' => '<a@x.com>');
        $answer = array('message_id' => '<c@x.com>', 'in_reply_to' => '<b@x.com>', 'references' => '<a@x.com> <b@x.com>');
        $key = conversation_key(array($root, $reply, $answer));
        $this->assertSame(md5('<a@x.com>'), $key);
        $this->assertSame($key, conversation_key(array($answer)));
        $this->assertSame($key, conversation_key(array($reply, $answer, array('message_id' => '<z@x.com>', 'in_reply_to' => '<b@x.com>'))));
        $this->assertSame(md5('T1'), conversation_key(array($root + array('thread' => 'T1'), $reply)));
        $this->assertSame('', conversation_key(array(array('subject' => 'x'))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_row_data_color_follows_the_displayed_contact() {
        $bob = conversation_avatar_hue('bob@x.com');
        $alice = conversation_avatar_hue('alice@x.com');
        $this->assertNotSame($bob, $alice);
        $this->assertSame($bob, conversation_avatar_hue(' BOB@x.com '));
        $this->assertSame($bob, conversation_row_data($this->message())['hue']);
        $this->assertSame($alice, conversation_row_data($this->message(), true)['hue']);
        $this->assertIsInt(conversation_row_data(array())['hue']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_rows_carry_the_thread_only_in_conversation_lists() {
        $row = $this->row($this->message(array('conversation' => 'k1')));
        $this->assertFalse($row->hasAttribute('data-thread'));
        $this->assertFalse($row->hasAttribute('data-hue'));

        $row = $this->row($this->message(array('conversation' => 'k1')), array('conversation_list' => true));
        $this->assertSame('k1', $row->getAttribute('data-thread'));
        $this->assertSame((string) conversation_avatar_hue('bob@x.com'), $row->getAttribute('data-hue'));
        $this->assertSame('c@x.com', $row->getAttribute('data-msg-id'));
        $this->assertSame('4', $row->getAttribute('data-uid'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_sent_rows_use_the_recipient() {
        $row = $this->row($this->message(), array('conversation_list' => true), 'sent');
        $this->assertSame((string) conversation_avatar_hue('alice@x.com'), $row->getAttribute('data-hue'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_rows_keep_the_same_layout_with_every_list_style() {
        foreach (array(array('news_list_style' => true), array('is_mobile' => true)) as $vars) {
            $this->assertStringContainsString('news_cell', $this->row($this->message(), $vars)->ownerDocument->saveHTML());
            $html = $this->row($this->message(), $vars + array('conversation_list' => true))->ownerDocument->saveHTML();
            $this->assertStringNotContainsString('news_cell', $html);
            $this->assertStringContainsString('See you tomorrow', $html);
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_row_data_is_escaped() {
        $row = $this->row($this->message(array('message_id' => '<a"onclick="alert(1)@x.com>', 'conversation' => '"onclick="alert(1)')), array('conversation_list' => true));
        $this->assertFalse($row->hasAttribute('onclick'));

        $mod = new Hm_Output_Test(array(), array());
        $res = message_list_row(array(), 'imap_1_2_3', 'email', $mod, '', '', '', array('thread' => '"><b>'));
        $this->assertStringContainsString('data-thread="&quot;&gt;&lt;b&gt;"', $res[0]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_read_filters_are_left_out_for_own_mail() {
        $all = array('all', 'unseen', 'seen', 'flagged', 'unflagged', 'answered', 'unanswered');
        $this->assertSame($all, $this->filters());
        $this->assertSame(array('all', 'flagged', 'unflagged', 'answered', 'unanswered'), $this->filters(array('conversation_list_own' => true)));
        $this->assertContains('unseen', $this->filters(array('conversation_list_own' => true, 'list_filter' => 'unseen')));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_own_mail_lists() {
        foreach (array('imap_srv1_'.bin2hex('Sent'), 'imap_srv1_'.bin2hex('INBOX.Sent Items'), 'imap_srv1_'.bin2hex('Drafts'), 'sent', 'drafts') as $path) {
            $res = $this->run_handler($path);
            $this->assertTrue($res['conversation_list_own'], $path);
            $this->assertStringContainsString('conversation_list_own', $res['message_list_class'], $path);
        }
        foreach (array('imap_srv1_494e424f58', 'imap_srv1_'.bin2hex('Presentations'), 'combined_inbox') as $path) {
            $res = $this->run_handler($path);
            $this->assertFalse($res['conversation_list_own'], $path);
            $this->assertStringNotContainsString('conversation_list_own', $res['message_list_class'], $path);
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_own_mail_folder_follows_the_special_folders() {
        $specials = array('sent' => "Envoy\u{e9}s", 'draft' => 'Brouillons', 'trash' => 'Corbeille');
        $this->assertTrue(is_own_mail_folder("Envoy\u{e9}s", $specials));
        $this->assertTrue(is_own_mail_folder('Brouillons', $specials));
        $this->assertFalse(is_own_mail_folder('Corbeille', $specials));
        $this->assertFalse(is_own_mail_folder('', array('sent' => '')));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_own_mail_rows_show_the_recipient() {
        $vars = array('conversation_list' => true, 'conversation_list_own' => true);
        $row = $this->row($this->message(), $vars, false);
        $this->assertSame((string) conversation_avatar_hue('alice@x.com'), $row->getAttribute('data-hue'));
        $this->assertStringContainsString('Alice', $row->textContent);
        $this->assertStringContainsString('[No Recipient]', $this->row($this->message(array('to' => '')), $vars, false)->textContent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_rows_list_their_attachments() {
        $msg = $this->message(array('attachments' => array(array('part' => '0.2', 'name' => 'a "b" <c>.pdf', 'size' => '2 KB', 'type' => 'application'))));
        $this->assertFalse($this->row($msg)->hasAttribute('data-attachments'));
        $this->assertFalse($this->row($this->message(), array('conversation_list' => true))->hasAttribute('data-attachments'));

        $files = json_decode($this->row($msg, array('conversation_list' => true))->getAttribute('data-attachments'), true);
        $this->assertCount(1, $files);
        $this->assertSame('a "b" <c>.pdf', $files[0]['name']);
        $this->assertSame('file-earmark-pdf', $files[0]['icon']);
        parse_str(ltrim($files[0]['url'], '?'), $params);
        $this->assertEquals(array('page' => 'message', 'list_path' => 'imap_srv1_494e424f58', 'uid' => '4', 'imap_download_message' => '1', 'imap_msg_part' => '0.2'), $params);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_attachments_of_a_message() {
        $struct = array(array('type' => 'multipart', 'subs' => array(
            '0.1' => array('type' => 'text', 'subtype' => 'plain', 'file_attributes' => false, 'size' => '10'),
            '0.2' => $this->part('application', 'a.pdf', array('file_attributes' => array('attachment' => array('filename', 'a.pdf')))),
            '0.3' => $this->part('text', 'b.csv', array('md5' => array('attachment', array('filename', 'b.csv')), 'file_attributes' => false)),
            '0.4' => $this->part('image', 'logo.png', array('id' => '<logo@x>', 'file_attributes' => array('inline' => array('filename', 'logo.png')))),
            '0.5' => $this->part('application', 'c.pdf', array('file_attributes' => array('inline' => array('filename', 'c.pdf')))),
            '0.6' => array('type' => 'text', 'subtype' => 'html', 'md5' => array('inline', false), 'size' => '10'),
        )));
        $this->assertSame(array('a.pdf', 'b.csv', 'logo.png', 'c.pdf'), array_column(conversation_attachments($struct, 4), 'name'));
        $this->assertSame(array('a.pdf', 'b.csv', 'c.pdf'), array_column(conversation_attachments($struct, 4, false), 'name'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_attachment_icons() {
        $icon = function ($name, $type = 'application') { return conversation_attachment_icon(array('name' => $name, 'type' => $type)); };
        $this->assertSame('file-earmark-word', $icon('A.DOCX'));
        $this->assertSame('file-earmark-spreadsheet', $icon('a.csv', 'text'));
        $this->assertSame('file-earmark-image', $icon('a.png', 'image'));
        $this->assertSame('file-earmark', $icon('unknown'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_heading_receives_the_list_class() {
        $test = new Output_Test('message_list_heading', 'core');
        $test->handler_response = array('list_path' => 'combined_inbox', 'message_list_class' => 'conversation_list');
        $this->assertStringContainsString('class="message_list p-0 combined_inbox_list conversation_list"', implode('', $test->run()->output_response));
        $test->handler_response = array('list_path' => 'combined_inbox');
        $this->assertStringContainsString('class="message_list p-0 combined_inbox_list"', implode('', $test->run()->output_response));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_rows_describe_the_messages_of_other_folders() {
        $related = array(
            'uid' => 12, 'folder' => 'Sent', 'from' => 'Alice <alice@x.com>', 'message_id' => '<d@x.com>', 'date' => 'Mon, 01 Dec 2025 11:00:00 +0000',
            'attachments' => array(array('part' => '2', 'name' => 'plan.pdf', 'size' => '2 KB', 'type' => 'application')),
        );
        $msg = $this->message(array('conversation' => 'abc', 'conversation_related' => array($related), 'conversation_more' => true));
        $this->assertFalse($this->row($msg)->hasAttribute('data-related'));

        $row = $this->row($msg, array('conversation_list' => true));
        $this->assertSame('abc', $row->getAttribute('data-thread'));
        $this->assertSame('1', $row->getAttribute('data-more'));
        $data = json_decode($row->getAttribute('data-related'), true);
        $this->assertCount(1, $data);
        $this->assertSame(array('d@x.com', 'Alice', 1764586800), array($data[0]['id'], $data[0]['name'], $data[0]['time']));
        $this->assertSame(conversation_avatar_hue('alice@x.com'), $data[0]['hue']);
        parse_str(ltrim($data[0]['files'][0]['url'], '?'), $params);
        $this->assertSame(array('imap_srv1_'.bin2hex('Sent'), '12'), array($params['list_path'], $params['uid']));

        $own = json_decode($this->row($msg, array('conversation_list' => true, 'conversation_list_own' => true))->getAttribute('data-related'), true);
        $this->assertSame('', $own[0]['name']);
    }

    private function title_links($module, $vars) {
        $test = new Output_Test($module, 'core');
        $test->handler_response = array_merge(array(
            'list_path' => 'imap_srv1_53656e74',
            'mailbox_list_title' => array('IMAP', 'Work', 'Sent', 'Page 1'),
            'mailbox_list_links' => array(
                array('label' => 'Work & "Co"', 'path' => 'imap_srv1_494e424f58'),
                array('label' => 'Sent', 'path' => 'imap_srv1_53656e74')
            )
        ), $vars);
        $doc = new DOMDocument();
        @$doc->loadHTML($test->run()->output_response[0]);
        $xpath = new DOMXPath($doc);
        $class = $module === 'message_list_heading' ? 'mailbox_list_title' : 'content_title';
        $title = $xpath->query('//div[contains(@class, "'.$class.'")]')->item(0);
        $links = array();
        foreach ($xpath->query('.//a', $title) as $link) {
            $links[$link->textContent] = $link->getAttribute('href');
        }
        return array($links, $title->textContent);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_list_title_links() {
        $expected = array(
            'Work & "Co"' => '?page=message_list&list_path=imap_srv1_494e424f58',
            'Sent' => '?page=message_list&list_path=imap_srv1_53656e74'
        );
        $this->assertSame(array($expected, 'Work & "Co"Sent'), $this->title_links('message_list_heading', array('list_page' => 1)));
        $this->assertSame(array($expected, 'Work & "Co"SentPage 2'), $this->title_links('message_list_heading', array('list_page' => 2)));
        $this->assertSame(array(array(), 'IMAPWorkSentPage 1'), $this->title_links('message_list_heading', array('mailbox_list_links' => array())));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_list_title_shows_the_account_type() {
        $links = array(
            array('label' => 'Work', 'path' => 'imap_srv1_494e424f58', 'type' => 'Exchange', 'account' => 'me@work.test'),
            array('label' => 'Sent', 'path' => 'imap_srv1_53656e74')
        );
        foreach (array('message_list_heading', 'message_start') as $module) {
            $this->assertStringContainsString('WorkExchangeSent', $this->title_links($module, array('mailbox_list_links' => $links))[1]);
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_title_links_keep_the_list_state() {
        list($links) = $this->title_links('message_start', array('list_page' => 2, 'list_filter' => 'flagged', 'list_sort' => '-from'));
        $this->assertSame('?page=message_list&list_path=imap_srv1_494e424f58', $links['Work & "Co"']);
        $this->assertSame('?page=message_list&list_path=imap_srv1_53656e74&list_page=2&filter=flagged&sort=-from', $links['Sent']);
        list($links) = $this->title_links('message_start', array('list_parent' => 'flagged'));
        $this->assertSame(array('Flagged', 'Work & "Co"', 'Sent'), array_keys($links));
    }
}
