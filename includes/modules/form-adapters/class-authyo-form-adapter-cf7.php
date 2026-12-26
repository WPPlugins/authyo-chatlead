<?php
/**
 * Contact Form 7 Adapter.
 *
 * Parses CF7 form fields and handles native submission.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Form_Adapter_CF7 {

    /**
     * Kinds of fields the chat can ask: type in Contact Form 7 or a well-known add-on => type
     * in the chat. Other kinds are not asked: they can be a file, a captcha or a trap for robots.
     */
    const TYPES = array(
        'text'       => 'text',
        'email'      => 'email',
        'tel'        => 'tel',
        'intl_tel'   => 'tel',
        'phonetext'  => 'tel',
        'url'        => 'url',
        'textarea'   => 'textarea',
        'number'     => 'number',
        'range'      => 'number',
        'date'       => 'date',
        'select'     => 'select',
        'radio'      => 'radio',
        'checkbox'   => 'checkbox',
        'acceptance' => 'checkbox',
    );

    /**
     * Parts of a form that are not questions.
     */
    const NO_QUESTION = array( 'submit', 'hidden', 'captchac', 'count', 'reflection', 'response', 'output', 'recaptcha', 'turnstile', 'honeypot', 'dynamichidden', 'dynamic_hidden' );

    /**
     * Check if Contact Form 7 is installed and active.
     *
     * @return bool
     */
    public function is_available() {
        return defined( 'WPCF7_VERSION' );
    }

    /**
     * Get all CF7 forms.
     *
     * @return array Array of { id, title }.
     */
    public function get_forms() {
        if ( ! $this->is_available() ) {
            return array();
        }

        $forms = array();
        $posts = get_posts( array(
            'post_type'      => 'wpcf7_contact_form',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ) );

        foreach ( $posts as $post ) {
            $forms[] = array(
                'id'    => $post->ID,
                'title' => $post->post_title,
            );
        }

        return $forms;
    }

    /**
     * Parse CF7 form content into chatbot-compatible field definitions.
     *
     * @param int $form_id The CF7 form post ID.
     * @return array Array of parsed fields.
     */
    public function parse_fields( $form_id ) {
        if ( ! $this->is_available() ) {
            return array();
        }

        $contact_form = wpcf7_contact_form( $form_id );
        if ( ! $contact_form ) {
            return array();
        }

        $tags   = $contact_form->scan_form_tags();
        $fields = array();

        foreach ( $tags as $tag ) {
            if ( empty( $tag->name ) || in_array( $tag->basetype, self::NO_QUESTION, true ) || self::is_unsafe( $tag ) ) {
                continue;
            }

            // Consent boxes: required unless marked optional. An "invert" box must stay unticked, so it is not asked.
            $is_consent = 'acceptance' === $tag->basetype;
            if ( $is_consent && $tag->has_option( 'invert' ) ) {
                continue;
            }

            $field = array(
                'name'        => $tag->name,
                'type'        => self::TYPES[ $tag->basetype ],
                'label'       => $this->generate_label( $tag->name ),
                'placeholder' => $this->get_placeholder( $tag ),
                'required'    => $tag->is_required(),
                'bot_message' => $this->generate_bot_message( $tag->name, $tag->basetype ),
                'verify_otp'  => false,
                'options'     => array(),
                'cf7_type'    => $tag->basetype,
            );

            if ( $is_consent ) {
                $field['required'] = ! $tag->has_option( 'optional' );
                $consent_text      = trim( wp_strip_all_tags( (string) $tag->content ) );
                if ( '' !== $consent_text ) {
                    $field['bot_message'] = $consent_text;
                }
            }

            // Extract options for select, radio, checkbox
            if ( in_array( $tag->basetype, array( 'select', 'radio', 'checkbox' ), true ) ) {
                $field['options'] = array_values( array_merge( $tag->values, (array) $tag->get_data_option() ) );
                // The first option can be a text such as "Please choose"
                if ( $tag->has_option( 'first_as_label' ) ) {
                    array_shift( $field['options'] );
                }
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Whether a field must not be asked in the chat.
     *
     * @param WPCF7_FormTag $tag The form tag.
     * @return bool
     */
    private static function is_unsafe( $tag ) {
        return ! isset( self::TYPES[ $tag->basetype ] )
            || preg_match( '/passwor[dt]|card-?_?number|credit-?_?card|cvv|cvc/i', $tag->name );
    }

    /**
     * Names of the fields that are not asked, to tell the site owner.
     *
     * @param int $form_id The CF7 form post ID.
     * @return array
     */
    public function get_skipped_fields( $form_id ) {
        $form    = $this->is_available() ? wpcf7_contact_form( $form_id ) : null;
        $skipped = array();
        foreach ( $form ? $form->scan_form_tags() : array() as $tag ) {
            if ( ! empty( $tag->name ) && ! in_array( $tag->basetype, self::NO_QUESTION, true ) && self::is_unsafe( $tag ) ) {
                $skipped[] = $this->generate_label( $tag->name );
            }
        }
        return array_unique( $skipped );
    }

    /**
     * Send the answers through Contact Form 7 itself: with its spam filters, mail
     * templates and the plugins that listen to it.
     *
     * @param int   $form_id      The CF7 form ID.
     * @param array $data         Answers, field name => text.
     * @param array $field_config The field configuration.
     * @return bool True if Contact Form 7 sent its email.
     */
    public function submit( $form_id, $data, $field_config ) {
        $form = $this->is_available() ? wpcf7_contact_form( $form_id ) : null;
        // Contact Form 7 handles one submission per request
        if ( ! $form || ! class_exists( 'WPCF7_Submission' ) || WPCF7_Submission::get_instance() ) {
            return false;
        }

        $answers = array();
        foreach ( $field_config as $field ) {
            $name = $field['name'];
            if ( ! isset( $data[ $name ] ) || '' === $data[ $name ] ) {
                continue;
            }
            if ( 'acceptance' === $field['cf7_type'] ) {
                if ( 'yes' === $data[ $name ] ) {
                    $answers[ $name ] = '1';
                }
            } elseif ( 'checkbox' === $field['cf7_type'] ) {
                $answers[ $name ] = Authyo_Module_Form_Integration::split_choices( $data[ $name ], $field['options'] );
            } else {
                $answers[ $name ] = $data[ $name ];
            }
        }

        // A captcha needs the form on the page. The chat has its own request limit and hidden spam field.
        $captchas = array( 'wpcf7_recaptcha_verify_response', 'wpcf7_turnstile_verify_response' );
        $removed  = array();
        foreach ( $captchas as $captcha ) {
            $priority = has_filter( 'wpcf7_spam', $captcha );
            if ( false !== $priority ) {
                remove_filter( 'wpcf7_spam', $captcha, $priority );
                $removed[ $captcha ] = $priority;
            }
        }

        // Contact Form 7 reads the answers from $_POST
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the visitor's request was checked before; the old value is put back.
        $before = $_POST;
        $_POST  = wp_slash( $answers ) + array( '_wpnonce' => wpcf7_create_nonce() );
        try {
            $sent = $this->run_submission( $form );
        } finally {
            $_POST = $before;
            foreach ( $removed as $captcha => $priority ) {
                add_filter( 'wpcf7_spam', $captcha, $priority, 2 );
            }
        }
        // phpcs:enable

        do_action( 'authyo_chatlead_cf7_submitted', $form, $answers );
        return $sent;
    }

    /**
     * @param WPCF7_ContactForm $form The CF7 form, with the answers in $_POST.
     * @return bool True if the email was handed over for sending.
     */
    private function run_submission( $form ) {
        $result = $form->submit();
        $status = isset( $result['status'] ) ? $result['status'] : '';
        if ( 'validation_failed' !== $status ) {
            return 'mail_sent' === $status;
        }

        // The form has a required field the chat does not ask, for example a file or quiz.
        // The lead is saved already, so its email is sent too, unless it looks like spam.
        $submission = WPCF7_Submission::get_instance();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of Contact Form 7
        if ( ! $submission || $form->in_demo_mode() || $form->is_true( 'skip_mail' ) || apply_filters( 'wpcf7_spam', false, $submission ) ) {
            return false;
        }
        $sent   = (bool) WPCF7_Mail::send( $form->prop( 'mail' ), 'mail' );
        $second = $form->prop( 'mail_2' );
        if ( $sent && ! empty( $second['active'] ) ) {
            WPCF7_Mail::send( $second, 'mail_2' );
        }
        return $sent;
    }

    /**
     * Generate a human-readable label from a CF7 field name.
     *
     * @param string $name The field name like 'your-name'.
     * @return string
     */
    private function generate_label( $name ) {
        $label = str_replace( array( '-', '_' ), ' ', $name );
        $label = preg_replace( '/^(your|my)\s+/i', '', $label );
        return ucwords( $label );
    }

    /**
     * Get placeholder text from a CF7 tag.
     *
     * @param WPCF7_FormTag $tag The form tag.
     * @return string
     */
    private function get_placeholder( $tag ) {
        $placeholder = $tag->get_option( 'placeholder', '', true );
        if ( ! empty( $placeholder ) ) {
            return $placeholder;
        }
        // Check for watermark (alternative to placeholder in CF7)
        $watermark = $tag->get_option( 'watermark', '', true );
        return $watermark ?: '';
    }

    /**
     * Generate a bot message for asking a field.
     *
     * @param string $name The field name.
     * @param string $type The field type.
     * @return string
     */
    private function generate_bot_message( $name, $type ) {
        $label = $this->generate_label( $name );

        switch ( $type ) {
            case 'email':
                /* translators: %s: field label */
                return sprintf( __( 'What is your %s?', 'authyo-chatlead' ), strtolower( $label ) );
            case 'tel':
                /* translators: %s: field label */
                return sprintf( __( 'What is your %s?', 'authyo-chatlead' ), strtolower( $label ) );
            case 'textarea':
                /* translators: %s: field label */
                return sprintf( __( 'Please share your %s.', 'authyo-chatlead' ), strtolower( $label ) );
            case 'select':
            case 'radio':
                /* translators: %s: field label */
                return sprintf( __( 'Please select your %s.', 'authyo-chatlead' ), strtolower( $label ) );
            case 'checkbox':
                /* translators: %s: field label */
                return sprintf( __( 'Please confirm: %s', 'authyo-chatlead' ), $label );
            default:
                /* translators: %s: field label */
                return sprintf( __( 'What is your %s?', 'authyo-chatlead' ), strtolower( $label ) );
        }
    }
}
