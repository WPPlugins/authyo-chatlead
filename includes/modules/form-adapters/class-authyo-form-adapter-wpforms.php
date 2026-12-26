<?php
/**
 * WPForms Adapter.
 *
 * Parses WPForms form fields and handles native submission.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Form_Adapter_WPForms {

    /**
     * Kinds of fields the chat can ask: WPForms type => type in the chat.
     */
    const TYPES = array(
        'text'          => 'text',
        'name'          => 'text',
        'email'         => 'email',
        'phone'         => 'tel',
        'url'           => 'url',
        'textarea'      => 'textarea',
        'number'        => 'number',
        'number-slider' => 'number',
        'date-time'     => 'date',
        'select'        => 'select',
        'radio'         => 'radio',
        'checkbox'      => 'checkbox',
        'gdpr-checkbox' => 'checkbox',
        'address'       => 'textarea',
    );

    /**
     * Parts of a form that are not questions.
     */
    const NO_QUESTION = array( 'divider', 'html', 'content', 'pagebreak', 'hidden', 'captcha', 'entry-preview', 'internal-information', 'layout', 'repeater', 'payment-total' );

    /**
     * Check if WPForms is installed and active.
     *
     * @return bool
     */
    public function is_available() {
        return function_exists( 'wpforms' );
    }

    /**
     * Get all WPForms forms.
     *
     * @return array Array of { id, title }.
     */
    public function get_forms() {
        if ( ! $this->is_available() ) {
            return array();
        }

        $forms = array();
        $posts = get_posts( array(
            'post_type'      => 'wpforms',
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
     * Parse WPForms form content into chatbot-compatible field definitions.
     *
     * @param int $form_id The WPForms form post ID.
     * @return array Array of parsed fields.
     */
    public function parse_fields( $form_id ) {
        if ( ! $this->is_available() ) {
            return array();
        }

        $fields = array();

        foreach ( $this->get_form_data( $form_id )['fields'] as $wpf_field ) {
            $type = $wpf_field['type'] ?? 'text';

            if ( ! isset( self::TYPES[ $type ] ) || self::is_unsafe( $wpf_field ) ) {
                continue;
            }

            $field = array(
                'name'        => 'field_' . ( $wpf_field['id'] ?? 0 ),
                'type'        => self::TYPES[ $type ],
                'label'       => sanitize_text_field( $wpf_field['label'] ?? '' ),
                'placeholder' => sanitize_text_field( $wpf_field['placeholder'] ?? '' ),
                'required'    => ! empty( $wpf_field['required'] ),
                'bot_message' => $this->generate_bot_message( $wpf_field['label'] ?? '', $type ),
                'verify_otp'  => false,
                'options'     => array(),
                'wpf_id'      => $wpf_field['id'] ?? 0,
                'wpf_type'    => $type,
            );

            // Handle name field (WPForms has first/last name subfields)
            if ( $type === 'name' ) {
                $field['type'] = 'text';
                $field['label'] = __( 'Name', 'authyo-chatlead' );
                $field['bot_message'] = __( 'What is your name?', 'authyo-chatlead' );
            }

            // One box to agree to something: the visitor must see the text of the box
            if ( 'gdpr-checkbox' === $type ) {
                $choice               = reset( $wpf_field['choices'] );
                $field['bot_message'] = sanitize_text_field( ! empty( $choice['label'] ) ? $choice['label'] : $field['label'] );
            }

            // Extract options for select, radio, checkbox
            if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) && ! empty( $wpf_field['choices'] ) ) {
                foreach ( $wpf_field['choices'] as $choice ) {
                    if ( ! empty( $choice['label'] ) ) {
                        $field['options'][] = sanitize_text_field( $choice['label'] );
                    }
                }
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Read a published form.
     *
     * @param int $form_id The WPForms form post ID.
     * @return array Form data; 'fields' is always set.
     */
    private function get_form_data( $form_id ) {
        $form = get_post( $form_id );
        $data = $form && 'wpforms' === $form->post_type && 'publish' === $form->post_status ? json_decode( $form->post_content, true ) : array();
        $data = is_array( $data ) ? $data : array();
        if ( empty( $data['fields'] ) || ! is_array( $data['fields'] ) ) {
            $data['fields'] = array();
        }
        return $data;
    }

    /**
     * Whether a field must not be asked in the chat.
     *
     * @param array $wpf_field WPForms field.
     * @return bool
     */
    private static function is_unsafe( $wpf_field ) {
        return (bool) preg_match( '/passwor[dt]|card number|credit card|\\bcv[vc]\\b/i', isset( $wpf_field['label'] ) ? $wpf_field['label'] : '' );
    }

    /**
     * Names of the fields that are not asked, to tell the site owner.
     *
     * @param int $form_id The WPForms form post ID.
     * @return array
     */
    public function get_skipped_fields( $form_id ) {
        $skipped = array();
        foreach ( $this->is_available() ? $this->get_form_data( $form_id )['fields'] : array() as $wpf_field ) {
            $type = isset( $wpf_field['type'] ) ? $wpf_field['type'] : 'text';
            if ( ! in_array( $type, self::NO_QUESTION, true ) && ( ! isset( self::TYPES[ $type ] ) || self::is_unsafe( $wpf_field ) ) ) {
                $skipped[] = sanitize_text_field( ! empty( $wpf_field['label'] ) ? $wpf_field['label'] : $type );
            }
        }
        return array_unique( $skipped );
    }

    /**
     * The answer in the form in which WPForms receives it from its own form.
     *
     * @param string $answer    Answer of the visitor.
     * @param array  $wpf_field WPForms field.
     * @return string|array
     */
    private static function to_wpforms_value( $answer, $wpf_field ) {
        switch ( $wpf_field['type'] ) {
            case 'name':
                if ( isset( $wpf_field['format'] ) && 'simple' === $wpf_field['format'] ) {
                    return $answer;
                }
                $parts = explode( ' ', $answer );
                $last  = count( $parts ) > 1 ? array_pop( $parts ) : '';
                return array( 'first' => implode( ' ', $parts ), 'middle' => '', 'last' => $last );
            case 'address':
                return array( 'address1' => $answer );
            case 'date-time':
                return array( 'date' => $answer );
            case 'gdpr-checkbox':
                $choice = reset( $wpf_field['choices'] );
                return 'yes' === $answer ? array( ! empty( $choice['label'] ) ? $choice['label'] : $answer ) : array();
            case 'select':
            case 'radio':
            case 'checkbox':
                $values = array();
                foreach ( isset( $wpf_field['choices'] ) ? $wpf_field['choices'] : array() as $choice ) {
                    // With "Show Values" the form sends the value of a choice instead of its name
                    $values[ sanitize_text_field( $choice['label'] ) ] = ! empty( $wpf_field['show_values'] ) && '' !== (string) $choice['value'] ? $choice['value'] : $choice['label'];
                }
                $chosen = Authyo_Module_Form_Integration::split_choices( $answer, array_map( 'strval', array_keys( $values ) ) );
                $chosen = array_map( function ( $label ) use ( $values ) {
                    return isset( $values[ $label ] ) ? $values[ $label ] : $label;
                }, $chosen );
                return 'radio' === $wpf_field['type'] ? (string) reset( $chosen ) : $chosen;
        }
        return $answer;
    }

    /**
     * Send the answers through WPForms: its entry (paid version), notification
     * emails and the plugins that listen to it.
     *
     * WPForms cannot run its complete form check here, because that needs its form
     * on the page. Akismet is asked if it is on for the form.
     *
     * @param int   $form_id      The WPForms form ID.
     * @param array $data         Answers, field name => text.
     * @param array $field_config The field configuration.
     * @return bool True if WPForms sent an email.
     */
    public function submit( $form_id, $data, $field_config ) {
        $form_data = $this->is_available() ? $this->get_form_data( $form_id ) : array();
        $process   = $this->get_part( 'process' );
        if ( empty( $form_data['fields'] ) || ! $process ) {
            return false;
        }

        $entry = array( 'id' => $form_id, 'fields' => array() );
        foreach ( $form_data['fields'] as $key => $wpf_field ) {
            $name = 'field_' . $wpf_field['id'];
            if ( isset( $data[ $name ], self::TYPES[ $wpf_field['type'] ] ) && '' !== $data[ $name ] ) {
                $entry['fields'][ $wpf_field['id'] ] = self::to_wpforms_value( $data[ $name ], $wpf_field );
            }
        }

        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hooks of WPForms
        $form_data          = (array) apply_filters( 'wpforms_process_before_form_data', $form_data, $entry );
        $process->fields    = array();
        $process->errors    = array();
        $process->entry_id  = 0;
        $process->form_data = $form_data;
        foreach ( $form_data['fields'] as $wpf_field ) {
            $id = $wpf_field['id'];
            if ( ! isset( $entry['fields'][ $id ] ) ) {
                continue;
            }
            do_action( 'wpforms_process_format_' . $wpf_field['type'], $id, $entry['fields'][ $id ], $form_data );
            // Never lose an answer that WPForms could not read
            if ( ! isset( $process->fields[ $id ]['value'] ) || '' === $process->fields[ $id ]['value'] ) {
                $process->fields[ $id ] = array(
                    'name'  => sanitize_text_field( isset( $wpf_field['label'] ) ? $wpf_field['label'] : '' ),
                    'value' => sanitize_textarea_field( $data[ 'field_' . $id ] ),
                    'id'    => $id,
                    'type'  => $wpf_field['type'],
                );
            }
        }

        $akismet = $this->get_part( 'akismet' );
        if ( $akismet && method_exists( $akismet, 'validate' ) && $akismet->validate( $form_data, $entry ) ) {
            return false;
        }

        $form_data['created']    = get_post( $form_id )->post_date;
        $form_data['entry_meta'] = array(
            'page_url'    => esc_url_raw( (string) wp_get_raw_referer() ),
            'page_title'  => '',
            'page_id'     => '',
            'url_referer' => '',
            'user_id'     => get_current_user_id(),
        );
        $process->fields    = apply_filters( 'wpforms_process_filter', $process->fields, $entry, $form_data );
        $process->fields    = apply_filters( 'wpforms_process_after_filter', $process->fields, $entry, $form_data );
        $process->form_data = $form_data;

        $sent    = 0;
        $counter = function ( $mail ) use ( &$sent ) {
            ++$sent;
            return $mail;
        };
        $failure = function () use ( &$sent ) {
            --$sent;
        };
        // WordPress before 5.9 only reports emails that fail, so there every email counts until it does
        $old_wp = version_compare( get_bloginfo( 'version' ), '5.9', '<' );
        if ( $old_wp ) {
            add_filter( 'wp_mail', $counter );
            add_action( 'wp_mail_failed', $failure );
        } else {
            add_action( 'wp_mail_succeeded', $counter );
        }
        $entry_id = $process->entry_save( $process->fields, $entry, $form_id, $form_data );
        $process->entry_email( $process->fields, $entry, $form_data, $entry_id, 'entry' );
        remove_filter( 'wp_mail', $counter );
        remove_action( 'wp_mail_failed', $failure );
        remove_action( 'wp_mail_succeeded', $counter );

        do_action( 'wpforms_process_complete', $process->fields, $entry, $form_data, $entry_id );
        do_action( "wpforms_process_complete_{$form_id}", $process->fields, $entry, $form_data, $entry_id );
        // phpcs:enable

        return $sent > 0;
    }

    /**
     * Get a part of WPForms, in new and older versions.
     *
     * @param string $name Name of the part.
     * @return object|null
     */
    private function get_part( $name ) {
        $wpforms = wpforms();
        if ( method_exists( $wpforms, 'obj' ) ) {
            $part = $wpforms->obj( $name );
        } elseif ( method_exists( $wpforms, 'get' ) ) {
            $part = $wpforms->get( $name );
        } else {
            $part = isset( $wpforms->$name ) ? $wpforms->$name : null;
        }
        return is_object( $part ) ? $part : null;
    }

    /**
     * Generate a bot message for asking a field.
     *
     * @param string $label The field label.
     * @param string $type  The field type.
     * @return string
     */
    private function generate_bot_message( $label, $type ) {
        $label = strtolower( trim( $label ) );

        if ( $type === 'textarea' || $type === 'address' ) {
            /* translators: %s: field label */
            return sprintf( __( 'Please share your %s.', 'authyo-chatlead' ), $label );
        }
        if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
            /* translators: %s: field label */
            return sprintf( __( 'Please select your %s.', 'authyo-chatlead' ), $label );
        }
        if ( $type === 'checkbox' ) {
            /* translators: %s: field label */
            return sprintf( __( 'Please confirm: %s', 'authyo-chatlead' ), ucfirst( $label ) );
        }

        /* translators: %s: field label */
        return sprintf( __( 'What is your %s?', 'authyo-chatlead' ), $label );
    }
}
