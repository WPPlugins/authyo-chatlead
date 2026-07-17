<?php
/**
 * AI Parameters Manager.
 *
 * Manages predefined Q&A parameters that provide instant answers
 * for common questions without calling the AI API.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Parameters {

    /**
     * Minimum keyword match score to consider a parameter match.
     */
    const MIN_MATCH_SCORE = 0.4;

    /**
     * Get the parameters table name.
     *
     * @return string
     */
    private function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'authyo_ai_parameters';
    }

    /**
     * Match a user's question against stored parameters.
     *
     * Returns the best matching parameter if the score exceeds the threshold,
     * or null if no match is found.
     *
     * @param string $question The visitor's question.
     * @return array|null Matching parameter row with 'match_score', or null.
     */
    public function match( $question ) {
        $params = $this->get_all_active();
        if ( empty( $params ) ) {
            return null;
        }

        $question_lower = mb_strtolower( trim( $question ) );
        $question_words = $this->extract_words( $question_lower );

        if ( empty( $question_words ) ) {
            return null;
        }

        $best_match = null;
        $best_score = 0;

        foreach ( $params as $param ) {
            $keywords = $this->parse_keywords( $param['trigger_keywords'] );
            if ( empty( $keywords ) ) {
                continue;
            }

            $score = $this->calculate_match_score( $question_words, $question_lower, $keywords );

            if ( $score > $best_score && $score >= self::MIN_MATCH_SCORE ) {
                $best_score = $score;
                $best_match = $param;
                $best_match['match_score'] = $score;
            }
        }

        return $best_match;
    }

    /**
     * Calculate how well a question matches a set of keywords.
     *
     * Uses a combination of:
     * - Exact keyword word matches (highest weight)
     * - Partial/substring matches (lower weight)
     * - Multi-word phrase matches (bonus)
     *
     * @param array  $question_words Words from the question.
     * @param string $question_lower Full lowercase question string.
     * @param array  $keywords       Trigger keywords.
     * @return float Score between 0.0 and 1.0.
     */
    private function calculate_match_score( $question_words, $question_lower, $keywords ) {
        $total_keywords = count( $keywords );
        $matched = 0;
        $phrase_bonus = 0;

        foreach ( $keywords as $keyword ) {
            $keyword = mb_strtolower( trim( $keyword ) );
            if ( empty( $keyword ) ) {
                continue;
            }

            // Multi-word phrase: check if it appears as a substring
            if ( strpos( $keyword, ' ' ) !== false ) {
                if ( mb_strpos( $question_lower, $keyword ) !== false ) {
                    $matched += 1.5; // Phrase match worth more
                    $phrase_bonus += 0.1;
                }
                continue;
            }

            // Single word: check exact word match
            if ( in_array( $keyword, $question_words, true ) ) {
                $matched += 1.0;
            }
            // Partial match: keyword is a substring of a question word or vice versa
            elseif ( mb_strpos( $question_lower, $keyword ) !== false ) {
                $matched += 0.6;
            }
        }

        if ( $total_keywords === 0 ) {
            return 0;
        }

        // Score = (matched keywords / total keywords) + phrase bonus, capped at 1.0
        $score = ( $matched / $total_keywords ) + $phrase_bonus;
        return min( 1.0, $score );
    }

    /**
     * Extract significant words from a string.
     *
     * @param string $text Lowercased text.
     * @return array Words.
     */
    private function extract_words( $text ) {
        $text = preg_replace( '/[^a-z0-9\s]/u', ' ', $text );
        $words = preg_split( '/\s+/', $text );
        return array_filter( $words, function ( $w ) {
            return mb_strlen( $w ) >= 2;
        } );
    }

    /**
     * Parse comma-separated keywords string into array.
     *
     * @param string $keywords_string Comma-separated keywords.
     * @return array
     */
    private function parse_keywords( $keywords_string ) {
        if ( empty( $keywords_string ) ) {
            return array();
        }
        $parts = explode( ',', $keywords_string );
        $clean = array();
        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( ! empty( $part ) ) {
                $clean[] = mb_strtolower( $part );
            }
        }
        return $clean;
    }

    // ===== CRUD Methods =====

    /**
     * Get all active (enabled) parameters.
     *
     * @return array
     */
    public function get_all_active() {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        $this->maybe_create_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results(
            "SELECT * FROM {$table} WHERE is_active = 1 ORDER BY priority ASC, name ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Get all parameters (active and inactive).
     *
     * @return array
     */
    public function get_all() {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        $this->maybe_create_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results(
            "SELECT * FROM {$table} ORDER BY priority ASC, name ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Get a single parameter by ID.
     *
     * @param int $id The parameter ID.
     * @return array|null
     */
    public function get( $id ) {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Add a new parameter.
     *
     * @param array $data Parameter data.
     * @return int|WP_Error The new parameter ID or error.
     */
    public function add( $data ) {
        global $wpdb;
        $table = $this->get_table_name();

        $name     = sanitize_text_field( $data['name'] ?? '' );
        $value    = sanitize_textarea_field( $data['value'] ?? '' );
        $keywords = sanitize_text_field( $data['trigger_keywords'] ?? '' );
        $response = sanitize_textarea_field( $data['response_template'] ?? '' );
        $priority = isset( $data['priority'] ) ? absint( $data['priority'] ) : 10;
        $active   = isset( $data['is_active'] ) ? (int) (bool) $data['is_active'] : 1;
        $use_ai   = isset( $data['use_ai_formatting'] ) ? (int) (bool) $data['use_ai_formatting'] : 1;

        if ( empty( $name ) || empty( $value ) ) {
            return new WP_Error( 'missing_fields', __( 'Name and Value are required.', 'authyo-chatlead' ) );
        }

        if ( empty( $keywords ) ) {
            return new WP_Error( 'missing_keywords', __( 'At least one trigger keyword is required.', 'authyo-chatlead' ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->insert( $table, array(
            'name'              => $name,
            'value'             => $value,
            'trigger_keywords'  => $keywords,
            'response_template' => $response,
            'priority'          => $priority,
            'is_active'         => $active,
            'use_ai_formatting' => $use_ai,
            'hit_count'         => 0,
            'created_at'        => current_time( 'mysql' ),
            'updated_at'        => current_time( 'mysql' ),
        ), array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' ) );

        if ( $result === false ) {
            return new WP_Error( 'db_error', __( 'Failed to save parameter.', 'authyo-chatlead' ) );
        }

        return $wpdb->insert_id;
    }

    /**
     * Update an existing parameter.
     *
     * @param int   $id   The parameter ID.
     * @param array $data Updated data.
     * @return bool|WP_Error
     */
    public function update( $id, $data ) {
        global $wpdb;
        $table = $this->get_table_name();

        $update = array( 'updated_at' => current_time( 'mysql' ) );
        $format = array( '%s' );

        if ( isset( $data['name'] ) ) {
            $update['name'] = sanitize_text_field( $data['name'] );
            $format[] = '%s';
        }
        if ( isset( $data['value'] ) ) {
            $update['value'] = sanitize_textarea_field( $data['value'] );
            $format[] = '%s';
        }
        if ( isset( $data['trigger_keywords'] ) ) {
            $update['trigger_keywords'] = sanitize_text_field( $data['trigger_keywords'] );
            $format[] = '%s';
        }
        if ( isset( $data['response_template'] ) ) {
            $update['response_template'] = sanitize_textarea_field( $data['response_template'] );
            $format[] = '%s';
        }
        if ( isset( $data['priority'] ) ) {
            $update['priority'] = absint( $data['priority'] );
            $format[] = '%d';
        }
        if ( isset( $data['is_active'] ) ) {
            $update['is_active'] = (int) (bool) $data['is_active'];
            $format[] = '%d';
        }
        if ( isset( $data['use_ai_formatting'] ) ) {
            $update['use_ai_formatting'] = (int) (bool) $data['use_ai_formatting'];
            $format[] = '%d';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->update( $table, $update, array( 'id' => $id ), $format, array( '%d' ) );

        return $result !== false;
    }

    /**
     * Delete a parameter.
     *
     * @param int $id The parameter ID.
     * @return bool
     */
    public function delete( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ) !== false;
    }

    /**
     * Increment the hit count for a parameter.
     *
     * @param int $id The parameter ID.
     */
    public function increment_hit( $id ) {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$table} SET hit_count = hit_count + 1 WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $id
        ) );
    }

    /**
     * Get parameter statistics.
     *
     * @return array
     */
    public function get_stats() {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        $this->maybe_create_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $row = $wpdb->get_row(
            "SELECT COUNT(*) as total,
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                    COALESCE(SUM(hit_count), 0) as total_hits
             FROM {$table}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        return array(
            'total'      => (int) ( $row['total'] ?? 0 ),
            'active'     => (int) ( $row['active'] ?? 0 ),
            'total_hits' => (int) ( $row['total_hits'] ?? 0 ),
        );
    }

    /**
     * Build the response for a matched parameter.
     *
     * If use_ai_formatting is enabled, returns a mini-prompt for the AI
     * to format naturally. Otherwise returns the raw value or template.
     *
     * @param array  $param        The matched parameter.
     * @param string $user_message The visitor's original question.
     * @return array { response: string, use_ai: bool }
     */
    public function build_response( $param, $user_message ) {
        $this->increment_hit( (int) $param['id'] );

        // If there's a custom response template, use it
        if ( ! empty( $param['response_template'] ) ) {
            // Replace {value} placeholder with actual value
            $response = str_replace( '{value}', $param['value'], $param['response_template'] );
            return array(
                'response' => $response,
                'use_ai'   => ! empty( $param['use_ai_formatting'] ),
            );
        }

        // No template: use raw value
        return array(
            'response' => $param['value'],
            'use_ai'   => ! empty( $param['use_ai_formatting'] ),
        );
    }

    // ===== Table Creation =====

    /**
     * Ensure the parameters table exists.
     */
    private function maybe_create_table() {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) === $table ) {
            return;
        }

        self::create_table();
    }

    /**
     * Create the parameters table.
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'authyo_ai_parameters';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            value longtext NOT NULL,
            trigger_keywords text NOT NULL,
            response_template text,
            priority int(11) NOT NULL DEFAULT 10,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            use_ai_formatting tinyint(1) NOT NULL DEFAULT 1,
            hit_count bigint(20) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY is_active (is_active),
            KEY priority (priority)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
}
