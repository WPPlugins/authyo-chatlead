<?php
/**
 * Conversation Log Manager.
 *
 * Manages chat conversation storage for admin review. Records full message
 * history, visitor context, lead association, and user ratings.
 *
 * @since      1.2.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Conversation_Log {

    /**
     * Get the conversation log table name.
     *
     * @return string Prefixed table name.
     */
    public function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'authyo_ai_conversations';
    }

    /**
     * Insert or update a conversation record by session_id.
     *
     * If a record with the given session_id already exists it is updated;
     * otherwise a new row is inserted.
     *
     * @param string $session_id UUID that identifies the browser session.
     * @param array  $data {
     *     Conversation data to store.
     *
     *     @type string   $messages      JSON-encoded array of message objects
     *                                   (each with role, content, timestamp).
     *     @type string   $visitor_ip    Visitor IP address (max 45 chars).
     *     @type string   $visitor_page  URL where the conversation happened.
     *     @type int      $message_count Number of messages in the conversation.
     *     @type int      $has_fallback  1 if any AI fallback occurred, else 0.
     *     @type int      $has_lead      1 if a lead was captured, else 0.
     *     @type int|null $lead_id       ID of the associated lead record, or null.
     * }
     * @return int|false The row ID on success, false on failure.
     */
    public function create_or_update( $session_id, $data ) {
        // Two first saves at the same moment would create the chat twice
        $lock = Authyo_AI_Utils::lock( 'authyo_chat_' . $session_id );
        $id   = $this->save( $session_id, $data );
        Authyo_AI_Utils::unlock( $lock );
        return $id;
    }

    private function save( $session_id, $data ) {
        global $wpdb;
        $table = $this->get_table_name();

        $session_id = sanitize_text_field( $session_id );

        // Check whether a row for this session already exists.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE session_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                $session_id
            )
        );

        $now = current_time( 'mysql' );

        $row = array(
            'messages'      => isset( $data['messages'] ) ? $data['messages'] : '[]',
            'visitor_ip'    => isset( $data['visitor_ip'] ) ? sanitize_text_field( $data['visitor_ip'] ) : '',
            'visitor_page'  => isset( $data['visitor_page'] ) ? esc_url_raw( $data['visitor_page'] ) : '',
            'message_count' => isset( $data['message_count'] ) ? (int) $data['message_count'] : 0,
            'has_fallback'  => isset( $data['has_fallback'] ) ? (int) (bool) $data['has_fallback'] : 0,
            'updated_at'    => $now,
        );

        $formats = array( '%s', '%s', '%s', '%d', '%d', '%s' );

        // Only when given, so a later save does not clear the "lead captured" mark.
        if ( isset( $data['has_lead'] ) ) {
            $row['has_lead'] = (int) (bool) $data['has_lead'];
            $formats[]       = '%d';
        }
        if ( isset( $data['lead_id'] ) ) {
            $row['lead_id'] = (int) $data['lead_id'];
            $formats[]      = '%d';
        }

        if ( $existing_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $wpdb->update(
                $table,
                $row,
                array( 'session_id' => $session_id ),
                $formats,
                array( '%s' )
            );
            return (int) $existing_id;
        }

        $row['session_id'] = $session_id;
        $row['created_at'] = $now;

        $insert_formats   = array_merge( $formats, array( '%s', '%s' ) ); // Same order as $row

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table of the plugin
        $result = $wpdb->insert( $table, $row, $insert_formats );

        return ( false !== $result ) ? $wpdb->insert_id : false;
    }

    /**
     * The lead that was sent in a chat.
     *
     * @param string $session_id Session of the browser.
     * @return int Lead id, or 0.
     */
    public function find_lead( $session_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}authyo_chatlead_leads WHERE session_id = %s LIMIT 1", $session_id ) );
    }

    /**
     * Retrieve a paginated, filterable list of conversations.
     *
     * @param array $args {
     *     Optional query arguments.
     *
     *     @type int    $page         Page number (1-based). Default 1.
     *     @type int    $per_page     Rows per page. Default 20.
     *     @type string $search       Search in the messages, page address and IP address.
     *     @type int    $has_fallback Filter to rows where has_fallback equals
     *                                this value (0 or 1). Omit to include all.
     *     @type int    $has_lead     Filter to rows where has_lead equals this
     *                                value (0 or 1). Omit to include all.
     *     @type string $date_from    Start of date range (Y-m-d or datetime).
     *     @type string $date_to      End of date range (Y-m-d or datetime).
     * }
     * @return array Array of conversation rows as associative arrays.
     */
    public function get_conversations( $args = array() ) {
        global $wpdb;
        $table = esc_sql( $this->get_table_name() );

        $defaults = array(
            'page'         => 1,
            'per_page'     => 20,
            'search'       => '',
            'has_fallback' => null,
            'has_lead'     => null,
            'date_from'    => '',
            'date_to'      => '',
        );

        $args     = wp_parse_args( $args, $defaults );
        $page     = max( 1, (int) $args['page'] );
        $per_page = max( 1, (int) $args['per_page'] );
        $offset   = ( $page - 1 ) * $per_page;

        list( $where, $values ) = $this->build_where_clause( $args );

        $values[] = $per_page;
        $values[] = $offset;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed parts only, all values go through prepare()
        $results = $wpdb->get_results(
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholders are built together with their values
                "SELECT * FROM {$table}{$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                $values
            ),
            ARRAY_A
        );

        return $results ? $results : array();
    }

    /**
     * Retrieve a single conversation by session_id.
     *
     * @param string $session_id The browser session UUID.
     * @return array|null Row as associative array, or null if not found.
     */
    public function get_conversation( $session_id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE session_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                sanitize_text_field( $session_id )
            ),
            ARRAY_A
        );

        return $row ? $row : null;
    }

    /**
     * Get the total conversation count matching the given filters.
     *
     * Accepts the same $args as {@see get_conversations()}.
     *
     * @param array $args Optional filter arguments.
     * @return int Total number of matching rows.
     */
    public function get_total_count( $args = array() ) {
        global $wpdb;
        $table = $this->get_table_name();

        list( $where, $values ) = $this->build_where_clause( $args );

        if ( empty( $values ) ) {
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}{$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed parts only, all values go through prepare()
        }

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed parts only, all values go through prepare()
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}{$where}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built together with their values
                $values
            )
        );
    }

    /**
     * Get summary statistics for the conversation log.
     *
     * @return array {
     *     @type int   $total_conversations           Total conversation records.
     *     @type int   $total_today                   Conversations started today.
     *     @type int   $total_with_fallback            Conversations with at least one fallback.
     *     @type int   $total_with_leads               Conversations where a lead was captured.
     *     @type float $avg_messages_per_conversation  Average message count per conversation.
     * }
     */
    public function get_stats() {
        global $wpdb;
        $table = $this->get_table_name();

        $today = current_time( 'Y-m-d' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total_conversations,
                    SUM( DATE(created_at) = %s ) AS total_today,
                    SUM( has_fallback = 1 ) AS total_with_fallback,
                    SUM( has_lead = 1 ) AS total_with_leads,
                    COALESCE( AVG( message_count ), 0 ) AS avg_messages_per_conversation
                 FROM {$table}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                $today
            ),
            ARRAY_A
        );

        if ( ! $row ) {
            return array(
                'total_conversations'          => 0,
                'total_today'                  => 0,
                'total_with_fallback'          => 0,
                'total_with_leads'             => 0,
                'avg_messages_per_conversation' => 0.0,
            );
        }

        return array(
            'total_conversations'          => (int) $row['total_conversations'],
            'total_today'                  => (int) $row['total_today'],
            'total_with_fallback'          => (int) $row['total_with_fallback'],
            'total_with_leads'             => (int) $row['total_with_leads'],
            'avg_messages_per_conversation' => round( (float) $row['avg_messages_per_conversation'], 1 ),
        );
    }

    /**
     * Set the rating for a conversation.
     *
     * @param string $session_id The browser session UUID.
     * @param int    $rating     1 for thumbs-up, 0 for thumbs-down.
     * @return int|false Number of rows updated, or false on failure.
     */
    public function set_rating( $session_id, $rating ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return $wpdb->update(
            $table,
            array(
                'rating'     => (int) (bool) $rating,
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'session_id' => sanitize_text_field( $session_id ) ),
            array( '%d', '%s' ),
            array( '%s' )
        );
    }

    /**
     * Delete a single conversation by its primary key ID.
     *
     * @param int $id The conversation row ID.
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function delete_conversation( $id ) {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return $wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
    }

    /**
     * Delete conversations older than a specified number of days.
     *
     * @param int $days Delete conversations created more than this many days ago.
     * @return int|false Number of rows deleted, or false on failure.
     */
    public function delete_old( $days ) {
        global $wpdb;
        $table = $this->get_table_name();

        $days = max( 1, (int) $days );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        return $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE created_at < DATE_SUB( %s, INTERVAL %d DAY )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
                current_time( 'mysql' ),
                $days
            )
        );
    }

    /**
     * Create the conversations table using dbDelta.
     *
     * Should be called on plugin activation (or upgrade).
     *
     * @return void
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'authyo_ai_conversations';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(36) NOT NULL,
            visitor_ip varchar(45) DEFAULT '',
            visitor_page varchar(500) DEFAULT '',
            messages longtext NOT NULL,
            message_count int(11) DEFAULT 0,
            has_fallback tinyint(1) DEFAULT 0,
            has_lead tinyint(1) DEFAULT 0,
            lead_id bigint(20) DEFAULT NULL,
            rating tinyint(1) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY session_id (session_id),
            KEY created_at (created_at),
            KEY has_fallback (has_fallback)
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
     * @param array $args Filter arguments (see {@see get_conversations()}).
     * @return array {
     *     @type string $0 WHERE clause string (empty string or " WHERE ...").
     *     @type array  $1 Ordered values for $wpdb->prepare().
     * }
     */
    private function build_where_clause( $args ) {
        global $wpdb;

        $conditions = array();
        $values     = array();

        if ( ! empty( $args['search'] ) ) {
            $search        = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
            // Texts are stored as JSON, in which é is written as \u00e9
            $json          = '%' . $wpdb->esc_like( substr( wp_json_encode( sanitize_text_field( $args['search'] ) ), 1, -1 ) ) . '%';
            $conditions[]  = '( messages LIKE %s OR visitor_page LIKE %s OR visitor_ip LIKE %s )';
            array_push( $values, $json, $search, $search );
        }

        if ( isset( $args['has_fallback'] ) && '' !== $args['has_fallback'] && null !== $args['has_fallback'] ) {
            $conditions[] = 'has_fallback = %d';
            $values[]     = (int) $args['has_fallback'];
        }

        if ( isset( $args['has_lead'] ) && '' !== $args['has_lead'] && null !== $args['has_lead'] ) {
            $conditions[] = 'has_lead = %d';
            $values[]     = (int) $args['has_lead'];
        }

        if ( ! empty( $args['date_from'] ) ) {
            $conditions[] = 'created_at >= %s';
            $values[]     = sanitize_text_field( $args['date_from'] );
        }

        if ( ! empty( $args['date_to'] ) ) {
            $conditions[] = 'created_at <= %s';
            $date         = sanitize_text_field( $args['date_to'] );
            $values[]     = strlen( $date ) === 10 ? $date . ' 23:59:59' : $date;
        }

        $where = empty( $conditions ) ? '' : ' WHERE ' . implode( ' AND ', $conditions );

        return array( $where, $values );
    }
}
