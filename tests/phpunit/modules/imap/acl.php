<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_ACL extends TestCase {
    private function runCase($case) {
        $process = proc_open(
            array(PHP_BINARY, '-d', 'display_errors=0', APP_PATH.'tests/phpunit/imap_acl_runner.php', $case),
            array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $error);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_set_acl_accepts_tagged_success() {
        $result = $this->runCase('success');
        $this->assertTrue($result['result']);
    }

    public function test_server_refusals_show_readable_reasons() {
        $cases = array(
            'namespace-refused' => 'Only mailboxes in the shared namespace can be shared',
            'domain-refused' => 'Mailboxes can only be shared with users in the same domain',
            'uncoded-refused' => 'Folder sharing is disabled',
            'unknown-code' => 'Your provider does not allow this action',
            'code-with-parameter' => 'Sharing limit reached',
            'bad-refused' => 'Sharing command rejected',
            'html-refused' => 'Access denied &lt;script&gt;',
        );
        foreach ($cases as $case => $reason) {
            $result = $this->runCase($case);
            $this->assertFalse($result['result']);
            $this->assertSame('Could not update folder permissions: '.$reason, $result['messages'][0]['text']);
        }
    }

    public function test_refusal_without_server_text_has_a_clear_fallback() {
        $result = $this->runCase('empty-reason');
        $this->assertFalse($result['result']);
        $this->assertSame(
            'Could not update folder permissions: The server rejected the request for an unknown reason (CANNOT).',
            $result['messages'][0]['text']
        );
    }

}
