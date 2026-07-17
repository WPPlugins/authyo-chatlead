<?php
/**
 * Setup Wizard Module.
 *
 * 5-step onboarding wizard shown on first plugin activation.
 *
 * @since      1.2.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Setup_Wizard {

    /**
     * @var string Plugin name.
     */
    private $plugin_name;

    /**
     * @var string Plugin version.
     */
    private $version;

    /**
     * @param string $plugin_name
     * @param string $version
     */
    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Register all hooks via the loader.
     *
     * @param Authyo_ChatLead_Loader $loader
     */
    public function init( $loader ) {
        $loader->add_action( 'admin_init', $this, 'maybe_show_notice' );
        $loader->add_action( 'admin_menu', $this, 'register_wizard_page' );
        $loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_wizard_assets' );
        $this->register_ajax( $loader );
    }

    /**
     * Register AJAX handlers.
     *
     * @param Authyo_ChatLead_Loader $loader
     */
    public function register_ajax( $loader ) {
        $loader->add_action( 'wp_ajax_authyo_chatlead_wizard_save', $this, 'handle_wizard_save' );
        $loader->add_action( 'wp_ajax_authyo_chatlead_wizard_test', $this, 'handle_wizard_test' );
    }

    /**
     * Show admin notice banner if wizard not yet completed.
     */
    public function maybe_show_notice() {
        if ( get_option( 'authyo_ai_wizard_completed', false ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        add_action( 'admin_notices', array( $this, 'render_welcome_notice' ) );
    }

    /**
     * Render the dismissible welcome banner.
     */
    public function render_welcome_notice() {
        $wizard_url = admin_url( 'admin.php?page=authyo-chatlead-setup-wizard' );
        ?>
        <div class="notice notice-info is-dismissible authyo-wizard-notice">
            <p>
                <strong><?php esc_html_e( 'Welcome to Authyo ChatLead!', 'authyo-chatlead' ); ?></strong>
                <?php esc_html_e( 'Set up your AI chatbot in 5 easy steps.', 'authyo-chatlead' ); ?>
                &nbsp;
                <a href="<?php echo esc_url( $wizard_url ); ?>" class="button button-primary" style="margin-left:8px;">
                    <?php esc_html_e( 'Start Setup', 'authyo-chatlead' ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Register hidden wizard page (not visible in menu).
     */
    public function register_wizard_page() {
        add_submenu_page(
            null,
            __( 'Authyo ChatLead Setup Wizard', 'authyo-chatlead' ),
            __( 'Setup Wizard', 'authyo-chatlead' ),
            'manage_options',
            'authyo-chatlead-setup-wizard',
            array( $this, 'render_wizard_page' )
        );
    }

    /**
     * Enqueue CSS and JS only on the wizard page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_wizard_assets( $hook ) {
        if ( 'admin_page_authyo-chatlead-setup-wizard' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'authyo-setup-wizard',
            AUTHYO_CHATLEAD_URL . 'admin/css/authyo-setup-wizard.css',
            array(),
            $this->version
        );

        wp_enqueue_script(
            'authyo-setup-wizard',
            AUTHYO_CHATLEAD_URL . 'admin/js/authyo-setup-wizard.js',
            array( 'jquery' ),
            $this->version,
            true
        );

        wp_localize_script( 'authyo-setup-wizard', 'authyoWizardParams', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'authyo_wizard_nonce' ),
            'settingsUrl'   => admin_url( 'admin.php?page=' . $this->plugin_name . '-settings' ),
            'providers'     => $this->get_providers(),
            'models'        => $this->get_all_models(),
            'i18n'          => array(
                'testing'        => __( 'Testing...', 'authyo-chatlead' ),
                'saving'         => __( 'Saving...', 'authyo-chatlead' ),
                'test_success'   => __( 'Connection successful!', 'authyo-chatlead' ),
                'test_fail'      => __( 'Connection failed. Please check your API key.', 'authyo-chatlead' ),
                'select_provider' => __( 'Please select an AI provider to continue.', 'authyo-chatlead' ),
                'enter_api_key'  => __( 'Please enter your API key to continue.', 'authyo-chatlead' ),
                'saving_error'   => __( 'Error saving settings. Please try again.', 'authyo-chatlead' ),
            ),
        ) );
    }

    /**
     * Render the full-page 5-step wizard.
     */
    public function render_wizard_page() {
        $provider  = get_option( 'authyo_ai_provider', '' );
        $model     = get_option( 'authyo_ai_model', '' );
        $has_key   = ! empty( get_option( 'authyo_ai_api_key', '' ) );
        $suggested = get_option( 'authyo_ai_suggested_questions', '' );
        $widget_on = get_option( 'authyo_ai_enable_widget', false );

        $providers = $this->get_providers();
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo( 'charset' ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php esc_html_e( 'Authyo ChatLead Setup Wizard', 'authyo-chatlead' ); ?></title>
            <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook ?>
            <?php do_action( 'admin_enqueue_scripts', 'admin_page_authyo-chatlead-setup-wizard' ); ?>
            <?php wp_head(); ?>
        </head>
        <body class="authyo-wizard-body">

        <div class="authyo-wizard-wrap">

            <!-- Header -->
            <div class="authyo-wizard-header">
                <div class="authyo-wizard-logo">
                    <strong>Authyo ChatLead</strong>
                </div>
                <div class="authyo-wizard-header-title">
                    <?php esc_html_e( 'Setup Wizard', 'authyo-chatlead' ); ?>
                </div>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $this->plugin_name . '-ai-chatbot' ) ); ?>"
                   class="authyo-wizard-skip">
                    <?php esc_html_e( 'Skip for now', 'authyo-chatlead' ); ?>
                </a>
            </div>

            <!-- Progress Bar -->
            <div class="authyo-wizard-progress">
                <div class="authyo-wizard-progress-track">
                    <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                        <div class="authyo-wizard-progress-step <?php echo 1 === $i ? 'active' : ''; ?>"
                             data-step="<?php echo esc_attr( $i ); ?>">
                            <div class="authyo-wizard-progress-dot">
                                <span class="authyo-wizard-progress-num"><?php echo esc_html( $i ); ?></span>
                            </div>
                            <div class="authyo-wizard-progress-label">
                                <?php
                                $labels = array(
                                    1 => __( 'AI Provider', 'authyo-chatlead' ),
                                    2 => __( 'API Key', 'authyo-chatlead' ),
                                    3 => __( 'Content', 'authyo-chatlead' ),
                                    4 => __( 'Questions', 'authyo-chatlead' ),
                                    5 => __( 'Enable', 'authyo-chatlead' ),
                                );
                                echo esc_html( $labels[ $i ] );
                                ?>
                            </div>
                        </div>
                        <?php if ( $i < 5 ) : ?>
                            <div class="authyo-wizard-progress-line"></div>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- Wizard Card -->
            <div class="authyo-wizard-card">

                <!-- Step 1: Choose AI Provider -->
                <div class="authyo-wizard-step active" id="authyo-wizard-step-1">
                    <div class="authyo-wizard-step-header">
                        <h2><?php esc_html_e( 'Choose Your AI Provider', 'authyo-chatlead' ); ?></h2>
                        <p><?php esc_html_e( 'Select the AI service you want to use to power your chatbot. You will need an API key from your chosen provider.', 'authyo-chatlead' ); ?></p>
                    </div>

                    <div class="authyo-wizard-provider-grid">
                        <?php foreach ( $providers as $key => $info ) : ?>
                            <label class="authyo-wizard-provider-card">
                                <input type="radio" name="wizard_provider" value="<?php echo esc_attr( $key ); ?>"
                                    <?php checked( $provider, $key ); ?> />
                                <div class="authyo-wizard-provider-inner">
                                    <div class="authyo-wizard-provider-icon"><?php echo esc_html( $info['icon'] ); ?></div>
                                    <div class="authyo-wizard-provider-name"><?php echo esc_html( $info['name'] ); ?></div>
                                    <div class="authyo-wizard-provider-desc"><?php echo esc_html( $info['desc'] ); ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="authyo-wizard-model-row" id="authyo-wizard-model-row" style="display:none;">
                        <label for="wizard_model"><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></label>
                        <select id="wizard_model" name="wizard_model">
                            <!-- Populated by JS -->
                        </select>
                    </div>

                    <div class="authyo-wizard-validation" id="authyo-step1-error" style="display:none;">
                        <?php esc_html_e( 'Please select an AI provider to continue.', 'authyo-chatlead' ); ?>
                    </div>

                    <div class="authyo-wizard-actions">
                        <button type="button" class="button authyo-wizard-skip-all" id="authyo-wizard-skip-all" style="color:#666;">
                            <?php esc_html_e( 'Skip — I just need Lead Capture', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" class="button button-primary authyo-wizard-next" data-step="1">
                            <?php esc_html_e( 'Next: API Key', 'authyo-chatlead' ); ?> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Step 2: Enter API Key -->
                <div class="authyo-wizard-step" id="authyo-wizard-step-2">
                    <div class="authyo-wizard-step-header">
                        <h2><?php esc_html_e( 'Enter Your API Key', 'authyo-chatlead' ); ?></h2>
                        <p id="authyo-wizard-api-help">
                            <?php esc_html_e( 'Paste the API key from your AI provider dashboard. It will be encrypted before storage.', 'authyo-chatlead' ); ?>
                        </p>
                    </div>

                    <div class="authyo-wizard-field">
                        <label for="wizard_api_key"><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></label>
                        <div class="authyo-wizard-api-key-row">
                            <input type="password" id="wizard_api_key" name="wizard_api_key"
                                   class="authyo-wizard-input"
                                   placeholder="<?php esc_attr_e( 'sk-... or your provider key', 'authyo-chatlead' ); ?>" />
                            <button type="button" id="authyo-wizard-toggle-key" class="button button-secondary">
                                <?php esc_html_e( 'Show', 'authyo-chatlead' ); ?>
                            </button>
                        </div>
                        <?php if ( $has_key ) : ?>
                            <p class="authyo-wizard-key-set">
                                &#10003; <?php esc_html_e( 'An API key is already saved. Leave blank to keep existing key.', 'authyo-chatlead' ); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="authyo-wizard-field">
                        <div id="authyo-wizard-provider-link">
                            <!-- Populated by JS with link to provider's API key page -->
                        </div>
                    </div>

                    <div class="authyo-wizard-test-row">
                        <button type="button" id="authyo-wizard-test-btn" class="button button-secondary">
                            <?php esc_html_e( 'Test Connection', 'authyo-chatlead' ); ?>
                        </button>
                        <span id="authyo-wizard-test-result" class="authyo-wizard-test-result"></span>
                    </div>

                    <div class="authyo-wizard-validation" id="authyo-step2-error" style="display:none;">
                        <?php esc_html_e( 'Please enter your API key to continue.', 'authyo-chatlead' ); ?>
                    </div>

                    <div class="authyo-wizard-actions">
                        <button type="button" class="button button-secondary authyo-wizard-back" data-step="2">
                            &larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" class="button button-primary authyo-wizard-next" data-step="2">
                            <?php esc_html_e( 'Next: Add Content', 'authyo-chatlead' ); ?> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Step 3: Add Your First Content -->
                <div class="authyo-wizard-step" id="authyo-wizard-step-3">
                    <div class="authyo-wizard-step-header">
                        <h2><?php esc_html_e( 'Add Your First Content', 'authyo-chatlead' ); ?></h2>
                        <p><?php esc_html_e( 'Give the AI some knowledge about your business. You can add more content later from the Knowledge Base page.', 'authyo-chatlead' ); ?></p>
                    </div>

                    <div class="authyo-wizard-tabs">
                        <button type="button" class="authyo-wizard-tab active" data-tab="kb-text">
                            <?php esc_html_e( 'Paste Text', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" class="authyo-wizard-tab" data-tab="kb-url">
                            <?php esc_html_e( 'Import URL', 'authyo-chatlead' ); ?>
                        </button>
                    </div>

                    <div class="authyo-wizard-tab-panel active" id="authyo-wizard-panel-kb-text">
                        <div class="authyo-wizard-field">
                            <label for="wizard_kb_title"><?php esc_html_e( 'Title / Label', 'authyo-chatlead' ); ?></label>
                            <input type="text" id="wizard_kb_title" name="wizard_kb_title"
                                   class="authyo-wizard-input"
                                   placeholder="<?php esc_attr_e( 'e.g., About Us, Services, FAQ', 'authyo-chatlead' ); ?>" />
                        </div>
                        <div class="authyo-wizard-field">
                            <label for="wizard_kb_text"><?php esc_html_e( 'Content', 'authyo-chatlead' ); ?></label>
                            <textarea id="wizard_kb_text" name="wizard_kb_text" rows="7" class="authyo-wizard-textarea"
                                      placeholder="<?php esc_attr_e( 'Paste your company info, services, FAQs, or any content the chatbot should know about...', 'authyo-chatlead' ); ?>"></textarea>
                        </div>
                    </div>

                    <div class="authyo-wizard-tab-panel" id="authyo-wizard-panel-kb-url">
                        <div class="authyo-wizard-field">
                            <label for="wizard_kb_url"><?php esc_html_e( 'Webpage URL', 'authyo-chatlead' ); ?></label>
                            <input type="url" id="wizard_kb_url" name="wizard_kb_url"
                                   class="authyo-wizard-input"
                                   placeholder="https://yoursite.com/about" />
                            <p class="authyo-wizard-hint">
                                <?php esc_html_e( 'The page content will be fetched and added to the knowledge base.', 'authyo-chatlead' ); ?>
                            </p>
                        </div>
                    </div>

                    <p class="authyo-wizard-optional-note">
                        <?php esc_html_e( 'This step is optional. You can skip it and add content later.', 'authyo-chatlead' ); ?>
                    </p>

                    <div class="authyo-wizard-actions">
                        <button type="button" class="button button-secondary authyo-wizard-back" data-step="3">
                            &larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" class="button button-primary authyo-wizard-next" data-step="3">
                            <?php esc_html_e( 'Next: Suggested Questions', 'authyo-chatlead' ); ?> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Step 4: Set Suggested Questions -->
                <div class="authyo-wizard-step" id="authyo-wizard-step-4">
                    <div class="authyo-wizard-step-header">
                        <h2><?php esc_html_e( 'Set Suggested Questions', 'authyo-chatlead' ); ?></h2>
                        <p><?php esc_html_e( 'These appear as clickable buttons in the chat widget, helping visitors quickly ask common questions.', 'authyo-chatlead' ); ?></p>
                    </div>

                    <div class="authyo-wizard-field">
                        <label for="wizard_suggested_questions"><?php esc_html_e( 'Suggested Questions', 'authyo-chatlead' ); ?></label>
                        <textarea id="wizard_suggested_questions" name="wizard_suggested_questions"
                                  rows="6" class="authyo-wizard-textarea"
                                  placeholder="<?php esc_attr_e( "What services do you offer?\nHow can I contact you?\nWhat are your working hours?\nDo you offer free consultations?", 'authyo-chatlead' ); ?>"><?php echo esc_textarea( $suggested ); ?></textarea>
                        <p class="authyo-wizard-hint">
                            <?php esc_html_e( 'One question per line (max 6). Leave blank to skip.', 'authyo-chatlead' ); ?>
                        </p>
                    </div>

                    <div class="authyo-wizard-actions">
                        <button type="button" class="button button-secondary authyo-wizard-back" data-step="4">
                            &larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" class="button button-primary authyo-wizard-next" data-step="4">
                            <?php esc_html_e( 'Next: Enable Widget', 'authyo-chatlead' ); ?> &rarr;
                        </button>
                    </div>
                </div>

                <!-- Step 5: Enable Widget + Review -->
                <div class="authyo-wizard-step" id="authyo-wizard-step-5">
                    <div class="authyo-wizard-step-header">
                        <h2><?php esc_html_e( 'Enable Widget & Review', 'authyo-chatlead' ); ?></h2>
                        <p><?php esc_html_e( "Almost done! Review your settings and enable the chatbot widget.", 'authyo-chatlead' ); ?></p>
                    </div>

                    <div class="authyo-wizard-field authyo-wizard-enable-row">
                        <label class="authyo-wizard-toggle-label">
                            <input type="checkbox" id="wizard_enable_widget" name="wizard_enable_widget" value="1"
                                   <?php checked( $widget_on, 1 ); ?> />
                            <div class="authyo-wizard-toggle-switch"></div>
                            <div class="authyo-wizard-toggle-text">
                                <strong><?php esc_html_e( 'Enable chat widget on all pages', 'authyo-chatlead' ); ?></strong>
                                <span><?php esc_html_e( 'Displays the floating chat button across your entire website.', 'authyo-chatlead' ); ?></span>
                            </div>
                        </label>
                    </div>

                    <!-- Configuration Summary -->
                    <div class="authyo-wizard-summary">
                        <h3><?php esc_html_e( 'Configuration Summary', 'authyo-chatlead' ); ?></h3>
                        <ul class="authyo-wizard-summary-list" id="authyo-wizard-summary-list">
                            <li>
                                <span class="authyo-wizard-summary-label"><?php esc_html_e( 'AI Provider', 'authyo-chatlead' ); ?></span>
                                <span class="authyo-wizard-summary-value" id="summary-provider">&mdash;</span>
                            </li>
                            <li>
                                <span class="authyo-wizard-summary-label"><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></span>
                                <span class="authyo-wizard-summary-value" id="summary-model">&mdash;</span>
                            </li>
                            <li>
                                <span class="authyo-wizard-summary-label"><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></span>
                                <span class="authyo-wizard-summary-value" id="summary-api-key">&mdash;</span>
                            </li>
                            <li>
                                <span class="authyo-wizard-summary-label"><?php esc_html_e( 'First Content', 'authyo-chatlead' ); ?></span>
                                <span class="authyo-wizard-summary-value" id="summary-content">&mdash;</span>
                            </li>
                            <li>
                                <span class="authyo-wizard-summary-label"><?php esc_html_e( 'Suggested Questions', 'authyo-chatlead' ); ?></span>
                                <span class="authyo-wizard-summary-value" id="summary-questions">&mdash;</span>
                            </li>
                        </ul>
                    </div>

                    <div id="authyo-wizard-save-error" class="authyo-wizard-validation" style="display:none;"></div>

                    <div class="authyo-wizard-actions">
                        <button type="button" class="button button-secondary authyo-wizard-back" data-step="5">
                            &larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?>
                        </button>
                        <button type="button" id="authyo-wizard-finish" class="button authyo-wizard-finish-btn">
                            <?php esc_html_e( 'Finish Setup', 'authyo-chatlead' ); ?> &#10003;
                        </button>
                    </div>
                </div>

            </div><!-- .authyo-wizard-card -->

        </div><!-- .authyo-wizard-wrap -->

        <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }

    /**
     * AJAX handler: save all wizard settings and mark wizard completed.
     */
    public function handle_wizard_save() {
        check_ajax_referer( 'authyo_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'authyo-chatlead' ) ) );
        }

        $provider   = sanitize_text_field( isset( $_POST['provider'] ) ? wp_unslash( $_POST['provider'] ) : '' );
        $api_key    = sanitize_text_field( isset( $_POST['api_key'] ) ? wp_unslash( $_POST['api_key'] ) : '' );
        $model      = sanitize_text_field( isset( $_POST['model'] ) ? wp_unslash( $_POST['model'] ) : '' );
        $suggested  = sanitize_textarea_field( isset( $_POST['suggested_questions'] ) ? wp_unslash( $_POST['suggested_questions'] ) : '' );
        $enable_widget = ! empty( $_POST['enable_widget'] );

        // KB content (optional).
        $kb_type  = sanitize_text_field( isset( $_POST['kb_type'] ) ? wp_unslash( $_POST['kb_type'] ) : '' );
        $kb_text  = sanitize_textarea_field( isset( $_POST['kb_text'] ) ? wp_unslash( $_POST['kb_text'] ) : '' );
        $kb_title = sanitize_text_field( isset( $_POST['kb_title'] ) ? wp_unslash( $_POST['kb_title'] ) : '' );
        $kb_url   = esc_url_raw( isset( $_POST['kb_url'] ) ? wp_unslash( $_POST['kb_url'] ) : '' );

        // Validate provider.
        $valid_providers = array( 'openai', 'claude', 'gemini', 'mistral', 'deepseek', 'groq', 'cohere' );
        if ( ! in_array( $provider, $valid_providers, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid AI provider selected.', 'authyo-chatlead' ) ) );
        }

        // Save provider + model.
        update_option( 'authyo_ai_provider', $provider );
        update_option( 'authyo_ai_model', $model );

        // Save encrypted API key if provided.
        if ( ! empty( $api_key ) ) {
            $encrypted = $this->encrypt( $api_key );
            update_option( 'authyo_ai_api_key', $encrypted );
        }

        // Save suggested questions.
        update_option( 'authyo_ai_suggested_questions', $suggested );

        // Save widget setting.
        update_option( 'authyo_ai_enable_widget', $enable_widget );

        // Save KB content if provided.
        if ( 'url' === $kb_type && ! empty( $kb_url ) ) {
            if ( class_exists( 'Authyo_AI_Knowledge_Base' ) ) {
                $kb = new Authyo_AI_Knowledge_Base();
                $kb->add_url( $kb_url );
            }
        } elseif ( 'text' === $kb_type && ! empty( $kb_text ) ) {
            if ( class_exists( 'Authyo_AI_Knowledge_Base' ) ) {
                $kb = new Authyo_AI_Knowledge_Base();
                $kb->add_text( $kb_title, $kb_text );
            }
        }

        // Mark wizard as completed.
        update_option( 'authyo_ai_wizard_completed', true );

        wp_send_json_success( array(
            'message' => __( 'Setup complete! Redirecting to settings...', 'authyo-chatlead' ),
        ) );
    }

    /**
     * AJAX handler: test API connection with a raw key (encrypts + tests without saving).
     */
    public function handle_wizard_test() {
        check_ajax_referer( 'authyo_wizard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'authyo-chatlead' ) ) );
        }

        $provider = sanitize_text_field( isset( $_POST['provider'] ) ? wp_unslash( $_POST['provider'] ) : '' );
        $api_key  = sanitize_text_field( isset( $_POST['api_key'] ) ? wp_unslash( $_POST['api_key'] ) : '' );
        $model    = sanitize_text_field( isset( $_POST['model'] ) ? wp_unslash( $_POST['model'] ) : '' );

        if ( empty( $api_key ) ) {
            wp_send_json_error( array( 'message' => __( 'API key is required for testing.', 'authyo-chatlead' ) ) );
        }

        // Temporarily set provider/key/model for the test, then restore.
        $old_provider = get_option( 'authyo_ai_provider' );
        $old_key      = get_option( 'authyo_ai_api_key' );
        $old_model    = get_option( 'authyo_ai_model' );

        update_option( 'authyo_ai_provider', $provider );
        update_option( 'authyo_ai_api_key', $this->encrypt( $api_key ) );
        update_option( 'authyo_ai_model', $model );

        $result = array( 'success' => false, 'message' => __( 'Connection test failed.', 'authyo-chatlead' ) );

        if ( class_exists( 'Authyo_AI_Engine' ) ) {
            $engine = new Authyo_AI_Engine();
            $test   = $engine->test_connection();

            if ( is_wp_error( $test ) ) {
                $result['message'] = $test->get_error_message();
            } elseif ( ! empty( $test['success'] ) ) {
                $result = array(
                    'success' => true,
                    'message' => __( 'Connection successful! Your API key is valid.', 'authyo-chatlead' ),
                );
            }
        } else {
            // Fallback: just confirm key was set.
            $result = array(
                'success' => true,
                'message' => __( 'API key accepted. Full test will run on first chat.', 'authyo-chatlead' ),
            );
        }

        // Restore original values.
        update_option( 'authyo_ai_provider', $old_provider );
        update_option( 'authyo_ai_api_key', $old_key );
        update_option( 'authyo_ai_model', $old_model );

        if ( $result['success'] ) {
            wp_send_json_success( $result );
        } else {
            wp_send_json_error( $result );
        }
    }

    /**
     * Encrypt a plain-text value using AES-256-CBC (mirrors Authyo_AI_Settings::encrypt).
     *
     * @param string $value Plain text to encrypt.
     * @return string Base64-encoded encrypted value.
     */
    private function encrypt( $value ) {
        $key       = substr( hash( 'sha256', wp_salt( 'auth' ), true ), 0, 32 );
        $iv        = openssl_random_pseudo_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );
        $encrypted = openssl_encrypt( $value, 'aes-256-cbc', $key, 0, $iv );
        return base64_encode( $encrypted . '::' . $iv );
    }

    /**
     * Return provider metadata for the wizard UI.
     *
     * @return array
     */
    private function get_providers() {
        return array(
            'openai'   => array(
                'name' => 'OpenAI (ChatGPT)',
                'icon' => 'GPT',
                'desc' => 'GPT-4o, GPT-4 Turbo & more',
                'link' => 'https://platform.openai.com/api-keys',
                'link_label' => 'OpenAI Dashboard',
            ),
            'claude'   => array(
                'name' => 'Claude (Anthropic)',
                'icon' => 'AI',
                'desc' => 'Claude 3.5 Sonnet & more',
                'link' => 'https://console.anthropic.com/settings/keys',
                'link_label' => 'Anthropic Console',
            ),
            'gemini'   => array(
                'name' => 'Google Gemini',
                'icon' => 'GEM',
                'desc' => 'Gemini 1.5 Pro & Flash',
                'link' => 'https://aistudio.google.com/app/apikey',
                'link_label' => 'Google AI Studio',
            ),
            'mistral'  => array(
                'name' => 'Mistral AI',
                'icon' => 'MST',
                'desc' => 'Mistral Large & Small',
                'link' => 'https://console.mistral.ai/api-keys',
                'link_label' => 'Mistral Console',
            ),
            'deepseek' => array(
                'name' => 'DeepSeek',
                'icon' => 'DS',
                'desc' => 'DeepSeek-Chat & Coder',
                'link' => 'https://platform.deepseek.com/api_keys',
                'link_label' => 'DeepSeek Platform',
            ),
            'groq'     => array(
                'name' => 'Groq',
                'icon' => 'GRQ',
                'desc' => 'LLaMA 3 at ultra-fast speed',
                'link' => 'https://console.groq.com/keys',
                'link_label' => 'Groq Console',
            ),
            'cohere'   => array(
                'name' => 'Cohere',
                'icon' => 'CO',
                'desc' => 'Command R & Command R+',
                'link' => 'https://dashboard.cohere.com/api-keys',
                'link_label' => 'Cohere Dashboard',
            ),
        );
    }

    /**
     * Get all available models per provider.
     *
     * @return array
     */
    private function get_all_models() {
        $models = array();
        $class_map = array(
            'openai'   => 'Authyo_AI_OpenAI',
            'claude'   => 'Authyo_AI_Claude',
            'gemini'   => 'Authyo_AI_Gemini',
            'mistral'  => 'Authyo_AI_Mistral',
            'deepseek' => 'Authyo_AI_DeepSeek',
            'groq'     => 'Authyo_AI_Groq',
            'cohere'   => 'Authyo_AI_Cohere',
        );
        foreach ( $class_map as $provider => $class ) {
            if ( class_exists( $class ) ) {
                $models[ $provider ] = ( new $class() )->get_available_models();
            }
        }
        return $models;
    }
}
