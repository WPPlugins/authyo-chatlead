<?php
/**
 * Auto-Prune Module - automatically deletes old chats and leads.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Auto_Prune {

    public function init( $loader ) {
        // Setting registration is handled by Authyo_AI_Settings::register_settings()
        // to avoid duplicate register_setting() calls.
        $loader->add_action( 'authyo_ai_daily_prune', $this, 'run_prune' );

        // Schedule cron if not already scheduled
        if ( ! wp_next_scheduled( 'authyo_ai_daily_prune' ) ) {
            wp_schedule_event( time(), 'daily', 'authyo_ai_daily_prune' );
        }
    }

    /**
     * Run the prune job.
     */
    public function run_prune() {
        // Saved answers that are too old to be used again
        ( new Authyo_AI_Response_Cache() )->clear_expired();

        $lead_days = (int) get_option( 'authyo_chatlead_prune_leads_days', 0 );
        if ( $lead_days > 0 ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}authyo_chatlead_leads WHERE created_at < DATE_SUB( %s, INTERVAL %d DAY )", current_time( 'mysql' ), $lead_days ) );
        }

        $days = (int) get_option( 'authyo_ai_prune_days', 0 );
        if ( $days <= 0 ) {
            return; // Pruning disabled
        }

        // Prune old conversations
        if ( class_exists( 'Authyo_AI_Conversation_Log' ) ) {
            $log = new Authyo_AI_Conversation_Log();
            $log->delete_old( $days );
        }
        ( new Authyo_AI_Fallback_Tracker() )->delete_old( $days );
        Authyo_Module_Usage_Tracker::delete_old( $days );
    }

    /**
     * Clear scheduled cron on deactivation.
     */
    public static function deactivate() {
        $timestamp = wp_next_scheduled( 'authyo_ai_daily_prune' );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, 'authyo_ai_daily_prune' );
        }
    }
}
