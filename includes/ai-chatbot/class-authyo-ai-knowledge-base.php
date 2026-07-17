<?php
/**
 * Knowledge Base Manager.
 *
 * Handles content ingestion (text, URL), chunking, storage, and retrieval.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Knowledge_Base {

    /**
     * Maximum characters per chunk.
     */
    const CHUNK_SIZE = 800;

    /**
     * Overlap between chunks to preserve context.
     */
    const CHUNK_OVERLAP = 100;

    /**
     * Maximum number of chunks to include as context.
     */
    const MAX_CONTEXT_CHUNKS = 5;

    /**
     * Get the knowledge base table name.
     *
     * @return string
     */
    private function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'authyo_ai_knowledge_base';
    }

    /**
     * Add text content to the knowledge base.
     *
     * @param string $title   A title/label for this content source.
     * @param string $content The text content to store.
     * @return int|WP_Error Number of chunks created or error.
     */
    public function add_text( $title, $content ) {
        if ( empty( trim( $content ) ) ) {
            return new WP_Error( 'empty_content', __( 'Content cannot be empty.', 'authyo-chatlead' ) );
        }

        // Content should be sanitized by the caller (REST controller)
        $chunks = $this->chunk_text( $content );

        $result = $this->store_chunks( $title, 'text', $chunks );

        // Invalidate AI response cache since KB content has changed
        if ( ! is_wp_error( $result ) ) {
            $this->invalidate_response_cache();
        }

        return $result;
    }

    /**
     * Add content from a URL to the knowledge base.
     *
     * @param string $url The URL to scrape.
     * @return int|WP_Error Number of chunks created or error.
     */
    public function add_url( $url ) {
        $url = esc_url_raw( $url );
        if ( empty( $url ) ) {
            return new WP_Error( 'invalid_url', __( 'Invalid URL provided.', 'authyo-chatlead' ) );
        }

        // SSRF protection: block requests to private/loopback IP ranges
        $parsed = wp_parse_url( $url );
        $host   = isset( $parsed['host'] ) ? $parsed['host'] : '';
        $ip     = gethostbyname( $host );
        if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
            return new WP_Error( 'invalid_url', __( 'Internal or private network URLs are not allowed.', 'authyo-chatlead' ) );
        }

        // Admin-only endpoint: admin explicitly provides the URL
        $sslverify = defined( 'AUTHYO_DISABLE_SSL_VERIFY' ) && AUTHYO_DISABLE_SSL_VERIFY ? false : true;
        $response = wp_remote_get( $url, array(
            'timeout'    => 30,
            'user-agent' => 'Authyo-ChatLead-Bot/1.0',
            'sslverify'  => $sslverify,
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'fetch_failed', __( 'Failed to fetch URL: ', 'authyo-chatlead' ) . $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code >= 400 ) {
            return new WP_Error( 'fetch_failed', sprintf(
                /* translators: 1: HTTP status code, 2: URL */
                __( 'URL returned HTTP %1$d: %2$s', 'authyo-chatlead' ),
                $code,
                $url
            ) );
        }

        $html = wp_remote_retrieve_body( $response );
        $text = $this->extract_text_from_html( $html );

        if ( empty( trim( $text ) ) ) {
            return new WP_Error( 'empty_content', __( 'No readable content found at this URL.', 'authyo-chatlead' ) );
        }

        $chunks = $this->chunk_text( $text );
        $title  = $this->extract_title_from_html( $html, $url );

        $result = $this->store_chunks( $title, 'url', $chunks, $url );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Invalidate AI response cache since KB content has changed
        $this->invalidate_response_cache();

        return $result;
    }

    /**
     * Extract readable text from HTML.
     *
     * @param string $html Raw HTML.
     * @return string Clean text.
     */
    private function extract_text_from_html( $html ) {
        // Remove script and style blocks
        $html = preg_replace( '/<script[^>]*>.*?<\/script>/si', ' ', $html );
        $html = preg_replace( '/<style[^>]*>.*?<\/style>/si', ' ', $html );
        $html = preg_replace( '/<nav[^>]*>.*?<\/nav>/si', ' ', $html );
        $html = preg_replace( '/<footer[^>]*>.*?<\/footer>/si', ' ', $html );
        $html = preg_replace( '/<!--.*?-->/s', ' ', $html );

        // Convert block elements to newlines for readability
        $html = preg_replace( '/<(br|hr|\/p|\/div|\/h[1-6]|\/li|\/tr)[^>]*>/i', "\n", $html );

        // Strip all remaining tags
        $text = wp_strip_all_tags( $html );

        // Decode HTML entities
        $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

        // Normalize whitespace
        $text = preg_replace( '/[ \t]+/', ' ', $text );
        $text = preg_replace( '/\n{3,}/', "\n\n", $text );
        $text = trim( $text );

        return $text;
    }

    /**
     * Extract page title from HTML.
     *
     * @param string $html Raw HTML.
     * @param string $url  Fallback URL.
     * @return string
     */
    private function extract_title_from_html( $html, $url ) {
        if ( preg_match( '/<title[^>]*>(.*?)<\/title>/si', $html, $matches ) ) {
            $title = trim( wp_strip_all_tags( $matches[1] ) );
            if ( ! empty( $title ) ) {
                return sanitize_text_field( $title );
            }
        }
        // Fallback to domain name
        $parsed = wp_parse_url( $url );
        return isset( $parsed['host'] ) ? sanitize_text_field( $parsed['host'] ) : __( 'Web Page', 'authyo-chatlead' );
    }

    /**
     * Split text into overlapping chunks.
     *
     * @param string $text The text to chunk.
     * @return array Array of chunk strings.
     */
    private function chunk_text( $text ) {
        $chunks = array();
        $length = mb_strlen( $text );

        if ( $length <= self::CHUNK_SIZE ) {
            return array( $text );
        }

        $position = 0;
        while ( $position < $length ) {
            $chunk = mb_substr( $text, $position, self::CHUNK_SIZE );

            // Try to break at a sentence boundary
            if ( $position + self::CHUNK_SIZE < $length ) {
                $last_period = mb_strrpos( $chunk, '.' );
                $last_newline = mb_strrpos( $chunk, "\n" );
                $break_at = max( $last_period, $last_newline );

                if ( $break_at !== false && $break_at > self::CHUNK_SIZE * 0.3 ) {
                    $chunk = mb_substr( $chunk, 0, $break_at + 1 );
                }
            }

            $chunk = trim( $chunk );
            if ( ! empty( $chunk ) ) {
                $chunks[] = $chunk;
            }

            // Move position forward, accounting for overlap
            $advance = mb_strlen( $chunk );
            if ( $advance < self::CHUNK_OVERLAP ) {
                $advance = self::CHUNK_SIZE;
            }
            $position += max( $advance - self::CHUNK_OVERLAP, 1 );
        }

        return $chunks;
    }

    /**
     * Store chunks in the database.
     *
     * @param string $title       Source title.
     * @param string $source_type Source type (text, url).
     * @param array  $chunks      Array of text chunks.
     * @param string $source_ref  Optional source reference (URL, file path).
     * @return int|WP_Error Number of chunks stored or error.
     */
    private function store_chunks( $title, $source_type, $chunks, $source_ref = '' ) {
        global $wpdb;
        $table = $this->get_table_name();

        // Ensure the table exists (handles case where plugin was updated without reactivation)
        $this->maybe_create_table();

        // Generate a source_id to group chunks from the same source
        $source_id = wp_generate_uuid4();

        $count = 0;
        foreach ( $chunks as $index => $chunk_text ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $result = $wpdb->insert( $table, array(
                'source_id'   => $source_id,
                'source_type' => $source_type,
                'source_title' => $title,
                'source_ref'  => $source_ref,
                'chunk_index' => $index,
                'content'     => $chunk_text,
                'word_count'  => str_word_count( $chunk_text ),
                'created_at'  => current_time( 'mysql' ),
            ), array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' ) );

            if ( $result !== false ) {
                $count++;
            }
        }

        if ( $count === 0 && ! empty( $chunks ) ) {
            return new WP_Error( 'db_error', __( 'Failed to store content in the database. Please deactivate and reactivate the plugin.', 'authyo-chatlead' ) );
        }

        return $count;
    }

    /**
     * Ensure the knowledge base table exists.
     * Handles the case where the plugin was updated without being reactivated.
     */
    private function maybe_create_table() {
        global $wpdb;
        $table = $this->get_table_name();

        // Quick check: if table exists, skip
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) === $table ) {
            return;
        }

        // Table doesn't exist - create it
        require_once AUTHYO_CHATLEAD_PATH . 'includes/ai-chatbot/class-authyo-ai-chatbot.php';
        Authyo_AI_Chatbot::create_tables();
    }

    /**
     * Search the knowledge base for relevant chunks.
     *
     * Uses keyword-based scoring: extracts significant words from the query,
     * then scores each chunk by how many query words it contains.
     *
     * @param string $query     The user's question.
     * @param int    $max_chunks Maximum chunks to return.
     * @return array Array of matching chunk rows.
     */
    public function search( $query, $max_chunks = 0 ) {
        global $wpdb;
        $table = $this->get_table_name();

        if ( $max_chunks <= 0 ) {
            $max_chunks = self::MAX_CONTEXT_CHUNKS;
        }

        // Try FULLTEXT search first if available (much faster)
        if ( class_exists( 'Authyo_Module_Fulltext_Search' ) && Authyo_Module_Fulltext_Search::is_available() ) {
            $ft_query = sanitize_text_field( $query );
            if ( ! empty( $ft_query ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $results = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT *, MATCH(content) AGAINST(%s IN NATURAL LANGUAGE MODE) AS relevance_score FROM {$table} WHERE MATCH(content) AGAINST(%s IN NATURAL LANGUAGE MODE) ORDER BY relevance_score DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $ft_query,
                        $ft_query,
                        $max_chunks
                    ),
                    ARRAY_A
                );
                if ( ! empty( $results ) ) {
                    return $results;
                }
                // Fall through to keyword search if FULLTEXT returned nothing
            }
        }

        // Use Unicode-aware keyword extraction if multilang module is available
        if ( class_exists( 'Authyo_Module_Multilang' ) && Authyo_Module_Multilang::is_enabled() ) {
            $keywords = Authyo_Module_Multilang::extract_keywords_unicode( $query );
        } else {
            $keywords = $this->extract_keywords( $query );
        }

        // Legacy: Extract significant keywords (3+ chars, no stop words)
        if ( empty( $keywords ) ) {
            $keywords = $this->extract_keywords( $query );
        }

        if ( empty( $keywords ) ) {
            // Fallback: return the most recent chunks
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            return $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $max_chunks
                ),
                ARRAY_A
            );
        }

        // Build a scoring query: count how many keywords match each chunk
        $like_clauses = array();
        $like_values  = array();
        foreach ( $keywords as $keyword ) {
            $like_clauses[] = "( LOWER(content) LIKE %s )";
            $like_values[]  = '%' . $wpdb->esc_like( strtolower( $keyword ) ) . '%';
        }

        $score_expr = implode( ' + ', $like_clauses );

        // Use WHERE instead of HAVING for MySQL 5.7+ ONLY_FULL_GROUP_BY compatibility
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *, ({$score_expr}) AS relevance_score FROM {$table} WHERE ({$score_expr}) > 0 ORDER BY relevance_score DESC, chunk_index ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                // Values appear twice: once for the SELECT alias, once for the WHERE filter
                array_merge( $like_values, $like_values, array( $max_chunks ) )
            ),
            ARRAY_A
        );

        return $results ? $results : array();
    }

    /**
     * Extract significant keywords from a query.
     *
     * @param string $query The search query.
     * @return array Array of keywords.
     */
    private function extract_keywords( $query ) {
        // Common English stop words to skip
        $stop_words = array(
            'a', 'an', 'the', 'is', 'it', 'in', 'on', 'at', 'to', 'of', 'for',
            'and', 'or', 'but', 'not', 'with', 'this', 'that', 'from', 'by',
            'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had',
            'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may',
            'can', 'what', 'which', 'who', 'whom', 'how', 'when', 'where', 'why',
            'i', 'me', 'my', 'we', 'our', 'you', 'your', 'he', 'she', 'they',
            'them', 'his', 'her', 'its', 'their', 'about', 'up', 'out', 'if',
            'than', 'so', 'no', 'just', 'also', 'very', 'please', 'tell',
        );

        // Normalize and split
        $query = strtolower( trim( $query ) );
        $query = preg_replace( '/[^a-z0-9\s]/', ' ', $query );
        $words = preg_split( '/\s+/', $query );

        // Filter out stop words and short words
        $keywords = array();
        foreach ( $words as $word ) {
            $word = trim( $word );
            if ( mb_strlen( $word ) >= 3 && ! in_array( $word, $stop_words, true ) ) {
                $keywords[] = $word;
            }
        }

        return array_unique( $keywords );
    }

    /**
     * Get all knowledge base sources (grouped by source_id).
     *
     * @return array
     */
    public function get_sources() {
        global $wpdb;
        $table = $this->get_table_name();

        // All selected non-aggregate columns included in GROUP BY for ONLY_FULL_GROUP_BY compatibility
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        return $wpdb->get_results(
            "SELECT source_id, source_type, source_title, source_ref, COUNT(*) as chunk_count, SUM(word_count) as total_words, MIN(created_at) as created_at FROM {$table} GROUP BY source_id, source_type, source_title, source_ref ORDER BY created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Get all chunks belonging to a specific source.
     *
     * @param string $source_id The source UUID.
     * @return array Array of chunk rows.
     */
    public function get_chunks_by_source( $source_id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, chunk_index, content, word_count FROM {$table} WHERE source_id = %s ORDER BY chunk_index ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $source_id
            ),
            ARRAY_A
        );
    }

    /**
     * Delete a knowledge base source and all its chunks.
     *
     * @param string $source_id The source UUID.
     * @return int|false Number of rows deleted or false on error.
     */
    public function delete_source( $source_id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->delete( $table, array( 'source_id' => $source_id ), array( '%s' ) );

        // Invalidate AI response cache since KB content has changed
        if ( $result !== false ) {
            $this->invalidate_response_cache();
        }

        return $result;
    }

    /**
     * Get total chunk count.
     *
     * @return int
     */
    public function get_total_chunks() {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Get detailed statistics about the knowledge base.
     *
     * @return array
     */
    public function get_stats() {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $row = $wpdb->get_row(
            "SELECT COUNT(*) AS total_chunks, COUNT(DISTINCT source_id) AS total_sources, COALESCE(SUM(word_count), 0) AS total_words, MIN(created_at) AS oldest, MAX(created_at) AS newest FROM {$table}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $type_counts = $wpdb->get_results(
            "SELECT source_type, COUNT(DISTINCT source_id) AS count FROM {$table} GROUP BY source_type", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        $by_type = array();
        if ( $type_counts ) {
            foreach ( $type_counts as $tc ) {
                $by_type[ $tc['source_type'] ] = (int) $tc['count'];
            }
        }

        return array(
            'total_sources' => (int) ( $row['total_sources'] ?? 0 ),
            'total_chunks'  => (int) ( $row['total_chunks'] ?? 0 ),
            'total_words'   => (int) ( $row['total_words'] ?? 0 ),
            'sources_by_type' => $by_type,
            'oldest_entry'  => $row['oldest'] ?? null,
            'newest_entry'  => $row['newest'] ?? null,
        );
    }

    /**
     * Clear the entire knowledge base.
     *
     * @return int|false
     */
    public function clear_all() {
        global $wpdb;
        $table = $this->get_table_name();

        // Use DELETE instead of TRUNCATE for broader hosting compatibility (TRUNCATE requires DROP privilege)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $result = $wpdb->query( "DELETE FROM {$table}" );

        // Invalidate AI response cache since all KB content was removed
        $this->invalidate_response_cache();

        return $result;
    }

    /**
     * Invalidate the AI response cache when knowledge base content changes.
     *
     * Clears all cached AI responses so that new queries will be answered
     * using the updated knowledge base content.
     */
    private function invalidate_response_cache() {
        if ( class_exists( 'Authyo_AI_Response_Cache' ) ) {
            $cache = new Authyo_AI_Response_Cache();
            $cache->clear();
        }
    }
}
