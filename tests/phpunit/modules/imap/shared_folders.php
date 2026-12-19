<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_Acl_Imap_List {
    public static $imap;
    public static function init($config, $session) {}
    public static function dump($id, $credentials) { return ['user' => 'user', 'pass' => 'pass']; }
    public static function get_cache($cache, $id) { return false; }
    public static function connect($id, $cache, $user, $pass) { return new self(); }
    public function get_connection() { return self::$imap; }
}

class Hm_Test_IMAP_Shared_Folders extends TestCase {
    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_acl_update_and_removal() {
        require_once APP_PATH.'modules/imap/handler_modules.php';

        class_alias(Hm_Test_Acl_Imap_List::class, 'Hm_IMAP_List');
        Hm_Test_Acl_Imap_List::$imap = new class {
            public $calls = [];
            public $result = true;
            public function delete_acl($folder, $identifier) {
                $this->calls[] = ['remove', $folder, $identifier];
                return $this->result;
            }
            public function set_acl($folder, $identifier, $rights, $isUpdate = false) {
                $this->calls[] = ['add', $folder, $identifier, $rights, $isUpdate];
                return $this->result;
            }
            public function get_acl($folder) { return ['remaining' => 'Read']; }
        };
        $parent = (object) [
            'session' => null, 'cache' => null, 'site_config' => null, 'user_config' => null,
            'request' => (object) ['post' => [
                'imap_server_id' => '1', 'imap_folder' => 'Shared', 'identifier' => 'recipient',
                'action' => 'remove',
            ]],
        ];

        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertSame([['remove', 'Shared', 'recipient']], Hm_Test_Acl_Imap_List::$imap->calls);
        $this->assertTrue($handler->get('imap_acl_update_success'));
        $this->assertSame(['remaining' => 'Read'], $handler->get('imap_folders_permissions'));

        $parent->request->post['action'] = 'add';
        $parent->request->post['permissions'] = 'lr';
        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertSame(['add', 'Shared', 'recipient', 'lr', false], end(Hm_Test_Acl_Imap_List::$imap->calls));
        $this->assertTrue($handler->get('imap_acl_update_success'));

        $parent->request->post['action'] = 'update';
        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertSame(['add', 'Shared', 'recipient', 'lr', true], end(Hm_Test_Acl_Imap_List::$imap->calls));
        $this->assertTrue($handler->get('imap_acl_update_success'));

        $parent->request->post['permissions'] = '';
        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertCount(3, Hm_Test_Acl_Imap_List::$imap->calls);
        $this->assertNull($handler->get('imap_acl_update_success'));

        $parent->request->post['action'] = 'unknown';
        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertCount(3, Hm_Test_Acl_Imap_List::$imap->calls);

        $parent->request->post['action'] = 'remove';
        Hm_Test_Acl_Imap_List::$imap->result = false;
        $handler = new Hm_Handler_set_acl_to_imap_folders($parent, 'test');
        $handler->process();
        $this->assertNull($handler->get('imap_acl_update_success'));
        $this->assertNull($handler->get('imap_folders_permissions'));
    }

    public function test_shared_namespace_expansion_and_acl_success_messages() {
        $process = proc_open(
            array(PHP_BINARY, '-d', 'display_errors=0', APP_PATH.'tests/phpunit/imap_shared_folders_runner.php'),
            array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $error);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('Other Users/owner', $result['owner']);
        $this->assertTrue($result['owner']['Other Users/owner']['children']);
        $this->assertTrue($result['owner']['Other Users/owner']['noselect']);
        $this->assertArrayHasKey('Other Users/owner/Sharing Test', $result['folders']);
        $this->assertStringContainsString('STATUS (', $result['personal_commands'][0]);
        $this->assertStringContainsString('STATUS (', $result['similar_commands'][0]);
        $this->assertStringContainsString('RETURN (CHILDREN)', $result['shared_commands'][0]);
        $this->assertStringNotContainsString('RETURN (', $result['without_status_commands'][0]);
        $this->assertSame(['Permissions added successfully', 'Permissions updated successfully'], $result['acl_success_messages']);
    }
}
