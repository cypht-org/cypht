<?php

use PHPUnit\Framework\TestCase;
use garethp\ews\API\ExchangeWebServices;
use garethp\ews\API\NTLMSoapClient;
use garethp\ews\MailAPI;

class Hm_Test_Smtp_Sender_Address extends TestCase {

    private $servers = array('s1' => array('id' => 's1', 'name' => 'Main', 'user' => 'purchases@example.org'));

    public function setUp(): void {
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/core/output_modules.php';
        require_once APP_PATH.'modules/imap/functions.php';
        defined('CYPHT_VERSION') || define('CYPHT_VERSION', 'test');
        require_once APP_PATH.'modules/smtp/modules.php';
        require_once APP_PATH.'modules/profiles/modules.php';
    }

    private function profile($extra = array()) {
        return array_merge(array('id' => 'p1', 'name' => 'Purchases', 'address' => 'purchases@example.org', 'replyto' => 'purchases@example.org',
            'smtp_id' => 's1', 'server' => 'imap.example.org', 'user' => 'purchases@example.org', 'type' => 'imap', 'default' => true,
            'sig' => '', 'rmk' => '', 'domain_aliases' => true), $extra);
    }

    private function run_handler($name, $post, $input = array()) {
        $config = new Hm_Mock_Config();
        $config->mods = array('smtp', 'profiles');
        $exec = new Hm_Module_Exec($config);
        $exec->user_config = new Hm_Mock_Config();
        $exec->handler_response = $input;
        $request = new Hm_Mock_Request('HTTP');
        $request->post = $post;
        $session = new Hm_Mock_Session();
        Hm_SMTP_List::init($exec->user_config, $session);
        Hm_SMTP_List::add(array('id' => 's1', 'name' => 'Main', 'server' => 'smtp.example.org', 'port' => 465, 'tls' => true, 'user' => 'purchases@example.org', 'pass' => 'x'));
        Hm_Profiles::init(new class($exec->user_config, $session) {
            public $user_config;
            public $session;
            public function __construct($user_config, $session) {
                $this->user_config = $user_config;
                $this->session = $session;
            }
            public function module_is_supported() {
                return false;
            }
        });
        Hm_Handler_Modules::add('test', $name, false, false, false, true, 'smtp');
        $exec->run_handler_modules($request, $session, 'test');
        return $exec->handler_response;
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_profile_sender_address() {
        $profile = $this->profile();
        $this->assertSame('supplier.tld@example.org', profile_sender_address($profile, ' supplier.tld@example.org '));
        $this->assertSame('supplier@EXAMPLE.org', profile_sender_address($profile, 'supplier@EXAMPLE.org'));
        foreach (array('', 'supplier', 'supplier@other.org', 'supplier@sub.example.org', 'a@other.org@example.org', "a@example.org\r\nBcc: b@example.org", 'a@example.org, b@example.org') as $address) {
            $this->assertFalse(profile_sender_address($profile, $address), $address);
        }
        $this->assertFalse(profile_sender_address($this->profile(array('domain_aliases' => false)), 'supplier@example.org'));
        $this->assertFalse(profile_sender_address($this->profile(array('address' => 'purchases')), 'supplier@example.org'));
        $this->assertFalse(profile_sender_address(false, 'supplier@example.org'));

        $this->assertTrue(sender_address_is_allowed($profile, ''));
        $this->assertFalse(sender_address_is_allowed($profile, 'supplier@other.org'));
        $this->assertTrue(sender_address_is_allowed(false, 'supplier@other.org'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_reply_sender() {
        $profiles = array($this->profile());
        $supplier = array('address' => 'supplier@example.org', 'smtp_id' => 's1.1');

        $this->assertSame($supplier, get_reply_sender($profiles, array('To' => 'Shop <supplier@example.org>'), $this->servers));
        $this->assertSame($supplier, get_reply_sender($profiles, array('To' => 'supplier@example.org', 'Delivered-To' => 'purchases@example.org'), $this->servers));
        $this->assertSame($supplier, get_reply_sender($profiles, array('To' => 'list@other.org', 'X-Original-To' => array('supplier@example.org', 'x@other.org')), $this->servers));
        $this->assertSame($supplier, get_reply_sender($profiles, array('To' => 'bob@other.org', 'Cc' => 'supplier@example.org'), $this->servers));

        $this->assertFalse(get_reply_sender($profiles, array('To' => 'colleague@example.org, Purchases@example.org'), $this->servers));
        $this->assertFalse(get_reply_sender($profiles, array('To' => 'colleague@example.org', 'X-Original-To' => 'purchases@example.org'), $this->servers));
        $this->assertFalse(get_reply_sender($profiles, array('To' => 'supplier@other.org', 'Delivered-To' => 'purchases@example.org'), $this->servers));
        $this->assertFalse(get_reply_sender($profiles, array(), $this->servers));
        $this->assertFalse(get_reply_sender(array($this->profile(array('domain_aliases' => false))), array('To' => 'supplier@example.org'), $this->servers));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_reply_sender_uses_the_profile_of_the_account() {
        $profiles = array($this->profile(), $this->profile(array('id' => 'p2', 'address' => 'sales@example.org', 'user' => 'sales@example.org')));
        $headers = array('To' => 'supplier@example.org');
        $this->assertSame('s1.2', get_reply_sender($profiles, $headers, $this->servers, array('server' => 'imap.example.org', 'user' => 'sales@example.org'))['smtp_id']);
        $this->assertSame('s1.1', get_reply_sender($profiles, $headers, $this->servers, array('server' => 'other', 'user' => 'other'))['smtp_id']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_draft_sender() {
        $profiles = array($this->profile());
        $this->assertSame('supplier@example.org', get_reply_sender($profiles, array('From' => '"Purchases" <supplier@example.org>', 'To' => 'bob@example.org'), $this->servers, false, true)['address']);
        $this->assertFalse(get_reply_sender($profiles, array('From' => 'purchases@example.org', 'To' => 'bob@example.org'), $this->servers, false, true));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_outbound_sender() {
        $hmod = new class {
            public $request;
            public function module_is_supported() {
                return false;
            }
        };
        $hmod->request = (object) array('server' => array());
        $detail = function ($profile, $address) use ($hmod) {
            return array_slice(get_outbound_msg_profile_detail(array('compose_smtp_id' => 's1.1', 'compose_from_address' => $address), array($profile), $this->servers['s1'], $hmod), 2);
        };
        $this->assertSame(array('supplier@example.org', 'supplier@example.org'), $detail($this->profile(), 'supplier@example.org'));
        $this->assertSame(array('help@other.org', 'supplier@example.org'), $detail($this->profile(array('replyto' => 'help@other.org')), 'supplier@example.org'));
        $this->assertSame(array('purchases@example.org', 'purchases@example.org'), $detail($this->profile(), ''));
        $this->assertSame(array('purchases@example.org', 'purchases@example.org'), $detail($this->profile(array('domain_aliases' => false)), 'supplier@example.org'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_is_not_sent_with_an_address_of_another_domain() {
        $post = array('smtp_send' => 1, 'compose_to' => 'bob@other.org', 'compose_subject' => 'Hi', 'compose_body' => 'Hi', 'compose_smtp_id' => 's1.1',
            'draft_id' => '0', 'post_archive' => '0', 'next_email_post' => '', 'compose_from_address' => 'boss@other.org');
        $res = $this->run_handler('process_compose_form_submit', $post, array('compose_profiles' => array($this->profile())));
        $this->assertContains('The From address must use the domain of the selected profile', array_column(Hm_Msgs::getRaw(), 'text'));
        $this->assertArrayNotHasKey('msg_sent', $res);
        $this->assertSame('boss@other.org', $res['compose_draft']['draft_from_address']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_draft_is_saved_with_the_sender() {
        $from = function ($profile, $address) {
            $post = array('draft_to' => 'bob@other.org', 'draft_smtp' => 's1.1', 'draft_from_address' => $address, 'schedule' => '');
            $res = @$this->run_handler('smtp_save_draft', $post, array('save_draft_to_imap' => false, 'compose_profiles' => array($profile)));
            return $res['draft_mime']->get_headers()['From'];
        };
        $this->assertSame('"Purchases" <supplier@example.org>', $from($this->profile(), 'supplier@example.org'));
        $this->assertSame('"Purchases" <purchases@example.org>', $from($this->profile(), 'boss@other.org'));
        $this->assertSame('"Purchases" <purchases@example.org>', $from($this->profile(array('domain_aliases' => false)), 'supplier@example.org'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_profile_option_is_saved() {
        $post = array('profile_id' => 'new', 'profile_name' => 'Purchases', 'profile_address' => 'purchases@example.org', 'profile_replyto' => 'purchases@example.org',
            'profile_smtp' => 's1', 'profile_imap' => 'imap.example.org|purchases@example.org', 'profile_rmk' => 'x');
        $this->run_handler('process_profile_update', $post + array('profile_domain_aliases' => 1), array('profiles' => array()));
        $profile = current(Hm_Profiles::getAll());
        $this->assertTrue($profile['domain_aliases']);

        $post['profile_id'] = $profile['id'];
        Hm_Handler_Modules::add('test', 'process_profile_update', false, false, false, true, 'smtp');
        $this->run_handler('process_profile_update', $post, array('profiles' => array()));
        $this->assertFalse((bool) (Hm_Profiles::get($profile['id'])['domain_aliases'] ?? false));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_compose_form() {
        $form = function ($profile, $data) {
            $data += array('compose_profiles' => array($profile), 'smtp_servers' => $this->servers, 'uploaded_files' => array());
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.(new Hm_Output_compose_form_content($data, array()))->output_content('HTML5', array(), array()));
            return new DOMXPath($dom);
        };
        $draft = array('compose_draft' => array('draft_to' => 'bob@other.org', 'draft_compose_smtp_id' => 's1.1', 'draft_from_address' => 'supplier@example.org'));

        $page = $form($this->profile(), $draft);
        $this->assertSame('supplier@example.org', $page->evaluate('string(//input[@name="compose_from_address"]/@value)'));
        $this->assertSame('1', $page->evaluate('string(//option[@value="s1.1"]/@data-aliases)'));
        $this->assertSame(0, $form($this->profile(array('domain_aliases' => false)), $draft)->query('//input[@name="compose_from_address"]|//option[@data-aliases]')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_exchange_message_is_sent_from_the_address() {
        require_once APP_PATH.'modules/imap/hm-ews.php';
        $request = '';
        $soap = new class($request) extends NTLMSoapClient {
            private $request;
            public function __construct(&$request) {
                $this->request = &$request;
                SoapClient::__construct(dirname((new ReflectionClass(ExchangeWebServices::class))->getFileName(), 3).'/Resources/wsdl/services.wsdl', array(
                    'location' => 'https://example.com/', 'classmap' => garethp\ews\API\ClassMap::getClassMap(), 'trace' => 1
                ));
            }
            #[\ReturnTypeWillChange]
            public function __doRequest($request, $location, $action, $version, $one_way = 0, ?string $uriParserClass = null) {
                $this->request = $request;
                return '<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'.
                    '<m:CreateItemResponse xmlns:m="http://schemas.microsoft.com/exchange/services/2006/messages"><m:ResponseMessages>'.
                    '<m:CreateItemResponseMessage ResponseClass="Success"><m:ResponseCode>NoError</m:ResponseCode><m:Items/></m:CreateItemResponseMessage>'.
                    '</m:ResponseMessages></m:CreateItemResponse></s:Body></s:Envelope>';
            }
            public function getResponseCode() {
                return 200;
            }
        };
        $client = ExchangeWebServices::fromUsernameAndPassword('example.com', 'user', 'pass', array('version' => ExchangeWebServices::VERSION_2016));
        (new ReflectionProperty($client, 'soap'))->setValue($client, $soap);
        $ews = new Hm_EWS();
        (new ReflectionProperty($ews, 'api'))->setValue($ews, new MailAPI($client));

        $mime = new Hm_MIME_Msg('support@other.org', 'Hi', 'Hi', 'supplier@example.org', false, '', '', '', 'Purchases', 'supplier@example.org');
        $this->assertNull($ews->send_message('supplier@example.org', array('support@other.org'), $mime->get_mime_msg()));

        $dom = new DOMDocument();
        $dom->loadXML($request);
        $page = new DOMXPath($dom);
        $this->assertSame('supplier@example.org', $page->evaluate('string(//*[local-name()="From"]//*[local-name()="EmailAddress"])'));
        $this->assertStringContainsString('From: Purchases <supplier@example.org>', base64_decode($page->evaluate('string(//*[local-name()="MimeContent"])')));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_exchange_server_does_not_need_a_port() {
        require_once APP_PATH.'modules/core/hm-server-target.php';
        Hm_SMTP_List::init(new Hm_Mock_Config(), new Hm_Mock_Session());
        connect_to_smtp_server('93.184.215.14', 'Exchange', null, 'user', 'pass', null, 'ews', 'missing');
        $this->assertNotContains('Could not add server', array_column(Hm_Msgs::getRaw(), 'text'));
        connect_to_smtp_server('93.184.215.14', 'SMTP', null, 'user', 'pass', true, 'smtp', 'missing');
        $this->assertContains('Could not add server', array_column(Hm_Msgs::getRaw(), 'text'));
    }
}
