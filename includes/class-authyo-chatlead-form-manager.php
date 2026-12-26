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
     * The form as saved, with the questions that are turned off.
     *
     * @return array { array $fields each with 'enabled', string $success_message }
     */
    public static function get_saved_config()
    {
        $config = get_option('authyo_chatlead_form_config');
        $config = is_array($config) ? $config : array();
        // The oldest versions saved only the list of fields
        $fields = isset($config[0]) ? $config : (isset($config['fields']) && is_array($config['fields']) ? $config['fields'] : array());
        $fields = array_values(array_filter($fields, 'is_array'));
        if (!$fields) {
            $fields = self::get_default_fields();
        }
        foreach ($fields as $i => $field) {
            $fields[$i]['enabled'] = !isset($field['enabled']) || $field['enabled'];
        }

        return array(
            'fields' => $fields,
            'success_message' => isset($config['success_message']) ? (string) $config['success_message'] : '',
        );
    }

    /**
     * Get the form for the chat: only the questions that are turned on.
     */
    public function get_config()
    {
        $config = self::get_saved_config();
        $fields = array();
        foreach ($config['fields'] as $field) {
            if ($field['enabled']) {
                unset($field['enabled']);
                $fields[] = $field;
            }
        }
        // The chat cannot work without a question
        $config['fields'] = self::with_roles($fields ? $fields : self::get_default_fields());

        // The labels of a new site are saved in English; visitors see them in the language of the site
        $labels = array(
            'Name' => __('Name', 'authyo-chatlead'),
            'Email' => __('Email', 'authyo-chatlead'),
            'Phone' => __('Phone', 'authyo-chatlead'),
            'Message' => __('Message', 'authyo-chatlead'),
        );
        foreach ($config['fields'] as $i => $field) {
            if ($field['role'] && isset($field['label'], $labels[$field['label']])) {
                $config['fields'][$i]['label'] = $labels[$field['label']];
            }
        }

        $config['codes'] = Authyo_AI_Chatbot::get_code_settings();
        return rest_ensure_response($config);
    }

    /**
     * Words for "name" and "phone" in the labels of the most used languages. The words of
     * the second part count only as a whole word, or for phones as the start of one.
     */
    const NAME_WORDS = '/name|名前|姓名|이름|ชื่อ|(?<![\p{L}\p{M}])(?:nombre|nom|nome|naam|namn|navn|nimi|imię|jméno|meno|név|nume|ime|isim|adınız|имя|ім.я|όνομα|नाम|नाव|નામ|নাম|الاسم|اسم|שם|tên|nama)(?![\p{L}\p{M}])/iu';
    const PHONE_WORDS = '/phone|mobile|電話|电话|전화|โทรศัพท์|(?<![\p{L}\p{M}])(?:tel(?![\p{L}\p{M}])|tel[eéè][fp]on|telemóvel|telepon|móvil|movil|celular|cellulare|handy|puhelin|телефон|τηλέφωνο|फ़ोन|फोन|मोबाइल|ફોન|મોબાઇલ|ফোন|هاتف|جوال|טלפון|điện thoại)/iu';
    const OTHER_NAMES = '/company|business|organi[sz]ation|brand|product|project|domain|user ?name|last|sur|middle|family|school|pet|nachname|firma|empresa|apellido|entreprise|société|azienda|cognome|sobrenome|achternaam|bedrijf/iu';

    /**
     * Mark which field is the lead's email, name, phone and message.
     *
     * One place decides, so all chats and the server agree. Each role is given
     * once; every other field gets '' and is saved as extra information.
     *
     * @param array $fields Form fields.
     * @return array Fields, each with a 'role' key.
     */
    public static function with_roles($fields)
    {
        $fields = array_values(array_filter((array) $fields, 'is_array'));
        $labels = array();
        $free = array(); // Fields a visitor types into, still without a role
        foreach ($fields as $i => $field) {
            $fields[$i]['role'] = '';
            $labels[$i] = Authyo_AI_Utils::lower(isset($field['label']) ? $field['label'] : '');
            $type = isset($field['type']) ? $field['type'] : 'text';
            if (isset($field['wpf_type']) && $field['wpf_type'] === 'name') {
                $type = 'name'; // WPForms has a type for it, whatever the label says
            }
            if (!in_array($type, array('select', 'radio', 'checkbox', 'date', 'file', 'url'), true)) {
                $free[$i] = $type;
            }
        }

        $give = function ($role, $test) use (&$fields, &$free, $labels) {
            foreach ($free as $i => $type) {
                if ($test($type, $labels[$i])) {
                    $fields[$i]['role'] = $role;
                    unset($free[$i]);
                    return true;
                }
            }
            return false;
        };

        $give('email', function ($type, $label) {
            return $type === 'email';
        });

        // "Name" before "Company Name" or "Last Name", whatever their order.
        $is_name = function ($type, $label) {
            return $type === 'name' || (!in_array($type, array('email', 'tel'), true) && preg_match(self::NAME_WORDS, $label));
        };
        $give('name', function ($type, $label) use ($is_name) {
            return $type === 'name' || ($is_name($type, $label) && !preg_match(self::OTHER_NAMES, $label));
        }) || $give('name', $is_name);

        $whatsapp = get_option('authyo_ai_chat_mode', 'unified') === 'lead_only';
        $give('phone', function ($type, $label) use ($whatsapp) {
            return $type === 'tel' || ($type !== 'email' && $type !== 'name' && strpos($label, 'name') === false
                && (preg_match(self::PHONE_WORDS, $label)
                    || ($whatsapp && strpos($label, 'whatsapp') !== false)));
        });

        $give('message', function ($type, $label) {
            return in_array($type, array('text', 'textarea'), true) && strpos($label, 'message') !== false;
        }) || $give('message', function ($type, $label) {
            return $type === 'textarea';
        });

        return $fields;
    }

    /**
     * Save the form sent by the Form Builder.
     */
    public function save_config($request)
    {
        $saved = self::save_fields($request->get_param('fields'), $request->get_param('success_message'));
        return is_wp_error($saved) ? $saved : rest_ensure_response(array('success' => true));
    }

    /**
     * Clean and save the questions.
     *
     * @param mixed  $fields          List of fields.
     * @param string $success_message Text after sending.
     * @return true|WP_Error
     */
    public static function save_fields($fields, $success_message)
    {
        $clean = array();
        $enabled = 0;
        foreach (is_array($fields) ? array_slice($fields, 0, 50) : array() as $field) {
            if (!is_array($field)) {
                continue;
            }
            $text = function ($key) use ($field) {
                return isset($field[$key]) && is_scalar($field[$key]) ? (string) $field[$key] : '';
            };
            $line = function ($key) use ($text) {
                return Authyo_AI_Utils::clean_text($text($key));
            };
            $label = $line('label');
            if ('' === $label) {
                return new WP_Error('invalid_data', __('Every question needs a name.', 'authyo-chatlead'), array('status' => 400));
            }
            $type = sanitize_key($text('type'));
            $is_on = !isset($field['enabled']) || $field['enabled'];
            $enabled += $is_on ? 1 : 0;
            $clean[] = array(
                'type' => $type ? $type : 'text',
                'label' => $label,
                'placeholder' => $line('placeholder'),
                'bot_message' => Authyo_AI_Utils::clean_text($text('bot_message'), true),
                'required' => !empty($field['required']),
                'verify_otp' => isset($field['verify_otp']) ? (bool) $field['verify_otp'] : true,
                'enabled' => $is_on,
            );
        }
        if (!$enabled) {
            return new WP_Error('invalid_data', __('Please keep at least one question turned on.', 'authyo-chatlead'), array('status' => 400));
        }

        update_option('authyo_chatlead_form_config', array(
            'fields' => $clean,
            'success_message' => Authyo_AI_Utils::clean_lines($success_message),
        ));
        return true;
    }

    /**
     * The questions of a new site. The labels stay English: they decide which
     * answer is the name, phone and message of the lead.
     *
     * @return array
     */
    public static function get_default_fields()
    {
        return array(
            array('type' => 'text', 'label' => 'Name', 'placeholder' => __('Your Name', 'authyo-chatlead'), 'required' => true),
            array('type' => 'email', 'label' => 'Email', 'placeholder' => 'your@email.com', 'required' => true),
            array('type' => 'text', 'label' => 'Phone', 'placeholder' => __('Your Phone', 'authyo-chatlead'), 'required' => true),
            array('type' => 'textarea', 'label' => 'Message', 'placeholder' => __('How can we help?', 'authyo-chatlead'), 'required' => false),
        );
    }
}
