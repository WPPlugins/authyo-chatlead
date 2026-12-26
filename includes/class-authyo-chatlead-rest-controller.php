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
        Authyo_ChatLead_Guard::register_routes();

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
     * 3. Limits per visitor and per network, see Authyo_ChatLead_Guard.
     */
    public function check_permission($request)
    {
        return true;
    }

    /**
     * Limit per email address or phone number, whoever asks.
     * Returns true if allowed, WP_Error if rate limited.
     */
    private function check_contact_limit($action, $max_attempts, $window_minutes, $contact)
    {
        return Authyo_AI_Utils::hit_limit($this->contact_key($action, $contact), $max_attempts, $window_minutes);
    }

    /**
     * Transient key for a contact.
     * Contacts are normalized so another spelling does not get a new allowance.
     */
    private function contact_key($action, $contact)
    {
        if (strpos($contact, '@') !== false) {
            $id = strtolower($contact);
        } else {
            $id = ltrim(preg_replace('/\D/', '', $contact), '0');
        }
        return 'authyo_rl_' . $action . '_' . md5($id);
    }

    /**
     * Transient key for a verified contact.
     * Bound to the first three parts of the IPv4 address (the first half of an
     * IPv6 address), so a small IP change on the same network keeps the visitor verified.
     */
    private function verification_key($type, $identifier)
    {
        $ip = Authyo_ChatLead_Guard::get_network(Authyo_AI_Utils::get_visitor_ip());
        $ip_prefix = implode('.', array_slice(explode('.', $ip), 0, 3));
        return 'authyo_verified_' . $type . '_' . md5($ip_prefix . '|' . $identifier);
    }

    /**
     * Store a verification token after successful OTP verify.
     */
    private function store_verification_token($type, $identifier)
    {
        set_transient($this->verification_key($type, $identifier), 1, 30 * MINUTE_IN_SECONDS);
    }

    /**
     * Check if a verification token exists.
     */
    private function is_verified($type, $identifier)
    {
        return (bool) get_transient($this->verification_key($type, $identifier));
    }

    /**
     * Use up a verification once its lead is saved, so it cannot verify another lead.
     */
    private function clear_verification($type, $identifier)
    {
        delete_transient($this->verification_key($type, $identifier));
    }

    /**
     * Enforce the "Require OTP" setting (off by default).
     *
     * Applies only where the visitor can really verify: Authyo keys are set, the
     * form has a field with OTP on, and the chat is not AI Only (no OTP step there).
     *
     * @param array $fields   Form fields.
     * @param array $contacts 'email' and 'phone', each array(value, verified).
     * @return true|WP_Error
     */
    private function check_required_otp($fields, $contacts)
    {
        if (!get_option('authyo_chatlead_require_otp') || !Authyo_AI_Utils::has_otp_keys()) {
            return true;
        }
        $mode = get_option('authyo_ai_chat_mode', 'unified');
        if ($mode === 'ai_only') {
            return true;
        }

        $first = '';
        $any_verified = false;
        foreach (Authyo_ChatLead_Form_Manager::with_roles($fields) as $field) {
            $contact = $field['role'];
            if ($contact !== 'email' && $contact !== 'phone') {
                continue;
            }
            if (isset($field['verify_otp']) && !$field['verify_otp']) {
                continue;
            }

            $first = $first ? $first : $contact;
            list($value, $verified) = $contacts[$contact];
            if ($verified) {
                $any_verified = true;
            } elseif ($value !== '' || !empty($field['required'])) {
                return $this->otp_required_error($contact);
            }
        }

        // Optional fields left empty must not be a way around verification.
        return ($first && !$any_verified) ? $this->otp_required_error($first) : true;
    }

    private function otp_required_error($contact)
    {
        $message = $contact === 'email'
            ? __('Please verify your email to continue.', 'authyo-chatlead')
            : __('Please verify your phone number to continue.', 'authyo-chatlead');
        return new WP_Error('otp_required', $message, array('status' => 403, 'contact' => $contact));
    }

    /**
     * A text value from a request: cleaned, cut to a length, and '' if it is not text.
     *
     * @param mixed $value     Raw value.
     * @param int   $max       Most characters to keep.
     * @param bool  $multiline Keep line breaks.
     * @return string
     */
    public static function clean_text($value, $max = 255, $multiline = false)
    {
        if (!is_scalar($value)) {
            return '';
        }
        return trim(mb_substr(Authyo_AI_Utils::clean_text($value, $multiline), 0, $max));
    }

    /**
     * A valid email address, or ''.
     *
     * sanitize_email() drops characters it does not allow, which would leave the
     * address of somebody else. Such an address is refused instead.
     */
    public static function clean_email($value)
    {
        $typed = is_scalar($value) ? trim((string) $value) : '';
        $email = sanitize_email($typed);
        return $email === $typed && strlen($email) <= 100 && is_email($email) ? $email : '';
    }

    /**
     * Fewest and most digits of a phone number without its country code. Only countries where
     * this is certain, and rather too wide: a right number must never be refused.
     * '1x' stands for the country codes +1xxx of the Caribbean and the Pacific.
     */
    const PHONE_LENGTHS = array(
        '1' => array(10, 10), '1x' => array(7, 7), '7' => array(10, 10), '20' => array(8, 10), '27' => array(9, 9),
        '30' => array(10, 10), '31' => array(9, 9), '32' => array(8, 9), '33' => array(9, 9), '34' => array(9, 9),
        '36' => array(8, 9), '40' => array(9, 9), '41' => array(9, 9), '44' => array(9, 10), '45' => array(8, 8),
        '46' => array(6, 10), '47' => array(5, 8), '48' => array(9, 9), '51' => array(8, 9), '52' => array(10, 11),
        '54' => array(10, 12), '55' => array(10, 11), '56' => array(8, 9), '57' => array(8, 10), '58' => array(10, 10),
        '60' => array(8, 10), '61' => array(9, 10), '63' => array(8, 10), '64' => array(8, 10), '65' => array(8, 8),
        '66' => array(8, 9), '81' => array(9, 10), '82' => array(8, 11), '84' => array(9, 10), '86' => array(9, 12),
        '90' => array(10, 10), '91' => array(10, 10), '92' => array(9, 10), '94' => array(9, 9), '212' => array(9, 9),
        '233' => array(9, 9), '234' => array(7, 10), '254' => array(7, 10), '351' => array(9, 9), '353' => array(7, 9),
        '370' => array(8, 8), '380' => array(9, 9), '420' => array(9, 9), '421' => array(9, 9), '852' => array(8, 8),
        '880' => array(6, 10), '886' => array(8, 9), '965' => array(7, 8), '966' => array(8, 10), '968' => array(7, 8),
        '971' => array(8, 9), '972' => array(8, 9), '973' => array(8, 8), '974' => array(7, 8), '977' => array(8, 10),
    );

    /**
     * Whether a phone number can exist in the chosen country.
     *
     * @param string $country_code Such as "+91", or '' when the number contains it.
     * @param string $phone        Number as sent by the chat.
     * @return bool
     */
    private static function is_phone_possible($country_code, $phone)
    {
        $digits = strlen(preg_replace('/\D/', '', $phone));
        $code = preg_replace('/\D/', '', $country_code);
        $key = strlen($code) === 4 && $code[0] === '1' ? '1x' : $code;
        list($min, $max) = isset(self::PHONE_LENGTHS[$key]) ? self::PHONE_LENGTHS[$key] : array(4, 20);
        return $digits >= $min && $digits <= $max;
    }

    /**
     * Phone number with country code, always written the same way.
     */
    private static function full_phone($country_code, $phone)
    {
        return preg_replace('/[^\d+]/', '', $country_code . $phone);
    }

    /**
     * Send Email OTP.
     */
    public function send_email_otp($request)
    {
        $allowed = $this->check_send_otp('email', $request);
        if (is_wp_error($allowed)) {
            return $allowed;
        }

        $email = self::clean_email($request->get_param('email'));
        if ($email === '') {
            return new WP_Error('invalid_email', __('Please enter a valid email address.', 'authyo-chatlead'), array('status' => 400));
        }

        return $this->send_otp($email, 'email');
    }

    /**
     * Send Phone OTP.
     */
    public function send_phone_otp($request)
    {
        $allowed = $this->check_send_otp('phone', $request);
        if (is_wp_error($allowed)) {
            return $allowed;
        }

        $contact = $this->read_phone($request);
        if (is_wp_error($contact)) {
            return $contact;
        }
        if (!Authyo_ChatLead_Guard::is_country_allowed($contact[0])) {
            return new WP_Error('country_not_allowed', __('We cannot send codes to this country. Please use another phone number.', 'authyo-chatlead'), array('status' => 400));
        }
        return $this->send_otp($contact[0], $contact[1]);
    }

    /**
     * Codes cost money: only send them when the form asks for this kind, and not too often.
     *
     * @param string $type 'email' or 'phone'.
     * @return true|WP_Error
     */
    private function check_send_otp($type, $request)
    {
        $wanted = false;
        if (get_option('authyo_ai_chat_mode', 'unified') !== 'ai_only') {
            foreach (Authyo_ChatLead_Form_Manager::with_roles(self::get_form_fields()) as $field) {
                $wanted = $wanted || ($field['role'] === $type && (!isset($field['verify_otp']) || $field['verify_otp']));
            }
        }
        return $wanted ? Authyo_ChatLead_Guard::check('send_otp', $request) : self::not_available_error();
    }

    /**
     * The questions the chat asks now: of the form plugin if one is used, else the own ones.
     */
    private static function get_form_fields()
    {
        $fields = class_exists('Authyo_Module_Form_Integration') ? (new Authyo_Module_Form_Integration('authyo-chatlead', AUTHYO_CHATLEAD_VERSION))->get_active_fields() : array();
        return $fields ? $fields : (new Authyo_ChatLead_Form_Manager())->get_config()->get_data()['fields'];
    }

    /**
     * For a page from a cache that still offers something the owner turned off.
     */
    public static function not_available_error()
    {
        return new WP_Error('not_available', __('This is not available any more. Please reload the page.', 'authyo-chatlead'), array('status' => 403));
    }

    /**
     * Send a code and tell the browser how it went.
     *
     * @param string $to       Email or full phone number.
     * @param string $auth_way 'email', 'sms', 'whatsapp' or 'voicecall'.
     */
    private function send_otp($to, $auth_way)
    {
        // Also limit per contact, so changing networks cannot flood one person
        $rate_check = $this->check_contact_limit('send_otp_to', 5, 10, $to);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

        $response = $this->api_client->send_otp($to, $auth_way);

        // Robust maskId extraction: Try nested results, then data, then top-level
        $maskId = null;
        if (is_wp_error($response)) {
            $maskId = null;
        } elseif (isset($response['data']['results'][0]['maskId'])) {
            $maskId = $response['data']['results'][0]['maskId'];
        } elseif (isset($response['data']['maskId'])) {
            $maskId = $response['data']['maskId'];
        } elseif (isset($response['maskId'])) {
            $maskId = $response['maskId'];
        }

        if (is_wp_error($response) || (isset($response['success']) ? !$response['success'] : !$maskId)) {
            // The reason is for the site owner; the visitor cannot do anything with it
            $this->log_otp_error('send', $auth_way, $response);
            return rest_ensure_response(array(
                'success' => false,
                'message' => __('The code could not be sent right now. Please check your details or try again later.', 'authyo-chatlead'),
            ));
        }

        // Remember which codes went to this contact, see verify_otp()
        $sent = (array) get_transient($this->contact_key('code_to', $to));
        $sent[] = is_scalar($maskId) ? self::clean_text($maskId) : '';
        set_transient($this->contact_key('code_to', $to), array_slice($sent, -6), 30 * MINUTE_IN_SECONDS);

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
        $rate_check = Authyo_ChatLead_Guard::check('verify_otp', $request);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

        $email = self::clean_email($request->get_param('email'));
        if ($email === '') {
            return new WP_Error('invalid_email', __('Please enter a valid email address.', 'authyo-chatlead'), array('status' => 400));
        }

        return $this->verify_otp('email', $email, 'email', $request);
    }

    /**
     * Verify Phone OTP.
     */
    public function verify_phone_otp($request)
    {
        $rate_check = Authyo_ChatLead_Guard::check('verify_otp', $request);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

        $contact = $this->read_phone($request);
        return is_wp_error($contact) ? $contact : $this->verify_otp('phone', $contact[0], $contact[1], $request);
    }

    /**
     * Check a code, and remember the contact as verified if it is right.
     *
     * @param string          $type     'email' or 'phone'.
     * @param string          $to       Email or full phone number.
     * @param string          $auth_way 'email', 'sms', 'whatsapp' or 'voicecall'.
     * @param WP_REST_Request $request  The request with otp and maskId.
     */
    private function verify_otp($type, $to, $auth_way, $request)
    {
        $otp = self::clean_text($request->get_param('otp'), 20);
        $maskId = self::clean_text($request->get_param('maskId'));
        if ($otp === '') {
            return new WP_Error('missing_otp', __('OTP Missing', 'authyo-chatlead'), array('status' => 400));
        }

        // Also limit guesses per contact, whatever network they come from
        $rate_check = $this->check_contact_limit('verify_otp_to', 10, 10, $to);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }

        // The code must belong to this contact: a code sent to one address cannot verify another
        $sent = get_transient($this->contact_key('code_to', $to));
        if (!is_array($sent) || !in_array($maskId, $sent, true)) {
            return rest_ensure_response(array('success' => false, 'message' => __('This code has expired. Please ask for a new one.', 'authyo-chatlead')));
        }

        $response = $this->api_client->verify_otp($to, $otp, $auth_way, $maskId);

        if (is_wp_error($response) || empty($response['success'])) {
            $reason = is_wp_error($response) ? $response->get_error_message() : (isset($response['message']) && is_string($response['message']) ? $response['message'] : '');
            $error_data = is_wp_error($response) ? $response->get_error_data() : null;
            $status = is_array($error_data) && isset($error_data['status']) ? (int) $error_data['status'] : 0;

            if (stripos($reason, 'expire') !== false) {
                $message = __('This code has expired. Please ask for a new one.', 'authyo-chatlead');
            } elseif (is_wp_error($response) && !in_array($status, array(400, 404, 422), true)) {
                // Not about the code: no connection, wrong keys, or a problem at Authyo
                $this->log_otp_error('verify', $auth_way, $response);
                $message = __('The code could not be checked right now. Please try again in a moment.', 'authyo-chatlead');
            } else {
                $message = __('This code is not right. Please check it and try again.', 'authyo-chatlead');
            }
            return rest_ensure_response(array('success' => false, 'message' => $message));
        }

        // Store server-side verification token
        $this->store_verification_token($type, $to);
        delete_transient($this->contact_key('verify_otp_to', $to));
        delete_transient($this->contact_key('code_to', $to));

        return rest_ensure_response(array(
            'success' => true,
            'message' => $type === 'email' ? __('Email Verified', 'authyo-chatlead') : __('Phone Verified', 'authyo-chatlead'),
        ));
    }

    /**
     * Read the phone number and OTP method of a request.
     *
     * @return array|WP_Error array(full phone number, method)
     */
    private function read_phone($request)
    {
        $phone = self::clean_text($request->get_param('phone'), 40);
        $country_code = self::clean_text($request->get_param('country_code'), 10);
        $full_phone = self::full_phone($country_code, $phone);
        if (preg_match('/[^\d\s().+-]/', $country_code . $phone) || !preg_match('/^\+?\d{6,15}$/', $full_phone) || !self::is_phone_possible($country_code, $phone)) {
            return new WP_Error('invalid_phone', __('Please enter a valid phone number.', 'authyo-chatlead'), array('status' => 400));
        }

        $auth_way = self::clean_text($request->get_param('auth_way'));
        if ($auth_way === '') {
            $auth_way = 'sms';
        }
        if (!in_array($auth_way, array('sms', 'whatsapp', 'voicecall'), true)) {
            return new WP_Error('invalid_method', __('Please choose another method.', 'authyo-chatlead'), array('status' => 400));
        }

        return array($full_phone, $auth_way);
    }

    /**
     * Leave a trace for the site owner. Contains no code and no contact.
     */
    private function log_otp_error($action, $auth_way, $response)
    {
        $reason = is_wp_error($response) ? $response->get_error_message()
            : (isset($response['message']) && is_string($response['message']) ? $response['message'] : 'unreadable reply');
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the owner must be able to find out why codes fail.
        error_log("Authyo ChatLead: could not $action OTP ($auth_way): " . sanitize_text_field($reason));
    }

    /**
     * Submit Lead.
     */
    public function submit_lead($request)
    {
        $check = $this->check_submission($request);
        if (is_wp_error($check)) {
            return $check;
        }

        $lead = $this->read_lead($request);
        if (is_wp_error($lead)) {
            return $lead;
        }
        $form_config = (new Authyo_ChatLead_Form_Manager())->get_config()->get_data();
        $meta = $this->read_meta($request->get_param('meta'));
        if ($lead['name'] === '' && $lead['email'] === '' && $lead['phone'] === '') {
            // A form that asks for none of these is complete with any other answer
            $asks_contact = array_intersect(array('name', 'email', 'phone'), array_column($form_config['fields'], 'role'));
            if ($asks_contact || ($lead['message'] === '' && !array_diff_key($meta, array('AI Question' => 1)))) {
                return self::missing_data_error();
            }
        }

        $complete = self::check_contacts($lead, $form_config['fields']);
        return is_wp_error($complete) ? $complete : $this->process_lead($lead, $meta, $form_config['fields']);
    }

    /**
     * Submission limit and spam trap, shared with the external form route.
     *
     * @return true|WP_Error
     */
    public function check_submission($request)
    {
        if (get_option('authyo_ai_chat_mode', 'unified') === 'ai_only') {
            return self::not_available_error();
        }
        $rate_check = Authyo_ChatLead_Guard::check('submit_lead', $request);
        if (is_wp_error($rate_check)) {
            return $rate_check;
        }
        if (!empty($request->get_param('authyo_chatlead_hp'))) {
            return new WP_Error('spam_detected', __('Spam detected.', 'authyo-chatlead'), array('status' => 403));
        }
        return true;
    }

    /**
     * The chat checks this too; here it stops requests that do not come from the chat.
     *
     * @param array $lead   Result of read_lead().
     * @param array $fields Fields with a role.
     * @return true|WP_Error With the contact to ask again.
     */
    public static function check_contacts($lead, $fields)
    {
        if ($lead['phone'] !== '' && !self::is_phone_possible($lead['country_code'], $lead['phone'])) {
            return new WP_Error('invalid_phone', __('Please enter a valid phone number.', 'authyo-chatlead'), array('status' => 400, 'contact' => 'phone'));
        }
        foreach ($fields as $field) {
            if (empty($field['required']) || !isset($field['role'], $lead[$field['role']]) || $lead[$field['role']] !== '') {
                continue;
            }
            if ($field['role'] === 'email') {
                return new WP_Error('invalid_email', __('Please enter a valid email address.', 'authyo-chatlead'), array('status' => 400, 'contact' => 'email'));
            }
            if ($field['role'] === 'phone') {
                return new WP_Error('invalid_phone', __('Please enter a valid phone number.', 'authyo-chatlead'), array('status' => 400, 'contact' => 'phone'));
            }
        }
        return true;
    }

    public static function missing_data_error()
    {
        return new WP_Error('missing_data', __('At least Name, Email, or Phone is required to submit a lead.', 'authyo-chatlead'), array('status' => 400));
    }

    /**
     * Read the contact details of a request.
     *
     * @return array|WP_Error
     */
    public function read_lead($request)
    {
        $email = self::clean_email($request->get_param('email'));
        if ($email === '' && self::clean_text($request->get_param('email')) !== '') {
            return new WP_Error('invalid_email', __('Please enter a valid email address.', 'authyo-chatlead'), array('status' => 400, 'contact' => 'email'));
        }

        return array(
            'name' => self::clean_text($request->get_param('name')),
            'email' => $email,
            'country_name' => self::clean_text($request->get_param('country_name'), 100),
            'country_code' => self::clean_text($request->get_param('country_code'), 10),
            'phone' => self::clean_text($request->get_param('phone'), 100),
            'message' => self::clean_text($request->get_param('message'), 10000, true),
            'session_id' => self::clean_text($request->get_param('authyo_session_id'), 36),
        );
    }

    /**
     * Read the extra answers: a flat list of label => text.
     */
    private function read_meta($meta)
    {
        $clean = array();
        foreach (is_array($meta) ? array_slice($meta, 0, 50, true) : array() as $label => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_scalar'));
            }
            $label = self::clean_text($label, 200);
            $value = self::clean_text($value, 5000, true);
            if ($label !== '' && $value !== '') {
                $clean[$label] = $value;
            }
        }
        return $clean;
    }

    /**
     * Check, save and pass on a lead. Used by the built-in and the external form.
     *
     * @param array         $lead   Result of read_lead().
     * @param array         $meta   Extra answers, label => text.
     * @param array         $fields Form fields, to know which contacts need an OTP.
     * @param callable|null $native Hands the lead to the external form plugin; returns
     *                              true if that plugin sent its own email.
     * @return WP_REST_Response|WP_Error
     */
    public function process_lead($lead, $meta, $fields, $native = null)
    {
        global $wpdb;

        // The same lead again within 10 minutes (double click, page closed while sending) is saved once
        $repeat_key = 'authyo_lead_' . md5(wp_json_encode(array(array_diff_key($lead, array('session_id' => 1)), $meta, Authyo_AI_Utils::get_visitor_ip())));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lock for two requests at the same moment
        $wpdb->query($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $repeat_key));
        $result = $this->save_lead($lead, $meta, $fields, $repeat_key);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $repeat_key));

        if (!is_array($result)) {
            return $result;
        }
        list($lead_id, $row) = $result;

        $native_sent = $native ? (bool) call_user_func($native) : false;
        $emailed = $this->maybe_send_email_notification($row);

        // Not saved and not emailed to the owner either: let the visitor retry
        if (!$lead_id && !$emailed && !$native_sent) {
            return new WP_Error('db_error', __('Could not save lead to database', 'authyo-chatlead'), array('status' => 500));
        }

        if (class_exists('Authyo_AI_Webhook')) {
            (new Authyo_AI_Webhook())->send_later(array_merge($row, array('lead_id' => $lead_id, 'meta' => $meta)));
        }

        return rest_ensure_response(array('success' => true, 'lead_id' => $lead_id));
    }

    /**
     * Save a lead unless it was just saved.
     *
     * @return array|WP_REST_Response|WP_Error array(lead id or 0, database row), or the answer for the browser.
     */
    private function save_lead($lead, $meta, $fields, $repeat_key)
    {
        global $wpdb;

        // Trust only the server-side OTP record, never what the browser says.
        // Without Authyo keys nobody can be verified.
        $full_phone = self::full_phone($lead['country_code'], $lead['phone']);
        $has_keys = Authyo_AI_Utils::has_otp_keys();
        $email_verified = $has_keys && $lead['email'] !== '' && $this->is_verified('email', $lead['email']);
        $phone_verified = $has_keys && $lead['phone'] !== '' && $this->is_verified('phone', $full_phone);

        // Verified since then? Then it is worth saving again.
        $earlier = get_transient($repeat_key);
        if ($earlier && !$email_verified && !$phone_verified) {
            return rest_ensure_response(array('success' => true, 'lead_id' => (int) $earlier));
        }

        $otp_check = $this->check_required_otp($fields, array(
            'email' => array($lead['email'], $email_verified),
            'phone' => array($lead['phone'], $phone_verified),
        ));
        if (is_wp_error($otp_check)) {
            return $otp_check;
        }

        // The phone column holds 20 characters: a longer text is kept in full with the extra answers
        $phone = $lead['phone'];
        if (mb_strlen($phone) > 20) {
            $phone = preg_replace('/[\s().-]+/', '', $phone);
            if (mb_strlen($phone) > 20) {
                $meta[__('Phone (as typed)', 'authyo-chatlead')] = $lead['phone'];
                $phone = mb_substr($phone, 0, 20);
            }
        }

        $row = array(
            'name' => $lead['name'],
            'email' => $lead['email'],
            'email_verified' => $email_verified ? 1 : 0,
            'country_name' => $lead['country_name'],
            'country_code' => $lead['country_code'],
            'phone' => $phone,
            'phone_verified' => $phone_verified ? 1 : 0,
            'message' => $lead['message'],
            'meta_json' => $meta ? wp_json_encode($meta) : '',
            'session_id' => $lead['session_id'],
            'created_at' => current_time('mysql')
        );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table of the plugin
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        $saved = $wpdb->insert($table, $row, array('%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s'));
        if (!$saved) {
            // The database user may not be allowed to add the newest column; the lead matters more than its link to the chat
            $saved = $wpdb->insert($table, array_diff_key($row, array('session_id' => 1)), array('%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s'));
        }
        // phpcs:enable
        if (!$saved) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost lead must leave a trace.
            error_log('Authyo ChatLead: could not save a lead: ' . $wpdb->last_error);
            return array(0, $row);
        }
        $lead_id = (int) $wpdb->insert_id;
        set_transient($repeat_key, $lead_id, 10 * MINUTE_IN_SECONDS);

        // One OTP verification counts for one saved lead
        if ($email_verified) {
            $this->clear_verification('email', $lead['email']);
        }
        if ($phone_verified) {
            $this->clear_verification('phone', $full_phone);
        }

        return array($lead_id, $row);
    }

    /**
     * Send email notification for a new lead if enabled.
     *
     * @param array $data The lead data.
     * @return bool True if the email was handed over for sending.
     */
    private function maybe_send_email_notification($data)
    {
        if (!get_option('authyo_chatlead_enable_email')) {
            return false;
        }

        // A setting saved as an empty box means the default too
        $to = get_option('authyo_chatlead_email_to') ?: get_option('admin_email');
        return $this->send_lead_email($data, $to, get_option('authyo_chatlead_email_from'), get_option('authyo_chatlead_email_subject'));
    }

    /**
     * Send the email about one lead.
     *
     * @param array  $data             The lead data.
     * @param string $to               One or more addresses, separated by commas.
     * @param string $from_email       Sender, or '' for the default.
     * @param string $subject_template Subject with tags, or '' for the default.
     * @return bool True if the email was handed over for sending.
     */
    public function send_lead_email($data, $to, $from_email, $subject_template)
    {
        $from_email = $from_email ?: get_option('admin_email');
        $subject_template = $subject_template ?: __('New Lead from {site_name}', 'authyo-chatlead');
        $data += array('name' => '', 'email' => '', 'phone' => '', 'message' => '');
        if (empty($to)) {
            return false;
        }

        $site_name = Authyo_AI_Utils::get_site_name();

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
            $answers = Authyo_AI_Utils::get_extra_answers($data['meta_json']);
            if ($answers) {
                $body .= "\n" . __('Additional Information', 'authyo-chatlead') . ":\n";
                foreach ($answers as $answer) {
                    $body .= sprintf( "  %s: %s\n", $answer[0], $answer[1] );
                }
            }
        }

        $body .= "\n---\n";
        /* translators: 1: submission date, 2: site name */
        $body .= sprintf( __( 'Submitted on %1$s via %2$s', 'authyo-chatlead' ), $data['created_at'], $site_name );

        $headers = array(
            'From: ' . $site_name . ' <' . $from_email . '>',
        );
        if (!empty($data['email'])) {
            $headers[] = 'Reply-To: ' . $data['email'];
        }

        return (bool) wp_mail($to, $subject, $body, $headers);
    }
}
