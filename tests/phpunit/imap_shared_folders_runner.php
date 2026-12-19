<?php

define('IMAP_TEST', true);
require __DIR__.'/bootstrap.php';
require_once APP_PATH.'modules/imap/hm-imap.php';

$imap = new class extends Hm_IMAP {
    public $sent = array();
    private $last_command;

    public function get_namespaces() {
        return array(
            array('prefix' => '', 'delim' => '/', 'class' => 'personal'),
            array('prefix' => 'Other Users/', 'delim' => '/', 'class' => 'other_users'),
            array('prefix' => 'Shared Folders/', 'delim' => '/', 'class' => 'shared'),
        );
    }

    public function server_support_children_capability() {
        return true;
    }

    public function send_command($command, $no_prefix = false) {
        $this->last_command = $command;
        $this->sent[] = $command;
    }

    public function get_response($max = false, $chunked = false, $line_length = 8192, $sort = false) {
        $results = array(
            "LIST \"Other Users/\" \"%\" RETURN (CHILDREN)\r\n" =>
                array('*', 'LIST', '(', '\\NonExistent', '\\HasChildren', ')', '/', 'Other Users/owner'),
            "LIST \"Other Users/owner/\" \"%\" RETURN (CHILDREN)\r\n" =>
                array('*', 'LIST', '(', '\\HasNoChildren', ')', '/', 'Other Users/owner/Sharing Test'),
        );
        $response = isset($results[$this->last_command]) ? array($results[$this->last_command]) : array();
        $response[] = array('A0', 'OK');
        return $response;
    }
};
$imap->supported_extensions = array('list-status', 'list-extended', 'special-use');

$owner = $imap->get_folder_list_by_level('Other Users');
$folders = $imap->get_folder_list_by_level('Other Users/owner');
$imap->sent = array();
$imap->get_folder_list_by_level('Personal');
$personal_commands = $imap->sent;
$imap->sent = array();
$imap->get_folder_list_by_level('Other Users Projects');
$similar_commands = $imap->sent;
$imap->sent = array();
$imap->get_folder_list_by_level('Shared Folders');
$shared_commands = $imap->sent;
$imap->supported_extensions = array('list-extended', 'special-use');
$imap->sent = array();
$imap->get_folder_list_by_level('Other Users');

$aclImap = new class extends Hm_IMAP {
    public function send_command($command, $no_prefix = false) {}
    public function get_response($max = false, $chunked = false, $line_length = 8192, $sort = false) {
        return ['A1 OK completed'];
    }
};
Hm_Msgs::flush();
$aclImap->set_acl('Shared', 'recipient', 'lr');
$aclImap->set_acl('Shared', 'recipient', 'lr', true);
$aclSuccessMessages = Hm_Msgs::get();

echo json_encode(array(
    'owner' => $owner,
    'folders' => $folders,
    'personal_commands' => $personal_commands,
    'similar_commands' => $similar_commands,
    'shared_commands' => $shared_commands,
    'without_status_commands' => $imap->sent,
    'acl_success_messages' => $aclSuccessMessages,
), JSON_THROW_ON_ERROR);
