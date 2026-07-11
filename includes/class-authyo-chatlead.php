<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

class Authyo_ChatLead
{

    /**
     * The loader that's responsible for maintaining and registering all hooks that power
     * the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      Authyo_ChatLead_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct()
    {
        if (defined('AUTHYO_CHATLEAD_VERSION')) {
            $this->version = AUTHYO_CHATLEAD_VERSION;
        } else {
            $this->version = '1.0.0';
        }
        $this->plugin_name = 'authyo-chatlead';

        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Authyo_ChatLead_Loader. Orchestrates the hooks of the plugin.
     * - Authyo_ChatLead_Admin. Defines all hooks for the admin area.
     * - Authyo_ChatLead_Public. Defines all hooks for the public side of the site.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies()
    {

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-loader.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-authyo-chatlead-admin.php';

        /**
         * The class responsible for country list caching.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-country-loader.php';

        /**
         * The class responsible for defining all actions that occur in the REST API.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-rest-controller.php';

        /**
         * The class responsible for form configuration.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-form-manager.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing side of the site.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'frontend/class-authyo-chatlead-public.php';

        /**
         * The class responsible for customization (Color & Position).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-customizer.php';


        $this->loader = new Authyo_ChatLead_Loader();

    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * @since    1.0.4
     * @access   private
     */
    private function set_locale()
    {
        $this->loader->add_action('init', $this, 'load_textdomain');
    }

    /**
     * Load the plugin text domain for translation.
     *
     * @since    1.0.4
     */
    public function load_textdomain()
    {
        load_plugin_textdomain(
            'authyo-chatlead',
            false,
            dirname(plugin_basename(AUTHYO_CHATLEAD_PATH)) . '/languages/'
        );
    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks()
    {

        $plugin_admin = new Authyo_ChatLead_Admin($this->get_plugin_name(), $this->get_version());

        $this->loader->add_action('admin_menu', $plugin_admin, 'add_plugin_admin_menu');
        $this->loader->add_action('admin_init', $plugin_admin, 'register_settings');
        $this->loader->add_action('admin_enqueue_scripts', $plugin_admin, 'enqueue_admin_assets');


        // Test OTP AJAX
        $this->loader->add_action('wp_ajax_authyo_chatlead_test_otp', $plugin_admin, 'send_test_otp');
        $this->loader->add_action('wp_ajax_authyo_chatlead_verify_test_otp', $plugin_admin, 'verify_test_otp');

        // Customizer (Chatbot customization settings)
        $customizer = new Authyo_ChatLead_Customizer($this->get_plugin_name(), $this->get_version());
        $customizer->init();

    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks()
    {
        $plugin_public = new Authyo_ChatLead_Public($this->get_plugin_name(), $this->get_version());

        // Only enqueue frontend assets when widget is globally enabled
        // Shortcode pages handle their own enqueue via render_shortcode()
        if (get_option('authyo_chatlead_enable_widget', false)) {
            $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
            $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
        }

        // Register shortcodes
        $this->loader->add_action('init', $plugin_public, 'register_shortcodes');

        // Initialize widget if enabled
        $this->loader->add_action('init', $plugin_public, 'init_widget');

        // Hook for country list refresh
        $country_loader = new Authyo_ChatLead_Country_Loader();
        $this->loader->add_action('authyo_chatlead_daily_country_refresh', $country_loader, 'refresh_country_list');

        // Admin hook for manual refresh (ajax or post)
        if (is_admin()) {
            $this->loader->add_action('admin_post_authyo_chatlead_refresh_countries', $country_loader, 'manual_refresh');
        }

        // Helper to register REST routes
        $api_controller = new Authyo_ChatLead_Rest_Controller();
        $this->loader->add_action('rest_api_init', $api_controller, 'register_routes');

        // Helper to register Admin form config routes
        $form_manager = new Authyo_ChatLead_Form_Manager();
        $this->loader->add_action('rest_api_init', $form_manager, 'register_routes');


    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run()
    {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.0
     * @return    Authyo_ChatLead_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader()
    {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version()
    {
        return $this->version;
    }

}
