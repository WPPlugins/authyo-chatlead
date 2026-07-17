<?php
/**
 * Analytics Dashboard Module.
 *
 * Provides an Analytics admin page that aggregates data from existing
 * AI chatbot tables — no additional database tables are created here.
 *
 * @since      1.2.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Analytics {

    /**
     * REST namespace.
     *
     * @var string
     */
    private $namespace = 'authyo-chatlead/v1';

    /**
     * Admin page hook suffix.
     *
     * @var string
     */
    private $page_hook = '';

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
    // Admin menu & page
    // -------------------------------------------------------------------------

    /**
     * Register "Analytics" submenu under Authyo ChatLead.
     */
    public function add_admin_menu() {
        $this->page_hook = add_submenu_page(
            'authyo-chatlead',
            __( 'Analytics', 'authyo-chatlead' ),
            __( 'Analytics', 'authyo-chatlead' ),
            'manage_options',
            'authyo-chatlead-analytics',
            array( $this, 'render_analytics_page' )
        );
    }

    /**
     * Render the Analytics Dashboard admin page.
     */
    public function render_analytics_page() {
        ?>
        <div class="wrap authyo-analytics-wrap">
            <h1><?php esc_html_e( 'Analytics Dashboard', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Overview of chatbot performance, conversation trends, and response quality.', 'authyo-chatlead' ); ?></p>

            <!-- Date range selector -->
            <div class="authyo-analytics-date-range">
                <span class="authyo-analytics-date-label"><?php esc_html_e( 'Date range:', 'authyo-chatlead' ); ?></span>
                <button class="authyo-range-btn active" data-range="30">
                    <?php esc_html_e( 'Last 30 Days', 'authyo-chatlead' ); ?>
                </button>
                <button class="authyo-range-btn" data-range="7">
                    <?php esc_html_e( 'Last 7 Days', 'authyo-chatlead' ); ?>
                </button>
                <button class="authyo-range-btn" data-range="90">
                    <?php esc_html_e( 'Last 90 Days', 'authyo-chatlead' ); ?>
                </button>
            </div>

            <!-- Section 1: Overview stat cards -->
            <div class="authyo-analytics-cards" id="authyo-analytics-overview">
                <div class="authyo-analytics-card authyo-analytics-card-loading">
                    <div class="authyo-analytics-card-value" id="stat-total-conversations">—</div>
                    <div class="authyo-analytics-card-label"><?php esc_html_e( 'Total Conversations', 'authyo-chatlead' ); ?></div>
                </div>
                <div class="authyo-analytics-card authyo-analytics-card-loading">
                    <div class="authyo-analytics-card-value" id="stat-avg-messages">—</div>
                    <div class="authyo-analytics-card-label"><?php esc_html_e( 'Avg Messages / Chat', 'authyo-chatlead' ); ?></div>
                </div>
                <div class="authyo-analytics-card authyo-analytics-card-loading">
                    <div class="authyo-analytics-card-value" id="stat-fallback-rate">—</div>
                    <div class="authyo-analytics-card-label"><?php esc_html_e( 'Fallback Rate', 'authyo-chatlead' ); ?></div>
                </div>
                <div class="authyo-analytics-card authyo-analytics-card-loading">
                    <div class="authyo-analytics-card-value" id="stat-lead-conversion">—</div>
                    <div class="authyo-analytics-card-label"><?php esc_html_e( 'Lead Conversion', 'authyo-chatlead' ); ?></div>
                </div>
                <div class="authyo-analytics-card authyo-analytics-card-loading">
                    <div class="authyo-analytics-card-value" id="stat-satisfaction">—</div>
                    <div class="authyo-analytics-card-label"><?php esc_html_e( 'Satisfaction Rate', 'authyo-chatlead' ); ?></div>
                </div>
            </div>

            <!-- Section 2: Conversations Over Time -->
            <div class="authyo-analytics-section">
                <h2><?php esc_html_e( 'Conversations Over Time', 'authyo-chatlead' ); ?></h2>
                <div class="authyo-analytics-chart-container">
                    <canvas id="authyo-chart-conversations" height="100"></canvas>
                </div>
            </div>

            <!-- Section 3: Response Sources -->
            <div class="authyo-analytics-section authyo-analytics-two-col">
                <div class="authyo-analytics-col">
                    <h2><?php esc_html_e( 'Response Sources', 'authyo-chatlead' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Proportion of responses served by Parameters, Cache, or live AI API.', 'authyo-chatlead' ); ?></p>
                    <div class="authyo-analytics-chart-container authyo-analytics-chart-donut">
                        <canvas id="authyo-chart-sources"></canvas>
                    </div>
                </div>

                <!-- Section 5: Token Usage Trend -->
                <div class="authyo-analytics-col" id="authyo-tokens-section">
                    <h2><?php esc_html_e( 'Token Usage Trend', 'authyo-chatlead' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Daily token consumption for the selected period (requires Usage Tracker data).', 'authyo-chatlead' ); ?></p>
                    <div class="authyo-analytics-chart-container">
                        <canvas id="authyo-chart-tokens" height="120"></canvas>
                    </div>
                </div>
            </div>

            <!-- Section 4: Top Unanswered Questions -->
            <div class="authyo-analytics-section">
                <h2><?php esc_html_e( 'Top Unanswered Questions', 'authyo-chatlead' ); ?></h2>
                <p class="description"><?php esc_html_e( 'Questions visitors asked that the AI could not answer. Add these to your Knowledge Base to improve coverage.', 'authyo-chatlead' ); ?></p>
                <div id="authyo-top-gaps-table">
                    <p class="authyo-analytics-loading"><?php esc_html_e( 'Loading...', 'authyo-chatlead' ); ?></p>
                </div>
            </div>

        </div><!-- /.wrap -->

        <?php
        wp_localize_script( 'authyo-analytics', 'authyoAnalyticsParams', array(
            'restUrl' => esc_url_raw( rest_url( $this->namespace . '/ai/analytics' ) ),
            'nonce'   => wp_create_nonce( 'wp_rest' ),
            'i18n'    => array(
                'question'   => __( 'Question', 'authyo-chatlead' ),
                'count'      => __( 'Times Asked', 'authyo-chatlead' ),
                'last_seen'  => __( 'Last Seen', 'authyo-chatlead' ),
                'no_data'    => __( 'No unanswered questions recorded yet.', 'authyo-chatlead' ),
                'parameters' => __( 'Parameters', 'authyo-chatlead' ),
                'cache'      => __( 'Cache', 'authyo-chatlead' ),
                'ai_api'     => __( 'AI API', 'authyo-chatlead' ),
            ),
        ) );
    }

    // -------------------------------------------------------------------------
    // Asset enqueuing
    // -------------------------------------------------------------------------

    /**
     * Enqueue Chart.js, analytics JS, and CSS on the analytics page only.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( $hook ) {
        if ( $hook !== 'authyo-chatlead_page_authyo-chatlead-analytics' ) {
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

        // Analytics JS
        wp_enqueue_script(
            'authyo-analytics',
            AUTHYO_CHATLEAD_URL . 'admin/js/authyo-analytics.js',
            array( 'chartjs' ),
            AUTHYO_CHATLEAD_VERSION,
            true
        );

        // Analytics CSS
        wp_enqueue_style(
            'authyo-analytics',
            AUTHYO_CHATLEAD_URL . 'admin/css/authyo-analytics.css',
            array(),
            AUTHYO_CHATLEAD_VERSION
        );
    }

    // -------------------------------------------------------------------------
    // REST endpoint
    // -------------------------------------------------------------------------

    /**
     * Register the GET /ai/analytics REST endpoint.
     */
    public function register_rest_routes() {
        register_rest_route( $this->namespace . '/ai', '/analytics', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_analytics' ),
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
     * Handle GET /ai/analytics
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function rest_analytics( $request ) {
        $range = (int) $request->get_param( 'range' );
        if ( ! in_array( $range, array( 7, 30, 90 ), true ) ) {
            $range = 30;
        }

        return rest_ensure_response( array(
            'success'              => true,
            'overview'             => $this->get_overview( $range ),
            'conversations_chart'  => $this->get_conversations_chart( $range ),
            'sources_chart'        => $this->get_sources_chart( $range ),
            'top_gaps'             => $this->get_top_gaps(),
            'tokens_chart'         => $this->get_tokens_chart( $range ),
        ) );
    }

    // -------------------------------------------------------------------------
    // Data aggregation helpers
    // -------------------------------------------------------------------------

    /**
     * Overview metrics for the given day range.
     *
     * @param int $range Days to look back.
     * @return array
     */
    private function get_overview( $range ) {
        global $wpdb;

        $since = gmdate( 'Y-m-d', strtotime( "-{$range} days" ) );
        $overview = array(
            'total_conversations' => 0,
            'avg_messages'        => 0,
            'fallback_rate'       => 0,
            'lead_conversion'     => 0,
            'satisfaction_rate'   => 0,
        );

        $conv_table = $wpdb->prefix . 'authyo_ai_conversations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $conv_table ) ) !== $conv_table ) {
            return $overview;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(*) AS total, AVG(message_count) AS avg_messages, SUM(has_fallback) AS fallback_count, SUM(has_lead) AS lead_count, SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS positive_ratings, SUM(CASE WHEN rating IS NOT NULL THEN 1 ELSE 0 END) AS rated_count FROM {$conv_table} WHERE DATE(created_at) >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $since
            ),
            ARRAY_A
        );

        if ( $row ) {
            $total = (int) $row['total'];
            $overview['total_conversations'] = $total;
            $overview['avg_messages']        = $total > 0 ? round( (float) $row['avg_messages'], 1 ) : 0;
            $overview['fallback_rate']        = $total > 0
                ? round( ( (int) $row['fallback_count'] / $total ) * 100, 1 )
                : 0;
            $overview['lead_conversion']      = $total > 0
                ? round( ( (int) $row['lead_count'] / $total ) * 100, 1 )
                : 0;
            $rated = (int) $row['rated_count'];
            $overview['satisfaction_rate']    = $rated > 0
                ? round( ( (int) $row['positive_ratings'] / $rated ) * 100, 1 )
                : 0;
        }

        return $overview;
    }

    /**
     * Daily conversation counts for the chart.
     *
     * @param int $range Days to look back.
     * @return array Array of { date, count }
     */
    private function get_conversations_chart( $range ) {
        global $wpdb;

        $conv_table = $wpdb->prefix . 'authyo_ai_conversations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $conv_table ) ) !== $conv_table ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE(created_at) AS date, COUNT(*) AS count FROM {$conv_table} WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL %d DAY) GROUP BY DATE(created_at) ORDER BY date ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $range
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Response source breakdown: parameters vs cache vs AI.
     *
     * Uses hit_count from parameters table and response_cache table;
     * AI count is total conversations minus those two.
     *
     * @param int $range Days to look back (used for conversations total).
     * @return array { parameters, cache, ai }
     */
    private function get_sources_chart( $range ) {
        global $wpdb;

        $sources = array( 'parameters' => 0, 'cache' => 0, 'ai' => 0 );

        // Param hits
        $params_table = esc_sql( $wpdb->prefix . 'authyo_ai_parameters' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $params_table ) ) === $params_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
            $sources['parameters'] = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM {$params_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        // Cache hits
        $cache_table = esc_sql( $wpdb->prefix . 'authyo_ai_response_cache' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cache_table ) ) === $cache_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
            $sources['cache'] = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM {$cache_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        // AI: from usage log (chat requests)
        $usage_table = esc_sql( $wpdb->prefix . 'authyo_ai_usage_log' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $usage_table ) ) === $usage_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
            $sources['ai'] = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$usage_table} WHERE request_type = 'chat' AND date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $range
                )
            );
        }

        return $sources;
    }

    /**
     * Top unanswered / fallback questions.
     *
     * @param int $limit Max rows to return.
     * @return array
     */
    private function get_top_gaps( $limit = 20 ) {
        global $wpdb;

        $table = $wpdb->prefix . 'authyo_ai_fallback_questions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT question, frequency AS count, last_seen FROM {$table} ORDER BY frequency DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $limit
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Daily token usage for chart (from usage tracker if available).
     *
     * @param int $range Days to look back.
     * @return array Array of { date, tokens }
     */
    private function get_tokens_chart( $range ) {
        global $wpdb;

        $table = $wpdb->prefix . 'authyo_ai_usage_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT date, SUM(total_tokens) AS tokens FROM {$table} WHERE date >= DATE_SUB(CURDATE(), INTERVAL %d DAY) GROUP BY date ORDER BY date ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $range
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : array();
    }
}
