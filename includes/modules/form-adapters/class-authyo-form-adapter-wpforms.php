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

        $form = get_post( $form_id );
        if ( ! $form ) {
            return array();
        }

        $form_data = json_decode( $form->post_content, true );
        if ( empty( $form_data['fields'] ) ) {
            return array();
        }

        $fields = array();

        foreach ( $form_data['fields'] as $wpf_field ) {
            $type = $wpf_field['type'] ?? 'text';

            // Skip unsupported field types
            if ( in_array( $type, array( 'divider', 'html', 'pagebreak', 'captcha', 'payment-single', 'payment-multiple', 'payment-total' ), true ) ) {
                continue;
            }

            $field = array(
                'name'        => 'field_' . ( $wpf_field['id'] ?? 0 ),
                'type'        => $this->map_wpforms_type( $type ),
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
     * Submit data to WPForms natively.
     *
     * @param int   $form_id      The WPForms form ID.
     * @param array $data         The submitted data.
     * @param array $field_config The field configuration.
     * @return bool Success.
     */
    public function submit( $form_id, $data, $field_config ) {
        if ( ! $this->is_available() ) {
            return false;
        }

        // Build the fields array that WPForms expects
        $fields = array();
        foreach ( $field_config as $field ) {
            $wpf_id = $field['wpf_id'] ?? 0;
            $fname  = $field['name'];
            $value  = '';

            if ( isset( $data[ $fname ] ) ) {
                $value = sanitize_text_field( $data[ $fname ] );
            } elseif ( isset( $data[ $field['label'] ] ) ) {
                $value = sanitize_text_field( $data[ $field['label'] ] );
            }

            // Map from our lead data
            $label_lower = strtolower( $field['label'] ?? '' );
            if ( empty( $value ) ) {
                if ( strpos( $label_lower, 'name' ) !== false && ! empty( $data['name'] ) ) {
                    $value = sanitize_text_field( $data['name'] );
                } elseif ( strpos( $label_lower, 'email' ) !== false && ! empty( $data['email'] ) ) {
                    $value = sanitize_email( $data['email'] );
                } elseif ( strpos( $label_lower, 'phone' ) !== false && ! empty( $data['phone'] ) ) {
                    $value = sanitize_text_field( $data['phone'] );
                } elseif ( strpos( $label_lower, 'message' ) !== false && ! empty( $data['message'] ) ) {
                    $value = sanitize_textarea_field( $data['message'] );
                }
            }

            if ( ! empty( $value ) ) {
                $fields[ $wpf_id ] = array(
                    'id'    => $wpf_id,
                    'name'  => $field['label'] ?? $fname,
                    'value' => $value,
                    'type'  => $field['wpf_type'] ?? 'text',
                );

                // WPForms name field expects first/last
                if ( ( $field['wpf_type'] ?? '' ) === 'name' ) {
                    $name_parts = explode( ' ', $value, 2 );
                    $fields[ $wpf_id ]['first'] = $name_parts[0] ?? '';
                    $fields[ $wpf_id ]['last']  = $name_parts[1] ?? '';
                }
            }
        }

        // Get form data for WPForms hooks
        $form_post = get_post( $form_id );
        if ( ! $form_post ) {
            return false;
        }
        $form_data = json_decode( $form_post->post_content, true );

        // Try WPForms programmatic entry creation (Pro feature).
        // wpforms()->entry may not exist in WPForms Lite (free version),
        // so check with isset() and is_object() before calling methods.
        $wpforms_instance = function_exists( 'wpforms' ) ? wpforms() : null;
        if ( $wpforms_instance && isset( $wpforms_instance->entry ) && is_object( $wpforms_instance->entry ) && method_exists( $wpforms_instance->entry, 'add' ) ) {
            $entry_data = array(
                'form_id' => $form_id,
                'fields'  => $fields,
            );
            $wpforms_instance->entry->add( $entry_data );
        }

        // Fire the completion hook so notification emails are sent
        // WPForms signature: do_action('wpforms_process_complete', $fields, $entry, $form_data, $entry_id)
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPForms third-party hook
        do_action( 'wpforms_process_complete', $fields, array(), $form_data, 0 );

        return true;
    }

    /**
     * Map WPForms field type to our chat field type.
     *
     * @param string $wpf_type The WPForms field type.
     * @return string Our field type.
     */
    private function map_wpforms_type( $wpf_type ) {
        $map = array(
            'text'     => 'text',
            'name'     => 'text',
            'email'    => 'email',
            'phone'    => 'tel',
            'url'      => 'url',
            'textarea' => 'textarea',
            'number'   => 'number',
            'date-time' => 'date',
            'select'   => 'select',
            'radio'    => 'radio',
            'checkbox' => 'checkbox',
            'address'  => 'textarea',
        );
        return isset( $map[ $wpf_type ] ) ? $map[ $wpf_type ] : 'text';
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
