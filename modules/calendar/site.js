'use strict';

$(document).on('click', '.calendar_invite_add', function() {
    const button = $(this);
    button.prop('disabled', true);
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_calendar_add_event'},
        {'name': 'event_title', 'value': button.attr('data-title')},
        {'name': 'event_date', 'value': button.attr('data-date')},
        {'name': 'event_time', 'value': button.attr('data-time')},
        {'name': 'event_repeat', 'value': button.attr('data-repeat')},
        {'name': 'event_detail', 'value': button.attr('data-detail')}],
        function(res) {
            if (res.calendar_event_created) {
                button.text(button.attr('data-added'));
                if (typeof getMessageStorageKey === 'function' && getMessageUidParam()) {
                    Hm_Utils.remove_from_local_storage(getMessageStorageKey(getMessageUidParam()));
                }
            } else {
                button.prop('disabled', false);
            }
        }
    );
});
