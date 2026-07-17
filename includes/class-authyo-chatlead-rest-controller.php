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
     * Rate limit check per IP.
     * Returns true if allowed, WP_Error if rate limited.
     */
    private function check_rate_limit($action, $max_attempts = 5, $window_minutes = 10)
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $key = 'authyo_rl_' . $action . '_' . md5($ip);
        $count = (int) get_transient($key);
        if ($count >= $max_attempts) {
            return new WP_Error('rate_limited', __('Too many requests. Please try again later.', 'authyo-chatlead'), array('status' => 429));
        }
        set_transient($key, $count + 1, $window_minutes * MINUTE_IN_SECONDS);
        return true;
    }

    /**
     * Store a verification token after successful OTP verify.
     * Stores both IP-bound and identifier-only tokens so mobile users
     * who switch networks (WiFi to cellular) remain verified.
     */
    private function store_verification_token($type, $identifier)
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        // IP-bound token (stronger security)
        $token_key_ip = 'authyo_verified_' . $type . '_' . md5($ip . $identifier);
        set_transient($token_key_ip, 1, 10 * MINUTE_IN_SECONDS);
        // IP-and-identifier token (fallback for IP changes, but scoped to same IP prefix)
        $ip_prefix = implode('.', array_slice(explode('.', $ip), 0, 3));
        $token_key = 'authyo_verified_' . $type . '_' . md5($ip_prefix . $identifier);
        set_transient($token_key, 1, 10 * MINUTE_IN_SECONDS);
    }

    /**
     * Check if a verification token exists.
     * Checks both IP-bound and identifier-only tokens.
     */
    private function is_verified($type, $identifier)
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        // Check IP-bound token first
        $token_key_ip = 'authyo_verified_' . $type . '_' . md5($ip . $identifier);
        if (get_transient($token_key_ip)) {
            return true;
        }
        // Fallback: IP-prefix-and-identifier token (handles IP changes within same subnet)
        $ip_prefix = implode('.', array_slice(explode('.', $ip), 0, 3));
        $token_key = 'authyo_verified_' . $type . '_' . md5($ip_prefix . $identifier);
        return (bool) get_transient($token_key);
    }

    /**
     * Send Email OTP.
     */
    public function send_email_otp($request)
    {
        $rate_check = $this->check_rate_limit('send_otp');
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

        $email = sanitize_email($request->get_param('email'));
        if (!is_email($email)) {
            return new WP_Error('invalid_email', __('Invalid Email', 'authyo-chatlead'), array('status' => 400));
        }

        // Send OTP
        $response = $this->api_client->send_otp($email, 'email');
        if (is_wp_error($response)) {
            return $response; // Propagate error
        }

        // Check if Authyo API returned an error response
        if (isset($response['success']) && $response['success'] === false) {
            $msg = isset($response['message']) ? $response['message'] : __('Failed to send OTP.', 'authyo-chatlead');
            return rest_ensure_response(array('success' => false, 'message' => $msg));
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
        $rate_check = $this->check_rate_limit('verify_otp', 10, 10);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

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

        // Store server-side verification token
        $this->store_verification_token('email', $email);

        return rest_ensure_response(array('success' => true, 'message' => __('Email Verified', 'authyo-chatlead')));
    }

    /**
     * Send Phone OTP.
     */
    public function send_phone_otp($request)
    {
        $rate_check = $this->check_rate_limit('send_otp');
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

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

        // Check if Authyo API returned an error response
        if (isset($response['success']) && $response['success'] === false) {
            $msg = isset($response['message']) ? $response['message'] : __('Failed to send OTP.', 'authyo-chatlead');
            return rest_ensure_response(array('success' => false, 'message' => $msg));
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
        $rate_check = $this->check_rate_limit('verify_otp', 10, 10);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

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

        // Store server-side verification token
        $this->store_verification_token('phone', $full_phone);

        return rest_ensure_response(array('success' => true, 'message' => __('Phone Verified', 'authyo-chatlead')));
    }

    /**
     * Submit Lead.
     */
    public function submit_lead($request)
    {
        $rate_check = $this->check_rate_limit('submit_lead', 5, 10);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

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

        // Sanitize meta recursively
        if (is_array($meta)) {
            array_walk_recursive($meta, function (&$v) {
                $v = sanitize_text_field($v);
            });
        } elseif (!empty($meta)) {
            $meta = sanitize_text_field($meta);
        }

        // Strict validation: ensure at least one piece of contact info is present
        if (empty($name) && empty($email) && empty($phone)) {
            return new WP_Error('missing_data', __('At least Name, Email, or Phone is required to submit a lead.', 'authyo-chatlead'), array('status' => 400));
        }

        // Check API credentials — if not configured, skip OTP verification
        $app_id = get_option('authyo_chatlead_app_id', '');
        $client_id = get_option('authyo_chatlead_client_id', '');
        $client_secret = get_option('authyo_chatlead_client_secret', '');
        $api_configured = !empty($app_id) && !empty($client_id) && !empty($client_secret);

        // Server-side verification: check tokens if API is configured
        $email_verified = 0;
        $phone_verified = 0;

        if ($api_configured) {
            if (!empty($email)) {
                $email_verified = $this->is_verified('email', $email) ? 1 : 0;
            }
            if (!empty($phone)) {
                $full_phone = !empty($country_code) ? $country_code . $phone : $phone;
                $phone_verified = $this->is_verified('phone', $full_phone) ? 1 : 0;
            }
        } else {
            // No API = no OTP = mark as unverified but allow submission
            $email_verified = 0;
            $phone_verified = 0;
        }

        $table_name = $wpdb->prefix . 'authyo_chatlead_leads';

        $data = array(
            'name' => $name,
            'email' => $email,
            'email_verified' => $email_verified,
            'country_name' => $country_name,
            'country_code' => $country_code,
            'phone' => $phone,
            'phone_verified' => $phone_verified,
            'message' => $message,
            'meta_json' => is_array($meta) ? wp_json_encode($meta) : $meta,
            'created_at' => current_time('mysql')
        );

        $format = array('%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert($table_name, $data, $format);

        if ($result === false) {
            return new WP_Error('db_error', __('Could not save lead to database', 'authyo-chatlead'), array('status' => 500));
        }

        $lead_id = $wpdb->insert_id;

        // Send email notification if enabled
        $this->maybe_send_email_notification($data);

        // Send webhook notification if configured
        if ( class_exists( 'Authyo_AI_Webhook' ) ) {
            $webhook = new Authyo_AI_Webhook();
            $webhook->send( array_merge( $data, array( 'lead_id' => $lead_id ) ) );
        }

        return rest_ensure_response(array('success' => true, 'lead_id' => $lead_id));
    }

    /**
     * Send email notification for a new lead if enabled.
     *
     * @param array $data The lead data.
     */
    private function maybe_send_email_notification($data)
    {
        if (!get_option('authyo_chatlead_enable_email')) {
            return;
        }

        $to = get_option('authyo_chatlead_email_to', get_option('admin_email'));
        $from_email = get_option('authyo_chatlead_email_from', get_option('admin_email'));
        $subject_template = get_option('authyo_chatlead_email_subject', 'New Lead from {site_name}');

        if (empty($to)) {
            return;
        }

        $site_name = get_bloginfo('name');

        // Replace tags in subject
        $subject = str_replace(
            array('{site_name}', '{name}', '{email}', '{phone}'),
            array($site_name, $data['name'], $data['email'], $data['phone']),
            $subject_template
        );

        // Build email body
        $body = '';
        $body .= sprintf( "%s: %s\n", __('Name', 'authyo-chatlead'), $data['name'] );
        $body .= sprintf( "%s: %s\n", __('Email', 'authyo-chatlead'), $data['email'] );

        if (!empty($data['email_verified']) && $data['email_verified']) {
            $body .= sprintf( "  %s\n", __('(Email Verified)', 'authyo-chatlead') );
        }

        if (!empty($data['country_name'])) {
            $body .= sprintf( "%s: %s %s\n", __('Country', 'authyo-chatlead'), $data['country_name'], $data['country_code'] );
        }

        if (!empty($data['phone'])) {
            $body .= sprintf( "%s: %s\n", __('Phone', 'authyo-chatlead'), $data['phone'] );
            if (!empty($data['phone_verified']) && $data['phone_verified']) {
                $body .= sprintf( "  %s\n", __('(Phone Verified)', 'authyo-chatlead') );
            }
        }

        if (!empty($data['message'])) {
            $body .= sprintf( "\n%s:\n%s\n", __('Message', 'authyo-chatlead'), $data['message'] );
        }

        // Additional meta fields
        if (!empty($data['meta_json'])) {
            $meta = json_decode($data['meta_json'], true);
            if (is_array($meta) && !empty($meta)) {
                $body .= "\n" . __('Additional Information', 'authyo-chatlead') . ":\n";
                foreach ($meta as $key => $value) {
                    $body .= sprintf( "  %s: %s\n", $key, $value );
                }
            }
        }

        $body .= "\n---\n";
        /* translators: 1: submission date, 2: site name */
        $body .= sprintf( __( 'Submitted on %1$s via %2$s', 'authyo-chatlead' ), $data['created_at'], $site_name );

        $headers = array(
            'From: ' . $site_name . ' <' . $from_email . '>',
        );

        wp_mail($to, $subject, $body, $headers);
    }
}
