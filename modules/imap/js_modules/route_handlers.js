function applyImapMessageListPageHandlers(routeParams) {
    const setupPageResult = setup_imap_folder_page(routeParams.list_path, routeParams.list_page);

    imap_setup_tags();

    processNextActionDate();

    setupScreening();

    if (window.inlineMessageMessageListAndSearchPageHandler) inlineMessageMessageListAndSearchPageHandler(routeParams);
    if (window.wpMessageListPageHandler) wpMessageListPageHandler(routeParams);

    return async function() {
        const cleanupFunction = await setupPageResult;
        if (cleanupFunction) {
            cleanupFunction();
        }
    }
}

function applyImapMessageContentPageHandlers(routeParams) {
    imap_setup_message_view_page(routeParams.uid, null, routeParams.list_path, routeParams.list_parent, () => {
        imap_setup_tags();
        window.dispatchEvent(new CustomEvent('message-loaded'));
    });

    const listPath = routeParams.list_parent || routeParams.list_path;
    const messages = new Hm_MessagesStore(listPath, routeParams.list_page, `${routeParams.keyword}_${routeParams.filter}`, getParam('sort'));
    messages.load(false);
    const rowId = Hm_MessagesStore.getRowId(routeParams.list_path, routeParams.uid);
    const next = messages.getNextRowForMessage(rowId);
    const prev = messages.getPreviousRowForMessage(rowId);
    if (next) {
        const nextHref = $(next['0']).find(".subject a").prop('href');
        const nextListPath = new URLSearchParams(nextHref.split('?')[1]).get('list_path');
        const nextMessageUid = $(next['0']).data('uid');
        preFetchMessageContent(false, nextMessageUid, nextListPath);
    }
    if (prev) {
        const prevHref = $(prev['0']).find(".subject a").prop('href');
        const prevListPath = new URLSearchParams(prevHref.split('?')[1]).get('list_path');
        const prevMessageUid = $(prev['0']).data('uid');
        preFetchMessageContent(false, prevMessageUid, prevListPath);
    }

    if (window.pgpMessageContentPageHandler) pgpMessageContentPageHandler();
    if (window.wpMessageContentPageHandler) wpMessageContentPageHandler(routeParams);
}