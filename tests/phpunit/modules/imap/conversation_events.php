<?php

use PHPUnit\Framework\TestCase;

class Hm_Test_Conversation_Events extends TestCase {

    public function setUp(): void {
        require_once __DIR__.'/../../helpers.php';
        require_once APP_PATH.'modules/core/message_functions.php';
        require_once APP_PATH.'modules/core/message_list_functions.php';
        require_once APP_PATH.'modules/imap/functions.php';
        require_once APP_PATH.'modules/imap/output_modules.php';
        require_once APP_PATH.'modules/imap/hm-calendar-invite.php';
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
        return array_merge($this->parse(array('UID:1', 'SUMMARY:Meeting', 'DTSTART:20301202T090000Z', 'DTEND:20301202T100000Z')), array('current' => true), $extra);
    }

    private function render($events, $calendar = null) {
        $test = new Output_Test('filter_message_conversation', 'imap');
        $test->handler_response = array(
            'conversation_messages' => array(array('uid' => 1, 'folder' => 'INBOX', 'flags' => '\Seen', 'subject' => 'Invitation', 'from' => 'Bob <bob@x.com>', 'to' => 'Alice <alice@x.com>', 'date' => 'Mon, 01 Dec 2025 10:00:00 +0000', 'internal_date' => '')),
            'conversation_current' => array('folder' => 'INBOX', 'uid' => 1),
            'conversation_server_id' => 'srv1',
            'conversation_events' => $events,
        ) + ($calendar ? array('conversation_calendar' => $calendar) : array());
        $test->rtype = 'AJAX';
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><body>'.$test->run()->output_data['conversation_display'].'</body>');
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
    public function test_event_part() {
        $text = array('type' => 'text', 'subtype' => 'plain', 'size' => 10);
        $calendar = array('type' => 'text', 'subtype' => 'calendar', 'size' => 10);
        $file = array('type' => 'application', 'subtype' => 'ics', 'size' => 10);
        $this->assertNull(conversation_event_part(array('1' => $text)));
        $this->assertSame('2', conversation_event_part(array('1' => $text, '2' => $file)));
        $this->assertSame('1.2', conversation_event_part(array('0' => array('subs' => array(
            '1' => array('type' => 'multipart', 'subtype' => 'alternative', 'subs' => array('1.1' => $text, '1.2' => $calendar)), '2' => $file)))));
        $this->assertNull(conversation_event_part(array('1' => array('size' => 900000) + $calendar)));
        $this->assertNull(conversation_event_part(array('1' => array('type' => 'message', 'subtype' => 'rfc822', 'subs' => array('1.1' => $calendar)))));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_updated_invitation_replaces_the_previous_one() {
        $message = function ($uid, $sequence, $title, $method = 'REQUEST') {
            return array('event' => $this->parse(array('UID:'.$uid, 'SEQUENCE:'.$sequence, 'SUMMARY:'.$title, 'DTSTART:20301202T090000Z'), $method));
        };
        $events = conversation_events(array($message('a', 0, 'Old'), $message('a', 1, 'New'), $message('a', 1, 'Answer', 'REPLY'), $message('b', 0, 'Other'), array('uid' => 5), $message('a', 0, 'Late copy')), 0);
        $this->assertEquals(array('New', 'Other'), array_column($events, 'title'));
        $this->assertEquals(array(true, false), array_column($events, 'current'));
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_card_output() {
        $people = array_map(function ($name) { return array('name' => $name, 'email' => $name.'@x.com'); }, array('Bob', 'Ann', 'Ben', 'Cid', 'Dan', 'Eve'));
        $xpath = $this->render(array($this->event(array('title' => '<b>Meeting</b>', 'location' => 'javascript:alert(1)', 'organizer' => $people[0], 'attendees' => $people))));
        $this->assertEquals(0, $xpath->query('//details//b | //details//a | //details//button')->length);
        $card = $xpath->query('//details[@open and @data-current]')->item(0)->textContent;
        $this->assertStringContainsString('<b>Meeting</b>', $card);
        $this->assertStringContainsString('Mon 2 Dec 2030 • 09:00 – 10:00', $card);
        $this->assertStringContainsString('Ann, Ben, Cid and 2 others', $card);

        $xpath = $this->render(array($this->event(array('location' => 'https://meet.x.com/1'))), array(array('added' => false, 'same_day' => array())));
        $this->assertEquals('https://meet.x.com/1', $xpath->query('//details//a/@href')->item(0)->value);
        $this->assertEquals('2030-12-02', $xpath->query('//button[contains(@class, "conversation_event_add") and not(@disabled)]/@data-date')->item(0)->value);
        $this->assertEquals(1, $this->render(array($this->event()), array(array('added' => true, 'same_day' => array())))->query('//button[@disabled]')->length);
        $this->assertEquals(0, $this->render(array($this->event(array('cancelled' => true))), array(array('added' => false, 'same_day' => array())))->query('//details//button')->length);
        $this->assertEquals(0, $this->render(array())->query('//details')->length);
    }

    /**
     * @preserveGlobalState disabled
     * @runInSeparateProcess
     */
    public function test_events_are_compared_with_the_calendar() {
        $event = $this->event();
        $test = new Handler_Test('conversation_calendar', 'calendar');
        $test->input = array('conversation_events' => array($event, $this->event(array('title' => 'Other'))));
        $test->user_config = array('calendar_events' => array(
            array('title' => 'Meeting', 'description' => '', 'date' => $event['start'], 'repeat_interval' => ''),
            array('title' => 'All day', 'description' => '', 'date' => strtotime('2030-12-02 00:00'), 'repeat_interval' => ''),
            array('title' => 'Next day', 'description' => '', 'date' => strtotime('2030-12-03 00:00'), 'repeat_interval' => ''),
        ));
        $res = $test->run()->handler_response['conversation_calendar'];
        $this->assertEquals(array(true, false), array_column($res, 'added'));
        $this->assertEquals(array('All day'), array_column($res[0]['same_day'], 'title'));
        $this->assertEquals(array('All day', 'Meeting'), array_column($res[1]['same_day'], 'title'));
    }
}
