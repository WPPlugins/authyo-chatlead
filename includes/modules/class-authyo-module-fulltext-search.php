<?php
/**
 * FULLTEXT Search Module - adds MySQL FULLTEXT index for faster KB search.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Fulltext_Search {

    public function init( $loader ) {
        $loader->add_action( 'admin_init', $this, 'maybe_add_fulltext_index' );
    }

    /**
     * Add FULLTEXT index to KB content column if not already present.
     * Only runs once (stores flag in options).
     */
    public function maybe_add_fulltext_index() {
        if ( get_option( 'authyo_ai_fulltext_indexed', false ) ) {
            return; // Already indexed
        }

        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'authyo_ai_knowledge_base' );

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            return; // Table doesn't exist yet
        }

        // Check if FULLTEXT index already exists
        $indexes = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Index_type = 'FULLTEXT'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
        if ( ! empty( $indexes ) ) {
            update_option( 'authyo_ai_fulltext_indexed', true );
            return;
        }

        // Check MySQL/MariaDB version supports FULLTEXT on InnoDB
        $version = $wpdb->db_version();
        if ( version_compare( $version, '5.6', '<' ) ) {
            return; // InnoDB FULLTEXT requires MySQL 5.6+
        }

        // Add the FULLTEXT index
        $result = $wpdb->query( "ALTER TABLE {$table} ADD FULLTEXT INDEX ft_content (content)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix

        if ( $result !== false ) {
            update_option( 'authyo_ai_fulltext_indexed', true );
        }
    }

    /**
     * Check if FULLTEXT search is available.
     *
     * @return bool
     */
    public static function is_available() {
        return (bool) get_option( 'authyo_ai_fulltext_indexed', false );
    }
}
