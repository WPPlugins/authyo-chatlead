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

class Authyo_ChatLead_Deactivator
{

    /**
     * Short Description. (use period)
     *
     * Long Description.
     *
     * @since    1.0.0
     */
    public static function deactivate()
    {
        // Clear scheduled hooks if any
        $timestamp = wp_next_scheduled('authyo_chatlead_daily_country_refresh');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'authyo_chatlead_daily_country_refresh');
        }
    }

}
