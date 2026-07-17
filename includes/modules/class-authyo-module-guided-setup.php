<?php
/**
 * Guided Setup Popup Module.
 *
 * Renders a step-by-step popup wizard on the dashboard that walks users
 * through the complete plugin configuration in one guided flow.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Guided_Setup {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Register hooks via the loader.
     *
     * @param Authyo_ChatLead_Loader $loader
     */
    public function init( $loader ) {
        $loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets' );
        $loader->add_action( 'admin_footer', $this, 'render_popup' );
        $loader->add_action( 'authyo_dashboard_setup_button', $this, 'render_button' );
        $loader->add_action( 'wp_ajax_authyo_guided_setup_save', $this, 'ajax_save' );
        $loader->add_action( 'wp_ajax_authyo_guided_setup_test', $this, 'ajax_test' );
    }

    /**
     * Enqueue CSS + JS only on the dashboard page.
     */
    public function enqueue_assets( $hook ) {
        if ( 'toplevel_page_' . $this->plugin_name !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'authyo-guided-setup',
            AUTHYO_CHATLEAD_URL . 'admin/css/authyo-guided-setup.css',
            array(),
            $this->version
        );

        wp_enqueue_script(
            'authyo-guided-setup',
            AUTHYO_CHATLEAD_URL . 'admin/js/authyo-guided-setup.js',
            array( 'jquery' ),
            $this->version,
            true
        );

        // Gather current state for pre-population
        $form_config = get_option( 'authyo_chatlead_form_config', array() );
        $fields      = isset( $form_config['fields'] ) ? $form_config['fields'] : array();

        wp_localize_script( 'authyo-guided-setup', 'authyoGuidedSetup', array(
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'restUrl'      => esc_url_raw( rest_url( 'authyo-chatlead/v1/' ) ),
            'restNonce'    => wp_create_nonce( 'wp_rest' ),
            'nonce'        => wp_create_nonce( 'authyo_guided_setup' ),
            'providers'    => $this->get_providers(),
            'models'       => $this->get_all_models(),
            'currentMode'  => get_option( 'authyo_ai_chat_mode', 'unified' ),
            'currentProvider' => get_option( 'authyo_ai_provider', '' ),
            'currentModel' => get_option( 'authyo_ai_model', '' ),
            'hasApiKey'    => ! empty( get_option( 'authyo_ai_api_key', '' ) ),
            'hasOtpCreds'  => ! empty( get_option( 'authyo_chatlead_app_id', '' ) ) && ! empty( get_option( 'authyo_chatlead_client_id', '' ) ),
            'formFields'   => $fields,
            'widgetTitle'  => get_option( 'authyo_ai_widget_title', '' ),
            'welcomeMsg'   => get_option( 'authyo_ai_welcome_message', '' ),
            'themeColor'   => get_option( 'authyo_chatlead_theme_color', '#0073aa' ),
            'widgetPos'    => get_option( 'authyo_ai_widget_position', 'bottom-right' ),
            'widgetOn'     => (bool) get_option( 'authyo_ai_enable_widget', false ),
            'dashboardUrl' => admin_url( 'admin.php?page=' . $this->plugin_name ),
            'i18n'         => array(
                'saving'          => __( 'Saving...', 'authyo-chatlead' ),
                'saved'           => __( 'Saved!', 'authyo-chatlead' ),
                'error'           => __( 'Error saving. Please try again.', 'authyo-chatlead' ),
                'testing'         => __( 'Testing...', 'authyo-chatlead' ),
                'test_ok'         => __( 'Connection successful!', 'authyo-chatlead' ),
                'test_fail'       => __( 'Connection failed. Check your API key.', 'authyo-chatlead' ),
                'select_mode'     => __( 'Please select a chat mode.', 'authyo-chatlead' ),
                'select_provider' => __( 'Please select an AI provider.', 'authyo-chatlead' ),
                'enter_api_key'   => __( 'Please enter your API key.', 'authyo-chatlead' ),
                'finish_msg'      => __( 'Setup complete! Your chatbot is ready.', 'authyo-chatlead' ),
                'step'            => __( 'Step', 'authyo-chatlead' ),
                'of'              => __( 'of', 'authyo-chatlead' ),
            ),
        ) );
    }

    /**
     * Render the "Help me in setup" button (hooked into the dashboard).
     */
    public function render_button() {
        ?>
        <button type="button" id="authyo-open-guided-setup" class="authyo-guided-setup-btn">
            <span class="authyo-guided-setup-btn-icon">&#9881;</span>
            <?php esc_html_e( 'Help me in Setup', 'authyo-chatlead' ); ?>
        </button>
        <?php
    }

    /**
     * Render the full popup HTML in admin_footer (only on dashboard page).
     */
    public function render_popup() {
        $screen = get_current_screen();
        if ( ! $screen || 'toplevel_page_' . $this->plugin_name !== $screen->id ) {
            return;
        }

        $mode       = get_option( 'authyo_ai_chat_mode', 'unified' );
        $provider   = get_option( 'authyo_ai_provider', '' );
        $has_key    = ! empty( get_option( 'authyo_ai_api_key', '' ) );
        $has_otp    = ! empty( get_option( 'authyo_chatlead_app_id', '' ) );
        $form_cfg   = get_option( 'authyo_chatlead_form_config', array() );
        $fields     = isset( $form_cfg['fields'] ) ? $form_cfg['fields'] : $this->get_default_fields();
        $widget_on  = (bool) get_option( 'authyo_ai_enable_widget', false );
        $providers  = $this->get_providers();
        ?>

        <!-- Guided Setup Popup Overlay -->
        <div id="authyo-gs-overlay" class="authyo-gs-overlay" style="display:none;">
            <div class="authyo-gs-modal">

                <!-- Header -->
                <div class="authyo-gs-header">
                    <div class="authyo-gs-header-left">
                        <span class="authyo-gs-logo">Authyo</span>
                        <span class="authyo-gs-header-title"><?php esc_html_e( 'Guided Setup', 'authyo-chatlead' ); ?></span>
                    </div>
                    <button type="button" class="authyo-gs-close" aria-label="<?php esc_attr_e( 'Close', 'authyo-chatlead' ); ?>">&times;</button>
                </div>

                <!-- Progress Bar -->
                <div class="authyo-gs-progress" id="authyo-gs-progress">
                    <!-- Populated by JS based on applicable steps -->
                </div>

                <!-- Step Container -->
                <div class="authyo-gs-body">

                    <!-- ============ STEP 1: Chat Mode ============ -->
                    <div class="authyo-gs-step" data-step="1">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Choose Your Chat Mode', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'How do you want your chatbot to work? You can change this anytime.', 'authyo-chatlead' ); ?></p>
                        </div>
                        <div class="authyo-gs-mode-grid">
                            <label class="authyo-gs-mode-card" data-mode="unified">
                                <input type="radio" name="gs_mode" value="unified" <?php checked( $mode, 'unified' ); ?>>
                                <div class="authyo-gs-mode-inner">
                                    <div class="authyo-gs-mode-icon">&#129302;&#128172;</div>
                                    <div class="authyo-gs-mode-name"><?php esc_html_e( 'Unified', 'authyo-chatlead' ); ?></div>
                                    <div class="authyo-gs-mode-desc"><?php esc_html_e( 'AI chatbot + lead capture in one widget. Best for most sites.', 'authyo-chatlead' ); ?></div>
                                    <span class="authyo-gs-badge-recommended"><?php esc_html_e( 'Recommended', 'authyo-chatlead' ); ?></span>
                                </div>
                            </label>
                            <label class="authyo-gs-mode-card" data-mode="ai_only">
                                <input type="radio" name="gs_mode" value="ai_only" <?php checked( $mode, 'ai_only' ); ?>>
                                <div class="authyo-gs-mode-inner">
                                    <div class="authyo-gs-mode-icon">&#129302;</div>
                                    <div class="authyo-gs-mode-name"><?php esc_html_e( 'AI Only', 'authyo-chatlead' ); ?></div>
                                    <div class="authyo-gs-mode-desc"><?php esc_html_e( 'AI-powered Q&A chatbot without lead forms.', 'authyo-chatlead' ); ?></div>
                                </div>
                            </label>
                            <label class="authyo-gs-mode-card" data-mode="lead_only">
                                <input type="radio" name="gs_mode" value="lead_only" <?php checked( $mode, 'lead_only' ); ?>>
                                <div class="authyo-gs-mode-inner">
                                    <div class="authyo-gs-mode-icon">&#128172;</div>
                                    <div class="authyo-gs-mode-name"><?php esc_html_e( 'Lead Only', 'authyo-chatlead' ); ?></div>
                                    <div class="authyo-gs-mode-desc"><?php esc_html_e( 'Conversational lead capture form, no AI needed.', 'authyo-chatlead' ); ?></div>
                                </div>
                            </label>
                        </div>
                        <div class="authyo-gs-error" id="authyo-gs-err-1"></div>
                        <div class="authyo-gs-actions">
                            <span></span>
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="1"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                        </div>
                    </div>

                    <!-- ============ STEP 2: AI Provider ============ -->
                    <div class="authyo-gs-step" data-step="2" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Connect Your AI Provider', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Select a provider and enter your API key. It will be encrypted before storage.', 'authyo-chatlead' ); ?></p>
                        </div>
                        <div class="authyo-gs-provider-grid">
                            <?php foreach ( $providers as $slug => $info ) : ?>
                            <label class="authyo-gs-provider-card">
                                <input type="radio" name="gs_provider" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $provider, $slug ); ?>>
                                <div class="authyo-gs-provider-inner">
                                    <span class="authyo-gs-provider-icon"><?php echo esc_html( $info['icon'] ); ?></span>
                                    <span class="authyo-gs-provider-name"><?php echo esc_html( $info['name'] ); ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="authyo-gs-field" id="authyo-gs-model-row" style="display:none;">
                            <label><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></label>
                            <select id="authyo-gs-model"></select>
                        </div>
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></label>
                            <div class="authyo-gs-key-row">
                                <input type="password" id="authyo-gs-api-key" placeholder="sk-..." autocomplete="off">
                                <button type="button" id="authyo-gs-toggle-key" class="authyo-gs-btn-sm"><?php esc_html_e( 'Show', 'authyo-chatlead' ); ?></button>
                            </div>
                            <?php if ( $has_key ) : ?>
                            <p class="authyo-gs-hint authyo-gs-key-set">&#10003; <?php esc_html_e( 'API key already saved. Leave blank to keep it.', 'authyo-chatlead' ); ?></p>
                            <?php endif; ?>
                            <p class="authyo-gs-hint" id="authyo-gs-provider-link"></p>
                        </div>
                        <div class="authyo-gs-test-row">
                            <button type="button" id="authyo-gs-test-btn" class="authyo-gs-btn-sm authyo-gs-btn-outline"><?php esc_html_e( 'Test Connection', 'authyo-chatlead' ); ?></button>
                            <span id="authyo-gs-test-result"></span>
                        </div>
                        <div class="authyo-gs-error" id="authyo-gs-err-2"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="2">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="2"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                        </div>
                    </div>

                    <!-- ============ STEP 3: Knowledge Base ============ -->
                    <div class="authyo-gs-step" data-step="3" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Add Knowledge Base Content', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Give your AI some knowledge about your business. You can add more later.', 'authyo-chatlead' ); ?></p>
                        </div>

                        <?php
                        // Show existing KB sources
                        $kb_sources = array();
                        if ( class_exists( 'Authyo_AI_Knowledge_Base' ) ) {
                            $kb = new Authyo_AI_Knowledge_Base();
                            $kb_sources = $kb->get_sources();
                        }
                        if ( ! empty( $kb_sources ) ) :
                        ?>
                        <div class="authyo-gs-kb-existing">
                            <h3><?php esc_html_e( 'Current Knowledge Base', 'authyo-chatlead' ); ?></h3>
                            <div class="authyo-gs-kb-list">
                                <?php foreach ( $kb_sources as $src ) :
                                    $icon = ( $src['source_type'] === 'url' ) ? '&#127760;' : '&#128196;';
                                    $words = isset( $src['total_words'] ) ? (int) $src['total_words'] : 0;
                                    $chunks = isset( $src['chunk_count'] ) ? (int) $src['chunk_count'] : 0;
                                ?>
                                <div class="authyo-gs-kb-item">
                                    <span class="authyo-gs-kb-item-icon"><?php echo wp_kses( $icon, array() ); ?></span>
                                    <div class="authyo-gs-kb-item-info">
                                        <span class="authyo-gs-kb-item-title"><?php echo esc_html( $src['source_title'] ); ?></span>
                                        <span class="authyo-gs-kb-item-meta"><?php echo esc_html( $chunks ); ?> <?php esc_html_e( 'chunks', 'authyo-chatlead' ); ?> &middot; <?php echo esc_html( number_format_i18n( $words ) ); ?> <?php esc_html_e( 'words', 'authyo-chatlead' ); ?></span>
                                    </div>
                                    <span class="authyo-gs-kb-item-badge"><?php echo esc_html( $src['source_type'] ); ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="authyo-gs-divider"></div>
                            <h3><?php esc_html_e( 'Add More Content', 'authyo-chatlead' ); ?></h3>
                        </div>
                        <?php endif; ?>

                        <div class="authyo-gs-tabs">
                            <button type="button" class="authyo-gs-tab active" data-tab="text"><?php esc_html_e( 'Paste Text', 'authyo-chatlead' ); ?></button>
                            <button type="button" class="authyo-gs-tab" data-tab="url"><?php esc_html_e( 'Import URL', 'authyo-chatlead' ); ?></button>
                        </div>
                        <div class="authyo-gs-tab-panel active" data-panel="text">
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'Title', 'authyo-chatlead' ); ?></label>
                                <input type="text" id="authyo-gs-kb-title" placeholder="<?php esc_attr_e( 'e.g., About Us, FAQ, Services', 'authyo-chatlead' ); ?>">
                            </div>
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'Content', 'authyo-chatlead' ); ?></label>
                                <textarea id="authyo-gs-kb-text" rows="5" placeholder="<?php esc_attr_e( 'Paste your company info, services, or FAQ content...', 'authyo-chatlead' ); ?>"></textarea>
                            </div>
                        </div>
                        <div class="authyo-gs-tab-panel" data-panel="url" style="display:none;">
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'Webpage URL', 'authyo-chatlead' ); ?></label>
                                <input type="url" id="authyo-gs-kb-url" placeholder="https://yoursite.com/about">
                                <p class="authyo-gs-hint"><?php esc_html_e( 'We\'ll fetch the page content automatically.', 'authyo-chatlead' ); ?></p>
                            </div>
                        </div>
                        <p class="authyo-gs-optional"><?php esc_html_e( 'This step is optional — you can skip it and add content later.', 'authyo-chatlead' ); ?></p>
                        <div class="authyo-gs-error" id="authyo-gs-err-3"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="3">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <div>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-skip" data-step="3"><?php esc_html_e( 'Skip', 'authyo-chatlead' ); ?></button>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="3"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                            </div>
                        </div>
                    </div>

                    <!-- ============ STEP 4: OTP Credentials ============ -->
                    <div class="authyo-gs-step" data-step="4" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'OTP Verification Setup', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Connect your Authyo account to verify leads via email and phone OTP.', 'authyo-chatlead' ); ?></p>
                        </div>

                        <!-- Credentials fields -->
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'App ID', 'authyo-chatlead' ); ?></label>
                            <input type="text" id="authyo-gs-app-id" value="<?php echo esc_attr( get_option( 'authyo_chatlead_app_id', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Your Authyo App ID', 'authyo-chatlead' ); ?>">
                        </div>
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'Client ID', 'authyo-chatlead' ); ?></label>
                            <input type="text" id="authyo-gs-client-id" value="<?php echo esc_attr( get_option( 'authyo_chatlead_client_id', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Your Client ID', 'authyo-chatlead' ); ?>">
                        </div>
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'Client Secret', 'authyo-chatlead' ); ?></label>
                            <input type="password" id="authyo-gs-client-secret" placeholder="<?php esc_attr_e( 'Enter secret to set or update', 'authyo-chatlead' ); ?>" autocomplete="off">
                            <?php if ( ! empty( get_option( 'authyo_chatlead_client_secret', '' ) ) ) : ?>
                            <p class="authyo-gs-hint authyo-gs-key-set">&#10003; <?php esc_html_e( 'Secret already saved. Leave blank to keep it.', 'authyo-chatlead' ); ?></p>
                            <?php endif; ?>
                        </div>
                        <p class="authyo-gs-hint">
                            <?php esc_html_e( 'Get these from your', 'authyo-chatlead' ); ?>
                            <a href="https://app.authyo.io/account/welcome?utm_source=plugin-guided-setup" target="_blank" rel="noopener"><?php esc_html_e( 'Authyo Dashboard', 'authyo-chatlead' ); ?></a>
                        </p>

                        <!-- Save credentials button -->
                        <div class="authyo-gs-otp-save-row">
                            <button type="button" id="authyo-gs-otp-save-btn" class="authyo-gs-btn authyo-gs-btn-outline"><?php esc_html_e( 'Save Credentials', 'authyo-chatlead' ); ?></button>
                            <span id="authyo-gs-otp-save-result" class="authyo-gs-inline-result"></span>
                        </div>

                        <!-- Test OTP section (hidden until credentials are saved) -->
                        <div id="authyo-gs-otp-test-section" class="authyo-gs-otp-test-section" style="display:none;">
                            <div class="authyo-gs-divider"></div>
                            <h3><?php esc_html_e( 'Test OTP', 'authyo-chatlead' ); ?></h3>
                            <p class="authyo-gs-hint" style="margin-bottom:10px;"><?php esc_html_e( 'Verify your credentials by sending a test OTP to your email.', 'authyo-chatlead' ); ?></p>

                            <!-- Step A: Enter email + Send -->
                            <div id="authyo-gs-otp-send-row" class="authyo-gs-otp-row">
                                <div class="authyo-gs-field" style="margin-bottom:8px;">
                                    <label><?php esc_html_e( 'Test Email', 'authyo-chatlead' ); ?></label>
                                    <input type="email" id="authyo-gs-otp-test-email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" placeholder="your@email.com">
                                </div>
                                <button type="button" id="authyo-gs-otp-send-btn" class="authyo-gs-btn authyo-gs-btn-outline"><?php esc_html_e( 'Test Send OTP', 'authyo-chatlead' ); ?></button>
                                <span id="authyo-gs-otp-send-result" class="authyo-gs-inline-result"></span>
                            </div>

                            <!-- Step B: Enter OTP + Verify (hidden until OTP sent) -->
                            <div id="authyo-gs-otp-verify-row" class="authyo-gs-otp-row" style="display:none;">
                                <div class="authyo-gs-field" style="margin-bottom:8px;">
                                    <label><?php esc_html_e( 'Enter OTP', 'authyo-chatlead' ); ?></label>
                                    <input type="text" id="authyo-gs-otp-code" placeholder="123456" maxlength="6" inputmode="numeric">
                                </div>
                                <button type="button" id="authyo-gs-otp-verify-btn" class="authyo-gs-btn authyo-gs-btn-outline"><?php esc_html_e( 'Verify OTP', 'authyo-chatlead' ); ?></button>
                                <span id="authyo-gs-otp-verify-result" class="authyo-gs-inline-result"></span>
                            </div>
                        </div>

                        <p class="authyo-gs-optional"><?php esc_html_e( 'Optional — skip if you don\'t need OTP verification for leads.', 'authyo-chatlead' ); ?></p>
                        <div class="authyo-gs-error" id="authyo-gs-err-4"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="4">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <div>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-skip" data-step="4"><?php esc_html_e( 'Skip', 'authyo-chatlead' ); ?></button>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="4"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                            </div>
                        </div>
                    </div>

                    <!-- ============ STEP 5: Lead Form Fields ============ -->
                    <div class="authyo-gs-step" data-step="5" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Configure Lead Form', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Choose which fields to collect from visitors. You can customize more in the Form Builder.', 'authyo-chatlead' ); ?></p>
                        </div>
                        <div class="authyo-gs-fields-list" id="authyo-gs-fields-list">
                            <?php
                            $default_fields = array(
                                array( 'label' => 'Name', 'type' => 'text', 'enabled' => true, 'required' => true, 'verify_otp' => false ),
                                array( 'label' => 'Email', 'type' => 'email', 'enabled' => true, 'required' => true, 'verify_otp' => true ),
                                array( 'label' => 'Phone', 'type' => 'text', 'enabled' => true, 'required' => true, 'verify_otp' => true ),
                                array( 'label' => 'Message', 'type' => 'textarea', 'enabled' => false, 'required' => false, 'verify_otp' => false ),
                            );
                            // Merge with saved config
                            $display_fields = ! empty( $fields ) ? $fields : $default_fields;
                            // Ensure all default fields exist
                            $labels_present = array_map( function( $f ) { return strtolower( $f['label'] ?? '' ); }, $display_fields );
                            foreach ( $default_fields as $df ) {
                                if ( ! in_array( strtolower( $df['label'] ), $labels_present, true ) ) {
                                    $display_fields[] = $df;
                                }
                            }

                            foreach ( $display_fields as $i => $f ) :
                                $label    = $f['label'] ?? 'Field';
                                $enabled  = isset( $f['enabled'] ) ? (bool) $f['enabled'] : true;
                                $required = ! empty( $f['required'] );
                                $otp      = ! empty( $f['verify_otp'] );
                                $type     = $f['type'] ?? 'text';
                                $show_otp = ( $type === 'email' || stripos( $label, 'phone' ) !== false );
                                $icon_map = array( 'name' => '&#128100;', 'email' => '&#128231;', 'phone' => '&#128241;', 'message' => '&#128172;' );
                                $icon     = '&#128221;';
                                foreach ( $icon_map as $k => $v ) {
                                    if ( stripos( $label, $k ) !== false ) { $icon = $v; break; }
                                }
                            ?>
                            <div class="authyo-gs-field-row" data-index="<?php echo esc_attr( $i ); ?>">
                                <div class="authyo-gs-field-icon"><?php echo wp_kses( $icon, array() ); ?></div>
                                <div class="authyo-gs-field-info">
                                    <span class="authyo-gs-field-label"><?php echo esc_html( $label ); ?></span>
                                    <span class="authyo-gs-field-type"><?php echo esc_html( $type ); ?></span>
                                </div>
                                <div class="authyo-gs-field-toggles">
                                    <?php if ( $show_otp ) : ?>
                                    <label class="authyo-gs-mini-toggle" title="<?php esc_attr_e( 'OTP Verify', 'authyo-chatlead' ); ?>">
                                        <input type="checkbox" class="authyo-gs-field-otp" <?php checked( $otp ); ?>>
                                        <span class="authyo-gs-mini-slider"></span>
                                        <span class="authyo-gs-mini-label"><?php esc_html_e( 'OTP', 'authyo-chatlead' ); ?></span>
                                    </label>
                                    <?php endif; ?>
                                    <label class="authyo-gs-mini-toggle" title="<?php esc_attr_e( 'Enable field', 'authyo-chatlead' ); ?>">
                                        <input type="checkbox" class="authyo-gs-field-enabled" <?php checked( $enabled ); ?>>
                                        <span class="authyo-gs-mini-slider"></span>
                                    </label>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="authyo-gs-error" id="authyo-gs-err-5"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="5">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="5"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                        </div>
                    </div>

                    <!-- ============ STEP 6: Email Notifications ============ -->
                    <div class="authyo-gs-step" data-step="6" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Email Notifications', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Get notified by email when a new lead is submitted.', 'authyo-chatlead' ); ?></p>
                        </div>

                        <div class="authyo-gs-enable-row" style="margin-bottom:16px;">
                            <label class="authyo-gs-toggle-label">
                                <input type="checkbox" id="authyo-gs-enable-email" <?php checked( get_option( 'authyo_chatlead_enable_email', false ) ); ?>>
                                <div class="authyo-gs-toggle-switch"></div>
                                <div class="authyo-gs-toggle-text">
                                    <strong><?php esc_html_e( 'Send email when a new lead is submitted', 'authyo-chatlead' ); ?></strong>
                                    <span><?php esc_html_e( 'You\'ll receive an email with the lead details.', 'authyo-chatlead' ); ?></span>
                                </div>
                            </label>
                        </div>

                        <div id="authyo-gs-email-fields">
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'To Email', 'authyo-chatlead' ); ?></label>
                                <input type="text" id="authyo-gs-email-to" value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_to', get_option( 'admin_email' ) ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
                                <p class="authyo-gs-hint"><?php esc_html_e( 'Comma-separated for multiple recipients.', 'authyo-chatlead' ); ?></p>
                            </div>
                            <div class="authyo-gs-two-col">
                                <div class="authyo-gs-field">
                                    <label><?php esc_html_e( 'From Email', 'authyo-chatlead' ); ?></label>
                                    <input type="email" id="authyo-gs-email-from" value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_from', get_option( 'admin_email' ) ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
                                </div>
                                <div class="authyo-gs-field">
                                    <label><?php esc_html_e( 'Email Subject', 'authyo-chatlead' ); ?></label>
                                    <input type="text" id="authyo-gs-email-subject" value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_subject', 'New Lead from {site_name}' ) ); ?>" placeholder="New Lead from {site_name}">
                                </div>
                            </div>
                            <p class="authyo-gs-hint"><?php esc_html_e( 'Subject tags: {site_name}, {name}, {email}, {phone}', 'authyo-chatlead' ); ?></p>
                        </div>

                        <p class="authyo-gs-optional"><?php esc_html_e( 'Optional — you can configure this later in Settings.', 'authyo-chatlead' ); ?></p>
                        <div class="authyo-gs-error" id="authyo-gs-err-6"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="6">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <div>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-skip" data-step="6"><?php esc_html_e( 'Skip', 'authyo-chatlead' ); ?></button>
                                <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="6"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                            </div>
                        </div>
                    </div>

                    <!-- ============ STEP 7: Widget Look ============ -->
                    <div class="authyo-gs-step" data-step="7" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Customize Your Widget', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Set how the chatbot looks and feels on your website.', 'authyo-chatlead' ); ?></p>
                        </div>
                        <div class="authyo-gs-two-col">
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'Widget Title', 'authyo-chatlead' ); ?></label>
                                <input type="text" id="authyo-gs-widget-title" value="<?php echo esc_attr( get_option( 'authyo_ai_widget_title', 'AI Assistant' ) ); ?>" placeholder="AI Assistant">
                            </div>
                            <div class="authyo-gs-field">
                                <label><?php esc_html_e( 'Position', 'authyo-chatlead' ); ?></label>
                                <select id="authyo-gs-position">
                                    <option value="bottom-right" <?php selected( get_option( 'authyo_ai_widget_position', 'bottom-right' ), 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'authyo-chatlead' ); ?></option>
                                    <option value="bottom-left" <?php selected( get_option( 'authyo_ai_widget_position', 'bottom-right' ), 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'authyo-chatlead' ); ?></option>
                                </select>
                            </div>
                        </div>
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'Welcome Message', 'authyo-chatlead' ); ?></label>
                            <textarea id="authyo-gs-welcome-msg" rows="2" placeholder="<?php esc_attr_e( 'Hi! How can I help you today?', 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_welcome_message', 'Hi! How can I help you today?' ) ); ?></textarea>
                        </div>
                        <div class="authyo-gs-field">
                            <label><?php esc_html_e( 'Theme Color', 'authyo-chatlead' ); ?></label>
                            <div class="authyo-gs-color-row">
                                <input type="color" id="authyo-gs-color" value="<?php echo esc_attr( get_option( 'authyo_chatlead_theme_color', '#0073aa' ) ); ?>">
                                <span class="authyo-gs-color-label" id="authyo-gs-color-label"><?php echo esc_html( get_option( 'authyo_chatlead_theme_color', '#0073aa' ) ); ?></span>
                            </div>
                        </div>
                        <div class="authyo-gs-error" id="authyo-gs-err-7"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="7">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-next" data-step="7"><?php esc_html_e( 'Next', 'authyo-chatlead' ); ?> &rarr;</button>
                        </div>
                    </div>

                    <!-- ============ STEP 8: Review & Enable ============ -->
                    <div class="authyo-gs-step" data-step="8" style="display:none;">
                        <div class="authyo-gs-step-header">
                            <h2><?php esc_html_e( 'Review & Enable', 'authyo-chatlead' ); ?></h2>
                            <p><?php esc_html_e( 'Everything looks good! Review your setup and enable the widget.', 'authyo-chatlead' ); ?></p>
                        </div>

                        <div class="authyo-gs-summary" id="authyo-gs-summary">
                            <!-- Populated by JS -->
                        </div>

                        <div class="authyo-gs-enable-row">
                            <label class="authyo-gs-toggle-label">
                                <input type="checkbox" id="authyo-gs-enable-widget" <?php checked( $widget_on ); ?>>
                                <div class="authyo-gs-toggle-switch"></div>
                                <div class="authyo-gs-toggle-text">
                                    <strong><?php esc_html_e( 'Enable chat widget on all pages', 'authyo-chatlead' ); ?></strong>
                                    <span><?php esc_html_e( 'Shows the floating chat button across your website.', 'authyo-chatlead' ); ?></span>
                                </div>
                            </label>
                        </div>

                        <div class="authyo-gs-error" id="authyo-gs-err-8"></div>
                        <div class="authyo-gs-actions">
                            <button type="button" class="authyo-gs-btn authyo-gs-btn-back" data-step="8">&larr; <?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                            <button type="button" id="authyo-gs-finish" class="authyo-gs-btn authyo-gs-btn-finish"><?php esc_html_e( 'Finish Setup', 'authyo-chatlead' ); ?> &#10003;</button>
                        </div>
                    </div>

                    <!-- ============ SUCCESS SCREEN ============ -->
                    <div class="authyo-gs-step authyo-gs-success" data-step="done" style="display:none;">
                        <div class="authyo-gs-success-icon">&#127881;</div>
                        <h2><?php esc_html_e( 'Setup Complete!', 'authyo-chatlead' ); ?></h2>
                        <p><?php esc_html_e( 'Your Authyo ChatLead is configured and ready to go.', 'authyo-chatlead' ); ?></p>
                        <button type="button" class="authyo-gs-btn authyo-gs-btn-finish authyo-gs-close"><?php esc_html_e( 'Go to Dashboard', 'authyo-chatlead' ); ?></button>
                    </div>

                </div><!-- .authyo-gs-body -->
            </div><!-- .authyo-gs-modal -->
        </div><!-- .authyo-gs-overlay -->
        <?php
    }

    // =========================================================================
    // AJAX Handlers
    // =========================================================================

    /**
     * Save a single step's data.
     */
    public function ajax_save() {
        check_ajax_referer( 'authyo_guided_setup', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'authyo-chatlead' ) ) );
        }

        $step = (int) ( isset( $_POST['step'] ) ? sanitize_text_field( wp_unslash( $_POST['step'] ) ) : 0 );

        switch ( $step ) {
            case 1:
                $mode = sanitize_text_field( wp_unslash( $_POST['mode'] ?? '' ) );
                if ( ! in_array( $mode, array( 'unified', 'ai_only', 'lead_only' ), true ) ) {
                    wp_send_json_error( array( 'message' => __( 'Invalid mode.', 'authyo-chatlead' ) ) );
                }
                update_option( 'authyo_ai_chat_mode', $mode );
                wp_send_json_success( array( 'mode' => $mode ) );
                break;

            case 2:
                $prov  = sanitize_text_field( wp_unslash( $_POST['provider'] ?? '' ) );
                $model = sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );
                $key   = sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) );

                $valid = array( 'openai', 'claude', 'gemini', 'mistral', 'deepseek', 'groq', 'cohere' );
                if ( ! in_array( $prov, $valid, true ) ) {
                    wp_send_json_error( array( 'message' => __( 'Invalid provider.', 'authyo-chatlead' ) ) );
                }
                update_option( 'authyo_ai_provider', $prov );
                update_option( 'authyo_ai_model', $model );
                if ( ! empty( $key ) ) {
                    update_option( 'authyo_ai_api_key', $this->encrypt( $key ) );
                }
                wp_send_json_success();
                break;

            case 3:
                $kb_type  = sanitize_text_field( wp_unslash( $_POST['kb_type'] ?? '' ) );
                $kb_title = sanitize_text_field( wp_unslash( $_POST['kb_title'] ?? '' ) );
                $kb_text  = sanitize_textarea_field( wp_unslash( $_POST['kb_text'] ?? '' ) );
                $kb_url   = esc_url_raw( wp_unslash( $_POST['kb_url'] ?? '' ) );

                if ( class_exists( 'Authyo_AI_Knowledge_Base' ) ) {
                    $kb = new Authyo_AI_Knowledge_Base();
                    if ( 'url' === $kb_type && ! empty( $kb_url ) ) {
                        $result = $kb->add_url( $kb_url );
                        if ( is_wp_error( $result ) ) {
                            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
                        }
                    } elseif ( ! empty( $kb_text ) ) {
                        $kb->add_text( $kb_title ?: __( 'Setup Content', 'authyo-chatlead' ), $kb_text );
                    }
                }
                wp_send_json_success();
                break;

            case 4:
                $app_id  = sanitize_text_field( wp_unslash( $_POST['app_id'] ?? '' ) );
                $cli_id  = sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) );
                $cli_sec = sanitize_text_field( wp_unslash( $_POST['client_secret'] ?? '' ) );

                if ( ! empty( $app_id ) ) {
                    update_option( 'authyo_chatlead_app_id', $app_id );
                }
                if ( ! empty( $cli_id ) ) {
                    update_option( 'authyo_chatlead_client_id', $cli_id );
                }
                if ( ! empty( $cli_sec ) ) {
                    update_option( 'authyo_chatlead_client_secret', $this->encrypt( $cli_sec ) );
                }
                wp_send_json_success();
                break;

            case 5:
                $raw_fields = isset( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) : array();
                if ( ! is_array( $raw_fields ) ) {
                    $raw_fields = json_decode( $raw_fields, true );
                }
                if ( is_array( $raw_fields ) ) {
                    $clean = array();
                    foreach ( $raw_fields as $f ) {
                        if ( empty( $f['enabled'] ) ) {
                            continue;
                        }
                        $clean[] = array(
                            'type'        => sanitize_text_field( $f['type'] ?? 'text' ),
                            'label'       => sanitize_text_field( $f['label'] ?? '' ),
                            'placeholder' => sanitize_text_field( $f['placeholder'] ?? '' ),
                            'bot_message' => '',
                            'required'    => ! empty( $f['required'] ),
                            'verify_otp'  => ! empty( $f['verify_otp'] ),
                        );
                    }
                    $config = array(
                        'fields'          => $clean,
                        'success_message' => get_option( 'authyo_chatlead_form_config', array() )['success_message'] ?? '',
                    );
                    update_option( 'authyo_chatlead_form_config', $config );
                }
                wp_send_json_success();
                break;

            case 6:
                $enable_email = ! empty( $_POST['enable_email'] );
                $email_to     = sanitize_text_field( wp_unslash( $_POST['email_to'] ?? '' ) );
                $email_from   = sanitize_email( wp_unslash( $_POST['email_from'] ?? '' ) );
                $email_subj   = sanitize_text_field( wp_unslash( $_POST['email_subject'] ?? '' ) );

                update_option( 'authyo_chatlead_enable_email', $enable_email );
                if ( ! empty( $email_to ) ) {
                    update_option( 'authyo_chatlead_email_to', $email_to );
                }
                if ( ! empty( $email_from ) ) {
                    update_option( 'authyo_chatlead_email_from', $email_from );
                }
                if ( ! empty( $email_subj ) ) {
                    update_option( 'authyo_chatlead_email_subject', $email_subj );
                }
                wp_send_json_success();
                break;

            case 7:
                $title   = sanitize_text_field( wp_unslash( $_POST['widget_title'] ?? '' ) );
                $welcome = sanitize_textarea_field( wp_unslash( $_POST['welcome_msg'] ?? '' ) );
                $color   = sanitize_hex_color( wp_unslash( $_POST['theme_color'] ?? '' ) );
                $pos     = sanitize_text_field( wp_unslash( $_POST['position'] ?? 'bottom-right' ) );

                if ( ! empty( $title ) ) {
                    update_option( 'authyo_ai_widget_title', $title );
                }
                if ( ! empty( $welcome ) ) {
                    update_option( 'authyo_ai_welcome_message', $welcome );
                }
                if ( $color ) {
                    update_option( 'authyo_chatlead_theme_color', $color );
                }
                if ( in_array( $pos, array( 'bottom-right', 'bottom-left' ), true ) ) {
                    update_option( 'authyo_ai_widget_position', $pos );
                }
                wp_send_json_success();
                break;

            case 8:
                $enable = ! empty( $_POST['enable_widget'] );
                update_option( 'authyo_ai_enable_widget', $enable );
                update_option( 'authyo_chatlead_enable_widget', $enable );
                update_option( 'authyo_ai_wizard_completed', true );
                wp_send_json_success();
                break;

            default:
                wp_send_json_error( array( 'message' => __( 'Invalid step.', 'authyo-chatlead' ) ) );
        }
    }

    /**
     * Test AI provider connection.
     */
    public function ajax_test() {
        check_ajax_referer( 'authyo_guided_setup', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'authyo-chatlead' ) ) );
        }

        $prov  = sanitize_text_field( wp_unslash( $_POST['provider'] ?? '' ) );
        $key   = sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) );
        $model = sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );

        if ( empty( $key ) ) {
            wp_send_json_error( array( 'message' => __( 'API key required for testing.', 'authyo-chatlead' ) ) );
        }

        // Temporarily set values for test, then restore
        $old_prov  = get_option( 'authyo_ai_provider' );
        $old_key   = get_option( 'authyo_ai_api_key' );
        $old_model = get_option( 'authyo_ai_model' );

        update_option( 'authyo_ai_provider', $prov );
        update_option( 'authyo_ai_api_key', $this->encrypt( $key ) );
        update_option( 'authyo_ai_model', $model );

        $success = false;
        $message = __( 'Connection test failed.', 'authyo-chatlead' );

        // Try to send a minimal chat request
        if ( class_exists( 'Authyo_AI_Chat_Handler' ) ) {
            $handler  = new Authyo_AI_Chat_Handler();
            $response = $handler->handle_message( 'Hello', array() );
            if ( ! empty( $response['reply'] ) && empty( $response['error'] ) ) {
                $success = true;
                $message = __( 'Connection successful!', 'authyo-chatlead' );
            } elseif ( ! empty( $response['error'] ) ) {
                $message = $response['error'];
            }
        } else {
            $success = true;
            $message = __( 'API key accepted. Will verify on first chat.', 'authyo-chatlead' );
        }

        // Restore original values
        update_option( 'authyo_ai_provider', $old_prov );
        update_option( 'authyo_ai_api_key', $old_key );
        update_option( 'authyo_ai_model', $old_model );

        if ( $success ) {
            wp_send_json_success( array( 'message' => $message ) );
        } else {
            wp_send_json_error( array( 'message' => $message ) );
        }
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Encrypt a value using AES-256-CBC (canonical format).
     */
    private function encrypt( $value ) {
        $key       = substr( hash( 'sha256', wp_salt( 'auth' ), true ), 0, 32 );
        $iv        = openssl_random_pseudo_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );
        $encrypted = openssl_encrypt( $value, 'aes-256-cbc', $key, 0, $iv );
        return base64_encode( $encrypted . '::' . $iv );
    }

    /**
     * Default form fields.
     */
    private function get_default_fields() {
        return array(
            array( 'type' => 'text', 'label' => 'Name', 'placeholder' => 'Your Name', 'required' => true, 'verify_otp' => false ),
            array( 'type' => 'email', 'label' => 'Email', 'placeholder' => 'your@email.com', 'required' => true, 'verify_otp' => true ),
            array( 'type' => 'text', 'label' => 'Phone', 'placeholder' => 'Your Phone', 'required' => true, 'verify_otp' => true ),
            array( 'type' => 'textarea', 'label' => 'Message', 'placeholder' => 'How can we help?', 'required' => false, 'verify_otp' => false ),
        );
    }

    /**
     * Provider metadata.
     */
    private function get_providers() {
        return array(
            'openai'   => array( 'name' => 'OpenAI', 'icon' => 'GPT', 'link' => 'https://platform.openai.com/api-keys' ),
            'claude'   => array( 'name' => 'Claude', 'icon' => 'AI', 'link' => 'https://console.anthropic.com/settings/keys' ),
            'gemini'   => array( 'name' => 'Gemini', 'icon' => 'GEM', 'link' => 'https://aistudio.google.com/app/apikey' ),
            'mistral'  => array( 'name' => 'Mistral', 'icon' => 'MST', 'link' => 'https://console.mistral.ai/api-keys' ),
            'deepseek' => array( 'name' => 'DeepSeek', 'icon' => 'DS', 'link' => 'https://platform.deepseek.com/api_keys' ),
            'groq'     => array( 'name' => 'Groq', 'icon' => 'GRQ', 'link' => 'https://console.groq.com/keys' ),
            'cohere'   => array( 'name' => 'Cohere', 'icon' => 'CO', 'link' => 'https://dashboard.cohere.com/api-keys' ),
        );
    }

    /**
     * All available models per provider.
     */
    private function get_all_models() {
        $models    = array();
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
