<?php
/**
 * AI Chatbot Admin Settings.
 *
 * Renders settings pages for AI configuration and knowledge base management.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Settings {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Add submenu pages under the existing Authyo ChatLead menu.
     */
    public function add_admin_menu() {
        add_submenu_page(
            $this->plugin_name,
            __( 'AI Chatbot', 'authyo-chatlead' ),
            __( 'AI Chatbot', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-ai-chatbot',
            array( $this, 'render_settings_page' )
        );

        add_submenu_page(
            $this->plugin_name,
            __( 'Knowledge Base', 'authyo-chatlead' ),
            __( 'Knowledge Base', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-knowledge-base',
            array( $this, 'render_knowledge_base_page' )
        );

        add_submenu_page(
            $this->plugin_name,
            __( 'Parameters', 'authyo-chatlead' ),
            __( 'Parameters', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-parameters',
            array( $this, 'render_parameters_page' )
        );

        add_submenu_page(
            $this->plugin_name,
            __( 'Chat Records', 'authyo-chatlead' ),
            __( 'Chat Records', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-chat-records',
            array( $this, 'render_chat_records_page' )
        );
    }

    /**
     * Register all AI settings.
     */
    public function register_settings() {
        // AI Provider
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_provider', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_api_key', array( 'sanitize_callback' => array( $this, 'sanitize_api_key' ) ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_model', array( 'sanitize_callback' => 'sanitize_text_field' ) );

        // Chat mode
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_chat_mode', array( 'sanitize_callback' => array( $this, 'sanitize_chat_mode' ) ) );

        // Chat settings - sync both widget options so only one controls visibility
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_enable_widget', array(
            'sanitize_callback' => function ( $value ) {
                $enabled = rest_sanitize_boolean( $value );
                // Keep the old lead capture widget option in sync
                update_option( 'authyo_chatlead_enable_widget', $enabled );
                return $enabled;
            },
        ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_widget_title', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_welcome_message', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_placeholder', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_max_tokens', array( 'sanitize_callback' => array( $this, 'sanitize_max_tokens' ) ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_temperature', array( 'sanitize_callback' => array( $this, 'sanitize_temperature' ) ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_system_instructions', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );

        // Fallback settings
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_fallback_action', array( 'sanitize_callback' => array( $this, 'sanitize_fallback_action' ) ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_fallback_message', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );

        // Branding
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_hide_branding', array( 'sanitize_callback' => 'rest_sanitize_boolean' ) );

        // Suggested questions
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_suggested_questions', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );

        // Response cache TTL
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_cache_ttl', array( 'sanitize_callback' => 'absint' ) );

        // Webhook
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_webhook_url', array( 'sanitize_callback' => 'esc_url_raw' ) );

        // Business hours
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_business_hours_enabled', array( 'sanitize_callback' => 'rest_sanitize_boolean' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_offline_message', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_business_schedule', array( 'sanitize_callback' => array( $this, 'sanitize_schedule' ) ) );

        // URL auto-refresh
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_url_refresh_interval', array( 'sanitize_callback' => 'sanitize_text_field' ) );

        // OTP settings (also registered under AI group so unified settings form can save them)
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_app_id', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_client_id', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_client_secret', array( 'sanitize_callback' => array( $this, 'sanitize_otp_secret' ) ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_enable_email', array( 'sanitize_callback' => 'rest_sanitize_boolean' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_email_to', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_email_from', array( 'sanitize_callback' => 'sanitize_email' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_email_subject', array( 'sanitize_callback' => 'sanitize_text_field' ) );

        // Module settings (registered here so they save via the AI settings group form)
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_dark_mode', array(
            'sanitize_callback' => function ( $v ) {
                return in_array( $v, array( 'auto', 'light', 'dark' ), true ) ? $v : 'auto';
            },
        ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_widget_position', array(
            'sanitize_callback' => function ( $v ) {
                return in_array( $v, array( 'bottom-right', 'bottom-left' ), true ) ? $v : 'bottom-right';
            },
        ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_prune_days', array( 'sanitize_callback' => 'absint' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_multilang_enabled', array( 'sanitize_callback' => 'rest_sanitize_boolean' ) );

        // Form integration options (registered here so hidden fields on Settings page work)
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_form_source', array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_ai_form_id', array( 'sanitize_callback' => 'absint' ) );

        // Color customization options (also registered in Customizer, but needed here for the unified Settings page)
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_theme_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_robot_accent_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_robot_eye_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_bot_msg_bg', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
        register_setting( $this->plugin_name . '-ai', 'authyo_chatlead_bot_msg_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
    }

    /**
     * Sanitize and encrypt the API key.
     *
     * @param string $input The raw API key.
     * @return string Encrypted key or existing value.
     */
    public function sanitize_api_key( $input ) {
        if ( empty( $input ) ) {
            return get_option( 'authyo_ai_api_key' );
        }
        // Skip if already encrypted (base64 string containing :: separator)
        $decoded = base64_decode( $input, true );
        if ( $decoded !== false && strpos( $decoded, '::' ) !== false ) {
            return $input;
        }
        return $this->encrypt( trim( $input ) );
    }

    /**
     * Sanitize and encrypt the OTP client secret.
     *
     * @param string $input The raw secret.
     * @return string Encrypted secret or existing value.
     */
    public function sanitize_otp_secret( $input ) {
        if ( empty( $input ) ) {
            return get_option( 'authyo_chatlead_client_secret' );
        }
        // Skip if already encrypted (base64 string containing :: separator)
        $decoded = base64_decode( $input, true );
        if ( $decoded !== false && strpos( $decoded, '::' ) !== false ) {
            return $input;
        }
        return $this->encrypt( trim( $input ) );
    }

    /**
     * Encrypt a value using AES-256-CBC.
     *
     * @param string $value The plain text value.
     * @return string Base64-encoded encrypted value.
     */
    private function encrypt( $value ) {
        $key       = substr( hash( 'sha256', wp_salt( 'auth' ), true ), 0, 32 );
        $iv        = openssl_random_pseudo_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );
        $encrypted = openssl_encrypt( $value, 'aes-256-cbc', $key, 0, $iv );
        return base64_encode( $encrypted . '::' . $iv );
    }

    /**
     * Sanitize temperature value (0.0 - 2.0).
     *
     * @param mixed $value The input value.
     * @return float
     */
    public function sanitize_temperature( $value ) {
        $value = (float) $value;
        return max( 0.0, min( 2.0, $value ) );
    }

    /**
     * Sanitize fallback action.
     *
     * @param string $value The input value.
     * @return string
     */
    public function sanitize_fallback_action( $value ) {
        return in_array( $value, array( 'contact_form', 'message' ), true ) ? $value : 'contact_form';
    }

    /**
     * Sanitize business hours schedule.
     *
     * @param mixed $value The input value.
     * @return array
     */
    public function sanitize_schedule( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }
        $days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
        $clean = array();
        foreach ( $days as $day ) {
            if ( isset( $value[ $day ] ) && is_array( $value[ $day ] ) ) {
                $clean[ $day ] = array(
                    'open'   => sanitize_text_field( isset( $value[ $day ]['open'] ) ? $value[ $day ]['open'] : '09:00' ),
                    'close'  => sanitize_text_field( isset( $value[ $day ]['close'] ) ? $value[ $day ]['close'] : '17:00' ),
                    'closed' => ! empty( $value[ $day ]['closed'] ),
                );
            }
        }
        return $clean;
    }

    /**
     * Sanitize max tokens (enforce 100-4096 range).
     *
     * @param mixed $value The input value.
     * @return int
     */
    public function sanitize_max_tokens( $value ) {
        return max( 100, min( 4096, absint( $value ) ) );
    }

    /**
     * Sanitize chat mode.
     *
     * @param string $value The input value.
     * @return string
     */
    public function sanitize_chat_mode( $value ) {
        return in_array( $value, array( 'unified', 'ai_only', 'lead_only' ), true ) ? $value : 'unified';
    }

    /**
     * Enqueue admin assets for AI settings pages.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_admin_assets( $hook ) {
        // AI Chatbot settings page
        if ( $hook === 'authyo-chatlead_page_authyo-chatlead-ai-chatbot' ) {
            wp_enqueue_style(
                'authyo-ai-admin',
                AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css',
                array(),
                $this->version
            );

            wp_enqueue_script(
                'authyo-ai-admin',
                AUTHYO_CHATLEAD_URL . 'admin/js/authyo-ai-admin.js',
                array( 'jquery' ),
                $this->version,
                true
            );

            wp_localize_script( 'authyo-ai-admin', 'authyoAIAdminParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'models'  => $this->get_all_models(),
                'i18n'    => array(
                    'confirm_clear' => __( 'Are you sure you want to clear the entire knowledge base? This cannot be undone.', 'authyo-chatlead' ),
                    'confirm_delete' => __( 'Are you sure you want to delete this source?', 'authyo-chatlead' ),
                    'adding'        => __( 'Adding...', 'authyo-chatlead' ),
                    'importing'     => __( 'Importing URL...', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                    'add_to_kb'      => __( 'Add to Knowledge Base', 'authyo-chatlead' ),
                    'import_url'     => __( 'Import URL', 'authyo-chatlead' ),
                    'delete_label'   => __( 'Delete', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Parameters page
        if ( $hook === 'authyo-chatlead_page_authyo-chatlead-parameters' ) {
            wp_enqueue_style( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css', array(), $this->version );
            wp_enqueue_script( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-ai-admin.js', array( 'jquery' ), $this->version, true );

            wp_localize_script( 'authyo-ai-admin', 'authyoAIAdminParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'i18n'    => array(
                    'confirm_delete' => __( 'Are you sure you want to delete this parameter?', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                    'saving'         => __( 'Saving...', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Chat Records page
        if ( $hook === 'authyo-chatlead_page_authyo-chatlead-chat-records' ) {
            wp_enqueue_style( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css', array(), $this->version );
            wp_enqueue_script( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-ai-admin.js', array( 'jquery' ), $this->version, true );

            wp_localize_script( 'authyo-ai-admin', 'authyoAIAdminParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'i18n'    => array(
                    'confirm_delete'  => __( 'Are you sure you want to delete this conversation? This cannot be undone.', 'authyo-chatlead' ),
                    'deleting'        => __( 'Deleting...', 'authyo-chatlead' ),
                    'loading'         => __( 'Loading...', 'authyo-chatlead' ),
                    'view_transcript' => __( 'View Transcript', 'authyo-chatlead' ),
                    'hide_transcript' => __( 'Hide Transcript', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Knowledge Base page
        if ( $hook === 'authyo-chatlead_page_authyo-chatlead-knowledge-base' ) {
            wp_enqueue_style(
                'authyo-ai-admin',
                AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css',
                array(),
                $this->version
            );

            wp_enqueue_script(
                'authyo-ai-admin',
                AUTHYO_CHATLEAD_URL . 'admin/js/authyo-ai-admin.js',
                array( 'jquery' ),
                $this->version,
                true
            );

            wp_localize_script( 'authyo-ai-admin', 'authyoAIAdminParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'i18n'    => array(
                    'confirm_clear'  => __( 'Are you sure you want to clear the entire knowledge base? This cannot be undone.', 'authyo-chatlead' ),
                    'confirm_delete' => __( 'Are you sure you want to delete this source?', 'authyo-chatlead' ),
                    'adding'         => __( 'Adding...', 'authyo-chatlead' ),
                    'importing'      => __( 'Importing URL...', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                ),
            ) );
        }
    }

    /**
     * Get all available models across all providers.
     *
     * @return array
     */
    private function get_all_models() {
        return array(
            'openai'   => ( new Authyo_AI_OpenAI() )->get_available_models(),
            'claude'   => ( new Authyo_AI_Claude() )->get_available_models(),
            'gemini'   => ( new Authyo_AI_Gemini() )->get_available_models(),
            'mistral'  => ( new Authyo_AI_Mistral() )->get_available_models(),
            'deepseek' => ( new Authyo_AI_DeepSeek() )->get_available_models(),
            'groq'     => ( new Authyo_AI_Groq() )->get_available_models(),
            'cohere'   => ( new Authyo_AI_Cohere() )->get_available_models(),
        );
    }

    /**
     * Render the AI Chatbot settings page.
     */
    public function render_settings_page() {
        $provider    = get_option( 'authyo_ai_provider', 'openai' );
        $has_key     = ! empty( get_option( 'authyo_ai_api_key', '' ) );
        $model       = get_option( 'authyo_ai_model', '' );
        $widget_on   = get_option( 'authyo_ai_enable_widget', false );
        $fallback    = get_option( 'authyo_ai_fallback_action', 'contact_form' );

        // Get KB stats for the dashboard
        $kb    = new Authyo_AI_Knowledge_Base();
        $stats = $kb->get_stats();

        // Determine readiness
        $is_ready     = $has_key && $stats['total_sources'] > 0;
        $provider_labels = array(
            'openai'   => 'OpenAI (ChatGPT)',
            'claude'   => 'Claude (Anthropic)',
            'gemini'   => 'Google Gemini',
            'mistral'  => 'Mistral AI',
            'deepseek' => 'DeepSeek',
            'groq'     => 'Groq',
            'cohere'   => 'Cohere',
        );
        $provider_label = isset( $provider_labels[ $provider ] ) ? $provider_labels[ $provider ] : $provider;
        $models_list    = $this->get_all_models();
        $model_label    = isset( $models_list[ $provider ][ $model ] ) ? $models_list[ $provider ][ $model ] : $model;
        ?>
        <div class="wrap authyo-ai-settings-wrap">
            <h1><?php esc_html_e( 'AI Chatbot Settings', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Configure the AI-powered chatbot that answers visitor questions using your knowledge base.', 'authyo-chatlead' ); ?></p>

            <!-- Configuration Status Dashboard -->
            <div class="authyo-ai-dashboard <?php echo $is_ready ? 'ready' : 'not-ready'; ?>">
                <div class="authyo-ai-dashboard-header">
                    <span class="authyo-ai-dashboard-icon"><?php echo $is_ready ? '&#9989;' : '&#9888;&#65039;'; ?></span>
                    <span class="authyo-ai-dashboard-title">
                        <?php
                        if ( $is_ready ) {
                            esc_html_e( 'AI Chatbot is Ready', 'authyo-chatlead' );
                        } else {
                            esc_html_e( 'AI Chatbot Setup Incomplete', 'authyo-chatlead' );
                        }
                        ?>
                    </span>
                </div>

                <div class="authyo-ai-dashboard-cards">
                    <!-- API Key Status -->
                    <div class="authyo-ai-dash-card <?php echo $has_key ? 'ok' : 'warn'; ?>">
                        <div class="authyo-ai-dash-card-icon"><?php echo $has_key ? '&#128273;' : '&#128274;'; ?></div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php
                                if ( $has_key ) {
                                    echo esc_html( $provider_label );
                                    if ( $model_label ) {
                                        echo ' &middot; ' . esc_html( $model_label );
                                    }
                                } else {
                                    esc_html_e( 'Not configured', 'authyo-chatlead' );
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Knowledge Base Status -->
                    <div class="authyo-ai-dash-card <?php echo $stats['total_sources'] > 0 ? 'ok' : 'warn'; ?>">
                        <div class="authyo-ai-dash-card-icon">&#128218;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Knowledge Base', 'authyo-chatlead' ); ?></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php
                                if ( $stats['total_sources'] > 0 ) {
                                    printf(
                                        /* translators: 1: source count, 2: word count, 3: chunk count */
                                        esc_html__( '%1$d sources &middot; %2$s words &middot; %3$d chunks', 'authyo-chatlead' ),
                                        esc_html( $stats['total_sources'] ),
                                        esc_html( number_format_i18n( $stats['total_words'] ) ),
                                        esc_html( $stats['total_chunks'] )
                                    );
                                } else {
                                    echo '<a href="' . esc_url( admin_url( 'admin.php?page=authyo-chatlead-knowledge-base' ) ) . '">';
                                    esc_html_e( 'No content added yet - Add content', 'authyo-chatlead' );
                                    echo '</a>';
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Widget Status -->
                    <div class="authyo-ai-dash-card <?php echo $widget_on ? 'ok' : 'neutral'; ?>">
                        <div class="authyo-ai-dash-card-icon"><?php echo $widget_on ? '&#127760;' : '&#128196;'; ?></div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Deployment', 'authyo-chatlead' ); ?></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php
                                if ( $widget_on ) {
                                    esc_html_e( 'Widget active on all pages', 'authyo-chatlead' );
                                } else {
                                    esc_html_e( 'Shortcode only: [authyo_ai_chat]', 'authyo-chatlead' );
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Fallback Status -->
                    <div class="authyo-ai-dash-card neutral">
                        <div class="authyo-ai-dash-card-icon">&#128172;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Fallback', 'authyo-chatlead' ); ?></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php
                                if ( $fallback === 'contact_form' ) {
                                    esc_html_e( 'Show contact form', 'authyo-chatlead' );
                                } else {
                                    esc_html_e( 'Show custom message', 'authyo-chatlead' );
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ( $stats['total_sources'] > 0 && ! empty( $stats['sources_by_type'] ) ) : ?>
                <div class="authyo-ai-dashboard-detail">
                    <?php
                    $type_labels = array();
                    foreach ( $stats['sources_by_type'] as $type => $count ) {
                        $label = $type === 'url' ? __( 'Web pages', 'authyo-chatlead' ) : __( 'Text entries', 'authyo-chatlead' );
                        $type_labels[] = $count . ' ' . $label;
                    }
                    echo esc_html( implode( ' &middot; ', $type_labels ) );

                    if ( $stats['newest_entry'] ) {
                        echo ' &middot; ';
                        printf(
                            /* translators: %s: date */
                            esc_html__( 'Last updated: %s', 'authyo-chatlead' ),
                            esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $stats['newest_entry'] ) ) )
                        );
                    }
                    ?>
                </div>
                <?php endif; ?>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields( $this->plugin_name . '-ai' ); ?>

                <!-- Chat Mode Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Chat Mode', 'authyo-chatlead' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Choose how the chatbot works on your website.', 'authyo-chatlead' ); ?></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Mode', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php $chat_mode = get_option( 'authyo_ai_chat_mode', 'unified' ); ?>
                                <fieldset>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_chat_mode" value="unified"
                                               <?php checked( $chat_mode, 'unified' ); ?> />
                                        <strong><?php esc_html_e( 'AI + Lead Capture (Unified)', 'authyo-chatlead' ); ?></strong>
                                        <span class="authyo-ai-mode-badge authyo-ai-mode-badge-recommended"><?php esc_html_e( 'Recommended', 'authyo-chatlead' ); ?></span>
                                        <p class="description" style="margin-left: 24px; margin-top: 4px;">
                                            <?php esc_html_e( 'AI answers visitor questions from the knowledge base. When it cannot answer, the chatbot smoothly transitions to collect contact details using your configured form fields. One widget, one conversation.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                    <br/>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_chat_mode" value="ai_only"
                                               <?php checked( $chat_mode, 'ai_only' ); ?> />
                                        <strong><?php esc_html_e( 'AI Only', 'authyo-chatlead' ); ?></strong>
                                        <p class="description" style="margin-left: 24px; margin-top: 4px;">
                                            <?php esc_html_e( 'AI chatbot answers questions from the knowledge base. Fallback shows a custom message only (no lead capture).', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                    <br/>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_chat_mode" value="lead_only"
                                               <?php checked( $chat_mode, 'lead_only' ); ?> />
                                        <strong><?php esc_html_e( 'Lead Capture Only', 'authyo-chatlead' ); ?></strong>
                                        <p class="description" style="margin-left: 24px; margin-top: 4px;">
                                            <?php esc_html_e( 'Original conversational lead capture form with step-by-step fields and OTP verification. No AI features.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- AI Provider Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'AI Provider', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Provider', 'authyo-chatlead' ); ?></th>
                            <td>
                                <select name="authyo_ai_provider" id="authyo-ai-provider">
                                    <option value="openai" <?php selected( $provider, 'openai' ); ?>><?php esc_html_e( 'OpenAI (ChatGPT)', 'authyo-chatlead' ); ?></option>
                                    <option value="claude" <?php selected( $provider, 'claude' ); ?>><?php esc_html_e( 'Claude (Anthropic)', 'authyo-chatlead' ); ?></option>
                                    <option value="gemini" <?php selected( $provider, 'gemini' ); ?>><?php esc_html_e( 'Google Gemini', 'authyo-chatlead' ); ?></option>
                                    <option value="mistral" <?php selected( $provider, 'mistral' ); ?>><?php esc_html_e( 'Mistral AI', 'authyo-chatlead' ); ?></option>
                                    <option value="deepseek" <?php selected( $provider, 'deepseek' ); ?>><?php esc_html_e( 'DeepSeek', 'authyo-chatlead' ); ?></option>
                                    <option value="groq" <?php selected( $provider, 'groq' ); ?>><?php esc_html_e( 'Groq', 'authyo-chatlead' ); ?></option>
                                    <option value="cohere" <?php selected( $provider, 'cohere' ); ?>><?php esc_html_e( 'Cohere', 'authyo-chatlead' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="password" name="authyo_ai_api_key" value="" class="regular-text"
                                       placeholder="<?php esc_attr_e( 'Enter API key to update', 'authyo-chatlead' ); ?>" />
                                <?php if ( $has_key ) : ?>
                                    <p class="description authyo-ai-key-set">&check; <?php esc_html_e( 'API key is set and encrypted.', 'authyo-chatlead' ); ?></p>
                                <?php endif; ?>
                                <p class="description" id="authyo-ai-key-help">
                                    <span class="dashicons dashicons-info"></span>
                                    <span id="authyo-ai-key-help-text">
                                        <?php esc_html_e( 'Get your API key from', 'authyo-chatlead' ); ?>
                                        <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener" id="authyo-ai-key-link"><span id="authyo-ai-key-link-text"><?php esc_html_e( 'OpenAI Dashboard', 'authyo-chatlead' ); ?></span></a>
                                    </span>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></th>
                            <td>
                                <select name="authyo_ai_model" id="authyo-ai-model">
                                    <!-- Options populated by JavaScript based on provider selection -->
                                </select>
                                <p class="description"><?php esc_html_e( 'Select the AI model to use for chat responses.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Test Connection', 'authyo-chatlead' ); ?></th>
                            <td>
                                <button type="button" id="authyo-ai-test-btn" class="button button-secondary"><?php esc_html_e( 'Test AI Connection', 'authyo-chatlead' ); ?></button>
                                <span id="authyo-ai-test-result" style="margin-left: 10px;"></span>
                                <p class="description"><?php esc_html_e( 'Save your settings first, then click to verify the API key and model are working.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Widget Settings Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Widget Settings', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Enable Widget', 'authyo-chatlead' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_ai_enable_widget" value="1"
                                           <?php checked( get_option( 'authyo_ai_enable_widget' ), 1 ); ?> />
                                    <?php esc_html_e( 'Display AI chatbot widget on all pages', 'authyo-chatlead' ); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e( 'Or use the [authyo_ai_chat] shortcode on specific pages.', 'authyo-chatlead' ); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Widget Title', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="text" name="authyo_ai_widget_title"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_widget_title', 'AI Assistant' ) ); ?>"
                                       class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Welcome Message', 'authyo-chatlead' ); ?></th>
                            <td>
                                <textarea name="authyo_ai_welcome_message" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_welcome_message', 'Hi! How can I help you today?' ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'The first message displayed when a visitor opens the chat.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Input Placeholder', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="text" name="authyo_ai_placeholder"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_placeholder', 'Type your question...' ) ); ?>"
                                       class="regular-text" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Hide Branding', 'authyo-chatlead' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_ai_hide_branding" value="1"
                                           <?php checked( get_option( 'authyo_ai_hide_branding' ), 1 ); ?> />
                                    <?php esc_html_e( 'Hide "Powered by Authyo ChatLead" link in the chat widget footer', 'authyo-chatlead' ); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- AI Behavior Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'AI Behavior', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Max Tokens', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="number" name="authyo_ai_max_tokens"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_max_tokens', 1024 ) ); ?>"
                                       min="100" max="4096" step="1" />
                                <p class="description"><?php esc_html_e( 'Maximum length of AI responses. Higher values cost more per response (100-4096).', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Temperature', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="number" name="authyo_ai_temperature"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_temperature', 0.7 ) ); ?>"
                                       min="0" max="2" step="0.1" />
                                <p class="description"><?php esc_html_e( 'Controls randomness. Lower = more focused, Higher = more creative (0.0-2.0).', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Custom Instructions', 'authyo-chatlead' ); ?></th>
                            <td>
                                <textarea name="authyo_ai_system_instructions" rows="4" class="large-text"
                                          placeholder="<?php esc_attr_e( 'e.g., Always greet visitors by name if they provide it. Keep responses under 3 sentences.', 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_system_instructions', '' ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'Additional instructions for the AI. These are added to the system prompt.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Fallback Settings Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Fallback Behavior', 'authyo-chatlead' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'What happens when the AI cannot find an answer in the knowledge base.', 'authyo-chatlead' ); ?></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Fallback Action', 'authyo-chatlead' ); ?></th>
                            <td>
                                <fieldset>
                                    <label>
                                        <input type="radio" name="authyo_ai_fallback_action" value="contact_form"
                                               <?php checked( get_option( 'authyo_ai_fallback_action', 'contact_form' ), 'contact_form' ); ?> />
                                        <strong><?php esc_html_e( 'Show Contact Form', 'authyo-chatlead' ); ?></strong>
                                        <p class="description" style="margin-left: 24px;">
                                            <?php esc_html_e( 'Display the existing lead capture form so visitors can submit their contact details for follow-up.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                    <br/>
                                    <label>
                                        <input type="radio" name="authyo_ai_fallback_action" value="message"
                                               <?php checked( get_option( 'authyo_ai_fallback_action', 'contact_form' ), 'message' ); ?> />
                                        <strong><?php esc_html_e( 'Show Custom Message', 'authyo-chatlead' ); ?></strong>
                                        <p class="description" style="margin-left: 24px;">
                                            <?php esc_html_e( 'Display a custom message configured below instead of the contact form.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Fallback Message', 'authyo-chatlead' ); ?></th>
                            <td>
                                <textarea name="authyo_ai_fallback_message" rows="3" class="large-text"
                                          placeholder="<?php esc_attr_e( "I couldn't find the answer to your question. Please contact our team for assistance.", 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_fallback_message', '' ) ); ?></textarea>
                                <p class="description">
                                    <?php esc_html_e( 'Displayed when the AI cannot answer from the knowledge base. Used as the prompt message before the contact form (Option 1) or as the final message (Option 2).', 'authyo-chatlead' ); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Suggested Questions Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Suggested Questions', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Quick Reply Buttons', 'authyo-chatlead' ); ?></th>
                            <td>
                                <textarea name="authyo_ai_suggested_questions" rows="5" class="large-text"
                                          placeholder="<?php esc_attr_e( "What services do you offer?\nHow can I contact you?\nWhat are your working hours?", 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_suggested_questions', '' ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'One question per line (max 6). These appear as clickable buttons in the chat widget.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Advanced Settings Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Advanced Settings', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Response Cache (hours)', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="number" name="authyo_ai_cache_ttl"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_cache_ttl', 12 ) ); ?>"
                                       min="0" max="168" step="1" />
                                <p class="description"><?php esc_html_e( 'Cache identical questions to save API tokens. Set to 0 to disable caching.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Webhook URL', 'authyo-chatlead' ); ?></th>
                            <td>
                                <input type="url" name="authyo_ai_webhook_url"
                                       value="<?php echo esc_attr( get_option( 'authyo_ai_webhook_url', '' ) ); ?>"
                                       class="regular-text" placeholder="https://hooks.zapier.com/..." />
                                <p class="description"><?php esc_html_e( 'Send lead data to this URL when a new lead is submitted. Works with Zapier, Make, n8n, etc.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'URL Auto-Refresh', 'authyo-chatlead' ); ?></th>
                            <td>
                                <select name="authyo_ai_url_refresh_interval">
                                    <?php $interval = get_option( 'authyo_ai_url_refresh_interval', 'manual' ); ?>
                                    <option value="manual" <?php selected( $interval, 'manual' ); ?>><?php esc_html_e( 'Manual only', 'authyo-chatlead' ); ?></option>
                                    <option value="daily" <?php selected( $interval, 'daily' ); ?>><?php esc_html_e( 'Daily', 'authyo-chatlead' ); ?></option>
                                    <option value="weekly" <?php selected( $interval, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'authyo-chatlead' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'Automatically re-fetch imported URLs to keep knowledge base content up to date.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Business Hours Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Business Hours', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Enable Business Hours', 'authyo-chatlead' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_ai_business_hours_enabled" value="1"
                                           <?php checked( get_option( 'authyo_ai_business_hours_enabled' ), 1 ); ?> />
                                    <?php esc_html_e( 'Show different behavior outside business hours', 'authyo-chatlead' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Offline Message', 'authyo-chatlead' ); ?></th>
                            <td>
                                <textarea name="authyo_ai_offline_message" rows="2" class="large-text"
                                          placeholder="<?php esc_attr_e( "We're currently offline, but feel free to leave a message!", 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_offline_message', '' ) ); ?></textarea>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Schedule', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php
                                $schedule = get_option( 'authyo_ai_business_schedule', array() );
                                $days = array(
                                    'monday'    => __( 'Monday', 'authyo-chatlead' ),
                                    'tuesday'   => __( 'Tuesday', 'authyo-chatlead' ),
                                    'wednesday' => __( 'Wednesday', 'authyo-chatlead' ),
                                    'thursday'  => __( 'Thursday', 'authyo-chatlead' ),
                                    'friday'    => __( 'Friday', 'authyo-chatlead' ),
                                    'saturday'  => __( 'Saturday', 'authyo-chatlead' ),
                                    'sunday'    => __( 'Sunday', 'authyo-chatlead' ),
                                );
                                foreach ( $days as $key => $label ) :
                                    $day_data = isset( $schedule[ $key ] ) ? $schedule[ $key ] : array( 'open' => '09:00', 'close' => '17:00', 'closed' => false );
                                ?>
                                <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                                    <label style="width:100px;font-weight:500;"><?php echo esc_html( $label ); ?></label>
                                    <input type="time" name="authyo_ai_business_schedule[<?php echo esc_attr( $key ); ?>][open]"
                                           value="<?php echo esc_attr( $day_data['open'] ); ?>" style="width:120px;" />
                                    <span>-</span>
                                    <input type="time" name="authyo_ai_business_schedule[<?php echo esc_attr( $key ); ?>][close]"
                                           value="<?php echo esc_attr( $day_data['close'] ); ?>" style="width:120px;" />
                                    <label>
                                        <input type="checkbox" name="authyo_ai_business_schedule[<?php echo esc_attr( $key ); ?>][closed]" value="1"
                                               <?php checked( ! empty( $day_data['closed'] ) ); ?> />
                                        <?php esc_html_e( 'Closed', 'authyo-chatlead' ); ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Appearance & Display Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Appearance & Display', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Dark Mode', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php $dark = get_option( 'authyo_ai_dark_mode', 'auto' ); ?>
                                <select name="authyo_ai_dark_mode">
                                    <option value="auto" <?php selected( $dark, 'auto' ); ?>><?php esc_html_e( 'Auto (follow system)', 'authyo-chatlead' ); ?></option>
                                    <option value="light" <?php selected( $dark, 'light' ); ?>><?php esc_html_e( 'Always Light', 'authyo-chatlead' ); ?></option>
                                    <option value="dark" <?php selected( $dark, 'dark' ); ?>><?php esc_html_e( 'Always Dark', 'authyo-chatlead' ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Widget Position', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php $pos = get_option( 'authyo_ai_widget_position', 'bottom-right' ); ?>
                                <select name="authyo_ai_widget_position">
                                    <option value="bottom-right" <?php selected( $pos, 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'authyo-chatlead' ); ?></option>
                                    <option value="bottom-left" <?php selected( $pos, 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'authyo-chatlead' ); ?></option>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Data Management Section -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Data Management', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Auto-Delete Old Chats', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php $prune = get_option( 'authyo_ai_prune_days', 0 ); ?>
                                <select name="authyo_ai_prune_days">
                                    <option value="0" <?php selected( $prune, 0 ); ?>><?php esc_html_e( 'Never (keep all)', 'authyo-chatlead' ); ?></option>
                                    <option value="30" <?php selected( $prune, 30 ); ?>><?php esc_html_e( 'After 30 days', 'authyo-chatlead' ); ?></option>
                                    <option value="60" <?php selected( $prune, 60 ); ?>><?php esc_html_e( 'After 60 days', 'authyo-chatlead' ); ?></option>
                                    <option value="90" <?php selected( $prune, 90 ); ?>><?php esc_html_e( 'After 90 days', 'authyo-chatlead' ); ?></option>
                                    <option value="180" <?php selected( $prune, 180 ); ?>><?php esc_html_e( 'After 180 days', 'authyo-chatlead' ); ?></option>
                                    <option value="365" <?php selected( $prune, 365 ); ?>><?php esc_html_e( 'After 1 year', 'authyo-chatlead' ); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e( 'Automatically delete old chat conversations and expired cache entries.', 'authyo-chatlead' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Multi-Language Support', 'authyo-chatlead' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_ai_multilang_enabled" value="1"
                                           <?php checked( get_option( 'authyo_ai_multilang_enabled' ), 1 ); ?> />
                                    <?php esc_html_e( 'Enable Unicode keyword extraction for non-English knowledge bases (Arabic, Chinese, Hindi, etc.)', 'authyo-chatlead' ); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(); ?>

                <div class="authyo-ai-footer">
                    <p class="description">
                        <strong><?php esc_html_e( 'Shortcode:', 'authyo-chatlead' ); ?></strong>
                        <code>[authyo_ai_chat]</code> -
                        <?php esc_html_e( 'Add this to any page or post to display the AI chatbot.', 'authyo-chatlead' ); ?>
                    </p>
                </div>
            </form>
        </div>

        <?php
        // Pass current model/provider to JS via wp_add_inline_script
        wp_add_inline_script( 'authyo-ai-admin',
            'var authyoAICurrentModel = ' . wp_json_encode( $model ) . ';'
            . 'var authyoAICurrentProvider = ' . wp_json_encode( $provider ) . ';',
            'before'
        );
    }

    /**
     * Render the Knowledge Base management page.
     */
    public function render_knowledge_base_page() {
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Knowledge Base', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Add content that the AI chatbot will use to answer visitor questions.', 'authyo-chatlead' ); ?></p>

            <!-- KB Summary Dashboard (populated by JS) -->
            <div id="authyo-ai-kb-dashboard" class="authyo-ai-kb-dashboard" style="display:none;"></div>

            <!-- Add Content Tabs -->
            <div class="authyo-ai-kb-tabs">
                <button class="authyo-ai-kb-tab active" data-tab="text"><?php esc_html_e( 'Add Text', 'authyo-chatlead' ); ?></button>
                <button class="authyo-ai-kb-tab" data-tab="url"><?php esc_html_e( 'Import URL', 'authyo-chatlead' ); ?></button>
            </div>

            <!-- Add Text Tab -->
            <div class="authyo-ai-kb-panel active" id="authyo-ai-kb-panel-text">
                <div class="authyo-ai-kb-form">
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-ai-kb-title"><?php esc_html_e( 'Title / Label', 'authyo-chatlead' ); ?></label>
                        <input type="text" id="authyo-ai-kb-title" class="regular-text"
                               placeholder="<?php esc_attr_e( 'e.g., About Us, Services, FAQ', 'authyo-chatlead' ); ?>" />
                    </div>
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-ai-kb-content"><?php esc_html_e( 'Content', 'authyo-chatlead' ); ?></label>
                        <textarea id="authyo-ai-kb-content" rows="10" class="large-text"
                                  placeholder="<?php esc_attr_e( 'Paste your text content here. This can include company information, service descriptions, FAQs, contact details, or any other information you want the chatbot to know about.', 'authyo-chatlead' ); ?>"></textarea>
                    </div>
                    <button id="authyo-ai-kb-add-text" class="button button-primary"><?php esc_html_e( 'Add to Knowledge Base', 'authyo-chatlead' ); ?></button>
                </div>
            </div>

            <!-- Import URL Tab -->
            <div class="authyo-ai-kb-panel" id="authyo-ai-kb-panel-url">
                <div class="authyo-ai-kb-form">
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-ai-kb-url"><?php esc_html_e( 'Webpage URL', 'authyo-chatlead' ); ?></label>
                        <input type="url" id="authyo-ai-kb-url" class="regular-text"
                               placeholder="<?php esc_attr_e( 'https://example.com/about-us', 'authyo-chatlead' ); ?>" />
                        <p class="description"><?php esc_html_e( 'The page content will be extracted and added to the knowledge base.', 'authyo-chatlead' ); ?></p>
                    </div>
                    <button id="authyo-ai-kb-add-url" class="button button-primary"><?php esc_html_e( 'Import URL', 'authyo-chatlead' ); ?></button>
                </div>
            </div>

            <!-- Status Message -->
            <div id="authyo-ai-kb-status" class="authyo-ai-kb-status" style="display:none;"></div>

            <!-- Sources List -->
            <div class="authyo-ai-kb-sources">
                <h2>
                    <?php esc_html_e( 'Knowledge Base Sources', 'authyo-chatlead' ); ?>
                    <span id="authyo-ai-kb-count" class="authyo-ai-kb-count"></span>
                </h2>
                <div id="authyo-ai-kb-sources-list">
                    <p class="authyo-ai-kb-loading"><?php esc_html_e( 'Loading sources...', 'authyo-chatlead' ); ?></p>
                </div>
                <div class="authyo-ai-kb-actions" style="margin-top: 15px;">
                    <button id="authyo-ai-kb-clear-all" class="button button-link-delete"><?php esc_html_e( 'Clear Entire Knowledge Base', 'authyo-chatlead' ); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Parameters management page.
     */
    public function render_parameters_page() {
        $params = new Authyo_AI_Parameters();
        $stats  = $params->get_stats();
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Parameters', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Define predefined answers for common questions. Parameters are checked before the AI API, saving tokens and giving instant responses.', 'authyo-chatlead' ); ?></p>

            <!-- Stats -->
            <?php if ( $stats['total'] > 0 ) : ?>
            <div class="authyo-ai-kb-summary" style="margin-bottom:20px;">
                <div class="authyo-ai-kb-stat-cards">
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['total'] ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Total', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['active'] ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Active', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( number_format_i18n( $stats['total_hits'] ) ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Total Hits', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Add Parameter Form -->
            <div class="authyo-ai-kb-panel active" style="border:1px solid #ccd0d4;border-radius:4px;">
                <h3 style="margin-top:0;"><?php esc_html_e( 'Add New Parameter', 'authyo-chatlead' ); ?></h3>
                <div class="authyo-ai-kb-form">
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-param-name"><?php esc_html_e( 'Parameter Name', 'authyo-chatlead' ); ?></label>
                        <input type="text" id="authyo-param-name" class="regular-text"
                               placeholder="<?php esc_attr_e( 'e.g., Support Contact, Pricing, Working Hours', 'authyo-chatlead' ); ?>" />
                    </div>
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-param-value"><?php esc_html_e( 'Value', 'authyo-chatlead' ); ?></label>
                        <textarea id="authyo-param-value" rows="3" class="large-text"
                                  placeholder="<?php esc_attr_e( 'e.g., Email: support@example.com | Phone: +1-234-567-8900', 'authyo-chatlead' ); ?>"></textarea>
                        <p class="description"><?php esc_html_e( 'The factual answer content. This is what the chatbot will use to respond.', 'authyo-chatlead' ); ?></p>
                    </div>
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-param-keywords"><?php esc_html_e( 'Trigger Keywords', 'authyo-chatlead' ); ?></label>
                        <input type="text" id="authyo-param-keywords" class="large-text"
                               placeholder="<?php esc_attr_e( 'support, contact, email, phone, reach, help', 'authyo-chatlead' ); ?>" />
                        <p class="description"><?php esc_html_e( 'Comma-separated keywords. When a visitor question matches these words, this parameter is used. Multi-word phrases are supported.', 'authyo-chatlead' ); ?></p>
                    </div>
                    <div class="authyo-ai-kb-field">
                        <label for="authyo-param-template"><?php esc_html_e( 'Response Template (optional)', 'authyo-chatlead' ); ?></label>
                        <textarea id="authyo-param-template" rows="2" class="large-text"
                                  placeholder="<?php esc_attr_e( 'You can contact our support team at {value}', 'authyo-chatlead' ); ?>"></textarea>
                        <p class="description"><?php esc_html_e( 'Optional template. Use {value} as placeholder. If empty, the raw Value is used.', 'authyo-chatlead' ); ?></p>
                    </div>
                    <div style="display:flex;gap:20px;align-items:center;margin-bottom:10px;">
                        <label>
                            <input type="checkbox" id="authyo-param-ai-format" checked />
                            <?php esc_html_e( 'Use AI to format response naturally (uses minimal tokens)', 'authyo-chatlead' ); ?>
                        </label>
                    </div>
                    <button id="authyo-param-add-btn" class="button button-primary"><?php esc_html_e( 'Add Parameter', 'authyo-chatlead' ); ?></button>
                </div>
            </div>

            <!-- Status -->
            <div id="authyo-param-status" class="authyo-ai-kb-status" style="display:none;"></div>

            <!-- Parameters List -->
            <div class="authyo-ai-kb-sources" style="margin-top:20px;">
                <h2><?php esc_html_e( 'Active Parameters', 'authyo-chatlead' ); ?></h2>
                <div id="authyo-param-list">
                    <p class="authyo-ai-kb-loading"><?php esc_html_e( 'Loading parameters...', 'authyo-chatlead' ); ?></p>
                </div>
            </div>

            <!-- How It Works -->
            <div class="authyo-ai-section" style="margin-top:20px;">
                <h3 style="margin-top:0;"><?php esc_html_e( 'How Parameters Work', 'authyo-chatlead' ); ?></h3>
                <p class="description">
                    <?php esc_html_e( 'When a visitor asks a question, the chatbot checks Parameters first. If a match is found, the response is served instantly without calling the AI API. This saves tokens and provides faster, more accurate answers for common questions.', 'authyo-chatlead' ); ?>
                </p>
                <p class="description" style="margin-top:10px;">
                    <strong><?php esc_html_e( 'Flow:', 'authyo-chatlead' ); ?></strong>
                    <?php esc_html_e( 'Visitor Question → Parameters (instant) → Response Cache → Knowledge Base + AI API', 'authyo-chatlead' ); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Chat Records page.
     */
    public function render_chat_records_page() {
        $log   = new Authyo_AI_Conversation_Log();
        $stats = $log->get_stats();
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Chat Records', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'View all conversations between visitors and the AI chatbot.', 'authyo-chatlead' ); ?></p>

            <!-- Stats Bar -->
            <div class="authyo-ai-kb-summary" style="margin-bottom:20px;">
                <div class="authyo-ai-kb-stat-cards">
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['total_conversations'] ?? 0 ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Total Chats', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['total_today'] ?? 0 ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Today', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['total_with_fallback'] ?? 0 ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'With Fallback', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( $stats['total_with_leads'] ?? 0 ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'With Leads', 'authyo-chatlead' ); ?></div>
                    </div>
                    <div class="authyo-ai-kb-stat">
                        <div class="authyo-ai-kb-stat-number"><?php echo esc_html( round( $stats['avg_messages_per_conversation'] ?? 0, 1 ) ); ?></div>
                        <div class="authyo-ai-kb-stat-label"><?php esc_html_e( 'Avg Messages', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="authyo-ai-section" style="padding:12px 16px;">
                <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
                    <div>
                        <label style="font-size:12px;font-weight:500;"><?php esc_html_e( 'Search', 'authyo-chatlead' ); ?></label><br>
                        <input type="text" id="authyo-cr-search" placeholder="<?php esc_attr_e( 'Session ID or IP...', 'authyo-chatlead' ); ?>" style="width:180px;">
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:500;"><?php esc_html_e( 'From', 'authyo-chatlead' ); ?></label><br>
                        <input type="date" id="authyo-cr-from" style="width:140px;">
                    </div>
                    <div>
                        <label style="font-size:12px;font-weight:500;"><?php esc_html_e( 'To', 'authyo-chatlead' ); ?></label><br>
                        <input type="date" id="authyo-cr-to" style="width:140px;">
                    </div>
                    <label style="font-size:13px;"><input type="checkbox" id="authyo-cr-fallback"> <?php esc_html_e( 'Fallback only', 'authyo-chatlead' ); ?></label>
                    <label style="font-size:13px;"><input type="checkbox" id="authyo-cr-leads"> <?php esc_html_e( 'With leads only', 'authyo-chatlead' ); ?></label>
                    <button class="button" id="authyo-cr-filter"><?php esc_html_e( 'Filter', 'authyo-chatlead' ); ?></button>
                </div>
            </div>

            <!-- Conversations Table -->
            <div class="authyo-ai-kb-sources" style="margin-top:15px;">
                <div id="authyo-chat-records-table">
                    <p class="authyo-ai-kb-loading"><?php esc_html_e( 'Loading chat records...', 'authyo-chatlead' ); ?></p>
                </div>
                <div id="authyo-cr-pagination" style="margin-top:15px;text-align:center;"></div>
            </div>
        </div>
        <?php
    }
}
