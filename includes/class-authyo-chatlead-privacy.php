<?php
/**
 * GDPR Privacy Support for Authyo ChatLead.
 *
 * Registers personal data exporters and erasers with WordPress privacy tools.
 *
 * @since      1.0.6
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_ChatLead_Privacy {

    /**
     * Initialize privacy hooks.
     */
    public function init() {
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
    }

    /**
     * Register the personal data exporter.
     *
     * @param array $exporters Registered exporters.
     * @return array
     */
    public function register_exporter( $exporters ) {
        $exporters['authyo-chatlead-leads'] = array(
            'exporter_friendly_name' => __( 'Authyo ChatLead Leads', 'authyo-chatlead' ),
            'callback'               => array( $this, 'export_leads' ),
        );
        $exporters['authyo-chatlead-conversations'] = array(
            'exporter_friendly_name' => __( 'Authyo ChatLead Conversations', 'authyo-chatlead' ),
            'callback'               => array( $this, 'export_conversations' ),
        );
        return $exporters;
    }

    /**
     * Register the personal data eraser.
     *
     * @param array $erasers Registered erasers.
     * @return array
     */
    public function register_eraser( $erasers ) {
        $erasers['authyo-chatlead-leads'] = array(
            'eraser_friendly_name' => __( 'Authyo ChatLead Leads', 'authyo-chatlead' ),
            'callback'             => array( $this, 'erase_leads' ),
        );
        $erasers['authyo-chatlead-conversations'] = array(
            'eraser_friendly_name' => __( 'Authyo ChatLead Conversations', 'authyo-chatlead' ),
            'callback'             => array( $this, 'erase_conversations' ),
        );
        return $erasers;
    }

    /**
     * Export leads data for a given email address.
     *
     * @param string $email_address The email to export data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function export_leads( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        $per_page = 50;
        $offset = ( $page - 1 ) * $per_page;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $leads = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE email = %s LIMIT %d OFFSET %d",
            $email_address,
            $per_page,
            $offset
        ), ARRAY_A );

        $export_items = array();
        foreach ( $leads as $lead ) {
            $data = array(
                array( 'name' => __( 'Name', 'authyo-chatlead' ), 'value' => $lead['name'] ),
                array( 'name' => __( 'Email', 'authyo-chatlead' ), 'value' => $lead['email'] ),
                array( 'name' => __( 'Phone', 'authyo-chatlead' ), 'value' => $lead['phone'] ),
                array( 'name' => __( 'Country', 'authyo-chatlead' ), 'value' => $lead['country_name'] ),
                array( 'name' => __( 'Message', 'authyo-chatlead' ), 'value' => $lead['message'] ),
                array( 'name' => __( 'Date', 'authyo-chatlead' ), 'value' => $lead['created_at'] ),
            );

            $export_items[] = array(
                'group_id'          => 'authyo-chatlead-leads',
                'group_label'       => __( 'Chat Lead Submissions', 'authyo-chatlead' ),
                'group_description' => __( 'Lead data captured via the Authyo ChatLead plugin.', 'authyo-chatlead' ),
                'item_id'           => 'lead-' . $lead['id'],
                'data'              => $data,
            );
        }

        return array(
            'data' => $export_items,
            'done' => count( $leads ) < $per_page,
        );
    }

    /**
     * Export conversation data for a given email address.
     *
     * @param string $email_address The email to export data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function export_conversations( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_ai_conversations';

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $table_exists ) {
            return array( 'data' => array(), 'done' => true );
        }

        $per_page = 50;
        $offset = ( $page - 1 ) * $per_page;

        // Search for email in messages JSON
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $convos = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE messages LIKE %s LIMIT %d OFFSET %d",
            '%' . $wpdb->esc_like( $email_address ) . '%',
            $per_page,
            $offset
        ), ARRAY_A );

        $export_items = array();
        foreach ( $convos as $convo ) {
            $data = array(
                array( 'name' => __( 'Session ID', 'authyo-chatlead' ), 'value' => $convo['session_id'] ),
                array( 'name' => __( 'Messages', 'authyo-chatlead' ), 'value' => $convo['messages'] ),
                array( 'name' => __( 'Page', 'authyo-chatlead' ), 'value' => $convo['visitor_page'] ),
                array( 'name' => __( 'Date', 'authyo-chatlead' ), 'value' => $convo['created_at'] ),
            );

            $export_items[] = array(
                'group_id'          => 'authyo-chatlead-conversations',
                'group_label'       => __( 'Chat Conversations', 'authyo-chatlead' ),
                'group_description' => __( 'AI chat conversation logs from the Authyo ChatLead plugin.', 'authyo-chatlead' ),
                'item_id'           => 'convo-' . $convo['id'],
                'data'              => $data,
            );
        }

        return array(
            'data' => $export_items,
            'done' => count( $convos ) < $per_page,
        );
    }

    /**
     * Erase leads data for a given email address.
     *
     * @param string $email_address The email to erase data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function erase_leads( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $deleted = $wpdb->delete( $table, array( 'email' => $email_address ), array( '%s' ) );

        return array(
            'items_removed'  => $deleted ? $deleted : 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }

    /**
     * Erase conversation data for a given email address.
     *
     * @param string $email_address The email to erase data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function erase_conversations( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_ai_conversations';

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $table_exists ) {
            return array( 'items_removed' => 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$table} WHERE messages LIKE %s",
            '%' . $wpdb->esc_like( $email_address ) . '%'
        ) );

        return array(
            'items_removed'  => $deleted ? $deleted : 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }
}
