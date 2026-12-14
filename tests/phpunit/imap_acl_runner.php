<?php

define('IMAP_TEST', true);
require __DIR__.'/bootstrap.php';
require_once APP_PATH.'modules/imap/hm-imap.php';

$cases = array(
    'success' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} OK completed\r\n",
    ),
    'namespace-refused' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [CANNOT] Only mailboxes in the shared namespace can be shared\r\n",
    ),
    'domain-refused' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [CANNOT] Mailboxes can only be shared with users in the same domain\r\n",
    ),
    'uncoded-refused' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO Folder sharing is disabled\r\n",
    ),
    'unknown-code' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [CUSTOMLIMIT] Your provider does not allow this action\r\n",
    ),
    'code-with-parameter' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [LIMIT 50] Sharing limit reached\r\n",
    ),
    'bad-refused' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} BAD Sharing command rejected\r\n",
    ),
    'html-refused' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [NOPERM] Access denied <script>\r\n",
    ),
    'empty-reason' => array(
        'SETACL "Shared/Team" "bob@example.test" "r"',
        "{tag} NO [CANNOT]\r\n",
    ),
);

if (!isset($argv[1], $cases[$argv[1]])) {
    fwrite(STDERR, "Unknown ACL test case\n");
    exit(1);
}
list($command, $reply) = $cases[$argv[1]];
Fake_IMAP_Server::$custom_responses = array();
for ($i = 1; $i <= 15; $i++) {
    Fake_IMAP_Server::$custom_responses["A$i $command"] = str_replace('{tag}', "A$i", $reply);
}
$imap = new Hm_IMAP();
$imap->connect(array('server' => 'foo', 'port' => 0, 'username' => 'testuser', 'password' => 'testpass'));
Hm_Msgs::flush();
$result = $imap->set_acl('Shared/Team', 'bob@example.test', 'r');
echo json_encode(array('result' => $result, 'messages' => Hm_Msgs::getRaw()), JSON_THROW_ON_ERROR);
