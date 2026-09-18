<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * administrative area. This file also includes all of the plugin dependencies.
 *
 * @link              https://authyo.io
 * @since             1.0.0
 * @package           Authyo_ChatLead
 *
 * @wordpress-plugin
 * Plugin Name:       Authyo ChatLead - Chatbot Lead Capture
 * Plugin URI:        https://authyo.io
 * Description:       Capture and verify leads with Authyo OTP APIs. Securely store and manage leads within WordPress.
 * Version:           1.0.6
 * Author:            Authyo
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       authyo-chatlead
 * Domain Path:       /languages
 * Requires at least: 5.0
 * Requires PHP:      5.6
 */

// If this file is called directly, abort.
if (!defined('ABSPATH')) {
    die;
}

/**
 * Currently plugin version.
 */
define('AUTHYO_CHATLEAD_VERSION', '1.0.6');
define('AUTHYO_CHATLEAD_PATH', plugin_dir_path(__FILE__));
define('AUTHYO_CHATLEAD_URL', plugin_dir_url(__FILE__));

/**
 * The code that runs during plugin activation.
 */
function authyo_chatlead_activate()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-authyo-chatlead-activator.php';
    Authyo_ChatLead_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function authyo_chatlead_deactivate()
{
    require_once plugin_dir_path(__FILE__) . 'includes/class-authyo-chatlead-deactivator.php';
    Authyo_ChatLead_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'authyo_chatlead_activate');
register_deactivation_hook(__FILE__, 'authyo_chatlead_deactivate');

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path(__FILE__) . 'includes/class-authyo-chatlead-loader.php';
require plugin_dir_path(__FILE__) . 'includes/class-authyo-chatlead.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function authyo_chatlead_run()
{
    $plugin = new Authyo_ChatLead();
    $plugin->run();
}
authyo_chatlead_run();
