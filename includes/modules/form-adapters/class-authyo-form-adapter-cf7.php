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
            // Skip submit buttons and hidden fields
            if ( in_array( $tag->basetype, array( 'submit', 'hidden', 'acceptance' ), true ) ) {
                continue;
            }

            if ( empty( $tag->name ) ) {
                continue;
            }

            $field = array(
                'name'        => $tag->name,
                'type'        => $this->map_cf7_type( $tag->basetype ),
                'label'       => $this->generate_label( $tag->name ),
                'placeholder' => $this->get_placeholder( $tag ),
                'required'    => $tag->is_required(),
                'bot_message' => $this->generate_bot_message( $tag->name, $tag->basetype ),
                'verify_otp'  => false,
                'options'     => array(),
                'cf7_type'    => $tag->basetype,
            );

            // Extract options for select, radio, checkbox
            if ( in_array( $tag->basetype, array( 'select', 'radio', 'checkbox' ), true ) ) {
                $field['options'] = $tag->values;
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Submit data to CF7 natively.
     *
     * @param int   $form_id      The CF7 form ID.
     * @param array $data         The submitted data.
     * @param array $field_config The field configuration.
     * @return bool Success.
     */
    public function submit( $form_id, $data, $field_config ) {
        if ( ! $this->is_available() ) {
            return false;
        }

        $contact_form = wpcf7_contact_form( $form_id );
        if ( ! $contact_form ) {
            return false;
        }

        // Build the posted data array that CF7 expects
        $posted_data = array();
        foreach ( $field_config as $field ) {
            $fname = $field['name'];
            if ( isset( $data[ $fname ] ) ) {
                $posted_data[ $fname ] = sanitize_text_field( $data[ $fname ] );
            } elseif ( isset( $data[ $field['label'] ] ) ) {
                $posted_data[ $fname ] = sanitize_text_field( $data[ $field['label'] ] );
            }
        }

        // Map common field names from our lead data
        $name_fields  = array( 'your-name', 'name', 'full-name', 'your_name' );
        $email_fields = array( 'your-email', 'email', 'your_email', 'mail' );
        $phone_fields = array( 'your-phone', 'phone', 'tel', 'your_phone', 'mobile' );
        $msg_fields   = array( 'your-message', 'message', 'your_message', 'msg', 'comments' );

        foreach ( $name_fields as $f ) {
            if ( ! isset( $posted_data[ $f ] ) && ! empty( $data['name'] ) ) {
                $posted_data[ $f ] = sanitize_text_field( $data['name'] );
            }
        }
        foreach ( $email_fields as $f ) {
            if ( ! isset( $posted_data[ $f ] ) && ! empty( $data['email'] ) ) {
                $posted_data[ $f ] = sanitize_email( $data['email'] );
            }
        }
        foreach ( $phone_fields as $f ) {
            if ( ! isset( $posted_data[ $f ] ) && ! empty( $data['phone'] ) ) {
                $posted_data[ $f ] = sanitize_text_field( $data['phone'] );
            }
        }
        foreach ( $msg_fields as $f ) {
            if ( ! isset( $posted_data[ $f ] ) && ! empty( $data['message'] ) ) {
                $posted_data[ $f ] = sanitize_textarea_field( $data['message'] );
            }
        }

        // Send the mail using CF7's mail template with our tag replacements
        $mail   = $contact_form->prop( 'mail' );
        $mail_2 = $contact_form->prop( 'mail_2' );

        if ( $mail ) {
            $this->send_cf7_mail( $contact_form, $mail, $posted_data );
        }
        if ( $mail_2 && ! empty( $mail_2['active'] ) ) {
            $this->send_cf7_mail( $contact_form, $mail_2, $posted_data );
        }

        // Fire a custom hook for any integrations that want to process chatbot-submitted CF7 data
        do_action( 'authyo_chatlead_cf7_submitted', $contact_form, $posted_data );

        return true;
    }

    /**
     * Send a CF7 mail by replacing tags in template.
     *
     * @param WPCF7_ContactForm $form        The CF7 form.
     * @param array             $mail_config The mail configuration.
     * @param array             $posted_data The posted data.
     */
    private function send_cf7_mail( $form, $mail_config, $posted_data ) {
        $subject = $mail_config['subject'] ?? '';
        $body    = $mail_config['body'] ?? '';
        $to      = $mail_config['recipient'] ?? get_option( 'admin_email' );
        $from    = $mail_config['sender'] ?? '';

        // Replace CF7 mail tags like [your-name], [your-email]
        foreach ( $posted_data as $key => $value ) {
            $subject = str_replace( '[' . $key . ']', $value, $subject );
            $body    = str_replace( '[' . $key . ']', $value, $body );
            $to      = str_replace( '[' . $key . ']', $value, $to );
            $from    = str_replace( '[' . $key . ']', $value, $from );
        }

        $headers = array();
        if ( ! empty( $from ) ) {
            $headers[] = 'From: ' . $from;
        }

        wp_mail( $to, $subject, $body, $headers );
    }

    /**
     * Map CF7 field type to our chat field type.
     *
     * @param string $cf7_type The CF7 tag basetype.
     * @return string Our field type.
     */
    private function map_cf7_type( $cf7_type ) {
        $map = array(
            'text'     => 'text',
            'email'    => 'email',
            'tel'      => 'tel',
            'url'      => 'url',
            'textarea' => 'textarea',
            'number'   => 'number',
            'date'     => 'date',
            'select'   => 'select',
            'radio'    => 'radio',
            'checkbox' => 'checkbox',
            'file'     => 'file',
            'quiz'     => 'text',
        );
        return isset( $map[ $cf7_type ] ) ? $map[ $cf7_type ] : 'text';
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
