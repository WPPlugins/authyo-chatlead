<?php
/**
 * Dark Mode Module.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Dark_Mode {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    public function init( $loader ) {
        $loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_dark_mode', 25 );
        // Setting registration is handled by Authyo_AI_Settings::register_settings()
        // to avoid duplicate register_setting() calls.
    }

    public function enqueue_dark_mode() {
        // Only load dark mode CSS when the widget is enabled
        if ( ! get_option( 'authyo_ai_enable_widget', false ) ) {
            return;
        }

        $mode = get_option( 'authyo_ai_dark_mode', 'auto' );
        if ( $mode === 'light' ) {
            return;
        }

        wp_enqueue_style(
            'authyo-dark-mode',
            AUTHYO_CHATLEAD_URL . 'frontend/css/authyo-dark-mode.css',
            array(),
            $this->version
        );

        if ( $mode === 'dark' ) {
            wp_add_inline_script( 'authyo-unified-chat',
                "document.addEventListener('DOMContentLoaded',function(){var w=document.getElementById('authyo-ai-chat-widget');if(w)w.classList.add('authyo-dark-mode');});"
            );
        }
    }
}
