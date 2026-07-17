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
        $this->define_ai_chatbot_hooks();
        $this->define_module_hooks();
        $this->define_admin_page_hooks();
        $this->define_privacy_hooks();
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

        /**
         * The AI Chatbot module.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/ai-chatbot/class-authyo-ai-chatbot.php';

        /**
         * The Module Loader (dark mode, widget position, auto-prune, fulltext, multilang).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/modules/class-authyo-module-loader.php';

        /**
         * The unified admin pages (reorganized menu structure).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-authyo-admin-pages.php';

        /**
         * CSV Export for leads.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-csv-export.php';

        /**
         * GDPR Privacy support (personal data export/erasure).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-privacy.php';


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
     * As of WordPress 4.6, WordPress automatically loads translations for plugins
     * hosted on WordPress.org from the language packs directory. The explicit
     * load_plugin_textdomain() call is no longer required and has been removed
     * to avoid Plugin Check warnings.
     *
     * @since    1.0.4
     */
    public function load_textdomain()
    {
        // WordPress handles plugin translation loading automatically since WP 4.6.
        // No explicit load_plugin_textdomain() call is needed for WordPress.org hosted plugins.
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

        // Determine chat mode: unified/ai_only modes use the AI module's widget.
        // In lead_only mode, use the old widget ONLY if form source is builtin.
        // If CF7/WPForms is selected, always use the unified widget (which handles external forms).
        $chat_mode = Authyo_AI_Chatbot::get_chat_mode();
        $form_source = get_option('authyo_ai_form_source', 'builtin');
        $load_lead_widget = ($chat_mode === 'lead_only' && $form_source === 'builtin');

        // Single source of truth: authyo_ai_enable_widget controls widget visibility for ALL modes
        $widget_enabled = get_option('authyo_ai_enable_widget', false);

        // Only enqueue lead capture frontend assets when in lead_only mode AND widget is enabled
        if ($load_lead_widget && $widget_enabled) {
            $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_styles');
            $this->loader->add_action('wp_enqueue_scripts', $plugin_public, 'enqueue_scripts');
        }

        // Register lead capture shortcodes (always available for backward compatibility)
        $this->loader->add_action('init', $plugin_public, 'register_shortcodes');

        // Initialize lead capture widget only in lead_only mode AND widget enabled
        if ($load_lead_widget && $widget_enabled) {
            $this->loader->add_action('init', $plugin_public, 'init_widget');
        }

        // Hook for country list refresh
        $country_loader = new Authyo_ChatLead_Country_Loader();
        $this->loader->add_action('authyo_chatlead_daily_country_refresh', $country_loader, 'refresh_country_list');

        // Admin hook for manual refresh (ajax or post)
        if (is_admin()) {
            $this->loader->add_action('admin_post_authyo_chatlead_refresh_countries', $country_loader, 'manual_refresh');
            // CSV Export action
            $this->loader->add_action('admin_post_authyo_chatlead_export_leads', new Authyo_ChatLead_CSV_Export(), 'export');
        }

        // Helper to register REST routes
        $api_controller = new Authyo_ChatLead_Rest_Controller();
        $this->loader->add_action('rest_api_init', $api_controller, 'register_routes');

        // Helper to register Admin form config routes
        $form_manager = new Authyo_ChatLead_Form_Manager();
        $this->loader->add_action('rest_api_init', $form_manager, 'register_routes');


    }

    /**
     * Register all hooks for the AI Chatbot module.
     *
     * @since    1.1.0
     * @access   private
     */
    private function define_ai_chatbot_hooks()
    {
        $ai_chatbot = new Authyo_AI_Chatbot($this->get_plugin_name(), $this->get_version());
        $ai_chatbot->init($this->loader);
    }

    /**
     * Register all hooks for feature modules (dark mode, position, auto-prune, etc.).
     *
     * @since    1.0.5
     * @access   private
     */
    private function define_module_hooks()
    {
        $modules = new Authyo_Module_Loader($this->get_plugin_name(), $this->get_version());
        $modules->init($this->loader);
    }

    /**
     * Register the unified admin page structure.
     *
     * @since    1.0.5
     * @access   private
     */
    private function define_admin_page_hooks()
    {
        $admin_pages = new Authyo_Admin_Pages($this->get_plugin_name(), $this->get_version());

        // Register new menu at priority 20 (after the old menus at default 10)
        $this->loader->add_action('admin_menu', $admin_pages, 'register_menu', 5);
        // Remove old submenu items at priority 999 (after everything has registered)
        $this->loader->add_action('admin_menu', $admin_pages, 'cleanup_old_menus', 999);
        // Enqueue assets for new pages
        $this->loader->add_action('admin_enqueue_scripts', $admin_pages, 'enqueue_assets');
        // AJAX handler for dashboard popup saves
        $this->loader->add_action('wp_ajax_authyo_dashboard_save', $admin_pages, 'ajax_dashboard_save');
        // Process lead actions (status/delete) early, before output
        $this->loader->add_action('admin_init', $admin_pages, 'process_lead_actions');
    }

    /**
     * Register GDPR privacy hooks.
     *
     * @since    1.0.6
     * @access   private
     */
    private function define_privacy_hooks()
    {
        $privacy = new Authyo_ChatLead_Privacy();
        $privacy->init();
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
