<?php
/**
 * AI Chatbot Module Bootstrap.
 *
 * Loads all AI chatbot dependencies, registers hooks, and sets up the module.
 * This class is the single entry point for the entire AI chatbot feature.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Chatbot {

    /**
     * Module base path.
     *
     * @var string
     */
    private $module_path;

    /**
     * Plugin name.
     *
     * @var string
     */
    private $plugin_name;

    /**
     * Plugin version.
     *
     * @var string
     */
    private $version;

    /**
     * The chat is already on this page.
     *
     * @var bool
     */
    private $rendered = false;

    /**
     * Constructor.
     *
     * @param string $plugin_name The plugin name.
     * @param string $version     The plugin version.
     */
    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
        $this->module_path = plugin_dir_path( __FILE__ );

        $this->load_dependencies();
    }

    /**
     * Load all module dependencies.
     */
    private function load_dependencies() {
        require_once $this->module_path . 'class-authyo-ai-utils.php';
        require_once $this->module_path . 'class-authyo-ai-provider.php';
        require_once $this->module_path . 'providers/class-authyo-ai-openai-compatible.php';
        require_once $this->module_path . 'providers/class-authyo-ai-openai.php';
        require_once $this->module_path . 'providers/class-authyo-ai-claude.php';
        require_once $this->module_path . 'providers/class-authyo-ai-gemini.php';
        require_once $this->module_path . 'providers/class-authyo-ai-mistral.php';
        require_once $this->module_path . 'providers/class-authyo-ai-deepseek.php';
        require_once $this->module_path . 'providers/class-authyo-ai-groq.php';
        require_once $this->module_path . 'providers/class-authyo-ai-cohere.php';
        require_once $this->module_path . 'class-authyo-ai-knowledge-base.php';
        require_once $this->module_path . 'class-authyo-ai-chat-handler.php';
        require_once $this->module_path . 'class-authyo-ai-rest-controller.php';
        require_once $this->module_path . 'class-authyo-ai-settings.php';
        require_once $this->module_path . 'class-authyo-ai-parameters.php';
        require_once $this->module_path . 'class-authyo-ai-response-cache.php';
        require_once $this->module_path . 'class-authyo-ai-conversation-log.php';
        require_once $this->module_path . 'class-authyo-ai-fallback-tracker.php';
        require_once $this->module_path . 'class-authyo-ai-webhook.php';
    }

    /**
     * Initialize the module: register all hooks.
     *
     * @param Authyo_ChatLead_Loader $loader The plugin loader instance.
     */
    public function init( $loader ) {
        // REST API routes
        $rest_controller = new Authyo_AI_Rest_Controller();
        $loader->add_action( 'rest_api_init', $rest_controller, 'register_routes' );

        // An AI key is only used for the provider it was saved for
        add_action( 'add_option_authyo_ai_api_key', array( 'Authyo_AI_Utils', 'remember_key_provider' ) );
        add_action( 'update_option_authyo_ai_api_key', array( 'Authyo_AI_Utils', 'remember_key_provider' ) );

        add_action( 'authyo_ai_webhook_send', array( new Authyo_AI_Webhook(), 'send_saved' ), 10, 2 );

        // Admin settings
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        $loader->add_action( 'admin_init', $settings, 'register_settings' );
        $loader->add_action( 'admin_init', $settings, 'replace_retired_model' );
        // After core adds the registered options at priority 10.
        $loader->add_filter( 'allowed_options', $settings, 'keep_unsubmitted_options', 20 );

        // Frontend: shortcode registration
        $loader->add_action( 'init', $this, 'register_shortcodes' );

        // Frontend: widget support
        $loader->add_action( 'init', $this, 'init_widget' );
    }

    /**
     * Get the current chat mode.
     *
     * @return string 'unified', 'ai_only', or 'lead_only'
     */
    public static function get_chat_mode() {
        return get_option( 'authyo_ai_chat_mode', 'unified' );
    }

    /**
     * The chat modes with their name and a short explanation.
     *
     * @return array mode => array( name, explanation )
     */
    public static function get_modes() {
        return array(
            'unified'   => array(
                __( 'AI + Lead Capture', 'authyo-chatlead' ),
                __( 'The AI answers questions from your knowledge base. Visitors can leave their contact details at any time, for example when the AI has no answer.', 'authyo-chatlead' ),
            ),
            'ai_only'   => array(
                __( 'AI Only', 'authyo-chatlead' ),
                __( 'The AI answers questions. The chat never asks for contact details.', 'authyo-chatlead' ),
            ),
            'lead_only' => array(
                __( 'Lead Capture Only', 'authyo-chatlead' ),
                __( 'The chat asks your questions one by one and saves the answers as a lead. No AI is used.', 'authyo-chatlead' ),
            ),
        );
    }

    /**
     * The chat can be placed on single pages with any of these shortcodes, in every mode.
     */
    public function register_shortcodes() {
        foreach ( array( 'authyo_chatlead', 'authyo_ai_chat', 'chatlead_by_authyo' ) as $tag ) {
            add_shortcode( $tag, array( $this, 'render_shortcode' ) );
        }
    }

    /**
     * Render the chat for a shortcode.
     *
     * @return string HTML output.
     */
    public function render_shortcode() {
        $this->enqueue_frontend_assets();
        return $this->get_container();
    }

    /**
     * Show the chat on all pages if it is enabled in the settings.
     */
    public function init_widget() {
        if ( get_option( 'authyo_ai_enable_widget', false ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
            add_action( 'wp_footer', array( $this, 'render_widget' ) );
        }
    }

    /**
     * Render the widget in the footer.
     */
    public function render_widget() {
        echo wp_kses( $this->get_container(), array( 'div' => array( 'id' => true, 'class' => true ) ) );
    }

    /**
     * The empty element the chat script fills. Only once per page.
     *
     * @return string
     */
    private function get_container() {
        if ( $this->rendered ) {
            return '';
        }
        $this->rendered = true;
        return '<div id="authyo-ai-chat-widget" class="' . esc_attr( $this->get_container_class() ) . '"></div>';
    }

    private function get_container_class() {
        // In older versions the lead-only chat had its own position setting
        $old_position = (string) get_option( 'authyo_chatlead_position_desktop', '' );
        $position     = get_option( 'authyo_ai_widget_position', substr( $old_position, -4 ) === 'left' ? 'bottom-left' : 'bottom-right' );
        $dark         = get_option( 'authyo_ai_dark_mode', 'auto' );

        $classes = array( 'authyo-chat' );
        if ( $position === 'bottom-left' ) {
            $classes[] = 'authyo-left';
        }
        if ( $dark !== 'light' ) {
            $classes[] = $dark === 'dark' ? 'authyo-dark' : 'authyo-dark-auto';
        }
        if ( get_option( 'authyo_chatlead_robot_size', 'normal' ) === 'small' ) {
            $classes[] = 'authyo-robot-small';
        }
        if ( self::get_color( 'authyo_chatlead_robot_accent_color', '#FF8C00' ) ) {
            $classes[] = 'authyo-accent';
        }
        return implode( ' ', $classes );
    }

    /**
     * A colour from the settings, or '' when it was not changed.
     *
     * @param string $option  Option name.
     * @param string $default The colour the settings page starts with.
     * @return string
     */
    private static function get_color( $option, $default ) {
        $color = (string) sanitize_hex_color( get_option( $option, '' ) );
        return strcasecmp( $color, $default ) === 0 ? '' : $color;
    }

    /**
     * The colours from the settings as CSS variables.
     *
     * @return string CSS.
     */
    private function get_custom_css() {
        $theme = self::get_color( 'authyo_chatlead_theme_color', '#0073aa' );
        $vars  = array(
            '--authyo-color'    => $theme,
            '--authyo-on-color' => $theme ? self::get_text_color( $theme ) : '',
            '--authyo-accent'   => self::get_color( 'authyo_chatlead_robot_accent_color', '#FF8C00' ),
            '--authyo-eye'      => self::get_color( 'authyo_chatlead_robot_eye_color', '#7DE4F7' ),
            '--authyo-bot-bg'   => self::get_color( 'authyo_chatlead_bot_msg_bg', '#e0e0e0' ),
            '--authyo-bot-text' => self::get_color( 'authyo_chatlead_bot_msg_color', '#333333' ),
        );
        $css = '';
        foreach ( array_filter( $vars ) as $name => $color ) {
            $css .= $name . ':' . $color . ';';
        }
        return $css ? '#authyo-ai-chat-widget{' . $css . '}' : '';
    }

    /**
     * Black or white, whichever is easier to read on a colour.
     *
     * @param string $color Hex colour.
     * @return string
     */
    private static function get_text_color( $color ) {
        $hex = ltrim( $color, '#' );
        if ( strlen( $hex ) === 3 ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $light = 0;
        foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
            $part   = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
            $light += $weight * ( $part <= 0.03928 ? $part / 12.92 : pow( ( $part + 0.055 ) / 1.055, 2.4 ) );
        }
        // Contrast to #111 and to white, as in the WCAG rules
        return ( $light + 0.05 ) / 0.0556 > 1.05 / ( $light + 0.05 ) ? '#111' : '#fff';
    }

    /**
     * Load the chat script and style.
     */
    public function enqueue_frontend_assets() {
        if ( wp_script_is( 'authyo-unified-chat', 'enqueued' ) ) {
            return;
        }
        $url = AUTHYO_CHATLEAD_URL . 'frontend/';
        wp_enqueue_style( 'authyo-unified-chat', $url . 'css/authyo-unified-chat.css', array(), $this->version );
        wp_add_inline_style( 'authyo-unified-chat', $this->get_custom_css() );
        wp_enqueue_script( 'authyo-message-format', $url . 'js/authyo-message-format.js', array(), $this->version, true );
        wp_enqueue_script( 'authyo-unified-chat', $url . 'js/authyo-unified-chat.js', array( 'jquery', 'authyo-message-format' ), $this->version, true );
        wp_localize_script( 'authyo-unified-chat', 'authyoUnifiedParams', $this->get_frontend_params() );
    }

    /**
     * An option, or the default when it is empty.
     *
     * @param string $option  Option name.
     * @param string $default Default text.
     * @return string
     */
    private static function get_text( $option, $default ) {
        $text = trim( (string) get_option( $option, '' ) );
        return $text === '' ? $default : $text;
    }

    /**
     * Settings and texts for the chat script. The script puts them on the page as text, not as HTML.
     *
     * @return array
     */
    private function get_frontend_params() {
        $mode           = self::get_chat_mode();
        if ( $mode === 'unified' && ! Authyo_AI_Utils::has_ai_key() ) {
            $mode = 'lead_only'; // Without a key only the contact form can work
        }
        $lead_only = $mode === 'lead_only';

        // Lead Capture Only had its own title in older versions
        $title = $lead_only ? self::get_text( 'authyo_chatlead_widget_title', __( 'Chat With Us', 'authyo-chatlead' ) ) : __( 'AI Assistant', 'authyo-chatlead' );

        return array(
            'restUrl'            => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
            'leadRestUrl'        => esc_url_raw( rest_url( 'authyo-chatlead/v1/' ) ),
            'countryListUrl'     => AUTHYO_CHATLEAD_URL . 'frontend/data/countries.json',
            'siteCountry'        => $this->get_site_country(),
            'phoneLengths'       => Authyo_ChatLead_Rest_Controller::PHONE_LENGTHS,
            'chatMode'           => $mode,
            'formSource'         => sanitize_key( get_option( 'authyo_ai_form_source', 'builtin' ) ),
            'fallbackAction'     => sanitize_key( get_option( 'authyo_ai_fallback_action', 'contact_form' ) ),
            'containerClass'     => $this->get_container_class(),
            'showBranding'       => (bool) get_option( 'authyo_ai_show_branding', false ),
            'animate'            => get_option( 'authyo_chatlead_bot_mode', 'advanced' ) !== 'basic',
            'greeting'           => $this->get_greeting( self::get_chat_mode() === 'lead_only' ),
            'widgetTitle'        => self::get_text( 'authyo_ai_widget_title', $title ),
            'welcomeMessage'     => (string) get_option( 'authyo_ai_welcome_message', __( 'Hi! How can I help you today?', 'authyo-chatlead' ) ),
            'placeholder'        => self::get_text( 'authyo_ai_placeholder', __( 'Type your question...', 'authyo-chatlead' ) ),
            'fallbackMessage'    => self::get_text( 'authyo_ai_fallback_message', __( "I couldn't find the answer to your question.", 'authyo-chatlead' ) ),
            'leadWelcome'        => (string) get_option( 'authyo_chatlead_lead_welcome', '' ),
            'privacyNote'        => self::get_text( 'authyo_chatlead_privacy_note', __( 'We use your details only to answer your request.', 'authyo-chatlead' ) ),
            'privacyUrl'         => esc_url_raw( get_privacy_policy_url() ),
            'suggestedQuestions' => $this->get_suggested_questions(),
            'parameterButtons'   => $lead_only ? array() : $this->get_parameter_buttons(),
            'businessHours'      => $this->get_business_hours_config(),
            'proactiveTriggers'  => $this->get_proactive_triggers(),
            'i18n'               => $this->get_frontend_texts(),
        ) + self::get_code_settings();
    }

    /**
     * Whether codes can be sent and are required. Also sent with the questions of the form,
     * because the page itself can come from a cache.
     *
     * @return array
     */
    public static function get_code_settings() {
        $ready = (bool) Authyo_AI_Utils::has_otp_keys();
        return array(
            'apiConfigured' => $ready,
            'requireOtp'    => $ready && get_option( 'authyo_chatlead_require_otp' ),
        );
    }

    /**
     * The country of the time zone chosen in Settings > General, for the list of countries.
     *
     * @return string Such as 'IN', or '' if it is not known.
     */
    private function get_site_country() {
        $zone = (string) get_option( 'timezone_string', '' );
        if ( $zone === '' || ! in_array( $zone, timezone_identifiers_list(), true ) ) {
            return '';
        }
        $place = ( new DateTimeZone( $zone ) )->getLocation();
        return is_array( $place ) && isset( $place['country_code'] ) && preg_match( '/^[A-Z]{2}$/', $place['country_code'] ) ? $place['country_code'] : '';
    }

    /**
     * The greeting shown once beside the robot, or '' if it is off.
     *
     * @param bool $lead_only Lead Capture Only, where it is on unless the owner turned it off.
     * @return string
     */
    private function get_greeting( $lead_only ) {
        if ( ! get_option( 'authyo_chatlead_enable_greeting', $lead_only ) ) {
            return '';
        }
        $lines = preg_split( '/\R/', self::get_text( 'authyo_chatlead_greeting_messages', __( 'Hi! Can we help you?', 'authyo-chatlead' ) ) );
        return trim( $lines[0] );
    }

    /**
     * Translatable texts of the chat.
     *
     * @return array
     */
    private function get_frontend_texts() {
        return array(
            // Window
            'open_chat'             => __( 'Open chat: {title}', 'authyo-chatlead' ),
            'close'                 => __( 'Close chat', 'authyo-chatlead' ),
            'you_said'              => __( 'You:', 'authyo-chatlead' ),
            'bot_said'              => __( 'Assistant:', 'authyo-chatlead' ),
            'writing'               => __( 'The assistant is writing', 'authyo-chatlead' ),
            'new_chat'              => __( 'Start a new chat', 'authyo-chatlead' ),
            'sound_on'              => __( 'Turn sound on', 'authyo-chatlead' ),
            'sound_off'             => __( 'Turn sound off', 'authyo-chatlead' ),
            'dismiss'               => __( 'Close this message', 'authyo-chatlead' ),
            'messages'              => __( 'Chat messages', 'authyo-chatlead' ),
            'message'               => __( 'Message', 'authyo-chatlead' ),
            'online'                => __( 'Online', 'authyo-chatlead' ),
            'offline'               => __( 'Offline', 'authyo-chatlead' ),
            'offline_message'       => __( "We're currently offline, but feel free to leave a message!", 'authyo-chatlead' ),
            'powered_by'            => __( 'Powered by Authyo ChatLead', 'authyo-chatlead' ),
            'send'                  => __( 'Send', 'authyo-chatlead' ),
            'next'                  => __( 'Next', 'authyo-chatlead' ),
            'skip'                  => __( 'Skip', 'authyo-chatlead' ),
            'retry'                 => __( 'Try again', 'authyo-chatlead' ),
            'yes'                   => __( 'Yes', 'authyo-chatlead' ),
            'no'                    => __( 'No', 'authyo-chatlead' ),

            // Problems
            'error'                 => __( 'Something went wrong. Please try again.', 'authyo-chatlead' ),
            'network_error'         => __( 'Connection problem. Please check your internet and try again.', 'authyo-chatlead' ),
            'timeout'               => __( 'This is taking too long. Please try again.', 'authyo-chatlead' ),
            'rate_limited'          => __( 'Too many messages. Please wait a moment.', 'authyo-chatlead' ),

            'confirm_new'           => __( 'Start a new chat? This chat will be deleted.', 'authyo-chatlead' ),
            'confirm_yes'           => __( 'Start new chat', 'authyo-chatlead' ),
            'cancel'                => __( 'Cancel', 'authyo-chatlead' ),
            'cut_off'               => __( 'The answer is not complete. Please ask again.', 'authyo-chatlead' ),
            'error_contact'         => __( 'You can also leave your contact details, and our team will answer you.', 'authyo-chatlead' ),

            // AI chat
            'contact_us'            => __( 'Contact Us', 'authyo-chatlead' ),
            'contact_prompt'        => __( 'Would you like to leave your contact details so our team can help you?', 'authyo-chatlead' ),
            'yes_contact'           => __( 'Yes, contact me', 'authyo-chatlead' ),
            'no_thanks'             => __( 'No, thanks', 'authyo-chatlead' ),
            'no_thanks_reply'       => __( 'No problem! Feel free to ask me anything else.', 'authyo-chatlead' ),
            'rate_chat'             => __( 'Was this helpful?', 'authyo-chatlead' ),
            'thanks_rating'         => __( 'Thanks for your feedback!', 'authyo-chatlead' ),

            // Contact form
            'lead_only_greeting'    => __( 'Hi! Leave your details here and our team will contact you.', 'authyo-chatlead' ),
            'lead_intro'            => __( "I'd love to connect you with our team. Let me collect a few details.", 'authyo-chatlead' ),
            'lead_success'          => __( 'Thank you! Our team will get back to you soon.', 'authyo-chatlead' ),
            'back_to_chat'          => __( 'Back to chat', 'authyo-chatlead' ),
            'form_kept'             => __( 'Your answers are kept. Press "Contact Us" to go on with them.', 'authyo-chatlead' ),
            'leave_details'         => __( 'Leave your details', 'authyo-chatlead' ),
            'start_again'           => __( 'Send another request', 'authyo-chatlead' ),
            'privacy_policy'        => __( 'Privacy Policy', 'authyo-chatlead' ),
            /* translators: do not translate the words in {braces}. */
            'progress'              => __( 'Question {current} of {total}', 'authyo-chatlead' ),
            'required'              => __( 'Please fill in this field.', 'authyo-chatlead' ),
            'must_accept'           => __( 'Please choose "Yes" to continue.', 'authyo-chatlead' ),
            'choose_one'            => __( 'Please choose at least one option.', 'authyo-chatlead' ),
            'choose_option'         => __( 'Choose an option', 'authyo-chatlead' ),
            'ask_name'              => __( 'What is your name?', 'authyo-chatlead' ),
            'invalid_name'          => __( 'Please enter a valid name (at least 2 characters)', 'authyo-chatlead' ),
            'ask_email'             => __( 'What is your email address?', 'authyo-chatlead' ),
            'invalid_email'         => __( 'Please enter a valid email address, for example name@example.com.', 'authyo-chatlead' ),
            'select_country'        => __( 'Please select your country.', 'authyo-chatlead' ),
            'select_country_option' => __( 'Select Country', 'authyo-chatlead' ),
            'please_select_country' => __( 'Please select a country', 'authyo-chatlead' ),
            'enter_phone'           => __( 'Please enter your phone number (without country code).', 'authyo-chatlead' ),
            'enter_full_phone'      => __( 'Please enter your phone number with country code, for example +1 555 123 4567.', 'authyo-chatlead' ),
            'invalid_phone'         => __( 'Please enter a valid phone number for the selected country', 'authyo-chatlead' ),
            'how_can_help'          => __( 'How can we help you?', 'authyo-chatlead' ),
            'ph_name'               => __( 'Your name', 'authyo-chatlead' ),
            'ph_email'              => __( 'your@email.com', 'authyo-chatlead' ),
            'ph_phone'              => __( 'Phone number', 'authyo-chatlead' ),
            'ph_message'            => __( 'Type your message...', 'authyo-chatlead' ),
            'check_details'         => __( 'Please check your details before you send them.', 'authyo-chatlead' ),
            'edit'                  => __( 'Edit', 'authyo-chatlead' ),

            // Codes
            'choose_otp_method'     => __( 'How would you like to receive your code?', 'authyo-chatlead' ),
            'voice_call'            => __( 'Voice call', 'authyo-chatlead' ),
            /* translators: do not translate the words in {braces}. */
            'code_sent_email'       => __( 'We sent a code to {contact}. Please enter it here. If you do not see it, check your spam folder too.', 'authyo-chatlead' ),
            /* translators: do not translate the words in {braces}. {method} is WhatsApp, SMS or Voice call. */
            'code_sent_phone'       => __( 'We sent a code to {contact} ({method}). Please enter it here.', 'authyo-chatlead' ),
            'otp_code'              => __( 'Code', 'authyo-chatlead' ),
            'verify'                => __( 'Verify', 'authyo-chatlead' ),
            'invalid_otp'           => __( 'The code has 4 to 6 digits.', 'authyo-chatlead' ),
            'otp_incorrect'         => __( 'That code is not right. Please check it and try again.', 'authyo-chatlead' ),
            'first_code_works'      => __( 'If you already got a code, you can still enter it.', 'authyo-chatlead' ),
            'otp_error'             => __( 'We could not send the code. Please try again.', 'authyo-chatlead' ),
            'resend_otp'            => __( 'Send a new code', 'authyo-chatlead' ),
            'try_another_method'    => __( 'Try another method', 'authyo-chatlead' ),
            'change_email'          => __( 'Change email', 'authyo-chatlead' ),
            'change_phone'          => __( 'Change phone number', 'authyo-chatlead' ),
            /* translators: shown to the site owner instead of an answer in the contact form until the visitor sends the form */
            'not_sent'              => __( '(contact form answer, not sent)', 'authyo-chatlead' ),
            /* translators: shown to the site owner instead of an answer in the contact form */
            'see_lead'              => __( '(contact form answer, see the lead)', 'authyo-chatlead' ),
            'continue_unverified'   => __( 'Continue without verification', 'authyo-chatlead' ),
            'email_verified'        => __( 'Your email is verified.', 'authyo-chatlead' ),
            'phone_verified'        => __( 'Your phone number is verified.', 'authyo-chatlead' ),
        );
    }

    /**
     * Get suggested questions from admin settings.
     *
     * @return array
     */
    private function get_suggested_questions() {
        $raw = get_option( 'authyo_ai_suggested_questions', '' );
        if ( empty( $raw ) ) {
            return array();
        }
        $lines = explode( "\n", $raw );
        $questions = array();
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( ! empty( $line ) ) {
                $questions[] = sanitize_text_field( $line );
            }
        }
        return array_slice( $questions, 0, 6 ); // max 6 suggestions
    }

    /**
     * Get active parameters as quick-action buttons for the frontend.
     *
     * Returns a lightweight array of parameter names and their first trigger
     * keyword so the frontend can render them as clickable buttons.
     *
     * @return array Array of { name, trigger } objects.
     */
    private function get_parameter_buttons() {
        $params_manager = new Authyo_AI_Parameters();
        $active         = $params_manager->get_all_active();
        $buttons        = array();

        foreach ( $active as $param ) {
            // Use the parameter name as the button label
            // Use the first trigger keyword as the message to send
            $keywords = array_map( 'trim', explode( ',', $param['trigger_keywords'] ) );
            $trigger  = ! empty( $keywords[0] ) ? $keywords[0] : $param['name'];

            $buttons[] = array(
                'name'    => sanitize_text_field( $param['name'] ),
                'trigger' => sanitize_text_field( $trigger ),
            );
        }

        return array_slice( $buttons, 0, 6 ); // max 6 parameter buttons
    }

    /**
     * Get business hours configuration.
     *
     * @return array
     */
    private function get_business_hours_config() {
        $enabled = get_option( 'authyo_ai_business_hours_enabled', false );
        if ( ! $enabled ) {
            return array( 'enabled' => false );
        }
        return array(
            'enabled'        => true,
            'offlineMessage' => get_option( 'authyo_ai_offline_message', '' ),
            'schedule'       => get_option( 'authyo_ai_business_schedule', array() ),
            // The hours are the site's, so the chat must not use the visitor's clock.
            'timezone'       => (string) get_option( 'timezone_string' ),
            'gmtOffset'      => (string) get_option( 'gmt_offset' ),
        );
    }

    /**
     * Get proactive chat triggers configuration.
     *
     * @return array
     */
    private function get_proactive_triggers() {
        $triggers = get_option( 'authyo_ai_proactive_triggers', array() );
        return is_array( $triggers ) ? $triggers : array();
    }

    /**
     * Create the knowledge base database table.
     * Called during plugin activation.
     */
    public static function create_tables() {
        global $wpdb;

        // Create all AI module tables
        Authyo_AI_Parameters::create_table();
        Authyo_AI_Conversation_Log::create_table();
        Authyo_AI_Fallback_Tracker::create_table();
        Authyo_AI_Response_Cache::create_table();

        // Usage tracker table (from modules)
        if ( class_exists( 'Authyo_Module_Usage_Tracker' ) ) {
            Authyo_Module_Usage_Tracker::create_table();
        } else {
            // Load and create if not yet loaded
            $module_path = plugin_dir_path( __FILE__ ) . '../modules/class-authyo-module-usage-tracker.php';
            if ( file_exists( $module_path ) ) {
                require_once $module_path;
                Authyo_Module_Usage_Tracker::create_table();
            }
        }

        $table_name      = $wpdb->prefix . 'authyo_ai_knowledge_base';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            source_id varchar(36) NOT NULL,
            source_type varchar(20) NOT NULL DEFAULT 'text',
            source_title varchar(255) NOT NULL DEFAULT '',
            source_ref text,
            chunk_index int(11) NOT NULL DEFAULT 0,
            content longtext NOT NULL,
            word_count int(11) NOT NULL DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY source_id (source_id),
            KEY source_type (source_type),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
}
