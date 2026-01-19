<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The customizer functionality of the plugin.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

class Authyo_ChatLead_Customizer
{

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name    The name of this plugin.
     * @param    string    $version        The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    /**
     * Register all hooks.
     */
    public function init()
    {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_menu', array($this, 'add_settings_section'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_custom_styles'), 20);
    }

    /**
     * Register settings.
     */
    public function register_settings()
    {
        register_setting($this->plugin_name, 'authyo_chatlead_theme_color', array('sanitize_callback' => 'sanitize_hex_color'));
        register_setting($this->plugin_name, 'authyo_chatlead_position_desktop', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting($this->plugin_name, 'authyo_chatlead_position_mobile', array('sanitize_callback' => 'sanitize_text_field'));
    }

    /**
     * Add settings section to existing page.
     */
    public function add_settings_section()
    {
        // We are hooking into the existing settings page rendered by Authyo_ChatLead_Admin
        // Since do_settings_sections($this->plugin_name) is called there, we just need to add the section.
        add_settings_section(
            'authyo_chatlead_appearance_section',
            __('Chatbot Appearance', 'authyo-chatlead'),
            array($this, 'render_section_description'),
            $this->plugin_name
        );

        add_settings_field(
            'authyo_chatlead_theme_color',
            __('Theme Color', 'authyo-chatlead'),
            array($this, 'render_color_field'),
            $this->plugin_name,
            'authyo_chatlead_appearance_section'
        );

        add_settings_field(
            'authyo_chatlead_position_desktop',
            __('Desktop Position', 'authyo-chatlead'),
            array($this, 'render_desktop_position_field'),
            $this->plugin_name,
            'authyo_chatlead_appearance_section'
        );

        add_settings_field(
            'authyo_chatlead_position_mobile',
            __('Mobile Position', 'authyo-chatlead'),
            array($this, 'render_mobile_position_field'),
            $this->plugin_name,
            'authyo_chatlead_appearance_section'
        );
    }

    public function render_section_description()
    {
        echo '<p>' . esc_html__('Customize the look and feel of your chatbot widget.', 'authyo-chatlead') . '</p>';
    }

    public function render_color_field()
    {
        $color = get_option('authyo_chatlead_theme_color', '#0073aa');
        ?>
        <input type="color" name="authyo_chatlead_theme_color" value="<?php echo esc_attr($color); ?>" />
        <p class="description">
            <?php esc_html_e('Select the primary color for the chatbot launcher and header.', 'authyo-chatlead'); ?>
        </p>
        <?php
    }

    public function render_desktop_position_field()
    {
        $position = get_option('authyo_chatlead_position_desktop', 'bottom-right');
        ?>
        <select name="authyo_chatlead_position_desktop">
            <option value="bottom-right" <?php selected($position, 'bottom-right'); ?>>
                <?php esc_html_e('Bottom Right', 'authyo-chatlead'); ?>
            </option>
            <option value="bottom-left" <?php selected($position, 'bottom-left'); ?>>
                <?php esc_html_e('Bottom Left', 'authyo-chatlead'); ?>
            </option>
            <option value="middle-right" <?php selected($position, 'middle-right'); ?>>
                <?php esc_html_e('Middle Right', 'authyo-chatlead'); ?>
            </option>
            <option value="middle-left" <?php selected($position, 'middle-left'); ?>>
                <?php esc_html_e('Middle Left', 'authyo-chatlead'); ?>
            </option>
        </select>
        <p class="description"><?php esc_html_e('Position of the widget on desktop screens.', 'authyo-chatlead'); ?></p>
        <?php
    }

    public function render_mobile_position_field()
    {
        $position = get_option('authyo_chatlead_position_mobile', 'bottom-right');
        ?>
        <select name="authyo_chatlead_position_mobile">
            <option value="bottom-right" <?php selected($position, 'bottom-right'); ?>>
                <?php esc_html_e('Bottom Right', 'authyo-chatlead'); ?>
            </option>
            <option value="bottom-left" <?php selected($position, 'bottom-left'); ?>>
                <?php esc_html_e('Bottom Left', 'authyo-chatlead'); ?>
            </option>
            <option value="middle-right" <?php selected($position, 'middle-right'); ?>>
                <?php esc_html_e('Middle Right', 'authyo-chatlead'); ?>
            </option>
            <option value="middle-left" <?php selected($position, 'middle-left'); ?>>
                <?php esc_html_e('Middle Left', 'authyo-chatlead'); ?>
            </option>
        </select>
        <p class="description">
            <?php esc_html_e('Position of the widget on mobile devices (screens smaller than 768px).', 'authyo-chatlead'); ?>
        </p>
        <?php
    }

    /**
     * Generate CSS based on position settings.
     */
    private function get_position_css($position, $is_mobile = false)
    {
        $bottom_spacing = '20px';
        $side_spacing = '20px';

        if ($is_mobile) {
            $bottom_spacing = '10px';
            $side_spacing = '10px';
        }

        // Whitelist allowed positions to ensure strict safety (Late Escaping principle)
        $allowed_positions = array('bottom-left', 'middle-right', 'middle-left');
        
        // If not in whitelist, default to bottom-right
        if (!in_array($position, $allowed_positions, true)) {
            $position = 'bottom-right';
        }

        switch ($position) {
            case 'bottom-left':
                return "bottom: {$bottom_spacing}; left: {$side_spacing}; right: auto; top: auto;";
            case 'middle-right':
                return "bottom: auto; right: {$side_spacing}; left: auto; top: 50%; transform: translateY(-50%);";
            case 'middle-left':
                return "bottom: auto; left: {$side_spacing}; right: auto; top: 50%; transform: translateY(-50%);";
            case 'bottom-right':
            default:
                return "bottom: {$bottom_spacing}; right: {$side_spacing}; left: auto; top: auto;";
        }
    }

    /**
     * Enqueue custom styles.
     */
    public function enqueue_custom_styles()
    {
        $color = get_option('authyo_chatlead_theme_color', '#0073aa');
        $desktop_pos = get_option('authyo_chatlead_position_desktop', 'bottom-right');
        $mobile_pos = get_option('authyo_chatlead_position_mobile', 'bottom-right');

        $custom_css = "
            /* Custom Theme Color */
            .authyo-chatlead-launcher, 
            .authyo-chatlead-header, 
            .authyo-chatlead-message.user, 
            .authyo-chatlead-retry-btn,
            .authyo-chatlead-input-area button {
                background-color: " . sanitize_hex_color($color) . " !important;
            }
            .authyo-chatlead-launcher:focus, 
            .authyo-chatlead-close-btn:focus,
            .authyo-chatlead-input-area button:focus {
                outline-color: " . sanitize_hex_color($color) . " !important;
            }
            .authyo-chatlead-input-area input:focus, 
            .authyo-chatlead-input-area select:focus, 
            .authyo-chatlead-input-area textarea:focus {
                border-color: " . sanitize_hex_color($color) . " !important;
                box-shadow: 0 0 0 2px " . $this->hex2rgba(sanitize_hex_color($color), 0.1) . " !important;
            }
            .authyo-chatlead-message.user {
                border-color: " . sanitize_hex_color($color) . " !important;
            }
            
            /* Desktop Position */
            #authyo-chatlead-widget {
                " . $this->get_position_css($desktop_pos) . "
            }

            /* Adjust Window Position relative to Widget Container */
            " . (strpos($desktop_pos, 'left') !== false ? "
            .authyo-chatlead-window,
            .authyo-chatlead-launcher {
                right: auto !important;
                left: 0 !important;
            }
            " : "") . "

            /* Mobile Position */
            @media (max-width: 768px) {
                #authyo-chatlead-widget {
                    " . $this->get_position_css($mobile_pos, true) . "
                }
                
                " . (strpos($mobile_pos, 'left') !== false ? "
                .authyo-chatlead-window,
                .authyo-chatlead-launcher {
                    right: auto !important;
                    left: 0 !important;
                }
                " : "
                .authyo-chatlead-window,
                .authyo-chatlead-launcher {
                    left: auto !important;
                    right: 0 !important;
                }
                ") . "
            }
        ";

        wp_add_inline_style($this->plugin_name, $custom_css);
    }

    /**
     * Convert hex to rgba for box-shadow
     */
    private function hex2rgba($color, $opacity = false)
    {
        $default = 'rgb(0,0,0)';

        //Return default if no color provided
        if (empty($color))
            return $default;

        //Sanitize $color if "#" is provided 
        if ($color[0] == '#') {
            $color = substr($color, 1);
        }

        //Check if color has 6 or 3 characters and get values
        if (strlen($color) == 6) {
            $hex = array($color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5]);
        } elseif (strlen($color) == 3) {
            $hex = array($color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2]);
        } else {
            return $default;
        }

        //Convert hexadec to rgb
        $rgb = array_map('hexdec', $hex);

        //Check if opacity is set(rgba or rgb)
        if ($opacity) {
            if (abs($opacity) > 1)
                $opacity = 1.0;
            $output = 'rgba(' . implode(",", $rgb) . ',' . $opacity . ')';
        } else {
            $output = 'rgb(' . implode(",", $rgb) . ')';
        }

        return $output;
    }

}
