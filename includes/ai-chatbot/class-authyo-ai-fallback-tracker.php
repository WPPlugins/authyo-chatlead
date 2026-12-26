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
        $normalised = Authyo_AI_Utils::lower( trim( $question ) );
        if ( empty( $normalised ) ) {
            return false;
        }

        $hash = md5( $normalised );
        $now  = current_time( 'mysql' );

        // Attempt to increment an existing record first.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET hit_count = hit_count + 1, last_asked = %s, resolved = 0 WHERE question_hash = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                $now,
                $hash
            )
        );

        if ( $updated ) {
            // Return the ID of the row we just updated.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE question_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                    $hash
                )
            );
        }

        // No existing row — insert a fresh one.
        // Truncate the original question to the column limit (500 chars).
        $stored_question = mb_substr( sanitize_text_field( $question ), 0, 500 );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table of the plugin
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
     * Delete questions that nobody asked for some time. They can contain personal details.
     *
     * @param int $days Age in days.
     */
    public function delete_old( $days ) {
        global $wpdb;
        $table = $this->get_table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_asked < DATE_SUB( %s, INTERVAL %d DAY )", current_time( 'mysql' ), max( 1, (int) $days ) ) );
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

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE resolved = 0 ORDER BY hit_count DESC, id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                $limit
            ),
            ARRAY_A
        );

        return $results ? $results : array();
    }

    /**
     * Number of questions without an answer.
     *
     * @return int
     */
    public function count_unresolved() {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE resolved = 0" );
    }

    /**
     * Delete a question from the list.
     *
     * Admins call this after they have added the appropriate content to the
     * knowledge base. The text is removed, because it can hold personal data.
     *
     * @param int $id The gap record primary key.
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function delete_question( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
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

}
