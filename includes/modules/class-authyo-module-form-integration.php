<?php
/**
 * Form Integration Module - Base class for third-party form plugin integrations.
 *
 * Provides the architecture for converting static form plugins into
 * conversational chatbot flows. Each form plugin (CF7, WPForms, etc.)
 * extends this base with its own parser and submission handler.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Form_Integration {

    private $plugin_name;
    private $version;

    /**
     * Registered form adapters.
     *
     * @var array
     */
    private $adapters = array();

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    public function init( $loader ) {
        // Load adapters
        $module_path = plugin_dir_path( __FILE__ );

        // Contact Form 7
        require_once $module_path . 'form-adapters/class-authyo-form-adapter-cf7.php';
        $cf7 = new Authyo_Form_Adapter_CF7();
        if ( $cf7->is_available() ) {
            $this->adapters['cf7'] = $cf7;
        }

        // WPForms
        require_once $module_path . 'form-adapters/class-authyo-form-adapter-wpforms.php';
        $wpforms = new Authyo_Form_Adapter_WPForms();
        if ( $wpforms->is_available() ) {
            $this->adapters['wpforms'] = $wpforms;
        }

        // Register settings, admin menu, and REST routes
        $loader->add_action( 'admin_init', $this, 'register_settings' );
        $loader->add_action( 'admin_menu', $this, 'add_admin_menu' );
        $loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets' );
        $loader->add_action( 'rest_api_init', $this, 'register_routes' );
    }

    public function register_settings() {
        // Use a SEPARATE settings group so saving this page doesn't wipe other settings
        register_setting( $this->plugin_name . '-form-integration', 'authyo_ai_form_source', array(
            'sanitize_callback' => 'sanitize_text_field',
        ) );
        register_setting( $this->plugin_name . '-form-integration', 'authyo_ai_form_id', array(
            'sanitize_callback' => array( $this, 'sanitize_and_parse_form_id' ),
        ) );

        // Note: authyo_ai_form_field_config is NOT registered as a setting because it has no form
        // input. It is populated programmatically in sanitize_and_parse_form_id() and
        // get_active_form_config(). Registering it would cause WordPress to wipe it to
        // an empty array on every save (since it's not present in $_POST).

        // Note: form_source and form_id are preserved via hidden fields on the unified Settings page
        // They are NOT registered under the 'authyo-chatlead-ai' group to prevent accidental wiping
    }

    /**
     * Sanitize form ID and auto-parse fields when a form is selected.
     *
     * @param mixed $value The form ID.
     * @return int
     */
    public function sanitize_and_parse_form_id( $value ) {
        $form_id = absint( $value );

        if ( $form_id > 0 ) {
            // Auto-parse fields from the selected form.
            // Nonce verification is handled by WordPress core before invoking register_setting sanitize callbacks.
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by WordPress settings API before this sanitize callback runs.
            $source = isset( $_POST['authyo_ai_form_source'] ) ? sanitize_text_field( wp_unslash( $_POST['authyo_ai_form_source'] ) ) : get_option( 'authyo_ai_form_source', 'builtin' );

            $module_path = plugin_dir_path( __FILE__ );
            $fields = array();

            if ( $source === 'cf7' && defined( 'WPCF7_VERSION' ) ) {
                require_once $module_path . 'form-adapters/class-authyo-form-adapter-cf7.php';
                $adapter = new Authyo_Form_Adapter_CF7();
                $fields  = $adapter->parse_fields( $form_id );
            } elseif ( $source === 'wpforms' && function_exists( 'wpforms' ) ) {
                require_once $module_path . 'form-adapters/class-authyo-form-adapter-wpforms.php';
                $adapter = new Authyo_Form_Adapter_WPForms();
                $fields  = $adapter->parse_fields( $form_id );
            }

            if ( ! empty( $fields ) ) {
                update_option( 'authyo_ai_form_field_config', $fields );
            }
        }

        return $form_id;
    }

    /**
     * Sanitize field config JSON.
     *
     * @param mixed $value The input.
     * @return array
     */
    public function sanitize_field_config( $value ) {
        if ( is_string( $value ) ) {
            $value = json_decode( $value, true );
        }
        if ( ! is_array( $value ) ) {
            return array();
        }
        $clean = array();
        foreach ( $value as $field ) {
            $clean[] = array(
                'name'        => sanitize_text_field( $field['name'] ?? '' ),
                'type'        => sanitize_text_field( $field['type'] ?? 'text' ),
                'label'       => sanitize_text_field( $field['label'] ?? '' ),
                'placeholder' => sanitize_text_field( $field['placeholder'] ?? '' ),
                'required'    => ! empty( $field['required'] ),
                'bot_message' => sanitize_textarea_field( $field['bot_message'] ?? '' ),
                'verify_otp'  => ! empty( $field['verify_otp'] ),
                'options'     => isset( $field['options'] ) && is_array( $field['options'] )
                    ? array_map( 'sanitize_text_field', $field['options'] )
                    : array(),
            );
        }
        return $clean;
    }

    /**
     * Register REST routes for form integration.
     */
    public function register_routes() {
        // Get available forms for a specific adapter
        register_rest_route( 'authyo-chatlead/v1/ai', '/forms/(?P<adapter>[a-z0-9]+)', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_forms' ),
            'permission_callback' => function ( $request ) {
                if ( ! current_user_can( 'manage_options' ) ) return false;
                $nonce = $request->get_header( 'X-WP-Nonce' );
                return $nonce && wp_verify_nonce( $nonce, 'wp_rest' );
            },
        ) );

        // Parse fields from a specific form
        register_rest_route( 'authyo-chatlead/v1/ai', '/forms/(?P<adapter>[a-z0-9]+)/(?P<form_id>\d+)/fields', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_form_fields' ),
            'permission_callback' => function ( $request ) {
                if ( ! current_user_can( 'manage_options' ) ) return false;
                $nonce = $request->get_header( 'X-WP-Nonce' );
                return $nonce && wp_verify_nonce( $nonce, 'wp_rest' );
            },
        ) );

        // Get the active form config (used by frontend)
        register_rest_route( 'authyo-chatlead/v1/ai', '/form-config-external', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_active_form_config' ),
            'permission_callback' => '__return_true',
        ) );

        // Submit to external form
        register_rest_route( 'authyo-chatlead/v1/ai', '/submit-external-form', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'submit_external_form' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /**
     * Get available adapters and their status.
     *
     * @return array
     */
    public function get_available_adapters() {
        $all = array(
            'builtin' => array(
                'name'      => __( 'Built-in Form Builder', 'authyo-chatlead' ),
                'available' => true,
            ),
            'cf7' => array(
                'name'      => __( 'Contact Form 7', 'authyo-chatlead' ),
                'available' => isset( $this->adapters['cf7'] ) || defined( 'WPCF7_VERSION' ),
            ),
            'wpforms' => array(
                'name'      => __( 'WPForms', 'authyo-chatlead' ),
                'available' => isset( $this->adapters['wpforms'] ) || function_exists( 'wpforms' ),
            ),
        );
        return $all;
    }

    /**
     * REST: Get forms from a specific adapter.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_forms( $request ) {
        $adapter_key = sanitize_text_field( $request->get_param( 'adapter' ) );
        $adapter     = $this->get_adapter( $adapter_key );

        if ( ! $adapter ) {
            return rest_ensure_response( array( 'success' => false, 'message' => __( 'Form plugin not active.', 'authyo-chatlead' ) ) );
        }

        $forms = $adapter->get_forms();
        return rest_ensure_response( array( 'success' => true, 'forms' => $forms ) );
    }

    /**
     * REST: Get parsed fields from a specific form.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_form_fields( $request ) {
        $adapter_key = sanitize_text_field( $request->get_param( 'adapter' ) );
        $form_id     = absint( $request->get_param( 'form_id' ) );
        $adapter     = $this->get_adapter( $adapter_key );

        if ( ! $adapter ) {
            return rest_ensure_response( array( 'success' => false, 'message' => __( 'Form plugin not active.', 'authyo-chatlead' ) ) );
        }

        $fields = $adapter->parse_fields( $form_id );
        return rest_ensure_response( array( 'success' => true, 'fields' => $fields ) );
    }

    /**
     * REST: Get the active external form config for frontend use.
     *
     * @return WP_REST_Response
     */
    public function get_active_form_config() {
        $source = get_option( 'authyo_ai_form_source', 'builtin' );

        if ( $source === 'builtin' ) {
            return rest_ensure_response( array( 'success' => true, 'source' => 'builtin' ) );
        }

        $form_id = absint( get_option( 'authyo_ai_form_id', 0 ) );
        $fields  = get_option( 'authyo_ai_form_field_config', array() );

        // Always try to parse fields dynamically if stored config is empty and a form is selected.
        // This handles: first visit after setup, config wiped by previous bug, adapter not loaded at init time.
        if ( empty( $fields ) && $form_id > 0 ) {
            $fields = $this->parse_fields_from_adapter( $source, $form_id );
            if ( ! empty( $fields ) ) {
                update_option( 'authyo_ai_form_field_config', $fields );
            }
        }

        return rest_ensure_response( array(
            'success' => true,
            'source'  => $source,
            'form_id' => $form_id,
            'fields'  => $fields,
        ) );
    }

    /**
     * Get a form adapter instance by source slug.
     *
     * Returns the already-loaded adapter if available, otherwise loads it
     * on-the-fly. Handles plugin load order where CF7/WPForms initializes
     * after this plugin.
     *
     * @param string $source The form source ('cf7' or 'wpforms').
     * @return object|null The adapter instance, or null if not available.
     */
    private function get_adapter( $source ) {
        if ( isset( $this->adapters[ $source ] ) ) {
            return $this->adapters[ $source ];
        }

        // Load adapter on-the-fly (needed when CF7/WPForms loads after this plugin)
        $module_path = plugin_dir_path( __FILE__ );
        if ( $source === 'cf7' && defined( 'WPCF7_VERSION' ) ) {
            require_once $module_path . 'form-adapters/class-authyo-form-adapter-cf7.php';
            $adapter = new Authyo_Form_Adapter_CF7();
            $this->adapters['cf7'] = $adapter;
            return $adapter;
        }
        if ( $source === 'wpforms' && function_exists( 'wpforms' ) ) {
            require_once $module_path . 'form-adapters/class-authyo-form-adapter-wpforms.php';
            $adapter = new Authyo_Form_Adapter_WPForms();
            $this->adapters['wpforms'] = $adapter;
            return $adapter;
        }

        return null;
    }

    /**
     * Parse form fields from the appropriate adapter.
     *
     * @param string $source  The form source ('cf7' or 'wpforms').
     * @param int    $form_id The form ID.
     * @return array Parsed fields array.
     */
    private function parse_fields_from_adapter( $source, $form_id ) {
        $adapter = $this->get_adapter( $source );
        return $adapter ? $adapter->parse_fields( $form_id ) : array();
    }

    /**
     * REST: Submit data to the external form plugin + our leads table.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function submit_external_form( $request ) {
        $source  = get_option( 'authyo_ai_form_source', 'builtin' );
        $form_id = get_option( 'authyo_ai_form_id', 0 );
        $data    = $request->get_params();

        // 1. Save to our leads table (always)
        $lead_data = array(
            'name'    => sanitize_text_field( $data['name'] ?? '' ),
            'email'   => sanitize_email( $data['email'] ?? '' ),
            'phone'   => sanitize_text_field( $data['phone'] ?? '' ),
            'message' => sanitize_textarea_field( $data['message'] ?? '' ),
        );

        // Collect extra fields as meta
        $meta = array();
        $field_config = get_option( 'authyo_ai_form_field_config', array() );
        foreach ( $field_config as $field ) {
            $fname = $field['name'];
            if ( isset( $data[ $fname ] ) && ! in_array( $fname, array( 'name', 'email', 'phone', 'message' ), true ) ) {
                $meta[ $field['label'] ?: $fname ] = sanitize_text_field( $data[ $fname ] );
            }
        }
        if ( ! empty( $data['_ai_question'] ) ) {
            $meta['AI Question'] = sanitize_text_field( $data['_ai_question'] );
        }
        $meta['source']  = $source;
        $meta['form_id'] = $form_id;

        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert( $table, array(
            'name'           => $lead_data['name'],
            'email'          => $lead_data['email'],
            'email_verified' => ! empty( $data['_email_verified'] ) ? 1 : 0,
            'country_name'   => sanitize_text_field( $data['country_name'] ?? '' ),
            'country_code'   => sanitize_text_field( $data['country_code'] ?? '' ),
            'phone'          => $lead_data['phone'],
            'phone_verified' => ! empty( $data['_phone_verified'] ) ? 1 : 0,
            'message'        => $lead_data['message'],
            'meta_json'      => wp_json_encode( $meta ),
            'created_at'     => current_time( 'mysql' ),
        ), array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ) );

        $lead_id = $wpdb->insert_id;

        // 2. Submit to the native form plugin
        $native_result = true;
        if ( $source !== 'builtin' && $form_id > 0 ) {
            $adapter = $this->get_adapter( $source );
            if ( $adapter ) {
                $native_result = $adapter->submit( $form_id, $data, $field_config );
            }
        }

        // 3. Send email notification (if enabled)
        if ( get_option( 'authyo_chatlead_enable_email' ) ) {
            do_action( 'authyo_chatlead_lead_submitted', $lead_data, $meta );
        }

        // 4. Fire webhook
        if ( class_exists( 'Authyo_AI_Webhook' ) ) {
            $webhook = new Authyo_AI_Webhook();
            $webhook->send( array_merge( $lead_data, array( 'lead_id' => $lead_id, 'meta' => $meta ) ) );
        }

        return rest_ensure_response( array(
            'success'       => true,
            'lead_id'       => $lead_id,
            'native_result' => $native_result,
        ) );
    }

    /**
     * Add Form Integrations submenu page.
     */
    public function add_admin_menu() {
        add_submenu_page(
            $this->plugin_name,
            __( 'Form Integrations', 'authyo-chatlead' ),
            __( 'Form Integrations', 'authyo-chatlead' ),
            'manage_options',
            $this->plugin_name . '-form-integrations',
            array( $this, 'render_page' )
        );
    }

    /**
     * Enqueue admin assets for the Form Integrations page.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_assets( $hook ) {
        if ( $hook !== 'authyo-chatlead_page_authyo-chatlead-form-integrations' ) {
            return;
        }
        wp_enqueue_style( 'authyo-ai-admin', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-ai-admin.css', array(), $this->version );
    }

    /**
     * Render the Form Integrations admin page.
     */
    public function render_page() {
        $form_source     = get_option( 'authyo_ai_form_source', 'builtin' );
        $current_form_id = get_option( 'authyo_ai_form_id', 0 );
        $cf7_active      = defined( 'WPCF7_VERSION' );
        $wpf_active      = function_exists( 'wpforms' );
        ?>
        <div class="wrap authyo-ai-kb-wrap">
            <h1><?php esc_html_e( 'Form Integrations', 'authyo-chatlead' ); ?></h1>
            <p class="description"><?php esc_html_e( 'Connect third-party form plugins to use their forms as the chatbot lead capture flow. Form fields will be shown one-at-a-time in a conversational format.', 'authyo-chatlead' ); ?></p>

            <form method="post" action="options.php">
                <?php settings_fields( $this->plugin_name . '-form-integration' ); ?>

                <!-- Active Form Source -->
                <div class="authyo-ai-section">
                    <h2><?php esc_html_e( 'Lead Capture Form Source', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Active Source', 'authyo-chatlead' ); ?></th>
                            <td>
                                <fieldset>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_form_source" value="builtin"
                                               <?php checked( $form_source, 'builtin' ); ?> />
                                        <strong><?php esc_html_e( 'Built-in Form Builder', 'authyo-chatlead' ); ?></strong>
                                        <p class="description" style="margin-left:24px;margin-top:4px;">
                                            <?php esc_html_e( 'Use the form fields you configured in the Form Builder page.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                    <br/>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_form_source" value="cf7"
                                               <?php checked( $form_source, 'cf7' ); ?>
                                               <?php disabled( ! $cf7_active ); ?> />
                                        <strong><?php esc_html_e( 'Contact Form 7', 'authyo-chatlead' ); ?></strong>
                                        <?php if ( $cf7_active ) : ?>
                                            <span class="authyo-ai-mode-badge" style="background:#d4edda;color:#155724;"><?php esc_html_e( 'Active', 'authyo-chatlead' ); ?></span>
                                        <?php else : ?>
                                            <span class="authyo-ai-mode-badge" style="background:#f8d7da;color:#721c24;"><?php esc_html_e( 'Not Installed', 'authyo-chatlead' ); ?></span>
                                        <?php endif; ?>
                                        <p class="description" style="margin-left:24px;margin-top:4px;">
                                            <?php esc_html_e( 'Use a Contact Form 7 form. All CF7 email notifications and integrations will work alongside our lead capture.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                    <br/>
                                    <label class="authyo-ai-mode-option">
                                        <input type="radio" name="authyo_ai_form_source" value="wpforms"
                                               <?php checked( $form_source, 'wpforms' ); ?>
                                               <?php disabled( ! $wpf_active ); ?> />
                                        <strong><?php esc_html_e( 'WPForms', 'authyo-chatlead' ); ?></strong>
                                        <?php if ( $wpf_active ) : ?>
                                            <span class="authyo-ai-mode-badge" style="background:#d4edda;color:#155724;"><?php esc_html_e( 'Active', 'authyo-chatlead' ); ?></span>
                                        <?php else : ?>
                                            <span class="authyo-ai-mode-badge" style="background:#f8d7da;color:#721c24;"><?php esc_html_e( 'Not Installed', 'authyo-chatlead' ); ?></span>
                                        <?php endif; ?>
                                        <p class="description" style="margin-left:24px;margin-top:4px;">
                                            <?php esc_html_e( 'Use a WPForms form. All WPForms notifications and entries will work alongside our lead capture.', 'authyo-chatlead' ); ?>
                                        </p>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php
                // Show form selector when CF7 or WPForms is selected (or will be selected via JS toggle)
                $show_form_select = ( $form_source === 'cf7' && $cf7_active ) || ( $form_source === 'wpforms' && $wpf_active );
                ?>
                <!-- Form Selection (shown/hidden via JS based on form source radio) -->
                <div class="authyo-ai-section" id="authyo-form-select-section" <?php if ( ! $show_form_select ) echo 'style="display:none;"'; ?>>
                    <h2><?php esc_html_e( 'Select Form', 'authyo-chatlead' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Form', 'authyo-chatlead' ); ?></th>
                            <td>
                                <?php
                                // Load forms from all available adapters
                                $cf7_forms = array();
                                $wpf_forms = array();
                                if ( $cf7_active ) {
                                    $cf7_adapter = new Authyo_Form_Adapter_CF7();
                                    $cf7_forms   = $cf7_adapter->get_forms();
                                }
                                if ( $wpf_active ) {
                                    $wpf_adapter = new Authyo_Form_Adapter_WPForms();
                                    $wpf_forms   = $wpf_adapter->get_forms();
                                }
                                // Use forms for current source
                                $adapter = null;
                                if ( $form_source === 'cf7' && $cf7_active ) {
                                    $adapter = $cf7_adapter;
                                } elseif ( $form_source === 'wpforms' && $wpf_active ) {
                                    $adapter = $wpf_adapter;
                                }
                                $available_forms = array();
                                if ( $form_source === 'cf7' ) $available_forms = $cf7_forms;
                                if ( $form_source === 'wpforms' ) $available_forms = $wpf_forms;
                                ?>
                                <select name="authyo_ai_form_id">
                                    <option value="0"><?php esc_html_e( '-- Select a form --', 'authyo-chatlead' ); ?></option>
                                    <?php foreach ( $available_forms as $af ) : ?>
                                        <option value="<?php echo esc_attr( $af['id'] ); ?>" <?php selected( $current_form_id, $af['id'] ); ?>>
                                            <?php echo esc_html( $af['title'] ); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    <?php esc_html_e( 'Choose which form to use for the chatbot lead capture. Save to detect fields.', 'authyo-chatlead' ); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php
                // Show detected fields
                if ( $current_form_id > 0 && $adapter ) {
                    $detected = $adapter->parse_fields( $current_form_id );
                    if ( ! empty( $detected ) ) {
                        // Only update if config is empty (don't overwrite on every page load)
                        if ( empty( get_option( 'authyo_ai_form_field_config', array() ) ) ) {
                            update_option( 'authyo_ai_form_field_config', $detected );
                        }
                        ?>
                        <div class="authyo-ai-section">
                            <h2><?php esc_html_e( 'Detected Form Fields', 'authyo-chatlead' ); ?>
                                <span class="authyo-ai-kb-count"><?php echo count( $detected ); ?> <?php esc_html_e( 'fields', 'authyo-chatlead' ); ?></span>
                            </h2>
                            <p class="description"><?php esc_html_e( 'These fields will be shown one-at-a-time in the chatbot conversation.', 'authyo-chatlead' ); ?></p>

                            <?php foreach ( $detected as $i => $df ) : ?>
                            <div class="authyo-ai-kb-source-item">
                                <div class="authyo-ai-kb-source-info">
                                    <div class="authyo-ai-kb-source-title">
                                        <?php echo esc_html( $df['label'] ); ?>
                                        <?php if ( $df['required'] ) : ?>
                                            <span style="color:#d63638;">*</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="authyo-ai-kb-source-meta">
                                        <span class="authyo-ai-kb-source-type type-text"><?php echo esc_html( strtoupper( $df['type'] ) ); ?></span>
                                        <span><?php echo esc_html( $df['bot_message'] ); ?></span>
                                        <?php if ( ! empty( $df['options'] ) ) : ?>
                                            <span><?php esc_html_e( 'Options:', 'authyo-chatlead' ); ?> <?php echo esc_html( implode( ', ', $df['options'] ) ); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php
                    }
                }
                ?>

                <!-- How It Works -->
                <div class="authyo-ai-section">
                    <h3 style="margin-top:0;"><?php esc_html_e( 'How Form Integration Works', 'authyo-chatlead' ); ?></h3>
                    <p class="description">
                        <?php esc_html_e( '1. Select a form source (CF7 or WPForms) and choose a specific form.', 'authyo-chatlead' ); ?><br>
                        <?php esc_html_e( '2. The plugin auto-detects form fields and converts them into a conversational flow.', 'authyo-chatlead' ); ?><br>
                        <?php esc_html_e( '3. When the chatbot collects a lead, data is submitted to BOTH the form plugin (for emails/integrations) AND our Leads table.', 'authyo-chatlead' ); ?><br>
                        <?php esc_html_e( '4. All existing features work: OTP verification, webhook, CSV export, chat records.', 'authyo-chatlead' ); ?>
                    </p>
                </div>

                <?php submit_button(); ?>
            </form>
        </div>

        <script>
        (function() {
            var radios = document.querySelectorAll('input[name="authyo_ai_form_source"]');
            var section = document.getElementById('authyo-form-select-section');
            if (!radios.length || !section) return;

            var cf7Active  = <?php echo $cf7_active ? 'true' : 'false'; ?>;
            var wpfActive  = <?php echo $wpf_active ? 'true' : 'false'; ?>;

            function toggleFormSection() {
                var selected = document.querySelector('input[name="authyo_ai_form_source"]:checked');
                if (!selected) return;
                var val = selected.value;
                if ((val === 'cf7' && cf7Active) || (val === 'wpforms' && wpfActive)) {
                    section.style.display = '';
                } else {
                    section.style.display = 'none';
                }
            }

            radios.forEach(function(r) {
                r.addEventListener('change', toggleFormSection);
            });
        })();
        </script>
        <?php
    }
}
