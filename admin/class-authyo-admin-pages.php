<?php
/**
 * Unified Admin Pages.
 *
 * Restructures the admin menu from 10 items to 5, using tabbed navigation
 * and conditional visibility based on chat mode.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Admin_Pages {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Add lead_status column if it doesn't exist (one-time migration).
     */
    private function maybe_add_lead_status_column() {
        if ( get_option( 'authyo_lead_status_migrated' ) ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $col = $wpdb->get_results( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'lead_status'",
            DB_NAME,
            $table
        ) );
        if ( empty( $col ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN lead_status varchar(20) DEFAULT 'new' AFTER meta_json" );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query( "ALTER TABLE {$table} ADD KEY lead_status (lead_status)" );
        }
        update_option( 'authyo_lead_status_migrated', 1 );
    }

    /**
     * Get current chat mode.
     *
     * @return string
     */
    private function get_mode() {
        return get_option( 'authyo_ai_chat_mode', 'unified' );
    }

    /**
     * Check if AI features should be visible.
     *
     * @return bool
     */
    private function show_ai_features() {
        return $this->get_mode() !== 'lead_only';
    }

    /**
     * Register the reorganized admin menu.
     * Replaces the old 10-item menu with 5 items.
     */
    public function register_menu() {
        // Remove old submenu pages added by other classes
        // (They still register but we override the parent menu structure)

        // 1. Dashboard (top-level)
        add_menu_page(
            __( 'Authyo ChatLead', 'authyo-chatlead' ),
            __( 'Authyo ChatLead', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name,
            array( $this, 'render_dashboard' ),
            'dashicons-format-chat',
            26
        );

        // First submenu replaces the default duplicate
        add_submenu_page(
            $this->plugin_name,
            __( 'Dashboard', 'authyo-chatlead' ),
            __( 'Dashboard', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name,
            array( $this, 'render_dashboard' )
        );

        // 2. Settings (tabbed)
        add_submenu_page(
            $this->plugin_name,
            __( 'Settings', 'authyo-chatlead' ),
            __( 'Settings', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-settings',
            array( $this, 'render_settings' )
        );

        // 3. Knowledge (KB + Parameters) - hidden in lead_only mode
        if ( $this->show_ai_features() ) {
            add_submenu_page(
                $this->plugin_name,
                __( 'Knowledge', 'authyo-chatlead' ),
                __( 'Knowledge', 'authyo-chatlead' ),
                'manage_options',
                $this->plugin_name . '-knowledge',
                array( $this, 'render_knowledge' )
            );
        }

        // 4. Leads & Chats
        add_submenu_page(
            $this->plugin_name,
            __( 'Leads & Chats', 'authyo-chatlead' ),
            __( 'Leads & Chats', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-leads-chats',
            array( $this, 'render_leads_chats' )
        );

        // 5. Analytics - hidden in lead_only mode
        if ( $this->show_ai_features() ) {
            add_submenu_page(
                $this->plugin_name,
                __( 'Analytics', 'authyo-chatlead' ),
                __( 'Analytics', 'authyo-chatlead' ),
                'manage_options',
                $this->plugin_name . '-analytics-hub',
                array( $this, 'render_analytics_hub' )
            );
        }
    }

    /**
     * Hide old submenu items from the sidebar while keeping pages accessible via direct URL.
     *
     * We use CSS to hide rather than remove_submenu_page() because remove_submenu_page()
     * makes the page URL return "Sorry, you are not allowed to access this page."
     */
    public function cleanup_old_menus() {
        // Hide old submenu items from sidebar using CSS (injected via admin_head).
        // We do NOT use remove_submenu_page() because that blocks URL access entirely.
        add_action( 'admin_head', array( $this, 'hide_old_menu_css' ) );
    }

    /**
     * Inject CSS to hide old menu items from the sidebar.
     * Pages remain accessible via direct URL for backward compat and internal links.
     */
    public function hide_old_menu_css() {
        $hide_slugs = array(
            'authyo-chatlead-form-builder',
            'authyo-chatlead-leads',
            'authyo-chatlead-ai-chatbot',
            'authyo-chatlead-knowledge-base',
            'authyo-chatlead-parameters',
            'authyo-chatlead-chat-records',
            'authyo-chatlead-form-integrations',
            'authyo-chatlead-usage',
            'authyo-chatlead-analytics',
        );

        echo '<style>';
        foreach ( $hide_slugs as $slug ) {
            echo '#adminmenu a[href="admin.php?page=' . esc_attr( $slug ) . '"]{display:none!important}';
        }
        echo '</style>';
    }

    /**
     * Enqueue admin assets for the new pages.
     *
     * @param string $hook The page hook.
     */
    /**
     * AJAX handler for saving settings from dashboard popup modals.
     */
    public function ajax_dashboard_save() {
        check_ajax_referer( 'authyo_dashboard_save', '_nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied', 'authyo-chatlead' ) );
        }

        // Allowed options that can be saved from the dashboard
        $allowed = array(
            'authyo_ai_chat_mode', 'authyo_ai_enable_widget', 'authyo_ai_widget_title',
            'authyo_ai_welcome_message', 'authyo_ai_widget_position', 'authyo_ai_dark_mode',
            'authyo_ai_provider', 'authyo_ai_api_key', 'authyo_ai_model',
        );

        $saved = array();
        foreach ( $allowed as $option ) {
            if ( isset( $_POST[ $option ] ) ) {
                $value = sanitize_text_field( wp_unslash( $_POST[ $option ] ) );

                // Special handling for API key (encrypt)
                if ( $option === 'authyo_ai_api_key' ) {
                    if ( empty( $value ) ) {
                        continue; // Don't overwrite with empty
                    }
                    $key = substr( hash( 'sha256', wp_salt( 'auth' ), true ), 0, 32 );
                    $iv  = openssl_random_pseudo_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );
                    $enc = openssl_encrypt( $value, 'aes-256-cbc', $key, 0, $iv );
                    $value = base64_encode( $enc . '::' . $iv );
                }

                // Sync widget enable with old option
                if ( $option === 'authyo_ai_enable_widget' ) {
                    $bool_val = ! empty( $value );
                    update_option( 'authyo_chatlead_enable_widget', $bool_val );
                    $value = $bool_val;
                }

                update_option( $option, $value );
                $saved[] = $option;
            }
        }

        // Handle unchecked checkboxes (not in POST when unchecked)
        if ( isset( $_POST['authyo_ai_enable_widget'] ) === false && in_array( 'authyo_ai_enable_widget', $allowed, true ) ) {
            // Only clear if the widget field was part of this popup (check if other widget fields were sent)
            if ( isset( $_POST['authyo_ai_widget_title'] ) ) {
                update_option( 'authyo_ai_enable_widget', false );
                update_option( 'authyo_chatlead_enable_widget', false );
            }
        }

        wp_send_json_success( array( 'saved' => $saved ) );
    }

    public function enqueue_assets( $hook ) {
        $our_pages = array(
            'toplevel_page_' . $this->plugin_name,
            'authyo-chatlead_page_' . $this->plugin_name . '-settings',
            'authyo-chatlead_page_' . $this->plugin_name . '-knowledge',
            'authyo-chatlead_page_' . $this->plugin_name . '-leads-chats',
            'authyo-chatlead_page_' . $this->plugin_name . '-analytics-hub',
        );

        if ( ! in_array( $hook, $our_pages, true ) ) {
            return;
        }

        // Always load admin CSS
        wp_enqueue_style( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css', array(), $this->version );

        // Tab navigation CSS + JS
        wp_add_inline_style( 'authyo-ai-admin', $this->get_tab_css() );

        // Load tab navigation JS
        wp_enqueue_script( 'authyo-admin-tabs', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-admin-tabs.js', array( 'jquery' ), $this->version, true );
        wp_localize_script( 'authyo-admin-tabs', 'authyoAdminTabsParams', array(
            'nonce'           => wp_create_nonce( 'authyo_dashboard_save' ),
            'i18n_saving'     => __( 'Saving...', 'authyo-chatlead' ),
            'i18n_save'       => __( 'Save', 'authyo-chatlead' ),
            'i18n_saved'      => __( 'Saved!', 'authyo-chatlead' ),
            'i18n_save_failed' => __( 'Save failed', 'authyo-chatlead' ),
        ) );

        // Settings page needs the AI admin JS (provider switching, model dropdown, test connection)
        $settings_hook = 'authyo-chatlead_page_' . $this->plugin_name . '-settings';
        if ( $hook === $settings_hook ) {
            wp_enqueue_script(
                'authyo-ai-admin',
                AUTHYO_CHATLEAD_URL . 'admin/js/authyo-ai-admin.js',
                array( 'jquery' ),
                $this->version,
                true
            );

            // Get all models for the provider dropdown
            $models = array();
            $provider_classes = array(
                'openai'   => 'Authyo_AI_OpenAI',
                'claude'   => 'Authyo_AI_Claude',
                'gemini'   => 'Authyo_AI_Gemini',
                'mistral'  => 'Authyo_AI_Mistral',
                'deepseek' => 'Authyo_AI_DeepSeek',
                'groq'     => 'Authyo_AI_Groq',
                'cohere'   => 'Authyo_AI_Cohere',
            );
            foreach ( $provider_classes as $pkey => $pclass ) {
                if ( class_exists( $pclass ) ) {
                    $models[ $pkey ] = ( new $pclass() )->get_available_models();
                }
            }

            wp_localize_script( 'authyo-ai-admin', 'authyoAIAdminParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'models'  => $models,
                'i18n'    => array(
                    'confirm_clear'  => __( 'Are you sure?', 'authyo-chatlead' ),
                    'confirm_delete' => __( 'Are you sure you want to delete this?', 'authyo-chatlead' ),
                    'adding'         => __( 'Adding...', 'authyo-chatlead' ),
                    'importing'      => __( 'Importing...', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                    'saving'         => __( 'Saving...', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Knowledge page needs the AI admin JS for KB and Parameters
        $knowledge_hook = 'authyo-chatlead_page_' . $this->plugin_name . '-knowledge';
        if ( $hook === $knowledge_hook ) {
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
                    'confirm_clear'  => __( 'Are you sure you want to clear the entire knowledge base?', 'authyo-chatlead' ),
                    'confirm_delete' => __( 'Are you sure you want to delete this?', 'authyo-chatlead' ),
                    'adding'         => __( 'Adding...', 'authyo-chatlead' ),
                    'importing'      => __( 'Importing URL...', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                    'saving'         => __( 'Saving...', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Leads & Chats page needs admin JS for chat records
        $leads_hook = 'authyo-chatlead_page_' . $this->plugin_name . '-leads-chats';
        if ( $hook === $leads_hook ) {
            wp_enqueue_style( 'authyo-leads', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-chatlead-leads.css', array(), $this->version );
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
                    'confirm_delete' => __( 'Are you sure you want to delete this conversation?', 'authyo-chatlead' ),
                    'deleting'       => __( 'Deleting...', 'authyo-chatlead' ),
                ),
            ) );
        }

        // Analytics hub page needs Chart.js and analytics JS
        $analytics_hook = 'authyo-chatlead_page_' . $this->plugin_name . '-analytics-hub';
        if ( $hook === $analytics_hook ) {
            wp_enqueue_style( 'authyo-analytics-css', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-analytics.css', array(), $this->version );
            wp_enqueue_script( 'chartjs', AUTHYO_CHATLEAD_URL . 'admin/js/vendor/chart.umd.min.js', array(), '4.4.0', true );
            wp_enqueue_script( 'authyo-analytics', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-analytics.js', array( 'jquery', 'chartjs' ), $this->version, true );
            wp_localize_script( 'authyo-analytics', 'authyoAnalyticsParams', array(
                'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/analytics' ) ),
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'i18n'    => array(
                    'question'   => __( 'Question', 'authyo-chatlead' ),
                    'count'      => __( 'Times Asked', 'authyo-chatlead' ),
                    'last_seen'  => __( 'Last Seen', 'authyo-chatlead' ),
                    'no_data'    => __( 'No data recorded yet.', 'authyo-chatlead' ),
                    'parameters' => __( 'Parameters', 'authyo-chatlead' ),
                    'cache'      => __( 'Cache', 'authyo-chatlead' ),
                    'ai_api'     => __( 'AI API', 'authyo-chatlead' ),
                ),
            ) );
        }
    }

    /**
     * Tab navigation CSS.
     */
    private function get_tab_css() {
        return '
            .authyo-tabs { display:flex; gap:0; border-bottom:2px solid #ccd0d4; margin-bottom:20px; }
            .authyo-tab { padding:10px 20px; background:transparent; border:none; border-bottom:2px solid transparent;
                          margin-bottom:-2px; cursor:pointer; font-size:14px; font-weight:500; color:#50575e; transition:all 0.2s; }
            .authyo-tab:hover { color:#2271b1; }
            .authyo-tab.active { color:#1d2327; border-bottom-color:#2271b1; font-weight:600; }
            .authyo-tab-content { display:none; }
            .authyo-tab-content.active { display:block; }
            .authyo-quick-stat { display:inline-flex; align-items:center; gap:8px; padding:8px 16px;
                                 background:#fff; border:1px solid #e2e4e7; border-radius:6px; margin:4px; }
            .authyo-quick-stat-number { font-size:20px; font-weight:700; color:#2271b1; }
            .authyo-quick-stat-label { font-size:12px; color:#787c82; }
            /* Clickable dashboard cards */
            .authyo-dash-clickable { cursor:pointer; transition:transform 0.15s, box-shadow 0.15s; }
            .authyo-dash-clickable:hover { transform:translateY(-2px); box-shadow:0 4px 12px rgba(0,0,0,0.1); }
            .authyo-dash-edit { font-size:12px; opacity:0.4; margin-left:4px; }
            .authyo-dash-clickable:hover .authyo-dash-edit { opacity:1; }
            /* Popup overlay */
            .authyo-popup-overlay { position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5);
                                    z-index:100000; display:flex; align-items:center; justify-content:center; }
            .authyo-popup-modal { background:#fff; border-radius:8px; width:500px; max-width:90vw; max-height:85vh;
                                  overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.3); }
            .authyo-popup-header { display:flex; justify-content:space-between; align-items:center;
                                   padding:16px 20px; border-bottom:1px solid #e2e4e7; }
            .authyo-popup-header h3 { margin:0; font-size:16px; }
            .authyo-popup-close { background:none; border:none; font-size:22px; cursor:pointer; color:#787c82;
                                  width:30px; height:30px; display:flex; align-items:center; justify-content:center; }
            .authyo-popup-close:hover { color:#1d2327; }
            .authyo-popup-body { padding:20px; }
            .authyo-popup-body .regular-text, .authyo-popup-body .large-text,
            .authyo-popup-body select, .authyo-popup-body textarea { width:100%; margin-bottom:8px; }
            .authyo-popup-footer { padding:14px 20px; border-top:1px solid #e2e4e7;
                                   display:flex; gap:8px; justify-content:flex-end; }
            .authyo-popup-radio { display:block; padding:10px 14px; margin-bottom:8px; border:1px solid #e2e4e7;
                                  border-radius:6px; cursor:pointer; transition:border-color 0.2s; }
            .authyo-popup-radio:hover { border-color:#2271b1; }
            .authyo-popup-radio input:checked ~ strong { color:#2271b1; }
            .authyo-popup-radio strong { display:block; margin-bottom:2px; }
            .authyo-popup-radio span { font-size:12px; color:#787c82; }
            .authyo-popup-field { display:block; margin-bottom:12px; }
            .authyo-popup-field-label { display:block; font-weight:600; font-size:13px; margin:12px 0 4px; }
            .authyo-popup-success { color:#00a32a; font-weight:600; margin-right:10px; }
            /* Hide duplicate headings from embedded render methods inside tabs */
            .authyo-tab-content .wrap > h1:first-child { display:none !important; }
            .authyo-tab-content .authyo-ai-kb-wrap > h1:first-child { display:none !important; }
            .authyo-tab-content .wrap > h1:first-child + p.description { display:none !important; }
            .authyo-tab-content .authyo-ai-kb-wrap > h1:first-child + p.description { display:none !important; }
        ';
    }

    /**
     * Tab navigation JS — moved to admin/js/authyo-admin-tabs.js
     * This method is kept as a stub for backward compatibility.
     *
     * @deprecated 1.0.6
     */
    private function get_tab_js() {
        return '';
    }

    // =========================================================================
    // PAGE 1: DASHBOARD
    // =========================================================================

    public function render_dashboard() {
        $mode = $this->get_mode();
        $mode_labels = array(
            'unified'   => __( 'AI + Lead Capture (Unified)', 'authyo-chatlead' ),
            'ai_only'   => __( 'AI Only', 'authyo-chatlead' ),
            'lead_only' => __( 'Lead Capture Only', 'authyo-chatlead' ),
        );
        $mode_desc = array(
            'unified'   => __( 'AI answers questions from your knowledge base. When it cannot answer, it captures visitor contact details.', 'authyo-chatlead' ),
            'ai_only'   => __( 'AI chatbot answers visitor questions. No lead capture form.', 'authyo-chatlead' ),
            'lead_only' => __( 'Conversational lead capture form with OTP verification. No AI features.', 'authyo-chatlead' ),
        );

        $has_key       = ! empty( get_option( 'authyo_ai_api_key', '' ) );
        $widget_on     = get_option( 'authyo_ai_enable_widget', false );
        $wizard_done   = get_option( 'authyo_ai_wizard_completed', false );
        $provider      = get_option( 'authyo_ai_provider', 'openai' );
        $provider_names = array( 'openai' => 'OpenAI', 'claude' => 'Claude', 'gemini' => 'Gemini', 'mistral' => 'Mistral', 'deepseek' => 'DeepSeek', 'groq' => 'Groq', 'cohere' => 'Cohere' );
        $form_source   = get_option( 'authyo_ai_form_source', 'builtin' );

        // KB stats
        $kb_sources = 0;
        $kb_words   = 0;
        $param_count = 0;
        if ( class_exists( 'Authyo_AI_Knowledge_Base' ) ) {
            $kb = new Authyo_AI_Knowledge_Base();
            $kbstats = $kb->get_stats();
            $kb_sources = $kbstats['total_sources'] ?? 0;
            $kb_words   = $kbstats['total_words'] ?? 0;
        }
        if ( class_exists( 'Authyo_AI_Parameters' ) ) {
            $params = new Authyo_AI_Parameters();
            $pstats = $params->get_stats();
            $param_count = $pstats['active'] ?? 0;
        }

        // Lead count
        global $wpdb;
        $lead_count = 0;
        $leads_table = $wpdb->prefix . 'authyo_chatlead_leads';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $leads_table ) ) === $leads_table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
            $lead_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$leads_table}" );
        }

        // Determine overall status
        $show_ai  = $this->show_ai_features();
        $is_ready = $widget_on && ( ! $show_ai || ( $has_key && $kb_sources > 0 ) );
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Authyo ChatLead', 'authyo-chatlead' ); ?></h1>

            <div style="margin-bottom:16px;">
                <?php do_action( 'authyo_dashboard_setup_button' ); ?>
            </div>

            <!-- System Status Banner -->
            <div class="authyo-ai-dashboard <?php echo $is_ready ? 'ready' : 'not-ready'; ?>">
                <div class="authyo-ai-dashboard-header">
                    <span class="authyo-ai-dashboard-icon"><?php echo $is_ready ? '&#9989;' : '&#9888;&#65039;'; ?></span>
                    <span class="authyo-ai-dashboard-title">
                        <?php echo $is_ready ? esc_html__( 'Chatbot is Active', 'authyo-chatlead' ) : esc_html__( 'Chatbot is Inactive', 'authyo-chatlead' ); ?>
                    </span>
                </div>

                <div class="authyo-ai-dashboard-cards">
                    <!-- Chat Mode - clickable -->
                    <div class="authyo-ai-dash-card <?php echo $widget_on ? 'ok' : 'warn'; ?> authyo-dash-clickable" data-popup="mode">
                        <div class="authyo-ai-dash-card-icon">&#128172;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Chat Mode', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#9998;</span></div>
                            <div class="authyo-ai-dash-card-value"><?php echo esc_html( $mode_labels[ $mode ] ?? $mode ); ?></div>
                        </div>
                    </div>

                    <!-- Widget Status - clickable -->
                    <div class="authyo-ai-dash-card <?php echo $widget_on ? 'ok' : 'warn'; ?> authyo-dash-clickable" data-popup="widget">
                        <div class="authyo-ai-dash-card-icon"><?php echo $widget_on ? '&#127760;' : '&#128683;'; ?></div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Widget', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#9998;</span></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php if ( $widget_on ) : ?>
                                    <span style="color:#00a32a;font-weight:600;"><?php esc_html_e( 'Enabled', 'authyo-chatlead' ); ?></span>
                                <?php else : ?>
                                    <span style="color:#d63638;font-weight:600;"><?php esc_html_e( 'Disabled', 'authyo-chatlead' ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ( $show_ai ) : ?>
                    <!-- AI Provider - clickable -->
                    <div class="authyo-ai-dash-card <?php echo $has_key ? 'ok' : 'warn'; ?> authyo-dash-clickable" data-popup="ai">
                        <div class="authyo-ai-dash-card-icon"><?php echo $has_key ? '&#129302;' : '&#128274;'; ?></div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'AI Provider', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#9998;</span></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php if ( $has_key ) : ?>
                                    <span style="color:#00a32a;font-weight:600;"><?php esc_html_e( 'Connected', 'authyo-chatlead' ); ?></span>
                                    - <?php echo esc_html( $provider_names[ $provider ] ?? $provider ); ?>
                                <?php else : ?>
                                    <span style="color:#d63638;font-weight:600;"><?php esc_html_e( 'Not configured', 'authyo-chatlead' ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Knowledge Base - link -->
                    <div class="authyo-ai-dash-card <?php echo $kb_sources > 0 ? 'ok' : 'warn'; ?> authyo-dash-clickable" data-link="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-knowledge' ) ); ?>">
                        <div class="authyo-ai-dash-card-icon">&#128218;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Knowledge Base', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#8594;</span></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php if ( $kb_sources > 0 ) : ?>
                                    <?php
                                    /* translators: 1: number of sources, 2: formatted word count */
                                    printf( esc_html__( '%1$d sources, %2$s words', 'authyo-chatlead' ), esc_html( $kb_sources ), esc_html( number_format_i18n( $kb_words ) ) );
                                    ?>
                                    <?php if ( $param_count > 0 ) : ?>
                                        + <?php
                                        /* translators: %d: number of parameters */
                                        printf( esc_html__( '%d parameters', 'authyo-chatlead' ), esc_html( $param_count ) );
                                        ?>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span style="color:#dba617;"><?php esc_html_e( 'Empty - Click to add content', 'authyo-chatlead' ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Lead Form - clickable -->
                    <div class="authyo-ai-dash-card neutral authyo-dash-clickable" data-link="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-form-integrations' ) ); ?>">
                        <div class="authyo-ai-dash-card-icon">&#128221;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Lead Form', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#9998;</span></div>
                            <div class="authyo-ai-dash-card-value">
                                <?php
                                $form_labels = array( 'builtin' => __( 'Built-in Form Builder', 'authyo-chatlead' ), 'cf7' => __( 'Contact Form 7', 'authyo-chatlead' ), 'wpforms' => __( 'WPForms', 'authyo-chatlead' ) );
                                $form_label = $form_labels[ $form_source ] ?? __( 'Built-in Form Builder', 'authyo-chatlead' );
                                echo '<strong>' . esc_html( $form_label ) . '</strong>';
                                if ( $form_source !== 'builtin' ) {
                                    $sel_form_id = get_option( 'authyo_ai_form_id', 0 );
                                    if ( $sel_form_id > 0 ) {
                                        $sel_post = get_post( $sel_form_id );
                                        if ( $sel_post ) echo ' - ' . esc_html( $sel_post->post_title );
                                    }
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Leads Count - link -->
                    <div class="authyo-ai-dash-card neutral authyo-dash-clickable" data-link="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-leads-chats' ) ); ?>">
                        <div class="authyo-ai-dash-card-icon">&#128101;</div>
                        <div class="authyo-ai-dash-card-body">
                            <div class="authyo-ai-dash-card-label"><?php esc_html_e( 'Total Leads', 'authyo-chatlead' ); ?> <span class="authyo-dash-edit">&#8594;</span></div>
                            <div class="authyo-ai-dash-card-value"><?php echo esc_html( number_format_i18n( $lead_count ) ); ?></div>
                        </div>
                    </div>
                </div>

                <div class="authyo-ai-dashboard-detail">
                    <?php echo esc_html( $mode_desc[ $mode ] ?? '' ); ?>
                </div>
            </div>

            <!-- ===== POPUP MODALS ===== -->

            <!-- Modal: Chat Mode -->
            <div id="authyo-popup-mode" class="authyo-popup-overlay" style="display:none;">
                <div class="authyo-popup-modal">
                    <div class="authyo-popup-header">
                        <h3><?php esc_html_e( 'Chat Mode', 'authyo-chatlead' ); ?></h3>
                        <button class="authyo-popup-close">&times;</button>
                    </div>
                    <div class="authyo-popup-body">
                        <label class="authyo-popup-radio"><input type="radio" name="popup_authyo_ai_chat_mode" value="unified" <?php checked( $mode, 'unified' ); ?>>
                            <strong><?php esc_html_e( 'AI + Lead Capture (Unified)', 'authyo-chatlead' ); ?></strong>
                            <span><?php esc_html_e( 'AI answers questions, captures leads on fallback', 'authyo-chatlead' ); ?></span>
                        </label>
                        <label class="authyo-popup-radio"><input type="radio" name="popup_authyo_ai_chat_mode" value="ai_only" <?php checked( $mode, 'ai_only' ); ?>>
                            <strong><?php esc_html_e( 'AI Only', 'authyo-chatlead' ); ?></strong>
                            <span><?php esc_html_e( 'AI chatbot only, no lead capture', 'authyo-chatlead' ); ?></span>
                        </label>
                        <label class="authyo-popup-radio"><input type="radio" name="popup_authyo_ai_chat_mode" value="lead_only" <?php checked( $mode, 'lead_only' ); ?>>
                            <strong><?php esc_html_e( 'Lead Capture Only', 'authyo-chatlead' ); ?></strong>
                            <span><?php esc_html_e( 'Conversational form only, no AI', 'authyo-chatlead' ); ?></span>
                        </label>
                    </div>
                    <div class="authyo-popup-footer">
                        <button class="button button-primary authyo-popup-save"><?php esc_html_e( 'Save', 'authyo-chatlead' ); ?></button>
                        <button class="button authyo-popup-close"><?php esc_html_e( 'Cancel', 'authyo-chatlead' ); ?></button>
                    </div>
                </div>
            </div>

            <!-- Modal: Widget Settings -->
            <div id="authyo-popup-widget" class="authyo-popup-overlay" style="display:none;">
                <div class="authyo-popup-modal">
                    <div class="authyo-popup-header">
                        <h3><?php esc_html_e( 'Widget Settings', 'authyo-chatlead' ); ?></h3>
                        <button class="authyo-popup-close">&times;</button>
                    </div>
                    <div class="authyo-popup-body">
                        <label class="authyo-popup-field">
                            <input type="checkbox" name="popup_authyo_ai_enable_widget" value="1" <?php checked( $widget_on ); ?>>
                            <?php esc_html_e( 'Enable chatbot widget on all pages', 'authyo-chatlead' ); ?>
                        </label>
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'Widget Title', 'authyo-chatlead' ); ?></label>
                        <input type="text" name="popup_authyo_ai_widget_title" value="<?php echo esc_attr( get_option( 'authyo_ai_widget_title', 'AI Assistant' ) ); ?>" class="regular-text">
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'Welcome Message', 'authyo-chatlead' ); ?></label>
                        <textarea name="popup_authyo_ai_welcome_message" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_welcome_message', 'Hi! How can I help you today?' ) ); ?></textarea>
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'Position', 'authyo-chatlead' ); ?></label>
                        <select name="popup_authyo_ai_widget_position">
                            <option value="bottom-right" <?php selected( get_option( 'authyo_ai_widget_position', 'bottom-right' ), 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'authyo-chatlead' ); ?></option>
                            <option value="bottom-left" <?php selected( get_option( 'authyo_ai_widget_position', 'bottom-right' ), 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'authyo-chatlead' ); ?></option>
                        </select>
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'Dark Mode', 'authyo-chatlead' ); ?></label>
                        <select name="popup_authyo_ai_dark_mode">
                            <option value="auto" <?php selected( get_option( 'authyo_ai_dark_mode', 'auto' ), 'auto' ); ?>><?php esc_html_e( 'Auto (follow system)', 'authyo-chatlead' ); ?></option>
                            <option value="light" <?php selected( get_option( 'authyo_ai_dark_mode', 'auto' ), 'light' ); ?>><?php esc_html_e( 'Always Light', 'authyo-chatlead' ); ?></option>
                            <option value="dark" <?php selected( get_option( 'authyo_ai_dark_mode', 'auto' ), 'dark' ); ?>><?php esc_html_e( 'Always Dark', 'authyo-chatlead' ); ?></option>
                        </select>
                    </div>
                    <div class="authyo-popup-footer">
                        <button class="button button-primary authyo-popup-save"><?php esc_html_e( 'Save', 'authyo-chatlead' ); ?></button>
                        <button class="button authyo-popup-close"><?php esc_html_e( 'Cancel', 'authyo-chatlead' ); ?></button>
                    </div>
                </div>
            </div>

            <?php if ( $show_ai ) : ?>
            <!-- Modal: AI Provider -->
            <div id="authyo-popup-ai" class="authyo-popup-overlay" style="display:none;">
                <div class="authyo-popup-modal">
                    <div class="authyo-popup-header">
                        <h3><?php esc_html_e( 'AI Provider', 'authyo-chatlead' ); ?></h3>
                        <button class="authyo-popup-close">&times;</button>
                    </div>
                    <div class="authyo-popup-body">
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'Provider', 'authyo-chatlead' ); ?></label>
                        <select name="popup_authyo_ai_provider">
                            <?php foreach ( $provider_names as $pkey => $pname ) : ?>
                            <option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( $provider, $pkey ); ?>><?php echo esc_html( $pname ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="authyo-popup-field-label"><?php esc_html_e( 'API Key', 'authyo-chatlead' ); ?></label>
                        <input type="password" name="popup_authyo_ai_api_key" value="" class="regular-text" placeholder="<?php esc_attr_e( 'Enter new key to update', 'authyo-chatlead' ); ?>">
                        <?php if ( $has_key ) : ?>
                            <p class="description" style="color:#00a32a;">&check; <?php esc_html_e( 'Key is set and encrypted', 'authyo-chatlead' ); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="authyo-popup-footer">
                        <button class="button button-primary authyo-popup-save"><?php esc_html_e( 'Save', 'authyo-chatlead' ); ?></button>
                        <button class="button authyo-popup-close"><?php esc_html_e( 'Cancel', 'authyo-chatlead' ); ?></button>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Quick Links -->
            <div class="authyo-ai-section">
                <h2><?php esc_html_e( 'Quick Links', 'authyo-chatlead' ); ?></h2>
                <p>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-settings' ) ); ?>" class="button"><?php esc_html_e( 'All Settings', 'authyo-chatlead' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-leads-chats' ) ); ?>" class="button"><?php esc_html_e( 'View Leads', 'authyo-chatlead' ); ?></a>
                    <?php if ( $show_ai ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-knowledge' ) ); ?>" class="button"><?php esc_html_e( 'Knowledge Base', 'authyo-chatlead' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-analytics-hub' ) ); ?>" class="button"><?php esc_html_e( 'Analytics', 'authyo-chatlead' ); ?></a>
                    <?php endif; ?>
                </p>
                <p class="description">
                    <strong><?php esc_html_e( 'Shortcode:', 'authyo-chatlead' ); ?></strong>
                    <code><?php echo $show_ai ? '[authyo_ai_chat]' : '[authyo_chatlead]'; ?></code>
                    <?php esc_html_e( '- Add to any page or post', 'authyo-chatlead' ); ?>
                </p>
            </div>
        </div>
        <?php
    }

    // =========================================================================
    // PAGE 2: SETTINGS (Tabbed)
    // =========================================================================

    public function render_settings() {
        $mode    = $this->get_mode();
        $show_ai = $this->show_ai_features();

        // Delegate to existing render methods
        // We need instances of the original classes
        $admin    = new Authyo_ChatLead_Admin( $this->plugin_name, $this->version );
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        ?>
        <div class="wrap authyo-ai-settings-wrap">
            <h1><?php esc_html_e( 'Settings', 'authyo-chatlead' ); ?></h1>

            <form method="post" action="options.php">
                <?php settings_fields( $this->plugin_name . '-ai' ); ?>

                <?php
                // Hidden fields to preserve values that may not have visible form fields
                // This prevents WordPress Settings API from wiping options when their form fields
                // are on hidden tabs (lead_only mode) or on other pages (form integrations)
                $preserve_options = array(
                    'authyo_ai_form_source'        => get_option( 'authyo_ai_form_source', 'builtin' ),
                    'authyo_ai_form_id'            => get_option( 'authyo_ai_form_id', 0 ),
                );

                // When AI tabs are hidden (lead_only mode), preserve all AI settings
                if ( ! $show_ai ) {
                    $ai_preserve = array(
                        'authyo_ai_provider', 'authyo_ai_model',
                        'authyo_ai_max_tokens', 'authyo_ai_temperature', 'authyo_ai_system_instructions',
                        'authyo_ai_fallback_action', 'authyo_ai_fallback_message',
                        'authyo_ai_suggested_questions', 'authyo_ai_cache_ttl', 'authyo_ai_webhook_url',
                        'authyo_ai_offline_message',
                        'authyo_ai_url_refresh_interval', 'authyo_ai_prune_days',
                    );
                    foreach ( $ai_preserve as $opt ) {
                        $preserve_options[ $opt ] = get_option( $opt, '' );
                    }
                }

                foreach ( $preserve_options as $name => $val ) {
                    if ( is_array( $val ) ) {
                        $val = wp_json_encode( $val );
                    }
                    echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" />';
                }
                ?>

                <!-- Hidden inputs for checkboxes (ensures unchecked state is submitted) -->
                <input type="hidden" name="authyo_ai_enable_widget" value="0" />
                <input type="hidden" name="authyo_ai_hide_branding" value="0" />
                <input type="hidden" name="authyo_chatlead_enable_email" value="0" />
                <?php if ( $show_ai ) : ?>
                <input type="hidden" name="authyo_ai_business_hours_enabled" value="0" />
                <input type="hidden" name="authyo_ai_multilang_enabled" value="0" />
                <?php endif; ?>

                <div class="authyo-tabs">
                    <button type="button" class="authyo-tab active" data-tab="general"><?php esc_html_e( 'General', 'authyo-chatlead' ); ?></button>
                    <?php if ( $show_ai ) : ?>
                    <button type="button" class="authyo-tab" data-tab="ai-provider"><?php esc_html_e( 'AI Provider', 'authyo-chatlead' ); ?></button>
                    <?php endif; ?>
                    <button type="button" class="authyo-tab" data-tab="lead-form"><?php esc_html_e( 'Lead Form', 'authyo-chatlead' ); ?></button>
                    <?php if ( $show_ai ) : ?>
                    <button type="button" class="authyo-tab" data-tab="behavior"><?php esc_html_e( 'Behavior', 'authyo-chatlead' ); ?></button>
                    <button type="button" class="authyo-tab" data-tab="advanced"><?php esc_html_e( 'Advanced', 'authyo-chatlead' ); ?></button>
                    <?php endif; ?>
                </div>

                <!-- TAB: General -->
                <div id="authyo-tab-general" class="authyo-tab-content active">
                    <?php $this->render_tab_general(); ?>
                </div>

                <?php if ( $show_ai ) : ?>
                <!-- TAB: AI Provider -->
                <div id="authyo-tab-ai-provider" class="authyo-tab-content">
                    <?php $this->render_tab_ai_provider(); ?>
                </div>
                <?php endif; ?>

                <!-- TAB: Lead Form -->
                <div id="authyo-tab-lead-form" class="authyo-tab-content">
                    <?php $this->render_tab_lead_form(); ?>
                </div>

                <?php if ( $show_ai ) : ?>
                <!-- TAB: Behavior -->
                <div id="authyo-tab-behavior" class="authyo-tab-content">
                    <?php $this->render_tab_behavior(); ?>
                </div>

                <!-- TAB: Advanced -->
                <div id="authyo-tab-advanced" class="authyo-tab-content">
                    <?php $this->render_tab_advanced(); ?>
                </div>
                <?php endif; ?>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    // --- Settings Tab: General ---
    private function render_tab_general() {
        ?>
        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Chat Mode', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Mode', 'authyo-chatlead' ); ?></th>
                    <td>
                        <?php $chat_mode = get_option( 'authyo_ai_chat_mode', 'unified' ); ?>
                        <fieldset>
                            <label class="authyo-ai-mode-option">
                                <input type="radio" name="authyo_ai_chat_mode" value="unified" <?php checked( $chat_mode, 'unified' ); ?> />
                                <strong><?php esc_html_e( 'AI + Lead Capture (Unified)', 'authyo-chatlead' ); ?></strong>
                                <span class="authyo-ai-mode-badge authyo-ai-mode-badge-recommended"><?php esc_html_e( 'Recommended', 'authyo-chatlead' ); ?></span>
                                <p class="description" style="margin-left:24px;"><?php esc_html_e( 'AI answers questions, then captures leads on fallback.', 'authyo-chatlead' ); ?></p>
                            </label><br/>
                            <label class="authyo-ai-mode-option">
                                <input type="radio" name="authyo_ai_chat_mode" value="ai_only" <?php checked( $chat_mode, 'ai_only' ); ?> />
                                <strong><?php esc_html_e( 'AI Only', 'authyo-chatlead' ); ?></strong>
                                <p class="description" style="margin-left:24px;"><?php esc_html_e( 'AI chatbot only, no lead capture.', 'authyo-chatlead' ); ?></p>
                            </label><br/>
                            <label class="authyo-ai-mode-option">
                                <input type="radio" name="authyo_ai_chat_mode" value="lead_only" <?php checked( $chat_mode, 'lead_only' ); ?> />
                                <strong><?php esc_html_e( 'Lead Capture Only', 'authyo-chatlead' ); ?></strong>
                                <p class="description" style="margin-left:24px;"><?php esc_html_e( 'Conversational lead capture form only, no AI.', 'authyo-chatlead' ); ?></p>
                            </label>
                        </fieldset>
                        <p class="description" style="margin-top:10px;color:#d63638;"><?php esc_html_e( 'Changing this mode will show/hide relevant settings tabs. Save and refresh the page.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Widget & Appearance', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable Widget', 'authyo-chatlead' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="authyo_ai_enable_widget" value="1" <?php checked( get_option( 'authyo_ai_enable_widget' ), 1 ); ?> />
                            <?php esc_html_e( 'Display chatbot widget on all pages', 'authyo-chatlead' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Widget Title', 'authyo-chatlead' ); ?></th>
                    <td><input type="text" name="authyo_ai_widget_title" value="<?php echo esc_attr( get_option( 'authyo_ai_widget_title', 'AI Assistant' ) ); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Welcome Message', 'authyo-chatlead' ); ?></th>
                    <td><textarea name="authyo_ai_welcome_message" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_welcome_message', 'Hi! How can I help you today?' ) ); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Input Placeholder', 'authyo-chatlead' ); ?></th>
                    <td><input type="text" name="authyo_ai_placeholder" value="<?php echo esc_attr( get_option( 'authyo_ai_placeholder', 'Type your question...' ) ); ?>" class="regular-text" /></td>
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
                    <th scope="row"><?php esc_html_e( 'Hide Branding', 'authyo-chatlead' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="authyo_ai_hide_branding" value="1" <?php checked( get_option( 'authyo_ai_hide_branding' ), 1 ); ?> />
                            <?php esc_html_e( 'Hide "Powered by Authyo ChatLead" link', 'authyo-chatlead' ); ?>
                        </label>
                    </td>
                </tr>
            </table>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Color Customization', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Theme Color', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="color" name="authyo_chatlead_theme_color" value="<?php echo esc_attr( get_option( 'authyo_chatlead_theme_color', '#0073aa' ) ); ?>" />
                        <p class="description"><?php esc_html_e( 'Primary color for header, send button, and links.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Robot Accent Color', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="color" name="authyo_chatlead_robot_accent_color" value="<?php echo esc_attr( get_option( 'authyo_chatlead_robot_accent_color', '#FF8C00' ) ); ?>" />
                        <p class="description"><?php esc_html_e( 'Color for the robot cape, feet, and antenna.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Robot Eye Color', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="color" name="authyo_chatlead_robot_eye_color" value="<?php echo esc_attr( get_option( 'authyo_chatlead_robot_eye_color', '#7DE4F7' ) ); ?>" />
                        <p class="description"><?php esc_html_e( 'Color for the robot eyes and smile.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Bot Message Background', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="color" name="authyo_chatlead_bot_msg_bg" value="<?php echo esc_attr( get_option( 'authyo_chatlead_bot_msg_bg', '#e0e0e0' ) ); ?>" />
                        <p class="description"><?php esc_html_e( 'Background color for bot reply bubbles.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Bot Message Text Color', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="color" name="authyo_chatlead_bot_msg_color" value="<?php echo esc_attr( get_option( 'authyo_chatlead_bot_msg_color', '#333333' ) ); ?>" />
                        <p class="description"><?php esc_html_e( 'Text color inside bot reply bubbles.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }

    // --- Settings Tab: AI Provider ---
    private function render_tab_ai_provider() {
        $provider = get_option( 'authyo_ai_provider', 'openai' );
        $has_key  = ! empty( get_option( 'authyo_ai_api_key', '' ) );
        $model    = get_option( 'authyo_ai_model', '' );
        ?>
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
                        <input type="password" name="authyo_ai_api_key" value="" class="regular-text" placeholder="<?php esc_attr_e( 'Enter API key to update', 'authyo-chatlead' ); ?>" />
                        <?php if ( $has_key ) : ?>
                            <p class="description authyo-ai-key-set">&check; <?php esc_html_e( 'API key is set and encrypted.', 'authyo-chatlead' ); ?></p>
                        <?php endif; ?>
                        <p class="description"><span class="dashicons dashicons-info"></span>
                            <?php esc_html_e( 'Get your API key from', 'authyo-chatlead' ); ?>
                            <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener" id="authyo-ai-key-link"><span id="authyo-ai-key-link-text"><?php esc_html_e( 'OpenAI Dashboard', 'authyo-chatlead' ); ?></span></a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></th>
                    <td>
                        <select name="authyo_ai_model" id="authyo-ai-model"></select>
                        <p class="description"><?php esc_html_e( 'Select the AI model for chat responses.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Test Connection', 'authyo-chatlead' ); ?></th>
                    <td>
                        <button type="button" id="authyo-ai-test-btn" class="button button-secondary"><?php esc_html_e( 'Test AI Connection', 'authyo-chatlead' ); ?></button>
                        <span id="authyo-ai-test-result" style="margin-left:10px;"></span>
                        <p class="description"><?php esc_html_e( 'Save settings first, then click to verify.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
        wp_add_inline_script( 'authyo-ai-admin',
            'var authyoAICurrentModel=' . wp_json_encode( $model ) . ';var authyoAICurrentProvider=' . wp_json_encode( $provider ) . ';',
            'before'
        );
    }

    // --- Settings Tab: Lead Form ---
    private function render_tab_lead_form() {
        $form_source = get_option( 'authyo_ai_form_source', 'builtin' );
        ?>
        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Lead Capture Form', 'authyo-chatlead' ); ?></h2>
            <p class="description">
                <?php if ( $form_source === 'builtin' ) : ?>
                    <?php esc_html_e( 'Currently using the built-in Form Builder.', 'authyo-chatlead' ); ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-form-builder' ) ); ?>"><?php esc_html_e( 'Open Form Builder', 'authyo-chatlead' ); ?></a>
                <?php else : ?>
                    <?php esc_html_e( 'Currently using an external form plugin.', 'authyo-chatlead' ); ?>
                <?php endif; ?>
                &nbsp;|&nbsp;
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=authyo-chatlead-form-integrations' ) ); ?>"><?php esc_html_e( 'Change Form Source (CF7 / WPForms)', 'authyo-chatlead' ); ?></a>
            </p>
        </div>

        <!-- OTP API Credentials (fields registered in the authyo-chatlead group but rendered here) -->
        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'OTP Verification (Authyo API)', 'authyo-chatlead' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Optional: Enable email/phone OTP verification for lead capture.', 'authyo-chatlead' ); ?></p>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'App ID', 'authyo-chatlead' ); ?></th>
                    <td><input type="text" name="authyo_chatlead_app_id" value="<?php echo esc_attr( get_option( 'authyo_chatlead_app_id' ) ); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Client ID', 'authyo-chatlead' ); ?></th>
                    <td><input type="text" name="authyo_chatlead_client_id" value="<?php echo esc_attr( get_option( 'authyo_chatlead_client_id' ) ); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Client Secret', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="password" name="authyo_chatlead_client_secret" value="" class="regular-text" placeholder="<?php esc_attr_e( 'Enter new secret to update', 'authyo-chatlead' ); ?>" />
                        <?php if ( get_option( 'authyo_chatlead_client_secret' ) ) : ?>
                            <p class="description">&check; <?php esc_html_e( 'Secret is set and encrypted.', 'authyo-chatlead' ); ?></p>
                        <?php endif; ?>
                        <p class="description"><span class="dashicons dashicons-info"></span>
                            <?php esc_html_e( 'Get credentials from', 'authyo-chatlead' ); ?>
                            <a href="https://app.authyo.io/account/welcome?utm_source=plugin-authyo-chatlead" target="_blank" rel="noopener"><?php esc_html_e( 'Authyo Dashboard', 'authyo-chatlead' ); ?></a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Email Notifications', 'authyo-chatlead' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="authyo_chatlead_enable_email" value="1" <?php checked( get_option( 'authyo_chatlead_enable_email' ), 1 ); ?> />
                            <?php esc_html_e( 'Send email when a new lead is submitted', 'authyo-chatlead' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'To Email', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="text" name="authyo_chatlead_email_to"
                               value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_to', get_option( 'admin_email' ) ) ); ?>"
                               class="regular-text" />
                        <p class="description"><?php esc_html_e( 'Comma-separated for multiple recipients.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'From Email', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="email" name="authyo_chatlead_email_from"
                               value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_from', get_option( 'admin_email' ) ) ); ?>"
                               class="regular-text" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Email Subject', 'authyo-chatlead' ); ?></th>
                    <td>
                        <input type="text" name="authyo_chatlead_email_subject"
                               value="<?php echo esc_attr( get_option( 'authyo_chatlead_email_subject', 'New Lead from {site_name}' ) ); ?>"
                               class="regular-text" />
                        <p class="description"><?php esc_html_e( 'Tags: {site_name}, {name}, {email}, {phone}', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }

    // --- Settings Tab: Behavior ---
    private function render_tab_behavior() {
        ?>
        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Fallback Behavior', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'When AI Cannot Answer', 'authyo-chatlead' ); ?></th>
                    <td>
                        <fieldset>
                            <label>
                                <input type="radio" name="authyo_ai_fallback_action" value="contact_form" <?php checked( get_option( 'authyo_ai_fallback_action', 'contact_form' ), 'contact_form' ); ?> />
                                <strong><?php esc_html_e( 'Show Contact Form', 'authyo-chatlead' ); ?></strong>
                            </label><br/>
                            <label>
                                <input type="radio" name="authyo_ai_fallback_action" value="message" <?php checked( get_option( 'authyo_ai_fallback_action', 'contact_form' ), 'message' ); ?> />
                                <strong><?php esc_html_e( 'Show Custom Message', 'authyo-chatlead' ); ?></strong>
                            </label>
                        </fieldset>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Fallback Message', 'authyo-chatlead' ); ?></th>
                    <td><textarea name="authyo_ai_fallback_message" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_fallback_message', '' ) ); ?></textarea></td>
                </tr>
            </table>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Suggested Questions', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Quick Replies', 'authyo-chatlead' ); ?></th>
                    <td>
                        <textarea name="authyo_ai_suggested_questions" rows="4" class="large-text" placeholder="<?php esc_attr_e( "What services do you offer?\nHow can I contact you?", 'authyo-chatlead' ); ?>"><?php echo esc_textarea( get_option( 'authyo_ai_suggested_questions', '' ) ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'One per line, max 6. Shown as clickable buttons in the chat.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Business Hours', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable', 'authyo-chatlead' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="authyo_ai_business_hours_enabled" value="1" <?php checked( get_option( 'authyo_ai_business_hours_enabled' ), 1 ); ?> />
                            <?php esc_html_e( 'Show different behavior outside business hours', 'authyo-chatlead' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Offline Message', 'authyo-chatlead' ); ?></th>
                    <td><textarea name="authyo_ai_offline_message" rows="2" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_offline_message', '' ) ); ?></textarea></td>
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
        <?php
    }

    // --- Settings Tab: Advanced ---
    private function render_tab_advanced() {
        ?>
        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'AI Behavior', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Max Tokens', 'authyo-chatlead' ); ?></th>
                    <td><input type="number" name="authyo_ai_max_tokens" value="<?php echo esc_attr( get_option( 'authyo_ai_max_tokens', 1024 ) ); ?>" min="100" max="4096" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Temperature', 'authyo-chatlead' ); ?></th>
                    <td><input type="number" name="authyo_ai_temperature" value="<?php echo esc_attr( get_option( 'authyo_ai_temperature', 0.7 ) ); ?>" min="0" max="2" step="0.1" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Custom Instructions', 'authyo-chatlead' ); ?></th>
                    <td><textarea name="authyo_ai_system_instructions" rows="3" class="large-text"><?php echo esc_textarea( get_option( 'authyo_ai_system_instructions', '' ) ); ?></textarea></td>
                </tr>
            </table>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Optimization & Integrations', 'authyo-chatlead' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Response Cache (hours)', 'authyo-chatlead' ); ?></th>
                    <td><input type="number" name="authyo_ai_cache_ttl" value="<?php echo esc_attr( get_option( 'authyo_ai_cache_ttl', 12 ) ); ?>" min="0" max="168" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Webhook URL', 'authyo-chatlead' ); ?></th>
                    <td><input type="url" name="authyo_ai_webhook_url" value="<?php echo esc_attr( get_option( 'authyo_ai_webhook_url', '' ) ); ?>" class="regular-text" placeholder="https://hooks.zapier.com/..." /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'URL Auto-Refresh', 'authyo-chatlead' ); ?></th>
                    <td>
                        <?php $interval = get_option( 'authyo_ai_url_refresh_interval', 'manual' ); ?>
                        <select name="authyo_ai_url_refresh_interval">
                            <option value="manual" <?php selected( $interval, 'manual' ); ?>><?php esc_html_e( 'Manual only', 'authyo-chatlead' ); ?></option>
                            <option value="daily" <?php selected( $interval, 'daily' ); ?>><?php esc_html_e( 'Daily', 'authyo-chatlead' ); ?></option>
                            <option value="weekly" <?php selected( $interval, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'authyo-chatlead' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Re-fetch imported URLs to keep KB content up to date.', 'authyo-chatlead' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Auto-Delete Old Chats', 'authyo-chatlead' ); ?></th>
                    <td>
                        <?php $prune = get_option( 'authyo_ai_prune_days', 0 ); ?>
                        <select name="authyo_ai_prune_days">
                            <option value="0" <?php selected( $prune, 0 ); ?>><?php esc_html_e( 'Never', 'authyo-chatlead' ); ?></option>
                            <option value="30" <?php selected( $prune, 30 ); ?>><?php esc_html_e( '30 days', 'authyo-chatlead' ); ?></option>
                            <option value="60" <?php selected( $prune, 60 ); ?>><?php esc_html_e( '60 days', 'authyo-chatlead' ); ?></option>
                            <option value="90" <?php selected( $prune, 90 ); ?>><?php esc_html_e( '90 days', 'authyo-chatlead' ); ?></option>
                            <option value="180" <?php selected( $prune, 180 ); ?>><?php esc_html_e( '180 days', 'authyo-chatlead' ); ?></option>
                            <option value="365" <?php selected( $prune, 365 ); ?>><?php esc_html_e( '1 year', 'authyo-chatlead' ); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Multi-Language KB', 'authyo-chatlead' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="authyo_ai_multilang_enabled" value="1" <?php checked( get_option( 'authyo_ai_multilang_enabled' ), 1 ); ?> />
                            <?php esc_html_e( 'Enable Unicode keyword extraction for non-English content', 'authyo-chatlead' ); ?>
                        </label>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }

    // =========================================================================
    // PAGE 3: KNOWLEDGE (KB + Parameters tabs)
    // =========================================================================

    public function render_knowledge() {
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Knowledge', 'authyo-chatlead' ); ?></h1>

            <div class="authyo-tabs">
                <button type="button" class="authyo-tab active" data-tab="kb"><?php esc_html_e( 'Knowledge Base', 'authyo-chatlead' ); ?></button>
                <button type="button" class="authyo-tab" data-tab="params"><?php esc_html_e( 'Parameters', 'authyo-chatlead' ); ?></button>
            </div>

            <div id="authyo-tab-kb" class="authyo-tab-content active">
                <?php $settings->render_knowledge_base_page(); ?>
            </div>

            <div id="authyo-tab-params" class="authyo-tab-content">
                <?php $settings->render_parameters_page(); ?>
            </div>
        </div>
        <?php
    }

    // =========================================================================
    // PAGE 4: LEADS & CHATS (Leads + Chat Records tabs)
    // =========================================================================

    /**
     * Process lead actions (status change, delete) on admin_init — before any output.
     */
    public function process_lead_actions() {
        // Only run on our leads-chats page
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( $page !== $this->plugin_name . '-leads-chats' ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Ensure lead_status column exists (one-time migration for existing installs)
        $this->maybe_add_lead_status_column();

        global $wpdb;
        $leads_table   = $wpdb->prefix . 'authyo_chatlead_leads';
        $redirect_base = 'admin.php?page=' . $this->plugin_name . '-leads-chats';

        // Single lead: mark status
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'mark_status' && isset( $_GET['lead_id'] ) ) {
            $lead_id    = absint( $_GET['lead_id'] );
            $new_status = isset( $_GET['new_status'] ) ? sanitize_text_field( wp_unslash( $_GET['new_status'] ) ) : '';
            $nonce      = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
            $valid      = array( 'new', 'read', 'connected' );
            if ( $lead_id && in_array( $new_status, $valid, true ) && wp_verify_nonce( $nonce, 'mark_status_' . $lead_id ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update( $leads_table, array( 'lead_status' => $new_status ), array( 'id' => $lead_id ), array( '%s' ), array( '%d' ) );
                wp_safe_redirect( admin_url( $redirect_base . '&status_updated=1' ) );
                exit;
            }
        }

        // Single lead: delete
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && isset( $_GET['lead_id'] ) ) {
            $lead_id = absint( $_GET['lead_id'] );
            $nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
            if ( $lead_id && wp_verify_nonce( $nonce, 'delete_lead_' . $lead_id ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete( $leads_table, array( 'id' => $lead_id ), array( '%d' ) );
                wp_safe_redirect( admin_url( $redirect_base . '&deleted=1' ) );
                exit;
            }
        }

        // Bulk actions (delete + mark status)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
        if ( isset( $_REQUEST['lead_ids'] ) && isset( $_REQUEST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-leads' ) ) {
            $action   = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
            $lead_ids = array_map( 'absint', wp_unslash( $_REQUEST['lead_ids'] ) );

            if ( 'delete' === $action ) {
                foreach ( $lead_ids as $lid ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->delete( $leads_table, array( 'id' => $lid ), array( '%d' ) );
                }
                wp_safe_redirect( admin_url( $redirect_base . '&deleted=' . count( $lead_ids ) ) );
                exit;
            }

            if ( strpos( $action, 'mark_' ) === 0 ) {
                $new_status = str_replace( 'mark_', '', $action );
                $valid      = array( 'new', 'read', 'connected' );
                if ( in_array( $new_status, $valid, true ) ) {
                    foreach ( $lead_ids as $lid ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update( $leads_table, array( 'lead_status' => $new_status ), array( 'id' => $lid ), array( '%s' ), array( '%d' ) );
                    }
                    wp_safe_redirect( admin_url( $redirect_base . '&status_updated=' . count( $lead_ids ) ) );
                    exit;
                }
            }
        }
    }

    public function render_leads_chats() {
        $admin    = new Authyo_ChatLead_Admin( $this->plugin_name, $this->version );
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );

        // Handle lead detail view
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $viewing_detail = isset( $_GET['action'] ) && $_GET['action'] === 'view' && isset( $_GET['lead_id'] );

        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php esc_html_e( 'Leads & Chats', 'authyo-chatlead' ); ?></h1>

            <div class="authyo-tabs">
                <button type="button" class="authyo-tab active" data-tab="leads"><?php esc_html_e( 'Leads', 'authyo-chatlead' ); ?></button>
                <?php if ( $this->show_ai_features() ) : ?>
                <button type="button" class="authyo-tab" data-tab="chats"><?php esc_html_e( 'Chat Records', 'authyo-chatlead' ); ?></button>
                <?php endif; ?>
            </div>

            <div id="authyo-tab-leads" class="authyo-tab-content active">
                <?php $admin->display_leads_page( true ); ?>
            </div>

            <?php if ( $this->show_ai_features() ) : ?>
            <div id="authyo-tab-chats" class="authyo-tab-content">
                <?php $settings->render_chat_records_page(); ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    // =========================================================================
    // PAGE 5: ANALYTICS HUB (Analytics + Usage tabs)
    // =========================================================================

    public function render_analytics_hub() {
        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php esc_html_e( 'Analytics', 'authyo-chatlead' ); ?></h1>

            <div class="authyo-tabs">
                <button type="button" class="authyo-tab active" data-tab="overview"><?php esc_html_e( 'Overview', 'authyo-chatlead' ); ?></button>
                <button type="button" class="authyo-tab" data-tab="usage"><?php esc_html_e( 'Usage & Costs', 'authyo-chatlead' ); ?></button>
            </div>

            <div id="authyo-tab-overview" class="authyo-tab-content active">
                <?php
                if ( class_exists( 'Authyo_Module_Analytics' ) ) {
                    $analytics = new Authyo_Module_Analytics();
                    $analytics->render_analytics_page();
                }
                ?>
            </div>

            <div id="authyo-tab-usage" class="authyo-tab-content">
                <?php
                if ( class_exists( 'Authyo_Module_Usage_Tracker' ) ) {
                    $usage = new Authyo_Module_Usage_Tracker();
                    $usage->render_usage_page();
                }
                ?>
            </div>
        </div>
        <?php
    }
}
