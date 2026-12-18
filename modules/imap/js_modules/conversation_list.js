const conversationRowActions = {
    archive: 'archive',
    delete: 'trash',
    read: 'envelope-open',
    unread: 'envelope',
    flag: 'flag',
    unflag: 'flag-fill'
};

const conversationBulkIcons = {
    ...conversationRowActions,
    junk: 'exclamation-octagon',
    restore: 'arrow-counterclockwise',
    copy: 'copy',
    move: 'folder-symlink'
};

const conversationListReady = new WeakSet();

function conversationListTable() {
    return document.querySelector('.conversation_list .message_table');
}

function conversationListRows() {
    const table = conversationListTable();
    return table ? [...table.querySelectorAll('.message_table_body > tr:not(.inline_msg)')] : [];
}

function conversationRowId(row) {
    return row.className.split(' ')[0];
}

function conversationRowTime(row) {
    const sort = conversationListSort().replace('-', '');
    const date = sort === 'date' ? new Date(row.querySelector('input.date')?.value).getTime() : NaN;
    return date || row.querySelector('.msg_timestamp')?.value * 1000 || 0;
}

function conversationSentTime(row) {
    return new Date(row.querySelector('input.date')?.value).getTime() || row.querySelector('.msg_timestamp')?.value * 1000 || 0;
}

function compareConversationRows(a, b) {
    return conversationRowTime(a) - conversationRowTime(b) || conversationSentTime(a) - conversationSentTime(b);
}

function conversationListSort() {
    const select = document.querySelector('.conversation_list .imap_sort, .conversation_list .combined_sort');
    return getParam('sort') || select?.value || 'arrival';
}

function groupConversationRows(rows) {
    const parents = new Map();
    const root = (id) => {
        while (parents.get(id) !== id) {
            id = parents.get(id);
        }
        return id;
    };
    const keys = rows.map((row, index) => {
        const server = conversationRowId(row).split('_')[1];
        const ids = [row.dataset.msgId, row.dataset.inReplyTo, row.dataset.references].join(' ').split(/[\s,<>]+/);
        const key = '#' + index;
        const thread = row.dataset.thread ? ['thread ' + row.dataset.thread] : [];
        [key, ...[...thread, ...ids.filter(Boolean)].map(id => server + ' ' + id)].forEach((id) => {
            if (!parents.has(id)) {
                parents.set(id, id);
            }
            parents.set(root(id), root(key));
        });
        return key;
    });
    const groups = new Map();
    rows.forEach((row, index) => {
        const id = root(keys[index]);
        groups.set(id, [...(groups.get(id) || []), row]);
    });
    return [...groups.values()];
}

function conversationMembers(row) {
    const id = row.dataset.conversation;
    return id ? conversationListRows().filter(member => member.dataset.conversation === id) : [row];
}

function withConversationMembers(rows) {
    return [...new Set(rows.flatMap(conversationMembers))];
}

function conversationElement(tag, className, text = '') {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
}

function conversationIcon(icon, title, className = '') {
    const element = conversationElement('i', `bi bi-${icon} ${className}`.trim());
    element.title = title;
    return element;
}

function conversationDate(time) {
    const lang = document.documentElement.lang || undefined;
    const midnight = new Date().setHours(0, 0, 0, 0);
    const day = new Date(time).setHours(0, 0, 0, 0);
    const date = new Date(time);
    if (day === midnight) {
        return date.toLocaleTimeString(lang, {hour: '2-digit', minute: '2-digit'});
    }
    const year = date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric';
    return date.toLocaleDateString(lang, {day: 'numeric', month: 'short', year});
}

function conversationGroupTitle(time) {
    const days = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(time).setHours(0, 0, 0, 0)) / 86400000);
    if (days < 0) {
        return hm_trans('Upcoming');
    }
    if (days === 0) {
        return hm_trans('Today');
    }
    if (days === 1) {
        return hm_trans('Yesterday');
    }
    return days < 7 ? hm_trans('This week') : hm_trans('Older');
}

function conversationMessages(members) {
    const messages = new Map(members.map(row => [row.dataset.msgId || conversationRowId(row), {
        name: row.querySelector('.from')?.textContent.trim(),
        initial: row.querySelector('.from:not(.nofrom)')?.textContent.trim(),
        hue: row.dataset.hue,
        time: conversationSentTime(row),
        files: row.dataset.attachments ? JSON.parse(row.dataset.attachments) : []
    }]));
    members.flatMap(row => row.dataset.related ? JSON.parse(row.dataset.related) : []).forEach((message) => {
        if (!messages.has(message.id)) {
            messages.set(message.id, {...message, initial: message.name, time: message.time * 1000});
        }
    });
    return [...messages.values()].sort((a, b) => a.time - b.time);
}

function conversationNames(messages) {
    const names = [...new Set(messages.map(message => message.name).filter(Boolean))];
    const short = names.length > 1 ? names.map(name => /[,@]/.test(name) ? name : name.split(/\s+/)[0]) : names;
    return {short: short.join(', '), full: names.join(', ')};
}

function conversationAvatars(messages, lead) {
    const cell = conversationElement('td', 'conversation_cell conversation_row_avatars');
    cell.setAttribute('aria-hidden', 'true');
    const first = {hue: lead.dataset.hue, initial: lead.querySelector('.from:not(.nofrom)')?.textContent.trim()};
    const other = [...messages].reverse().find(message => message.name && String(message.hue) !== first.hue);
    [first, other].filter(Boolean).forEach((message) => {
        const name = message.initial || '?';
        const avatar = conversationElement('span', 'conversation_row_avatar', [...name.replace(/^["'\[(]+/, '')][0]?.toUpperCase() || '?');
        avatar.style.backgroundColor = `hsl(${parseInt(message.hue, 10) || 0}, 52%, 44%)`;
        cell.append(avatar);
    });
    return cell;
}

function isOwnConversationList() {
    return !!document.querySelector('.conversation_list_own');
}

function isUnreadConversation(members) {
    return !isOwnConversationList() && members.some(row => row.classList.contains('unseen'));
}

function conversationTime(time) {
    const cell = conversationElement('td', 'conversation_cell conversation_row_meta conversation_row_date');
    if (time) {
        const date = conversationElement('time', 'conversation_row_time', conversationDate(time));
        date.dateTime = new Date(time).toISOString();
        date.title = new Date(time).toLocaleString(document.documentElement.lang || undefined, {dateStyle: 'full', timeStyle: 'short'});
        cell.append(date);
    }
    return cell;
}

function conversationStatus(members, files) {
    const has = (name) => members.some(row => row.classList.contains(name));
    const cell = conversationElement('td', 'conversation_cell conversation_row_meta conversation_row_status');
    if (has('draft')) {
        cell.append(conversationIcon('pencil', hm_trans('Draft')));
    }
    if (members.some(row => row.querySelector('.delayed_date'))) {
        cell.append(conversationIcon('alarm', hm_trans('Snoozed')));
    }
    if (has('answered')) {
        cell.append(conversationIcon('reply-fill', hm_trans('Answered')));
    }
    if (!files.length && has('attachment')) {
        cell.append(conversationIcon('paperclip', hm_trans('Attachment')));
    }
    if (has('flagged')) {
        cell.append(conversationIcon('flag-fill', hm_trans('Flagged'), 'conversation_row_flag'));
    }
    return cell;
}

function conversationAttachments(files) {
    const cell = conversationElement('td', 'conversation_cell conversation_row_files');
    const list = conversationElement('div', 'conversation_row_chips download_link');
    const limit = 3;
    files.slice(0, limit).forEach((file) => {
        const link = conversationElement('a', 'conversation_row_file');
        link.href = '#';
        link.dataset.src = file.url;
        link.title = `${file.name} (${file.size})`;
        link.append(conversationElement('i', `bi bi-${file.icon}`), conversationElement('span', '', file.name));
        list.append(link);
    });
    if (files.length > limit) {
        const more = conversationElement('span', 'conversation_row_more', `+${files.length - limit}`);
        more.title = files.slice(limit).map(file => file.name).join('\n');
        list.append(more);
    }
    cell.append(list);
    return cell;
}

function conversationActions(members) {
    const cell = conversationElement('td', 'conversation_cell conversation_row_actions');
    if (!conversationRowId(members[0]).startsWith('imap_')) {
        return cell;
    }
    const has = (name) => members.some(row => row.classList.contains(name));
    const actions = ['archive', 'delete', has('unseen') ? 'read' : 'unread', has('flagged') ? 'unflag' : 'flag'];
    actions.filter(action => !isOwnConversationList() || !/read$/.test(action)).forEach((action) => {
        const control = document.querySelector(`.conversation_list .core_msg_control[data-action="${action}"]`);
        if (!control && (action === 'archive' || action === 'delete')) {
            return;
        }
        const label = control?.textContent.trim() || hm_trans(action.charAt(0).toUpperCase() + action.slice(1));
        const button = conversationElement('button', 'conversation_row_btn');
        button.type = 'button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.dataset.rowAction = action;
        button.append(conversationElement('i', `bi bi-${conversationRowActions[action]}`));
        cell.append(button);
    });
    return cell;
}

function conversationFlag(members) {
    const cell = conversationElement('td', 'conversation_cell conversation_row_flagging');
    const flagged = members.some(row => row.classList.contains('flagged'));
    const button = conversationElement('button', 'conversation_row_btn');
    button.type = 'button';
    button.title = hm_trans(flagged ? 'Unflag' : 'Flag');
    button.setAttribute('aria-label', button.title);
    button.dataset.rowAction = flagged ? 'unflag' : 'flag';
    button.append(conversationElement('i', `bi bi-${conversationRowActions[button.dataset.rowAction]}`));
    cell.append(button);
    return cell;
}

function resetConversationRow(row) {
    row.querySelectorAll('.conversation_cell').forEach(cell => cell.remove());
    ['conversation', 'conversationRole', 'conversationGroup', 'conversationUnread', 'conversationSelected'].forEach(key => delete row.dataset[key]);
}

function renderConversation(members, index) {
    const ordered = [...members].sort(compareConversationRows);
    const lead = ordered[ordered.length - 1];
    const checked = members.some(row => row.querySelector('input[type=checkbox]')?.checked);
    const messages = conversationMessages(ordered);
    const count = messages.length + (members.some(row => row.dataset.more) ? '+' : '');
    const names = conversationNames(messages);

    members.forEach((row) => {
        row.dataset.conversation = index;
        row.dataset.conversationRole = row === lead ? 'lead' : 'member';
        const checkbox = row.querySelector('input[type=checkbox]');
        if (checkbox) {
            checkbox.checked = checked;
        }
    });

    const people = conversationElement('td', 'conversation_cell conversation_row_people');
    if (isUnreadConversation(members)) {
        lead.dataset.conversationUnread = '';
        people.append(conversationElement('span', 'conversation_row_dot'));
        people.lastChild.title = hm_trans('Unread');
    }
    const label = conversationElement('span', 'conversation_row_names', names.short);
    if (isOwnConversationList()) {
        label.prepend(conversationElement('span', 'conversation_row_to', `${hm_trans('To')}: `));
    }
    label.title = names.full;
    people.append(label);
    if (messages.length > 1) {
        const total = conversationElement('span', 'conversation_row_count', count);
        total.title = hm_trans('%d messages').replace('%d', count);
        people.append(total);
        const text = [...(lead.querySelector('.subject a')?.childNodes || [])].find(node => node.nodeType === 3 && node.data.trim());
        if (text) {
            text.data = text.data.replace(/^\s*(?:(?:re|aw|sv|tr|fwd?)\s*:\s*)+(?=\S)/i, '');
        }
    }
    const files = [...messages].reverse().flatMap(message => message.files);
    lead.append(conversationAvatars(messages, lead), conversationFlag(members), people, conversationTime(conversationRowTime(lead)), conversationStatus(members, files));
    if (files.length) {
        lead.append(conversationAttachments(files));
    }
    lead.append(conversationActions(members));
    return lead;
}

function renderConversationList() {
    const rows = conversationListRows();
    rows.forEach(resetConversationRow);
    const leads = groupConversationRows(rows).map(renderConversation);
    if (/^-?(arrival|date)$/.test(conversationListSort())) {
        let current;
        rows.filter(row => leads.includes(row)).forEach((lead) => {
            const time = conversationRowTime(lead);
            const title = time ? conversationGroupTitle(time) : '';
            if (title && title !== current) {
                lead.dataset.conversationGroup = title;
            }
            current = title;
        });
    }
    renderConversationSelection();
    handleAttachementDownload();
}

function renderConversationSelection() {
    const list = document.querySelector('.conversation_list');
    let selected = 0;
    let total = 0;
    conversationListRows().forEach((row) => {
        const checked = !!row.querySelector('input[type=checkbox]')?.checked;
        row.toggleAttribute('data-conversation-selected', checked);
        if (row.dataset.conversationRole === 'lead') {
            total += 1;
            selected += checked ? 1 : 0;
        }
    });
    list.toggleAttribute('data-conversation-selecting', selected > 0);
    list.querySelector('.conversation_selected').textContent = hm_trans('%d selected').replace('%d', selected);
    const state = selected === 0 ? 'square' : (selected === total ? 'check-square-fill' : 'dash-square-fill');
    list.querySelector('.toggle_link .bi').className = `bi bi-${state}`;
}

function syncConversationSelection() {
    const table = conversationListTable();
    if (!table || !document.querySelector('.conversation_selected')) {
        return;
    }
    const rows = conversationListRows();
    const leads = new Map(rows.filter(row => row.dataset.conversationRole === 'lead').map(row => [row.dataset.conversation, row]));
    rows.forEach((row) => {
        const lead = leads.get(row.dataset.conversation);
        const checkbox = row.querySelector('input[type=checkbox]');
        if (lead && lead !== row && checkbox) {
            checkbox.checked = !!lead.querySelector('input[type=checkbox]')?.checked;
        }
    });
    renderConversationSelection();
}

function runConversationAction(button) {
    const action = button.dataset.rowAction;
    const row = button.closest('tr');
    const members = conversationMembers(row);
    const targets = {
        read: members.filter(member => member.classList.contains('unseen')),
        unread: [row],
        flag: [row],
        unflag: members.filter(member => member.classList.contains('flagged'))
    }[action] || members;
    Hm_Message_List.message_action(action, targets.map(conversationRowId));
}

function setupConversationControls(list) {
    const controls = list.querySelector('.msg_controls');
    controls.querySelectorAll('.conversation_clear, .conversation_selected').forEach(element => element.remove());
    const clear = conversationElement('button', 'conversation_row_btn conversation_clear');
    clear.type = 'button';
    clear.title = hm_trans('Cancel');
    clear.setAttribute('aria-label', clear.title);
    clear.append(conversationElement('i', 'bi bi-x-lg'));
    clear.addEventListener('click', () => {
        conversationListRows().forEach((row) => {
            const checkbox = row.querySelector('input[type=checkbox]');
            if (checkbox) {
                checkbox.checked = false;
            }
        });
        Hm_Message_List.toggle_msg_controls();
    });
    controls.prepend(clear, conversationElement('span', 'conversation_selected'));
    controls.querySelectorAll('.core_msg_control.no_mobile, .imap_move.no_mobile').forEach((control) => {
        const icon = conversationBulkIcons[control.dataset.action];
        if (icon && !control.querySelector('.bi')) {
            control.prepend(conversationElement('i', `bi bi-${icon}`));
        }
    });
    controls.querySelectorAll('.imap_move.on_mobile').forEach((control) => {
        if (!control.querySelector('.bi')) {
            control.title = control.textContent;
            control.setAttribute('aria-label', control.title);
            control.replaceChildren(conversationElement('i', `bi bi-${conversationBulkIcons[control.dataset.action]}`));
        }
    });
}

function conversationControl(field, icon, title) {
    if (field.closest('.conversation_control')) {
        return;
    }
    const control = conversationElement('label', 'conversation_control');
    control.title = title;
    field.before(control);
    control.append(conversationElement('i', `bi bi-${icon}`), field);
    if (field.tagName === 'SELECT') {
        field.before(conversationElement('span', 'conversation_control_value'), conversationElement('i', 'bi bi-chevron-down'));
        field.addEventListener('change', () => renderConversationToolbar(control.closest('.conversation_list')));
    }
}

function setupConversationToolbar(list) {
    const search = list.querySelector('.list_controls.on_mobile > form');
    if (search) {
        list.querySelector('.list_controls_menu').prepend(search);
    }
    list.querySelectorAll('.list_controls .imap_keyword').forEach(field => conversationControl(field, 'search', hm_trans('Search')));
    list.querySelectorAll('.imap_sort, .combined_sort').forEach(field => conversationControl(field, 'sort-down', hm_trans('Sort')));
    list.querySelectorAll('.imap_filter').forEach(field => conversationControl(field, 'funnel', hm_trans('Filter')));
    const sort = list.querySelector('.combined_sort')?.closest('.conversation_control');
    if (sort) {
        list.querySelector('.list_controls.no_mobile')?.append(sort);
    }
    list.querySelectorAll('.list_controls > :is(a, span) .bi, .list_controls_menu > :is(a, span) .bi').forEach((icon) => {
        icon.className = icon.className.replace('check-circle', 'plus-circle').replace('x-circle', 'dash-circle').replace('-fill', '');
    });
    renderConversationToolbar(list);
}

function renderConversationToolbar(list) {
    list.querySelectorAll('.conversation_control select').forEach((select) => {
        const control = select.closest('.conversation_control');
        const label = select.selectedOptions[0]?.textContent || '';
        control.querySelector('.conversation_control_value').textContent = label.replace(/\s*[\u2191\u2193]$/, '');
        if (select.name === 'sort') {
            control.querySelector('.bi').className = `bi bi-sort-${select.value.startsWith('-') ? 'up' : 'down'}`;
        } else {
            control.classList.toggle('active', select.value !== 'all');
        }
    });
}

function setupConversationList() {
    const table = conversationListTable();
    if (!table || conversationListReady.has(table)) {
        return;
    }
    conversationListReady.add(table);
    setupConversationControls(table.closest('.conversation_list'));
    setupConversationToolbar(table.closest('.conversation_list'));

    const isRelevant = (change) => change.type === 'childList' || ['unseen', 'flagged'].some((name) => {
        return (change.oldValue || '').split(/\s+/).includes(name) !== change.target.classList.contains(name);
    });
    const observer = new MutationObserver(changes => changes.some(isRelevant) && render());
    const render = () => {
        observer.disconnect();
        try {
            renderConversationToolbar(table.closest('.conversation_list'));
            renderConversationList();
        } finally {
            observer.observe(table, {childList: true, subtree: true, attributeFilter: ['class'], attributeOldValue: true});
        }
    };
    render();

    table.addEventListener('click', (event) => {
        const button = event.target.closest('[data-row-action]');
        if (button) {
            event.preventDefault();
            event.stopPropagation();
            runConversationAction(button);
        }
    }, true);

    const timer = setInterval(() => table.isConnected ? render() : clearInterval(timer), 60000);
}

$(document).on('click', '.conversation_toggle', function(event) {
    event.preventDefault();
    const path = getListPathParam();
    Hm_Ajax.request(
        [
            {'name': 'hm_ajax_hook', 'value': 'ajax_conversation_list_mode'},
            {'name': 'list_path', 'value': path},
            {'name': 'conversation_view', 'value': $(this).data('mode') === 'conversation' ? 1 : 0}
        ],
        () => {
            [`${path}_`, MSG_CACHE_PREFIX].forEach((prefix) => {
                Object.keys(sessionStorage).filter(key => key.startsWith(window.location.pathname + prefix)).forEach(key => sessionStorage.removeItem(key));
            });
            window.location.reload();
        }
    );
});
