<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/frontend
 */

class Authyo_ChatLead_Public
{

    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     */
    public function enqueue_styles()
    {
        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/authyo-chatlead-chat.css', array(), $this->version, 'all');
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     */
    public function enqueue_scripts()
    {
        wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/authyo-chatlead-chat.js', array('jquery'), $this->version, true);

        // Prepare greeting messages
        $custom_greetings = get_option('authyo_chatlead_greeting_messages', '');
        $greetings_array = array();
        if (!empty($custom_greetings)) {
            $lines = explode("\n", $custom_greetings);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $greetings_array[] = $line;
                }
            }
        }

        // Check if API credentials are configured
        $app_id = get_option('authyo_chatlead_app_id', '');
        $client_id = get_option('authyo_chatlead_client_id', '');
        $client_secret = get_option('authyo_chatlead_client_secret', '');
        $api_configured = !empty($app_id) && !empty($client_id) && !empty($client_secret);

        // Pass REST API configuration to the script
        wp_localize_script($this->plugin_name, 'authyoChatLeadParams', array(
            'restUrl' => esc_url_raw(rest_url('authyo-chatlead/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'countryListUrl' => esc_url_raw(content_url('/uploads/authyo-chatlead/countries.json')),
            'widgetTitle' => esc_html(get_option('authyo_chatlead_widget_title', 'Chat With Us')),
            'enableGreeting' => (bool) get_option('authyo_chatlead_enable_greeting', 1),
            'customGreetings' => $greetings_array,
            'botMode' => sanitize_text_field(get_option('authyo_chatlead_bot_mode', 'advanced')),
            'apiConfigured' => $api_configured,
            'i18n' => array(
                'loading'               => __('Loading...', 'authyo-chatlead'),
                'unable_to_load'        => __('Unable to load form. Please refresh the page.', 'authyo-chatlead'),
                'verified'              => __('verified', 'authyo-chatlead'),
                'send'                  => __('Send', 'authyo-chatlead'),
                'field_required'        => __('This field is required', 'authyo-chatlead'),
                'ask_name'              => __('What is your name?', 'authyo-chatlead'),
                'invalid_name'          => __('Please enter a valid name (at least 2 characters)', 'authyo-chatlead'),
                'ask_email'             => __('What is your email address?', 'authyo-chatlead'),
                'invalid_email'         => __('Please enter a valid email address', 'authyo-chatlead'),
                'sending_otp_to'        => __('Sending OTP to', 'authyo-chatlead'),
                'otp_sent_email'        => __('OTP sent! Please check your email.', 'authyo-chatlead'),
                'error_sending_otp'     => __('Error sending OTP. Please try again.', 'authyo-chatlead'),
                'enter_otp'             => __('Please enter the OTP sent to you.', 'authyo-chatlead'),
                'verify'                => __('Verify', 'authyo-chatlead'),
                'try_another_method'    => __('Try another method', 'authyo-chatlead'),
                'invalid_otp'           => __('Please enter a valid OTP (4-6 digits)', 'authyo-chatlead'),
                'otp_incorrect'         => __('The entered OTP is incorrect.', 'authyo-chatlead'),
                'change_email'          => __('Change Email', 'authyo-chatlead'),
                'change_phone'          => __('Change Phone Number', 'authyo-chatlead'),
                'retry_otp'             => __('Retry OTP', 'authyo-chatlead'),
                'select_country'        => __('Please select your country.', 'authyo-chatlead'),
                'select_country_option' => __('Select Country', 'authyo-chatlead'),
                'next'                  => __('Next', 'authyo-chatlead'),
                'please_select_country' => __('Please select a country', 'authyo-chatlead'),
                'selected'              => __('Selected', 'authyo-chatlead'),
                'enter_phone'           => __('Please enter your phone number (without country code).', 'authyo-chatlead'),
                'send_otp'              => __('Send OTP', 'authyo-chatlead'),
                'invalid_phone'         => __('Please enter a valid phone number (digits only)', 'authyo-chatlead'),
                'choose_otp_method'     => __('How would you like to receive your OTP?', 'authyo-chatlead'),
                'sending_otp_via'       => __('Sending OTP via', 'authyo-chatlead'),
                'otp_sent_phone'        => __('OTP sent! Please check your phone.', 'authyo-chatlead'),
                'how_can_help'          => __('How can we help you?', 'authyo-chatlead'),
                'retry'                 => __('Retry', 'authyo-chatlead'),
                'submitting'            => __('Submitting your details...', 'authyo-chatlead'),
                'default_success'       => __('Thank you! We will contact you soon.', 'authyo-chatlead'),
                'completed'             => __('Completed', 'authyo-chatlead'),
                'submission_failed'     => __('Submission failed. Please try again.', 'authyo-chatlead'),
            ),
        ));
    }

    /**
     * Register shortcodes.
     */
    public function register_shortcodes()
    {
        // New primary shortcode
        add_shortcode('authyo_chatlead', array($this, 'render_shortcode'));
        // Legacy alias for backward compatibility
        add_shortcode('chatlead_by_authyo', array($this, 'render_shortcode'));
    }

    /**
     * Render the chat widget.
     */
    public function render_shortcode($atts)
    {
        // The old lead capture widget should only render in lead_only mode with builtin form.
        // If CF7/WPForms is selected, the unified widget handles it (even in lead_only mode).
        if ( class_exists( 'Authyo_AI_Chatbot' ) ) {
            $mode        = Authyo_AI_Chatbot::get_chat_mode();
            $form_source = get_option( 'authyo_ai_form_source', 'builtin' );
            if ( $mode !== 'lead_only' || $form_source !== 'builtin' ) {
                return ''; // Unified widget handles this
            }
        }

        $this->enqueue_styles();
        $this->enqueue_scripts();

        return '<div id="authyo-chatlead-widget"></div>';
    }

    /**
     * Initialize widget if enabled in settings.
     */
    public function init_widget()
    {
        // Old widget only loads for lead_only mode with builtin form source
        if ( class_exists( 'Authyo_AI_Chatbot' ) ) {
            $mode        = Authyo_AI_Chatbot::get_chat_mode();
            $form_source = get_option( 'authyo_ai_form_source', 'builtin' );
            if ( $mode !== 'lead_only' || $form_source !== 'builtin' ) {
                return; // Unified widget handles this
            }
        }

        if (get_option('authyo_ai_enable_widget', false)) {
            add_action('wp_footer', array($this, 'render_widget'));
        }
    }

    /**
     * Render widget in footer.
     */
    public function render_widget()
    {
        $this->enqueue_styles();
        $this->enqueue_scripts();
        echo '<div id="authyo-chatlead-widget"></div>';
    }

}
