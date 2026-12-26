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

        // Register settings and REST routes
        $loader->add_action( 'admin_init', $this, 'register_settings' );
        $loader->add_action( 'rest_api_init', $this, 'register_routes' );
    }

    public function register_settings() {
        // Use a SEPARATE settings group so saving this page doesn't wipe other settings
        register_setting( $this->plugin_name . '-form-integration', 'authyo_ai_form_source', array(
            'sanitize_callback' => array( $this, 'sanitize_form_source' ),
        ) );
        register_setting( $this->plugin_name . '-form-integration', 'authyo_ai_form_id', array(
            'sanitize_callback' => array( $this, 'sanitize_and_parse_form_id' ),
        ) );

        // Note: authyo_ai_form_field_config is NOT registered as a setting because it has no form
        // input. It is populated programmatically in sanitize_and_parse_form_id() and
        // get_active_form_config(). Registering it would cause WordPress to wipe it to
        // an empty array on every save (since it's not present in $_POST).
    }

    /**
     * @param mixed $value Chosen source of the questions.
     * @return string
     */
    public function sanitize_form_source( $value ) {
        return in_array( $value, array( 'cf7', 'wpforms' ), true ) ? $value : 'builtin';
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

            $fields = $this->parse_fields_from_adapter( $source, $form_id );
            if ( ! empty( $fields ) ) {
                update_option( 'authyo_ai_form_field_config', $this->apply_otp_choice( $fields, $source . ':' . $form_id ) );
            }
        }

        return $form_id;
    }

    /**
     * Put the "Verify OTP" choices on freshly read form fields.
     *
     * Uses the ticks posted from the Lead Form page when they were shown
     * for this same form; otherwise keeps what was saved before.
     *
     * @param array  $fields   Fields read from the form.
     * @param string $form_key "source:form id".
     * @return array
     */
    private function apply_otp_choice( $fields, $form_key ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WordPress settings API before this runs.
        $posted = isset( $_POST['authyo_ai_form_otp_for'] )
            && sanitize_text_field( wp_unslash( $_POST['authyo_ai_form_otp_for'] ) ) === $form_key;
        $names  = array();
        if ( $posted ) {
            $names = isset( $_POST['authyo_ai_form_otp'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['authyo_ai_form_otp'] ) ) : array();
        } else {
            $names = $this->get_otp_field_names();
        }
        // phpcs:enable

        foreach ( Authyo_ChatLead_Form_Manager::with_roles( $fields ) as $i => $field ) {
            $fields[ $i ]['verify_otp'] = in_array( $field['role'], array( 'email', 'phone' ), true )
                && in_array( (string) $field['name'], $names, true );
        }
        return $fields;
    }

    /**
     * Names of the external form fields that are set to verify by OTP.
     *
     * @return array
     */
    private function get_otp_field_names() {
        $names = array();
        foreach ( (array) get_option( 'authyo_ai_form_field_config', array() ) as $field ) {
            if ( ! empty( $field['verify_otp'] ) && isset( $field['name'] ) ) {
                $names[] = (string) $field['name'];
            }
        }
        return $names;
    }

    /**
     * Register REST routes for form integration.
     */
    public function register_routes() {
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
     * REST: Get the active external form config for frontend use.
     *
     * @return WP_REST_Response
     */
    public function get_active_form_config() {
        $fields = $this->get_active_fields();

        // No external form that can be used: the chat then asks the built-in questions
        if ( ! $fields ) {
            return rest_ensure_response( array( 'success' => true, 'source' => 'builtin' ) );
        }

        return rest_ensure_response( array(
            'success' => true,
            'source'  => get_option( 'authyo_ai_form_source', 'builtin' ),
            'form_id' => absint( get_option( 'authyo_ai_form_id', 0 ) ),
            'fields'  => Authyo_ChatLead_Form_Manager::with_roles( $fields ),
            'codes'   => Authyo_AI_Chatbot::get_code_settings(),
        ) );
    }

    /**
     * Fields of the external form as it is now, with the saved OTP choices.
     *
     * @return array Empty when the built-in form is used or the external form is not available.
     */
    public function get_active_fields() {
        $source  = get_option( 'authyo_ai_form_source', 'builtin' );
        $form_id = absint( get_option( 'authyo_ai_form_id', 0 ) );
        $fields  = $form_id > 0 ? $this->parse_fields_from_adapter( $source, $form_id ) : array();
        if ( ! $fields ) {
            return array();
        }

        $saved = get_option( 'authyo_ai_form_field_config', array() );
        $saved = is_array( $saved ) ? array_column( $saved, null, 'name' ) : array();
        foreach ( $fields as $i => $field ) {
            $fields[ $i ]['verify_otp'] = ! empty( $saved[ $field['name'] ]['verify_otp'] );
        }
        return $fields;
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
     * Split the answer to a question with several choices. The chat joins them with commas.
     *
     * @param string $answer  Answer of the visitor.
     * @param array  $options Names of the choices, which can contain commas too.
     * @return array
     */
    public static function split_choices( $answer, $options ) {
        if ( in_array( $answer, $options, true ) ) {
            return array( $answer );
        }
        $chosen = array_filter( $options, function ( $option ) use ( $answer ) {
            return false !== strpos( ', ' . $answer . ', ', ', ' . $option . ', ' );
        } );
        return $chosen ? array_values( $chosen ) : array( $answer );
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
        $lead_controller = new Authyo_ChatLead_Rest_Controller();

        // The built-in form, or an external form that is gone: use the checks of the built-in form
        $fields = $this->get_active_fields();
        if ( ! $fields ) {
            return $lead_controller->submit_lead( $request );
        }

        $check = $lead_controller->check_submission( $request );
        if ( is_wp_error( $check ) ) {
            return $check;
        }
        $lead = $lead_controller->read_lead( $request );
        if ( is_wp_error( $lead ) ) {
            return $lead;
        }

        $source  = get_option( 'authyo_ai_form_source', 'builtin' );
        $form_id = absint( get_option( 'authyo_ai_form_id', 0 ) );
        $fields  = Authyo_ChatLead_Form_Manager::with_roles( $fields );

        // The address that is checked and saved must be the one the form plugin gets
        foreach ( $fields as $field ) {
            if ( $field['role'] === 'email' && $lead['email'] === '' ) {
                $lead['email'] = Authyo_ChatLead_Rest_Controller::clean_email( $request->get_param( $field['name'] ) );
            }
        }
        $complete = Authyo_ChatLead_Rest_Controller::check_contacts( $lead, $fields );
        if ( is_wp_error( $complete ) ) {
            return $complete;
        }

        // Answers for the form plugin, and the ones that have no column of their own
        $answers = array();
        $meta    = array();
        $told    = false; // Whether there is more than a ticked box such as "I agree"
        foreach ( $fields as $field ) {
            $name  = $field['name'];
            $value = Authyo_ChatLead_Rest_Controller::clean_text( $request->get_param( $name ), 10000, true );
            if ( $field['role'] === 'email' ) {
                $value = $lead['email'];
            } elseif ( $field['role'] === 'phone' && $lead['phone'] !== '' ) {
                // A field named "phone" arrives without the country code
                $value = $lead['country_code'] . $lead['phone'];
            } elseif ( $value === '' && $field['role'] ) {
                $value = $lead[ $field['role'] ];
            }
            if ( $value === '' ) {
                continue;
            }
            $answers[ $name ] = $value;
            $told             = $told || $field['type'] !== 'checkbox' || ! empty( $field['options'] );
            if ( ! $field['role'] ) {
                $label = $field['label'] !== '' ? $field['label'] : $name;
                $meta[ isset( $meta[ $label ] ) ? $label . ' (' . $name . ')' : $label ] = $value;
            }
        }

        if ( ! $told ) {
            return Authyo_ChatLead_Rest_Controller::missing_data_error();
        }

        $question = Authyo_ChatLead_Rest_Controller::clean_text( $request->get_param( '_ai_question' ), 2000 );
        if ( $question !== '' ) {
            $meta['AI Question'] = $question;
        }
        $meta['source']  = $source;
        $meta['form_id'] = $form_id;

        $native = function () use ( $source, $form_id, $answers, $fields, $lead, $meta ) {
            $sent = $this->get_adapter( $source )->submit( $form_id, $answers, $fields );
            if ( get_option( 'authyo_chatlead_enable_email' ) ) {
                do_action( 'authyo_chatlead_lead_submitted', $lead, $meta );
            }
            return $sent;
        };

        return $lead_controller->process_lead( $lead, $meta, $fields, $native );
    }

    /**
     * Render the choice of the form whose questions the chat asks.
     */
    public function render_page() {
        $source  = $this->sanitize_form_source( get_option( 'authyo_ai_form_source', 'builtin' ) );
        $form_id = absint( get_option( 'authyo_ai_form_id', 0 ) );
        $sources = array(
            'builtin' => array( __( 'Your questions', 'authyo-chatlead' ), __( 'The questions of the first tab.', 'authyo-chatlead' ) ),
            'cf7'     => array( __( 'Contact Form 7', 'authyo-chatlead' ), __( 'The chat asks the fields of a Contact Form 7 form. The answers are saved under Leads and also sent through that form, with its own emails.', 'authyo-chatlead' ) ),
            'wpforms' => array( __( 'WPForms', 'authyo-chatlead' ), __( 'The chat asks the fields of a WPForms form. The answers are saved under Leads and also sent through that form, with its own notifications.', 'authyo-chatlead' ) ),
        );
        $forms = array();
        foreach ( array( 'cf7', 'wpforms' ) as $key ) {
            $adapter       = $this->get_adapter( $key );
            $forms[ $key ] = $adapter ? $adapter->get_forms() : null;
        }

        settings_errors();
        if ( 'builtin' !== $source && ! $this->get_active_fields() ) :
            ?>
            <div class="notice notice-warning inline"><p><?php esc_html_e( 'The chosen form is not available or has no fields that can be asked in a chat. The chat asks your own questions instead.', 'authyo-chatlead' ); ?></p></div>
        <?php endif; ?>

        <form method="post" action="options.php" class="authyo-watch-changes" id="authyo-form-source">
            <?php settings_fields( $this->plugin_name . '-form-integration' ); ?>

            <h2 id="authyo-source-title"><?php esc_html_e( 'Which questions does the chat ask?', 'authyo-chatlead' ); ?></h2>
            <fieldset aria-labelledby="authyo-source-title" class="authyo-choices">
                <?php foreach ( $sources as $key => $info ) : ?>
                    <?php $missing = array_key_exists( $key, $forms ) && null === $forms[ $key ]; ?>
                    <p>
                        <label>
                            <input type="radio" name="authyo_ai_form_source" value="<?php echo esc_attr( $key ); ?>" <?php checked( $source, $key ); ?> <?php disabled( $missing && $source !== $key ); ?>>
                            <strong><?php echo esc_html( $info[0] ); ?></strong>
                            <?php if ( $missing ) : ?>
                                <span class="authyo-badge"><?php esc_html_e( 'Not active on this site', 'authyo-chatlead' ); ?></span>
                            <?php endif; ?>
                        </label>
                        <span class="description"><?php echo esc_html( $info[1] ); ?></span>
                    </p>
                <?php endforeach; ?>
            </fieldset>

            <div id="authyo-form-choice">
                <h2><label for="authyo-form-id"><?php esc_html_e( 'Form', 'authyo-chatlead' ); ?></label></h2>
                <select name="authyo_ai_form_id" id="authyo-form-id">
                    <option value="0"><?php esc_html_e( 'Choose a form', 'authyo-chatlead' ); ?></option>
                    <?php foreach ( array_filter( $forms ) as $key => $list ) : ?>
                        <optgroup label="<?php echo esc_attr( $sources[ $key ][0] ); ?>" data-source="<?php echo esc_attr( $key ); ?>">
                            <?php foreach ( $list as $form ) : ?>
                                <option value="<?php echo esc_attr( $form['id'] ); ?>" <?php selected( $source === $key && $form_id === (int) $form['id'] ); ?>><?php echo esc_html( $form['title'] ); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                    <?php if ( 'builtin' !== $source && $form_id && null === $forms[ $source ] ) : ?>
                        <optgroup label="<?php echo esc_attr( $sources[ $source ][0] ); ?>" data-source="<?php echo esc_attr( $source ); ?>">
                            <?php /* translators: %d: number of the form */ ?>
                            <option value="<?php echo esc_attr( $form_id ); ?>" selected><?php echo esc_html( sprintf( __( 'Form %d, used again when the plugin is active', 'authyo-chatlead' ), $form_id ) ); ?></option>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <?php if ( 'builtin' !== $source && $form_id ) : ?>
                    <div data-chosen="<?php echo esc_attr( $source . ':' . $form_id ); ?>"><?php $this->render_fields( $source, $form_id ); ?></div>
                <?php endif; ?>
                <p class="description" id="authyo-save-first"><?php esc_html_e( 'Save to see the questions of this form.', 'authyo-chatlead' ); ?></p>
            </div>

            <div class="authyo-save-bar">
                <?php submit_button( __( 'Save Changes', 'authyo-chatlead' ), 'primary', 'submit', false ); ?>
                <span class="authyo-unsaved" hidden><?php esc_html_e( 'You have unsaved changes.', 'authyo-chatlead' ); ?></span>
            </div>
        </form>
        <?php
    }

    /**
     * List the questions the chat takes from a form.
     *
     * @param string $source  'cf7' or 'wpforms'.
     * @param int    $form_id Form ID.
     */
    private function render_fields( $source, $form_id ) {
        $adapter = $this->get_adapter( $source );
        $fields  = Authyo_ChatLead_Form_Manager::with_roles( $adapter ? $adapter->parse_fields( $form_id ) : array() );
        $skipped = $adapter ? $adapter->get_skipped_fields( $form_id ) : array();
        // Without Authyo keys no code can be sent, so OTP cannot be switched on
        $otp_ready = Authyo_AI_Utils::has_otp_keys();
        $otp_names = $this->get_otp_field_names();

        if ( $fields ) :
            ?>
            <h2><?php esc_html_e( 'Questions', 'authyo-chatlead' ); ?></h2>
            <?php if ( $otp_ready ) : ?>
                <input type="hidden" name="authyo_ai_form_otp_for" value="<?php echo esc_attr( $source . ':' . $form_id ); ?>">
            <?php else : ?>
                <p class="description"><?php esc_html_e( 'To verify the email or phone with a code (OTP), first save your Authyo keys in Settings.', 'authyo-chatlead' ); ?></p>
            <?php endif; ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Field', 'authyo-chatlead' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'What the chat asks', 'authyo-chatlead' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Verify with a code (OTP)', 'authyo-chatlead' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $fields as $field ) : ?>
                        <tr>
                            <td>
                                <?php echo esc_html( $field['label'] ); ?>
                                <?php if ( $field['required'] ) : ?>
                                    <span class="authyo-badge"><?php esc_html_e( 'Required', 'authyo-chatlead' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html( $field['bot_message'] ); ?>
                                <?php if ( $field['options'] ) : ?>
                                    <br><span class="description"><?php echo esc_html( implode( ', ', $field['options'] ) ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( in_array( $field['role'], array( 'email', 'phone' ), true ) ) : ?>
                                    <label>
                                        <input type="checkbox" name="authyo_ai_form_otp[]" value="<?php echo esc_attr( $field['name'] ); ?>"
                                            <?php checked( in_array( (string) $field['name'], $otp_names, true ) ); ?> <?php disabled( ! $otp_ready ); ?>>
                                        <?php esc_html_e( 'Verify', 'authyo-chatlead' ); ?>
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php
        endif;
        if ( $skipped ) :
            ?>
            <p class="description">
                <?php
                /* translators: %s: list of form fields */
                echo esc_html( sprintf( __( 'Not asked, because these cannot be answered in a chat or are not safe there: %s.', 'authyo-chatlead' ), implode( ', ', $skipped ) ) );
                ?>
            </p>
            <?php
        endif;
    }
}
