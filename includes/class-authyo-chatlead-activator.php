<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin activation
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

class Authyo_ChatLead_Activator
{

    /**
     * Short Description. (use period)
     *
     * Long Description.
     *
     * @since    1.0.0
     */
    public static function activate()
    {
        self::migrate_data();
        self::create_tables();
        if (!wp_next_scheduled('authyo_chatlead_daily_country_refresh')) {
            wp_schedule_event(time(), 'daily', 'authyo_chatlead_daily_country_refresh');
        }
    }

    /**
     * Migrate data from old prefixes to new ones.
     */
    private static function migrate_data()
    {
        global $wpdb;

        // 1. Rename Database Table if exists
        $old_table = $wpdb->prefix . 'cla_leads';
        $new_table = $wpdb->prefix . 'authyo_chatlead_leads';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $old_table)) === $old_table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $new_table)) !== $new_table) {
                // Table names cannot be prepared, so we must interpolate them. They are trusted (from wpdb->prefix).
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->query("RENAME TABLE $old_table TO $new_table");
            }
        }

        // 2. Migrate Options
        // Legacy options ('cla_' prefix) are migrated to new 'authyo_chatlead_' options.
        $options_to_migrate = array(
            'cla_app_id' => 'authyo_chatlead_app_id',
            'cla_client_id' => 'authyo_chatlead_client_id',
            'cla_client_secret' => 'authyo_chatlead_client_secret',
            'cla_enable_widget' => 'authyo_chatlead_enable_widget',
            'cla_widget_title' => 'authyo_chatlead_widget_title',
            'cla_form_config' => 'authyo_chatlead_form_config',
            'cla_primary_color' => 'authyo_chatlead_primary_color',
            'cla_widget_position' => 'authyo_chatlead_widget_position',
        );

        foreach ($options_to_migrate as $old_key => $new_key) {
            $old_value = get_option($old_key);
            if ($old_value !== false) {
                if (get_option($new_key) === false) {
                    update_option($new_key, $old_value);
                }
                // We keep old options for safety for now, or we could delete them.
                // delete_option($old_key);
            }
        }
    }

    /**
     * Create the database tables.
     *
     * @since    1.0.0
     */
    private static function create_tables()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'authyo_chatlead_leads';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			name varchar(255) DEFAULT '',
			email varchar(100) DEFAULT '',
			email_verified tinyint(1) DEFAULT 0,
			country_name varchar(100) DEFAULT '',
			country_code varchar(10) DEFAULT '',
			phone varchar(20) DEFAULT '',
			phone_verified tinyint(1) DEFAULT 0,
			message text DEFAULT '',
			meta_json longtext DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY email (email),
			KEY phone (phone)
		) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

}
