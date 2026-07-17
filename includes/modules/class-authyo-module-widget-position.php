<?php
/**
 * Widget Position Module.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Widget_Position {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    public function init( $loader ) {
        $loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_position_styles', 25 );
        // Setting registration is handled by Authyo_AI_Settings::register_settings()
        // to avoid duplicate register_setting() calls.
    }

    public function enqueue_position_styles() {
        // Only load position styles when the widget is enabled
        if ( ! get_option( 'authyo_ai_enable_widget', false ) ) {
            return;
        }

        $position = get_option( 'authyo_ai_widget_position', 'bottom-right' );

        if ( $position === 'bottom-left' ) {
            $css = '
                #authyo-ai-chat-widget {
                    right: auto !important;
                    left: 20px !important;
                }
                .authyo-unified-window {
                    right: auto !important;
                    left: 0 !important;
                }
                .authyo-unified-launcher {
                    right: auto !important;
                    left: 0 !important;
                }
                .authyo-unified-mini-bar {
                    right: auto !important;
                    left: 0 !important;
                }
                @media (max-width: 480px) {
                    #authyo-ai-chat-widget {
                        left: 10px !important;
                    }
                }
            ';
            wp_add_inline_style( 'authyo-unified-chat', $css );
        }
    }
}
