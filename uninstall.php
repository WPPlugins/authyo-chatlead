<?php

/**
 * Uninstall script for Authyo ChatLead – Chatbot Lead Capture
 *
 * This file is executed when the plugin is uninstalled via WordPress admin.
 * It removes all plugin data including options, database tables, and uploaded files.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Perform plugin uninstallation logic.
 * Wrapped in a function to avoid global variable naming conflicts.
 */
(function () {
    global $wpdb;

    // Remove plugin options (both new and legacy for thorough cleanup)
    // Legacy options ('cla_' prefix) are checked to ensures complete cleanup of previous versions.
    $authyo_chatlead_options = array(
        'authyo_chatlead_app_id',
        'authyo_chatlead_client_id',
        'authyo_chatlead_client_secret',
        'authyo_chatlead_enable_widget',
        'authyo_chatlead_widget_title',
        'authyo_chatlead_enable_greeting',
        'authyo_chatlead_greeting_messages',
        'authyo_chatlead_enable_email',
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
        'cla_app_id',
        'cla_client_id',
        'cla_client_secret',
        'cla_enable_widget',
        'cla_widget_title',
        'cla_form_config',
        'cla_primary_color',
        'cla_widget_position',
    );

    foreach ($authyo_chatlead_options as $option) {
        delete_option($option);
    }

    // Remove database tables (both new and legacy)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}authyo_chatlead_leads");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}cla_leads");

    // Initialize the WordPress Filesystem, if it's not already.
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }

    // Remove uploaded files
    $upload_dir = wp_upload_dir();
    $directories_to_clean = array(
        $upload_dir['basedir'] . '/authyo-chatlead',
        $upload_dir['basedir'] . '/chatlead-by-authyo',
    );

    foreach ($directories_to_clean as $directory) {
        if ($wp_filesystem->exists($directory)) {
            $wp_filesystem->delete($directory, true);
        }
    }

    // Clear scheduled events (both new and legacy)
    $events = array(
        'authyo_chatlead_daily_country_refresh',
        'cla_daily_country_refresh',
    );

    foreach ($events as $event) {
        $timestamp = wp_next_scheduled($event);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $event);
        }
    }

    // Clear any transients
    delete_transient('authyo_chatlead_country_list');
    delete_transient('cla_country_list');
})();

