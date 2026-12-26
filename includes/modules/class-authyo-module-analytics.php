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
     * Register all hooks via the plugin loader.
     *
     * @param Authyo_ChatLead_Loader $loader The plugin loader instance.
     */
    public function init( $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
    }

    // -------------------------------------------------------------------------
    // Admin page
    // -------------------------------------------------------------------------

    /**
     * Load the charts for the Analytics page.
     */
    public static function enqueue() {
        wp_enqueue_style( 'authyo-analytics', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-analytics.css', array(), AUTHYO_CHATLEAD_VERSION );
        wp_enqueue_script( 'authyo-chatlead-chartjs', AUTHYO_CHATLEAD_URL . 'admin/js/vendor/chart.umd.min.js', array(), '4.4.0', true );
        wp_enqueue_script( 'authyo-analytics', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-analytics.js', array( 'jquery', 'authyo-chatlead-chartjs' ), AUTHYO_CHATLEAD_VERSION, true );
        wp_localize_script( 'authyo-analytics', 'authyoAnalyticsParams', array(
            'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
            'nonce'   => wp_create_nonce( 'wp_rest' ),
            'i18n'    => array(
                'question'  => __( 'Question', 'authyo-chatlead' ),
                'count'     => __( 'Times asked', 'authyo-chatlead' ),
                'last_seen' => __( 'Last asked', 'authyo-chatlead' ),
                'delete'    => __( 'Delete', 'authyo-chatlead' ),
                /* translators: 1: number of questions that are shown, 2: number of all questions */
                'more_gaps' => __( 'The %1$s questions asked most, of %2$s in total. When you delete one, the next one appears.', 'authyo-chatlead' ),
                'no_data'   => __( 'No data yet. It appears after the first chats.', 'authyo-chatlead' ),
                'no_gaps'   => __( 'None. The AI had an answer to every question so far.', 'authyo-chatlead' ),
                'error'     => __( 'The data could not be loaded. Please reload the page.', 'authyo-chatlead' ),
                'chats'     => __( 'Chats', 'authyo-chatlead' ),
                'tokens'    => __( 'Tokens', 'authyo-chatlead' ),
                'parameter' => __( 'Fixed answers', 'authyo-chatlead' ),
                'cache'     => __( 'Saved answers used again', 'authyo-chatlead' ),
                'ai'        => __( 'New answers from the AI', 'authyo-chatlead' ),
            ),
        ) );
    }

    /**
     * Print the "Overview" tab.
     */
    public function render_analytics_page() {
        $figures = array(
            'total_conversations' => array( __( 'Chats', 'authyo-chatlead' ), '' ),
            'avg_messages'        => array( __( 'Messages per chat', 'authyo-chatlead' ), '' ),
            'fallback_rate'       => array( __( 'Chats with a question the AI could not answer', 'authyo-chatlead' ), '%' ),
            'lead_conversion'     => array( __( 'Chats that became a lead', 'authyo-chatlead' ), '%' ),
            'satisfaction_rate'   => array( __( 'Good ratings, of the chats that were rated', 'authyo-chatlead' ), '%' ),
        );
        $ranges  = array(
            7  => __( 'Last 7 days', 'authyo-chatlead' ),
            30 => __( 'Last 30 days', 'authyo-chatlead' ),
            90 => __( 'Last 90 days', 'authyo-chatlead' ),
        );
        ?>
        <div class="authyo-analytics-date-range" role="group" aria-label="<?php esc_attr_e( 'Period', 'authyo-chatlead' ); ?>">
            <?php foreach ( $ranges as $days => $label ) : ?>
                <button type="button" class="button authyo-range-btn" data-range="<?php echo esc_attr( $days ); ?>" aria-pressed="<?php echo 30 === $days ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
            <?php endforeach; ?>
        </div>
        <div class="notice notice-error inline" id="authyo-analytics-error" hidden><p></p></div>

        <dl class="authyo-figures" id="authyo-analytics-overview" aria-live="polite">
            <?php foreach ( $figures as $key => $figure ) : ?>
                <div>
                    <dt><?php echo esc_html( $figure[0] ); ?></dt>
                    <dd data-figure="<?php echo esc_attr( $key ); ?>" data-unit="<?php echo esc_attr( $figure[1] ); ?>">...</dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Questions the AI Could Not Answer', 'authyo-chatlead' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Add the answers to your knowledge base, then delete the question here. It comes back if the AI still has no answer.', 'authyo-chatlead' ); ?>
                <a href="<?php echo esc_url( Authyo_Admin_Pages::url( 'knowledge' ) ); ?>"><?php esc_html_e( 'Add content', 'authyo-chatlead' ); ?></a>
            </p>
            <div id="authyo-top-gaps-table"></div>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Chats per Day', 'authyo-chatlead' ); ?></h2>
            <div class="authyo-analytics-chart-container">
                <canvas id="authyo-chart-conversations" height="100"></canvas>
                <p class="authyo-no-data" hidden></p>
            </div>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Where the Answers Came From', 'authyo-chatlead' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Fixed answers and saved answers cost little or nothing.', 'authyo-chatlead' ); ?></p>
            <div class="authyo-analytics-chart-container">
                <canvas id="authyo-chart-sources" height="60"></canvas>
                <p class="authyo-no-data" hidden></p>
            </div>
        </div>
        <?php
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
            'tokens_chart'         => $this->get_tokens_chart( 30 ),
        ) + self::get_gaps() );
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

        // null: nothing to calculate from yet
        $overview = array(
            'total_conversations' => 0,
            'avg_messages'        => null,
            'fallback_rate'       => null,
            'lead_conversion'     => null,
            'satisfaction_rate'   => null,
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS total, AVG(message_count) AS avg_messages, SUM(has_fallback) AS fallback_count, SUM(has_lead) AS lead_count, SUM(rating = 1) AS positive_ratings, COUNT(rating) AS rated_count FROM {$wpdb->prefix}authyo_ai_conversations WHERE created_at >= %s",
            self::first_day( $range )
        ), ARRAY_A );

        if ( $row ) {
            $total = (int) $row['total'];
            $overview['total_conversations'] = $total;
            $share = function ( $part, $all ) {
                return $all > 0 ? round( (int) $part / $all * 100, 1 ) : null;
            };
            $overview['avg_messages']      = $total > 0 ? round( (float) $row['avg_messages'], 1 ) : null;
            $overview['fallback_rate']     = $share( $row['fallback_count'], $total );
            $overview['lead_conversion']   = $share( $row['lead_count'], $total );
            $overview['satisfaction_rate'] = $share( $row['positive_ratings'], (int) $row['rated_count'] );
        }

        return $overview;
    }

    /**
     * First day of the period, in the time zone of the site.
     *
     * @param int $range Number of days, today included.
     * @return string
     */
    private static function first_day( $range ) {
        return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $range - 1 ) . ' days' ) );
    }

    /**
     * One number per day, also for the days without any.
     *
     * @param int   $range Number of days.
     * @param array $rows  Rows with day and number.
     * @return array Rows with day and number.
     */
    private static function fill_days( $range, $rows ) {
        $numbers = array_column( (array) $rows, 'number', 'day' );
        $days    = array();
        for ( $i = 0; $i < $range && $numbers; $i++ ) {
            $day    = gmdate( 'Y-m-d', strtotime( self::first_day( $range ) . " +{$i} days" ) );
            $days[] = array(
                'day'    => date_i18n( 'j M', strtotime( $day ) ),
                'number' => (int) ( $numbers[ $day ] ?? 0 ),
            );
        }
        return $days;
    }

    /**
     * Chats per day.
     *
     * @param int $range Number of days.
     * @return array
     */
    private function get_conversations_chart( $range ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return self::fill_days( $range, $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(created_at) AS day, COUNT(*) AS number FROM {$wpdb->prefix}authyo_ai_conversations WHERE created_at >= %s GROUP BY DATE(created_at)",
            self::first_day( $range )
        ), ARRAY_A ) );
    }

    /**
     * Number of answers by where they came from.
     *
     * @param int $range Number of days.
     * @return array With the keys parameter, cache and ai.
     */
    private function get_sources_chart( $range ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $rows   = $wpdb->get_results( $wpdb->prepare(
            "SELECT request_type, COUNT(*) AS number FROM {$wpdb->prefix}authyo_ai_usage_log WHERE date >= %s GROUP BY request_type",
            self::first_day( $range )
        ), ARRAY_A );
        $counts = array_column( (array) $rows, 'number', 'request_type' );
        return array(
            'parameter' => (int) ( $counts['parameter'] ?? 0 ),
            'cache'     => (int) ( $counts['cache'] ?? 0 ),
            'ai'        => (int) ( $counts['chat'] ?? 0 ),
        );
    }

    /**
     * AI tokens per day.
     *
     * @param int $range Number of days.
     * @return array
     */
    private function get_tokens_chart( $range ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return self::fill_days( $range, $wpdb->get_results( $wpdb->prepare(
            "SELECT date AS day, SUM(total_tokens) AS number FROM {$wpdb->prefix}authyo_ai_usage_log WHERE provider <> '' AND date >= %s GROUP BY date",
            self::first_day( $range )
        ), ARRAY_A ) );
    }

    /**
     * Questions without an answer, most asked first, and how many there are in total.
     *
     * @return array With the keys top_gaps and gaps_total.
     */
    public static function get_gaps() {
        $format  = get_option( 'date_format' );
        $tracker = new Authyo_AI_Fallback_Tracker();
        $gaps    = array_map( function ( $row ) use ( $format ) {
            return array(
                'id'        => (int) $row['id'],
                'question'  => $row['question'],
                'count'     => (int) $row['hit_count'],
                'last_seen' => mysql2date( $format, $row['last_asked'] ),
            );
        }, $tracker->get_top_gaps( 20 ) );
        return array( 'top_gaps' => $gaps, 'gaps_total' => $tracker->count_unresolved() );
    }
}
