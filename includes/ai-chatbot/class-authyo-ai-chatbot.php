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

        // Admin settings
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        $loader->add_action( 'admin_menu', $settings, 'add_admin_menu' );
        $loader->add_action( 'admin_init', $settings, 'register_settings' );
        $loader->add_action( 'admin_enqueue_scripts', $settings, 'enqueue_admin_assets' );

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
     * Register the AI chat shortcode.
     */
    public function register_shortcodes() {
        add_shortcode( 'authyo_ai_chat', array( $this, 'render_shortcode' ) );
    }

    /**
     * Render the AI chat shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string HTML output.
     */
    public function render_shortcode( $atts ) {
        $mode        = self::get_chat_mode();
        $form_source = get_option( 'authyo_ai_form_source', 'builtin' );

        // Only skip in lead_only mode with builtin form (old widget handles it)
        // If CF7/WPForms is selected, we need the unified widget even in lead_only mode
        if ( $mode === 'lead_only' && $form_source === 'builtin' ) {
            return '';
        }
        $this->enqueue_frontend_assets();
        return '<div id="authyo-ai-chat-widget"></div>';
    }

    /**
     * Initialize the AI chat widget if enabled in settings.
     */
    public function init_widget() {
        $mode        = self::get_chat_mode();
        $form_source = get_option( 'authyo_ai_form_source', 'builtin' );

        // Only skip in lead_only mode with builtin form
        // If CF7/WPForms is selected, use unified widget even in lead_only mode
        if ( $mode === 'lead_only' && $form_source === 'builtin' ) {
            return;
        }

        if ( get_option( 'authyo_ai_enable_widget', false ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
            add_action( 'wp_footer', array( $this, 'render_widget' ) );
        }
    }

    /**
     * Render the widget in the footer.
     */
    public function render_widget() {
        echo '<div id="authyo-ai-chat-widget"></div>';
    }

    /**
     * Enqueue frontend CSS and JS based on chat mode.
     */
    public function enqueue_frontend_assets() {
        $plugin_url   = AUTHYO_CHATLEAD_URL;
        $mode         = self::get_chat_mode();
        $form_source  = get_option( 'authyo_ai_form_source', 'builtin' );

        // Build common params
        $form_config      = get_option( 'authyo_chatlead_form_config', array() );
        $lead_form_fields = isset( $form_config['fields'] ) ? $form_config['fields'] : array();

        $app_id        = get_option( 'authyo_chatlead_app_id', '' );
        $client_id     = get_option( 'authyo_chatlead_client_id', '' );
        $client_secret = get_option( 'authyo_chatlead_client_secret', '' );
        $api_configured = ! empty( $app_id ) && ! empty( $client_id ) && ! empty( $client_secret );

        // Use unified widget for: unified mode, OR lead_only with external form (CF7/WPForms)
        $use_unified = ( $mode === 'unified' || ( $mode === 'lead_only' && $form_source !== 'builtin' ) );

        if ( $use_unified ) {
            // Unified mode: one widget with AI + lead capture
            wp_enqueue_style( 'authyo-unified-chat', $plugin_url . 'frontend/css/authyo-unified-chat.css', array(), $this->version );
            wp_enqueue_script( 'authyo-unified-chat', $plugin_url . 'frontend/js/authyo-unified-chat.js', array( 'jquery' ), $this->version, true );

            wp_localize_script( 'authyo-unified-chat', 'authyoUnifiedParams', array(
                'restUrl'         => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'leadRestUrl'     => esc_url_raw( rest_url( 'authyo-chatlead/v1/' ) ),
                'nonce'           => wp_create_nonce( 'wp_rest' ),
                'chatMode'        => $mode,
                'formSource'      => sanitize_text_field( get_option( 'authyo_ai_form_source', 'builtin' ) ),
                'hideBranding'    => (bool) get_option( 'authyo_ai_hide_branding', false ),
                'suggestedQuestions' => $this->get_suggested_questions(),
                'parameterButtons'   => $this->get_parameter_buttons(),
                'businessHours'  => $this->get_business_hours_config(),
                'proactiveTriggers' => $this->get_proactive_triggers(),
                'widgetTitle'     => esc_html( get_option( 'authyo_ai_widget_title', __( 'AI Assistant', 'authyo-chatlead' ) ) ),
                'welcomeMessage'  => esc_html( get_option( 'authyo_ai_welcome_message', __( 'Hi! How can I help you today?', 'authyo-chatlead' ) ) ),
                'placeholder'     => esc_html( get_option( 'authyo_ai_placeholder', __( 'Type your question...', 'authyo-chatlead' ) ) ),
                'fallbackMessage' => esc_html( get_option( 'authyo_ai_fallback_message', __( "I couldn't find the answer to your question.", 'authyo-chatlead' ) ) ),
                'countryListUrl'  => esc_url_raw( content_url( '/uploads/authyo-chatlead/countries.json' ) ),
                'apiConfigured'   => $api_configured,
                'themeColor'      => sanitize_hex_color( get_option( 'authyo_chatlead_theme_color', '#0073aa' ) ),
                'i18n'            => array(
                    'send'               => __( 'Send', 'authyo-chatlead' ),
                    'online'             => __( 'Online', 'authyo-chatlead' ),
                    'close'              => __( 'Close chat', 'authyo-chatlead' ),
                    'new_chat'           => __( 'New conversation', 'authyo-chatlead' ),
                    'contact_us'         => __( 'Contact Us', 'authyo-chatlead' ),
                    'error'              => __( 'Something went wrong. Please try again.', 'authyo-chatlead' ),
                    'timeout'            => __( 'Response timed out. Please try again.', 'authyo-chatlead' ),
                    'rate_limited'       => __( 'Too many messages. Please wait a moment.', 'authyo-chatlead' ),
                    'contact_prompt'     => __( 'Would you like to leave your contact details so our team can help you?', 'authyo-chatlead' ),
                    'yes_contact'        => __( 'Yes, contact me', 'authyo-chatlead' ),
                    'no_thanks'          => __( 'No, thanks', 'authyo-chatlead' ),
                    'no_thanks_reply'    => __( 'No problem! Feel free to ask me anything else.', 'authyo-chatlead' ),
                    'lead_intro'         => __( "I'd love to connect you with our team. Let me collect a few details.", 'authyo-chatlead' ),
                    'lead_success'       => __( 'Thank you! Our team will get back to you soon.', 'authyo-chatlead' ),
                    'anything_else'      => __( 'Thanks {name}! Is there anything else I can help with?', 'authyo-chatlead' ),
                    'loading'            => __( 'Loading...', 'authyo-chatlead' ),
                    'submitting'         => __( 'Submitting your details...', 'authyo-chatlead' ),
                    'required'           => __( 'This field is required', 'authyo-chatlead' ),
                    'retry'              => __( 'Retry', 'authyo-chatlead' ),
                    'verified'           => __( 'verified', 'authyo-chatlead' ),
                    'verify'             => __( 'Verify', 'authyo-chatlead' ),
                    'next'               => __( 'Next', 'authyo-chatlead' ),
                    'ask_name'           => __( 'What is your name?', 'authyo-chatlead' ),
                    'invalid_name'       => __( 'Please enter a valid name (at least 2 characters)', 'authyo-chatlead' ),
                    'ask_email'          => __( 'What is your email address?', 'authyo-chatlead' ),
                    'invalid_email'      => __( 'Please enter a valid email address', 'authyo-chatlead' ),
                    'sending_otp'        => __( 'Sending OTP to', 'authyo-chatlead' ),
                    'otp_sent_email'     => __( 'OTP sent! Please check your email.', 'authyo-chatlead' ),
                    'otp_sent_phone'     => __( 'OTP sent! Please check your phone.', 'authyo-chatlead' ),
                    'otp_error'          => __( 'Error sending OTP. Please try again.', 'authyo-chatlead' ),
                    'enter_otp'          => __( 'Please enter the OTP sent to you.', 'authyo-chatlead' ),
                    'invalid_otp'        => __( 'Please enter a valid OTP (4-6 digits)', 'authyo-chatlead' ),
                    'otp_incorrect'      => __( 'The OTP is incorrect. Please try again.', 'authyo-chatlead' ),
                    'select_country'     => __( 'Please select your country.', 'authyo-chatlead' ),
                    'select_country_option' => __( 'Select Country', 'authyo-chatlead' ),
                    'please_select_country' => __( 'Please select a country', 'authyo-chatlead' ),
                    'enter_phone'        => __( 'Please enter your phone number (without country code).', 'authyo-chatlead' ),
                    'invalid_phone'      => __( 'Please enter a valid phone number (digits only)', 'authyo-chatlead' ),
                    'send_otp'           => __( 'Send OTP', 'authyo-chatlead' ),
                    'sending_otp_via'    => __( 'Sending OTP via', 'authyo-chatlead' ),
                    'choose_otp_method'  => __( 'How would you like to receive your OTP?', 'authyo-chatlead' ),
                    'how_can_help'       => __( 'How can we help you?', 'authyo-chatlead' ),
                    'powered_by'         => __( 'Powered by Authyo ChatLead', 'authyo-chatlead' ),
                    'rate_chat'          => __( 'Was this helpful?', 'authyo-chatlead' ),
                    'thanks_rating'      => __( 'Thanks for your feedback!', 'authyo-chatlead' ),
                    'email_transcript'   => __( 'Email me this conversation', 'authyo-chatlead' ),
                    'transcript_sent'    => __( 'Transcript sent!', 'authyo-chatlead' ),
                    'resend_otp'         => __( 'Resend OTP', 'authyo-chatlead' ),
                    'offline_message'    => __( "We're currently offline, but feel free to leave a message!", 'authyo-chatlead' ),
                    'lead_only_greeting' => __( "We're happy to help! Please leave your details and our team will connect with you shortly.", 'authyo-chatlead' ),
                ),
            ) );
        } else {
            // ai_only mode: standalone AI chat widget
            wp_enqueue_style( 'authyo-ai-chat', $plugin_url . 'frontend/css/authyo-ai-chat.css', array(), $this->version );
            wp_enqueue_script( 'authyo-ai-chat', $plugin_url . 'frontend/js/authyo-ai-chat.js', array( 'jquery' ), $this->version, true );

            wp_localize_script( 'authyo-ai-chat', 'authyoAIChatParams', array(
                'restUrl'         => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'leadRestUrl'     => esc_url_raw( rest_url( 'authyo-chatlead/v1/' ) ),
                'nonce'           => wp_create_nonce( 'wp_rest' ),
                'hideBranding'    => (bool) get_option( 'authyo_ai_hide_branding', false ),
                'widgetTitle'     => esc_html( get_option( 'authyo_ai_widget_title', __( 'AI Assistant', 'authyo-chatlead' ) ) ),
                'welcomeMessage'  => esc_html( get_option( 'authyo_ai_welcome_message', __( 'Hi! How can I help you today?', 'authyo-chatlead' ) ) ),
                'placeholder'     => esc_html( get_option( 'authyo_ai_placeholder', __( 'Type your question...', 'authyo-chatlead' ) ) ),
                'fallbackAction'  => 'message',
                'fallbackMessage' => esc_html( get_option( 'authyo_ai_fallback_message', __( "I couldn't find the answer to your question.", 'authyo-chatlead' ) ) ),
                'leadFormFields'  => $lead_form_fields,
                'themeColor'      => sanitize_hex_color( get_option( 'authyo_chatlead_theme_color', '#0073aa' ) ),
                'i18n'            => array(
                    'send'              => __( 'Send', 'authyo-chatlead' ),
                    'thinking'          => __( 'Thinking...', 'authyo-chatlead' ),
                    'error'             => __( 'Something went wrong. Please try again.', 'authyo-chatlead' ),
                    'close'             => __( 'Close chat', 'authyo-chatlead' ),
                    'contact_prompt'    => __( 'Would you like to leave your contact details so our team can help you?', 'authyo-chatlead' ),
                    'yes_contact'       => __( 'Yes, contact me', 'authyo-chatlead' ),
                    'no_thanks'         => __( 'No, thanks', 'authyo-chatlead' ),
                    'no_thanks_reply'   => __( 'No problem! Feel free to ask me anything else.', 'authyo-chatlead' ),
                    'contact_submitted' => __( 'Thank you! Our team will get back to you soon.', 'authyo-chatlead' ),
                    'submit'            => __( 'Submit', 'authyo-chatlead' ),
                    'submitting'        => __( 'Submitting...', 'authyo-chatlead' ),
                    'required'          => __( 'This field is required', 'authyo-chatlead' ),
                    'powered_by'        => __( 'Powered by Authyo ChatLead', 'authyo-chatlead' ),
                    'rate_limited'      => __( 'You are sending messages too quickly. Please wait a moment.', 'authyo-chatlead' ),
                ),
            ) );
        }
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
