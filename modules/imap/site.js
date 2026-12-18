'use strict';

var imap_delete_action = function(event) {
    if (!hm_delete_prompt()) {
        return false;
    }
    event.preventDefault();
    var form = $(this).closest('.imap_connect');
    Hm_Ajax.request(
        form.serializeArray(),
        function(res) {
            if (res.deleted_server_id) {
                const section = form.parent().hasClass('imap_server') ? 'imap': 'jmap';
                decrease_servers(section);
                Hm_Utils.set_unsaved_changes(1);
                Hm_Folders.reload_folders(true);
                form.parent().fadeOutAndRemove()
            }
        },
        {'imap_delete': 1}
    );
};

var imap_hide_action = function(form, server_id, hide) {
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_debug'},
        {'name': 'imap_server_id', 'value': server_id},
        {'name': 'hide_imap_server', 'value': hide}],
        function() {
            if (hide) {
                $('.unhide_imap_connection', form).show();
                $('.hide_imap_connection', form).hide();
            }
            else {
                $('.unhide_imap_connection', form).hide();
                $('.hide_imap_connection', form).show();
            }
            Hm_Folders.reload_folders(true);
        }
    );
};

var imap_hide = function(event) {
    event.preventDefault();
    var form = $(this).closest('.imap_connect');
    var server_id = $('.imap_server_id', form).val();
    imap_hide_action(form, server_id, 1);
};

var imap_unhide = function(event) {
    event.preventDefault();
    var form = $(this).closest('.imap_connect');
    var server_id = $('.imap_server_id', form).val();
    imap_hide_action(form, server_id, 0);
};

var imap_test_action = function(event) {
    $('.imap_folder_data').empty();
    event.preventDefault();
    var form = $(this).closest('.imap_connect');
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_debug'},
            {'name': 'imap_server_id', 'value': $('.imap_server_id', form).val()}],
        false,
        {'imap_connect': 1}
    );
}

var imapServersPageHandler = function() {
    $('.imap_delete').on('click', imap_delete_action);
    $('.hide_imap_connection').on('click', imap_hide);
    $('.unhide_imap_connection').on('click', imap_unhide);
    $('.test_imap_connect').on('click', imap_test_action);
    $('.edit_ews_server_connection').on('click', ews_edit_action);

    ews_init_sig_editor();
    $('#ews_form form').on('submit', ews_sync_sig);

    var dsp = Hm_Utils.get_from_local_storage('.imap_section');
    if (dsp === 'block' || dsp === 'none') {
        $('.imap_section').css('display', dsp);
    }
    var jdsp = Hm_Utils.get_from_local_storage('.jmap_section');
    if (jdsp === 'block' || jdsp === 'none') {
        $('.jmap_section').css('display', jdsp);
    }

    $('.ews-btn').on('click', function() {
        $(this).hide().prev().removeClass('d-none');
        ews_init_sig_editor();
    });
};

var ews_edit_action = function(event) {
    event.preventDefault();
    var details = $(this).data('server-details');

    $('.ews-btn').trigger('click');
    $('#ews_profile_name').val(details.name).trigger('focus');
    $('#ews_email').val(details.user);
    $('#ews_password').val('');
    $('#ews_profile_reply_to').val('');
    if (window.ewsSigEditor) {
        window.ewsSigEditor.html('');
    } else {
        $('#ews_profile_signature').val('');
    }
    $('#ews_create_profile').trigger("click", true);
    $('#ews_server').val(details.server);
    $('#ews_server_id').val(details.id);
    $('#ews_hide_from_c_page').prop("checked", details.hide);
};

var ews_init_sig_editor = function() {
    hm_init_sig_editor('#ews_profile_signature.html_sig_editor', 'ewsSigEditor');
};

var ews_sync_sig = function() {
    if (window.ewsSigEditor) {
        window.ewsSigEditor.sync();
    }
};

var set_message_content = function(path, msg_uid) {
    if (!msg_uid) {
        msg_uid = getMessageUidParam();
    }
    if (!path) {
        path = getListPathParam();
    }
    Hm_Utils.remove_from_local_storage(getMessageStorageKey(msg_uid, path));
    preFetchMessageContent(false, msg_uid, path);
};

var imap_delete_message = function(state, supplied_uid, supplied_detail) {
    var uid = getMessageUidParam();
    var detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    if (supplied_uid) {
        uid = supplied_uid;
    }
    if (supplied_detail) {
        detail = supplied_detail;
    }

    if (!hm_delete_prompt(detail ? detail.server_id : null, detail ? detail.folder : null)) {
        return false;
    }

    if (detail && uid) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_delete_message'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder}],
            function(res) {
                if (!res.imap_delete_error) {
                    const listPath = getParam('list_parent') || getListPathParam();
                    let filter = `${getParam('keyword')}_${getParam('filter')}`;
                    if (getParam('search_terms')) {
                        filter = `${getParam('search_terms')}_${getParam('search_fld')}_${getParam('search_since')}`;
                    }
                    const store = new Hm_MessagesStore(listPath, Hm_Utils.get_url_page_number(), filter, getParam('sort'));
                    store.load();
                    store.removeRow(uid);
                    if (Hm_Utils.get_from_global('msg_uid', false)) {
                        return;
                    }
                    var msg_cache_key = 'imap_'+detail.server_id+'_'+getMessageUidParam()+'_'+detail.folder;
                    remove_from_cached_imap_pages(msg_cache_key);
                    var nlink = $('.nlink');
                    if (nlink.length && Hm_Utils.get_from_global('auto_advance_email_enabled')) {
                        Hm_Utils.redirect(nlink.attr('href'));
                    } else if (listPath == 'search') {
                        Hm_Utils.redirect("?page=search&list_path="+listPath);
                    } else {
                        Hm_Utils.redirect("?page=message_list&list_path="+listPath);
                    }
                }
            }
        );
    }
    return false;
};

var imap_unread_message = function(supplied_uid, supplied_detail) {
    var uid = getMessageUidParam();
    var detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    if (supplied_uid) {
        uid = supplied_uid;
    }
    if (supplied_detail) {
        detail = supplied_detail;
    }
    if (detail && uid) {
        var selected = detail.type+'_'+detail.server_id+'_'+uid+'_'+detail.folder;
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_message_action'},
            {'name': 'action_type', 'value': 'unread'},
            {'name': 'message_ids', 'value': selected}],
            function(res) {
                    if (Hm_Utils.get_from_global('uid', false)) {
                        return;
                    }
                    var nlink = $('.nlink');
                    if (nlink.length && Hm_Utils.get_from_global('auto_advance_email_enabled')) {
                        Hm_Utils.redirect(nlink.attr('href'));
                    }
                    else {
                        if (!hm_list_parent()) {
                            Hm_Utils.redirect("?page=message_list&list_path="+getListPathParam());
                        } else if (hm_list_parent() == 'search') {
                            Hm_Utils.redirect("?page=search&list_path="+hm_list_parent());
                        } else {
                            Hm_Utils.redirect("?page=message_list&list_path="+hm_list_parent());
                        }
                    }
            },
            [],
            false,
            function() {
                var cache = $('<tbody></tbody>').append($(Hm_Utils.get_from_local_storage('formatted_unread_data')));
                Hm_Message_List.adjust_unread_total($('tr', cache).length, true);
            }
        );
    }
    return false;
}

var imap_flag_message = function(state, supplied_uid, supplied_detail) {
    var uid = getMessageUidParam();
    var detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    if (supplied_uid) {
        uid = supplied_uid;
    }
    if (supplied_detail) {
        detail = supplied_detail;
    }
    if (detail && uid) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_flag_message'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_flag_state', 'value': state},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder}],
            function() {
                if (state === 'flagged') {
                    $('#flag_msg').show();
                    $('#unflag_msg').hide();
                    if (getParam('list_parent') === 'flagged') {
                        // try to navigate to the next message in the list, if none found go back to the list
                        const nextLink = $('.nlink').attr('href');
                        if (nextLink) {
                            navigate(nextLink);
                        } else {
                            navigate(`?page=message_list&list_path=${getParam('list_parent')}&list_page=${getParam('list_page')}&sort=${getParam('sort')}`);
                        }
                    }
                }
                else {
                    $('#flag_msg').hide();
                    $('#unflag_msg').show();
                }
                set_message_content();
                imap_message_view_finished(false, false, getParam('list_parent'), true);
            }
        );
    }
    return false;
};

var imap_status_update = function() {
    $('.imap_status').each(function(i, el) {
        const serverId = $(el).data('id');
        $('.imap_detail_' + serverId).html(`
            <div class="d-flex align-items-center">
                <div class="spinner-border text-primary me-2" role="status" style="width: 1rem; height: 1rem;">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <span>Loading sieve capabilities...</span>
            </div>
        `);
        $('.imap_capabilities_' + serverId).html(`
            <div class="d-flex align-items-center">
                <div class="spinner-border text-primary me-2" role="status" style="width: 1rem; height: 1rem;">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <span>Loading server capabilities...</span>
            </div>
        `);
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_status'},
            {'name': 'imap_server_ids', 'value': $(el).data('id')}],
            (res) => {
                const id = res.imap_status_server_id;
                $('.imap_status_'+id).html(res.imap_status_display);
                $('.imap_detail_'+id).html(res.sieve_detail_display);
                $('.imap_capabilities_'+id).html(res.imap_extensions_display);
            }
        );
    });
    return false;
};

var imap_message_list_content = function(id, folder, hook, batch_callback) {
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': hook},
        {'name': 'folder', 'value': folder},
        {'name': 'imap_server_ids', 'value': id}],
        function(res) {
            var ids = res.imap_server_ids.split(',');
            if (folder) {
                var i;
                for (i=0;i<ids.length;i++) {
                    ids[i] = ids[i]+'_'+Hm_Utils.clean_selector(folder);
                }
            }
            if (res.auto_sent_folder) {
                add_auto_folder(res.auto_sent_folder);
            }

            Hm_Message_List.update(res.formatted_message_list);

            $('.page_links').html(res.page_links);
            cache_imap_page();
        },
        [],
        false,
        batch_callback
    );
    return false;
};

var add_auto_folder = function(folder) {
    $('.list_sources').append('<div class="list_src">imap '+folder+'</div>');
    var count = $('.src_count').text()*1;
    count++;
    $('.src_count').html(count);
};

var cache_folder_data = function() {
    if (['sent', 'drafts', 'junk','snoozed', 'trash','tag'].includes(getListPathParam())) {
        Hm_Message_List.set_message_list_state('formatted_'+getListPathParam()+'_data');
    }
};

var imap_all_mail_content = function(id, folder) {
    return imap_message_list_content(id, folder, 'ajax_imap_combined_inbox', Hm_Message_List.set_all_mail_state);
};

var imap_search_page_content = function(id, folder) {
    if (hm_search_terms()) {
        return imap_message_list_content(id, folder, 'ajax_imap_search', Hm_Message_List.set_search_state);
    }
    return false;
};

var update_imap_combined_source = function(path, state, event) {
    clear_imap_page_combined_inbox();
    event.preventDefault();
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_update_combined_source'},
        {'name': 'list_path', 'value': path},
        {'name': 'combined_source_state', 'value': state}],
        function() {
            if (state === 1) {
                $('.add_source').hide();
                $('.remove_source').show();
            }
            else {
                $('.add_source').show();
                $('.remove_source').hide();
            }
        },
        [],
        true
    );
    return false;
};

var remove_imap_combined_source = function(event) {
    return update_imap_combined_source(getListPathParam(), 0, event);
};

var add_imap_combined_source = function(event) {
    return update_imap_combined_source(getListPathParam(), 1, event);
};

var cache_imap_page = function() {
    var key = 'imap_'+Hm_Utils.get_url_page_number()+'_'+getListPathParam();
    var data = Hm_Message_List.filter_list();
    data.find('input[type=checkbox]').removeAttr('checked');
    Hm_Utils.save_to_local_storage(key, data.html());
    Hm_Utils.save_to_local_storage(key+'_page_links', $('.page_links').html());
}

var clear_imap_page_combined_inbox = function() {
    var key = 'imap_1_combined_inbox';
    Hm_Utils.save_to_local_storage(key, '');
    Hm_Utils.save_to_local_storage(key+'_page_links', '');
}

var fetch_cached_imap_page = function() {
    var key = 'imap_'+Hm_Utils.get_url_page_number()+'_'+getListPathParam();
    var page = Hm_Utils.get_from_local_storage(key);
    var links = Hm_Utils.get_from_local_storage(key+'_page_links');
    return [ page, links ];
}

var remove_from_cached_imap_pages = function(msg_cache_key) {
    var keys = ['imap_'+Hm_Utils.get_url_page_number()+'_'+getListPathParam()];
    if (hm_list_parent()) {
        keys.push('imap_'+Hm_Utils.get_url_page_number()+'_'+hm_list_parent());
        if (['combined_inbox', 'unread', 'flagged', 'advanced_search', 'search', 'sent'].includes(hm_list_parent())) {
            keys.push('formatted_'+hm_list_parent());
        }
    }
    keys.forEach(function(key) {
        var data = Hm_Utils.get_from_local_storage(key);
        if (data) {
            var page_data = $('<div></div>').append(data);
            page_data.find('.'+msg_cache_key).remove();
            Hm_Utils.save_to_local_storage(key, page_data.html());
        }
    });
}

async function select_imap_folder(path, page = 1, reload, processInTheBackground = false, expandSearch = false, forceGithubRefresh = false) {
    const messages = new Hm_MessagesStore(path, page, `${getParam('keyword')}_${getParam('filter')}`, getParam('sort'), [], expandSearch);
    messages.forceGithubRefresh = forceGithubRefresh;
    await messages.load(reload, processInTheBackground, false, () => {
        if (processInTheBackground || Hm_Utils.rows().length) {
            for (let row of messages.rows) {
                row = $(row['0']);
                const rowUid = row.data('uid');
                const tableRow = Hm_Utils.tbody().find(`tr[data-uid="${rowUid}"]`);
                if (!tableRow.length) {
                    const index = messages.rows.map(r => $(r['0']).data('uid')).indexOf(rowUid);
                    if ((Hm_Utils.rows().length - 1) >= index) {
                        Hm_Utils.rows().eq(index).before(row);
                    } else {
                        Hm_Utils.tbody().append(row);
                    }
                } else if (tableRow.attr('class').trim() !== $(row).attr('class').trim() || ['data-references', 'data-attachments', ...Hm_MessagesStore.CONVERSATION_DATA].some(name => tableRow.attr(name) !== row.attr(name))) {
                    row.find('input[type=checkbox]').prop('checked', tableRow.find('input[type=checkbox]').prop('checked'));
                    tableRow.replaceWith(row);
                }
            }
            Hm_Utils.rows().each(function() {
                if (!messages.getRowByUid($(this).data('uid'))) {
                    $(this).remove();
                }
            });
        } else {
            display_imap_mailbox(messages.rows, messages.list, messages, false);
        }

        showPagination(messages.pages);

        Hm_Message_List.update_title(path);

        const sources = hm_data_sources();
        $('.src_count').text(sources.length);
        $('.total').text(Hm_Utils.rows().length);

        messages.newMessages.forEach((newMessage) => {
            const row = $(newMessage);
            triggerNewMessageEvent(row.data('uid'), row[0]);
        });
    }, true);

    messages.forceGithubRefresh = false;

    Hm_Message_List.check_empty_list();

    if (path === 'unread') {
        Hm_Message_List.set_unread_state();
    }

    return messages;
};

var setup_imap_folder_page = async function(listPath, listPage = 1) {
    const store = new Hm_MessagesStore(listPath, listPage, `${getParam('keyword')}_${getParam('filter')}`, getParam('sort'));
    setupConversationList();
    $('.remove_source').on("click", remove_imap_combined_source);
    $('.add_source').on("click", add_imap_combined_source);
    $('.refresh_link').on("click", function(e) {
        e.preventDefault();
        store.removeFromLocalStorage();
        if ($('.imap_keyword').val()) {
            $('#imap_filter_form').trigger('submit');
        }
        else {
            select_imap_folder(listPath, listPage, true, false, false, true);
        }
    });
    $('.imap_filter').on("change", function(e) {
        e.preventDefault();
        $('#imap_filter_form').trigger('submit');
    });
    $('.imap_sort').on("change", function(e) {
        e.preventDefault();
        $('#imap_filter_form').trigger('submit');
    });
    $('.imap_keyword').on('change', function(e) {
        e.preventDefault();
        $('#imap_filter_form').trigger('submit');
    });

    // try to fetch from cache but also reload messages, so user don't wait 60 seconds to see the new list (useful for read/unread UI and other updates)
    await select_imap_folder(listPath, listPage, true);

    const isCombinedView = !listPath.startsWith('imap_') && !listPath.startsWith('feeds') && !listPath.startsWith('github');
    const banner = $('.expand-search-banner');
    if (isCombinedView && banner.length) {
        const $main = $('#cypht-main');
        $main.append(banner);

        const positionBanner = () => {
            const left = $main.offset().left;
            banner.css({ position: 'fixed', bottom: 0, left: left, right: 0, 'z-index': 1030 });
        };
        positionBanner();
        $(window).off('resize.expandBanner').on('resize.expandBanner', positionBanner);

        banner.addClass('d-flex').removeClass('d-none');

        const hideBanner = () => {
            banner.addClass('d-none').removeClass('d-flex');
            $(window).off('resize.expandBanner');
        };

        banner.find('.expand-search-btn').off('click').on('click', async function() {
            hideBanner();
            await select_imap_folder(listPath, listPage, true, false, true);
        });

        banner.find('.expand-search-always').off('click').on('click', function(e) {
            e.preventDefault();
            const msg = $(this).data('confirm');
            if (!window.confirm(msg)) return;
            hideBanner();
            Hm_Ajax.request(
                [{ name: 'hm_ajax_hook', value: 'ajax_save_search_all_folders' },
                 { name: 'search_all_folders', value: 2 }],
                () => { location.reload(); },
                null, true
            );
        });
    }

    handleMessagesDragAndDrop();

    // Refresh in the background each 60 seconds
    const interval = setInterval(async () => {
        select_imap_folder(listPath, listPage, true, true);
    }, 60000);

    // Return cleanup function to clear interval when page unmounts
    return () => {
        clearInterval(interval);
    };
};

$(document).on('submit', '#imap_filter_form', async function(event) {
    event.preventDefault();
    const url = new URL(location.href);
    url.search = $(this).serialize();
    url.searchParams.set('list_page', '1');
    navigate(url.toString());
});

var display_imap_mailbox = function(rows, id, store, checkEmptyState = true) {
    Hm_Message_List.toggle_msg_controls();
    Hm_Message_List.update(rows, id, store);

    if (checkEmptyState) {
        Hm_Message_List.check_empty_list();
    }

    $('input[type=checkbox]').on("click", function(e) {
        Hm_Message_List.toggle_msg_controls();
    });
};

function preFetchMessageContent(msgPart, uid, path) {
    if (Hm_Utils.get_from_local_storage(getMessageStorageKey(uid, path))) {
        return;
    }
    const detail = Hm_Utils.parse_folder_path(path);
    if (!detail || detail.type !== 'imap') {
        return;
    }
    Hm_Ajax.request([
        {'name': 'hm_ajax_hook', 'value': 'ajax_imap_message_content'},
        {'name': 'imap_msg_uid', 'value': uid},
        {'name': 'imap_msg_part', 'value': msgPart},
        {'name': 'imap_server_id', 'value': detail.server_id},
        {'name': 'folder', 'value': detail.folder},
        {'name': 'imap_prefetch', 'value': true},
        {'name': 'imap_conversation', 'value': msgPart ? 0 : 1},
        {'name': 'list_path', 'value': getParam('list_parent') || path}
    ], (res) => {
        Hm_Utils.save_to_local_storage(getMessageStorageKey(uid, path), JSON.stringify(res));
    }, null, true)
}

const MSG_CACHE_PREFIX = 'msg_cache_';

function getMessageStorageKey(uid, listPath = getListPathParam()) {
    const version = (typeof HM_BUILD_VERSION !== 'undefined' && HM_BUILD_VERSION) ? HM_BUILD_VERSION : 'dev';
    return MSG_CACHE_PREFIX + version + '_' + uid + '_' + listPath;
}

/**
 * Deletes any cached message entry written under an older HM_BUILD_VERSION.
 * Runs once per page load.
 */
function purgeStaleMessageCache() {
    const version = (typeof HM_BUILD_VERSION !== 'undefined' && HM_BUILD_VERSION) ? HM_BUILD_VERSION : 'dev';
    const currentPrefix = MSG_CACHE_PREFIX + version + '_';
    const staleKeys = [];
    for (let i = 0; i < sessionStorage.length; i++) {
        const key = sessionStorage.key(i);
        if (key && key.indexOf(MSG_CACHE_PREFIX) === 0 && key.indexOf(currentPrefix) !== 0) {
            staleKeys.push(key);
        }
    }
    staleKeys.forEach(function (key) {
        Hm_Utils.remove_from_local_storage(key);
    });
}
purgeStaleMessageCache();

async function markPrefetchedMessagesAsRead(uid) {
    const listPath = getListPathParam();
    const detail = Hm_Utils.parse_folder_path(listPath, 'imap');
    const msgId = `${detail.type}_${detail.server_id}_${uid}_${detail.folder}`;

    const messages = new Hm_MessagesStore(listPath, Hm_Utils.get_url_page_number(), `${getParam('keyword')}_${getParam('filter')}`, getParam('sort'));
    await messages.load(false, true);
    if (!messages.flagAsReadOnOpen) {
        return;
    }

    if (messages.markRowAsRead(uid)) {
        const folderId = `${detail.type}_${detail.server_id}_${detail.folder}`;
        Hm_Folders.unread_counts[folderId] -= 1;
        Hm_Folders.update_unread_counts(folderId);

        Hm_Ajax.request([
            {'name': 'hm_ajax_hook', 'value': 'ajax_message_action'},
            {'name': 'action_type', 'value': 'read'},
            {'name': 'message_ids', 'value': [msgId]}
        ], null, null, true);
    }
}

var expand_imap_mailbox = function(res) {
    if (res.imap_expanded_folder_path) {
        $('.'+Hm_Utils.clean_selector(res.imap_expanded_folder_path), $('.email_folders')).append(res.imap_expanded_folder_formatted);
        $('.imap_folder_link', $('.email_folders')).off('click');
        $('.imap_folder_link', $('.email_folders')).on("click", function() { return expand_imap_folders($(this)); });
        Hm_Folders.update_unread_counts();
    }
};

var prefetch_imap_folders = function() {
    var id_el = $('#imap_prefetch_ids');
    if (!id_el.length) {
        return;
    }
    var ids = id_el.val().split(',');
    if (ids.length == 0 ) {
        return;
    }
    var id = ids.shift();
    if (id === '') {
        return;
    }

    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_folder_expand'},
        {'name': 'imap_server_id', 'value': id},
        {'name': 'imap_prefetch', 'value': true},
        {'name': 'folder', 'value': ''}],
        function(res) {
            $('#imap_prefetch_ids').val(ids.join(','));
            prefetch_imap_folders();
            if ($('.email_folders ul.folders li').length == 1) {
                expand_imap_mailbox(res);
            }
        },
        [],
        true
    );

};

var expand_imap_folders = function(element) {
    var path = element.data('target');
    var detail = Hm_Utils.parse_folder_path(path, 'imap');
    var list = $('.imap_'+detail.server_id+'_'+Hm_Utils.clean_selector(detail.folder), $('.email_folders'));
    if ($('li', list).length === 0) {
        $('.expand_link', list).html('<i class="bi bi-file-minus-fill">');
        if (detail) {
            element.addClass('disabled_link');
            Hm_Ajax.request(
                [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_folder_expand'},
                {'name': 'imap_server_id', 'value': detail.server_id},
                {'name': 'folder', 'value': detail.folder}],
                function (res) {
                    element.removeClass('disabled_link');
                    expand_imap_mailbox(res);
                },
                [],
                false,
                Hm_Folders.save_folder_list,
                function() {
                    element.removeClass('disabled_link');
                }
            );
        }
    }
    else {
        $('.expand_link', list).html('<i class="bi bi-plus-circle-fill">');
        $('ul', list).remove();
        Hm_Folders.save_folder_list();
    }
    return false;
};

/**
 * Fetches and appends the "Custom actions" dropdown for the current message.
 * Kept separate from get_message_content() because custom actions may change
 * independently of the cached message response.
 *
 * @param {Object} detail - IMAP message details.
 * @param {string} detail.server_id - IMAP server ID.
 * @param {string} detail.folder - IMAP folder containing the message.
 * @param {string|number} uid - IMAP message UID.
 */
function loadMessageCustomActions(detail, uid) {
    if (!detail || detail.type !== 'imap' || !uid) {
        return;
    }
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_message_custom_actions'},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'folder', 'value': detail.folder}
        ],
        function(res) {
            localStorage.setItem("message_page_custom_actions_res", JSON.stringify(res));
            if (res.message_custom_actions) {
                $("#extra-header-buttons").append(res.message_custom_actions);
            }
        },
        [],
        true
    );
}

const conversationActionIcons = {
    '.reply_link': 'reply',
    '.reply_all_link': 'reply-all',
    '#dropdownMenuForward': 'forward',
    '#flag_msg': 'flag',
    '#unflag_msg': 'flag-fill',
    '#unread_message': 'envelope',
    '#delete_message': 'trash',
    '#copy_message': 'copy',
    '#move_message': 'folder-symlink',
    '#archive_message': 'archive',
    '#restore_message': 'arrow-counterclockwise',
    '#show_message_source': 'code-slash'
};

function showMessageConversation(html) {
    const view = $('.msg_text');
    const thread = $(html);
    const current = thread.find('.conversation_item.is_current');
    const headers = view.children('.msg_header_block');
    const actions = headers.find('.msg_actions');
    const actionsRow = actions.parent();
    for (const selector in conversationActionIcons) {
        const button = actions.find(selector);
        const label = button.text().trim();
        button.attr('title', label).empty()
            .append('<i class="bi bi-' + conversationActionIcons[selector] + '"></i>')
            .append($('<span class="conversation_label">').text(label));
    }
    headers.find('.js-header_subject').closest('.small_header').addClass('d-none');
    headers.find('.js-header_date').text(current.find('.conversation_time').attr('title'));
    current.find('.conversation_current_actions').append(actions);
    actionsRow.remove();
    const card = current.find('.conversation_current_card');
    card.append(headers);
    card.append(actions.find('.all_headers').parent());
    card.append(view.children('.msg_parts'));
    const body = current.find('.conversation_current_body');
    const eventRows = headers.find('.header_event_organizer').nextAll('.small_header');
    thread.find('.conversation_event[data-current] .conversation_event_actions').append(eventRows);
    body.append(headers.find('.event_calendar_section'));
    body.append(view.children());
    view.append(thread);
    view.find('.conversation_tools').append(headers.find('.close_inline_msg'));
    collapseConversationQuotes(body.find('.msg_text_inner'));
    body.data('quotes', true);
    prepareConversation(thread);
    if (current.prevAll('.conversation_item').length && window.scrollY < 10) {
        window.scrollTo({top: Math.max(0, current.offset().top - 90)});
    }
}

function prepareConversation(thread) {
    thread.find('[data-bs-toggle="dropdown"]').attr('data-bs-popper-config', '{"strategy":"fixed"}');
    thread.find('.conversation_item.is_open').not('.is_current').each(function() {
        conversationItemOpened($(this));
    });
}

function updateConversationEvents(shown, fresh) {
    const rows = shown.find('.conversation_event_actions .small_header');
    const open = shown.find('.conversation_event').get().map(function(event) { return event.open; });
    const events = fresh.find('.conversation_event');
    if (events.length === open.length) {
        events.each(function(index) { this.open = open[index]; });
    }
    events.filter('[data-current]').find('.conversation_event_actions').append(rows);
    shown.find('.conversation_events').replaceWith(fresh.find('.conversation_events'));
}

function loadMessageConversation(uid, detail, listPath, callback) {
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_imap_message_conversation'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder},
            {'name': 'list_path', 'value': listPath}
        ],
        function(res) {
            if (res.conversation_display) {
                updateMessageConversation(res.conversation_display);
                callback(res.conversation_display);
            } else {
                $('.conversation_loading').remove();
            }
        },
        [],
        true,
        undefined,
        true
    );
}

let conversationWatch = null;

function watchMessageConversation(uid, detail, listPath, save) {
    clearInterval(conversationWatch);
    const folders = [...new Set([detail.folder, '494e424f58'])];
    const known = {};
    const check = function() {
        if ($('.msg_conversation .conversation_item.is_current').attr('data-uid') != uid) {
            clearInterval(conversationWatch);
            return;
        }
        if (document.hidden) {
            return;
        }
        folders.forEach(function(folder) {
            Hm_Ajax.request(
                [
                    {'name': 'hm_ajax_hook', 'value': 'ajax_imap_folder_status'},
                    {'name': 'imap_server_id', 'value': detail.server_id},
                    {'name': 'folder', 'value': folder}
                ],
                function(res) {
                    const status = Object.values(res.folder_status || {})[0];
                    if (!status || status.uidnext === undefined) {
                        return;
                    }
                    const state = status.uidnext + '_' + status.messages;
                    if (known[folder] !== undefined && known[folder] !== state) {
                        loadMessageConversation(uid, detail, listPath, save);
                    }
                    known[folder] = state;
                },
                [],
                true
            );
        });
    };
    check();
    conversationWatch = setInterval(check, 60000);
}

function updateMessageConversation(html) {
    const shown = $('.msg_text .msg_conversation');
    const fresh = $(html);
    const message = fresh.find('.conversation_item.is_current').attr('id');
    const item = shown.find('.conversation_item.is_current')[0];
    if (!item || item.id !== message) {
        return;
    }
    const top = item.getBoundingClientRect().top;
    replaceMessageConversation(shown, fresh);
    const shift = document.getElementById(message).getBoundingClientRect().top - top;
    const pane = $(item).parents().get().find(function(element) {
        return element.scrollHeight > element.clientHeight && /auto|scroll/.test(getComputedStyle(element).overflowY);
    });
    (pane || document.scrollingElement).scrollTop += shift;
}

function replaceMessageConversation(shown, fresh) {
    shown.find('.conversation_loading').remove();
    updateConversationEvents(shown, fresh);
    const ids = function(thread) {
        return thread.find('.conversation_item').get().map(function(item) { return item.id; }).join();
    };
    if (ids(shown) === ids(fresh)) {
        fresh.find('.conversation_item').not('.is_open').each(function() {
            const item = $(document.getElementById(this.id)).not('.is_open');
            if (item.length) {
                setConversationFlag(item, 'unread', $(this).hasClass('is_unread'));
                setConversationFlag(item, 'flagged', $(this).hasClass('is_flagged'));
            }
        });
        return;
    }
    fresh.find('.conversation_bar').after(shown.find('.conversation_events'));
    const current = shown.find('.conversation_item.is_current');
    const placeholder = fresh.find('.conversation_item.is_current');
    current.toggleClass('is_last', placeholder.hasClass('is_last'));
    const head = placeholder.find('.conversation_head');
    head.filter('[role]').attr('aria-expanded', current.hasClass('is_open'));
    current.find('.conversation_head').replaceWith(head);
    placeholder.before(current).remove();
    fresh.find('.conversation_nav').replaceWith(shown.find('.conversation_nav'));
    fresh.find('.conversation_tools').append(shown.find('.close_inline_msg'));
    const open = shown.find('.conversation_item.is_open').get().map(function(item) { return item.id; });
    shown.find('.conversation_item').not('.is_current').each(function() {
        const item = $(this);
        const placeholder = fresh.find('.conversation_item').filter(function() { return this.id === item.attr('id'); });
        if (placeholder.length && item.find('.conversation_body').data('loaded')) {
            item.toggleClass('is_last', placeholder.hasClass('is_last')).removeClass('is_hidden');
            placeholder.replaceWith(item);
        }
    });
    shown.before(fresh).remove();
    prepareConversation(fresh);
    open.forEach(function(id) {
        const item = $(document.getElementById(id));
        if (item.length) {
            setConversationItem(item.removeClass('is_hidden'), true);
        }
    });
    handleAttachementDownload();
}

function collapseConversationQuotes(content) {
    const quotes = content.find('.gmail_quote, blockquote').filter(function() {
        return !$(this).parent().closest('.gmail_quote, blockquote').length;
    }).get().slice(-1);
    const plain = content.find('.reply_quote').first()[0];
    if (!quotes.length && plain) {
        const nodes = [];
        for (let node = plain; node; node = node.nextSibling) {
            nodes.push(node);
        }
        const trailing = nodes.every(function(node) {
            return node.nodeName === 'BR' || $(node).hasClass('reply_quote') || !$(node).text().trim();
        });
        if (trailing) {
            const line = [];
            let node = plain.previousSibling;
            while (node && (node.nodeName === 'BR' || !$(node).text().trim())) {
                line.unshift(node);
                node = node.previousSibling;
            }
            while (node && node.nodeName !== 'BR') {
                line.unshift(node);
                node = node.previousSibling;
            }
            if (/(wrote|said|a\s+écrit)\s*:?\s*$/i.test($(line).text())) {
                nodes.unshift(...line);
            }
            for (node = nodes[0].previousSibling; node && (node.nodeName === 'BR' || (node.nodeType === Node.TEXT_NODE && !node.textContent.trim())); node = node.previousSibling) {
                nodes.unshift(node);
            }
            quotes.push($('<div>').insertBefore(nodes[0]).append(nodes)[0]);
        }
    }
    quotes.forEach(function(quote) {
        $(quote).attr('hidden', true).before(
            $('<button type="button" class="conversation_quote_btn" aria-expanded="false">•••</button>')
                .attr('title', hm_trans('Show quoted text'))
        );
    });
}

function conversationMessageId(item) {
    return ['imap', item.attr('data-server-id'), item.attr('data-uid'), item.attr('data-folder')].join('_');
}

function setConversationFlag(item, flag, on) {
    item.toggleClass(flag === 'unread' ? 'is_unread' : 'is_flagged', on);
    const pairs = {unread: ['read', 'unread'], flagged: ['unflag', 'flag']};
    const [active, inactive] = pairs[flag];
    item.find('[data-conversation-action="' + active + '"]').toggleClass('d-none', !on);
    item.find('[data-conversation-action="' + inactive + '"]').toggleClass('d-none', on);
}

function conversationAction(item, action, callback) {
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_message_action'},
            {'name': 'action_type', 'value': action},
            {'name': 'message_ids', 'value': conversationMessageId(item)}
        ],
        callback || false,
        [],
        true
    );
}

function conversationItemOpened(item) {
    const body = item.find('.conversation_body');
    if (!body.data('quotes')) {
        body.data('quotes', true);
        collapseConversationQuotes(body);
    }
    if (item.hasClass('is_unread') && item.closest('.msg_conversation').data('mark-read')) {
        setConversationFlag(item, 'unread', false);
        conversationAction(item, 'read');
    }
}

function setConversationItem(item, open) {
    if (item.hasClass('is_open') === open) {
        return;
    }
    item.toggleClass('is_open', open);
    item.find('.conversation_head').attr('aria-expanded', open);
    item.find('.conversation_detail').prop('inert', !open);
    if (!open) {
        return;
    }

    const body = item.find('.conversation_body');
    if (body.data('loaded')) {
        conversationItemOpened(item);
        return;
    }
    const show = function(res) {
        if (!res) {
            body.data('loaded', false).empty();
            setConversationItem(item, false);
            return;
        }
        const content = $('<div>').html(res.msg_text || '');
        content.find('.msg_text_inner').removeClass('msg_text_inner').addClass('conversation_text');
        body.html(content.html());
        conversationItemOpened(item);
    };
    const key = getMessageStorageKey(item.attr('data-uid'), 'imap_' + item.attr('data-server-id') + '_' + item.attr('data-folder'));
    let cached = null;
    try {
        cached = JSON.parse(Hm_Utils.get_from_local_storage(key) || 'null');
    } catch (e) {
        cached = null;
    }
    const text = (cached && cached.msg_text) || Hm_Utils.get_from_local_storage(key + '_text');
    body.data('loaded', true);
    if (text) {
        show({msg_text: text});
        return;
    }
    body.html(conversationSpinner);
    fetchConversationMessage(item, function(res) {
        if (res && res.msg_text) {
            Hm_Utils.save_to_local_storage(key + '_text', res.msg_text);
        }
        show(res);
    });
}

const conversationSpinner = '<div class="spinner-border spinner-border-sm text-secondary" role="status"></div>';

function fetchConversationMessage(item, callback) {
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_imap_message_content'},
            {'name': 'imap_msg_uid', 'value': item.attr('data-uid')},
            {'name': 'imap_msg_part', 'value': ''},
            {'name': 'imap_server_id', 'value': item.attr('data-server-id')},
            {'name': 'folder', 'value': item.attr('data-folder')},
            {'name': 'imap_prefetch', 'value': true}
        ],
        callback,
        [],
        true,
        undefined,
        true
    );
}

function removeConversationItem(item) {
    Hm_Utils.remove_from_local_storage(getMessageStorageKey(getMessageUidParam()));
    const thread = item.closest('.conversation_thread');
    item.fadeOut(200);
    setTimeout(function() {
        item.remove();
        thread.find('.conversation_item').last().addClass('is_last');
    }, 200);
}

function revealConversationGap(gap, focus) {
    const hidden = gap.nextUntil('.conversation_item:not(.is_hidden), .conversation_gap').removeClass('is_hidden');
    gap.remove();
    if (focus) {
        hidden.first().find('.conversation_head').trigger('focus');
    }
}

function setConversationDetails(item, show) {
    item.toggleClass('show_details', show);
    item.find('.conversation_details_btn').attr('aria-expanded', show);
}

$(document).on('click', '.msg_conversation:not(.is_single) .conversation_head', function() {
    const item = $(this).closest('.conversation_item');
    setConversationItem(item, !item.hasClass('is_open'));
});

$(document).on('click', '.msg_conversation .conversation_gap', function() {
    revealConversationGap($(this), false);
});

$(document).on('keydown', '.msg_conversation .conversation_head, .msg_conversation .conversation_gap', function(e) {
    if (e.target !== this || (e.key !== 'Enter' && e.key !== ' ')) {
        return;
    }
    e.preventDefault();
    if ($(this).hasClass('conversation_gap')) {
        revealConversationGap($(this), true);
    } else {
        const item = $(this).closest('.conversation_item');
        setConversationItem(item, !item.hasClass('is_open'));
    }
});

$(document).on('click', '.msg_conversation .conversation_details_btn', function() {
    const item = $(this).closest('.conversation_item');
    setConversationDetails(item, !item.hasClass('show_details'));
});

$(document).on('click', '.msg_conversation .conversation_quote_btn', function() {
    const quote = $(this).next();
    const open = quote.prop('hidden');
    quote.prop('hidden', !open);
    $(this).attr('aria-expanded', open).attr('title', hm_trans(open ? 'Hide quoted text' : 'Show quoted text'));
});

$(document).on('click', '.msg_conversation .conversation_expand_all, .msg_conversation .conversation_collapse_all', function() {
    const open = $(this).hasClass('conversation_expand_all');
    if (open) {
        $('.msg_conversation .conversation_gap').each(function() {
            revealConversationGap($(this), false);
        });
    }
    $('.msg_conversation .conversation_item').each(function() {
        setConversationItem($(this), open);
    });
});

$(document).on('click', '.msg_conversation .conversation_headers_all', function() {
    const show = $(this).attr('aria-pressed') !== 'true';
    $(this).attr('aria-pressed', show).toggleClass('active', show);
    $('.msg_conversation .conversation_item').each(function() {
        setConversationDetails($(this), show);
    });
    if (show) {
        setConversationItem($('.msg_conversation .conversation_item').last(), true);
    }
});

$(document).on('click', '.msg_conversation [data-conversation-action]', function() {
    const item = $(this).closest('.conversation_item');
    const action = $(this).data('conversation-action');
    if (action === 'delete' && !hm_delete_prompt(item.attr('data-server-id'), item.attr('data-folder'))) {
        return;
    }
    conversationAction(item, action, function(res) {
        if (!res) {
            return;
        }
        if (action === 'read' || action === 'unread') {
            setConversationFlag(item, 'unread', action === 'unread');
        } else if (action === 'flag' || action === 'unflag') {
            setConversationFlag(item, 'flagged', action === 'flag');
        } else {
            removeConversationItem(item);
        }
    });
});

var conversationMoveItem = null;

$(document).on('click', '.msg_conversation [data-conversation-move]', function(e) {
    conversationMoveItem = $(this).closest('.conversation_item');
    imap_move_copy(e, $(this).data('conversation-move'), 'conversation');
});

$(document).on('click', '.msg_conversation .conversation_all_headers', function() {
    const button = $(this);
    const item = button.closest('.conversation_item');
    const show = button.attr('aria-expanded') !== 'true';
    button.attr('aria-expanded', show).text(hm_trans(show ? 'Small headers' : 'All headers'));
    let headers = item.find('.conversation_long_headers');
    if (headers.length) {
        headers.toggleClass('d-none', !show);
        return;
    }
    headers = $('<div class="conversation_long_headers">').html(conversationSpinner);
    button.parent().before(headers);
    fetchConversationMessage(item, function(res) {
        headers.empty().append($('<div>').html(res.msg_headers || '').find('.long_header'));
    });
});

var get_message_content = function(msg_part, uid, list_path, listParent, detail, callback, noupdate) {
    if (!uid) {
        uid = $('.msg_uid').val();
    }
    if (!detail) {
        detail = Hm_Utils.parse_folder_path(list_path, 'imap');
    }
    if (detail && uid) {
        if (getPageNameParam() == 'message') {
            window.scrollTo(0,0);
        }
        const onSuccess = function(res) {
            $('.msg_text').html('');
            $('.msg_text').append(res.msg_headers);
            $('.msg_text').append(res.msg_text);
            $('.msg_text').append(res.msg_parts);

            if (res.new_filter) {
                $("#extra-header-buttons").append(res.new_filter);
            }

            // Custom actions are fetched separately since they may change without the message changing.
            loadMessageCustomActions(detail, uid);

            document.title = $('.msg_text .small_header').first().text();
            if (res.conversation_display) {
                showMessageConversation(res.conversation_display);
            }
            imap_message_view_finished(uid, detail, listParent);

            if (!res.show_pagination_links) {
                $('.prev, .next').hide();
            }
            globals.auto_advance_email_enabled = Boolean(res.auto_advance_email_enabled);

            if (callback) {
                callback(res)
            }
        };

        if (!msg_part) {
            var msgContent = get_local_message_content(uid, list_path);
            if (msgContent) {
                onSuccess(msgContent);
            }
        }

        if (detail.type == 'imap') {
            Hm_Ajax.request(
                [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_message_content'},
                {'name': 'imap_msg_uid', 'value': uid},
                {'name': 'imap_msg_part', 'value': msg_part},
                {'name': 'imap_server_id', 'value': detail.server_id},
                {'name': 'folder', 'value': detail.folder},
                {'name': 'imap_conversation', 'value': msg_part ? 0 : 1},
                {'name': 'list_path', 'value': listParent || list_path}],
                function(res) {
                    if (res.msg_text === '<div class="msg_text_inner"></div>' && noupdate) {
                        const modal = new Hm_Modal({
                            title: 'Message not found',
                            modalId: 'messageNotFoundModal',
                        })
                        modal.setContent("You are looking at a cached version of a message that might have been deleted or moved from the server.");
                        modal.addFooterBtn('Go to message list', 'btn-success', function() {
                            Hm_Utils.redirect("?page=message_list&list_path="+listParent);
                        });
                        modal.addFooterBtn('Search mail', 'btn-success', function() {
                            Hm_Utils.redirect("?page=search");
                        });
                        modal.open();
                    }
                    // the cached version may come from a list with another view
                    const changedView = !msg_part && res.msg_headers && Boolean(res.conversation_display) !== Boolean($('.msg_text .msg_conversation').length);
                    const update = !noupdate || changedView;
                    if (update) {
                        onSuccess(res);
                    }
                    if (msg_part) {
                        return;
                    }
                    const save = function(conversation) {
                        Hm_Utils.save_to_local_storage(getMessageStorageKey(uid), JSON.stringify({...res, conversation_display: conversation}));
                    };
                    if (res.conversation_display && res.msg_text) {
                        loadMessageConversation(uid, detail, listParent || list_path, save);
                        watchMessageConversation(uid, detail, listParent || list_path, save);
                    }
                    if (update) {
                        save(res.conversation_display);
                    }
                },
                [],
                false
            );
        }
    }
    return false;
};

var imap_mark_as_read = function(uid, detail) {
    if (!uid) {
        uid = $('.msg_uid').val();
    }
    if (!detail) {
        detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    }
    if (detail && uid) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_mark_as_read'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder}],
            function() {},
            false,
            true
        );
    }
    return false;
};

var block_unblock_sender = function(msg_uid, detail, scope, action, sender = '', reject_message = '', is_screened = false) {
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_sieve_block_unblock'},
            {'name': 'imap_msg_uid', 'value': msg_uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder},
            {'name': 'block_action', 'value': action},
            {'name': 'scope', 'value': scope},
            {'name': 'reject_message', 'value': reject_message},
            {'name': 'is_screened', 'value': is_screened},
            {'name': 'sender', 'value': sender},
        ],
        function(res) {
            if (/^(Sender|Domain) Blocked$/.test(res.router_user_msgs[0].text)) {
                var title = scope == 'domain'
                    ? 'UNBLOCK DOMAIN'
                    : 'UNBLOCK SENDER';
                $("#filter_block_txt").html(title);
                $("#filter_block_txt")
                    .parent()
                    .removeClass('dropdown-toggle')
                    .attr('id', 'unblock_sender')
                    .data('target', scope);
            }
            if (/^(Sender|Domain) Unblocked$/.test(res.router_user_msgs[0].text)) {
                $("#filter_block_txt").html('BLOCK SENDER');
                $("#filter_block_txt")
                    .parent()
                    .addClass('dropdown-toggle')
                    .removeAttr('id');
            }
        },
        true,
        true
    );
}

var imap_message_view_finished = function(msg_uid, detail, listParent, skip_links) {
    var class_name = false;
    if (!detail) {
        detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    }
    if (!msg_uid) {
        msg_uid = getMessageUidParam();
    }
    if (detail && !skip_links) {
        Hm_Message_List.prev_next_links(msg_uid, listParent);
    }
    if (Hm_Message_List.track_read_messages(class_name)) {
        if (listParent == 'unread') {
            Hm_Message_List.adjust_unread_total(-1);
        }
    }

    markPrefetchedMessagesAsRead(msg_uid);

    $('.all_headers').on("click", function() { return Hm_Utils.toggle_long_headers(); });
    $('.small_headers').on("click", function() { return Hm_Utils.toggle_long_headers(); });
    $('#flag_msg').on("click", function() { return imap_flag_message($(this).data('state')); });
    $('#unflag_msg').on("click", function() { return imap_flag_message($(this).data('state')); });
    $('#delete_message').on("click", function() { return imap_delete_message(); });
    $('#move_message').on("click", function(e) { return imap_move_copy(e, 'move', 'message');});
    $('#copy_message').on("click", function(e) { return imap_move_copy(e, 'copy', 'message');});
    $('#archive_message').on("click", function(e) { return imap_archive_message();});
    $('#restore_message').on("click", function(e) { return imap_restore_message(e);});
    $('#unread_message').on("click", function() { return imap_unread_message(msg_uid, detail);});
    $('#block_sender').on("click", function(e) {
        e.preventDefault();
        var scope = $('[name=scope]').val();
        var action = $('[name=block_action]').val();
        var sender = $('[name=scope]').data('sender');
        var reject_message = action == 'reject_with_message' ? $('#reject_message_textarea').val() : '';

        if (action == 'reject_with_message' && ! reject_message) {
            $('#reject_message_textarea').css('border', '1px solid brown');
            return;
        }

        $("#filter_block_txt").parent().next().toggle();
        $('#reject_message').remove();
        $('#block_sender_form')[0].reset();

        return block_unblock_sender(msg_uid, detail, scope, action, sender, reject_message);
    });
    $('#show_message_source').on("click", function(e) {
        e.preventDefault();
        const detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
        window.open(`?${hm_page_param_name()}=message_source&imap_msg_uid=${getMessageUidParam()}&imap_server_id=${detail.server_id}&imap_folder=${detail.folder}`, '_blank', 'noopener');
    });
    $(document).on('click', '#unblock_sender', function(e) {
        e.preventDefault();
        var sender = '';
        if ($(this).data('target') == 'domain') {
            sender = $('[name=scope]').data('domain');
        } else {
            sender = $('[name=scope]').data('sender');
        }
        return block_unblock_sender(msg_uid, detail, $(this).data('target'), 'unblock', sender);
    });
    fixLtrInRtl();

    handleExternalResources();
    handleAttachementDownload();
    handleViewMessagePart();
};

var get_local_message_content = function(msg_uid, path) {
    if (!path) {
        path = getListPathParam();
    }
    if (!msg_uid) {
        msg_uid = getMessageUidParam();
    }
    let msg_content = Hm_Utils.get_from_local_storage(getMessageStorageKey(msg_uid));
    if (msg_content) {
        try {
            msg_content = JSON.parse(msg_content);
        } catch (e) {
            // ignore invalid cached values - might be old html or unrecognized json
            msg_content = '';
        }
    }
    return msg_content;
};

var imap_setup_message_view_page = function(uid, details, list_path, listParent, callback) {
    if (!uid) {
        uid = getMessageUidParam();
    }

    const msg_content = get_local_message_content(uid, list_path);
    const noupdate = Boolean(msg_content);
    get_message_content(false, uid, list_path, listParent, details, callback, noupdate);
};

var display_reply_content = function(res) {
    $('.compose_to').prop('disabled', false);
    $('.smtp_send').prop('disabled', false);
    $('.compose_subject').prop('disabled', false);
    $('.compose_body').prop('disabled', false);
    $('.smtp_server_id').prop('disabled', false);
    $('.compose_body').text(res.reply_body);
    $('.compose_subject').val(res.reply_subject);
    $('.compose_to').val(res.reply_to);
    document.title = res.reply_subject;
};

var imap_background_unread_content_result = function(res) {
    if (!$.isEmptyObject(res.folder_status)) {
        var detail = Hm_Utils.parse_folder_path(Object.keys(res.folder_status)[0], 'imap');
        var ids = [detail.server_id+'_'+detail.folder];
        var cache = $('<tbody></tbody>').append($(Hm_Utils.get_from_local_storage('formatted_unread_data')));
        globals.Hm_Background_Unread.update(ids, res.formatted_message_list, 'imap', cache);
        Hm_Utils.save_to_local_storage('formatted_unread_data', cache.html());
    }
};

var check_select_for_imap = function() {
    $('body').off('change', 'input[type=checkbox]');
    $('body').on('change', 'input[type=checkbox]', function(e) { search_selected_for_imap(); });
};

var search_selected_for_imap = function() {
    var imap_selected = false;
    $('input[type=checkbox]').each(function() {
        if (this.checked && this.id.search('imap') != -1) {
            imap_selected = true;
            return false;
        }
    });
    if (imap_selected) {
        $('.imap_move').removeClass('disabled_input');
        $('.imap_move').off('click');
        $('.imap_move').on("click", function(e) {return imap_move_copy(e, $(this).data('action'), 'list');});
    }
    else {
        $('.imap_move').addClass('disabled_input');
        $('.imap_move').off('click');
        $('.imap_move').on("click", function() { return false; });
        bootstrap.Dropdown.getOrCreateInstance($('.move_to_location')[0]).hide();
        $('.move_to_location').html('');
    }
};

var unselect_non_imap_messages = function() {
    $('.message_table_body .checkbox_cell input[type=checkbox]').each(function() {
        if (this.checked && this.id.search('imap') == -1) {
            this.checked = false;
        }
    });
};

var imap_move_copy = function(e, action, context) {
    e.preventDefault()
    var move_to;
    if (!e.target || e.target.classList.contains('imap_move')) {
        move_to = $('.msg_controls .move_to_location')[0];
    }
    else {
        move_to = $(e.target).next('.move_to_location')[0];
    }
    unselect_non_imap_messages();
    var label;
    var folders = $('.email_folders').clone(false);
    folders.find('.manage_folders_li').remove();
    $('.menu_email', folders).remove();
    folders.removeClass('email_folders');
    folders.show();
    $('.imap_folder_link', folders).addClass('imap_move_folder_link').removeClass('imap_folder_link');
    if (action == 'move') {
        label = $('.move_to_string1').val();
    }
    else {
        label = $('.move_to_string2').val();
    }
    folders.prepend('<div class="move_to_title">'+label+'<a class="close_move_to close" href="#" aria-label="Close"><span aria-hidden="true">&times;</span></a></div>');
    $(move_to).html(folders.html());
    $('.imap_move_folder_link', move_to).on("click", function() { return expand_imap_move_to_folders($(this).data('target'), context, move_to); });
    $('a', move_to).not('.imap_move_folder_link').not('.close_move_to').off('click');
    $('a', move_to).not('.imap_move_folder_link').not('.close_move_to').on("click", function() { imap_perform_move_copy($(this).data('id'), context); return false; });
    $('.move_to_type').val(action);
    $('.close_move_to').on("click", function() {
        $('.move_to_location').html('');
        bootstrap.Dropdown.getOrCreateInstance(move_to).hide();
        return false;
    });
    return false;
};

var imap_perform_move_copy = function(dest_id, context, action = null) {
    if (!action) {
        action = $('.move_to_type').val();
    }
    var ids = [];
    var page = getPageNameParam();
    bootstrap.Dropdown.getOrCreateInstance($('.move_to_location')[0]).hide();
    $('.move_to_location').html('');

    if (context == 'message') {
        var inline_uuid = Hm_Utils.get_from_global('inline_move_uuid', false);
        if (inline_uuid) {
            ids.push(inline_uuid);
            globals['inline_move_uuid'] = false;
        }
        else if (page == 'message') {
            var uid = getMessageUidParam();
            var path = Hm_Utils.parse_folder_path(getListPathParam());
            ids.push('imap_'+path['server_id']+'_'+uid+'_'+path['folder']);
        }
    }
    else if (context == 'conversation') {
        ids.push(conversationMessageId(conversationMoveItem));
        bootstrap.Dropdown.getOrCreateInstance(conversationMoveItem.find('[data-conversation-move="' + action + '"]')[0]).hide();
    }
    else if (context == 'list') {
        $('input[type=checkbox]').each(function() {
            if (this.checked && this.id.search('imap') != -1) {
                ids.push(this.id);
            }
        });
    }
    if (ids.length > 0 && dest_id) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_move_copy_action'},
            {'name': 'imap_move_ids', 'value': ids.join(',')},
            {'name': 'imap_move_to', 'value': dest_id},
            {'name': 'imap_move_page', 'value': page},
            {'name': 'imap_move_action', 'value': action}],
            async function(res) {
                if (context == 'conversation') {
                    if (action == 'move' && Object.keys(res.move_responses || {}).length) {
                        removeConversationItem(conversationMoveItem);
                    }
                    return;
                }

                var index;
                const store = new Hm_MessagesStore(getListPathParam(), Hm_Utils.get_url_page_number(), `${getParam('keyword')}_${getParam('filter')}`, getParam('sort'));
                await store.load(false, true, true);
                const moveResponses = Object.values(res['move_responses']);
                moveResponses.forEach((response) => {
                    store.removeRow(response.oldUid);
                });
                if (getPageNameParam() == 'message_list') {
                    Hm_Message_List.reset_checkboxes();
                    if (action == 'move' || action == 'screen_mail') {
                        console.log(res.emails_to_block);
                        for (index in res.move_count) {
                            $('.'+Hm_Utils.clean_selector(res.move_count[index])).remove();
                        }
                        if (res.emails_to_block) {
                            block_unblock_sender("", Hm_Utils.parse_folder_path(getListPathParam()), 'sender', 'default', res.emails_to_block, '', true);
                        }
                    }
                    if (getListPathParam().substr(0, 4) === 'imap') {
                        display_imap_mailbox(store.rows, store.list, store);
                    }
                    else {
                        Hm_Message_List.load_sources();
                    }
                }
                else {
                    if (action == 'move') {
                        var nlink = $('.nlink');
                        if (nlink.length && Hm_Utils.get_from_global('auto_advance_email_enabled')) {
                            Hm_Utils.redirect(nlink.attr('href'));
                        }
                        else {
                            if (getPageNameParam() == 'search') {
                                window.location.reload();
                            }
                            else if (getPageNameParam() == 'advanced_search'){
                                process_advanced_search();
                            } else {
                                Hm_Utils.redirect("?page=message_list&list_path="+hm_list_parent());
                            }
                        }
                    }
                }
            }
        );
    }
};

var expand_imap_move_to_mailbox = function(res, context, move_to) {
    if (res.imap_expanded_folder_path) {
        var folders = $(res.imap_expanded_folder_formatted);
        folders.find('.manage_folders_li').remove();
        $('.'+Hm_Utils.clean_selector(res.imap_expanded_folder_path), move_to).append(folders);
        $('.imap_folder_link', move_to).addClass('imap_move_folder_link').removeClass('imap_folder_link');
        $('.imap_move_folder_link', move_to).off('click');
        $('.imap_move_folder_link', move_to).on("click", function() { return expand_imap_move_to_folders($(this).data('target'), context, move_to); });
        $('a', move_to).not('.imap_move_folder_link').off('click');
        $('a', move_to).not('.imap_move_folder_link').on("click", function() { imap_perform_move_copy($(this).data('id'), context); return false; });
    }
};

var expand_imap_move_to_folders = function(path, context, move_to) {
    var detail = Hm_Utils.parse_folder_path(path, 'imap');
    var list = $('.imap_'+detail.server_id+'_'+Hm_Utils.clean_selector(detail.folder), $(move_to));
    if ($('li', list).length === 0) {
        $('.expand_link', list).html('<i class="bi bi-file-minus-fill"></i>');
        if (detail) {
            Hm_Ajax.request(
                [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_folder_expand'},
                {'name': 'imap_server_id', 'value': detail.server_id},
                {'name': 'folder', 'value': detail.folder}],
                function (res) { expand_imap_move_to_mailbox(res, context, move_to); }
            );
        }
    }
    else {
        $('.expand_link', list).html('+');
        $('ul', list).remove();
    }
    return false;
};

var imap_background_unread_content = function(id, folder) {
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_unread'},
        {'name': 'folder', 'value': folder},
        {'name': 'imap_server_ids', 'value': id}],
        imap_background_unread_content_result,
        [],
        false,
        function() {
            var cache = $('<tbody></tbody>').append($(Hm_Utils.get_from_local_storage('formatted_unread_data')));
            Hm_Message_List.adjust_unread_total($('tr', cache).length, true);
        }
    );
    return false;
};

var get_imap_folder_status = function(id, folder) {
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_folder_status'},
        {'name': 'imap_server_id', 'value': id},
        {'name': 'folder', 'value': folder}],
        false,
        [],
        true,
        Hm_Folders.update_unread_counts
    );
}

var imap_folder_status = function() {
    var source;
    var sources = hm_data_sources();
    if (!sources || !sources.length) {
        sources = hm_data_sources_background();
    }
    for (var index in sources) {
        source = sources[index];
        if (source.type == 'imap') {
            get_imap_folder_status(source.id, source.folder);
        }
    }
};

function imap_setup_tags() {
    $('.label-checkbox').on('click', function() {
        var folder_id = $(this).data('id');
        var ids = [];
        if (getPageNameParam() == 'message') {
            var list_path = getListPathParam().split('_');
            ids.push(list_path[1]+'_'+getMessageUidParam()+'_'+list_path[2]);
        } else {
            $('input[type=checkbox]').each(function() {
                if (this.checked && this.id.search('imap') != -1) {
                    var parts = this.id.split('_');
                    ids.push(parts[1]+'_'+parts[2]+'_'+parts[3]);
                }
            });
            if (ids.length == 0) {
                return;
            };
        }

        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_tag'},
            {'name': 'tag_id', 'value': folder_id},
            {'name': 'list_path', 'value': ids},
            {'name': 'untag', 'value': !$(this).is(':checked')},
            {'name': 'tag', 'value': $(this).is(':checked')}],
            function() {
                if (getPageNameParam() == 'message_list') {
                    // remove cached message content so that tag changes are reflected
                    ids.forEach((id) => {
                        const uid = id.split('_')[1];
                        Hm_Utils.remove_from_local_storage(getMessageStorageKey(uid));
                    });
                } else if (getPageNameParam() == 'message') {
                    set_message_content();
                }
            }
        );
    });
}

var imap_unsnooze_messages = function() {
    Hm_Ajax.request(
        [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_unsnooze'}],
        function() {},
    );
}

if (getListPathParam() == 'sent') {
    Hm_Message_List.page_caches.sent = 'formatted_sent_data';
}

$(function() {
    $(document).on('click', '#enable_sieve_filter', function () {
        $('.sieve_config').toggle();
    });

    $(document).on('keyup', '#new_imap_address', function () {
        if ($('#enable_sieve_filter').is(':checked') && $(this).val()) {
            $('#sieve_config_host').val($(this).val() + ':4190');
        } else {
            $('#sieve_config_host').val('');
        }
    });

    $(document).on('change', '#enable_sieve_filter', function () {
        $('#new_imap_address').trigger('keyup');
    });

    $(document).on('click', '.remove_attachment', function (e) {
        if (!hm_delete_prompt()) {
            e.preventDefault();
            return false;
        }
        return true;
    });

    $(document).on('click', '.checkbox_label', function(e) {
        setTimeout(search_selected_for_imap, 100);
    });

    if (hm_is_logged()) {
        if(window.hm_default_setting_enable_snooze) {
            imap_unsnooze_messages();
            setInterval(imap_unsnooze_messages, 60000);
        }
    }

    if ($('.imap_move').length > 0) {
        check_select_for_imap();
        $('.toggle_link').on("click", function() { setTimeout(search_selected_for_imap, 100); });
        Hm_Ajax.add_callback_hook('ajax_imap_folder_display', check_select_for_imap);
        Hm_Message_List.callbacks.push(check_select_for_imap);
        $('.imap_move').on("click", function() { return false; });
    }

    if (getListPathParam() !== 'unread') {
        if (typeof hm_data_sources_background === 'function') {
            globals.Hm_Background_Unread = new Message_List();
            globals.Hm_Background_Unread.background = true;
            globals.Hm_Background_Unread.add_sources(hm_data_sources_background());
            var interval = Hm_Utils.get_from_global('imap_background_update_interval', 33);
            Hm_Timer.add_job(globals.Hm_Background_Unread.load_sources, interval, true);
        }
    }
    setTimeout(prefetch_imap_folders, 2);
});


var imap_archive_message = function(state, supplied_uid, supplied_detail) {
    var uid = getMessageUidParam();
    var detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    if (supplied_uid) {
        uid = supplied_uid;
    }
    if (supplied_detail) {
        detail = supplied_detail;
    }
    if (detail && uid) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_archive_message'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder}],
            function(res) {
                if (!res.imap_archive_error) {
                    if (Hm_Utils.get_from_global('msg_uid', false)) {
                        return;
                    }
                    var nlink = $('.nlink');
                    if (nlink.length && Hm_Utils.get_from_global('auto_advance_email_enabled')) {
                        Hm_Utils.redirect(nlink.attr('href'));
                    }
                    else {
                        if (!hm_list_parent()) {
                            Hm_Utils.redirect("?page=message_list&list_path="+getListPathParam());
                        } else if (hm_list_parent() == 'search') {
                            Hm_Utils.redirect("?page=search&list_path="+hm_list_parent());
                        } else {
                            Hm_Utils.redirect("?page=message_list&list_path="+hm_list_parent());
                        }
                    }
                }
            }
        );
    }
    return false;
};

var imap_restore_message = function(e, supplied_uid, supplied_detail) {
    e.preventDefault();
    var uid = getMessageUidParam();
    var detail = Hm_Utils.parse_folder_path(getListPathParam(), 'imap');
    if (supplied_uid) {
        uid = supplied_uid;
    }
    if (supplied_detail) {
        detail = supplied_detail;
    }
    if (detail && uid) {
        Hm_Ajax.request(
            [{'name': 'hm_ajax_hook', 'value': 'ajax_imap_restore_message'},
            {'name': 'imap_msg_uid', 'value': uid},
            {'name': 'imap_server_id', 'value': detail.server_id},
            {'name': 'folder', 'value': detail.folder}],
            function(res) {
                if (res.restore_result) {
                    if (hm_list_parent() == 'message') {
                        if (hm_auto_advance_email_enabled()) {
                            Hm_Utils.redirect("?page=message_list&list_path="+getListPathParam());
                        } else if (hm_list_parent() == 'search') {
                            Hm_Utils.redirect("?page=search&list_path="+hm_list_parent());
                        } else {
                            Hm_Utils.redirect("?page=message_list&list_path="+hm_list_parent());
                        }
                    }
                }
            }
        );

    }
    return false;
};

var imap_show_add_contact_popup = function() {
    var popup = document.getElementById("contact_popup");
    popup.classList.toggle("show");
};

var imap_hide_add_contact_popup = function(event) {
    event.stopPropagation()
    var popup = document.getElementById("contact_popup");
    popup.classList.toggle("show");
};

observeMessageTextMutationAndHandleExternalResources();

const handleDownloadMsgSource = function() {
    const messageSource = document.querySelector('pre.msg_source');
    const blob = new Blob([messageSource.textContent], { type: "message/rfc822" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    const subject = messageSource.textContent.match(/Subject: (.*)/)?.[1] || getMessageUidParam(); // Let's use the message UID if the subject is empty
    a.download = subject + '.eml';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
};

const handleCopyMsgSource = function(e) {
    e.preventDefault();
    const messageSource = document.querySelector('pre.msg_source');
    navigator.clipboard.writeText(messageSource.textContent);
    Hm_Notices.show('Copied to clipboard', 'info');
}

var imap_screen_email = function() {
    if ($("#move_messages_in_screen_email").val() == 1) {
        imap_perform_move_copy("Screen email", "list", 'screen_mail');
    }
};

function setupScreening() {
    $('.screen-email-unlike').on("click", function() { imap_screen_email(); return false; });

    $('.screen-email-like').on("click", function() {

        var list_blocked_senders = (sessionStorage.getItem('list_blocked') !== null) ? JSON.parse(sessionStorage.getItem('list_blocked')) : [];
        var list_email = [];
        var list_msg_uid = [];
        var email_existing_in_blocked_senders = [];
        $('input[type=checkbox]').each(function() {
            if (this.checked && this.id.search('imap') != -1) {
                let email = $('.'+ this.id +' .from').attr("data-title")
                if (email = email.trim()) {
                    list_email.push(email);
                    if (list_blocked_senders.length > 0) {
                        list_blocked_senders.forEach((sender, index) => {
                            if (sender === email) {
                                email_existing_in_blocked_senders.push(email);
                                list_msg_uid.push($(this).parent().parent().attr("data-uid"));
                                delete list_blocked_senders[index];
                            }
                        });
                    }
                }
            }
        });

        
        if (email_existing_in_blocked_senders.length > 0) {
            var list_html = "<ol>";
            email_existing_in_blocked_senders.forEach(sender => {
                sender = sender.trim();
                list_html += `<li>${sender}</li>`;
            });
            list_html += "</ol>";
            const modal = new Hm_Modal({
                modalId: 'confirmaAddToTrustContact',
                title: 'Warning',
                btnSize: 'sm'
            });

            var modalContentHeadline = "Address mail exists in your Block list";
            modal.addFooterBtn(hm_trans('Add Emails to Trust contact'), 'btn-warning', handleAddEmail);
            modal.setContent(modalContentHeadline + list_html + `<p>${hm_trans('If you add these, all will be unblocked.<br>Are you sure you want to add this in your Trust contact?')}</p>`);
            modal.open();
            function handleAddEmail() {
                list_msg_uid.forEach(function(msg_uid) {
                    block_unblock_sender(msg_uid, Hm_Utils.parse_folder_path(hm_list_path()), 'sender', 'unblocked');
                });
                modal.hide();
                add_email_in_contact_trusted(list_email);
            };
        } else {
            add_email_in_contact_trusted(list_email);
        }
        return false;
    });
}

$(document).on('click', '[data-bs-dismiss="modal"]', function() {
    $('#shareFolderModal').modal('hide');
});

$(document).on('click', 'a.dropdown-item.share', function(e) {
    e.preventDefault();
    const listItem = e.target.closest('li');
    if(listItem) {
        listItem.getAttribute('data-id');
        const uid = listItem.getAttribute('data-id');
        const folder_uid = listItem.getAttribute('data-folder-uid');
        const folder = listItem.getAttribute('data-folder');
        $('#server_id').val(uid);
        $('#folder_uid').val(folder_uid);
        $('#folder').val(folder);
        const currentLabel = $('#shareFolderModalLabel').text();
        $('#shareFolderModalLabel').text(`${currentLabel} - ${folder} Folder`);

        $('#shareFolderModalLabel').val(`Share ${folder} Folder`);
        $('#shareFolderModal table tbody').empty();
        $('#loadingSpinner').show();
        Hm_Ajax.request(
            [
              { name: 'hm_ajax_hook', value: 'ajax_share_folders' },
              { name: 'imap_server_id', value: uid },
              { name: 'imap_folder_uid', value: folder_uid },
              { name: 'imap_folder', value: folder },
            ],
            function (res) {
                $('#loadingSpinner').hide();
                if (res.ajax_imap_folders_permissions) {
                    const permissions = res.ajax_imap_folders_permissions;
                    //then populate the modal with the data
                    populate_permissions_table(permissions);
                    $('#permissionTable').show();
                }
            }
        );
        $('#shareFolderModal').modal('show');
    }
});

var populate_permissions_table = function(permissions) {
    $('#shareFolderModal table tbody').empty();
    for (const [email, permissionList] of Object.entries(permissions)) {
        const translatedPermissions = permissionList.split(',').map(permission => {
            return hm_trans(permission.trim()); // Translate each permission
        });
        const permissionsString = translatedPermissions.join(', ');
        const row = `
            <tr>
                <td>${email}</td>
                <td>${permissionsString}</td>
                <td>
                    <button class="btn btn-sm btn-primary edit-permission" data-email="${email}" data-permissions="${permissionList}">Edit</button>
                </td>
            </tr>
        `;
        $('#shareFolderModal table tbody').append(row);
    }
}

$(document).on('click', '.edit-permission', function(e) {
    e.preventDefault();

    const email = $(this).data('email');
    const permissions = $(this).data('permissions');

    $('#email').val(email);
    $('#identifierUser').prop('checked', true);

    const rightCodes = {
        Lookup: 'l',
        Read: 'r',
        'Keep Seen': 's',
        Write: 'w',
        Insert: 'i',
        Post: 'p',
        'Create Mailbox': 'k',
        'Delete Mailbox': 'x',
        'Delete Messages': 't',
        Expunge: 'e',
        Administer: 'a',
        Create: 'c',
        Delete: 'd'
    };
    const selectedRights = new Set(permissions.split(',').map(permission => rightCodes[permission.trim()]));
    $('#shareForm .acl-right-option').each(function() {
        $(this).prop('checked', selectedRights.has($(this).val()));
    });

    $('#shareFolderModal').modal('show');
});

$(document).on('submit', '#shareForm', function(e) {
    e.preventDefault();
    const server_id = $('#server_id').val();
    const folder = $('#folder').val();

    let identifier = '';
    if ($('#identifierUser').is(':checked')) {
        identifier = $('#email').val();
    } else if ($('#identifierAll').is(':checked')) {
        identifier = 'all';
    } else if ($('#identifierGuests').is(':checked')) {
        identifier = 'guests';
    }

    let permissionRights = '';
    $('#shareForm .acl-right-option:checked').each(function() {
        permissionRights += $(this).val();
    });
    // If no permissions are selected, call DELETEACL elser call SETACL
    const action = permissionRights === '' ? 'remove' : 'add';
    Hm_Ajax.request(
        [
          { name: 'hm_ajax_hook', value: 'ajax_share_folders' },
          { name: 'imap_server_id', value: server_id },
          { name: 'identifier', value: identifier },
          { name: 'imap_folder', value: folder },
          { name: 'action', value: action },
          { name: 'permissions', value: permissionRights },
        ],
        function (res) {
            if(res.ajax_imap_folders_permissions) {
                console.log("ajax_imap_folders_permissions",res.ajax_imap_folders_permissions);
                const permissions = res.ajax_imap_folders_permissions;
                populate_permissions_table(permissions);
            }
        }
    );
});
