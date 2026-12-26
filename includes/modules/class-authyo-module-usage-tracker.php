<?php
/**
 * Usage Tracker Module - Logs API token usage and estimated costs.
 *
 * Creates and manages the authyo_ai_usage_log table, provides admin
 * dashboard with daily stats, chart data, and provider breakdown.
 *
 * @since      1.2.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Usage_Tracker {

    /**
     * DB table name (without prefix).
     *
     * @var string
     */
    const TABLE = 'authyo_ai_usage_log';

    // -------------------------------------------------------------------------
    // Table creation
    // -------------------------------------------------------------------------

    /**
     * Create the usage log table using dbDelta.
     * Called from plugin activation.
     */
    public static function create_table() {
        global $wpdb;

        $table_name      = $wpdb->prefix . self::TABLE;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            date date NOT NULL,
            provider varchar(20) NOT NULL,
            model varchar(50) DEFAULT '',
            prompt_tokens int(11) DEFAULT 0,
            completion_tokens int(11) DEFAULT 0,
            total_tokens int(11) DEFAULT 0,
            estimated_cost decimal(10,6) DEFAULT 0,
            request_type varchar(20) DEFAULT 'chat',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY date (date),
            KEY provider (provider)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Ensure the usage log table exists.
     * Handles plugin update without reactivation.
     */
    private function maybe_create_table() {
        global $wpdb;
        static $checked = false;
        if ( $checked ) {
            return;
        }
        $checked = true;

        $table = $wpdb->prefix . self::TABLE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) !== $table ) {
            self::create_table();
        }
    }

    // -------------------------------------------------------------------------
    // Logging
    // -------------------------------------------------------------------------

    /**
     * Insert a usage record.
     *
     * @param array $data {
     *     @type string $provider          Provider slug (e.g. 'openai').
     *     @type string $model             Model identifier.
     *     @type int    $prompt_tokens     Tokens used in prompt.
     *     @type int    $completion_tokens Tokens used in completion.
     *     @type int    $total_tokens      Total tokens.
     *     @type float  $estimated_cost    Estimated cost in USD.
     *     @type string $request_type      'chat', 'parameter_format', 'test', or without tokens 'cache' and 'parameter'.
     * }
     * @return int|false Inserted row ID or false on failure.
     */
    public function log_usage( $data ) {
        global $wpdb;

        $table = $wpdb->prefix . self::TABLE;

        // Ensure table exists (handles plugin update without reactivation)
        $this->maybe_create_table();

        $provider          = sanitize_text_field( isset( $data['provider'] ) ? $data['provider'] : '' );
        $model             = sanitize_text_field( isset( $data['model'] ) ? $data['model'] : '' );
        $prompt_tokens     = absint( isset( $data['prompt_tokens'] ) ? $data['prompt_tokens'] : 0 );
        $completion_tokens = absint( isset( $data['completion_tokens'] ) ? $data['completion_tokens'] : 0 );
        $total_tokens      = absint( isset( $data['total_tokens'] ) ? $data['total_tokens'] : ( $prompt_tokens + $completion_tokens ) );
        $request_type      = sanitize_text_field( isset( $data['request_type'] ) ? $data['request_type'] : 'chat' );

        // Auto-calculate cost if not supplied
        if ( isset( $data['estimated_cost'] ) && $data['estimated_cost'] > 0 ) {
            $estimated_cost = (float) $data['estimated_cost'];
        } else {
            $estimated_cost = $this->estimate_cost( $provider, $model, $prompt_tokens, $completion_tokens );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table of the plugin
        $result = $wpdb->insert(
            $table,
            array(
                'date'              => current_time( 'Y-m-d' ),
                'provider'          => $provider,
                'model'             => $model,
                'prompt_tokens'     => $prompt_tokens,
                'completion_tokens' => $completion_tokens,
                'total_tokens'      => $total_tokens,
                'estimated_cost'    => $estimated_cost,
                'request_type'      => $request_type,
            ),
            array( '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%s' )
        );

        return $result ? $wpdb->insert_id : false;
    }

    /**
     * Count an answer that was given without asking the AI.
     *
     * @param string $type 'cache' for a saved answer, 'parameter' for a fixed answer.
     */
    public static function count_free_answer( $type ) {
        ( new self() )->log_usage( array( 'request_type' => $type ) );
    }

    /**
     * Delete old rows, but keep two months for the statistics.
     *
     * @param int $days Age in days.
     */
    public static function delete_old( $days ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE date < DATE_SUB( %s, INTERVAL %d DAY )", current_time( 'Y-m-d' ), max( 62, (int) $days ) ) );
    }

    // -------------------------------------------------------------------------
    // Stats queries
    // -------------------------------------------------------------------------

    /**
     * Get summed token and cost stats for today.
     *
     * @return array { prompt_tokens, completion_tokens, total_tokens, estimated_cost, requests }
     */
    public function get_today_stats() {
        global $wpdb;

        $table = esc_sql( $wpdb->prefix . self::TABLE );
        $today = current_time( 'Y-m-d' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(prompt_tokens)     AS prompt_tokens,
                    SUM(completion_tokens) AS completion_tokens,
                    SUM(total_tokens)      AS total_tokens,
                    SUM(estimated_cost)    AS estimated_cost,
                    COUNT(*)               AS requests
                FROM {$table}
                WHERE provider <> '' AND date = %s",
                $today
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return $this->normalise_stat_row( $row );
    }

    /**
     * Get summed token and cost stats for the current calendar month.
     *
     * @return array
     */
    public function get_month_stats() {
        global $wpdb;

        $table       = esc_sql( $wpdb->prefix . self::TABLE );
        $month_start = current_time( 'Y-m-01' );
        $month_end   = current_time( 'Y-m-t' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(prompt_tokens)     AS prompt_tokens,
                    SUM(completion_tokens) AS completion_tokens,
                    SUM(total_tokens)      AS total_tokens,
                    SUM(estimated_cost)    AS estimated_cost,
                    COUNT(*)               AS requests
                FROM {$table}
                WHERE provider <> '' AND date BETWEEN %s AND %s",
                $month_start,
                $month_end
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return $this->normalise_stat_row( $row );
    }

    /**
     * Get provider-level breakdown (for pie/donut chart).
     *
     * @return array Array of { provider, total_tokens, estimated_cost, requests }
     */
    public function get_provider_breakdown() {
        global $wpdb;

        $table = esc_sql( $wpdb->prefix . self::TABLE );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, its name comes from $wpdb->prefix
        $rows = $wpdb->get_results(
            "SELECT
                provider,
                SUM(total_tokens)   AS total_tokens,
                SUM(estimated_cost) AS estimated_cost,
                COUNT(*)            AS requests
            FROM {$table}
            WHERE provider <> ''
            GROUP BY provider
            ORDER BY total_tokens DESC",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return is_array( $rows ) ? $rows : array();
    }

    // -------------------------------------------------------------------------
    // Cost estimation
    // -------------------------------------------------------------------------

    /**
     * Estimate USD cost for a request.
     *
     * Pricing is per 1 million tokens (public prices of December 2026; the higher one where a provider has two).
     *
     * @param string $provider          Provider slug.
     * @param string $model             Model identifier.
     * @param int    $prompt_tokens     Input token count.
     * @param int    $completion_tokens Output token count.
     * @return float Estimated cost in USD.
     */
    public function estimate_cost( $provider, $model, $prompt_tokens, $completion_tokens ) {
        $pricing = $this->get_pricing();

        if ( isset( $pricing[ $model ] ) ) {
            $rates = $pricing[ $model ];
        } else {
            // Fallback to provider-level defaults
            $provider_defaults = array(
                'openai'   => array( 'input' => 0.15, 'output' => 0.60 ),
                'claude'   => array( 'input' => 2.00, 'output' => 10.00 ),
                'gemini'   => array( 'input' => 0.30, 'output' => 2.50 ),
                'mistral'  => array( 'input' => 0.10, 'output' => 0.30 ),
                'deepseek' => array( 'input' => 0.27, 'output' => 1.10 ),
                'groq'     => array( 'input' => 0.05, 'output' => 0.10 ),
                'cohere'   => array( 'input' => 0.15, 'output' => 0.60 ),
            );
            $rates = isset( $provider_defaults[ $provider ] )
                ? $provider_defaults[ $provider ]
                : array( 'input' => 0.50, 'output' => 1.50 );
        }

        $input_cost  = ( $prompt_tokens / 1000000 ) * $rates['input'];
        $output_cost = ( $completion_tokens / 1000000 ) * $rates['output'];

        return round( $input_cost + $output_cost, 6 );
    }

    /**
     * Pricing table: per 1M tokens in USD.
     *
     * @return array Keyed by model slug.
     */
    private function get_pricing() {
        return array(
            'gpt-6-luna'                => array( 'input' => 0.1, 'output' => 0.5 ),
            'gpt-6.1-terra'             => array( 'input' => 1, 'output' => 5 ),
            'gpt-6.2-sol'               => array( 'input' => 2, 'output' => 10 ),
            'gpt-6.3-astra'             => array( 'input' => 8, 'output' => 40 ),
            'claude-haiku-5-5'          => array( 'input' => 0.1, 'output' => 0.5 ),
            'claude-sonnet-5-6'         => array( 'input' => 2, 'output' => 10 ),
            'claude-opus-5-6'           => array( 'input' => 4, 'output' => 20 ),
            'claude-haiku-4-5-20251001' => array( 'input' => 1, 'output' => 5 ),
            'claude-sonnet-4-6'         => array( 'input' => 3, 'output' => 15 ),
            'claude-opus-4-6'           => array( 'input' => 5, 'output' => 25 ),
            'gemini-3.5-flash-lite'     => array( 'input' => 0.3, 'output' => 2.5 ),
            'gemini-3.8-flash'          => array( 'input' => 1.5, 'output' => 7.5 ),
            'gemini-4-carbon'           => array( 'input' => 4, 'output' => 20 ),
            'mistral-small-latest'      => array( 'input' => 0.15, 'output' => 0.6 ),
            'mistral-medium-latest'     => array( 'input' => 1.5, 'output' => 7.5 ),
            'ministral-8b-latest'       => array( 'input' => 0.15, 'output' => 0.15 ),
            'mistral-large-4-0'         => array( 'input' => 0.7, 'output' => 2.1 ),
            'deepseek-flash'            => array( 'input' => 0.3, 'output' => 1.2 ),
            'deepseek-v4-pro'           => array( 'input' => 1.32, 'output' => 3.96 ),
            'openai/gpt-oss-120b'       => array( 'input' => 0.33, 'output' => 0.71 ),
            'openai/gpt-oss-20b'        => array( 'input' => 0.17, 'output' => 0.36 ),
            'command-r7b-12-2024'       => array( 'input' => 0.0375, 'output' => 0.15 ),
            'command-r-08-2024'         => array( 'input' => 0.15, 'output' => 0.6 ),
            'command-r-plus-08-2024'    => array( 'input' => 2.5, 'output' => 10 ),
            'command-a-03-2025'         => array( 'input' => 2.5, 'output' => 10 ),
        );
    }

    // -------------------------------------------------------------------------
    // Admin page
    // -------------------------------------------------------------------------

    /**
     * Print the "AI Usage and Costs" tab.
     */
    public function render_usage_page() {
        $today     = $this->get_today_stats();
        $month     = $this->get_month_stats();
        $rows      = $this->get_provider_breakdown();
        $providers = Authyo_AI_Utils::get_providers();
        $cost      = function ( $value ) {
            return '$' . number_format_i18n( (float) $value, 4 );
        };
        ?>
        <p class="description"><?php esc_html_e( 'Tokens are the units in which AI companies count text. 1000 tokens are about 750 English words. Costs are estimates from public list prices; your provider sends the real bill.', 'authyo-chatlead' ); ?></p>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Tokens per Day, Last 30 Days', 'authyo-chatlead' ); ?></h2>
            <div class="authyo-analytics-chart-container">
                <canvas id="authyo-chart-tokens" height="100"></canvas>
                <p class="authyo-no-data" hidden></p>
            </div>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Use and Costs', 'authyo-chatlead' ); ?></h2>
            <table class="widefat striped authyo-usage-table">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Period or provider', 'authyo-chatlead' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Requests', 'authyo-chatlead' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Tokens', 'authyo-chatlead' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Estimated cost (USD)', 'authyo-chatlead' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $lines = array(
                        array( __( 'Today', 'authyo-chatlead' ), $today ),
                        array( __( 'This month', 'authyo-chatlead' ), $month ),
                    );
                    foreach ( $rows as $row ) {
                        $name    = isset( $providers[ $row['provider'] ] ) ? $providers[ $row['provider'] ]['name'] : $row['provider'];
                        /* translators: %s: AI provider */
                        $lines[] = array( sprintf( __( '%s, in total', 'authyo-chatlead' ), $name ), $row );
                    }
                    foreach ( $lines as $line ) :
                        ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( $line[0] ); ?></th>
                            <td><?php echo esc_html( number_format_i18n( (int) $line[1]['requests'] ) ); ?></td>
                            <td><?php echo esc_html( number_format_i18n( (int) $line[1]['total_tokens'] ) ); ?></td>
                            <td><?php echo esc_html( $cost( $line[1]['estimated_cost'] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Normalise a stat row from DB — ensures all keys exist with numeric values.
     *
     * @param array|null $row Raw DB row.
     * @return array
     */
    private function normalise_stat_row( $row ) {
        $defaults = array(
            'prompt_tokens'     => 0,
            'completion_tokens' => 0,
            'total_tokens'      => 0,
            'estimated_cost'    => 0.0,
            'requests'          => 0,
        );

        if ( ! is_array( $row ) ) {
            return $defaults;
        }

        foreach ( $defaults as $key => $default ) {
            $row[ $key ] = isset( $row[ $key ] ) && $row[ $key ] !== null
                ? ( $key === 'estimated_cost' ? (float) $row[ $key ] : (int) $row[ $key ] )
                : $default;
        }

        return $row;
    }
}
