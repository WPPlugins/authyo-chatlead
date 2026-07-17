<?php

/**
 * Manages the Form Builder configuration.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Authyo_ChatLead_Form_Manager
{

    private $namespace = 'authyo-chatlead/v1';

    /**
     * Register REST routes for form config.
     */
    public function register_routes()
    {
        register_rest_route($this->namespace, '/form-config', array(
            array(
                'methods' => 'GET',
                'callback' => array($this, 'get_config'),
                'permission_callback' => '__return_true', // Public, needed for frontend rendering
            ),
            array(
                'methods' => 'POST',
                'callback' => array($this, 'save_config'),
                'permission_callback' => array($this, 'check_admin_permission'),
            ),
        ));
    }

    /**
     * Permission check for admin updates.
     */
    public function check_admin_permission($request)
    {
        if (!current_user_can('manage_options')) {
            return false;
        }

        /**
         * Verify nonce for REST API POST requests.
         * The nonce is sent in the X-WP-Nonce header by the form builder JS.
         */
        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('rest_forbidden', __('Forbidden: Nonce verification failed.', 'authyo-chatlead'), array('status' => 403));
        }

        return true;
    }

    /**
     * Get form configuration.
     */
    public function get_config()
    {
        $config = get_option('authyo_chatlead_form_config', $this->get_default_config());

        // Handle legacy array format
        if (is_array($config) && isset($config[0])) {
            $config = array(
                'fields' => $config,
                'success_message' => ''
            );
        }

        // Ensure success_message exists
        if (!isset($config['success_message'])) {
            $config['success_message'] = '';
        }

        return rest_ensure_response($config);
    }

    /**
     * Save form configuration.
     */
    public function save_config($request)
    {
        $fields = $request->get_param('fields');
        $success_message = $request->get_param('success_message');

        // Basic validation: ensure it's an array
        if (!is_array($fields)) {
            return new WP_Error('invalid_data', 'Fields must be an array', array('status' => 400));
        }

        $fields = array_map(function ($field) {
            return array(
                'type' => sanitize_text_field(isset($field['type']) ? $field['type'] : 'text'),
                'label' => sanitize_text_field(isset($field['label']) ? $field['label'] : ''),
                'placeholder' => sanitize_text_field(isset($field['placeholder']) ? $field['placeholder'] : ''),
                'bot_message' => sanitize_textarea_field(isset($field['bot_message']) ? $field['bot_message'] : ''),
                'required' => isset($field['required']) ? (bool) $field['required'] : false,
                'verify_otp' => isset($field['verify_otp']) ? (bool) $field['verify_otp'] : true,
            );
        }, $fields);

        $config = array(
            'fields' => $fields,
            'success_message' => sanitize_textarea_field($success_message),
        );

        update_option('authyo_chatlead_form_config', $config);

        return rest_ensure_response(array('success' => true));
    }

    /**
     * Default configuration.
     */
    private function get_default_config()
    {
        return array(
            'fields' => array(
                array('type' => 'text', 'label' => 'Name', 'placeholder' => 'Your Name', 'required' => true),
                array('type' => 'email', 'label' => 'Email', 'placeholder' => 'your@email.com', 'required' => true),
                array('type' => 'text', 'label' => 'Phone', 'placeholder' => 'Your Phone', 'required' => true),
                array('type' => 'textarea', 'label' => 'Message', 'placeholder' => 'How can we help?', 'required' => false),
            ),
            'success_message' => 'Thank you! We will contact you soon. 🎉'
        );
    }
}
