<?php

/**
 * IMAP modules
 * @package modules
 * @subpackage imap
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * Read the event of a calendar invitation (RFC 5545)
 * @subpackage imap/lib
 */
class Hm_Calendar_Invite {

    private $zones = array();

    /**
     * @param string $text content of a text/calendar part
     * @return array first event of the calendar, empty when there is none
     */
    public function parse($text) {
        $method = '';
        $events = $stack = $current = array();
        $lines = preg_split('/\r\n|\n|\r/', preg_replace('/(\r\n|\n|\r)[ \t]/', '', (string) $text));
        foreach ($lines as $line) {
            if (!preg_match('/^([\w-]+)((?:;[\w-]+=(?:"[^"]*"|[^;:"])*)*):(.*)$/s', $line, $parts)) {
                continue;
            }
            $name = strtoupper($parts[1]);
            $value = trim($parts[3]);
            $component = end($stack);
            if ($name === 'BEGIN') {
                $stack[] = strtoupper($value);
                if (in_array(end($stack), array('VEVENT', 'VTIMEZONE'), true)) {
                    $current = array();
                }
                elseif (in_array(end($stack), array('STANDARD', 'DAYLIGHT'), true)) {
                    $current['RULES'][] = array();
                }
            }
            elseif ($name === 'END') {
                array_pop($stack);
                if ($component === 'VEVENT') {
                    $events[] = $current;
                }
                elseif ($component === 'VTIMEZONE' && isset($current['TZID'])) {
                    $this->zones[$current['TZID'][0]['value']] = $current['RULES'] ?? array();
                }
            }
            elseif ($component === 'VCALENDAR' && $name === 'METHOD') {
                $method = strtoupper($value);
            }
            elseif ($component === 'VEVENT' || $component === 'VTIMEZONE') {
                $current[$name][] = array('value' => $value, 'params' => $this->params($parts[2]));
            }
            elseif ($component === 'STANDARD' || $component === 'DAYLIGHT') {
                $current['RULES'][array_key_last($current['RULES'])][$name] = $value;
            }
        }
        usort($events, function ($a, $b) {
            return isset($a['RECURRENCE-ID']) <=> isset($b['RECURRENCE-ID']);
        });
        foreach ($events as $event) {
            $res = $this->event($event, $method);
            if ($res) {
                return $res;
            }
        }
        return array();
    }

    private function params($text) {
        $res = array();
        preg_match_all('/;([\w-]+)=("[^"]*"|[^;]*)/', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $res[strtoupper($match[1])] = trim($match[2], '"');
        }
        return $res;
    }

    private function event($props, $method) {
        $start = $this->date($props['DTSTART'][0] ?? array());
        if (!$start) {
            return array();
        }
        $all_day = $this->is_day($props['DTSTART'][0]);
        $end = $this->date($props['DTEND'][0] ?? array());
        if (!$end && isset($props['DURATION'])) {
            try {
                $end = $start->add(new DateInterval($props['DURATION'][0]['value']));
            } catch (Exception $e) {
                $end = null;
            }
        }
        if (!$end || $end < $start) {
            $end = $all_day ? $start->modify('+1 day') : $start;
        }
        $attendees = array();
        foreach ($props['ATTENDEE'] ?? array() as $attendee) {
            if (!in_array(strtoupper($attendee['params']['CUTYPE'] ?? ''), array('ROOM', 'RESOURCE'), true)) {
                $attendees[] = $this->person($attendee);
            }
        }
        return array_merge(array(
            'uid' => $props['UID'][0]['value'] ?? '',
            'sequence' => (int) ($props['SEQUENCE'][0]['value'] ?? 0),
            'method' => $method,
            'cancelled' => $method === 'CANCEL' || strtoupper($props['STATUS'][0]['value'] ?? '') === 'CANCELLED',
            'title' => $this->text($props, 'SUMMARY'),
            'location' => $this->text($props, 'LOCATION'),
            'description' => $this->text($props, 'DESCRIPTION'),
            'start' => $start->getTimestamp(),
            'end' => $end->getTimestamp(),
            'all_day' => $all_day,
            'organizer' => isset($props['ORGANIZER']) ? $this->person($props['ORGANIZER'][0]) : array(),
            'attendees' => $attendees,
        ), $this->repeat($props['RRULE'][0]['value'] ?? ''));
    }

    private function text($props, $name) {
        $value = $props[$name][0]['value'] ?? '';
        return trim(preg_replace_callback('/\\\\(.)/s', function ($match) {
            return strtolower($match[1]) === 'n' ? "\n" : $match[1];
        }, $value));
    }

    private function person($prop) {
        $email = trim(preg_replace('/^mailto:/i', '', $prop['value']));
        return array('name' => trim($prop['params']['CN'] ?? '', " '") ?: $email, 'email' => $email);
    }

    private function repeat($rule) {
        $parts = array();
        foreach (array_filter(explode(';', strtoupper($rule))) as $part) {
            $pair = explode('=', $part, 2);
            $parts[$pair[0]] = $pair[1] ?? '';
        }
        $intervals = array('DAILY' => 'day', 'WEEKLY' => 'week', 'MONTHLY' => 'month', 'YEARLY' => 'year');
        $repeat = (int) ($parts['INTERVAL'] ?? 1) === 1 ? ($intervals[$parts['FREQ'] ?? ''] ?? '') : '';
        $limits = array_diff(array_keys($parts), array('FREQ', 'INTERVAL', 'WKST'));
        if ($repeat === 'week' && preg_match('/^[A-Z]{2}$/', $parts['BYDAY'] ?? '')) {
            $limits = array_diff($limits, array('BYDAY'));
        }
        return array('repeat' => $repeat, 'repeat_forever' => $repeat && !$limits);
    }

    private function is_day($prop) {
        return strlen($prop['value']) === 8;
    }

    private function date($prop) {
        if (!preg_match('/^(\d{8})(?:T(\d{4})(\d{2})?(Z)?)?$/i', $prop['value'] ?? '', $match)) {
            return null;
        }
        $text = $match[1].' '.($match[2] ?? '0000').(($match[3] ?? '') ?: '00');
        $zone = new DateTimeZone(date_default_timezone_get());
        if (!empty($match[4])) {
            $zone = new DateTimeZone('UTC');
        }
        elseif (isset($match[2], $prop['params']['TZID'])) {
            $zone = $this->zone($prop['params']['TZID'], $text) ?: $zone;
        }
        return DateTimeImmutable::createFromFormat('Ymd His', $text, $zone) ?: null;
    }

    private function zone($name, $date) {
        $names = array($name);
        if (preg_match('#[A-Za-z_]+/[A-Za-z_/+-]+$#', $name, $match)) {
            $names[] = $match[0];
            $names[] = implode('/', array_slice(explode('/', $match[0]), -2));
        }
        foreach ($names as $candidate) {
            try {
                return new DateTimeZone($candidate);
            } catch (Exception $e) {
                continue;
            }
        }
        $offset = $this->zone_offset($this->zones[$name] ?? array(), $date);
        return $offset ? new DateTimeZone($offset) : null;
    }

    private function zone_offset($rules, $date) {
        $offset = $latest = null;
        $days = array('SU' => 'sunday', 'MO' => 'monday', 'TU' => 'tuesday', 'WE' => 'wednesday', 'TH' => 'thursday', 'FR' => 'friday', 'SA' => 'saturday');
        $positions = array('1' => 'first', '2' => 'second', '3' => 'third', '4' => 'fourth', '-1' => 'last');
        $utc = new DateTimeZone('UTC');
        $local = DateTimeImmutable::createFromFormat('Ymd His', $date, $utc);
        foreach ($rules as $rule) {
            $first = DateTimeImmutable::createFromFormat('Ymd\THis', $rule['DTSTART'] ?? '', $utc);
            if (!$first || !$local || !preg_match('/^([+-]\d{2})(\d{2})/', $rule['TZOFFSETTO'] ?? '', $match)) {
                continue;
            }
            $onsets = array($first);
            $yearly = $rule['RRULE'] ?? '';
            if (preg_match('/BYDAY=(-?\d)([A-Z]{2})/i', $yearly, $day) && preg_match('/BYMONTH=(\d+)/i', $yearly, $month) && isset($positions[$day[1]], $days[strtoupper($day[2])])) {
                foreach (array(-1, 0) as $shift) {
                    $onsets[] = $first->setDate((int) $local->format('Y') + $shift, (int) $month[1], 1)
                        ->modify($positions[$day[1]].' '.$days[strtoupper($day[2])].' of this month')
                        ->setTime((int) $first->format('H'), (int) $first->format('i'));
                }
            }
            foreach ($onsets as $onset) {
                if ($offset === null || ($onset <= $local && $onset > $latest)) {
                    $offset = $match[1].':'.$match[2];
                    $latest = $onset;
                }
            }
        }
        return $offset;
    }
}
