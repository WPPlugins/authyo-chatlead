<?php
/**
 * Module Loader - loads all feature modules.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Loader {

    private $plugin_name;
    private $version;
    private $module_path;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
        $this->module_path = plugin_dir_path( __FILE__ );
    }

    /**
     * Load and initialize all modules.
     *
     * @param Authyo_ChatLead_Loader $loader The plugin loader.
     */
    public function init( $loader ) {
        // Dark Mode
        require_once $this->module_path . 'class-authyo-module-dark-mode.php';
        $dark_mode = new Authyo_Module_Dark_Mode( $this->plugin_name, $this->version );
        $dark_mode->init( $loader );

        // Widget Position
        require_once $this->module_path . 'class-authyo-module-widget-position.php';
        $widget_pos = new Authyo_Module_Widget_Position( $this->plugin_name, $this->version );
        $widget_pos->init( $loader );

        // Auto-Prune
        require_once $this->module_path . 'class-authyo-module-auto-prune.php';
        $auto_prune = new Authyo_Module_Auto_Prune();
        $auto_prune->init( $loader );

        // FULLTEXT Search
        require_once $this->module_path . 'class-authyo-module-fulltext-search.php';
        $fulltext = new Authyo_Module_Fulltext_Search();
        $fulltext->init( $loader );

        // Multi-Language
        require_once $this->module_path . 'class-authyo-module-multilang.php';
        $multilang = new Authyo_Module_Multilang();
        $multilang->init( $loader );

        // Setup Wizard
        require_once $this->module_path . 'class-authyo-module-setup-wizard.php';
        $setup_wizard = new Authyo_Module_Setup_Wizard( $this->plugin_name, $this->version );
        $setup_wizard->init( $loader );

        // Form Integration (CF7, WPForms)
        require_once $this->module_path . 'class-authyo-module-form-integration.php';
        $forms = new Authyo_Module_Form_Integration( $this->plugin_name, $this->version );
        $forms->init( $loader );

        // Streaming AI Responses
        require_once $this->module_path . 'class-authyo-module-streaming.php';
        $streaming = new Authyo_Module_Streaming();
        $streaming->init( $loader );

        // WooCommerce Integration (only if WooCommerce is active)
        require_once $this->module_path . 'class-authyo-module-woocommerce.php';
        $woo = new Authyo_Module_WooCommerce();
        $woo->init( $loader );

        // Usage Tracker
        require_once $this->module_path . 'class-authyo-module-usage-tracker.php';
        $usage = new Authyo_Module_Usage_Tracker();
        $usage->init( $loader );

        // Analytics Dashboard
        require_once $this->module_path . 'class-authyo-module-analytics.php';
        $analytics = new Authyo_Module_Analytics();
        $analytics->init( $loader );

        // Guided Setup Popup
        require_once $this->module_path . 'class-authyo-module-guided-setup.php';
        $guided_setup = new Authyo_Module_Guided_Setup( $this->plugin_name, $this->version );
        $guided_setup->init( $loader );
    }
}
