<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/frontend
 */

class Authyo_ChatLead_Public
{

    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     */
    public function enqueue_styles()
    {
        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/authyo-chatlead-chat.css', array(), $this->version, 'all');
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     */
    public function enqueue_scripts()
    {
        wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/authyo-chatlead-chat.js', array('jquery'), $this->version, true);

        // Prepare greeting messages
        $custom_greetings = get_option('authyo_chatlead_greeting_messages', '');
        $greetings_array = array();
        if (!empty($custom_greetings)) {
            $lines = explode("\n", $custom_greetings);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $greetings_array[] = $line;
                }
            }
        }

        // Check if API credentials are configured
        $app_id = get_option('authyo_chatlead_app_id', '');
        $client_id = get_option('authyo_chatlead_client_id', '');
        $client_secret = get_option('authyo_chatlead_client_secret', '');
        $api_configured = !empty($app_id) && !empty($client_id) && !empty($client_secret);

        // Pass REST API configuration to the script
        wp_localize_script($this->plugin_name, 'authyoChatLeadParams', array(
            'restUrl' => esc_url_raw(rest_url('authyo-chatlead/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'countryListUrl' => esc_url_raw(content_url('/uploads/authyo-chatlead/countries.json')),
            'widgetTitle' => esc_html(get_option('authyo_chatlead_widget_title', 'Chat With Us')),
            'enableGreeting' => (bool) get_option('authyo_chatlead_enable_greeting', 1),
            'customGreetings' => $greetings_array,
            'botMode' => sanitize_text_field(get_option('authyo_chatlead_bot_mode', 'advanced')),
            'apiConfigured' => $api_configured,
        ));
    }

    /**
     * Register shortcodes.
     */
    public function register_shortcodes()
    {
        // New primary shortcode
        add_shortcode('authyo_chatlead', array($this, 'render_shortcode'));
        // Legacy alias for backward compatibility
        add_shortcode('chatlead_by_authyo', array($this, 'render_shortcode'));
    }

    /**
     * Render the chat widget.
     */
    public function render_shortcode($atts)
    {
        // Enqueue assets only when shortcode is used (optimization)
        $this->enqueue_styles();
        $this->enqueue_scripts();

        return '<div id="authyo-chatlead-widget"></div>';
    }

    /**
     * Initialize widget if enabled in settings.
     */
    public function init_widget()
    {
        if (get_option('authyo_chatlead_enable_widget', false)) {
            add_action('wp_footer', array($this, 'render_widget'));
        }
    }

    /**
     * Render widget in footer.
     */
    public function render_widget()
    {
        $this->enqueue_styles();
        $this->enqueue_scripts();
        echo '<div id="authyo-chatlead-widget"></div>';
    }

}
