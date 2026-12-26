<?php

/**
 * Handles communication with the Authyo API.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Authyo_ChatLead_Api_Client
{

    private $api_base = 'https://app.authyo.io/api/v1';

    /**
     * Send OTP via Authyo API.
     *
     * @param string $to       Email or Phone (with country code).
     * @param string $auth_way 'email', 'sms', 'whatsapp', 'voicecall'.
     * @param int    $length   OTP Length.
     * @param int    $expiry   Expiry in seconds.
     * @return array|WP_Error Response body or error.
     */
    public function send_otp($to, $auth_way = 'email', $length = 6, $expiry = 300)
    {
        $endpoint = '/auth/sendotp';
        $body = array(
            'to' => $to,
            'authWay' => $auth_way,
            'otpLength' => $length,
            'expiry' => $expiry
        );

        return $this->make_request($endpoint, $body, 'POST');
    }

    /**
     * Verify OTP via Authyo API.
     *
     * @param string $to       Email or Phone.
     * @param string $otp      The OTP code.
     * @param string $auth_way 'email', 'sms', etc.
     * @param string $maskId   The maskId from send_otp response.
     * @return array|WP_Error Response body or error.
     */
    public function verify_otp($to, $otp, $auth_way = 'email', $maskId = null)
    {
        $endpoint = '/auth/verifyotp';
        $body = array(
            'to' => $to,
            'otp' => $otp,
            'authWay' => $auth_way
        );

        if ($maskId) {
            $body['maskId'] = $maskId;
        }

        return $this->make_request($endpoint, $body, 'POST');
    }

    /**
     * Make the HTTP request.
     *
     * @param string $endpoint
     * @param array  $body
     * @param string $method
     * @param array  $extra_headers
     * @return array|WP_Error
     */
    private function make_request($endpoint, $body, $method = 'POST', $extra_headers = [])
    {
        $url = $this->api_base . $endpoint;

        $client_id = get_option('authyo_chatlead_client_id');
        $client_secret_enc = get_option('authyo_chatlead_client_secret');
        $client_secret = Authyo_AI_Utils::decrypt_key($client_secret_enc);

        if (empty($client_id) || empty($client_secret)) {
            return new WP_Error('missing_credentials', __('Authyo Credentials missing.', 'authyo-chatlead'));
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'clientId' => $client_id,
            'clientSecret' => $client_secret,
            'origin' => home_url(),
        );

        if (!empty($extra_headers)) {
            $headers = array_merge($headers, $extra_headers);
        }

        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => 15,
        );

        if ($method === 'GET') {
            $url = add_query_arg($body, $url);
        } else {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code >= 400) {
            $msg = isset($data['message']) && is_string($data['message']) ? $data['message'] : __('API Error', 'authyo-chatlead');
            return new WP_Error('api_error', $msg . " (Status: $code)", array('status' => $code));
        }
        if (!is_array($data)) {
            return new WP_Error('bad_reply', __('Authyo sent a reply that could not be read.', 'authyo-chatlead'));
        }

        return $data;
    }
}
