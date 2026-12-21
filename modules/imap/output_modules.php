<?php

/**
 * IMAP modules
 * @package modules
 * @subpackage imap
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * Format a custom list controls section
 * @subpackage imap/output
 */
class Hm_Output_imap_custom_controls extends Hm_Output_Module {
    /**
     * Adds list controls to the IMAP folder page view
     */
    protected function output() {
        if ($this->get('custom_list_controls_type')) {
            $filter = $this->get('list_filter');
            $sort = $this->get('list_sort');
            $keyword = $this->get('list_keyword');
            $screen_emails = $this->get('screen_emails');
            $opts = array('all' => $this->trans('All'), 'unseen' => $this->trans('Unread'),
                'seen' => $this->trans('Read'), 'flagged' => $this->trans('Flagged'),
                'unflagged' => $this->trans('Unflagged'), 'answered' => $this->trans('Answered'),
                'unanswered' => $this->trans('Unanswered'));
            if ($this->get('conversation_list_own')) {
                $opts = array_filter($opts, function($name) use ($filter) {
                    return $name === $filter || !in_array($name, array('seen', 'unseen'), true);
                }, ARRAY_FILTER_USE_KEY);
            }

            $default_sort_order = $this->get('default_sort_order');
            if ($default_sort_order == 'arrival') {
                $sorts = array('arrival' => $this->trans('Arrival Date'), 'from' => $this->trans('From'),
                    'to' => $this->trans('To'), 'subject' => $this->trans('Subject'), 'date' => $this->trans('Sent Date'));
            } else {
                $sorts = array('date' => $this->trans('Sent Date'), 'from' => $this->trans('From'),
                    'to' => $this->trans('To'), 'subject' => $this->trans('Subject'), 'arrival' => $this->trans('Arrival Date'));
            }

            $custom = '<form id="imap_filter_form" method="GET" class="d-flex align-content-center">';
            $custom .= '<input type="hidden" name="'. $this->get("page_param_name") .'" value="message_list" />';
            $custom .= '<input type="hidden" name="list_path" value="'.$this->html_safe($this->get('list_path')).'" />';
            $custom .= '<input type="hidden" name="list_page" value="'.$this->html_safe($this->get('list_page')).'" />';
            $custom .= '<input type="search" placeholder="'.$this->trans('Search').
                '" class="imap_keyword form-control form-control-sm" name="keyword" value="'.$this->html_safe($keyword).'" />';
            if ($screen_emails) {
                $custom .= '<input type="hidden" value="1" name="screen_emails"/>';
            }
            $custom .= '<select name="sort" class="imap_sort form-control form-control-sm">';
            foreach ($sorts as $name => $val) {
                $custom .= '<option ';
                if ($name == $sort) {
                    $custom .= 'selected="selected" ';
                }
                $custom .= 'value="'.$name.'">'.$val.' &darr;</option>';
                $custom .= '<option ';
                if ('-'.$name == $sort) {
                    $custom .= 'selected="selected" ';
                }
                $custom .= 'value="-'.$name.'">'.$val.' &uarr;</option>';
            }
            $custom .= '</select>';

            $custom .= '<select name="filter" class="imap_filter form-control form-control-sm">';
            foreach ($opts as $name => $val) {
                $custom .= '<option ';
                if ($name == $filter) {
                    $custom .= 'selected="selected" ';
                }
                $custom .= 'value="'.$name.'">'.$val.'</option>';
            }
            $custom .= '</select></form>';

            if ($this->get('custom_list_controls_type') == 'remove') {
                $custom .= '<a class="remove_source" title="'.$this->trans('Remove this folder from combined pages').
                    '" href=""><i class="bi bi-x-circle-fill refresh_list"></i></a><a style="display: none;" class="add_source" title="'.
                    $this->trans('Add this folder to combined pages').'" href=""><i class="bi bi-check-circle-fill refresh_list"></i></a>';
            }
            else {
                $custom .= '<a style="display: none;" class="remove_source" title="'.$this->trans('Remove this folder from combined pages').
                    '" href=""><i class="bi bi-x-circle-fill refresh_list"></i></a><a class="add_source" title="'.$this->trans('Add this folder to combined pages').
                    '" href=""><i class="bi bi-check-circle-fill refresh_list"></i></a>';
            }
            if ($this->get('folder')) {
                if ($this->get('screen_emails')) {
                    $custom .= '<span title="Dislike" class="screen-email-unlike cursor-pointer"><i class="bi bi-hand-thumbs-down-fill"></i></span><span title="Like" class="screen-email-like cursor-pointer"><i class="bi bi-hand-thumbs-up-fill"></i></span>';
                    if ($this->get('move_messages_in_screen_email')) {
                        $custom .= '<input type="hidden" value="1" id="move_messages_in_screen_email"/>';
                    } else {
                        $custom .= '<input type="hidden" value="0" id="move_messages_in_screen_email"/>';
                    }
                } else {
                    $path = $this->build_page_url('message_list', array(
                        'list_path' => $this->html_safe($this->get('list_path')),
                        'screen_emails' => 1,
                    ));
                    $custom .= '<a title="'.sprintf($this->trans('Screen %s first emails'), $this->get('first_time_screen_emails')).
                    '" href="'. $path .'"><i class="bi bi-hand-thumbs-up-fill"></i></a>';
                }
            }
            $this->out('custom_list_controls', $custom);
        }
    }
}

/**
 * Button to switch a message list between messages and conversations
 * @subpackage imap/output
 */
class Hm_Output_conversation_list_toggle extends Hm_Output_Module {
    protected function output() {
        $mode = $this->get('conversation_list_toggle');
        if ($mode) {
            $label = $this->trans($mode === 'list' ? 'Show as messages' : 'Show as conversations');
            $this->out('list_view_control', '<a class="conversation_toggle" data-mode="'.$mode.'" title="'.$label.'" aria-label="'.$label.'" href="#"><i class="bi bi-'.($mode === 'list' ? 'list-ul' : 'chat-square-text').'"></i></a>');
        }
    }
}

/**
 * Format a message part body for display
 * @subpackage imap/output
 */
class Hm_Output_filter_message_body extends Hm_Output_Module {
    /**
     * Format html, text, or image content
     */

    protected function output() {
        $auto_allow_images = false;
        $blocked_remote_resources = 0;
        $txt = '<div class="msg_text_inner">';
        if ($this->get('msg_text')) {
            $struct = $this->get('msg_struct_current', array());
            if (array_key_exists('envelope', $struct) && is_array($struct['envelope']) && count($struct['envelope']) > 0) {
                $txt .= format_imap_envelope($struct['envelope'], $this);
            }
            $subtype = isset($struct['subtype']) ? mb_strtolower($struct['subtype']) : '';
            $msgText = $this->get('msg_text');
            $enable_amp_email = $this->get('enable_amp_email', false);
            $has_amp_part = false;
            $msg_struct = $this->get('msg_struct', array());
            array_walk_recursive($msg_struct, function ($value, $key) use (&$has_amp_part) {
                if ($key === 'subtype' && mb_strtolower((string) $value) === 'x-amp-html') {
                    $has_amp_part = true;
                }
            });
            if (! $enable_amp_email && $has_amp_part) {
                $txt .= '<div class="amp_email_notice">' . $this->trans('This email contains AMP content, but AMP support is disabled. Showing the HTML fallback.') . '</div>';
            }
            if ($subtype == 'html' || $subtype == 'x-amp-html') {
                $allowed = $this->get('header_allow_images');
                if ($subtype == 'x-amp-html' && $enable_amp_email) {
                    if (! $allowed) {
                        $txt .= '<div class="amp_email_notice">' . $this->trans('This message uses AMP for Email. Remote content is blocked until external resources are allowed.') . '</div>';
                    }
                    $txt .= format_amp_email($msgText);
                    $this->out('msg_text', $txt . '</div>');
                    return;
                }
                $blocked_remote_resources = count_blocked_remote_email_css_resources($msgText);
                // Everything in the message starting with src="http:// or src="https:// or src='http:// or src='https://
                $externalResRegexp = '/src="(https?:\/\/[^"]*)"|src=\'(https?:\/\/[^\']*)\'/i';

                if ($allowed) {
                    $images_whitelist = $this->get('images_whitelist');
                    $sender_email = $this->get('sender_email');
                    $images_blacklist = $this->get('images_blacklist');
                    $auto_allow_images = in_array($sender_email, $images_whitelist)
                        && ! in_array($sender_email, $images_blacklist);

                    if (! in_array($sender_email, $images_blacklist)) {
                        $msgText = preg_replace_callback($externalResRegexp, function ($matches) {
                            return 'data-src="' . $matches[1] . '" ' . 'src="" ' . 'data-message-part="' . $this->html_safe($this->get('imap_msg_part')) . '"';
                        }, $msgText);
                    }

                    if (in_array($sender_email, $images_blacklist)) {
                        $blocked_remote_resources = 0;
                        $msgText = preg_replace_callback('/\<[^>]*(src="(https?:\/\/[^"]*)"|src=\'(https?:\/\/[^\']*)\')[^>]*\>/i', function ($matches) {
                            return '';
                        }, $msgText);

                        $msgText = '<div data-external-resources-blocked="1"></div>' . $msgText;
                    }
                }

                $msgText = sanitize_email_html($msgText);
                $txt .= '<div class="msg_html_part">' . format_msg_html($msgText, $allowed) . '</div>';
            }
            elseif (isset($struct['type']) && mb_strtolower($struct['type']) == 'image') {
                $txt .= format_msg_image($this->get('msg_text'), mb_strtolower($struct['subtype']));
            }
            else {
                $plainContent = '';
                if ($this->get('imap_msg_part') === "0") {
                    $plainContent = format_msg_text($this->get('msg_text'), $this, false);
                }
                else {
                    $plainContent = format_msg_text($this->get('msg_text'), $this);
                }
                $txt .= '<div class="msg_plain_part">' . $plainContent . '</div>';
            }
        }
        if ($auto_allow_images) {
            $txt = preg_replace(
                '/^<div class="msg_text_inner">/',
                '<div class="msg_text_inner" data-auto-allow-images="1">',
                $txt,
                1
            );
        }
        elseif ($blocked_remote_resources > 0) {
            $txt = preg_replace(
                '/^<div class="msg_text_inner">/',
                '<div class="msg_text_inner" data-blocked-remote-resources="' . (int) $blocked_remote_resources . '">',
                $txt,
                1
            );
        }
        $txt .= '</div>';
        $this->out('msg_text', $txt);
    }
}

/**
 * Format the message part section of the message view
 * @subpackage imap/output
 */
class Hm_Output_filter_message_struct extends Hm_Output_Module {
    /**
     * Build message part section HTML
     */
    protected function output() {
        if ($this->get('msg_struct')) {
            $res = '<table class="msg_parts">';
            if (!$this->get('is_mobile')) {
                $res .= '<colgroup><col class="msg_part_mime"><col class="msg_part_size">';
                $res .= '<col class="msg_part_encoding"><col class="msg_part_charset"><col class="msg_part_desc">';
                $res .= '<col class="msg_part_download"></colgroup>';
            }
            $part = $this->get('imap_msg_part', '1');
            $args = $this->get('msg_download_args', '');
            $att_args = $this->get('msg_attachment_remove_args', '');
            $showMsgArgs = $this->get('msg_show_args', '');
            $res .=  format_msg_part_section($this->get('msg_struct'), $this, $part, $args, $att_args);
            $res .= '</table>';
            $res .= format_attached_image_section($this->get('msg_struct'), $this, $showMsgArgs);
            $this->out('msg_parts', $res);
        }
    }
}

/**
 * Format the conversation of the message view
 * @subpackage imap/output
 */
class Hm_Output_filter_message_conversation extends Hm_Output_Module {
    private $server_id = '';
    private $current_folder = '';

    protected function output() {
        $messages = array_values($this->get('conversation_messages', array()));
        $current = $this->get('conversation_current', array());
        $position = null;
        foreach ($messages as $index => $msg) {
            if ($msg['folder'] === ($current['folder'] ?? null) && (string) $msg['uid'] === (string) ($current['uid'] ?? '')) {
                $position = $index;
            }
        }
        if ($position === null) {
            return;
        }
        $this->server_id = $this->html_safe($this->get('conversation_server_id', ''));
        $this->current_folder = $current['folder'];
        $total = count($messages);
        $last = $total - 1;

        $visible = array_flip(array_filter(array(0, $position - 1, $position, $last - 1, $last), function ($i) { return $i >= 0; }));
        $hidden = array();
        for ($i = 0; $i < $total; $i++) {
            if (!isset($visible[$i]) && (isset($hidden[$i - 1]) || ($i + 1 < $total && !isset($visible[$i + 1])))) {
                $hidden[$i] = true;
            }
        }

        $thread = '';
        $senders = array();
        foreach ($messages as $index => $msg) {
            $sender = $this->sender($msg);
            $senders[mb_strtolower($sender['email'] ?: $sender['name'])] = $sender;
            if (isset($hidden[$index]) && !isset($hidden[$index - 1])) {
                $run = 0;
                while (isset($hidden[$index + $run])) {
                    $run++;
                }
                $thread .= $this->gap($run, $index < $position);
            }
            $thread .= $this->item($msg, $index + 1, $total, array(
                'current' => $index === $position,
                'open' => $index === $position || $index === $last,
                'hidden' => isset($hidden[$index]),
                'last' => $index === $last,
            ));
        }

        $people = '';
        foreach (array_slice($senders, 0, 4) as $sender) {
            $people .= $this->avatar($sender, 'conversation_people_avatar');
        }
        $names = implode(', ', array_map(function ($sender) { return $sender['name']; }, $senders));
        $subject = trim($messages[0]['subject'] ?? '') ?: trim($messages[$position]['subject'] ?? '') ?: $this->trans('[No Subject]');
        $read = $this->get('conversation_mark_read', true) ? ' data-mark-read="1"' : '';
        $summary = $tools = '';
        if ($total > 1) {
            $summary = '<div class="conversation_people" title="'.$this->html_safe($names).'">'.
                '<span class="conversation_people_stack" aria-hidden="true">'.$people.'</span>'.
                '<span class="text-truncate">'.sprintf($this->trans('%d messages'), $total).' · '.$this->html_safe($names).'</span>'.
                '</div>';
            $tools = $this->tool('conversation_expand_all', 'arrows-expand', 'Expand all').
                $this->tool('conversation_collapse_all', 'arrows-collapse', 'Collapse all').
                $this->tool('conversation_headers_all', 'card-list', 'Headers', ' aria-pressed="false"');
        }
        elseif ($this->get('conversations_pending', false)) {
            $tools = '<span class="conversation_loading spinner-border spinner-border-sm text-secondary" role="status"></span>';
        }

        $this->out('conversation_display', '<section class="msg_conversation'.($total > 1 ? '' : ' is_single').'"'.$read.' aria-label="'.$this->trans($total > 1 ? 'Conversation' : 'Message').'">'.
            '<header class="conversation_bar">'.
            '<div class="conversation_heading">'.
            '<h2 class="conversation_subject">'.$this->html_safe($subject).'</h2>'.
            $summary.
            '</div>'.
            '<div class="conversation_tools">'.$tools.'</div></header>'.
            '<div class="conversation_events">'.$this->events().'</div>'.
            '<div class="conversation_thread">'.$thread.'</div>'.
            '<div class="conversation_nav"><span class="small_header d-none"></span></div></section>');
    }

    private function events() {
        $events = $this->get('conversation_events', array());
        $open = array_search(true, array_column($events, 'current'), true);
        $open = $open === false ? array_key_last($events) : $open;
        $res = '';
        foreach ($events as $index => $event) {
            $res .= $this->event($event, $this->get('conversation_calendar', array())[$index] ?? null, $index === $open);
        }
        return $res;
    }

    private function event($event, $calendar, $open) {
        $title = $event['title'] ?: $this->trans('[No Subject]');
        $row = function ($icon, $content, $tip = '') {
            return '<div class="conversation_event_row"'.($tip ? ' title="'.$this->html_safe($tip).'"' : '').'><i class="bi bi-'.$icon.'" aria-hidden="true"></i><div>'.$content.'</div></div>';
        };
        $rows = '';
        if ($event['location']) {
            $location = $this->html_safe($event['location']);
            $rows .= $row('geo-alt', preg_match('#^https?://\S+$#i', $event['location']) ? '<a href="'.$location.'" target="_blank" rel="noopener noreferrer">'.$location.'</a>' : $location);
        }
        if ($event['repeat']) {
            $repeats = array('day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly');
            $rows .= $row('arrow-repeat', $this->trans($repeats[$event['repeat']]));
        }
        $organizer = $event['organizer'];
        $guests = array();
        foreach ($event['attendees'] as $guest) {
            if (mb_strtolower($guest['email']) !== mb_strtolower($organizer['email'] ?? '')) {
                $guests[] = $guest['name'];
            }
        }
        if ($organizer || $guests) {
            $shown = count($guests) > 4 ? array_slice($guests, 0, 3) : $guests;
            $names = $this->html_safe(implode(', ', $shown));
            if (count($guests) > count($shown)) {
                $names = sprintf($this->trans('%s and %d others'), $names, count($guests) - count($shown));
            }
            $rows .= $row('people', ($organizer ? '<div>'.$this->html_safe($organizer['name']).' <span class="conversation_event_note">– '.$this->trans('Organizer').'</span></div>' : '').
                ($names ? '<div class="conversation_event_note">'.$names.'</div>' : ''), implode(', ', $guests));
        }
        $button = '';
        if ($calendar && !$event['cancelled']) {
            $same_day = array_map(function ($other) {
                return date('H:i', $other['ts']).' '.$other['title'];
            }, $calendar['same_day']);
            $rows .= $row('calendar3', $this->html_safe(implode(', ', $same_day)) ?: $this->trans('No events on this date'));
            $button = '<button type="button" class="btn btn-sm btn-primary conversation_event_add"'.
                ($calendar['added'] ? ' disabled' : '').
                ' data-title="'.$this->html_safe($title).'"'.
                ' data-date="'.date('Y-m-d', $event['start']).'"'.
                ' data-time="'.date('H:i', $event['start']).'"'.
                ' data-repeat="'.($event['repeat_forever'] ? $event['repeat'] : 'none').'"'.
                ' data-detail="'.$this->html_safe(trim($event['location']."\n".mb_substr($event['description'], 0, 1000))).'"'.
                ' data-added="'.$this->trans('In your calendar').'">'.
                $this->trans($calendar['added'] ? 'In your calendar' : 'Add to calendar').'</button>';
        }
        return '<details class="conversation_event'.($event['cancelled'] ? ' is_cancelled' : '').'"'.($event['current'] ? ' data-current="1"' : '').($open ? ' open' : '').'>'.
            '<summary><span class="conversation_event_day" aria-hidden="true"><span>'.$this->trans(date('M', $event['start'])).'</span>'.date('j', $event['start']).'</span>'.
            '<span class="conversation_event_heading"><span class="conversation_event_when">'.$this->html_safe($this->event_dates($event)).
            ($event['cancelled'] ? ' <span class="conversation_event_status">'.$this->trans('Cancelled').'</span>' : '').'</span>'.
            '<span class="conversation_event_title">'.$this->html_safe($title).'</span></span>'.
            '<i class="bi bi-chevron-down" aria-hidden="true"></i></summary>'.
            '<div class="conversation_event_body">'.$rows.'<div class="conversation_event_actions">'.$button.'</div></div></details>';
    }

    private function event_dates($event) {
        $day = function ($timestamp) {
            return $this->trans(date('D', $timestamp)).' '.date('j', $timestamp).' '.$this->trans(date('M', $timestamp)).
                (date('Y', $timestamp) === date('Y') ? '' : ' '.date('Y', $timestamp));
        };
        $start = $day($event['start']);
        $end = $day($event['all_day'] ? strtotime('-1 day', $event['end']) : $event['end']);
        if ($event['all_day']) {
            return $start === $end ? $start.' • '.$this->trans('All day') : $start.' – '.$end;
        }
        $from = date('H:i', $event['start']);
        $to = date('H:i', $event['end']);
        if ($start !== $end) {
            return $start.' • '.$from.' – '.$end.' • '.$to;
        }
        return $start.' • '.$from.($event['end'] > $event['start'] ? ' – '.$to : '');
    }

    private function tool($class, $icon, $label, $attrs = '') {
        return '<button type="button" class="conversation_icon_btn '.$class.'" title="'.$this->trans($label).'"'.$attrs.'>'.
            '<i class="bi bi-'.$icon.'"></i><span class="conversation_label">'.$this->trans($label).'</span></button>';
    }

    private function sender($msg) {
        $sender = process_address_fld(conversation_addresses($msg['from'] ?? ''))[0] ?? array('label' => '', 'email' => '');
        return array(
            'name' => trim($sender['label']) ?: trim($sender['email']) ?: $this->trans('[No From]'),
            'email' => trim($sender['email']),
        );
    }

    private function avatar($sender, $class) {
        $hue = conversation_avatar_hue($sender['email'] ?: $sender['name']);
        return '<span class="'.$class.'" style="background-color: hsl('.$hue.', 52%, 44%)">'.
            $this->html_safe(mb_strtoupper(mb_substr($sender['name'], 0, 1))).'</span>';
    }

    private function date($raw) {
        $timestamp = strtotime($raw);
        if (!$timestamp) {
            return array($raw, $raw);
        }
        $full = date('D, j M Y H:i', $timestamp).' ('.translate_time_str(human_readable_interval($raw), $this).')';
        if (date('Ymd', $timestamp) === date('Ymd')) {
            return array(date('H:i', $timestamp), $full);
        }
        $year = date('Y', $timestamp) === date('Y') ? '' : ' '.date('Y', $timestamp);
        return array(date('j', $timestamp).' '.$this->trans(date('M', $timestamp)).$year, $full);
    }

    private function gap($count, $older) {
        $label = sprintf($this->trans($older ? '%d older messages' : '%d more messages'), $count);
        return '<div class="conversation_gap" role="button" tabindex="0" aria-expanded="false" aria-label="'.$this->html_safe($label).'">'.
            '<div class="conversation_gap_rail"><span class="conversation_gap_dot" aria-hidden="true">'.$count.'</span></div>'.
            '<span class="conversation_gap_label">'.$this->html_safe($label).'</span></div>';
    }

    private function body($body) {
        if (!$body) {
            return '<div class="conversation_body"></div>';
        }
        $text = in_array($body['subtype'], array('html', 'x-amp-html'), true)
            ? format_msg_html(sanitize_email_html($body['text']))
            : format_msg_text($body['text'], $this);
        return '<div class="conversation_body" data-loaded="1"><div class="conversation_text">'.$text.'</div></div>';
    }

    private function attachments($msg, $download) {
        if (empty($msg['attachments'])) {
            return '';
        }
        $res = '<div class="conversation_attachments download_link">';
        foreach ($msg['attachments'] as $file) {
            $res .= '<a class="conversation_attachment" href="#" data-src="'.$download.'&amp;imap_msg_part='.$this->html_safe($file['part']).'" title="'.$this->html_safe($file['name']).'">'.
                '<i class="bi bi-'.conversation_attachment_icon($file).'"></i><span class="text-truncate">'.$this->html_safe($file['name']).'</span>'.
                '<span class="conversation_attachment_size">'.$this->html_safe($file['size']).'</span></a>';
        }
        return $res.'</div>';
    }

    private function actions($msg, $id, $args, $flagged, $unseen) {
        $label = function ($icon, $text) {
            return '<i class="bi bi-'.$icon.'"></i><span class="conversation_label">'.$this->trans($text).'</span>';
        };
        $link = function ($class, $type, $icon, $text) use ($args, $label) {
            return '<a class="'.$class.' btn btn-sm" href="'.$this->build_page_url('compose', array($type => 1), true).$args.'" title="'.$this->trans($text).'">'.$label($icon, $text).'</a>';
        };
        $button = function ($action, $icon, $text, $hidden = false) use ($label) {
            return '<button type="button" class="btn btn-sm'.($hidden ? ' d-none' : '').'" data-conversation-action="'.$action.'" title="'.$this->trans($text).'">'.$label($icon, $text).'</button>';
        };
        $folders = function ($action, $icon, $text) use ($label) {
            return '<div class="position-relative"><button type="button" class="btn btn-sm dropdown-toggle" data-conversation-move="'.$action.'" data-bs-toggle="dropdown" title="'.$this->trans($text).'">'.$label($icon, $text).'</button>'.
                '<div class="move_to_location dropdown-menu"></div></div>';
        };
        $forward = str_replace(
            array('dropdownMenuForward', '>'.$this->trans('Forward').'</button>'),
            array($id.'_forward', '>'.$label('forward', 'Forward').'</button>'),
            forward_dropdown($this, $args)
        );
        $source = $this->build_page_url('message_source', array(
            'imap_msg_uid' => $this->html_safe($msg['uid']),
            'imap_server_id' => $this->server_id,
            'imap_folder' => bin2hex($msg['folder']),
        ), true);
        return '<div class="conversation_actions">'.
            $link('reply_link', 'reply', 'reply', 'Reply').
            $link('reply_all_link', 'reply_all', 'reply-all', 'Reply-all').
            $forward.
            $button('flag', 'flag', 'Flag', $flagged).
            $button('unflag', 'flag-fill', 'Unflag', !$flagged).
            (empty($msg['own']) ? $button('unread', 'envelope', 'Unread', $unseen).$button('read', 'envelope-open', 'Read', !$unseen) : '').
            $button('delete', 'trash', 'Delete').
            $folders('copy', 'copy', 'Copy').
            $folders('move', 'folder-symlink', 'Move').
            ($msg['folder'] === $this->get('conversation_archive_folder') ? '' : $button('archive', 'archive', 'Archive')).
            '<a class="btn btn-sm" href="'.$source.'" target="_blank" rel="noopener" title="'.$this->trans('Show Source').'">'.$label('code-slash', 'Show Source').'</a>'.
            '</div>';
    }

    private function item($msg, $position, $total, $state) {
        $sender = $this->sender($msg);
        $to = format_imap_from_fld(conversation_addresses($msg['to'] ?? ''));
        $preview = conversation_preview($msg['preview_msg'] ?? '') ?: trim($msg['subject'] ?? '');
        list($date, $full_date) = $this->date($msg['date'] ?: $msg['internal_date']);
        $flags = $msg['flags'] ?? '';
        $unseen = !$state['current'] && empty($msg['own']) && !mb_stristr($flags, 'seen');
        $flagged = (bool) mb_stristr($flags, 'flagged');
        $folder = bin2hex($msg['folder']);
        $uid = $this->html_safe($msg['uid']);
        $folder_name = $this->html_safe($msg['folder_name'] ?? $msg['folder']);
        $id = 'conversation_'.$folder.'_'.$uid;
        $args = sprintf('&amp;list_path=imap_%s_%s&amp;uid=%s', $this->server_id, $folder, $uid);
        $classes = array('conversation_item');
        foreach (array('current', 'open', 'hidden', 'last') as $key) {
            if ($state[$key]) {
                $classes[] = 'is_'.$key;
            }
        }
        if ($unseen) {
            $classes[] = 'is_unread';
        }
        if ($flagged) {
            $classes[] = 'is_flagged';
        }
        if (!empty($msg['own'])) {
            $classes[] = 'is_own';
        }

        $sub = '<div class="conversation_sub">'.
            ($to ? '<span class="text-truncate">'.$this->trans('to').' '.$this->html_safe($to).'</span>' : '').
            '<button type="button" class="conversation_details_btn" aria-expanded="false" aria-controls="'.$id.'_details">'.$this->trans('Details').' <i class="bi bi-chevron-down"></i></button>'.
            '</div>';

        if ($state['current']) {
            $card = '<div class="conversation_card conversation_current_card"></div>';
            $body = '<div class="conversation_body conversation_current_body" data-loaded="1"></div>'.$this->attachments($msg, $this->build_page_url('message', array(), true).$args.'&amp;imap_download_message=1');
            $actions = '<div class="conversation_actions conversation_current_actions"></div>';
        }
        else {
            $tags = array_filter(array_map(function ($flag) {
                $flag = trim(str_replace('\\', '', $flag));
                return in_array(mb_strtolower($flag), array('', 'recent', '$hasattachment', '$hasnoattachment'), true) ? '' : $this->trans($flag);
            }, explode(' ', $flags)));
            $card = '<div class="conversation_card"><dl>'.
                '<dt>'.$this->trans('Date').'</dt><dd>'.$this->html_safe($full_date).'</dd>'.
                '<dt>'.$this->trans('From').'</dt><dd>'.$this->html_safe($sender['name']).($sender['email'] && $sender['email'] !== $sender['name'] ? ' &lt;'.$this->html_safe($sender['email']).'&gt;' : '').'</dd>'.
                ($to ? '<dt>'.$this->trans('To').'</dt><dd>'.$this->html_safe($to).'</dd>' : '').
                '<dt>'.$this->trans('Folder').'</dt><dd>'.$folder_name.'</dd>'.
                ($tags ? '<dt>'.$this->trans('Tags').'</dt><dd>'.$this->html_safe(implode(', ', $tags)).'</dd>' : '').
                '</dl><div class="conversation_card_links">'.
                '<button type="button" class="conversation_all_headers" aria-expanded="false">'.$this->trans('All headers').'</button>'.
                '<a href="'.$this->build_page_url('message', array(), true).$args.'">'.$this->trans('Open').'</a>'.
                '</div></div>';
            $body = $this->body($msg['body'] ?? null).$this->attachments($msg, $this->build_page_url('message', array(), true).$args.'&amp;imap_download_message=1');
            $actions = $this->actions($msg, $id, $args, $flagged, $unseen);
        }

        $toggle = $count = '';
        $time = $this->html_safe($date);
        if ($total > 1) {
            $toggle = ' role="button" tabindex="0" aria-expanded="'.($state['open'] ? 'true' : 'false').'" aria-controls="'.$id.'_detail"';
            $count = '<span class="conversation_count" title="'.sprintf($this->trans('Message %d of %d'), $position, $total).'">'.$position.'/'.$total.'</span>';
        }
        else {
            $time = '<span class="d-lg-none">'.$time.'</span><span class="d-none d-lg-inline">'.$this->html_safe($full_date).'</span>';
        }

        return '<article class="'.implode(' ', $classes).'" id="'.$id.'" data-uid="'.$uid.'" data-folder="'.$folder.'" data-server-id="'.$this->server_id.'">'.
            '<div class="conversation_rail">'.$this->avatar($sender, 'conversation_avatar').'</div>'.
            '<div class="conversation_main">'.
            '<div class="conversation_head"'.$toggle.'>'.
            '<div class="conversation_meta">'.
            '<span class="conversation_name text-truncate">'.$this->html_safe($sender['name']).'</span>'.
            '<span class="conversation_dot"><span class="visually-hidden">'.$this->trans('Unread').'</span></span>'.
            '<i class="bi bi-star-fill conversation_star" title="'.$this->trans('Flagged').'"></i>'.
            ($msg['folder'] !== $this->current_folder ? '<span class="conversation_folder">'.$folder_name.'</span>' : '').
            '<time class="conversation_time" title="'.$this->html_safe($full_date).'">'.$time.'</time>'.
            '</div>'.
            '<div class="conversation_fold conversation_summary"><div><div class="conversation_preview_line">'.
            '<span class="conversation_preview">'.$this->html_safe($preview).'</span>'.
            $count.
            '</div></div></div>'.
            '</div>'.
            '<div class="conversation_fold conversation_detail" id="'.$id.'_detail"'.($state['open'] ? '' : ' inert').'><div>'.
            $sub.
            '<div class="conversation_details" id="'.$id.'_details"><div>'.$card.'</div></div>'.
            $body.
            $actions.
            '</div></div></div></article>';
    }
}

/**
 * Format the message headers section of the message view
 * @subpackage imap/output
 */
class Hm_Output_filter_message_headers extends Hm_Output_Module {
      protected function output() {
        $mailbox_name = $this->get('mailbox_name');
        $headers = $this->get('msg_headers', array());
        $lc_headers = lc_headers($headers);

        $filter_headers = [
            'from'     => addr_parse($lc_headers['from'] ?? '')['email'] ?? '',
            'to'       => $lc_headers['to'] ?? '',
            'subject'  => $lc_headers['subject'] ?? '',
            'reply-to' => $lc_headers['reply-to'] ?? '',
        ];
        if ($this->get('msg_headers')) {
            $txt = '';
            $small_headers = array('subject', 'x-snoozed', 'date', 'from', 'to', 'reply-to', 'cc', 'x-original-bcc', 'flags');
            $reply_args = sprintf('&amp;list_path=%s&amp;uid=%s',
                $this->html_safe($this->get('msg_list_path')),
                $this->html_safe($this->get('msg_text_uid'))
            );
            $msg_part = $this->get('imap_msg_part');
            $headers = $this->get('msg_headers', array());
            if (!array_key_exists('subject', lc_headers($headers)) || !trim(lc_headers($headers)['subject'])) {
                $headers['subject'] = $this->trans('[No Subject]');
            }

            // Start Bootstrap container
            $txt .= '<div class="container-fluid p-0 ml-0 border-bottom border-secondary-subtle text-muted msg_header_block">';

            foreach ($small_headers as $fld) {
                foreach ($headers as $name => $value) {
                    if ($fld == mb_strtolower($name)) {
                        if ($fld == 'subject') {
                            $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                            $txt .= '<div class="col-12">';
                            if (array_key_exists('flags', lc_headers($headers)) && mb_stristr(lc_headers($headers)['flags'], 'flagged')) {
                                $txt .= '<i class="bi bi-star-half account_icon"></i> ';
                            }
                            $txt .= '<span class="fs-5 fw-normal text-dark js-header_subject">' . $this->html_safe($value) . '</span>';
                            $txt .= '</div></div>';
                        }
                        elseif ($fld == 'x-snoozed') {
                            $snooze_header = parse_delayed_header($value, 'X-Snoozed');
                            $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                            $txt .= '<div class="col-md-2"><span class="text-muted">'.$this->trans('Snoozed').'</span></div>';
                            $txt .= '<div class="col-md-10">'.$this->trans('Until').' '.$this->html_safe($snooze_header['until']).' <a href="#" data-value="unsnooze" class="unsnooze nexter_date_helper">Unsnooze</a></div>';
                            $txt .= '</div>';
                        }
                        elseif ($fld == 'date') {
                            try {
                                $dt = new DateTime($value);
                                $value = sprintf('%s (%s)', $dt->format('c Z'), human_readable_interval($value));
                            } catch (Exception $e) {}
                            $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                            $txt .= '<div class="col-md-2 d-none d-md-block"><span class="text-muted">'.$this->trans($name).'</span></div>';
                            $txt .= '<div class="col-md-10"><small class="text-muted js-header_date">'.$this->html_safe($value).'</small></div>';
                            $txt .= '</div>';
                        }
                        elseif($fld == 'from'){
                            $regexp = '/\s*(.*[^\s])\s*<\s*(.*[^\s])\s*>/';
                            $contact_email = "";
                            $contact_name = "";

                            if(preg_match($regexp, $value, $matches)){
                                $contact_name = $matches[1];
                                $contact_email =  $matches[2];
                            }else{
                                $EmailRegexp = "/[\._a-zA-Z0-9-]+@[\._a-zA-Z0-9-]+/i";
                                if(preg_match($EmailRegexp, $value, $matches)){
                                    $contact_email = $matches[0];
                                }
                            }

                            $this->out('sender_email', $contact_email);

                            $contact_store = $this->get('contact_store');
                            $contact = !$contact_store ? null : $contact_store->get(null, false, $contact_email);
                            $contact_exists = !empty($contact);

                            $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                            $txt .= '<div class="col-md-2 d-none d-sm-block"><span class="text-muted">'.$this->trans($name).'</span></div>';
                            $txt .= '<div class="col-md-10">';
                            $txt .= '<div class="dropdown">';
                            $txt .= '<a id="contact_info" data-bs-toggle="dropdown" class="dropdown-toggle text-decoration-none js-header_from" href="#">' . $this->html_safe($value) . '</a>';
                            $txt .= '<div class="dropdown-menu p-3" id="contact_popup" aria-labelledby="dropdownMenuContact">';
                            $txt .= '<div id="contact_popup_body">';

                            if($contact_exists){
                                $txt .= '<div class="d-flex flex-column gap-2">';
                                $txt .= '<div class="d-flex"><span class="fw-bold me-2">Name:</span><span>'.$this->html_safe($contact->value('display_name')).'</span></div>';
                                $txt .= '<div class="d-flex"><span class="fw-bold me-2">Email:</span><span>'.$this->html_safe($contact->value('email_address')).'</span></div>';
                                $txt .= '<div class="d-flex"><span class="fw-bold me-2">Tel:</span><span><a href="tel:'.$this->html_safe($contact->value('phone_number')).'" data-external="true">'.$this->html_safe($contact->value('phone_number')).'</a></span></div>';
                                $txt .= '<div class="d-flex"><span class="fw-bold me-2">Source:</span><span>'.$this->html_safe($contact->value('source')).'</span></div>';
                                $txt .= '</div>';
                            } else {
                                $txt .= '<div class="popup-container_footer">';
                                $txt .= '<button onclick="return add_contact_from_popup(event)" class="add_contact_btn btn btn-primary" type="button" value="">'.$this->trans('Add local contacts').'</button>';
                                $txt .= '</div>';
                            }

                            $txt .= '</div></div></div></div></div>';
                        }
                        elseif ($fld == 'reply-to') {
                            $from = addr_parse(lc_headers($headers)['from'] ?? '');
                            $replyEmails = array_map(function ($addr) {
                                return $addr['email'];
                            }, process_address_fld(lc_headers($headers)['reply-to'] ?? ''));

                            if (count($replyEmails) === 1 && ($replyEmails[0] === $from['email'])) {
                                $txt .= '<div class="row g-0 py-1 long_header">';
                                $txt .= '<div class="col-md-2 col-12"><span class="text-muted">'.$this->html_safe($name).'</span></div>';
                                $txt .= '<div class="col-md-9 col-12">'.$this->html_safe($value).'</div>';
                                $txt .= '</div>';
                            } else {
                                $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                                $txt .= '<div class="col-md-2"><span class="text-muted">'.$this->trans($name).'</span></div>';
                                $txt .= '<div class="col-md-10">'.$this->html_safe(join(',', $replyEmails)).'</div>';
                                $txt .= '</div>';
                            }
                        }
                        else {
                            if (mb_strtolower($name) == 'flags') {
                                $name = $this->trans('Tags');
                                $value = str_replace('\\', '', $value);
                                $new_value = array();
                                foreach (explode(' ', $value) as $v) {
                                    // Keywords servers set on their own, Dovecot 2.4 does by default
                                    if (in_array(mb_strtolower(trim($v)), array('$hasattachment', '$hasnoattachment'))) {
                                        continue;
                                    }
                                    $new_value[] = $this->trans(trim($v));
                                }
                                $value = implode(', ', $new_value);
                            }
                            if (mb_strtolower($name) == 'x-original-bcc') {
                                $name = 'Bcc';
                            }
                            $txt .= '<div class="row g-0 py-0 py-sm-1 small_header d-flex">';
                            $txt .= '<div class="col-md-2"><span class="text-muted">'.$this->trans($name).'</span></div>';
                            $txt .= '<div class="col-md-10 col-12 js-header_' . strtolower($name) . '">'.$this->html_safe($value).'</div>';
                            $txt .= '</div>';
                        }
                        break;
                    }
                }
            }
            $is_draft = array_key_exists('flags', lc_headers($headers)) && mb_stristr(lc_headers($headers)['flags'], 'draft');
            if($is_draft) {
                $txt .= '<div class="row g-0 py-2"><div class="col-12 text-center text-md-start"><a class="btn btn-primary" href="'.$this->build_page_url('compose', array(
                    'imap_draft' => 1,
                )).$reply_args.'"><i class="bi bi-pencil"></i> '.$this->trans('Edit Draft').'</a></div></div>';
            }
            foreach ($headers as $name => $value) {
                if (!in_array(mb_strtolower($name), $small_headers)) {
                    if (is_array($value)) {
                        foreach ($value as $line) {
                            $txt .= '<div class="row g-0 py-1 long_header">';
                            $txt .= '<div class="col-md-2 col-12"><span class="text-muted">'.$this->html_safe($name).'</span></div>';
                            $txt .= '<div class="col-md-9 col-12">'.$this->html_safe($line).'</div>';
                            $txt .= '</div>';
                        }
                    } else {
                        $txt .= '<div class="row g-0 py-1 long_header">';
                        $txt .= '<div class="col-md-2 col-12"><span class="text-muted">'.$this->html_safe($name).'</span></div>';
                        $txt .= '<div class="col-md-9 col-12">'.$this->html_safe($value).'</div>';
                        $txt .= '</div>';
                    }
                }
            }

            if ($this->get('list_headers')) {
                $txt .= format_list_headers($this);
            }

            $lc_headers = lc_headers($headers);
            $all_recipients = array();
            if (array_key_exists('to', $lc_headers)) {
                $all_recipients = array_merge($all_recipients, process_address_fld($lc_headers['to']));
            }
            if (array_key_exists('cc', $lc_headers)) {
                $all_recipients = array_merge($all_recipients, process_address_fld($lc_headers['cc']));
            }
            // Get current user email and sender email
            $imap_server_id = null;
            $server_user = null;
            $sender_email = null;
            if (array_key_exists('from', $lc_headers)) {
                $imap_server_id = explode('_', $this->get('msg_list_path'))[1];
                $server = Hm_IMAP_List::get($imap_server_id, false);
                if ($server) {
                    $server_user = $server['user'];
                }
                $from_addrs = process_address_fld($lc_headers['from']);
                if (!empty($from_addrs)) {
                    $sender_email = $from_addrs[0]['email'];
                }
            }
            // Remove current user and the sender from recipients
            $other_recipients = array();
            foreach ($all_recipients as $addr) {
                if ($server_user && mb_strtolower($addr['email']) == mb_strtolower($server_user)) {
                    continue;
                }
                if ($sender_email && mb_strtolower($addr['email']) == mb_strtolower($sender_email)) {
                    continue;
                }
                $other_recipients[] = mb_strtolower($addr['email']);
            }
            // Unique recipients
            $other_recipients = array_unique($other_recipients);
            $size = count($other_recipients);

            // Action links section
            $txt .= '<div class="event_calendar_section"></div>';
            $txt .= '<div class="row g-0 py-3">';
            $txt .= '<div class="col-12 msg_actions">';
            $txt .= '<div class="d-flex flex-wrap gap-2 mb-3">';
            $txt .= '<a href="#" class="hlink all_headers text-decoration-none btn btn-sm btn-outline-secondary">'.$this->trans('All headers').'</a>';
            $txt .= '<a class="hlink small_headers text-decoration-none btn btn-sm btn-outline-secondary" href="#">'.$this->trans('Small headers').'</a>';
            $txt .= '</div>';

            $txt .= '<div class="d-flex flex-wrap gap-2">';
            if (!array_key_exists('flags', $lc_headers) || !mb_stristr($lc_headers['flags'], 'draft')) {
                $txt .= '<a class="reply_link hlink text-decoration-none btn btn-sm btn-outline-secondary" href="'.$this->build_page_url('compose', array(
                    'reply' => 1,
                ), true).$reply_args.'">'.$this->trans('Reply').'</a>';
                if ($size > 0) {
                    $txt .= '<a class="reply_all_link hlink text-decoration-none btn btn-sm btn-outline-secondary" href="'.$this->build_page_url('compose', array(
                        'reply_all' => 1,
                    ), true).$reply_args.'">'.$this->trans('Reply-all').'</a>';
                } else {
                    $txt .= '<a class="reply_all_link hlink disabled_link text-decoration-none">'.$this->trans('Reply-all').'</a>';
                }
                $txt .= forward_dropdown($this, $reply_args);
            }
            if (array_key_exists('flags', $lc_headers) && mb_stristr($lc_headers['flags'], 'flagged')) {
                $txt .= '<a id="flag_msg" class="flagged_link hlink text-decoration-none btn btn-sm btn-outline-secondary hide" data-state="unflagged" href="#">'.$this->trans('Flag').'</a>';
                $txt .= '<a id="unflag_msg" class="unflagged_link hlink text-decoration-none btn btn-sm btn-outline-secondary" data-state="flagged" href="#">'.$this->trans('Unflag').'</a>';
            } else {
                $txt .= '<a id="flag_msg" class="flagged_link hlink text-decoration-none btn btn-sm btn-outline-secondary" data-state="unflagged" href="#">'.$this->trans('Flag').'</a>';
                $txt .= '<a id="unflag_msg" class="unflagged_link hlink text-decoration-none btn btn-sm btn-outline-secondary hide" data-state="flagged" href="#">'.$this->trans('Unflag').'</a>';
            }

            $txt .= '<a class="hlink text-decoration-none btn btn-sm btn-outline-secondary" id="unread_message" href="#">'.$this->trans('Unread').'</a>';
            $txt .= '<a class="delete_link hlink text-decoration-none btn btn-sm btn-outline-secondary" id="delete_message" href="#">'.$this->trans('Delete').'</a>';
            $txt .= '<div class="position-relative"><a class="hlink text-decoration-none btn btn-sm btn-outline-secondary dropdown-toggle" id="copy_message" href="#" data-bs-toggle="dropdown">'.$this->trans('Copy').'</a><div class="move_to_location dropdown-menu" data-bs-auto-close="outside"></div></div>';
            $txt .= '<div class="position-relative"><a class="hlink text-decoration-none btn btn-sm btn-outline-secondary dropdown-toggle" id="move_message" href="#" data-bs-toggle="dropdown">'.$this->trans('Move').'</a><div class="move_to_location dropdown-menu" data-bs-auto-close="outside"></div></div>';
            if (!$this->get('is_archive_folder')) {
                if ($this->get('ews_inplace_archive_enabled') === false) {
                    $txt .= '<span class="d-inline-block" tabindex="0" title="'.$this->trans('In-Place Archive is not enabled for this Exchange account. Please contact your administrator.').'"><span class="btn btn-sm btn-outline-secondary disabled">'.$this->trans('Archive').'</span></span>';
                } else {
                    $txt .= '<a class="archive_link hlink text-decoration-none btn btn-sm btn-outline-secondary" id="archive_message" href="#">'.$this->trans('Archive').'</a>';
                }
            }

            if ($this->get('is_trash_folder')) {
                $txt .= '<a class="restore_link hlink text-decoration-none btn btn-sm btn-outline-secondary" id="restore_message" href="#">'.$this->trans('Restore').'</a>';
            }

            if($this->get('tags')){
                $txt .= tags_dropdown($this);
            }
            if (isset($lc_headers['x-schedule'])) {
                $txt .= schedule_dropdown($this, true);
            }

            $settings = $this->get('user_settings', array());
            if(array_key_exists('enable_snooze_setting', $settings) && $settings['enable_snooze_setting']) {
                $txt .= snooze_dropdown($this, isset($lc_headers['x-snoozed']));
            }
            if ($this->get('sieve_filters_enabled') && !$is_draft) {
                $server_id = $this->get('msg_server_id');
                $imap_server = $this->get('imap_accounts')[$server_id];
                if ($this->get('sieve_filters_client')) {
                    $user_config = $this->get('user_config');
                    $contact_list = $user_config->get('contacts', []);
                    $existing_emails = array_column($contact_list, 'email_address');
                    $sender = addr_parse($lc_headers['from'] ?? '')['email'];
                    $domain = '*@'.get_domain($sender);
                    $blocked_senders = get_blocked_senders_array($imap_server, $this->get('site_config'), $this->get('user_config'));
                    $sender_blocked = in_array($sender, $blocked_senders);
                    $domain_blocked = in_array($domain, $blocked_senders);
                    if(!in_array($sender, $existing_emails)){
                        $txt .= '<div class="dropdown d-inline-block"><a class="block_sender_link hlink dropdown-toggle text-decoration-none btn btn-sm btn-outline-danger '.($domain_blocked || $sender_blocked ? '" id="unblock_sender" data-target="'.($domain_blocked? 'domain':'sender').'"' : '"').' href="#" aria-labelledby="dropdownMenuBlockSender" data-bs-toggle="dropdown"><i class="bi bi-lock-fill"></i> <span id="filter_block_txt">'.$this->trans($domain_blocked ? 'Unblock Domain' : ($sender_blocked ? 'Unblock Sender' : 'Block Sender')).'</span></a>';
                        $txt .= block_filter_dropdown($this);
                        $txt .= '</div>';
                    }
                } else {
                    $txt .= '<span class="text-decoration-none btn btn-sm btn-outline-danger" data-bs-toogle="tooltip" title="This functionality requires the email server support &quot;Sieve&quot; technology which is not provided. Contact your email provider to fix it or enable it if supported."><i class="bi bi-lock-fill"></i> <span id="filter_block_txt">'.$this->trans('Block Sender').'</span></span>';
                }
            }
            $txt .= '<a class="hlink text-decoration-none btn btn-sm btn-outline-secondary" id="show_message_source" href="#">' . $this->trans('Show Source') . '</a>';

            $txt .= '<span id="extra-header-buttons" class="d-flex gap-2">'. $this->get('extra_header_buttons', '') . '</span>';
            $txt .= '<input type="hidden" class="move_to_type" value="" />';
            $txt .= '<input type="hidden" class="move_to_string1" value="'.$this->trans('Move to ...').'" />';
            $txt .= '<input type="hidden" class="move_to_string2" value="'.$this->trans('Copy to ...').'" />';
            $txt .= '<input type="hidden" class="move_to_string3" value="'.$this->trans('Removed non-IMAP messages from selection. They cannot be moved or copied').'" />';
            $txt .= '</div></div>';
            $txt .= '</div>';

            $this->out('msg_headers', $txt, false);
            $this->out('filter_headers', $filter_headers, false);
        }
    }
}

/**
 * Format configured IMAP servers for the servers page
 * @subpackage imap/output
 */
class Hm_Output_display_configured_imap_servers extends Hm_Output_Module {
    /**
     * Build HTML for configured IMAP servers
     */
    protected function output() {
        if ($this->get('single_server_mode')) {
            return '';
        }
        $list = array_filter($this->get('imap_servers', array()), fn($s) => ($s['type'] ?? null) !== 'ews');

        if (empty($list)) {
            return '';
        }

        $res = '<div class="subtitle mt-4 fw-bold"><i class="bi bi-envelope-at-fill me-2"></i>'.$this->trans('IMAP and JMAP Servers').'</div>';
        foreach ($list as $index => $vals) {
            $server_id = $vals['id'];
            $type = 'IMAP';

            if (array_key_exists('type', $vals) && $vals['type'] == 'jmap') {
                $type = 'JMAP';
            }

            if (array_key_exists('type', $vals) && $vals['type'] == 'ews') {
                continue;
            }

            if (array_key_exists('user', $vals) && !array_key_exists('nopass', $vals)) {
                $disabled = 'disabled="disabled"';
                $user_pc = $vals['user'];
                $pass_pc = $this->trans('[saved]');
                $pass_value = '*************';
            }
            elseif (array_key_exists('nopass', $vals)) {
                if (array_key_exists('user', $vals)) {
                    $user_pc = $vals['user'];
                }
                else {
                    $user_pc = '';
                }
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            else {
                $user_pc = '';
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            $res .= '<div class="' . mb_strtolower($type) . '_server mb-3">';
            $res .= '<form class="imap_connect" method="POST"><div class="row">';
            $res .= '<input type="hidden" name="hm_page_key" value="'.$this->html_safe(Hm_Request_Key::generate()).'" />';
            $res .= '<input type="hidden" name="imap_server_id" class="imap_server_id" value="'.$this->html_safe($server_id).'" />';
            $res .= '<div class="row m-0 p-0 credentials-container"><div class="col-xl-2 col-lg-2 col-md-6 overflow-auto" >';
            $res .= sprintf('
                <div class="text-muted"><strong>%s</strong></div>
                <div class="server_subtitle">%s/%d %s</div>',
                $this->html_safe($vals['name']), $this->html_safe($vals['server']), $this->html_safe($vals['port']),
                $vals['tls'] ? 'TLS' : '' );

            $res .= '</div> <div class="col-xl-7 col-lg-7 col-md-9"> <div class="row"> <div class="col-md-6 col-lg-4 mb-2 ">';

            // IMAP Username
            $res .= '<div class="form-floating">';
            $res .= '<input '.$disabled.' id="imap_user_'.$server_id.'" class="form-control credentials" type="text" name="imap_user" value="'.$this->html_safe($user_pc).'" placeholder="'.$this->trans('Username').'">';
            $res .= '<label for="imap_user_'.$server_id.'">'.$this->trans('IMAP username').'</label></div>';
            $res .= '</div><div class="col-md-6 col-lg-4">';
            // IMAP Password
            $res .= '<div class="form-floating">';
            $res .= '<input '.$disabled.' id="imap_pass_'.$server_id.'" class="form-control credentials imap_password" type="password" name="imap_pass" value="'.$pass_value.'" placeholder="'.$pass_pc.'">';
            $res .= '<label for="imap_pass_'.$server_id.'">'.$this->trans('IMAP password').'</label></div>';
            $res .= '</div><div class="col-md-6 col-lg-4">';

            // Sieve Host (Conditional)

            if ($this->get('sieve_filters_enabled') && isset($vals['sieve_config_host'])) {
                $res .= '<div class="form-floating">';
                $default_value = $vals['sieve_config_host'];
                $res .= '<input '.$disabled.' id="imap_sieve_host_'.$server_id.'" class="form-control credentials imap_sieve_host_input" type="text" name="imap_sieve_host" value="'.$default_value.'" placeholder="Sieve Host">';
                $res .= '<label for="imap_sieve_host_'.$server_id.'">'.$this->trans('Sieve Host').'</label></div>';
            }
            $res .= '</div></div></div><div class="col-xl-3 col-lg-4 col-md-6 d-flex justify-content-start align-items-center">';

            // Buttons
            $disabled = isset($vals['default']) ? ' disabled': '';
            if (!isset($vals['user']) || !$vals['user']) {
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="imap_delete btn btn-outline-danger btn-sm me-2 mt-3" />';
            } else {
                $keysToRemove = array('object', 'connected', 'default', 'nopass');
                $serverDetails = array_diff_key($vals, array_flip($keysToRemove));

                $type = $vals['type'] ?? 'imap';
                $res .= '<input type="submit" value="'.$this->trans('Edit').'" class="edit_server_connection btn btn-outline-success btn-sm me-2 mt-3"'.$disabled.' data-server-details=\''.$this->html_safe(json_encode($serverDetails)).'\' data-id="'.$this->html_safe($serverDetails['name']).'" data-type="'.$type.'" />';
                $res .= '<input type="submit" value="'.$this->trans('Test').'" class="test_imap_connect btn btn-outline-primary btn-sm me-2 mt-3" />';
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="imap_delete btn btn-outline-danger btn-sm me-2 mt-3"'.$disabled.' />';
            }

            // Hide/Unhide Buttons
            $hidden = array_key_exists('hide', $vals) && $vals['hide'];
            $res .= '<input type="submit" '.($hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Hide').'" class="hide_imap_connection btn btn-outline-secondary btn-sm me-2 mt-3" />';
            $res .= '<input type="submit" '.(!$hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Unhide').'" class="unhide_imap_connection btn btn-outline-secondary btn-sm me-2 mt-3" />';

            $res .= '<input type="hidden" value="ajax_imap_debug" name="hm_ajax_hook" />';
            $res .= '</div></div></div></form></div>';
        }
        $res .= '';
        return $res;
    }
}

/**
 * Format the add IMAP server dialog for the servers page
 * @subpackage imap/output
 */
class Hm_Output_add_imap_server_dialog extends Hm_Output_Module {
    /**
     * Build the HTML for the add server dialog
     */
    protected function output() {
        if ($this->get('single_server_mode')) {
            return '';
        }
        $count = count(array_filter($this->get('imap_servers', array()), function($v) { return !array_key_exists('type', $v) || $v['type'] != 'jmap'; }));
        $count = sprintf($this->trans('%d configured'), $count);

        $sieve_extra2 = '';
        $sieve_extra = '';
        if ($this->get('sieve_filters_enabled')) {
            $sieve_extra = '<tr class="sieve_config" style="display: none;"><td><div class="subtitle">'.$this->trans('Sieve Configuration').'</div></td></tr>'.
                '<tr class="sieve_config" style="display: none;"><td colspan="2"><label class="screen_reader" for="new_imap_port">'.$this->trans('Sieve Host').'</label>'.
                '<input class="form-control" type="text" id="sieve_config_host" name="sieve_config_host" class="txt_fld" placeholder="'.$this->trans('localhost:4190').'"></td></tr>';

                $sieve_extra2 = '<tr><td colspan="2"><div class="form-check mb-3 mt-2"><input type="checkbox" id="enable_sieve_filter" name="enable_sieve_filter" class="form-check-input" value="0">'.
                '<label for="enable_sieve_filter" class="form-check-label"> '.$this->trans('Enable Sieve Filters').'</label></div></td></tr>';
        }

        return '<div class="imap_server_setup"><div data-target=".imap_section" class="server_section">'.
            '<i class="bi bi-envelope-fill"></i>'.
            ' '.$this->trans('IMAP Servers').'<div class="server_count">'.$count.'</div></div><div class="imap_section"></div></div>';
    }
}

/**
 * Format the add IMAP server dialog for the servers page
 * @subpackage imap/output
 */
class Hm_Output_add_jmap_server_dialog extends Hm_Output_Module {
    /**
     * Build the HTML for the add server dialog
     */
    protected function output() {
        if ($this->get('single_server_mode')) {
            return '';
        }

        if(!$this->get('is_jmap_supported')){
            return '<div class="jmap_server_setup"><div class="jmap_section" style="display: none;">';
        }

        $count = count(array_filter($this->get('imap_servers', array()), function($v) { return array_key_exists('type', $v) && $v['type'] == 'jmap';}));
        $count = sprintf($this->trans('%d configured'), $count);

        return '
        <div class="jmap_server_setup">
            <div data-target=".jmap_section" class="server_section border-bottom cursor-pointer px-1 py-3 pe-auto">
                <a href="#" class="pe-auto">
                    <i class="bi bi-envelope-fill me-3"></i>
                    <b>'.$this->trans('JMAP Servers').'</b>
                </a>
                <div class="server_count">'.$count.'</div>
            </div>
            <div class="jmap_section px-4 pt-3">
                <div class="row">
                <div class="col-12 col-lg-4">
                    <form class="add_server" method="POST">
                        <input type="hidden" name="hm_page_key" value="'.$this->html_safe(Hm_Request_Key::generate()).'" />
                        <div class="subtitle">'.$this->trans('Add a JMAP Server').'</div>

                        <div class="form-floating mb-3">
                            <input id="new_jmap_name" required type="text" name="new_jmap_name" class="txt_fld form-control" value="" placeholder="'.$this->trans('Account name').'">
                            <label class="" for="new_jmap_name">'.$this->trans('Account name').'</label>
                        </div>

                        <div class="form-floating mb-3">
                            <input required type="url" id="new_jmap_address" name="new_jmap_address" class="txt_fld form-control" placeholder="'.$this->trans('Server URL').'" value="">
                            <label class="" for="new_jmap_address">'.$this->trans('Server URL').'</label>
                        </div>

                        <div class="mb-3">
                            <input type="checkbox" id="new_jmap_hidden" name="new_jmap_hidden" class="form-check-input" value="1">
                            <label for="new_jmap_hidden">'.$this->trans('Hide From Combined Pages').'</label>
                        </div>

                        <input type="submit" class="btn btn-primary px-5" value="'.$this->trans('Add').'" name="submit_jmap_server" />
                    </form>
                </div>';
    }

}

/**
 * Format configured JMAP servers for the servers page
 * @subpackage imap/output
 */
class Hm_Output_display_configured_jmap_servers extends Hm_Output_Module {
    /**
     * Build HTML for configured JMAP servers
     */
    protected function output() {
        if ($this->get('single_server_mode')) {
            return '';
        }
        $res = '';
        foreach ($this->get('imap_servers', array()) as $index => $vals) {
            $server_id = $vals['id'];
            if (!array_key_exists('type', $vals) || $vals['type'] != 'jmap') {
                continue;
            }
            if (array_key_exists('user', $vals) && !array_key_exists('nopass', $vals)) {
                $disabled = 'disabled="disabled"';
                $user_pc = $vals['user'];
                $pass_pc = $this->trans('[saved]');
                $pass_value = '*************';
            }
            elseif (array_key_exists('nopass', $vals)) {
                if (array_key_exists('user', $vals)) {
                    $user_pc = $vals['user'];
                }
                else {
                    $user_pc = '';
                }
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            else {
                $user_pc = '';
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            $res .= '<div class="configured_server col-12 col-lg-4 mb-2"><div class="card card-body">';
            $res .= sprintf('<div class="server_title">%s</div><div class="server_subtitle">%s</div>',
                $this->html_safe($vals['name']), $this->html_safe($vals['server']));

            $res .= '<form class="imap_connect" method="POST">';
            $res .= '<input type="hidden" name="hm_page_key" value="'.$this->html_safe(Hm_Request_Key::generate()).'" />';
            $res .= '<input type="hidden" name="imap_server_id" class="imap_server_id" value="'.$this->html_safe($server_id).'" />';

            // JMAP Username
            $res .= '<div class="form-floating mb-2">';
            $res .= '<input '.$disabled.' id="imap_user_'.$server_id.'" class="form-control credentials" type="text" name="imap_user" value="'.$this->html_safe($user_pc).'" placeholder="'.$this->trans('Username').'">';
            $res .= '<label for="imap_user_'.$server_id.'">'.$this->trans('JMAP username').'</label></div>';

            // JMAP Password
            $res .= '<div class="form-floating">';
            $res .= '<input '.$disabled.' id="imap_pass_'.$server_id.'" class="form-control credentials imap_password" type="password" name="imap_pass" value="'.$pass_value.'" placeholder="'.$pass_pc.'">';
            $res .= '<label for="imap_pass_'.$server_id.'">'.$this->trans('JMAP password').'</label></div>';

            // Buttons
            if (!isset($vals['user']) || !$vals['user']) {
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="btn btn-outline-danger btn-sm imap_delete me-2" />';
            } else {
                $res .= '<input type="submit" value="'.$this->trans('Test').'" class="btn btn-primary btn-sm test_imap_connect me-2" />';
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="btn btn-danger btn-sm imap_delete me-2" />';
            }

            // Hide/Unhide Button Logic
            $hidden = array_key_exists('hide', $vals) && $vals['hide'];
            $res .= '<input type="submit" '.($hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Hide').'" class="btn btn-outline-secondary btn-sm hide_imap_connection me-2" />';
            $res .= '<input type="submit" '.(!$hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Unhide').'" class="btn btn-outline-secondary btn-sm unhide_imap_connection me-2" />';

            $res .= '<input type="hidden" value="ajax_imap_debug" name="hm_ajax_hook" />';
            $res .= '</form>';


            $res .= '</div></div>';
        }
        $res .= '<br class="clear_float" /></div></div></div>';
        return $res;
    }
}
/**
 * Format the IMAP status output on the info page
 * @subpackage imap/output
 */
class Hm_Output_display_imap_status extends Hm_Output_Module {
    /**
     * Build the HTML for the status rows. Will be populated by an ajax call per server
     */
    protected function output() {
        $settings = $this->get('user_settings', array());
        $enable_sieve = $settings['enable_sieve_filter_setting'] ?? DEFAULT_ENABLE_SIEVE_FILTER;
        $res = '';
        if(!$this->get('is_mobile')) {
            foreach ($this->get('imap_servers', array()) as $index => $vals) {
                $res .= '<tr><td>'.(strtoupper($vals['type'] ?? 'IMAP')).'</td><td>'.$vals['name'].'</td><td class="imap_status_'.$vals['id'].' imap_status" data-id="'.$vals['id'].'"></td>';
                if ($enable_sieve) {
                    $res .= '<td class="imap_detail_'.$vals['id'].'"></td>';
                }
                $res .= '</tr>';
            }
        }
        return $res;
    }
}

/**
 * Format the IMAP status output on the info page
 * @subpackage imap/output
 */
class Hm_Output_display_imap_capability extends Hm_Output_Module {
    /**
     * Build the HTML for the status rows. Will be populated by an ajax call per server
     */
    protected function output() {
        $res = '';
        if(!$this->get('is_mobile')) {
            foreach ($this->get('imap_servers', array()) as $index => $vals) {
                $res .= '<tr><td>IMAP</td><td>'.$vals['name'].'</td>'.
                    '<td class="imap_capabilities_'.$vals['id'].'"></td></tr>';
            }
        }
        return $res;
    }
}

/**
 * Output a hidden field with all the IMAP server ids
 * @subpackage imap/output
 */
class Hm_Output_imap_server_ids extends Hm_Output_Module {
    /**
     * Build HTML for the IMAP server ids
     */
    protected function output() {
        return '<input type="hidden" class="imap_server_ids" value="'.$this->html_safe(implode(',', array_keys($this->get('imap_servers', array ())))).'" />';
    }
}

/**
 * Format a list of subfolders
 * @subpackage imap/output
 */
class Hm_Output_filter_expanded_folder_data extends Hm_Output_Module {
    /**
     * Build the HTML for a list of subfolders. The page cache is used to pass this to the folder list.
     */
    protected function output() {
        $folder_data = $this->get('imap_expanded_folder_data', array());
        $with_input = $this->get('with_input', false);
        $can_share_folders = $this->get('can_share_folders', false);
        if (!empty($folder_data)) {
            $res = format_imap_folder_section($folder_data, $this->get('imap_expanded_folder_id'), $this, $with_input, $can_share_folders);
            $this->out('imap_expanded_folder_formatted', $res);
        }
    }
}

/**
 * @subpackage imap/output
 */
class Hm_Output_get_list_imap_folders_permissions extends Hm_Output_Module {
    public function output() {
        $this->out('ajax_imap_folders_permissions', $this->get('imap_folders_permissions', array()));
    }
}

/**
 * Add move/copy dialog to the message list controls
 * @subpackage imap/output
 */
class Hm_Output_move_copy_controls extends Hm_Output_Module {
    protected function output() {
        if ($this->get('move_copy_controls', false)) {
            $res = '<span class="ctr_divider"></span> <div class="d-flex align-items-start gap-1 dropdown"><a class="imap_move disabled_input btn btn-sm btn-secondary no_mobile" href="#" data-action="copy" data-bs-toggle="dropdown">'.$this->trans('Copy').'</a>';
            $res .= '<a class="imap_move disabled_input btn btn-sm btn-secondary no_mobile" data-bs-toggle="dropdown" href="#" data-action="move">'.$this->trans('Move').'</a>';
            $res .= '<a class="imap_move disabled_input text-decoration-none btn btn-outline-secondary btn-sm on_mobile" href="#" data-action="copy" data-bs-toggle="dropdown">'.$this->trans('Copy').'</a>';
            $res .= '<a class="imap_move disabled_input text-decoration-none btn btn-outline-secondary btn-sm on_mobile" href="#" data-action="move" data-bs-toggle="dropdown">'.$this->trans('Move').'</a>';
            $res .= '<div class="move_to_location dropdown-menu" data-bs-auto-close="outside"></div>';
            $res .= '<input type="hidden" class="move_to_type" value="" />';
            $res .= '<input type="hidden" class="move_to_string1" value="'.$this->trans('Move to ...').'" />';
            $res .= '<input type="hidden" class="move_to_string2" value="'.$this->trans('Copy to ...').'" />';
            $res .= '<input type="hidden" class="move_to_string3" value="'.$this->trans('Removed non-IMAP messages from selection. They cannot be moved or copied').'" /></div>';
            $this->concat('msg_controls_extra', $res);
        }
    }
}

/**
 * Format the status of an IMAP connection used on the info page
 * @subpackage imap/output
 */
class Hm_Output_filter_imap_status_data extends Hm_Output_Module {
    /**
     * Build AJAX response for an IMAP server status
     */
    protected function output() {
        $res = '';
        if ($this->get('imap_connect_status') != 'disconnected') {
            $res .= '<span class="online">'.$this->trans(ucwords($this->get('imap_connect_status'))).
                '</span> in '.round($this->get('imap_connect_time', 0.0), 3);
        }
        else {
            $res .= '<span class="down">'.$this->trans('Down').'</span>';
        }
        $this->out('imap_status_display', $res);
        $res = '';
        $capabilities = $this->get('sieve_server_capabilities', array());
        if ($capabilities) {
            foreach ($capabilities as $key => $val) {
                $capabilities[$key] = $key . ': ' . (is_array($val) ? implode(', ', $val) : $val);
            }
            $res .= '<span class="sieve_extensions">' . implode(', ', $capabilities) . '</span>';
        }
        $this->out('sieve_detail_display', $res);
        $res = '';
        $extensions = $this->get('imap_capabilities_list', "");
        if ($extensions) {
            $res .= '<span class="imap_extensions">'.$extensions.'</span>';
        }
        $this->out('imap_extensions_display', $res);
    }
}

/**
 * Format the top level IMAP folders for the folder list
 * @subpackage imap/output
 */
class Hm_Output_filter_imap_folders extends Hm_Output_Module {
    /**
     * Build HTML for the Email section of the folder list
     */
    protected function output() {
        $res = '';
        if ($this->get('imap_folders')) {
            foreach ($this->get('imap_folders', array()) as $id => $folder) {
                $res .= '<li class="imap_'.$id.'_" data-server-id="' . $id . '"><a href="#" class="imap_folder_link" data-target="imap_'.$id.'_">';
                if (!$this->get('hide_folder_icons')) {
                    $res .= '<i class="bi bi-folder me-2"></i>';
                }
                $res .= $this->html_safe($folder).'</a><span class="unread_count unread_imap_server_'.$id.'"></span></li>';
            }
        }
        if ($res) {
            $this->append('folder_sources', array('email_folders', $res));
        }
        return '';
    }
}

/**
 * Format search results row
 * @subpackage imap/output
 */
class Hm_Output_filter_imap_search extends Hm_Output_Module {
    /**
     * Build ajax response from an IMAP server for a search
     */
    protected function output() {
        if ($this->get('imap_search_results')) {
            prepare_imap_message_list($this->get('imap_search_results'), $this, 'search');
        }
        elseif (!$this->get('formatted_message_list')) {
            $this->out('formatted_message_list', array());
        }
    }
}

/**
 * Format message headers for the unread and flagged page
 * @subpackage imap/output
 */
class Hm_Output_filter_by_type extends Hm_Output_Module {
    /**
     * Build ajax response for the Flagged message list
     */
    protected function output() {
        if ($this->get('imap_filter_by_type_data')) {
            prepare_imap_message_list($this->get('imap_filter_by_type_data'), $this, $this->get('type'));
        }
        elseif (!$this->get('formatted_message_list')) {
            $this->out('formatted_message_list', array());
        }
    }
}

/**
 * Format message headers for the All, Combined Inbox, Sent, Junk, Draft, Unread, Trash E-mail pages
 * @subpackage imap/output
 */
class Hm_Output_filter_data extends Hm_Output_Module {
    /**
     * Build ajax response for the All E-mail message list
     */
    protected function output() {
        if ($this->get('imap_message_list_data')) {
            prepare_imap_message_list($this->get('imap_message_list_data'), $this, $this->get('list_path'));
        }
        else {
            $this->out('formatted_message_list', array());
        }
    }
}

/**
 * Normal IMAP folder view
 * @subpackage imap/output
 */
class Hm_Output_filter_folder_page extends Hm_Output_Module {
    /**
     * Build ajax response for a folder page
     */
    protected function output() {
        $res = array();
        if ($this->get('imap_mailbox_page')) {
            $details = $this->get('imap_folder_detail');
            $type = mb_stripos($details['name'] ?? $details['detail']['name'] ?? '', 'Sent') !== false ? 'sent' : false;
            prepare_imap_message_list($this->get('imap_mailbox_page'), $this, $type);
            $max_pages = ceil($details['detail']['exists']/$details['limit']);
            $this->out('pages', $max_pages);
        }
        elseif (!$this->get('formatted_message_list')) {
            $this->out('formatted_message_list', array());
            $this->out('pages', 0);
        } else {
            $this->out('pages', 0);
        }
        $this->out('do_not_flag_as_read_on_open', $this->get('do_not_flag_as_read_on_open', false));
    }
}

/**
 * Start the sent section on the settings page.
 * @subpackage imap/output
 */
class Hm_Output_start_sent_settings extends Hm_Output_Module {
    /**
     * Settings in this section control the Sent E-mail view.
     */
    protected function output() {
        return '<tr><td data-target=".sent_setting" colspan="2" class="settings_subtitle cursor-pointer border-bottom p-2">'.
            '<i class="bi bi-envelope-fill fs-5 me-2"></i>'.
            $this->trans('Sent').'</td></tr>';
    }
}

/**
 * Option for the "received since" date range for the All E-mail page
 * @subpackage imap/output
 */
class Hm_Output_sent_since_setting extends Hm_Output_Module {
    protected function output() {
        if (!email_is_active($this->get('router_module_list'))) {
            return '';
        }
        $since = DEFAULT_SENT_SINCE;
        $settings = $this->get('user_settings', array());
        if (array_key_exists('sent_since', $settings) && $settings['sent_since']) {
            $since = $settings['sent_since'];
        }
        return '<tr class="sent_setting"><td><label for="sent_since">'.
            $this->trans('Show messages received since').'</label></td>'.
            '<td>'.message_since_dropdown($since, 'sent_since', $this, DEFAULT_SENT_SINCE).'</td></tr>';
    }
}

/**
 * Option to unflag a message on reply
 * @subpackage imap/output
 */
class Hm_Output_imap_unflag_on_send_controls extends Hm_Output_Module {
    protected function output() {
        $flagged = false;
        $details = $this->get('reply_details', array());
        if (is_array($details) && array_key_exists('msg_headers', $details) && array_key_exists('Flags', $details['msg_headers'])) {
            if (mb_stristr($details['msg_headers']['Flags'], 'flagged')) {
                $flagged = true;
            }
        }
        if (!$flagged) {
            return;
        }
        if ($this->get('list_path') || $this->get('compose_msg_path')) {
            return '<div class="unflag_send_div"><input type="checkbox" value="1" name="compose_unflag_send" id="unflag_send">'.
                '<label for="unflag_send">'.$this->trans('Unflag on reply').'</label></div>';
        }
    }
}

/**
 * Option to show a message with the other messages of its conversation
 * @subpackage imap/output
 */
class Hm_Output_imap_conversation_view_setting extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $checked = !empty($settings['conversation_view']) ? ' checked="checked"' : '';
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="conversation_view">'.
            $this->trans('Show messages as conversations').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="conversation_view" name="conversation_view" data-default-value="false" value="1" /></div></td></tr>';
    }
}

/**
 * Option to enable/disable flagging a message as read when opened (defaults to true)
 * @subpackage imap/output
 */
class Hm_Output_imap_unread_on_open extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $settings = $this->get('user_settings', array());
        if (array_key_exists('unread_on_open', $settings) && $settings['unread_on_open']) {
            $checked = ' checked="checked"';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="unread_on_open">'.
            $this->trans('Don\'t flag a message as read on open').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="unread_on_open" name="unread_on_open" data-default-value="false" value="1" /></div></td></tr>';
    }
}

/**
 * Option to enable/disable simple message structure on the message view
 * @subpackage imap/output
 */
class Hm_Output_imap_simple_msg_parts extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $settings = $this->get('user_settings', array());
        $reset = '';
        if (array_key_exists('simple_msg_parts', $settings) && $settings['simple_msg_parts']) {
            $checked = ' checked="checked"';
        } else {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="simple_msg_parts">'.
            $this->trans('Show simple message part structure when reading a message').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="simple_msg_parts" name="simple_msg_parts" data-default-value="false" value="1" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Option to enable/disable pagination links on the message view
 * @subpackage imap/output
 */
class Hm_Output_imap_pagination_links extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $reset = '';
        $settings = $this->get('user_settings', array());
        if (!array_key_exists('pagination_links', $settings) || (array_key_exists('pagination_links', $settings) && $settings['pagination_links'])) {
            $checked = ' checked="checked"';
        }
        if($settings['pagination_links'] !== DEFAULT_PAGINATION_LINKS) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        $res = '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="pagination_links">'.
            $this->trans('Show next & previous emails links when reading a message').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox"'.$checked.' id="pagination_links" name="pagination_links"  data-default-value="'.(DEFAULT_PAGINATION_LINKS ? 'true' : 'false') . '" value="1" />'.$reset.'</div></td></tr>';
        return $res;
    }
}

/**
 * Option to enable/disable loading the next email instead of returning to your inbox after performing a message action (delete, archive, move, etc.)
 * @subpackage imap/output
 */
class Hm_Output_imap_auto_advance_email extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $reset = '';
        $settings = $this->get('user_settings', array());
        if (!array_key_exists('auto_advance_email', $settings) || (array_key_exists('auto_advance_email', $settings) && $settings['auto_advance_email'])) {
            $checked = ' checked="checked"';
        } else {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        $res = '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="auto_advance_email">'.
            $this->trans('Show next email instead of your inbox after performing action (delete, archive, move, etc)').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox"'.$checked.' id="auto_advance_email" name="auto_advance_email" data-default-value="true" value="1" />'.$reset.'</div></td></tr>';
        return $res;
    }
}

/**
 * Output imap prefetch ids
 * @subpackage imap/output
 */
class Hm_Output_prefetch_imap_folder_ids extends Hm_Output_Module {
    protected function output() {
        $ids = $this->get('prefetch_folder_ids', array());
        if (count($ids) == 0) {
            return;
        }
        return '<input type="hidden" id="imap_prefetch_ids" value="'.$this->html_safe(implode(',', $ids)).'" />';
    }
}

/**
 * Option to set the per page count for IMAP folder views
 * @subpackage imap/output
 */
class Hm_Output_imap_per_page_setting extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $per_page = DEFAULT_IMAP_PER_PAGE;
        $reset = '';
        if (array_key_exists('imap_per_page', $settings)) {
            $per_page = $settings['imap_per_page'];
        }
        if ($per_page != DEFAULT_IMAP_PER_PAGE) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_input"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="imap_per_page">'.
            $this->trans('Messages per page for IMAP folder views').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-control form-control-sm w-auto" type="text" id="imap_per_page" '.
            'name="imap_per_page" value="'.$this->html_safe($per_page).'" data-default-value="'.DEFAULT_IMAP_PER_PAGE.'"/>'.$reset.'</div></td></tr>';
    }
}

/**
 * Option to set number of google contacts
 * @subpackage imap/output
 */
class Hm_Output_max_google_contacts_number extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $max_google_contacts_number = DEFAULT_MAX_GOOGLE_CONTACTS_NUMBER;
        $reset = '';
        if (array_key_exists('max_google_contacts_number', $settings)) {
            $max_google_contacts_number = $settings['max_google_contacts_number'];
        }
        if ($max_google_contacts_number != DEFAULT_MAX_GOOGLE_CONTACTS_NUMBER) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_input" default-value="'.DEFAULT_MAX_GOOGLE_CONTACTS_NUMBER.'"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="max_google_contacts_number">'.
            $this->trans('Max google contacts number').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-control form-control-sm w-auto" type="number" id="max_google_contacts_number" '.
            'name="max_google_contacts_number" value="'.$this->html_safe($max_google_contacts_number).'" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Option to enable/disable message part icons on the message view
 * @subpackage imap/output
 */
class Hm_Output_imap_msg_icons_setting extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $settings = $this->get('user_settings', array());
        $reset = '';
        if (array_key_exists('msg_part_icons', $settings) && $settings['msg_part_icons']) {
            $checked = ' checked="checked"';
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="msg_part_icons">'.
            $this->trans('Show message part icons when reading a message').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="msg_part_icons" name="msg_part_icons" data-default-value="false" value="1" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Option to limit mail fromat to text only when possible (not defaulting to HTML)
 * @subpackage imap/output
 */
class Hm_Output_text_only_setting extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $settings = $this->get('user_settings', array());
        $reset = '';
        if (array_key_exists('text_only', $settings) && $settings['text_only']) {
            $checked = ' checked="checked"';
        }
        if($settings['text_only'] !== DEFAULT_TEXT_ONLY) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="text_only">'.
            $this->trans('Prefer text over HTML when reading messages').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="text_only" name="text_only" data-default-value="'.(DEFAULT_TEXT_ONLY ? 'true' : 'false') . '" value="1" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Option for the maximum number of messages per source for the All E-mail  page
 * @subpackage imap/output
 */
class Hm_Output_sent_source_max_setting extends Hm_Output_Module {
    protected function output() {
        $sources = DEFAULT_SENT_PER_SOURCE;
        $settings = $this->get('user_settings', array());
        $reset = '';
        if (array_key_exists('sent_per_source', $settings)) {
            $sources = $settings['sent_per_source'];
        }
        if ($sources != DEFAULT_SENT_PER_SOURCE) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_input"></i></span>';
        }
        return '<tr class="sent_setting"><td><label for="sent_per_source">'.
            $this->trans('Max messages per source').'</label></td>'.
            '<td class="d-flex"><input class="form-control form-control-sm w-auto" type="text" size="2" id="sent_per_source" name="sent_per_source" value="'.$this->html_safe($sources).'" data-default-value="'.DEFAULT_SENT_PER_SOURCE.'" />'.$reset.'</td></tr>';
    }
}

/**
 * Option for the maximum number of messages per source for the All E-mail  page
 * @subpackage imap/output
 */
class Hm_Output_original_folder_setting extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $reset = '';
        $settings = $this->get('user_settings', array());
        if (array_key_exists('original_folder', $settings) && $settings['original_folder']) {
            $checked = ' checked="checked"';
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="original_folder">'.
            $this->trans('Archive to the original folder').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="original_folder" name="original_folder" data-default-value="false" value="1" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Option to enable/disable snooze functionality
 * @subpackage imap/output
 */
class Hm_Output_setting_enable_snooze extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $checked = '';
        $reset = '';
        if (array_key_exists('enable_snooze', $settings) && $settings['enable_snooze']) {
            $checked = ' checked="checked"';
        }
        if ($settings['enable_snooze'] !== DEFAULT_ENABLE_SNOOZE) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-repeat refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td><div class="d-flex flex-column flex-md-row"><span class="fw-bold me-md-3"><label class="form-check-label" for="enable_snooze">'.
            $this->trans('Enable Snooze functionality').' <span class="badge bg-warning text-dark ms-2">'.$this->trans('Experimental').'</span></label></span><div><input class="form-check-input" type="checkbox" '.$checked.' id="enable_snooze" name="enable_snooze" data-default-value="'.(DEFAULT_ENABLE_SNOOZE ? 'true' : 'false') . '" value="1" />'.$reset.'</div></div></td></tr>';
    }
}

/**
 * @subpackage imap/output
 */
class Hm_Output_review_sent_email extends Hm_Output_Module {
    protected function output() {
        $checked = '';
        $reset = '';
        $settings = $this->get('user_settings', array());
        if (!array_key_exists('review_sent_email', $settings) || (array_key_exists('review_sent_email', $settings) && $settings['review_sent_email'])) {
            $checked = ' checked="checked"';
        }
        if($settings['review_sent_email'] !== DEFAULT_REVIEW_SENT_EMAIL) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_checkbox"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="review_sent_email">'.
            $this->trans('Review sent message').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" '.$checked.' id="review_sent_email" name="review_sent_email" data-default-value="'.(DEFAULT_REVIEW_SENT_EMAIL ? 'true' : 'false') . '" value="1" />'.$reset.'</div></td></tr>';
    }
}

/**
 * Add snooze dialog to the message list controls
 * @subpackage imap/output
 */
class Hm_Output_snooze_msg_control extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $enable_snooze = array_key_exists('enable_snooze_setting', $settings) && $settings['enable_snooze_setting'];

        if (!$enable_snooze) {
            return;
        }

        $parts = explode('_', $this->get('list_path'));
        $unsnooze = ($parts[0] == 'imap' && hex2bin($parts[2]) == 'Snoozed') || $this->get('list_path') == 'snoozed';
        $res = snooze_dropdown($this, $unsnooze);
        $this->concat('msg_controls_extra', $res);
    }
}

/**
 * Output imap message source
 * @subpackage imap/output
 */
class Hm_Output_imap_message_source extends Hm_Output_Module {
    protected function output() {
        $res = '<div class="w-auto mx-auto p-5">';
        $res .= '
        <div class="d-flex flex-column gap-2 mb-4">
        <h1>Message source</h1>
        <div class="d-flex justify-content-between mb-3">
            <button class="btn btn-success" onclick="handleDownloadMsgSource()">Download</button>
            <a href="#" class="hlink" onClick="handleCopyMsgSource(event)">Copy to clipboard</a>
        </div>
        </div>
        ';
        if($this->get('msg_source')){
            $res .= '<div><pre class="msg_source">'.$this->html_safe($this->get('msg_source')).'</pre></div>';
        }
        $res .= '</div>';
        return $res;
    }
}
/**
 * @subpackage jmap/output
 */
class Hm_Output_stepper_setup_server_jmap extends Hm_Output_Module {
    protected function output() {
        if(!in_array('jmap', $this->get('router_module_list'), true)) return '';
        return '
                <div class="form-check"  id="srv_setup_stepper_jmap_select_box">
                    <input class="form-check-input me-2" type="checkbox" role="switch" id="srv_setup_stepper_only_jmap" name="srv_setup_stepper_only_jmap" onchange="handleJmapCheckboxChange(this)">
                    <label class="form-check-label" style="font-size: 12px;" for="srv_setup_stepper_only_jmap">
                      '.$this->trans('Setup JMAP Server').'
                    </label>
                </div>
                <div class="step_config-jmap_bloc hide" id="step_config-jmap_bloc">
                      <label><strong>JMAP</strong></label>
                      <div class="form-floating">
                          <input required type="text" id="srv_setup_stepper_jmap_address" name="srv_setup_stepper_jmap_address" class="txt_fld form-control" value="" placeholder="'.$this->trans('Address').'">
                          <label class="" for="srv_setup_stepper_jmap_address">'.$this->trans('Address').'</label>
                          <span id="srv_setup_stepper_jmap_address-error" class="invalid-feedback"></span>
                      </div>
                </div>
        ';
    }
}

/**
 * @subpackage imap/output
 */
class Hm_Output_stepper_setup_server_imap extends Hm_Output_Module {
    protected function output() {
       $res = '
                   <div class="step_config-imap_bloc mb-6" id="step_config-imap_bloc">
                      <label><strong>IMAP</strong></label>
                      <div class="form-floating">
                        <input required type="text" id="srv_setup_stepper_imap_address" name="srv_setup_stepper_imap_address" class="txt_fld form-control" value="" placeholder="'.$this->trans('Address').'">
                        <label class="" for="srv_setup_stepper_imap_address">'.$this->trans('Address').'</label>
                        <span id="srv_setup_stepper_imap_address-error" class="invalid-feedback"></span>
                      </div>
                      <div class="d-flex">
                        <div class="flex-fill">
                              <div class="form-floating">
                                <input required type="number" id="srv_setup_stepper_imap_port" name="srv_setup_stepper_imap_port" class="txt_fld form-control" value="" placeholder="'.$this->trans('Port').'">
                                <label class="" for="srv_setup_stepper_imap_port">'.$this->trans('Port').'</label>
                                <span id="srv_setup_stepper_imap_port-error" class="invalid-feedback"></span>
                              </div>
                              <span id="srv_setup_stepper_imap_port-error" class="invalid-feedback"></span>
                        </div>
                        <div class="p-2 flex-fill">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" id="imap_tls" name="srv_setup_stepper_imap_tls" value="true">
                                <label class="form-check-label" style="font-size: 12px;" for="imap_tls">
                                  '.$this->trans('Use TLS').'
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" id="imap_start_tls" name="srv_setup_stepper_imap_tls" value="false" checked>
                                <label class="form-check-label" style="font-size: 12px;" for="imap_start_tls">
                                  '.$this->trans('STARTTLS or unencrypted').'
                                </label>
                            </div>
                        </div>
                      </div>
                      <div class="form-check mt-2">
                          <input class="form-check-input" type="checkbox" id="srv_setup_stepper_imap_allow_insecure" name="srv_setup_stepper_imap_allow_insecure" value="1">
                          <label class="form-check-label" for="srv_setup_stepper_imap_allow_insecure">
                            '.$this->trans('Accept an invalid certificate').'
                          </label>
                          <div class="form-text">'.$this->trans('Leave this off unless the server uses a self-signed or private certificate.').'</div>
                      </div>
                   ';

                     if ($this->get('sieve_filters_enabled')) {
                         $default_value = '';
                             $res .=  '

                                        <div class="form-check">
                                           <input class="form-check-input me-2" type="checkbox" id="srv_setup_stepper_enable_sieve"  onchange="handleSieveStatusChange(this)">
                                           <label for="srv_setup_stepper_enable_sieve">'.$this->trans('Enable Sieve').'</label>
                                        </div>
                                        <div id="srv_setup_stepper_imap_sieve_host_bloc" class="hide">
                                            <div class="form-floating">
                                                <input required type="text" id="srv_setup_stepper_imap_sieve_host" name="srv_setup_stepper_imap_sieve_host" class="txt_fld form-control" value="" placeholder="'.$this->trans('Sieve Host').'">
                                                <label class="" for="srv_setup_stepper_imap_sieve_host">'.$this->trans('Sieve Host').'</label>
                                                <span id="srv_setup_stepper_imap_sieve_host-error" class="invalid-feedback"></span>
                                            </div>
                                            <div class="form-floating">
                                                <div class="form-check" id="srv_setup_stepper_imap_sieve_mode_tls_bloc">
                                                    <input class="form-check-input me-2" type="checkbox" role="switch" value="1" id="srv_setup_stepper_imap_sieve_mode_tls" name="srv_setup_stepper_imap_sieve_mode_tls">
                                                    <label for="srv_setup_stepper_imap_sieve_mode_tls">
                                                        '.$this->trans('Sieve TLS Mode').'
                                                    </label>
                                                </div>
                                            </div>
                                        </div>';
                     }
                $res .= '</div>';

       return $res;
    }
}

class Hm_Output_stepper_setup_server_jmap_imap_common extends Hm_Output_Module {
    protected function output() {
        $res = '
            <div class="form-check" id="step_config_combined_view">
                <input class="form-check-input me-2" type="checkbox" role="switch" id="srv_setup_stepper_imap_hide_from_c_page" name="srv_setup_stepper_imap_hide_from_c_page">
                <label for="srv_setup_stepper_imap_hide_from_c_page">
                    '.$this->trans('Hide From Combined Pages').'
                </label>
            </div>
        ';

        return $res;
    }
}

class Hm_Output_server_config_ews extends Hm_Output_Module {
    protected function output() {
        $hasEWSActivated = in_array('imap', $this->get('router_module_list'), true);

        if(! $hasEWSActivated){
            return '';
        }

        $ews_servers_count = count(array_filter($this->get('imap_servers', array()), function($v) { return array_key_exists('type', $v) && $v['type'] == 'ews'; }));

        $res = '<div class="ews_server_setup">
                <div data-target=".ews_server_config_section" class="server_section border-bottom cursor-pointer px-1 py-3 pe-auto">
                    <a href="#" class="pe-auto">
                        <i class="bi bi-envelope-fill me-3"></i>
                        <b>' . $this->trans('Exchange Servers') . '</b>
                    </a>
                    <div class="server_count"><span class="ews_server_count"> ' . $ews_servers_count .'</span> ' . $this->trans('EWS') . '</div>
                </div>
                <div class="ews_server_config_section px-4 pt-3 me-0">
                    <div class="d-none col-12 col-xl-7 mb-4" id="ews_form">
                        <form class="me-0" method="POST">
                        <div>
                            <input type="hidden" name="hm_page_key" value="'.$this->html_safe(Hm_Request_Key::generate()).'" />
                            <input type="hidden" name="ews_server_id" id="ews_server_id" />
                            <div class="form-floating mb-3">
                                <input required type="text" id="ews_profile_name" name="ews_profile_name" class="txt_fld form-control" value="" placeholder="'.$this->trans('Name').'">
                                <label class="" for="ews_profile_name">'.$this->trans('Name').'</label>
                            </div>
                            <div class="form-floating mb-3">
                                <input required type="text" id="ews_server" name="ews_server" class="txt_fld form-control warn_on_paste" value="" placeholder="'.$this->trans('Server Address').'">
                                <label class="" for="ews_server">'.$this->trans('Server Address').'</label>
                            </div>
                            <div class="form-floating mb-3">
                                <input required type="text" id="ews_email" name="ews_email" class="txt_fld form-control warn_on_paste" value="" placeholder="'.$this->trans('Email or Username').'" autocomplete="username">
                                <label class="" for="ews_email">'.$this->trans('Email or Username').'</label>
                            </div>
                            <div class="form-floating mb-3">
                                <input type="password" id="ews_password" name="ews_password" class="txt_fld form-control warn_on_paste" value="" placeholder="'.$this->trans('Password').'" autocomplete="new-password">
                                <label class="" for="ews_password">'.$this->trans('Password').'</label>
                            </div>
                            <div class="form-check">
                                <input type="hidden" name="ews_hide_from_c_page" value="0">
                                <input class="form-check-input me-2" type="checkbox" role="switch" id="ews_hide_from_c_page" name="ews_hide_from_c_page" value="1">
                                <label for="ews_hide_from_c_page">
                                    '.$this->trans('Hide From Combined Pages').'
                                </label>
                            </div>
                            <div class="form-check form-switch mt-3">
                                <input type="hidden" name="ews_create_profile" value="0">
                                <input class="form-check-input me-2" type="checkbox" role="switch" onchange="handleCreateProfileCheckboxChange(this)" id="ews_create_profile" name="ews_create_profile" value="1" checked>
                                <label for="ews_create_profile">'.$this->trans('Create Profile').'</label>
                            </div>
                            <div class="ms-3">
                                <div class="form-floating mb-2">
                                    <input type="text" id="ews_profile_reply_to" name="ews_profile_reply_to" class="txt_fld form-control" value="" placeholder="'.$this->trans('Reply to').'">
                                    <label class="" for="ews_profile_reply_to">'.$this->trans('Reply to').'</label>
                                </div>
                                ';
                        $compose_type = $this->get('smtp_compose_type', 0);
                            if ($compose_type == 1) {
                                $res .= '<div class="mb-2">
                                    <label class="form-label" for="ews_profile_signature">'.$this->trans('Signature').'</label>
                                    <textarea id="ews_profile_signature" name="ews_profile_signature" class="txt_fld form-control html_sig_editor" rows="4" style="min-height: 120px"></textarea>
                                </div>';
                            } else {
                                $res .= '<div class="form-floating mb-2">
                                    <textarea id="ews_profile_signature" name="ews_profile_signature" class="txt_fld form-control" rows="4" style="min-height: 120px" placeholder="'.$this->trans('Signature').'"></textarea>
                                    <label class="" for="ews_profile_signature">'.$this->trans('Signature').'</label>
                                </div>';
                            }
                            $res .= '
                                <div class="form-check">
                                    <input type="hidden" name="ews_profile_is_default" value="0">
                                    <input class="form-check-input me-2" type="checkbox" role="switch" id="ews_profile_is_default" name="ews_profile_is_default" value="1" checked>
                                    <label for="ews_profile_is_default">'.$this->trans('Set this profile default').'</label>
                                </div>
                            </div>
                        </div>
                        <div class="step_config-actions mt-4 d-flex justify-content-between">
                            <input type="submit" class="btn btn-primary px-3" value="'.$this->trans('Save').'">
                        </div>
                        </form>
                    </div>
                    <button class="ews-btn btn btn-primary px-4" id="add_new_ews_button"><i class="bi bi-plus-square-fill me-2"></i> '.$this->trans('Add a new server').'</button>';

        $list = $this->get('imap_servers', array());
        foreach ($list as $index => $vals) {
            if (! array_key_exists('type', $vals) || $vals['type'] != 'ews') {
                continue;
            }

            $server_id = $vals['id'];

            if (array_key_exists('user', $vals) && !array_key_exists('nopass', $vals)) {
                $disabled = 'disabled="disabled"';
                $user_pc = $vals['user'];
                $pass_pc = $this->trans('[saved]');
                $pass_value = '*************';
            }
            elseif (array_key_exists('nopass', $vals)) {
                if (array_key_exists('user', $vals)) {
                    $user_pc = $vals['user'];
                }
                else {
                    $user_pc = '';
                }
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            else {
                $user_pc = '';
                $pass_pc = $this->trans('Password');
                $disabled = '';
                $pass_value = '';
            }
            $res .= '<div class="ews_server mt-3 mb-3">';
            $res .= '<form class="imap_connect" method="POST"><div class="row">';
            $res .= '<input type="hidden" name="hm_page_key" value="'.$this->html_safe(Hm_Request_Key::generate()).'" />';
            $res .= '<input type="hidden" name="imap_server_id" class="imap_server_id" value="'.$this->html_safe($server_id).'" />';
            $res .= '<div class="row m-0 p-0 credentials-container"><div class="col-xl-2 col-lg-2 col-md-6">';
            $res .= sprintf('
                <div class="text-muted"><strong>%s</strong></div>
                <div class="server_subtitle">%s</div>',
                $this->html_safe($vals['name']), $this->html_safe($vals['server']));

            $res .= '</div> <div class="col-xl-7 col-lg-7 col-md-9"> <div class="row"> <div class="col-md-6 col-lg-4  ">';

            $res .= '<div class="form-floating">';
            $res .= '<input '.$disabled.' id="imap_user_'.$server_id.'" class="form-control credentials" type="text" name="imap_user" value="'.$this->html_safe($user_pc).'" placeholder="'.$this->trans('Username').'">';
            $res .= '<label for="imap_user_'.$server_id.'">'.$this->trans('Username').'</label></div>';
            $res .= '</div><div class="col-md-6 col-lg-4">';
            $res .= '<div class="form-floating">';
            $res .= '<input '.$disabled.' id="imap_pass_'.$server_id.'" class="form-control credentials imap_password" type="password" name="imap_pass" value="'.$pass_value.'" placeholder="'.$pass_pc.'">';
            $res .= '<label for="imap_pass_'.$server_id.'">'.$this->trans('Password').'</label></div>';
            $res .= '</div><div class="col-md-6 col-lg-4">';

            $res .= '</div></div></div><div class="col-lg-3 d-flex justify-content-start align-items-center">';

            // Buttons
            $disabled = isset($vals['default']) ? ' disabled': '';
            if (!isset($vals['user']) || !$vals['user']) {
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="imap_delete btn btn-outline-danger btn-sm me-2" />';
                $res .= '<input type="submit" value="'.$this->trans('Save').'" class="save_imap_connection btn btn-primary btn-sm me-2" />';
            } else {
                $keysToRemove = array('object', 'connected', 'default', 'nopass');
                $serverDetails = array_diff_key($vals, array_flip($keysToRemove));

                $res .= '<input type="submit" value="'.$this->trans('Edit').'" class="edit_ews_server_connection btn btn-outline-success btn-sm me-2"'.$disabled.' data-server-details=\''.$this->html_safe(json_encode($serverDetails)).'\' data-id="'.$this->html_safe($serverDetails['name']).'" data-type="ews" />';
                $res .= '<input type="submit" value="'.$this->trans('Test').'" class="test_imap_connect btn btn-outline-primary btn-sm me-2" />';
                $res .= '<input type="submit" value="'.$this->trans('Delete').'" class="imap_delete btn btn-outline-danger btn-sm me-2"'.$disabled.' />';
            }

            // Hide/Unhide Buttons
            $hidden = array_key_exists('hide', $vals) && $vals['hide'];
            $res .= '<input type="submit" '.($hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Hide').'" class="hide_imap_connection btn btn-outline-secondary btn-sm me-2" />';
            $res .= '<input type="submit" '.(!$hidden ? 'style="display: none;" ' : '').'value="'.$this->trans('Unhide').'" class="unhide_imap_connection btn btn-outline-secondary btn-sm me-2" />';

            $res .= '<input type="hidden" value="ajax_imap_debug" name="hm_ajax_hook" />';
            $res .= '</div></div></div></form></div>';
        }

        $res .= '
                </div>
            </div>';

        return $res;
    }
}

/**
 * Option to set the per page count for IMAP folder views
 * @subpackage imap/output
 */
class Hm_Output_first_time_screen_emails_per_page_setting extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $per_page = 20;
        $reset = '';
        if (array_key_exists('first_time_screen_emails', $settings) && $settings['first_time_screen_emails']) {
            $per_page = $settings['first_time_screen_emails'];
        }
        if ($per_page != 20) {
            $reset = '<span class="tooltip_restore" restore_aria_label="Restore default value"><i class="bi bi-arrow-counterclockwise refresh_list reset_default_value_input"></i></span>';
        }
        return '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="first_time_screen_emails">'.
            $this->trans('First-time screen senders').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-control form-control-sm w-auto" type="text" id="first_time_screen_emails" '.
            'name="first_time_screen_emails" value="'.$this->html_safe($per_page).'" />'.$reset.'</div></td></tr>';
    }
}
class Hm_Output_setting_move_messages_in_screen_email extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $checked = "";
        if (array_key_exists('move_messages_in_screen_email', $settings) && $settings['move_messages_in_screen_email']) {
            if ($settings['move_messages_in_screen_email']) {
                $checked = "checked";
            }
        }
        $res = '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="move_messages_in_screen_email">'.
            $this->trans('Move all messages in Screen Email folder if dislike email').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" role="switch" id="move_messages_in_screen_email" name="move_messages_in_screen_email" '.$checked.' ></div></td></tr>';

        return $res;
    }
}

class Hm_Output_setting_active_preview_message extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $checked = "";
        if (array_key_exists('active_preview_message', $settings) && $settings['active_preview_message']) {
            if ($settings['active_preview_message']) {
                $checked = "checked";
            }
        }
        $res = '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="active_preview_message">'.
            $this->trans('Active preview message').'</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" role="switch" id="active_preview_message" name="active_preview_message" '.$checked.' ></div></td></tr>';
        return $res;
    }
}

class Hm_Output_setting_active_body_structure extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $checked = "checked";
        if (array_key_exists('active_body_structure', $settings)) {
            if (!$settings['active_body_structure']) {
                $checked = "";
            }
        }

        $res = '<tr class="general_setting"><td><label for="active_body_structure">'.
            $this->trans('Analyze the structure of the message (BODYSTRUCTURE)').'</label></td><td><input class="form-check-input" type="checkbox" role="switch" id="active_body_structure" name="active_body_structure" '.$checked.' ></td></tr>';
        return $res;
    }
}

class Hm_Output_setting_ceo_detection_fraud extends Hm_Output_Module {
    protected function output() {
        $settings = $this->get('user_settings', array());
        $ceo_use_detect_ceo_fraud = "";
        $ceo_use_trusted_contact = "checked";
        $ceo_suspicious_terms = "wire transfer, urgent, account details, payment instruction";
        $ceo_rate_limit = "100";
        if (array_key_exists('ceo_use_detect_ceo_fraud', $settings)) {
            if ($settings['ceo_use_detect_ceo_fraud']) {
                $ceo_use_detect_ceo_fraud = "checked";
            } else {
                $ceo_use_detect_ceo_fraud = "";
            }
        }

        if (array_key_exists('ceo_use_trusted_contact', $settings)) {
            if ($settings['ceo_use_trusted_contact']) {
                $ceo_use_trusted_contact = "checked";
            } else {
                $ceo_use_trusted_contact = "";
            }
        }

        if (array_key_exists('ceo_suspicious_terms', $settings) && $settings['ceo_suspicious_terms']) {
            if ($settings['ceo_suspicious_terms']) {
                $ceo_suspicious_terms = $settings['ceo_suspicious_terms'];
            }
        }
        if (array_key_exists('ceo_rate_limit', $settings) && $settings['ceo_rate_limit']) {
            if ($settings['ceo_rate_limit']) {
                $ceo_rate_limit = $settings['ceo_rate_limit'];
            }
        }

        $res = '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="ceo_use_detect_ceo_fraud">'.
            $this->trans('CEO fraud: Use Detect CEO Fraud').
            '</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" role="switch" id="ceo_use_detect_ceo_fraud" name="ceo_use_detect_ceo_fraud" '. $ceo_use_detect_ceo_fraud .' ></div></td></tr>';
        $res .= '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="ceo_use_trusted_contact">'.
            $this->trans('CEO fraud: Use Trusted Contacts as Valid emails ').
            '</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-check-input me-2" type="checkbox" role="switch" id="ceo_use_trusted_contact" name="ceo_use_trusted_contact" '. $ceo_use_trusted_contact .' ></div></td></tr>';
        $res .= '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="ceo_suspicious_terms">'.
            $this->trans('CEO fraud: Suspicious Phrases or Requests(separate by ",")').
            '</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><textarea class="form-control form-control-sm w-auto" role="switch" id="ceo_suspicious_terms" name="ceo_suspicious_terms">'. $ceo_suspicious_terms .'</textarea></div></td></tr>';
        $res .= '<tr class="general_setting"><td class="d-block d-md-table-cell"><label for="ceo_rate_limit">'.
            $this->trans('CEO fraud: Rate-Limit or Monitor Unusual Requests').
            '</label></td><td class="d-block d-md-table-cell"><div class="d-flex align-items-center"><input class="form-control form-control-sm w-auto" type="number" min="0" role="switch" id="ceo_rate_limit" name="ceo_rate_limit" value="'. $ceo_rate_limit .'" ></div></td></tr>';
        return $res;
    }
}
