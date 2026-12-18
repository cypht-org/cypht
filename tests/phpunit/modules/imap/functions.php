<?php

use PHPUnit\Framework\TestCase;

require_once APP_PATH.'modules/imap/functions.php';

class Hm_Test_IMAP_Functions extends TestCase {
    public function test_share_uses_full_folder_path() {
        $mod = new class {
            public function get($name, $default = false) { return $default; }
            public function html_safe($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
            public function build_page_url($page, $params, $html_context) { return ''; }
            public function trans($value) { return $value; }
        };

        foreach (array('INBOX', 'shared/Support & Sales') as $path) {
            $folders = array($path => array(
                'name' => $path,
                'basename' => basename($path),
                'children' => false,
                'noselect' => false,
                'clickable' => true,
            ));

            $html = format_imap_folder_section($folders, 1, $mod, false, true);
            $this->assertStringContainsString(
                'data-folder="'.htmlspecialchars($path, ENT_QUOTES, 'UTF-8').'"',
                $html
            );
        }
    }
}
