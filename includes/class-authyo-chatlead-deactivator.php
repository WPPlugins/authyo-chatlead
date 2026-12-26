<?php

/**
 * Fired during plugin deactivation
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Authyo_ChatLead_Deactivator {

    /**
     * Stop the scheduled tasks. Settings and leads are kept.
     *
     * @param bool $network_wide Whether the plugin is turned off for a whole network.
     */
    public static function deactivate( $network_wide = false ) {
        if ( ! is_multisite() || ! $network_wide ) {
            self::clear_events();
            return;
        }
        foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
            switch_to_blog( $site_id );
            self::clear_events();
            restore_current_blog();
        }
    }

    private static function clear_events() {
        foreach ( array( 'authyo_ai_daily_prune', 'authyo_chatlead_daily_country_refresh', 'cla_daily_country_refresh' ) as $event ) {
            wp_clear_scheduled_hook( $event );
        }
        wp_unschedule_hook( 'authyo_ai_webhook_send' ); // One event for each lead
    }
}
