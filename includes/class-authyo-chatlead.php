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
     * - Authyo_AI_Chatbot. The chat on the site, for all chat modes.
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
         * The class responsible for defining all actions that occur in the REST API.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-access.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-guard.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-rest-controller.php';

        /**
         * The class responsible for form configuration.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-authyo-chatlead-form-manager.php';


        /**
         * The AI Chatbot module.
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/ai-chatbot/class-authyo-ai-chatbot.php';

        /**
         * The Module Loader (auto-prune, search, languages, forms, analytics and more).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/modules/class-authyo-module-loader.php';

        /**
         * The unified admin pages (reorganized menu structure).
         */
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-authyo-admin-pages.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'admin/class-authyo-settings-page.php';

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
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks()
    {
        if (is_admin()) {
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

        // Create missing tables and carry over old settings after an update
        require_once plugin_dir_path(__FILE__) . 'class-authyo-chatlead-activator.php';
        add_action('init', array('Authyo_ChatLead_Activator', 'maybe_upgrade'), 1);
        add_filter('wpmu_drop_tables', array('Authyo_ChatLead_Activator', 'add_tables_to_drop'));
    }

    /**
     * Register all hooks for feature modules (auto-prune, languages, form plugins, etc.).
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

        add_filter('user_has_cap', array('Authyo_ChatLead_Access', 'add_right'), 10, 4);
        $this->loader->add_action('admin_menu', $admin_pages, 'register_menu', 5);
        add_filter('set_screen_option_authyo_leads_per_page', array('Authyo_Admin_Pages', 'save_leads_per_page'), 10, 3);
        $this->loader->add_action('admin_page_access_denied', $admin_pages, 'redirect_moved_page');
        $this->loader->add_action('admin_enqueue_scripts', $admin_pages, 'enqueue_assets');
        $this->loader->add_action('admin_notices', $admin_pages, 'show_use_notice');
        $this->loader->add_action('wp_ajax_authyo_test_settings', $admin_pages, 'ajax_test');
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
