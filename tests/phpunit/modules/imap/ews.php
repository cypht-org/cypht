<?php

use garethp\ews\API\Type\FindItemParentType;
use PHPUnit\Framework\TestCase;

class Hm_Test_EWS extends TestCase {

    public function setUp(): void {
        require_once APP_PATH.'modules/imap/hm-ews.php';
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_filters_survive_a_result_of_several_pages() {
        $ews = (new ReflectionClass(Hm_EWS::class))->newInstanceWithoutConstructor();
        $api = new class {
            public $request;
            public function FindItem($request) {
                $this->request = $request;
                (new FindItemParentType())->setLastRequest($request);
                return new class {
                    public function getItems() {
                        return new stdClass();
                    }
                    public function getTotalItemsInView() {
                        return 221;
                    }
                };
            }
        };
        (new ReflectionProperty($ews, 'ews'))->setValue($ews, $api);
        foreach (array('SEEN' => 'isRead:true', 'UNFLAGGED' => 'isFlagged:false') as $filter => $query) {
            $this->assertSame(array(221, array()), $ews->search(bin2hex('folder-id'), 'ARRIVAL', true, $filter, 0, 20, false, array()));
            $this->assertSame($query, $api->request->QueryString->_);
        }
    }
}
