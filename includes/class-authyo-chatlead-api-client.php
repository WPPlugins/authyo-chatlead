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
        $client_secret = $this->decrypt($client_secret_enc);
        $app_id = get_option('authyo_chatlead_app_id');

        if (empty($client_id) || empty($client_secret)) {
            return new WP_Error('missing_credentials', __('Authyo Credentials missing.', 'authyo-chatlead'));
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'clientId' => $client_id,
            'clientSecret' => $client_secret,
            'appId' => $app_id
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
            $args['body'] = json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code >= 400) {
            $msg = isset($data['message']) ? $data['message'] : __('API Error', 'authyo-chatlead');
            // Increased length to capture full validation errors
            $extended_msg = $msg . " (Status: $code)";
            return new WP_Error('api_error', $extended_msg, array('status' => $code, 'body' => $body));
        }

        return $data;
    }

    /**
     * Decrypt the secret.
     *
     * @param string $value Base64 encoded encrypted string with IV appended.
     * @return string|false Decrypted string or false.
     */
    private function decrypt($value)
    {
        if (empty($value)) {
            return false;
        }

        $parts = explode('::', base64_decode($value), 2);

        if (count($parts) !== 2) {
            return false;
        }

        $encrypted_data = $parts[0];
        $iv = $parts[1];

        // Try normalized key first (new format)
        $key = substr(hash('sha256', wp_salt('auth'), true), 0, 32);
        $result = openssl_decrypt($encrypted_data, 'aes-256-cbc', $key, 0, $iv);

        if ($result !== false) {
            return $result;
        }

        // Fallback: try legacy key (raw wp_salt) for secrets encrypted before v1.0.4
        $legacy_key = wp_salt('auth');
        return openssl_decrypt($encrypted_data, 'aes-256-cbc', $legacy_key, 0, $iv);
    }
}
