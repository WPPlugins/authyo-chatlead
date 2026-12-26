<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AI Webhook Notifier.
 *
 * Sends lead data as a JSON POST request to a configured webhook URL whenever
 * a lead is submitted. The visitor gets the answer first, so a slow receiver never
 * delays the chat. A lead that could not be sent is sent again later.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */
class Authyo_AI_Webhook {

    /**
     * Option key that holds the webhook URL.
     */
    const OPTION_KEY = 'authyo_ai_webhook_url';

    /**
     * User-Agent header sent with every webhook request.
     */
    const USER_AGENT = 'Authyo-ChatLead-Webhook/1.0';

    /**
     * WordPress only calls the ports 80, 443 and 8080. The owner entered this address,
     * so its own port is allowed too (n8n uses 5678). Addresses inside the
     * server's network stay blocked.
     *
     * @param string   $url  Webhook address.
     * @param callable $call Function that uses the address.
     * @return mixed Result of the function.
     */
    private static function with_port( $url, $call ) {
        $port  = (int) wp_parse_url( $url, PHP_URL_PORT );
        $allow = function ( $ports ) use ( $port ) {
            return $port ? array_merge( (array) $ports, array( $port ) ) : $ports;
        };
        add_filter( 'http_allowed_safe_ports', $allow );
        $result = $call();
        remove_filter( 'http_allowed_safe_ports', $allow );
        return $result;
    }

    /**
     * Whether WordPress will call this address.
     *
     * @param string $url Webhook address.
     * @return bool
     */
    public static function is_allowed( $url ) {
        return (bool) self::with_port( $url, function () use ( $url ) {
            return wp_http_validate_url( $url );
        } );
    }

    /**
     * Send a new lead without making the visitor wait for the other service.
     *
     * @param array $lead_data Lead fields, with lead_id.
     */
    public function send_later( $lead_data ) {
        if ( ! get_option( self::OPTION_KEY, '' ) ) {
            return;
        }
        $can_finish = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );
        if ( ! $can_finish && ! empty( $lead_data['lead_id'] ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
            // This server cannot answer the visitor first: send it in a request of its own
            wp_schedule_single_event( time(), 'authyo_ai_webhook_send', array( (int) $lead_data['lead_id'], 1 ) );
            add_action( 'shutdown', 'spawn_cron' );
            return;
        }
        add_action( 'shutdown', function () use ( $lead_data, $can_finish ) {
            if ( function_exists( 'fastcgi_finish_request' ) ) {
                fastcgi_finish_request();
            } elseif ( function_exists( 'litespeed_finish_request' ) ) {
                litespeed_finish_request();
            }
            $this->send( $lead_data, 1, $can_finish ? 15 : 5 );
        } );
    }

    /**
     * Send a saved lead, in the background. The event only knows the number of the lead.
     *
     * @param int $lead_id Lead.
     * @param int $attempt 1 for the first time.
     */
    public function send_saved( $lead_id, $attempt = 1 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}authyo_chatlead_leads WHERE id = %d", $lead_id ), ARRAY_A );
        if ( ! $row ) {
            return; // Deleted since then
        }
        foreach ( array( 'email_verified', 'phone_verified' ) as $name ) {
            $row[ $name ] = (int) $row[ $name ];
        }
        $meta = json_decode( (string) $row['meta_json'], true );
        unset( $row['id'], $row['lead_status'] );
        $this->send( array_merge( $row, array( 'lead_id' => (int) $lead_id, 'meta' => is_array( $meta ) ? $meta : array() ) ), (int) $attempt );
    }

    /**
     * Send a lead now. If that fails, try again later.
     *
     * @param array $lead_data Lead fields.
     * @param int   $attempt   1 for the first time.
     * @param int   $timeout   Seconds.
     * @return true|WP_Error
     */
    public function send( $lead_data, $attempt = 1, $timeout = 15 ) {
        $url = get_option( self::OPTION_KEY, '' );
        if ( empty( $url ) ) {
            return true;
        }
        $result = $this->post( esc_url_raw( $url ), $lead_data, $timeout );

        $problem = get_option( 'authyo_ai_webhook_problem' );
        $lost    = is_array( $problem ) && isset( $problem['lost'] ) ? (int) $problem['lost'] : 0;
        if ( ! is_wp_error( $result ) ) {
            if ( $problem && ! $lost ) {
                delete_option( 'authyo_ai_webhook_problem' );
            }
            return true;
        }

        // In minutes; the other service may be down for some time
        $waits = array( 5, 30, 180, 1440 );
        $again = ! empty( $lead_data['lead_id'] ) && isset( $waits[ $attempt - 1 ] );
        if ( $again ) {
            wp_schedule_single_event( time() + $waits[ $attempt - 1 ] * MINUTE_IN_SECONDS, 'authyo_ai_webhook_send', array( (int) $lead_data['lead_id'], $attempt + 1 ) );
        }
        update_option( 'authyo_ai_webhook_problem', array(
            'time'    => time(),
            'message' => mb_substr( sanitize_text_field( $result->get_error_message() ), 0, 300 ),
            'lost'    => $lost + ( $again ? 0 : 1 ),
        ), false );
        return $result;
    }

    /**
     * What the owner should know about the last leads, or ''.
     *
     * @return string
     */
    public static function get_problem() {
        $problem = get_option( 'authyo_ai_webhook_problem' );
        if ( ! is_array( $problem ) || ! isset( $problem['time'], $problem['message'], $problem['lost'] ) ) {
            return '';
        }
        $ago = human_time_diff( $problem['time'] );
        if ( $problem['lost'] ) {
            /* translators: 1: number of leads, 2: time, for example "5 minutes", 3: error message */
            return sprintf( _n( '%1$s lead could not be sent. It is safe under Leads. A successful test removes this note. Last problem %2$s ago: %3$s', '%1$s leads could not be sent. They are safe under Leads. A successful test removes this note. Last problem %2$s ago: %3$s', $problem['lost'], 'authyo-chatlead' ), number_format_i18n( $problem['lost'] ), $ago, $problem['message'] );
        }
        /* translators: 1: time, for example "5 minutes", 2: error message */
        return sprintf( __( 'Sending a lead failed %1$s ago and is tried again: %2$s', 'authyo-chatlead' ), $ago, $problem['message'] );
    }

    /**
     * Post data to the other service and check its answer.
     *
     * @param string $url     Webhook address.
     * @param array  $data    Data.
     * @param int    $timeout Seconds.
     * @return true|WP_Error
     */
    private function post( $url, $data, $timeout ) {
        $body = wp_json_encode( $data );
        if ( false === $body ) {
            return new WP_Error( 'json_encode_failed', __( 'The data could not be prepared.', 'authyo-chatlead' ) );
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'User-Agent'   => self::USER_AGENT,
        );
        // Add HMAC signature if a webhook secret is configured
        $webhook_secret = Authyo_AI_Utils::decrypt_key( get_option( 'authyo_ai_webhook_secret', '' ) );
        if ( ! empty( $webhook_secret ) ) {
            $headers['X-Authyo-Signature'] = hash_hmac( 'sha256', $body, $webhook_secret );
        }

        $args     = array(
            'timeout' => $timeout,
            'headers' => $headers,
            'body'    => $body,
        );
        $response = self::with_port( $url, function () use ( $url, $args ) {
            return wp_safe_remote_post( $url, $args );
        } );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );
        if ( $status_code >= 200 && $status_code < 300 ) {
            return true;
        }
        /* translators: %d: HTTP status code returned by the webhook endpoint */
        return new WP_Error( 'webhook_http_error', sprintf( __( 'Webhook returned HTTP status %d.', 'authyo-chatlead' ), $status_code ) );
    }

    /**
     * Send a test payload to a webhook URL and return the result.
     *
     * Unlike `send()`, this method is blocking so that the caller can inspect
     * the HTTP response and report success or failure to the admin.
     *
     * @param string $url The webhook URL to test.
     * @return true|WP_Error True on a 2xx response, WP_Error otherwise.
     */
    public function test( $url ) {
        $url = esc_url_raw( $url );

        if ( empty( $url ) ) {
            return new WP_Error( 'invalid_url', __( 'Webhook URL is empty or invalid.', 'authyo-chatlead' ) );
        }

        $test_payload = array(
            'event'      => 'test',
            'source'     => 'Authyo ChatLead',
            'timestamp'  => current_time( 'c' ),
            'lead'       => array(
                'name'    => 'Test Lead',
                'email'   => 'test@example.com',
                'message' => 'This is a test webhook payload from Authyo ChatLead.',
            ),
        );

        $result = $this->post( $url, $test_payload, 10 );
        if ( $result === true && $url === get_option( self::OPTION_KEY, '' ) ) {
            delete_option( 'authyo_ai_webhook_problem' );
        }
        return $result;
    }
}
