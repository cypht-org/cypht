<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_Calendar_Invite extends TestCase {

    public function setUp(): void {
        require_once __DIR__.'/../../helpers.php';
        require_once APP_PATH.'modules/calendar/modules.php';
        date_default_timezone_set('UTC');
    }

    private function parse($props, $method = 'REQUEST', $zone = '') {
        return (new Hm_Calendar_Invite())->parse(implode("\r\n", array_merge(
            array('BEGIN:VCALENDAR', 'METHOD:'.$method), $zone ? array($zone) : array(), array('BEGIN:VEVENT'), $props,
            array('BEGIN:VALARM', 'DESCRIPTION:Alarm', 'DURATION:PT5M', 'END:VALARM', 'END:VEVENT', 'END:VCALENDAR')
        )));
    }

    private function event($extra = array()) {
        return array_merge($this->parse(array('UID:1', 'SUMMARY:Meeting', 'DTSTART:20301202T090000Z', 'DTEND:20301202T100000Z')), $extra);
    }

    private function render($event, $calendar = array(), $headers = '<div class="msg_headers"></div>') {
        $test = new Output_Test('calendar_invite_card', 'calendar');
        $test->handler_response = array('msg_headers' => $headers, 'calendar_invite' => $event, 'calendar_invite_calendar' => $calendar);
        $test->rtype = 'AJAX';
        return $test->run()->output_data['msg_headers'];
    }

    private function xpath($html) {
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');
        return new DOMXPath($doc);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_invitation_is_parsed() {
        $event = $this->parse(array('UID:1', 'SEQUENCE:2', 'SUMMARY:Monthly\, long', '  title', 'LOCATION:Room 1', 'DESCRIPTION:One\nTwo', 'X-UNKNOWN:1',
            'DTSTART;TZID=Europe/Paris:20261202T133500', 'DTEND;TZID=Europe/Paris:20261202T143500',
            'ORGANIZER;CN="Doe, Jane":MAILTO:jane@x.com', 'ATTENDEE;CN=Marc;PARTSTAT=ACCEPTED:mailto:marc@x.com',
            'ATTENDEE;CUTYPE=ROOM:mailto:room@x.com', 'ATTENDEE:mailto:zoe@x.com', 'RRULE:FREQ=WEEKLY;BYDAY=WE'));
        $this->assertEquals('Monthly, long title', $event['title']);
        $this->assertEquals("One\nTwo", $event['description']);
        $this->assertEquals('2026-12-02 12:35', date('Y-m-d H:i', $event['start']));
        $this->assertEquals('2026-12-02 13:35', date('Y-m-d H:i', $event['end']));
        $this->assertEquals(array('name' => 'Doe, Jane', 'email' => 'jane@x.com'), $event['organizer']);
        $this->assertEquals(array('Marc', 'zoe@x.com'), array_column($event['attendees'], 'name'));
        $this->assertEquals(array(2, 'week', true, false, false), array($event['sequence'], $event['repeat'], $event['repeat_forever'], $event['all_day'], $event['cancelled']));
        $this->assertTrue($this->parse(array('DTSTART:20261224T100000Z'), 'CANCEL')['cancelled']);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_dates() {
        $day = $this->parse(array('DTSTART;VALUE=DATE:20261224'));
        $this->assertTrue($day['all_day']);
        $this->assertEquals(86400, $day['end'] - $day['start']);
        $length = $this->parse(array('DTSTART:20261224T100000Z', 'DURATION:PT1H30M'));
        $this->assertEquals(5400, $length['end'] - $length['start']);
        $limited = $this->parse(array('DTSTART:20261224T100000Z', 'RRULE:FREQ=DAILY;COUNT=3'));
        $this->assertEquals(array('day', false), array($limited['repeat'], $limited['repeat_forever']));

        $zone = implode("\r\n", array('BEGIN:VTIMEZONE', 'TZID:Paris office',
            'BEGIN:STANDARD', 'DTSTART:16010101T030000', 'TZOFFSETTO:+0100', 'RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=10', 'END:STANDARD',
            'BEGIN:DAYLIGHT', 'DTSTART:16010101T020000', 'TZOFFSETTO:+0200', 'RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=3', 'END:DAYLIGHT', 'END:VTIMEZONE'));
        foreach (array('20260115' => '09:00', '20260715' => '08:00', '20261130' => '09:00') as $date => $expected) {
            $event = $this->parse(array('DTSTART;TZID=Paris office:'.$date.'T100000'), 'REQUEST', $zone);
            $this->assertEquals($expected, date('H:i', $event['start']));
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_invalid_calendars_are_ignored() {
        foreach (array('', 'text', "END:VEVENT\nSUMMARY:x", "BEGIN:STANDARD\nTZID:x\nEND:VTIMEZONE", "BEGIN:VEVENT\nDTSTART:bad\nEND:VEVENT", "BEGIN:VCALENDAR\nEND:VCALENDAR") as $text) {
            $this->assertEquals(array(), (new Hm_Calendar_Invite())->parse($text));
        }
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_invitation_part() {
        $text = array('type' => 'text', 'subtype' => 'plain', 'size' => 10);
        $calendar = array('type' => 'text', 'subtype' => 'calendar', 'size' => 10);
        $file = array('type' => 'application', 'subtype' => 'ics', 'size' => 10);
        $this->assertNull(Hm_Calendar_Invite::find_part(array('1' => $text)));
        $this->assertSame('2', Hm_Calendar_Invite::find_part(array('1' => $text, '2' => $file)));
        $this->assertSame('1.2', Hm_Calendar_Invite::find_part(array('0' => array('subs' => array(
            '1' => array('type' => 'multipart', 'subtype' => 'alternative', 'subs' => array('1.1' => $text, '1.2' => $calendar)), '2' => $file)))));
        $this->assertNull(Hm_Calendar_Invite::find_part(array('1' => array('size' => 900000) + $calendar)));
        $this->assertNull(Hm_Calendar_Invite::find_part(array('1' => array('type' => 'message', 'subtype' => 'rfc822', 'subs' => array('1.1' => $calendar)))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_invitation_is_compared_with_the_calendar() {
        $event = $this->event();
        $calendar = array(
            array('title' => 'Meeting', 'description' => '', 'date' => $event['start'], 'repeat_interval' => ''),
            array('title' => 'All day', 'description' => '', 'date' => strtotime('2030-12-02 00:00'), 'repeat_interval' => ''),
            array('title' => 'Next day', 'description' => '', 'date' => strtotime('2030-12-03 00:00'), 'repeat_interval' => ''),
        );
        $res = Hm_Calendar_Invite::compare($event, $calendar);
        $this->assertTrue($res['added']);
        $this->assertEquals(array('All day'), array_column($res['same_day'], 'title'));
        $res = Hm_Calendar_Invite::compare($this->event(array('title' => 'Other')), $calendar);
        $this->assertFalse($res['added']);
        $this->assertEquals(array('All day', 'Meeting'), array_column($res['same_day'], 'title'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_card_output() {
        $people = array_map(function ($name) { return array('name' => $name, 'email' => $name.'@x.com'); }, array('Bob', 'Ann', 'Ben', 'Cid', 'Dan', 'Eve'));
        $xpath = $this->xpath($this->render($this->event(array('title' => '<b>Meeting</b>', 'location' => 'javascript:alert(1)', 'organizer' => $people[0], 'attendees' => $people))));
        $this->assertEquals(0, $xpath->query('//details//b | //details//a | //details//button')->length);
        $card = $xpath->query('//div[@class="msg_headers"]/following-sibling::details[@open]')->item(0)->textContent;
        $this->assertStringContainsString('<b>Meeting</b>', $card);
        $this->assertStringContainsString('Mon 2 Dec 2030 • 09:00 – 10:00', $card);
        $this->assertStringContainsString('Ann, Ben, Cid and 2 others', $card);

        $xpath = $this->xpath($this->render($this->event(array('location' => 'https://meet.x.com/1')), array('added' => false, 'same_day' => array())));
        $this->assertEquals('https://meet.x.com/1', $xpath->query('//details//a/@href')->item(0)->value);
        $this->assertEquals('2030-12-02', $xpath->query('//button[contains(@class, "calendar_invite_add") and not(@disabled)]/@data-date')->item(0)->value);
        $this->assertEquals(1, $this->xpath($this->render($this->event(), array('added' => true, 'same_day' => array())))->query('//button[@disabled]')->length);
        $this->assertEquals(0, $this->xpath($this->render($this->event(array('cancelled' => true)), array('added' => false, 'same_day' => array())))->query('//details//button')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_headers_without_invitation_are_unchanged() {
        $this->assertSame('<div class="msg_headers"></div>', $this->render(array()));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_message_without_invitation_is_not_read() {
        $test = new Handler_Test('vcalendar_check', 'calendar');
        $test->post = array('imap_server_id' => 'srv1', 'imap_msg_uid' => '1', 'folder' => bin2hex('INBOX'));
        $test->input = array('msg_struct' => array('1' => array('type' => 'text', 'subtype' => 'plain', 'size' => 10)));
        $res = $test->run()->handler_response;
        $this->assertArrayNotHasKey('calendar_invite', $res);
    }
}
