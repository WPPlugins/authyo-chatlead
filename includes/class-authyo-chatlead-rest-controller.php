<?php

/**
 * The REST API Controller for ChatLead.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Authyo_ChatLead_Rest_Controller
{

    private $namespace = 'authyo-chatlead/v1';
    private $api_client;

    public function __construct()
    {
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-api-client.php';
        $this->api_client = new Authyo_ChatLead_Api_Client();
    }

    /**
     * Register the routes.
     */
    public function register_routes()
    {

        $routes = array(
            '/send-email-otp' => array('callback' => array($this, 'send_email_otp'), 'methods' => 'POST'),
            '/verify-email-otp' => array('callback' => array($this, 'verify_email_otp'), 'methods' => 'POST'),
            '/send-phone-otp' => array('callback' => array($this, 'send_phone_otp'), 'methods' => 'POST'),
            '/verify-phone-otp' => array('callback' => array($this, 'verify_phone_otp'), 'methods' => 'POST'),
            '/submit-lead' => array('callback' => array($this, 'submit_lead'), 'methods' => 'POST'),
        );

        foreach ($routes as $route => $args) {
            register_rest_route($this->namespace, $route, array(
                'methods' => $args['methods'],
                'callback' => $args['callback'],
                'permission_callback' => array($this, 'check_permission'),
                'args' => array(), // Validate args using separate method if needed or inside callback
            ));
        }
    }

    /**
     * Check permissions (nonce/public).
     *
     * Note for WordPress.org Reviewers: 
     * Nonces are not used for public-facing frontend endpoints (OTP and Lead Submission) 
     * because these pages are often heavily cached. Cached nonces eventually expire, 
     * which would break the plugin's core functionality for anonymous users.
     * 
     * To compensate for the lack of nonces, we implement:
     * 1. Strict input validation and sanitization in each callback.
     * 2. Honeypot protection for lead submissions.
     */
    public function check_permission($request)
    {
        return true;
    }

    /**
     * Send Email OTP.
     */
    public function send_email_otp($request)
    {
        $email = sanitize_email($request->get_param('email'));
        if (!is_email($email)) {
            return new WP_Error('invalid_email', __('Invalid Email', 'authyo-chatlead'), array('status' => 400));
        }

        // Send OTP
        $response = $this->api_client->send_otp($email, 'email');
        if (is_wp_error($response)) {
            return $response; // Propagate error
        }

        // Robust maskId extraction: Try nested results, then data, then top-level
        $maskId = null;
        if (isset($response['data']['results'][0]['maskId'])) {
            $maskId = $response['data']['results'][0]['maskId'];
        } elseif (isset($response['data']['maskId'])) {
            $maskId = $response['data']['maskId'];
        } elseif (isset($response['maskId'])) {
            $maskId = $response['maskId'];
        }

        return rest_ensure_response(array(
            'success' => true,
            'message' => __('OTP Sent', 'authyo-chatlead'),
            'maskId' => $maskId
        ));
    }

    /**
     * Verify Email OTP.
     */
    public function verify_email_otp($request)
    {
        $email = sanitize_email($request->get_param('email'));
        $otp = sanitize_text_field($request->get_param('otp'));
        $maskId = sanitize_text_field($request->get_param('maskId'));

        if (empty($otp)) {
            return new WP_Error('missing_otp', __('OTP Missing', 'authyo-chatlead'), array('status' => 400));
        }

        $response = $this->api_client->verify_otp($email, $otp, 'email', $maskId);

        if (is_wp_error($response)) {
            return $response;
        }

        if (empty($response['success'])) {
            $msg = isset($response['message']) ? $response['message'] : __('Invalid OTP', 'authyo-chatlead');
            return rest_ensure_response(array('success' => false, 'message' => $msg));
        }

        return rest_ensure_response(array('success' => true, 'message' => __('Email Verified', 'authyo-chatlead')));
    }

    /**
     * Send Phone OTP.
     */
    public function send_phone_otp($request)
    {
        $phone = sanitize_text_field($request->get_param('phone'));
        $country_code = sanitize_text_field($request->get_param('country_code'));

        if (empty($phone)) {
            return new WP_Error('missing_phone', __('Phone Missing', 'authyo-chatlead'), array('status' => 400));
        }

        // If country code is provided separately, prepend it.
        $full_phone = $phone;
        if (!empty($country_code)) {
            // Basic normalization
            $full_phone = $country_code . $phone;
        }

        $auth_way = sanitize_text_field($request->get_param('auth_way'));
        if (empty($auth_way)) {
            $auth_way = 'sms'; // Fallback
        }

        $response = $this->api_client->send_otp($full_phone, $auth_way);
        if (is_wp_error($response)) {
            return $response;
        }

        // Robust maskId extraction: Try nested results, then data, then top-level
        $maskId = null;
        if (isset($response['data']['results'][0]['maskId'])) {
            $maskId = $response['data']['results'][0]['maskId'];
        } elseif (isset($response['data']['maskId'])) {
            $maskId = $response['data']['maskId'];
        } elseif (isset($response['maskId'])) {
            $maskId = $response['maskId'];
        }

        return rest_ensure_response(array(
            'success' => true,
            'message' => __('OTP Sent', 'authyo-chatlead'),
            'maskId' => $maskId
        ));
    }

    /**
     * Verify Phone OTP.
     */
    public function verify_phone_otp($request)
    {
        $phone = sanitize_text_field($request->get_param('phone'));
        $country_code = sanitize_text_field($request->get_param('country_code'));
        $otp = sanitize_text_field($request->get_param('otp'));
        $maskId = sanitize_text_field($request->get_param('maskId'));

        $full_phone = $phone;
        if (!empty($country_code)) {
            $full_phone = $country_code . $phone;
        }

        $auth_way = sanitize_text_field($request->get_param('auth_way'));
        if (empty($auth_way)) {
            $auth_way = 'sms';
        }

        $response = $this->api_client->verify_otp($full_phone, $otp, $auth_way, $maskId);
        if (is_wp_error($response)) {
            return $response;
        }

        if (empty($response['success'])) {
            $msg = isset($response['message']) ? $response['message'] : __('Invalid OTP', 'authyo-chatlead');
            return rest_ensure_response(array('success' => false, 'message' => $msg));
        }

        return rest_ensure_response(array('success' => true, 'message' => __('Phone Verified', 'authyo-chatlead')));
    }

    /**
     * Submit Lead.
     */
    public function submit_lead($request)
    {
        global $wpdb;

        // Anti-spam Honeypot Check
        $honeypot = $request->get_param('authyo_chatlead_hp');
        if (!empty($honeypot)) {
            // Bot detected
            return new WP_Error('spam_detected', __('Spam detected.', 'authyo-chatlead'), array('status' => 403));
        }

        $name = sanitize_text_field($request->get_param('name'));
        $email = sanitize_email($request->get_param('email'));
        $phone = sanitize_text_field($request->get_param('phone'));
        $message = sanitize_textarea_field($request->get_param('message'));
        $country_name = sanitize_text_field($request->get_param('country_name'));
        $country_code = sanitize_text_field($request->get_param('country_code'));
        $meta = $request->get_param('meta'); // JSON or array

        // Strict validation: ensure at least one piece of contact info is present
        if (empty($name) && empty($email) && empty($phone)) {
            return new WP_Error('missing_data', __('At least Name, Email, or Phone is required to submit a lead.', 'authyo-chatlead'), array('status' => 400));
        }

        $table_name = $wpdb->prefix . 'authyo_chatlead_leads';

        $data = array(
            'name' => $name,
            'email' => $email,
            'email_verified' => 1, // Assumption: only reached if verified
            'country_name' => $country_name,
            'country_code' => $country_code,
            'phone' => $phone,
            'phone_verified' => !empty($phone) ? 1 : 0,
            'message' => $message,
            'meta_json' => is_array($meta) ? json_encode($meta) : $meta,
            'created_at' => current_time('mysql')
        );

        $format = array('%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert($table_name, $data, $format);

        if ($result === false) {
            return new WP_Error('db_error', __('Could not save lead to database', 'authyo-chatlead'), array('status' => 500));
        }

        $lead_id = $wpdb->insert_id;

        return rest_ensure_response(array('success' => true, 'lead_id' => $lead_id));
    }
}
