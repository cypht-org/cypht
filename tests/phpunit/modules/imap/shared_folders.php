<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_IMAP_Shared_Folders extends TestCase {
    public function test_shared_namespace_expansion() {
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
    }
}
