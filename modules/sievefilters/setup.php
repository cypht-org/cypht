<?php

if (!defined('DEBUG_MODE')) { die(); }

handler_source('sievefilters');
output_source('sievefilters');

add_module_to_all_pages('handler', 'sieve_filters_enabled', true, 'sievefilters', 'load_imap_servers_from_config', 'after');
setup_base_page('sieve_filters', 'core');
setup_base_page('block_list', 'core');

// addons and hooks in other modules
add_handler('ajax_imap_message_content', 'sieve_filters_enabled_message_content', true, 'sievefilters', 'imap_message_content', 'after');
add_handler('ajax_hm_folders', 'sieve_filters_enabled', true, 'core', 'load_user_data', 'after');
add_handler('ajax_imap_folders_rename', 'sieve_remame_folder', true, 'imap_folders', 'process_folder_rename', 'after');
add_handler('ajax_imap_folders_delete', 'sieve_can_delete_folder', true, 'sievefilters', 'process_folder_delete', 'before');
add_handler('ajax_imap_status', 'sieve_status', true, 'sievefilters', 'imap_status', 'before');
add_handler('ajax_imap_debug', 'sieve_connect', true, 'imap', 'imap_connect', 'after');

// sieve filter
add_handler('message_list', 'load_mailbox_name', true, 'sievefilters', 'load_user_data', 'after');
add_handler('message_list', 'load_automatic_actions', true, 'sievefilters', 'load_mailbox_name', 'after');
add_handler('message_list', 'load_custom_actions', true, 'sievefilters', 'load_mailbox_name', 'after');

/* message-page custom actions — a standalone endpoint, deliberately NOT part of
 * ajax_imap_message_content. That response is cached client-side per message to
 * avoid refetching message content, but the account's custom actions list can
 * change independently of any given message, so it's fetched fresh every time
 * instead of being frozen inside a cached message snapshot. */
setup_base_ajax_page('ajax_message_custom_actions', 'core');
add_handler('ajax_message_custom_actions', 'load_message_custom_actions_context', true, 'sievefilters');
add_handler('ajax_message_custom_actions', 'load_custom_actions', true, 'sievefilters', 'load_message_custom_actions_context', 'after');
add_output('ajax_message_custom_actions', 'message_page_custom_actions', true, 'sievefilters');

/* sieve extensions of an account, requested when its custom actions dropdown opens */
setup_base_ajax_page('ajax_sieve_extensions', 'core');
add_handler('ajax_sieve_extensions', 'load_sieve_extensions', true, 'sievefilters');
add_output('ajax_sieve_extensions', 'sieve_extensions', true, 'sievefilters');

/* imap accounts offered as copy/move targets in custom actions */
setup_base_ajax_page('ajax_sieve_get_accounts', 'core');
add_handler('ajax_sieve_get_accounts', 'load_sieve_accounts', true, 'sievefilters');
add_output('ajax_sieve_get_accounts', 'sieve_accounts', true, 'sievefilters');


/* custom actions */
setup_base_ajax_page('ajax_save_custom_action', 'core');
add_handler('ajax_save_custom_action', 'save_custom_action', true, 'sievefilters');
add_output('ajax_save_custom_action', 'save_custom_action', true, 'sievefilters');

/**
 * load custom action by id
 */

setup_base_ajax_page('ajax_load_custom_action_by_id', 'core');
add_handler('ajax_load_custom_action_by_id', 'load_custom_action_by_id', true, 'sievefilters');
add_handler('ajax_load_custom_action_by_id', 'load_custom_action_by_id', true, 'message_list');

setup_base_ajax_page('ajax_apply_custom_action', 'core');
add_handler('ajax_apply_custom_action', 'load_imap_servers_from_config', true, 'imap');
add_handler('ajax_apply_custom_action', 'imap_oauth2_token_check', true, 'imap');
add_handler('ajax_apply_custom_action', 'load_smtp_servers_from_config', true, 'smtp');
add_handler('ajax_apply_custom_action', 'apply_custom_action', true, 'sievefilters');
add_output('ajax_apply_custom_action', 'apply_custom_action', true, 'sievefilters');

setup_base_ajax_page('ajax_delete_custom_action', 'core');
add_handler('ajax_delete_custom_action', 'delete_custom_action', true, 'sievefilters');
add_output('ajax_delete_custom_action', 'delete_custom_action', true, 'sievefilters');

add_output('sieve_filters', 'sievefilters_modal_content_start', true, 'sievefilters', 'version_upgrade_checker', 'after');
add_output('message_list', 'sievefilters_modal_content_start', true, 'sievefilters', 'message_list_end', 'after');
add_output('message_list', 'custom_action_modal_content', true, 'sievefilters', 'sievefilters_modal_content_start', 'after');
add_output('sieve_filters', 'custom_action_modal_content', true, 'sievefilters', 'sievefilters_modal_content_start', 'after');
add_output('message_list', 'message_list_automatic_actions', true, 'sievefilters', 'imap_custom_controls', 'after');
add_output('message_list', 'message_list_custom_actions', true, 'sievefilters', 'imap_custom_controls', 'after');
add_output('sieve_filters', 'sievefilters_title_start', true, 'sievefilters', 'content_section_start', 'after');
add_output('ajax_hm_folders', 'sievefilters_settings_link', true, 'sievefilters', 'settings_menu_end', 'before');
add_output('message', 'sievefilters_modal_content_start', true, 'sievefilters', 'content_section_start', 'after');
add_output('message', 'sievefilters_settings_link', true, 'sievefilters', 'settings_menu_end', 'before');
add_output('message', 'custom_action_modal_content', true, 'sievefilters', 'content_section_start', 'after');
add_output('ajax_imap_message_content', 'new_sieve_filter_for_message_like_this', true, 'sievefilters', 'filter_message_headers', 'after');


setup_base_ajax_page('ajax_account_sieve_filters', 'core');
add_handler('ajax_account_sieve_filters', 'settings_load_imap', true, 'sievefilters', 'load_user_data', 'after');
add_handler('ajax_account_sieve_filters', 'load_account_sieve_filters', true, 'sievefilters', 'settings_load_imap', 'after');
add_handler('ajax_account_sieve_filters', 'load_account_custom_actions', true, 'sievefilters', 'load_account_sieve_filters', 'after');
add_handler('ajax_account_sieve_filters', 'sieve_filters_enabled', true, 'sievefilters', 'load_account_custom_actions', 'after');
add_output('ajax_account_sieve_filters', 'account_sieve_filters', true, 'sievefilters');
add_output('ajax_account_sieve_filters', 'check_filter_status', true, 'sievefilters');

// block list
add_output('block_list', 'blocklist_settings_start', true, 'sievefilters', 'version_upgrade_checker', 'after');
setup_base_ajax_page('ajax_block_account_sieve_filters', 'core');
add_handler('ajax_block_account_sieve_filters', 'settings_load_imap', true, 'sievefilters', 'load_user_data', 'after');
add_handler('ajax_block_account_sieve_filters', 'load_behaviour', true, 'sievefilters', 'settings_load_imap', 'after');
add_handler('ajax_block_account_sieve_filters', 'load_account_sieve_filters', true, 'sievefilters', 'load_behaviour', 'after');
add_handler('ajax_block_account_sieve_filters', 'sieve_filters_enabled', true, 'sievefilters', 'load_account_sieve_filters', 'after');
add_output('ajax_block_account_sieve_filters', 'blocklist_settings_accounts', true, 'sievefilters');
add_output('ajax_block_account_sieve_filters', 'check_filter_status', true, 'sievefilters');

/* save filter */
setup_base_ajax_page('ajax_sieve_save_filter', 'core');
add_handler('ajax_sieve_save_filter', 'settings_load_imap',  true);
add_handler('ajax_sieve_save_filter', 'sieve_save_filter',  true);
add_output('ajax_sieve_save_filter', 'sieve_save_filter_output',  true);

/* edit filter */
setup_base_ajax_page('ajax_sieve_edit_filter', 'core');
add_handler('ajax_sieve_edit_filter', 'settings_load_imap',  true);
add_handler('ajax_sieve_edit_filter', 'sieve_edit_filter',  true);
add_output('ajax_sieve_edit_filter', 'sieve_edit_filter_output',  true);

/* delete filter */
setup_base_ajax_page('ajax_sieve_delete_filter', 'core');
add_handler('ajax_sieve_delete_filter', 'settings_load_imap',  true);
add_handler('ajax_sieve_delete_filter', 'sieve_delete_filter',  true);
add_output('ajax_sieve_delete_filter', 'sieve_delete_output',  true);

/* save script */
setup_base_ajax_page('ajax_sieve_save_script', 'core');
add_handler('ajax_sieve_save_script', 'settings_load_imap',  true);
add_handler('ajax_sieve_save_script', 'sieve_save_script',  true);
add_output('ajax_sieve_save_script', 'sieve_save_script_output',  true);

/* edit script */
setup_base_ajax_page('ajax_sieve_edit_script', 'core');
add_handler('ajax_sieve_edit_script', 'settings_load_imap',  true);
add_handler('ajax_sieve_edit_script', 'sieve_edit_script',  true);
add_output('ajax_sieve_edit_script', 'sieve_edit_script_output',  true);

/* delete script */
setup_base_ajax_page('ajax_sieve_delete_script', 'core');
add_handler('ajax_sieve_delete_script', 'settings_load_imap',  true);
add_handler('ajax_sieve_delete_script', 'sieve_delete_script',  true);
add_output('ajax_sieve_delete_script', 'sieve_delete_output',  true);

/* block/unblock script */
setup_base_ajax_page('ajax_sieve_block_unblock', 'core');
add_handler('ajax_sieve_block_unblock', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_block_unblock', 'load_smtp_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_block_unblock', 'sieve_block_unblock_script',  true);
add_output('ajax_sieve_block_unblock', 'sieve_block_unblock_output',  true);

/* unblock script */
setup_base_ajax_page('ajax_sieve_unblock_sender', 'core');
add_handler('ajax_sieve_unblock_sender', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_unblock_sender', 'load_smtp_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_unblock_sender', 'sieve_unblock_sender',  true);
add_output('ajax_sieve_unblock_sender', 'sieve_block_unblock_output',  true);

/* liste of sieve blocked */
setup_base_ajax_page('ajax_list_block_sieve', 'core');
add_handler('ajax_list_block_sieve', 'list_block_sieve_script',  true);
add_output('ajax_list_block_sieve', 'list_block_sieve_output',  true);

/* get mailboxes script */
setup_base_ajax_page('ajax_sieve_get_mailboxes', 'core');
add_handler('ajax_sieve_get_mailboxes', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_get_mailboxes', 'settings_load_imap',  true);
add_handler('ajax_sieve_get_mailboxes', 'sieve_get_mailboxes_script',  true);
add_output('ajax_sieve_get_mailboxes', 'sieve_get_mailboxes_output',  true);

/* get mailboxes script */
setup_base_ajax_page('ajax_sieve_block_domain', 'core');
add_handler('ajax_sieve_block_domain', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_block_domain', 'settings_load_imap',  true);
add_handler('ajax_sieve_block_domain', 'sieve_block_domain_script',  true);
add_output('ajax_sieve_block_domain', 'sieve_block_domain_output',  true);

/* change blocking default behaviour */
setup_base_ajax_page('ajax_sieve_block_change_behaviour', 'core');
add_handler('ajax_sieve_block_change_behaviour', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_block_change_behaviour', 'settings_load_imap',  true);
add_handler('ajax_sieve_block_change_behaviour', 'sieve_block_change_behaviour_script',  true);
add_output('ajax_sieve_block_change_behaviour', 'sieve_block_change_behaviour_output',  true);

add_handler('settings', 'process_enable_sieve_filter_setting', true, 'sievefilters', 'save_user_settings', 'before');
add_output('settings', 'enable_sieve_filter_setting', true, 'sievefilters', 'start_general_settings', 'after');

add_handler('home', 'check_sieve_configuration', true, 'nux','load_imap_servers_from_config', 'after');
add_output('home', 'display_sieve_misconfig_alert', true, 'nux', 'start_welcome_dialog', 'after');

/**
 * toggle fliter
 */
setup_base_ajax_page('ajax_sieve_toggle_script_state', 'core');
add_handler('ajax_sieve_toggle_script_state', 'load_imap_servers_from_config', true, 'imap', 'load_user_data', 'after');
add_handler('ajax_sieve_toggle_script_state', 'settings_load_imap', true);
add_handler('ajax_sieve_toggle_script_state', 'sieve_toggle_script_state', true);

return array(
    'allowed_pages' => array(
        'block_list',
        'sieve_filters',
        'ajax_sieve_save_script',
        'ajax_sieve_edit_script',
        'ajax_sieve_delete_script',
        'ajax_sieve_save_filter',
        'ajax_sieve_edit_filter',
        'ajax_sieve_delete_filter',
        'ajax_sieve_block_unblock',
        'ajax_sieve_unblock_sender',
        'ajax_sieve_get_mailboxes',
        'ajax_sieve_block_domain',
        'ajax_sieve_block_change_behaviour',
        'ajax_sieve_toggle_script_state',
        'ajax_list_block_sieve',
        'message_list',
        'message',
        'ajax_account_sieve_filters',
        'ajax_block_account_sieve_filters',
        'ajax_imap_message_content',
        'ajax_message_custom_actions',
        'ajax_sieve_extensions',
        'ajax_sieve_get_accounts',
        'ajax_save_custom_action',
        'ajax_apply_custom_action',
        'ajax_load_custom_action_by_id',
        'ajax_delete_custom_action',
    ),
    'allowed_output' => array(
        'imap_server_ids' => array(FILTER_UNSAFE_RAW, false),
        'script_removed' => array(FILTER_UNSAFE_RAW, false),
        'script' => array(FILTER_UNSAFE_RAW, false),
        'conditions' => array(FILTER_UNSAFE_RAW, false),
        'actions' => array(FILTER_UNSAFE_RAW, false),
        'test_type' => array(FILTER_UNSAFE_RAW, false),
        'mailboxes' => array(FILTER_UNSAFE_RAW, false),
        'messages' => array(FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY, false),
        'sieve_detail_display' => array(FILTER_UNSAFE_RAW, false),
        'imap_extensions_display' => array(FILTER_UNSAFE_RAW, false),
        'script_details' => array(FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY),
        'ajax_list_block_sieve' => array(FILTER_UNSAFE_RAW, false),
        'mailbox' => array(FILTER_UNSAFE_RAW, false),
        'reload_page' => array(FILTER_VALIDATE_BOOL, false),
        'new_filter' => array(FILTER_UNSAFE_RAW, false),
        'message_custom_actions' => array(FILTER_UNSAFE_RAW, false),
        'sieve_extensions' => array(FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY),
        'imap_accounts_list' => array(FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY),
        'mailbox_name' => array(FILTER_UNSAFE_RAW, false),
        'custom_action_saved' => array(FILTER_VALIDATE_BOOL, false),
        'custom_action_id' => array(FILTER_UNSAFE_RAW, false),
        'custom_action_error' => array(FILTER_UNSAFE_RAW, false),
        'apply_success' => array(FILTER_VALIDATE_BOOL, false),
        'apply_count' => array(FILTER_VALIDATE_INT, false),
        'custom_action' => array(FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY, false),
        'new_script_name' => array(FILTER_UNSAFE_RAW, false),
    ),
    'allowed_get' => array(),
    'allowed_post' => array(
        'script_state' => FILTER_UNSAFE_RAW,
        'imap_account' => FILTER_UNSAFE_RAW,
        'sieve_script_name' => FILTER_UNSAFE_RAW,
        'sieve_script_priority' => FILTER_VALIDATE_INT,
        'sieve_filter_name' => FILTER_UNSAFE_RAW,
        'sieve_filter_priority' => FILTER_VALIDATE_INT,
        'script' => FILTER_UNSAFE_RAW,
        'current_editing_script' => FILTER_UNSAFE_RAW,
        'is_editing_script' => FILTER_UNSAFE_RAW,
        'current_editing_filter_name' => FILTER_UNSAFE_RAW,
        'is_editing_filter' => FILTER_UNSAFE_RAW,
        'conditions_json' => FILTER_UNSAFE_RAW,
        'actions_json' => FILTER_UNSAFE_RAW,
        'filter_test_type' => FILTER_UNSAFE_RAW,
        'filter_source' => FILTER_UNSAFE_RAW,
        'imap_msg_uid' => FILTER_VALIDATE_INT,
        'imap_server_id' => FILTER_UNSAFE_RAW,
        'folder' => FILTER_UNSAFE_RAW,
        'new_folder' => FILTER_UNSAFE_RAW,
        'sender' => FILTER_UNSAFE_RAW,
        'selected_behaviour' => FILTER_UNSAFE_RAW,
        'enable_sieve_filter' => FILTER_VALIDATE_INT,
        'scope' => FILTER_UNSAFE_RAW,
        'block_action' => FILTER_UNSAFE_RAW,
        'reject_message' => FILTER_UNSAFE_RAW,
        'change_behavior' => FILTER_VALIDATE_BOOL,
        'gen_script' => FILTER_VALIDATE_BOOL,
        'is_screened' => FILTER_VALIDATE_BOOL,
        'custom_action_name' => FILTER_UNSAFE_RAW,
        'uids' => FILTER_UNSAFE_RAW,
        'action_id' => FILTER_UNSAFE_RAW,
        'custom_action_id' => FILTER_UNSAFE_RAW
    )
);
