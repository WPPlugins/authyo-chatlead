<?php
/**
 * Fallback Question Tracker.
 *
 * Tracks questions that triggered an AI fallback response, grouping duplicates
 * by a normalised MD5 hash so admins can identify knowledge-base gaps.
 *
 * @since      1.2.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Fallback_Tracker {

    /**
     * Get the fallback questions table name.
     *
     * @return string Prefixed table name.
     */
    public function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'authyo_ai_fallback_questions';
    }

    /**
     * Record a question that triggered a fallback response.
     *
     * The question is normalised (lowercased and trimmed) before an MD5 hash
     * is computed. If a row with the same hash already exists its hit_count is
     * incremented and last_asked is refreshed; otherwise a new row is inserted.
     *
     * @param string $question The raw question text from the visitor.
     * @return int|false The row ID of the inserted or updated record, or false
     *                   on database failure.
     */
    public function track( $question ) {
        global $wpdb;
        $table = $this->get_table_name();

        // Normalise: lowercase + trim, then hash.
        $normalised = strtolower( trim( $question ) );
        if ( empty( $normalised ) ) {
            return false;
        }

        $hash = md5( $normalised );
        $now  = current_time( 'mysql' );

        // Attempt to increment an existing record first.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET hit_count = hit_count + 1, last_asked = %s WHERE question_hash = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $now,
                $hash
            )
        );

        if ( $updated ) {
            // Return the ID of the row we just updated.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE question_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $hash
                )
            );
        }

        // No existing row — insert a fresh one.
        // Truncate the original question to the column limit (500 chars).
        $stored_question = mb_substr( sanitize_text_field( $question ), 0, 500 );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->insert(
            $table,
            array(
                'question'      => $stored_question,
                'question_hash' => $hash,
                'hit_count'     => 1,
                'last_asked'    => $now,
                'resolved'      => 0,
            ),
            array( '%s', '%s', '%d', '%s', '%d' )
        );

        return ( false !== $result ) ? $wpdb->insert_id : false;
    }

    /**
     * Retrieve a paginated list of fallback gap records.
     *
     * @param array $args {
     *     Optional query arguments.
     *
     *     @type int    $page      Page number (1-based). Default 1.
     *     @type int    $per_page  Rows per page. Default 20.
     *     @type bool   $resolved  When set, filter to resolved (true) or
     *                             unresolved (false) records. Omit to return all.
     *     @type string $order_by  Column to sort by: 'hit_count' (default) or
     *                             'last_asked'.
     * }
     * @return array Array of gap rows as associative arrays.
     */
    public function get_gaps( $args = array() ) {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        $defaults = array(
            'page'     => 1,
            'per_page' => 20,
            'resolved' => null,
            'order_by' => 'hit_count',
        );

        $args     = wp_parse_args( $args, $defaults );
        $page     = max( 1, (int) $args['page'] );
        $per_page = max( 1, (int) $args['per_page'] );
        $offset   = ( $page - 1 ) * $per_page;

        // Whitelist the ORDER BY column to prevent SQL injection.
        $allowed_order = array( 'hit_count', 'last_asked' );
        $order_col     = esc_sql( in_array( $args['order_by'], $allowed_order, true ) ? $args['order_by'] : 'hit_count' );

        list( $where, $values ) = $this->build_where_clause( $args );

        $values[] = $per_page;
        $values[] = $offset;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                "SELECT * FROM {$table}{$where} ORDER BY {$order_col} DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $values
            ),
            ARRAY_A
        );

        return $results ? $results : array();
    }

    /**
     * Get the total number of gap records matching the given filters.
     *
     * Accepts the same $args as {@see get_gaps()}.
     *
     * @param array $args Optional filter arguments.
     * @return int Total matching row count.
     */
    public function get_total_count( $args = array() ) {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        list( $where, $values ) = $this->build_where_clause( $args );

        if ( empty( $values ) ) {
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}{$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}{$where}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                $values
            )
        );
    }

    /**
     * Retrieve the top N unresolved questions ordered by hit count.
     *
     * Useful for surfacing the most impactful knowledge-base gaps.
     *
     * @param int $limit Maximum number of results to return. Default 10.
     * @return array Array of gap rows as associative arrays.
     */
    public function get_top_gaps( $limit = 10 ) {
        global $wpdb;
        $table = $this->get_table_name();

        $limit = max( 1, (int) $limit );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE resolved = 0 ORDER BY hit_count DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $limit
            ),
            ARRAY_A
        );

        return $results ? $results : array();
    }

    /**
     * Mark a fallback gap as resolved.
     *
     * Admins call this after they have added the appropriate content to the
     * knowledge base so the question will be answered correctly in future.
     *
     * @param int $id The gap record primary key.
     * @return int|false Number of rows updated, or false on failure.
     */
    public function mark_resolved( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->update(
            $table,
            array( 'resolved' => 1 ),
            array( 'id' => (int) $id ),
            array( '%d' ),
            array( '%d' )
        );
    }

    /**
     * Mark a previously-resolved gap as unresolved.
     *
     * @param int $id The gap record primary key.
     * @return int|false Number of rows updated, or false on failure.
     */
    public function mark_unresolved( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->update(
            $table,
            array( 'resolved' => 0 ),
            array( 'id' => (int) $id ),
            array( '%d' ),
            array( '%d' )
        );
    }

    /**
     * Delete a single gap record by its primary key.
     *
     * @param int $id The gap record primary key.
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function delete_gap( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
    }

    /**
     * Create the fallback questions table using dbDelta.
     *
     * Should be called on plugin activation (or upgrade).
     *
     * @return void
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'authyo_ai_fallback_questions';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            question varchar(500) NOT NULL,
            question_hash varchar(32) NOT NULL,
            hit_count int(11) DEFAULT 1,
            last_asked datetime DEFAULT CURRENT_TIMESTAMP,
            resolved tinyint(1) DEFAULT 0,
            PRIMARY KEY  (id),
            KEY question_hash (question_hash),
            KEY hit_count (hit_count),
            KEY resolved (resolved)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Build a parameterised WHERE clause from filter args.
     *
     * @param array $args Filter arguments (see {@see get_gaps()}).
     * @return array {
     *     @type string $0 WHERE clause string (empty or " WHERE ...").
     *     @type array  $1 Ordered values for $wpdb->prepare().
     * }
     */
    private function build_where_clause( $args ) {
        $conditions = array();
        $values     = array();

        if ( isset( $args['resolved'] ) && null !== $args['resolved'] && '' !== $args['resolved'] ) {
            $conditions[] = 'resolved = %d';
            $values[]     = (int) (bool) $args['resolved'];
        }

        $where = empty( $conditions ) ? '' : ' WHERE ' . implode( ' AND ', $conditions );

        return array( $where, $values );
    }
}
