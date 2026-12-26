<?php

/**
 * Uninstall script for Authyo ChatLead – Chatbot Lead Capture
 *
 * This file is executed when the plugin is uninstalled via WordPress admin.
 * It removes the options, database tables, scheduled events and uploaded files of the
 * plugin, on every site of a multisite network.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Remove everything the plugin saved on the current site.
 *
 * Names starting with "cla_" belong to the first versions of the plugin.
 */
function authyo_chatlead_uninstall_site() {
    global $wpdb;

    $options = array(
        'authyo_chatlead_app_id',
        'authyo_chatlead_client_id',
        'authyo_chatlead_client_secret',
        'authyo_chatlead_enable_widget',
        'authyo_chatlead_widget_title',
        'authyo_chatlead_enable_greeting',
        'authyo_chatlead_greeting_messages',
        'authyo_chatlead_enable_email',
        'authyo_chatlead_require_otp',
        'authyo_chatlead_otp_countries',
        'authyo_chatlead_lead_roles',
        'authyo_chatlead_prune_leads_days',
        'authyo_chatlead_use',
        'authyo_chatlead_lead_welcome',
        'authyo_chatlead_privacy_note',
        'authyo_chatlead_robot_size',
        'authyo_chatlead_email_to',
        'authyo_chatlead_email_from',
        'authyo_chatlead_email_subject',
        'authyo_chatlead_form_config',
        'authyo_chatlead_primary_color',
        'authyo_chatlead_widget_position',
        'authyo_chatlead_theme_color',
        'authyo_chatlead_position_desktop',
        'authyo_chatlead_position_mobile',
        'authyo_chatlead_robot_accent_color',
        'authyo_chatlead_robot_eye_color',
        'authyo_chatlead_bot_msg_bg',
        'authyo_chatlead_bot_msg_color',
        'authyo_chatlead_bot_mode',
        // AI Chatbot options
        'authyo_ai_chat_mode',
        'authyo_ai_provider',
        'authyo_ai_api_key',
        'authyo_ai_model',
        'authyo_ai_enable_widget',
        'authyo_ai_widget_title',
        'authyo_ai_welcome_message',
        'authyo_ai_placeholder',
        'authyo_ai_max_tokens',
        'authyo_ai_temperature',
        'authyo_ai_system_instructions',
        'authyo_ai_fallback_action',
        'authyo_ai_fallback_message',
        'authyo_ai_hide_branding',
        'authyo_ai_suggested_questions',
        'authyo_ai_cache_ttl',
        'authyo_ai_webhook_url',
        'authyo_ai_webhook_secret',
        'authyo_lead_status_migrated',
        'authyo_ai_business_hours_enabled',
        'authyo_ai_offline_message',
        'authyo_ai_business_schedule',
        'authyo_ai_url_refresh_interval',
        'authyo_ai_proactive_triggers',
        'authyo_ai_dark_mode',
        'authyo_ai_widget_position',
        'authyo_ai_prune_days',
        'authyo_ai_multilang_enabled',
        'authyo_ai_fulltext_indexed',
        'authyo_ai_wizard_completed',
        'authyo_ai_woo_auto_sync',
        'authyo_ai_woo_fields',
        'authyo_ai_form_source',
        'authyo_ai_form_id',
        'authyo_ai_form_field_config',
        'authyo_ai_show_branding',
        'authyo_ai_key_provider',
        'authyo_ai_last_error',
        'authyo_ai_chatbot_db_version',
        'authyo_ai_usage_schema_version',
        'authyo_ai_fallback_hash_unique',
        'authyo_chatlead_schema',
        'authyo_chatlead_schema_try',
        'authyo_ai_webhook_problem',
        'authyo_chatlead_db_version',
        // Legacy options
        'cla_app_id',
        'cla_client_id',
        'cla_client_secret',
        'cla_enable_widget',
        'cla_widget_title',
        'cla_form_config',
        'cla_primary_color',
        'cla_widget_position',
    );
    foreach ( $options as $option ) {
        delete_option( $option );
    }

    delete_metadata( 'user', 0, 'authyo_leads_per_page', '', true );

    $tables = array(
        'authyo_chatlead_leads',
        'authyo_ai_knowledge_base',
        'authyo_ai_conversations',
        'authyo_ai_fallback_questions',
        'authyo_ai_response_cache',
        'authyo_ai_parameters',
        'authyo_ai_usage_log',
        'cla_leads',
    );
    foreach ( $tables as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
    }

    foreach ( array( 'authyo_ai_daily_prune', 'authyo_chatlead_daily_country_refresh', 'cla_daily_country_refresh' ) as $event ) {
        wp_clear_scheduled_hook( $event );
    }
    wp_unschedule_hook( 'authyo_ai_webhook_send' );

    // Short-lived entries: limits, verified contacts, the old country list
    foreach ( array( 'authyo_rl_', 'authyo_verified_', 'authyo_lead_', 'authyo_ai_', 'authyo_chatlead_', 'cla_country_list' ) as $prefix ) {
        foreach ( array( '_transient_', '_transient_timeout_' ) as $kind ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no function to delete by prefix
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $prefix ) . '%' ) );
        }
    }

    // Files of older versions
    global $wp_filesystem;
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if ( WP_Filesystem() ) {
        $upload_dir = wp_upload_dir( null, false );
        foreach ( array( 'authyo-chatlead', 'chatlead-by-authyo' ) as $folder ) {
            $folder = $upload_dir['basedir'] . '/' . $folder;
            if ( $wp_filesystem->exists( $folder ) ) {
                $wp_filesystem->delete( $folder, true );
            }
        }
    }
}

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $authyo_chatlead_site ) {
        switch_to_blog( $authyo_chatlead_site );
        authyo_chatlead_uninstall_site();
        restore_current_blog();
    }
} else {
    authyo_chatlead_uninstall_site();
}
