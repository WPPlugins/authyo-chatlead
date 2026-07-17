<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AI Response Cache.
 *
 * Caches AI-generated responses keyed by a hash of the normalized question
 * plus the sorted chunk IDs used. Saves API tokens when the same question
 * is repeated with the same knowledge-base context.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */
class Authyo_AI_Response_Cache {

    /**
     * Transient key used to track total cache lookups for hit-rate calculation.
     */
    const LOOKUP_TRANSIENT = 'authyo_ai_cache_total_lookups';

    /**
     * Returns the fully-qualified cache table name.
     *
     * @return string
     */
    public function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'authyo_ai_response_cache';
    }

    /**
     * Build a deterministic cache key from the question and chunk IDs.
     *
     * The question is lower-cased and whitespace-normalised before hashing so
     * that minor punctuation/spacing differences hit the same cache entry.
     *
     * @param string $question        The user's question.
     * @param array  $chunk_ids_array Chunk IDs used to build the AI context.
     * @return string 64-character hex SHA-256 hash.
     */
    private function build_cache_key( $question, array $chunk_ids_array ) {
        $normalized = strtolower( preg_replace( '/\s+/', ' ', trim( $question ) ) );
        sort( $chunk_ids_array );
        $raw = $normalized . '|' . implode( ',', $chunk_ids_array );
        return hash( 'sha256', $raw );
    }

    /**
     * Retrieve a cached response.
     *
     * Increments the hit counter on a cache hit and the total-lookups transient
     * on every call so that hit-rate statistics remain accurate.
     *
     * @param string $question        The user's question.
     * @param array  $chunk_ids_array Chunk IDs used for this query.
     * @return string|null Cached response string, or null on miss/expiry.
     */
    public function get( $question, array $chunk_ids_array ) {
        global $wpdb;

        // Track every lookup for hit-rate stats.
        $lookups = (int) get_transient( self::LOOKUP_TRANSIENT );
        set_transient( self::LOOKUP_TRANSIENT, $lookups + 1, DAY_IN_SECONDS * 30 );

        $cache_key  = $this->build_cache_key( $question, $chunk_ids_array );
        $table_name = esc_sql( $this->get_table_name() );
        $now        = current_time( 'mysql' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, response FROM {$table_name} WHERE cache_key = %s AND expires_at > %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $cache_key,
                $now
            )
        );

        if ( null === $row ) {
            return null;
        }

        // Increment hit count asynchronously (best-effort; ignore errors).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table_name} SET hit_count = hit_count + 1 WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $row->id
            )
        );

        return $row->response;
    }

    /**
     * Store an AI response in the cache.
     *
     * Uses INSERT … ON DUPLICATE KEY UPDATE so concurrent writes do not cause
     * errors; a duplicate cache_key simply refreshes the stored response and
     * extends the expiry.
     *
     * @param string $question        The user's question.
     * @param array  $chunk_ids_array Chunk IDs used for this query.
     * @param string $response        The AI-generated response to cache.
     * @param int    $ttl_hours       Optional override for time-to-live in hours.
     *                                Falls back to the `authyo_ai_cache_ttl` option
     *                                or a hard-coded default of 12 hours.
     * @return bool True on success, false on failure.
     */
    public function set( $question, array $chunk_ids_array, $response, $ttl_hours = 0 ) {
        global $wpdb;

        if ( $ttl_hours <= 0 ) {
            $ttl_hours = (int) get_option( 'authyo_ai_cache_ttl', 12 );
            if ( $ttl_hours <= 0 ) {
                $ttl_hours = 12;
            }
        }

        $cache_key  = $this->build_cache_key( $question, $chunk_ids_array );
        $table_name = esc_sql( $this->get_table_name() );
        $now        = current_time( 'mysql' );
        $expires_at = gmdate( 'Y-m-d H:i:s', strtotime( $now ) + ( $ttl_hours * HOUR_IN_SECONDS ) );

        sort( $chunk_ids_array );
        $chunk_ids_str = implode( ',', $chunk_ids_array );

        // Truncate the stored question to the column size (500 chars).
        $stored_question = mb_substr( $question, 0, 500 );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $result = $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table_name}
                    (cache_key, question, response, chunk_ids, hit_count, created_at, expires_at)
                VALUES
                    (%s, %s, %s, %s, 1, %s, %s)
                ON DUPLICATE KEY UPDATE
                    question   = VALUES(question),
                    response   = VALUES(response),
                    chunk_ids  = VALUES(chunk_ids),
                    hit_count  = 1,
                    created_at = VALUES(created_at),
                    expires_at = VALUES(expires_at)",
                $cache_key,
                $stored_question,
                $response,
                $chunk_ids_str,
                $now,
                $expires_at
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return false !== $result;
    }

    /**
     * Delete all cache entries.
     *
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function clear() {
        global $wpdb;
        $table_name = $this->get_table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        return $wpdb->query( "TRUNCATE TABLE {$table_name}" );
    }

    /**
     * Delete only entries that have passed their expiry time.
     *
     * Safe to call from a scheduled event.
     *
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function clear_expired() {
        global $wpdb;
        $table_name = esc_sql( $this->get_table_name() );
        $now        = current_time( 'mysql' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        return $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table_name} WHERE expires_at < %s",
                $now
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Return aggregate cache statistics.
     *
     * @return array {
     *     @type int   $total_cached   Number of non-expired entries.
     *     @type int   $total_hits     Sum of hit_count across all entries.
     *     @type float $cache_hit_rate Percentage of lookups that were cache hits
     *                                 (0–100), based on the transient lookup counter.
     * }
     */
    public function get_stats() {
        global $wpdb;
        $table_name = esc_sql( $this->get_table_name() );
        $now        = current_time( 'mysql' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(*) AS total_cached, COALESCE(SUM(hit_count), 0) AS total_hits
                 FROM {$table_name}
                 WHERE expires_at > %s",
                $now
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $total_cached = $row ? (int) $row->total_cached : 0;
        $total_hits   = $row ? (int) $row->total_hits   : 0;
        $total_lookups = (int) get_transient( self::LOOKUP_TRANSIENT );

        $hit_rate = 0.0;
        if ( $total_lookups > 0 ) {
            $hit_rate = round( ( $total_hits / $total_lookups ) * 100, 2 );
        }

        return array(
            'total_cached'   => $total_cached,
            'total_hits'     => $total_hits,
            'cache_hit_rate' => $hit_rate,
        );
    }

    /**
     * Create the response cache database table.
     *
     * Intended to be called from the plugin activator or upgrade routine.
     * Uses dbDelta so it is safe to run repeatedly.
     *
     * @return void
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'authyo_ai_response_cache';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            cache_key varchar(64) NOT NULL,
            question varchar(500) NOT NULL,
            response text NOT NULL,
            chunk_ids text,
            hit_count int(11) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY cache_key (cache_key),
            KEY expires_at (expires_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
}
