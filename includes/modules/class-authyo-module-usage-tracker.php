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

    /**
     * Admin page hook suffix.
     *
     * @var string
     */
    private $page_hook = '';

    /**
     * REST namespace.
     *
     * @var string
     */
    private $namespace = 'authyo-chatlead/v1';

    /**
     * Register all hooks via the plugin loader.
     *
     * @param Authyo_ChatLead_Loader $loader The plugin loader instance.
     */
    public function init( $loader ) {
        $loader->add_action( 'admin_menu',            $this, 'add_admin_menu' );
        $loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets' );
        $loader->add_action( 'rest_api_init',         $this, 'register_rest_routes' );
    }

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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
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
     *     @type string $request_type      'chat', 'parameter_format', or 'test'.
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

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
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

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(prompt_tokens)     AS prompt_tokens,
                    SUM(completion_tokens) AS completion_tokens,
                    SUM(total_tokens)      AS total_tokens,
                    SUM(estimated_cost)    AS estimated_cost,
                    COUNT(*)               AS requests
                FROM {$table}
                WHERE date = %s",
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

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(prompt_tokens)     AS prompt_tokens,
                    SUM(completion_tokens) AS completion_tokens,
                    SUM(total_tokens)      AS total_tokens,
                    SUM(estimated_cost)    AS estimated_cost,
                    COUNT(*)               AS requests
                FROM {$table}
                WHERE date BETWEEN %s AND %s",
                $month_start,
                $month_end
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return $this->normalise_stat_row( $row );
    }

    /**
     * Get daily breakdown for the last N days.
     *
     * @param int $days Number of days to look back.
     * @return array Array of { date, total_tokens, estimated_cost, requests }
     */
    public function get_daily_stats( $days = 30 ) {
        global $wpdb;

        $days  = absint( $days );
        $table = esc_sql( $wpdb->prefix . self::TABLE );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    date,
                    SUM(total_tokens)   AS total_tokens,
                    SUM(estimated_cost) AS estimated_cost,
                    COUNT(*)            AS requests
                FROM {$table}
                WHERE date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
                GROUP BY date
                ORDER BY date ASC",
                $days
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Get provider-level breakdown (for pie/donut chart).
     *
     * @return array Array of { provider, total_tokens, estimated_cost, requests }
     */
    public function get_provider_breakdown() {
        global $wpdb;

        $table = esc_sql( $wpdb->prefix . self::TABLE );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            "SELECT
                provider,
                SUM(total_tokens)   AS total_tokens,
                SUM(estimated_cost) AS estimated_cost,
                COUNT(*)            AS requests
            FROM {$table}
            GROUP BY provider
            ORDER BY total_tokens DESC",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Calculate tokens saved by response cache hits and parameter hits.
     *
     * Approximates savings: each cache/parameter hit avoids an average AI
     * request. We use the average tokens-per-request from the usage log as
     * the saving per hit.
     *
     * @return array { cache_hits, param_hits, tokens_saved_cache, tokens_saved_params }
     */
    public function get_savings_stats() {
        global $wpdb;

        $savings = array(
            'cache_hits'          => 0,
            'param_hits'          => 0,
            'tokens_saved_cache'  => 0,
            'tokens_saved_params' => 0,
        );

        // Average tokens per real AI request (for estimation)
        $usage_table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $avg = (float) $wpdb->get_var(
            "SELECT AVG(total_tokens) FROM {$usage_table} WHERE request_type = 'chat'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
        $avg_tokens = $avg > 0 ? $avg : 500; // sensible default

        // Cache hits
        $cache_table = esc_sql( $wpdb->prefix . 'authyo_ai_response_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time table existence check; not cacheable
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $cache_table ) ) === $cache_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
            $cache_hits = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM {$cache_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $savings['cache_hits']         = $cache_hits;
            $savings['tokens_saved_cache'] = (int) round( $cache_hits * $avg_tokens );
        }

        // Parameter hits
        $params_table = esc_sql( $wpdb->prefix . 'authyo_ai_parameters' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time table existence check; not cacheable
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $params_table ) ) === $params_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
            $param_hits = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM {$params_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $savings['param_hits']          = $param_hits;
            $savings['tokens_saved_params'] = (int) round( $param_hits * $avg_tokens );
        }

        return $savings;
    }

    // -------------------------------------------------------------------------
    // Cost estimation
    // -------------------------------------------------------------------------

    /**
     * Estimate USD cost for a request.
     *
     * Pricing is per 1 million tokens (approximate public rates at launch).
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
                'claude'   => array( 'input' => 3.00, 'output' => 15.00 ),
                'gemini'   => array( 'input' => 0.10, 'output' => 0.40 ),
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
            'gpt-4o-mini'                   => array( 'input' => 0.15,  'output' => 0.60 ),
            'gpt-4o'                         => array( 'input' => 2.50,  'output' => 10.00 ),
            'gpt-4.1-nano'                   => array( 'input' => 0.10,  'output' => 0.40 ),
            'gpt-4.1-mini'                   => array( 'input' => 0.40,  'output' => 1.60 ),
            'gpt-4.1'                        => array( 'input' => 2.00,  'output' => 8.00 ),
            'claude-haiku-4-5-20251001'      => array( 'input' => 0.80,  'output' => 4.00 ),
            'claude-sonnet-4-6'              => array( 'input' => 3.00,  'output' => 15.00 ),
            'claude-opus-4-6'                => array( 'input' => 15.00, 'output' => 75.00 ),
            'mistral-small-latest'           => array( 'input' => 0.10,  'output' => 0.30 ),
            'mistral-large-latest'           => array( 'input' => 2.00,  'output' => 6.00 ),
            'deepseek-chat'                  => array( 'input' => 0.27,  'output' => 1.10 ),
            'gemini-2.0-flash'               => array( 'input' => 0.10,  'output' => 0.40 ),
        );
    }

    // -------------------------------------------------------------------------
    // Admin menu & page
    // -------------------------------------------------------------------------

    /**
     * Register "Usage & Costs" submenu under Authyo ChatLead.
     */
    public function add_admin_menu() {
        $this->page_hook = add_submenu_page(
            'authyo-chatlead',
            __( 'Usage & Costs', 'authyo-chatlead' ),
            __( 'Usage & Costs', 'authyo-chatlead' ),
            'manage_options',
            'authyo-chatlead-usage',
            array( $this, 'render_usage_page' )
        );
    }

    /**
     * Render the Usage & Costs admin page.
     */
    public function render_usage_page() {
        $today_stats    = $this->get_today_stats();
        $month_stats    = $this->get_month_stats();
        $savings        = $this->get_savings_stats();
        $provider_rows  = $this->get_provider_breakdown();
        ?>
        <div class="wrap authyo-usage-wrap">
            <h1><?php esc_html_e( 'Usage & Costs', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Track AI API token consumption and estimated spend across all providers.', 'authyo-chatlead' ); ?></p>

            <!-- Overview stat cards -->
            <div class="authyo-usage-cards">

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-blue">&#128260;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value"><?php echo esc_html( number_format_i18n( (int) $today_stats['total_tokens'] ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( "Today's Tokens", 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-green">&#36;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value">$<?php echo esc_html( number_format( (float) $today_stats['estimated_cost'], 4 ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( "Today's Cost", 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-purple">&#128200;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value"><?php echo esc_html( number_format_i18n( (int) $month_stats['total_tokens'] ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( 'Month Tokens', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-orange">&#128176;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value">$<?php echo esc_html( number_format( (float) $month_stats['estimated_cost'], 4 ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( 'Month Cost', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-teal">&#128190;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value"><?php echo esc_html( number_format_i18n( (int) $savings['tokens_saved_cache'] ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( 'Saved by Cache', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

                <div class="authyo-usage-card">
                    <div class="authyo-usage-card-icon authyo-card-yellow">&#9889;</div>
                    <div class="authyo-usage-card-body">
                        <div class="authyo-usage-card-value"><?php echo esc_html( number_format_i18n( (int) $savings['tokens_saved_params'] ) ); ?></div>
                        <div class="authyo-usage-card-label"><?php esc_html_e( 'Saved by Params', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>

            </div><!-- /.authyo-usage-cards -->

            <!-- Daily usage chart (last 30 days) -->
            <div class="authyo-usage-section">
                <h2><?php esc_html_e( 'Daily Token Usage — Last 30 Days', 'authyo-chatlead' ); ?></h2>
                <div class="authyo-usage-chart-container">
                    <canvas id="authyo-usage-chart-daily" height="100"></canvas>
                </div>
            </div>

            <!-- Provider breakdown table -->
            <div class="authyo-usage-section">
                <h2><?php esc_html_e( 'Provider Breakdown', 'authyo-chatlead' ); ?></h2>
                <?php if ( empty( $provider_rows ) ) : ?>
                    <p class="description"><?php esc_html_e( 'No usage data recorded yet. Usage is logged automatically when AI API calls are made.', 'authyo-chatlead' ); ?></p>
                <?php else : ?>
                <table class="wp-list-table widefat fixed striped authyo-usage-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Provider', 'authyo-chatlead' ); ?></th>
                            <th><?php esc_html_e( 'Requests', 'authyo-chatlead' ); ?></th>
                            <th><?php esc_html_e( 'Total Tokens', 'authyo-chatlead' ); ?></th>
                            <th><?php esc_html_e( 'Est. Cost (USD)', 'authyo-chatlead' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $provider_rows as $row ) : ?>
                        <tr>
                            <td><strong><?php echo esc_html( ucfirst( $row['provider'] ) ); ?></strong></td>
                            <td><?php echo esc_html( number_format_i18n( (int) $row['requests'] ) ); ?></td>
                            <td><?php echo esc_html( number_format_i18n( (int) $row['total_tokens'] ) ); ?></td>
                            <td>$<?php echo esc_html( number_format( (float) $row['estimated_cost'], 4 ) ); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <div class="authyo-usage-section authyo-usage-note">
                <p class="description">
                    <span class="dashicons dashicons-info"></span>
                    <?php esc_html_e( 'Cost estimates are based on public list prices (per 1M tokens). Actual billing from your provider may differ due to discounts, taxes, or rate changes.', 'authyo-chatlead' ); ?>
                </p>
            </div>
        </div><!-- /.wrap -->

        <?php
        wp_add_inline_script( 'chartjs',
            'window.authyoUsageData = ' . wp_json_encode( array(
                'restUrl' => esc_url_raw( rest_url( $this->namespace . '/ai/usage-stats' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
            ) ) . ';',
            'before'
        );
    }

    // -------------------------------------------------------------------------
    // Asset enqueuing
    // -------------------------------------------------------------------------

    /**
     * Enqueue Chart.js and the usage-tracker JS/CSS on the usage page only.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( $hook ) {
        if ( $hook !== 'authyo-chatlead_page_authyo-chatlead-usage' ) {
            return;
        }

        // Chart.js (bundled locally)
        wp_enqueue_script(
            'chartjs',
            AUTHYO_CHATLEAD_URL . 'admin/js/vendor/chart.umd.min.js',
            array(),
            '4.4.0',
            true
        );

        // Inline usage chart script (no separate file needed)
        wp_add_inline_script( 'chartjs', $this->get_inline_usage_js(), 'after' );

        // Shared analytics CSS covers usage page too
        wp_enqueue_style(
            'authyo-analytics',
            AUTHYO_CHATLEAD_URL . 'admin/css/authyo-analytics.css',
            array(),
            AUTHYO_CHATLEAD_VERSION
        );
    }

    /**
     * Returns the inline JS that renders the daily usage chart.
     *
     * @return string JavaScript snippet.
     */
    private function get_inline_usage_js() {
        return <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.authyoUsageData === 'undefined') return;

    var data = window.authyoUsageData;

    fetch(data.restUrl, {
        headers: {
            'X-WP-Nonce': data.nonce,
            'Content-Type': 'application/json'
        }
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
        if (!res || !res.daily_stats) return;

        var labels  = res.daily_stats.map(function (d) { return d.date; });
        var tokens  = res.daily_stats.map(function (d) { return parseInt(d.total_tokens, 10) || 0; });

        var ctx = document.getElementById('authyo-usage-chart-daily');
        if (!ctx) return;

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Tokens',
                    data: tokens,
                    backgroundColor: 'rgba(34, 113, 177, 0.7)',
                    borderColor: '#2271b1',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (v) {
                                return v >= 1000 ? (v / 1000).toFixed(1) + 'k' : v;
                            }
                        }
                    }
                }
            }
        });
    })
    .catch(function (e) { console.warn('Authyo usage chart error', e); });
});
JS;
    }

    // -------------------------------------------------------------------------
    // REST endpoint
    // -------------------------------------------------------------------------

    /**
     * Register the GET /ai/usage-stats REST endpoint.
     */
    public function register_rest_routes() {
        register_rest_route( $this->namespace . '/ai', '/usage-stats', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_usage_stats' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );
    }

    /**
     * Admin permission check.
     *
     * @param WP_REST_Request $request The request.
     * @return bool|WP_Error
     */
    public function check_admin( $request ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $nonce = $request->get_header( 'X-WP-Nonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error( 'rest_forbidden', __( 'Nonce verification failed.', 'authyo-chatlead' ), array( 'status' => 403 ) );
        }

        return true;
    }

    /**
     * Handle GET /ai/usage-stats — returns daily stats, provider breakdown, savings.
     *
     * @return WP_REST_Response
     */
    public function rest_usage_stats() {
        return rest_ensure_response( array(
            'success'            => true,
            'daily_stats'        => $this->get_daily_stats( 30 ),
            'provider_breakdown' => $this->get_provider_breakdown(),
            'savings'            => $this->get_savings_stats(),
            'today'              => $this->get_today_stats(),
            'month'              => $this->get_month_stats(),
        ) );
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
