<?php

use PHPUnit\Framework\TestCase;
use garethp\ews\API\ExchangeWebServices;
use garethp\ews\API\NTLMSoapClient;
use garethp\ews\MailAPI;

class Hm_Test_IMAP_Conversation_Accounts extends TestCase {

    public function setUp(): void {
        if (!defined('IMAP_TEST')) {
            define('IMAP_TEST', true);
        }
        require_once __DIR__.'/../../helpers.php';
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/core/message_list_functions.php';
        require_once APP_PATH.'modules/core/output_modules.php';
        require_once APP_PATH.'modules/imap/functions.php';
        require_once APP_PATH.'modules/imap/output_modules.php';
        require_once APP_PATH.'modules/imap/hm-imap-bodystructure.php';
        require_once APP_PATH.'modules/imap/hm-jmap.php';
        require_once APP_PATH.'modules/imap/hm-ews.php';
        require_once APP_PATH.'modules/core/hm-mailbox.php';
        require_once APP_PATH.'modules/imap/hm-conversations.php';
    }

    private function inject($object, $values) {
        foreach ($values as $name => $value) {
            (new ReflectionProperty($object, $name))->setValue($object, $value);
        }
        return $object;
    }

    private function mailbox($type, $connection) {
        $mailbox = new Hm_Mailbox('srv1', new Hm_Mock_Config(), new Hm_Mock_Session(), array('type' => $type));
        $mailbox->set_connection($connection);
        return $mailbox;
    }

    private function jmap($emails, &$requests) {
        $api = new class($emails, $requests) {
            public $format = 'json';
            private $emails;
            private $requests;
            public function __construct($emails, &$requests) {
                $this->emails = $emails;
                $this->requests = &$requests;
            }
            public function command($url, $headers, $post, $body) {
                $calls = json_decode($body, true)['methodCalls'];
                $this->requests[] = $calls;
                return array('methodResponses' => array_map(function ($call) {
                    if ($call[0] === 'Email/query') {
                        return array($call[0], array('ids' => array_reverse(array_column($this->emails, 'id')), 'total' => 7), $call[2]);
                    }
                    $list = $call[0] === 'Mailbox/get' ? array(array('totalEmails' => 3, 'unreadEmails' => 0)) : $this->emails;
                    return array($call[0], array('list' => $list), $call[2]);
                }, $calls));
            }
        };
        return $this->inject(new Hm_JMAP(), array(
            'api' => $api,
            'api_url' => 'https://example.com/jmap/',
            'account_id' => 'acc',
            'state' => 'authenticated',
            'folder_list' => array(
                'INBOX' => array('id' => 'm1', 'role' => 'inbox'),
                'Sent' => array('id' => 'm2', 'role' => 'sent'),
                'Deleted' => array('id' => 'm3', 'role' => 'trash'),
                'Drafts' => array('id' => 'm4', 'role' => 'drafts'),
            ),
        ));
    }

    private function email($id, $mailbox, $extra = array()) {
        return array_merge(array(
            'id' => $id,
            'mailboxIds' => array($mailbox => true),
            'receivedAt' => '2025-12-01T10:00:00Z',
            'sentAt' => '2025-12-01T10:00:00Z',
            'size' => 900,
            'keywords' => array('$seen' => true),
            'subject' => 'Planning',
            'from' => array(array('name' => 'Dupont, Bob', 'email' => 'bob@x.com')),
            'to' => array(array('name' => null, 'email' => 'alice@x.com')),
            'messageId' => array($id.'@x.com'),
            'inReplyTo' => null,
            'references' => null,
            'preview' => 'See you tomorrow',
            'bodyStructure' => $this->part('text/plain', '1'),
        ), $extra);
    }

    private function part($type, $id, $extra = array()) {
        return array_merge(array('partId' => $id, 'blobId' => 'b'.$id, 'type' => $type, 'name' => null, 'size' => 2048, 'charset' => null, 'disposition' => null, 'cid' => null), $extra);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_message_list() {
        $requests = array();
        $structure = $this->part('multipart/mixed', null, array('subParts' => array(
            $this->part('text/html', '1'),
            $this->part('image/png', '2', array('name' => 'logo.png', 'disposition' => 'inline', 'cid' => 'logo')),
            $this->part('application/pdf', '3', array('name' => 'report.pdf', 'disposition' => 'attachment')),
        )));
        $jmap = $this->jmap(array($this->email('e2', 'm1', array('inReplyTo' => array('e1@x.com'), 'references' => array('e0@x.com', 'e1@x.com'), 'bodyStructure' => $structure))), $requests);
        $list = $this->mailbox('jmap', $jmap)->get_message_list('INBOX', array('e2'), true, true);

        $this->assertSame(array('e2'), array_keys($list));
        $this->assertSame('<e2@x.com>', $list['e2']['message_id']);
        $this->assertSame('<e1@x.com>', $list['e2']['in_reply_to']);
        $this->assertSame('<e0@x.com> <e1@x.com>', $list['e2']['references']);
        $this->assertSame('See you tomorrow', $list['e2']['preview_msg']);
        $this->assertSame('"Dupont, Bob" <bob@x.com>', $list['e2']['from']);
        $this->assertSame('alice@x.com', $list['e2']['to']);
        $this->assertSame(array(array('part' => '3', 'name' => 'report.pdf', 'size' => '2.05 KB', 'type' => 'application')), $list['e2']['attachments']);
        $this->assertSame(array(), $jmap->get_message_list(array()));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_conversation_page() {
        $requests = array();
        $emails = array($this->email('e1', 'm1'), $this->email('e2', 'm1'));
        $mailbox = $this->mailbox('jmap', $this->jmap($emails, $requests));
        list($total, $messages) = $mailbox->get_conversation_page('INBOX', 'ARRIVAL', true, 'UNSEEN', 20, 10);

        $this->assertSame(7, $total);
        $this->assertSame(array('e2', 'e1'), array_keys($messages));
        $this->assertSame(bin2hex('INBOX'), $messages['e1']['folder']);
        $calls = end($requests);
        $this->assertSame(array('Email/query', 'Email/get'), array_column($calls, 0));
        $this->assertTrue($calls[0][1]['collapseThreads']);
        $this->assertSame(array(20, 10), array($calls[0][1]['position'], $calls[0][1]['limit']));
        $this->assertSame('$seen', $calls[0][1]['filter']['notKeyword']);
        $this->assertSame('gcp', $calls[1][1]['#ids']['resultOf']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_conversation() {
        $requests = array();
        $emails = array($this->email('e1', 'm2'), $this->email('e2', 'm1'), $this->email('e3', 'm3'), $this->email('e4', 'm4'));
        $mailbox = $this->mailbox('jmap', $this->jmap($emails, $requests));
        $messages = (new Hm_Conversations($mailbox, array('trash' => 'Drafts')))->get_messages('INBOX', 'e2');

        $this->assertSame(array('e2' => 'INBOX', 'e1' => 'Sent'), array_column($messages, 'folder', 'uid'));
        $this->assertCount(1, $requests);
        $this->assertSame(array('Email/get', 'Thread/get', 'Email/get'), array_column($requests[0], 0));
        $this->assertSame(array('e2'), $requests[0][0][1]['ids']);

        $in_trash = (new Hm_Conversations($mailbox))->get_messages('Deleted', 'e3');
        $this->assertSame('Deleted', $in_trash[0]['folder']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_related_messages() {
        $requests = array();
        $emails = array($this->email('e1', 'm2', array('threadId' => 't1')), $this->email('e2', 'm1', array('threadId' => 't1')), $this->email('e3', 'm3', array('threadId' => 't1')));
        $mailbox = $this->mailbox('jmap', $this->jmap($emails, $requests));
        $related = $mailbox->get_conversation_messages('INBOX', array('e2', 'e9'), array('e2', 'e9'));

        $this->assertSame(array('Sent' => 'e1'), array_column($related, 'uid', 'folder'));
        $this->assertSame('t1', reset($related)['thread']);
        $this->assertCount(1, $requests);
        $this->assertSame(array('e2', 'e9'), $requests[0][0][1]['ids']);
        $this->assertFalse($mailbox->get_threads('INBOX', 100));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_imap_threads_depend_on_the_folder_size() {
        $connection = new class {
            public $selected_mailbox = array('name' => 'INBOX', 'detail' => array('exists' => '12'));
            public $extensions = array('SORT');
            public function is_supported($name) {
                return in_array($name, $this->extensions);
            }
            public function get_threads() {
                return array(array('1', '2'));
            }
        };
        $mailbox = $this->mailbox('imap', $connection);
        $this->assertSame(array(array('1', '2')), $mailbox->get_threads('INBOX', 12));
        $this->assertFalse($mailbox->get_threads('INBOX', 11));
        $this->assertFalse($mailbox->get_conversation_messages('INBOX', array('1')));
        $connection->extensions = array('X-GM-EXT-1');
        $this->assertSame(array(array('1', '2')), $mailbox->get_threads('INBOX', 12));
        $connection->extensions = array();
        $this->assertFalse($mailbox->get_threads('INBOX', 12));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_imap_sort_without_the_extension_fetches_the_folder_once() {
        $connection = new class {
            public $selected_mailbox = array('name' => 'INBOX', 'detail' => array('exists' => '3'));
            public $calls = array();
            public function is_supported($name) {
                return false;
            }
            public function sort_by_fetch(...$args) {
                $this->calls[] = array('sort_by_fetch', $args);
                return array('3', '1');
            }
            public function search(...$args) {
                $this->calls[] = array('search', $args);
                return array('1', '3');
            }
        };
        $mailbox = $this->mailbox('imap', $connection);
        $this->assertSame(array('3', '1'), $mailbox->search('INBOX', 'ALL', array(), 'ARRIVAL', true));
        $this->assertSame(array(array('sort_by_fetch', array('ARRIVAL', true, 'UNDELETED'))), $connection->calls);

        $connection->calls = array();
        $mailbox->search('INBOX', 'UNSEEN', array(array('TEXT', 'plan')), 'ARRIVAL', true);
        $this->assertSame(array('search', 'sort_by_fetch'), array_column($connection->calls, 0));
        $this->assertSame('1,3', $connection->calls[1][1][3]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_special_folders() {
        $requests = array();
        $jmap = $this->jmap(array(), $requests);
        $this->assertSame(array('inbox' => 'INBOX', 'sent' => 'Sent', 'trash' => 'Deleted', 'drafts' => 'Drafts'), $jmap->get_special_use_mailboxes());
        $this->assertSame(array('sent' => 'Sent'), $jmap->get_special_use_mailboxes('sent'));
    }

    private function jmap_server($respond, &$requests, $values = array()) {
        $api = new class($respond, $requests) {
            public $format = 'json';
            public $last_status = 200;
            public $last_location = false;
            private $respond;
            private $requests;
            public function __construct($respond, &$requests) {
                $this->respond = $respond;
                $this->requests = &$requests;
            }
            public function command($url, $headers, $post, $body, $method = false) {
                $calls = $body ? json_decode($body, true)['methodCalls'] : array();
                $this->requests[] = array($url, $calls);
                list($this->last_status, $this->last_location, $res) = call_user_func($this->respond, $url, $calls) + array(200, false, array());
                return $res;
            }
        };
        return $this->inject(new Hm_JMAP(), array_merge(array('api' => $api), $values));
    }

    private function jmap_session($values = array()) {
        return array_merge(array(
            'api_url' => 'https://93.184.215.14/jmap/',
            'download_url' => 'https://93.184.215.14/download/{accountId}/{blobId}/{name}?type={type}',
            'account_id' => 'acc',
            'state' => 'authenticated',
        ), $values);
    }

    private function jmap_reply($calls, $mailboxes) {
        return array(200, false, array('methodResponses' => array_map(function ($call) use ($mailboxes) {
            $args = $call[1];
            if ($call[0] === 'Mailbox/get') {
                $list = $args['ids'] === null ? $mailboxes : array_values(array_filter($mailboxes, function ($box) use ($args) { return in_array($box['id'], $args['ids'], true); }));
                return array($call[0], array('list' => $list), $call[2]);
            }
            if ($call[0] === 'Email/set') {
                return array($call[0], array('updated' => isset($args['update']) ? array_fill_keys(array_keys($args['update']), null) : null, 'destroyed' => $args['destroy'] ?? null), $call[2]);
            }
            return array($call[0], array('list' => array()), $call[2]);
        }, $calls)));
    }

    private function jmap_mailboxes() {
        return array(
            array('id' => 'm1', 'name' => 'Inbox', 'role' => 'inbox', 'parentId' => null, 'totalEmails' => 3, 'unreadEmails' => 1),
            array('id' => 'm2', 'name' => 'Sent Items', 'role' => 'sent', 'parentId' => null, 'totalEmails' => 1, 'unreadEmails' => 0),
        );
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_single_part_message() {
        $requests = array();
        $jmap = $this->jmap_server(function ($url, $calls) {
            if (!$calls) {
                return array(200, false, "Subject: Invoice\r\n\r\nHello");
            }
            $props = $calls[0][1]['properties'] ?? array();
            if (in_array('bodyStructure', $props, true)) {
                $email = array('bodyStructure' => $this->part('text/plain', '0'));
            } elseif (in_array('bodyValues', $props, true)) {
                $email = array('bodyValues' => array('0' => array('value' => 'Hello')));
            } elseif (in_array('blobId', $props, true)) {
                $email = array('blobId' => 'raw1');
            } else {
                return $this->jmap_reply($calls, $this->jmap_mailboxes());
            }
            return array(200, false, array('methodResponses' => array(array($calls[0][0], array('list' => array($email)), $calls[0][2]))));
        }, $requests, $this->jmap_session());

        $struct = $jmap->get_message_structure('e1');
        $this->assertSame(array(1), array_keys($struct));
        $this->assertSame(array(1, 'Hello'), $jmap->get_first_message_part('e1', 'text', 'plain', $struct));
        $this->assertSame('Hello', $jmap->get_message_content('e1', '1'));
        $this->assertSame("Subject: Invoice\r\n\r\nHello", $jmap->get_message_content('e1', 0));
        $this->assertStringContainsString('/download/acc/raw1/message', end($requests)[0]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_message_action_status() {
        $requests = array();
        $jmap = $this->jmap_server(function ($url, $calls) {
            return $this->jmap_reply($calls, $this->jmap_mailboxes());
        }, $requests, $this->jmap_session());
        $mailbox = $this->mailbox('jmap', $jmap);

        $this->assertSame(array('status' => true, 'responses' => array()), $mailbox->message_action('INBOX', 'READ', array('e1', 'e2')));
        $this->assertSame(array('status' => true, 'responses' => array(array('oldUid' => 'e1', 'newUid' => 'e1'))), $jmap->message_action('MOVE', 'e1', 'Sent Items'));
        $this->assertTrue($jmap->message_action('DELETE', array('e1', 'e2'))['status']);
        $this->assertSame(array('status' => false, 'responses' => array()), $jmap->message_action('EXPUNGE', array('e1')));

        $sets = array_values(array_filter(array_column(array_column($requests, 1), 0), function ($call) { return $call[0] === 'Email/set'; }));
        $this->assertCount(3, $sets);
        $this->assertSame(array('mailboxIds' => array('m2' => true)), $sets[1][1]['update']['e1']);
        $this->assertSame(array('e1', 'e2'), $sets[2][1]['destroy']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_unknown_folder() {
        $requests = array();
        $jmap = $this->jmap_server(function ($url, $calls) {
            return $this->jmap_reply($calls, $this->jmap_mailboxes());
        }, $requests, $this->jmap_session());
        $mailbox = $this->mailbox('jmap', $jmap);

        $this->assertFalse($mailbox->select_folder('Scheduled'));
        $this->assertTrue($mailbox->select_folder('Sent Items'));
        $this->assertSame(1, $jmap->folder_state['messages']);
        $this->assertSame('Sent Items', $jmap->selected_mailbox['detail']['name']);
        $ids = array_column(array_column(array_column(array_column($requests, 1), 0), 1), 'ids');
        $this->assertNotContains(array(false), $ids);

        $status = $jmap->get_mailbox_status('Scheduled');
        $this->assertSame(array(0, 0), array($status['messages'], $status['unseen']));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_jmap_session_redirect() {
        $session = array(
            'apiUrl' => 'https://93.184.215.14/jmap/',
            'downloadUrl' => 'https://93.184.215.14/download/{accountId}/{blobId}/{name}?type={type}',
            'uploadUrl' => 'https://93.184.215.14/upload/{accountId}/',
            'accounts' => array('acc' => array()),
        );
        $connect = function ($location, $status = 307) use ($session) {
            $requests = array();
            $jmap = $this->jmap_server(function ($url, $calls) use ($location, $status, $session) {
                if ($calls) {
                    return $this->jmap_reply($calls, $this->jmap_mailboxes());
                }
                return mb_strpos($url, '/.well-known/jmap') !== false ? array($status, $location, array()) : array(200, false, $session);
            }, $requests);
            return array($jmap->connect(array('username' => 'u', 'password' => 'p', 'server' => 'https://93.184.215.14')), array_column($requests, 0));
        };

        list($ok, $urls) = $connect('https://93.184.215.14/jmap/session');
        $this->assertTrue($ok);
        $this->assertSame(array('https://93.184.215.14/.well-known/jmap/', 'https://93.184.215.14/jmap/session', 'https://93.184.215.14/jmap/'), $urls);

        $this->assertSame(array(false, array('https://93.184.215.14/.well-known/jmap/')), $connect('https://93.184.215.15/jmap/session'));
        $this->assertSame(array(false, array('https://93.184.215.14/.well-known/jmap/')), $connect('http://93.184.215.14/jmap/session'));
        $this->assertSame(array(false, array('https://93.184.215.14/.well-known/jmap/')), $connect('https://93.184.215.14/jmap/session', 200));
        $this->assertSame(array(false, array('https://93.184.215.14/.well-known/jmap/')), $connect('https://10.0.0.1/jmap/session'));
    }

    private function ews($responses, &$requests) {
        $soap = new class($responses, $requests) extends NTLMSoapClient {
            private $responses;
            private $requests;
            public function __construct($responses, &$requests) {
                $this->responses = $responses;
                $this->requests = &$requests;
                SoapClient::__construct(dirname((new ReflectionClass(ExchangeWebServices::class))->getFileName(), 3).'/Resources/wsdl/services.wsdl', array(
                    'location' => 'https://example.com/', 'classmap' => garethp\ews\API\ClassMap::getClassMap(), 'trace' => 1
                ));
            }
            #[\ReturnTypeWillChange]
            public function __doRequest($request, $location, $action, $version, $one_way = 0, ?string $uriParserClass = null) {
                $name = basename($action);
                $this->requests[] = array($name, $request);
                $body = array_shift($this->responses[$name]);
                if ($name === 'FindConversation') {
                    return '<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'.
                        '<m:FindConversationResponse ResponseClass="Success" xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages" xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types">'.
                        '<m:ResponseCode>NoError</m:ResponseCode>'.$body.'</m:FindConversationResponse></s:Body></s:Envelope>';
                }
                return '<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'.
                    '<m:'.$name.'Response xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages" xmlns:t="http://schemas.microsoft.com/exchange/services/2006/types"><m:ResponseMessages>'.
                    $body.'</m:ResponseMessages></m:'.$name.'Response></s:Body></s:Envelope>';
            }
            public function getResponseCode() {
                return 200;
            }
        };
        $client = $this->inject(ExchangeWebServices::fromUsernameAndPassword('example.com', 'user', 'pass', array('version' => ExchangeWebServices::VERSION_2016)), array('soap' => $soap));
        return $this->inject(new Hm_EWS(), array('ews' => $client, 'api' => new MailAPI($client), 'authed' => true));
    }

    private function response($name, $content) {
        return '<m:'.$name.'ResponseMessage ResponseClass="Success"><m:ResponseCode>NoError</m:ResponseCode>'.$content.'</m:'.$name.'ResponseMessage>';
    }

    private function folder($id, $name) {
        return $this->response('GetFolder', '<m:Folders><t:Folder><t:FolderId Id="'.$id.'" ChangeKey="k"/><t:DisplayName>'.$name.'</t:DisplayName><t:TotalCount>2</t:TotalCount><t:UnreadCount>0</t:UnreadCount></t:Folder></m:Folders>');
    }

    private function message($id, $content) {
        return $this->response('GetItem', '<m:Items><t:Message><t:ItemId Id="'.$id.'" ChangeKey="k"/>'.$content.'</t:Message></m:Items>');
    }

    private function details($id, $extra = '', $attachments = '') {
        return $this->message($id, '<t:Subject>Planning</t:Subject><t:Body BodyType="HTML">&lt;style&gt;p {margin: 0}&lt;/style&gt;&lt;p&gt;See you&lt;/p&gt;&lt;p&gt;tomorrow &amp;amp; after&lt;/p&gt;</t:Body>'.$attachments.
            '<t:DateTimeReceived>2025-12-01T10:00:00Z</t:DateTimeReceived><t:Size>900</t:Size>'.$extra.'<t:IsDraft>false</t:IsDraft><t:DateTimeCreated>2025-12-01T10:00:00Z</t:DateTimeCreated>'.
            '<t:From><t:Mailbox><t:Name>Bob</t:Name><t:EmailAddress>bob@x.com</t:EmailAddress></t:Mailbox></t:From><t:InternetMessageId>&lt;'.$id.'@x.com&gt;</t:InternetMessageId><t:IsRead>true</t:IsRead>');
    }

    private function attachments() {
        $file = function ($id, $name, $type, $inline) {
            return '<t:FileAttachment><t:AttachmentId Id="'.$id.'"/><t:Name>'.$name.'</t:Name><t:ContentType>'.$type.'</t:ContentType><t:Size>2048</t:Size><t:IsInline>'.$inline.'</t:IsInline></t:FileAttachment>';
        };
        return '<t:Attachments>'.$file('a1', 'logo.png', 'image/png', 'true').$file('a2', 'report.pdf', 'application/pdf', 'false').'</t:Attachments>';
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ews_conversation() {
        $node = function ($id, $folder) {
            return '<t:ConversationNode><t:InternetMessageId>&lt;'.$id.'@x.com&gt;</t:InternetMessageId><t:Items><t:Message><t:ItemId Id="'.$id.'" ChangeKey="k"/><t:ParentFolderId Id="'.$folder.'" ChangeKey="k"/></t:Message></t:Items></t:ConversationNode>';
        };
        $requests = array();
        $ews = $this->ews(array(
            'GetItem' => array(
                $this->message('item2', '<t:ParentFolderId Id="inboxid" ChangeKey="k"/><t:ConversationId Id="conv"/>'),
                $this->details('item1').$this->details('item2', '<t:InReplyTo>&lt;item1@x.com&gt;</t:InReplyTo>', $this->attachments()),
            ),
            'GetConversationItems' => array(
                $this->response('GetConversationItems', '<m:Conversation><t:ConversationId Id="conv"/><t:SyncState>s</t:SyncState><t:ConversationNodes>'.$node('item1', 'sentid').$node('item2', 'inboxid').'</t:ConversationNodes></m:Conversation>'),
            ),
            'GetFolder' => array($this->folder('sentid', 'Sent Items'), $this->folder('inboxid', 'Inbox')),
        ), $requests);
        $messages = (new Hm_Conversations($this->mailbox('ews', $ews)))->get_messages('inbox', bin2hex('item2'));

        $this->assertSame(array(bin2hex('item2'), bin2hex('item1')), array_column($messages, 'uid'));
        $this->assertSame(array('inbox', 'sentid'), array_column($messages, 'folder'));
        $this->assertSame(array('Inbox', 'Sent Items'), array_column($messages, 'folder_name'));
        $this->assertSame('See you tomorrow & after', $messages[0]['preview_msg']);
        $this->assertSame('<item1@x.com>', $messages[0]['in_reply_to']);
        $this->assertSame('<item2@x.com>', $messages[0]['message_id']);
        $this->assertSame(array(array('part' => '0.0.2', 'name' => 'report.pdf', 'size' => '2.05 KB', 'type' => 'application')), $messages[0]['attachments']);
        $this->assertArrayNotHasKey('attachments', $messages[1]);
        $this->assertStringContainsString('deleteditems', $requests[1][1]);
        $this->assertStringContainsString('"conv"', $requests[1][1]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ews_related_messages() {
        $conversation = function ($id, $items) {
            $nodes = array_map(function ($item) use ($id) {
                return '<t:ConversationNode><t:Items><t:Message><t:ItemId Id="'.$item[0].'" ChangeKey="k"/><t:ParentFolderId Id="'.$item[1].'" ChangeKey="k"/><t:ConversationId Id="'.$id.'"/></t:Message></t:Items></t:ConversationNode>';
            }, $items);
            return $this->response('GetConversationItems', '<m:Conversation><t:ConversationId Id="'.$id.'"/><t:SyncState>s</t:SyncState><t:ConversationNodes>'.implode('', $nodes).'</t:ConversationNodes></m:Conversation>');
        };
        $ids = function ($conv) { return '<t:ParentFolderId Id="inboxid" ChangeKey="k"/><t:ConversationId Id="'.$conv.'"/>'; };
        $requests = array();
        $ews = $this->ews(array(
            'GetItem' => array(
                $this->message('item2', $ids('conv1')).$this->message('item5', $ids('conv2')),
                $this->details('item1', '<t:ConversationId Id="conv1"/>').$this->details('item4', '<t:ConversationId Id="conv2"/>'),
            ),
            'GetConversationItems' => array(
                $conversation('conv1', array(array('item1', 'sentid'), array('item2', 'inboxid'))).$conversation('conv2', array(array('item4', 'inboxid'), array('item5', 'inboxid'))),
            ),
            'GetFolder' => array($this->folder('sentid', 'Sent Items'), $this->folder('inboxid', 'Inbox')),
        ), $requests);
        $uids = array(bin2hex('item2'), bin2hex('item5'));
        $related = $this->mailbox('ews', $ews)->get_conversation_messages('inbox', $uids, $uids);

        $this->assertSame(array(bin2hex('item1') => 'sentid', bin2hex('item4') => 'inbox'), array_column($related, 'folder', 'uid'));
        $this->assertSame(array('conv1', 'conv2'), array_column($related, 'thread'));
        $this->assertStringContainsString('"conv1"', $requests[1][1]);
        $this->assertStringContainsString('"conv2"', $requests[1][1]);
        $this->assertStringNotContainsString('"item2"', end($requests)[1]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ews_conversation_page() {
        $conversation = function ($id, $items) {
            $ids = implode('', array_map(function ($item) { return '<t:ItemId Id="'.$item.'" ChangeKey="k"/>'; }, $items));
            return '<t:Conversation><t:ConversationId Id="'.$id.'"/><t:ItemIds>'.$ids.'</t:ItemIds></t:Conversation>';
        };
        $requests = array();
        $ews = $this->ews(array(
            'GetFolder' => array($this->folder('inboxid', 'Inbox'), $this->folder('inboxid', 'Inbox')),
            'FindConversation' => array('<m:Conversations>'.$conversation('conv1', array('item3', 'item2')).$conversation('conv2', array('item5')).'</m:Conversations><m:TotalConversationsInView>9</m:TotalConversationsInView><m:IndexedOffset>2</m:IndexedOffset>'),
            'GetItem' => array(
                $this->details('item3').$this->details('item2').$this->details('item5'),
                $this->details('item1'),
            ),
            'GetConversationItems' => array(
                $this->response('GetConversationItems', '<m:Conversation><t:ConversationId Id="conv1"/><t:SyncState>s</t:SyncState><t:ConversationNodes>'.
                    '<t:ConversationNode><t:Items><t:Message><t:ItemId Id="item1" ChangeKey="k"/><t:ParentFolderId Id="sentid" ChangeKey="k"/></t:Message></t:Items></t:ConversationNode>'.
                    '<t:ConversationNode><t:Items><t:Message><t:ItemId Id="item3" ChangeKey="k"/><t:ParentFolderId Id="inboxid" ChangeKey="k"/></t:Message></t:Items></t:ConversationNode>'.
                    '</t:ConversationNodes></m:Conversation>'),
            ),
        ), $requests);
        $mailbox = $this->mailbox('ews', $ews);
        list($total, $messages) = $mailbox->get_conversation_page('inbox', 'ARRIVAL', true, 'ALL', 0, 2, false, 20);

        $this->assertSame(9, $total);
        $this->assertSame(array(bin2hex('item3'), bin2hex('item2'), bin2hex('item5')), array_keys($messages));
        $this->assertSame(bin2hex('inbox'), $messages[bin2hex('item3')]['folder']);
        $this->assertStringContainsString('LastDeliveryTime', $requests[1][1]);
        $this->assertStringContainsString('Descending', $requests[1][1]);

        $uids = array(bin2hex('item3'));
        $related = $mailbox->get_conversation_messages('inboxid', $uids, $uids, false);
        $this->assertSame(array(bin2hex('item1') => 'sentid'), array_column($related, 'folder', 'uid'));
        $this->assertArrayNotHasKey('folder_name', reset($related));
        $this->assertSame(array('GetFolder', 'FindConversation', 'GetItem', 'GetConversationItems', 'GetItem'), array_column($requests, 0));
        $this->assertStringContainsString('"conv1"', $requests[3][1]);

        $this->assertFalse($mailbox->get_conversation_page('inbox', 'ARRIVAL', true, 'UNSEEN', 0, 2, false, 20));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ews_conversation_error() {
        $requests = array();
        $error = '<m:GetItemResponseMessage ResponseClass="Error"><m:MessageText>Not found</m:MessageText><m:ResponseCode>ErrorItemNotFound</m:ResponseCode><m:Items/></m:GetItemResponseMessage>';
        $ews = $this->ews(array('GetItem' => array($error)), $requests);
        $this->assertSame(array(), (new Hm_Conversations($this->mailbox('ews', $ews)))->get_messages('inbox', bin2hex('item2')));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_ews_attachment_download() {
        $requests = array();
        $ews = $this->ews(array(
            'GetItem' => array($this->message('item2', $this->attachments())),
            'GetAttachment' => array($this->response('GetAttachment', '<m:Attachments><t:FileAttachment><t:AttachmentId Id="a2"/><t:Name>report.pdf</t:Name><t:ContentType>application/pdf</t:ContentType><t:Content>'.base64_encode('%PDF').'</t:Content></t:FileAttachment></m:Attachments>')),
        ), $requests);
        $params = get_request_params(array('uid' => bin2hex('item2'), 'list_path' => 'imap_srv1_'.bin2hex('inbox'), 'imap_msg_part' => '0.0.2'));
        $started = array();
        ob_start();
        $ews->stream_message_part($params[1], $params[3], function ($type, $name) use (&$started) { $started = array($type, $name); });
        $this->assertSame('%PDF', ob_get_clean());
        $this->assertSame(array('application/pdf', 'report.pdf'), $started);
        $this->assertStringContainsString('"a2"', $requests[1][1]);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_conversation_of_text_uids() {
        $message = function ($uid, $folder, $name) {
            return array('uid' => $uid, 'folder' => $folder, 'folder_name' => $name, 'flags' => '\Seen', 'from' => 'Bob <bob@x.com>', 'to' => 'alice@x.com', 'subject' => 'Planning',
                'date' => '2025-12-01 10:00:00', 'internal_date' => '2025-12-01 10:00:00', 'message_id' => '<'.$uid.'@x.com>', 'attachments' => array());
        };
        $test = new Output_Test('filter_message_conversation', 'imap');
        $test->handler_response = array(
            'conversation_messages' => array($message('41a', 'AAsent=', 'Sent Items'), $message('41b', 'inbox', 'Inbox')),
            'conversation_current' => array('folder' => 'inbox', 'uid' => '41b'),
            'conversation_server_id' => 'srv1',
        );
        $html = $test->run()->output_data['conversation_display'] ?? '';
        $this->assertStringContainsString('data-uid="41a"', $html);
        $this->assertStringContainsString('uid=41a', $html);
        $this->assertStringContainsString('id="conversation_'.bin2hex('AAsent=').'_41a"', $html);
        $this->assertStringContainsString('<span class="conversation_folder">Sent Items</span>', $html);
        $this->assertStringNotContainsString('AAsent=', $html);
    }
}
