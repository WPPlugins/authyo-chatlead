<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AI Webhook Notifier.
 *
 * Sends lead data as a JSON POST request to a configured webhook URL whenever
 * a lead is submitted. The request is non-blocking so it never delays the
 * visitor's experience.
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
     * Send lead data to the configured webhook URL.
     *
     * The request is fired in a non-blocking fashion (the response is never
     * read) so the lead-submission flow is not delayed by network latency or
     * a slow third-party endpoint.
     *
     * @param array $lead_data Associative array of lead fields to transmit.
     * @return void
     */
    public function send( $lead_data ) {
        $webhook_url = get_option( self::OPTION_KEY, '' );

        if ( empty( $webhook_url ) ) {
            return;
        }

        $webhook_url = esc_url_raw( $webhook_url );

        $body = wp_json_encode( $lead_data );
        if ( false === $body ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( '[Authyo Webhook] Failed to JSON-encode lead data.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return;
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'User-Agent'   => self::USER_AGENT,
        );

        // Add HMAC signature if a webhook secret is configured
        $webhook_secret = get_option( 'authyo_ai_webhook_secret', '' );
        if ( ! empty( $webhook_secret ) ) {
            $headers['X-Authyo-Signature'] = hash_hmac( 'sha256', $body, $webhook_secret );
        }

        $args = array(
            'method'   => 'POST',
            'timeout'  => 10,
            'blocking' => false,
            'headers'  => $headers,
            'body'     => $body,
        );

        $response = wp_remote_post( $webhook_url, $args );

        // When blocking is false wp_remote_post returns true on success or a
        // WP_Error on failure (e.g. invalid URL). Log errors in debug mode.
        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    sprintf(
                        '[Authyo Webhook] Error sending to %s: %s',
                        $webhook_url,
                        $response->get_error_message()
                    )
                );
            }
        }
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

        $body = wp_json_encode( $test_payload );
        if ( false === $body ) {
            return new WP_Error( 'json_encode_failed', __( 'Failed to encode test payload.', 'authyo-chatlead' ) );
        }

        $test_headers = array(
            'Content-Type' => 'application/json',
            'User-Agent'   => self::USER_AGENT,
        );

        // Add HMAC signature if a webhook secret is configured
        $webhook_secret = get_option( 'authyo_ai_webhook_secret', '' );
        if ( ! empty( $webhook_secret ) ) {
            $test_headers['X-Authyo-Signature'] = hash_hmac( 'sha256', $body, $webhook_secret );
        }

        $args = array(
            'method'  => 'POST',
            'timeout' => 10,
            'headers' => $test_headers,
            'body'    => $body,
        );

        $response = wp_remote_post( $url, $args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code( $response );

        if ( $status_code >= 200 && $status_code < 300 ) {
            return true;
        }

        return new WP_Error(
            'webhook_http_error',
            sprintf(
                /* translators: %d: HTTP status code returned by the webhook endpoint */
                __( 'Webhook returned HTTP status %d.', 'authyo-chatlead' ),
                $status_code
            )
        );
    }
}
