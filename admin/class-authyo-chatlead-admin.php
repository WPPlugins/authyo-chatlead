<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.1
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/admin
 */

class Authyo_ChatLead_Admin
{

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name    The name of this plugin.
     * @param    string    $version        The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

    }

    /**
     * Register the administration menu for this plugin into the WordPress Dashboard menu.
     *
     * @since    1.0.0
     */
    public function add_plugin_admin_menu()
    {
        // Top-level menu is registered by Authyo_Admin_Pages::register_menu()
        // Only register submenus here for backward compatibility (hidden from menu by cleanup_old_menus)

        add_submenu_page(
            $this->plugin_name,
            'Form Builder',
            'Form Builder',
            'manage_options',
            $this->plugin_name . '-form-builder',
            array($this, 'display_form_builder_page')
        );

        add_submenu_page(
            $this->plugin_name,
            'Leads',
            'Leads',
            'manage_options',
            $this->plugin_name . '-leads',
            array($this, 'display_leads_page')
        );
    }

    /**
     * Register settings.
     * 
     * @since    1.0.0
     */
    public function register_settings()
    {
        register_setting($this->plugin_name, 'authyo_chatlead_app_id', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting($this->plugin_name, 'authyo_chatlead_client_id', array('sanitize_callback' => 'sanitize_text_field'));
        // Secret needs special encryption callback
        register_setting($this->plugin_name, 'authyo_chatlead_client_secret', array('sanitize_callback' => array($this, 'sanitize_secret')));

        // Widget settings
        register_setting($this->plugin_name, 'authyo_chatlead_enable_widget', array('sanitize_callback' => 'rest_sanitize_boolean'));
        register_setting($this->plugin_name, 'authyo_chatlead_widget_title', array('sanitize_callback' => 'sanitize_text_field'));

        // Robot greeting settings
        register_setting($this->plugin_name, 'authyo_chatlead_enable_greeting', array('sanitize_callback' => 'rest_sanitize_boolean'));
        register_setting($this->plugin_name, 'authyo_chatlead_greeting_messages', array('sanitize_callback' => array($this, 'sanitize_greeting_messages')));

        // Email notification settings
        register_setting($this->plugin_name, 'authyo_chatlead_enable_email', array('sanitize_callback' => 'rest_sanitize_boolean'));
        register_setting($this->plugin_name, 'authyo_chatlead_email_to', array('sanitize_callback' => array($this, 'sanitize_email_list')));
        register_setting($this->plugin_name, 'authyo_chatlead_email_from', array('sanitize_callback' => 'sanitize_email'));
        register_setting($this->plugin_name, 'authyo_chatlead_email_subject', array('sanitize_callback' => 'sanitize_text_field'));
    }

    /**
     * Sanitize greeting messages textarea.
     */
    public function sanitize_greeting_messages($input)
    {
        if (empty($input)) {
            return '';
        }
        // Sanitize each line individually
        $lines = explode("\n", $input);
        $clean = array();
        foreach ($lines as $line) {
            $line = sanitize_text_field(trim($line));
            if (!empty($line)) {
                $clean[] = $line;
            }
        }
        return implode("\n", $clean);
    }

    /**
     * Sanitize a comma-separated list of email addresses.
     *
     * @param string $input Comma-separated emails.
     * @return string Sanitized comma-separated emails.
     */
    public function sanitize_email_list($input)
    {
        if (empty($input)) {
            return '';
        }
        $emails = array_map('trim', explode(',', $input));
        $clean = array();
        foreach ($emails as $email) {
            $email = sanitize_email($email);
            if (is_email($email)) {
                $clean[] = $email;
            }
        }
        return implode(', ', $clean);
    }

    /**
     * Sanitize and encrypt the secret.
     * 
     * @param string $input
     * @return string
     */
    public function sanitize_secret($input)
    {
        if (empty($input)) {
            return get_option('authyo_chatlead_client_secret');
        }
        // Skip if already encrypted (base64 string containing :: separator)
        $decoded = base64_decode($input, true);
        if ($decoded !== false && strpos($decoded, '::') !== false) {
            return $input;
        }
        return $this->encrypt(trim($input));
    }

    /**
     * Encrypt helper.
     */
    private function encrypt($value)
    {
        $key = substr(hash('sha256', wp_salt('auth'), true), 0, 32);
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($value, 'aes-256-cbc', $key, 0, $iv);
        return base64_encode($encrypted . '::' . $iv);
    }

    /**
     * Enqueue admin assets.
     */
    public function enqueue_admin_assets($hook)
    {
        // Form builder page
        if ($hook === 'authyo-chatlead_page_authyo-chatlead-form-builder') {
            wp_enqueue_style(
                $this->plugin_name . '-form-builder',
                plugin_dir_url(__FILE__) . 'css/authyo-chatlead-form-builder.css',
                array(),
                $this->version
            );

            wp_enqueue_script(
                $this->plugin_name . '-form-builder',
                plugin_dir_url(__FILE__) . 'js/authyo-chatlead-form-builder.js',
                array('jquery'),
                $this->version,
                true
            );

            wp_localize_script(
                $this->plugin_name . '-form-builder',
                'authyoChatLeadAdminParams',
                array(
                    'restUrl' => esc_url_raw(rest_url('authyo-chatlead/v1/')),
                    'nonce' => wp_create_nonce('wp_rest')
                )
            );
        }

        // Leads page
        if ($hook === 'authyo-chatlead_page_authyo-chatlead-leads') {
            wp_enqueue_style(
                $this->plugin_name . '-leads',
                plugin_dir_url(__FILE__) . 'css/authyo-chatlead-leads.css',
                array(),
                $this->version
            );
        }

        // Settings page
        if ($hook === 'toplevel_page_authyo-chatlead') {
            wp_enqueue_style(
                $this->plugin_name . '-admin-settings',
                plugin_dir_url(__FILE__) . 'css/authyo-chatlead-admin-settings.css',
                array(),
                $this->version
            );

            wp_enqueue_script(
                $this->plugin_name . '-test-otp',
                plugin_dir_url(__FILE__) . 'js/authyo-chatlead-test-otp.js',
                array('jquery'),
                $this->version,
                true
            );

            wp_localize_script(
                $this->plugin_name . '-test-otp',
                'authyoChatLeadTestParams',
                array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('authyo_chatlead_test_otp'),
                    'i18n' => array(
                        'send_test_otp' => __('Send Test OTP', 'authyo-chatlead'),
                        'sending' => __('Sending...', 'authyo-chatlead'),
                        'enter_email' => __('Please enter an email address.', 'authyo-chatlead'),
                        'otp_sent_success' => __('Success! OTP Sent. Check API Response:', 'authyo-chatlead'),
                        'network_error' => __('Network error or server failed to respond.', 'authyo-chatlead'),
                        'enter_otp' => __('Please enter the OTP.', 'authyo-chatlead'),
                        'verifying' => __('Verifying...', 'authyo-chatlead'),
                        'verify_otp' => __('Verify OTP', 'authyo-chatlead'),
                        'verified_success' => __('Verified! API Response:', 'authyo-chatlead'),
                        'verification_failed' => __('Verification Failed:', 'authyo-chatlead'),
                        'verify_network_error' => __('Network error.', 'authyo-chatlead'),
                    )
                )
            );
        }
    }

    /**
     * Render the settings page for this plugin.
     *
     * @since    1.0.0
     */
    public function display_settings_page()
    {
        ?>
        <div class="wrap authyo-admin-wrap">
            <h2><?php esc_html_e('Authyo ChatLead Settings', 'authyo-chatlead'); ?></h2>
            <form method="post" action="options.php">
                <?php settings_fields($this->plugin_name); ?>
                <?php do_settings_sections($this->plugin_name); ?>

                <!-- API Credentials Section -->
                <div class="settings-section api-section">
                    <h3><?php esc_html_e('API Credentials', 'authyo-chatlead'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('App ID', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="text" name="authyo_chatlead_app_id" value="<?php echo esc_attr(get_option('authyo_chatlead_app_id')); ?>"
                                        class="regular-text" placeholder="<?php esc_attr_e('Your App ID', 'authyo-chatlead'); ?>" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Client ID', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="text" name="authyo_chatlead_client_id" value="<?php echo esc_attr(get_option('authyo_chatlead_client_id')); ?>"
                                        class="regular-text" placeholder="<?php esc_attr_e('Your Client ID', 'authyo-chatlead'); ?>" />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Client Secret', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="password" name="authyo_chatlead_client_secret" value="" class="regular-text"
                                    placeholder="<?php esc_attr_e('Enter new secret to update', 'authyo-chatlead'); ?>" />
                                <?php if (get_option('authyo_chatlead_client_secret')): ?>
                                    <p class="description">✓ <?php esc_html_e('Secret is set and encrypted.', 'authyo-chatlead'); ?></p>
                                <?php endif; ?>
                                <div class="authyo-help-text">
                                    <span class="dashicons dashicons-info"></span>
                                    <span>
                                        <?php esc_html_e('Get these credentials from your', 'authyo-chatlead'); ?>
                                        <a href="https://app.authyo.io/account/welcome?utm_source=plugin-authyo-chatlead" target="_blank" rel="noopener">
                                            <?php esc_html_e('Authyo Dashboard', 'authyo-chatlead'); ?>
                                        </a>
                                    </span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Test Configuration Section -->
                <div class="settings-section test-section">
                    <h3><?php esc_html_e('Test Configuration', 'authyo-chatlead'); ?></h3>
                    <p class="description" style="margin-bottom: 15px;">
                        <?php esc_html_e('Send a test OTP to verify your configuration and credentials.', 'authyo-chatlead'); ?><br>
                        <strong style="color: #d63638;"><?php esc_html_e('💡 Save changes before testing if you modified credentials.', 'authyo-chatlead'); ?></strong>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Test Email', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="email" id="authyo_chatlead_test_email" class="regular-text" value="<?php echo esc_attr(wp_get_current_user()->user_email); ?>" />
                                <button type="button" id="authyo_chatlead_test_btn" class="button button-secondary" style="margin-top: 10px;"><?php esc_html_e('Send Test OTP', 'authyo-chatlead'); ?></button>

                                <div id="authyo_chatlead_test_verify_area">
                                    <p><strong><?php esc_html_e('Verify OTP:', 'authyo-chatlead'); ?></strong></p>
                                    <input type="text" id="authyo_chatlead_test_otp" class="small-text" placeholder="123456" />
                                    <br>
                                    <label style="font-size:12px; color:#666; margin-top: 10px; margin-bottom: 5px;">Session ID (maskId):</label><br>
                                    <input type="text" id="authyo_chatlead_test_mask_id" class="regular-text" readonly />
                                    <br>
                                    <button type="button" id="authyo_chatlead_test_verify_btn" class="button button-primary" style="margin-top: 10px;"><?php esc_html_e('Verify OTP', 'authyo-chatlead'); ?></button>
                                    <span id="authyo_chatlead_verify_result"></span>
                                </div>

                                <span id="authyo_chatlead_test_result"></span>
                                <p class="description" style="margin-top: 10px;"><?php esc_html_e('📋 Check browser console (F12) if you encounter errors.', 'authyo-chatlead'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Widget Settings Section -->
                <div class="settings-section widget-section">
                    <h3><?php esc_html_e('Widget Settings', 'authyo-chatlead'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Widget', 'authyo-chatlead'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_chatlead_enable_widget" value="1"
                                           <?php checked(get_option('authyo_chatlead_enable_widget'), 1); ?> />
                                    <?php esc_html_e('Display chatbot widget on all pages', 'authyo-chatlead'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('The chatbot will appear in the bottom-right corner. Or use [authyo_chatlead] shortcode on specific pages.', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Widget Title', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="text" name="authyo_chatlead_widget_title" value="<?php echo esc_attr(get_option('authyo_chatlead_widget_title', 'Chat With Us')); ?>" class="regular-text" placeholder="<?php esc_attr_e('Chat With Us', 'authyo-chatlead'); ?>" />
                                <p class="description">
                                    <?php esc_html_e('Displayed in the chatbot window header.', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Greeting Settings Section -->
                <div class="settings-section greeting-section">
                    <h3><?php esc_html_e('Robot Greeting', 'authyo-chatlead'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Greeting', 'authyo-chatlead'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_chatlead_enable_greeting" value="1"
                                           <?php checked(get_option('authyo_chatlead_enable_greeting', 1), 1); ?> />
                                    <?php esc_html_e('Show greeting speech bubble', 'authyo-chatlead'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('Enable to show greeting messages. Disable to show only the robot.', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Messages', 'authyo-chatlead'); ?></th>
                            <td>
                                <textarea name="authyo_chatlead_greeting_messages" rows="6" class="large-text" placeholder="<?php esc_attr_e("Hi! 👋\nHello! 😊\nHey there! 👋\nWelcome! 🎉\nNeed help? 💬", 'authyo-chatlead'); ?>"><?php echo esc_textarea(get_option('authyo_chatlead_greeting_messages', '')); ?></textarea>
                                <p class="description">
                                    <?php esc_html_e('One message per line. Leave empty for automatic time-based greetings (Good morning/afternoon/evening).', 'authyo-chatlead'); ?>
                                </p>
                                <p class="description">
                                    ✨ <?php esc_html_e('Emoji friendly! Examples: Hi! 👋, Hello! 😊, Need help? 💬', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                <!-- Email Notification Section -->
                <div class="settings-section email-section">
                    <h3><?php esc_html_e('Email Notification', 'authyo-chatlead'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Email', 'authyo-chatlead'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="authyo_chatlead_enable_email" value="1"
                                           <?php checked(get_option('authyo_chatlead_enable_email'), 1); ?> />
                                    <?php esc_html_e('Send email notification when a new lead is submitted', 'authyo-chatlead'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('Uses the default WordPress mail system (wp_mail). Configure SMTP separately if needed.', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('To Email', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="text" name="authyo_chatlead_email_to"
                                       value="<?php echo esc_attr(get_option('authyo_chatlead_email_to', get_option('admin_email'))); ?>"
                                       class="regular-text"
                                       placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" />
                                <p class="description">
                                    <?php esc_html_e('Comma-separated for multiple recipients. e.g. admin@example.com, sales@example.com', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('From Email', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="email" name="authyo_chatlead_email_from"
                                       value="<?php echo esc_attr(get_option('authyo_chatlead_email_from', get_option('admin_email'))); ?>"
                                       class="regular-text"
                                       placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" />
                                <p class="description">
                                    <?php esc_html_e('The sender email address for notification emails.', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Email Subject', 'authyo-chatlead'); ?></th>
                            <td>
                                <input type="text" name="authyo_chatlead_email_subject"
                                       value="<?php echo esc_attr(get_option('authyo_chatlead_email_subject', 'New Lead from {site_name}')); ?>"
                                       class="regular-text"
                                       placeholder="<?php esc_attr_e('New Lead from {site_name}', 'authyo-chatlead'); ?>" />
                                <p class="description">
                                    <?php esc_html_e('Available tags: {site_name}, {name}, {email}, {phone}', 'authyo-chatlead'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button(); ?>

                <!-- Footer Section -->
                <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #f0f0f0;">
                    <h3 style="margin-top: 0;"><?php esc_html_e('Utilities', 'authyo-chatlead'); ?></h3>
                    <p class="description">
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=authyo_chatlead_refresh_countries'), 'authyo_chatlead_refresh_countries')); ?>"
                            class="button button-secondary">🔄 <?php esc_html_e('Refresh Country List', 'authyo-chatlead'); ?></a>
                    </p>
                    <p class="description" style="color: #666; font-size: 12px; margin-top: 15px;">
                        🤖 <strong>Authyo ChatLead v<?php echo esc_html(AUTHYO_CHATLEAD_VERSION); ?></strong> • <a href="https://authyo.io" target="_blank" rel="noopener"><?php esc_html_e('Learn more', 'authyo-chatlead'); ?></a>
                    </p>
                </div>
            </form>
        </div>

        <?php
    }

    /**
     * Render the form builder page.
     */
    public function display_form_builder_page()
    {
        ?>
        <div class="wrap authyo-chatlead-form-builder-wrap">
            <h1><?php esc_html_e('Authyo ChatLead Form Builder', 'authyo-chatlead'); ?></h1>
            <p class="description"><?php esc_html_e('Configure which fields appear in your chatbot and customize their settings.', 'authyo-chatlead'); ?></p>

            <div id="authyo-chatlead-form-builder" class="authyo-chatlead-form-builder-container">
                <div class="authyo-chatlead-field-list-panel">
                    <h3><?php esc_html_e('Active Fields', 'authyo-chatlead'); ?></h3>
                    <p class="description"><?php esc_html_e('Drag to reorder. Toggle to enable/disable.', 'authyo-chatlead'); ?></p>
                    <ul id="authyo-chatlead-field-list" class="authyo-chatlead-field-list">
                        <!-- Fields will be rendered here by JavaScript -->
                    </ul>
                </div>

                <div class="authyo-chatlead-available-fields-panel">
                    <h3><?php esc_html_e('Available Fields', 'authyo-chatlead'); ?></h3>
                    <p class="description"><?php esc_html_e('Click to add a field to your form.', 'authyo-chatlead'); ?></p>
                    <div class="authyo-chatlead-available-fields">
                        <button class="authyo-chatlead-add-field-btn" data-type="0">
                            <span style="font-size:24px;">👤</span><br><?php esc_html_e('Name', 'authyo-chatlead'); ?>
                        </button>
                        <button class="authyo-chatlead-add-field-btn" data-type="1">
                            <span style="font-size:24px;">📧</span><br><?php esc_html_e('Email', 'authyo-chatlead'); ?>
                        </button>
                        <button class="authyo-chatlead-add-field-btn" data-type="2">
                            <span style="font-size:24px;">📱</span><br><?php esc_html_e('Phone', 'authyo-chatlead'); ?>
                        </button>
                        <button class="authyo-chatlead-add-field-btn" data-type="3">
                            <span style="font-size:24px;">💬</span><br><?php esc_html_e('Message', 'authyo-chatlead'); ?>
                        </button>
                        <button class="authyo-chatlead-add-field-btn" data-type="4">
                            <span style="font-size:24px;">🔢</span><br><?php esc_html_e('Number', 'authyo-chatlead'); ?>
                        </button>
                        <button class="authyo-chatlead-add-field-btn" data-type="5">
                            <span style="font-size:24px;">📍</span><br><?php esc_html_e('Address', 'authyo-chatlead'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="authyo-chatlead-form-builder-actions">
                <button id="authyo-chatlead-save-config" class="authyo-chatlead-save-config-btn"><?php esc_html_e('Save Configuration', 'authyo-chatlead'); ?></button>
                <button id="authyo-chatlead-reset-config" class="authyo-chatlead-reset-config-btn"><?php esc_html_e('Reset to Default', 'authyo-chatlead'); ?></button>
            </div>

            <div id="authyo-chatlead-status-message" class="authyo-chatlead-status-message"></div>
        </div>
        <?php
    }

    /**
     * Render the leads page.
     */
    public function display_leads_page( $embedded = false )
    {
        require_once plugin_dir_path(__FILE__) . 'class-authyo-chatlead-leads-list.php';

        // Handle view action
        if (isset($_GET['action']) && $_GET['action'] === 'view' && isset($_GET['lead_id'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'view_lead_' . absint($_GET['lead_id']))) {
                wp_die(esc_html__('Security check failed.', 'authyo-chatlead'));
            }
            $this->display_lead_detail(absint($_GET['lead_id']));
            return;
        }



        $leads_table = new Authyo_ChatLead_Leads_List();
        $leads_table->prepare_items();

        ?>
        <?php if ( ! $embedded ) : ?>
        <div class="wrap authyo-admin-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Authyo ChatLead Leads', 'authyo-chatlead'); ?></h1>
        <?php endif; ?>

            <hr class="wp-heading-inline">

            <?php if (isset($_GET['deleted'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php
                        /* translators: %d: number of leads */
                        printf(esc_html__('%d lead(s) deleted successfully.', 'authyo-chatlead'), absint(wp_unslash($_GET['deleted'])));
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <form method="get">
                <input type="hidden" name="page" value="<?php echo isset($_GET['page']) ? esc_attr(sanitize_text_field(wp_unslash($_GET['page']))) : ''; ?>">
                <?php
                if (isset($_GET['action'])) {
                    echo '<input type="hidden" name="action" value="' . esc_attr(sanitize_text_field(wp_unslash($_GET['action']))) . '">';
                }
                wp_nonce_field('bulk-leads');
                $leads_table->search_box(__('Search Leads', 'authyo-chatlead'), 'lead');
                $leads_table->display();
                ?>
            </form>
        <?php if ( ! $embedded ) : ?>
        </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Display lead detail.
     */
    private function display_lead_detail($lead_id)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $lead = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}authyo_chatlead_leads WHERE id = %d", absint($lead_id)), ARRAY_A);

        if (!$lead) {
            wp_die(esc_html__('Lead not found.', 'authyo-chatlead'));
        }

        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php esc_html_e('Lead Details', 'authyo-chatlead'); ?></h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=authyo-chatlead-leads-chats')); ?>" class="page-title-action">
                <?php esc_html_e('← Back to Leads', 'authyo-chatlead'); ?>
            </a>

            <div class="authyo-chatlead-lead-detail">
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Name', 'authyo-chatlead'); ?></th>
                        <td><?php echo esc_html($lead['name']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Email', 'authyo-chatlead'); ?></th>
                        <td>
                            <?php echo esc_html($lead['email']); ?>
                            <?php if ($lead['email_verified']): ?>
                                <span class="authyo-chatlead-verified-badge"><?php esc_html_e('✓ Verified', 'authyo-chatlead'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Country', 'authyo-chatlead'); ?></th>
                        <td><?php echo esc_html($lead['country_name']) . ' ' . esc_html($lead['country_code']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Phone', 'authyo-chatlead'); ?></th>
                        <td>
                            <?php echo esc_html($lead['phone']); ?>
                            <?php if ($lead['phone_verified']): ?>
                                <span class="authyo-chatlead-verified-badge"><?php esc_html_e('✓ Verified', 'authyo-chatlead'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Message', 'authyo-chatlead'); ?></th>
                        <td><?php echo nl2br(esc_html($lead['message'])); ?></td>
                    </tr>
                    <?php if (!empty($lead['meta_json'])): ?>
                        <tr>
                            <th><?php esc_html_e('Additional Data', 'authyo-chatlead'); ?></th>
                            <td>
                                <pre><?php echo esc_html($lead['meta_json']); ?></pre>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th><?php esc_html_e('Date Submitted', 'authyo-chatlead'); ?></th>
                        <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($lead['created_at']))); ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Send test OTP via AJAX.
     */
    public function send_test_otp()
    {
        check_ajax_referer('authyo_chatlead_test_otp');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'authyo-chatlead'));
        }

        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        if (!is_email($email)) {
            wp_send_json_error(__('Invalid email address', 'authyo-chatlead'));
        }

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-api-client.php';
        $api_client = new Authyo_ChatLead_Api_Client();
        
        $response = $api_client->send_otp($email, 'email');

        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }

        // Return the actual API response for debugging
        wp_send_json_success($response);
    }

    /**
     * Verify Test OTP via AJAX.
     * 
     * @since 1.0.0
     */
    public function verify_test_otp()
    {
        check_ajax_referer('authyo_chatlead_test_otp');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'authyo-chatlead'));
        }

        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $otp = isset($_POST['otp']) ? sanitize_text_field(wp_unslash($_POST['otp'])) : '';
        $maskId = isset($_POST['maskId']) ? sanitize_text_field(wp_unslash($_POST['maskId'])) : null;

        if (!is_email($email) || empty($otp)) {
            wp_send_json_error(__('Invalid email or OTP', 'authyo-chatlead'));
        }

        if (empty($maskId)) {
             wp_send_json_error(__('Session ID (maskId) missing. Please refresh the page and Send OTP again.', 'authyo-chatlead'));
        }

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-api-client.php';
        $api_client = new Authyo_ChatLead_Api_Client();
        
        $response = $api_client->verify_otp($email, $otp, 'email', $maskId);

        if (is_wp_error($response)) {
            $error_data = $response->get_error_data();
            $error_body = isset($error_data['body']) ? json_decode($error_data['body'], true) : null;
            
            if ($error_body) {
                // Return structured error with API response for display
                wp_send_json_error(array(
                    'message' => $response->get_error_message(),
                    'api_response' => $error_body
                ));
            }
            
            wp_send_json_error($response->get_error_message());
        }

        // Return the actual API response for debugging
        wp_send_json_success($response);
    }

}
