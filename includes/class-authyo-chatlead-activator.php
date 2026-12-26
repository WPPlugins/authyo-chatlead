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
     * Number of the current database layout. Raise it when tables or saved options change.
     */
    const DB_VERSION = 3;

    const TABLES = array('authyo_chatlead_leads', 'authyo_ai_knowledge_base', 'authyo_ai_conversations', 'authyo_ai_fallback_questions', 'authyo_ai_response_cache', 'authyo_ai_parameters', 'authyo_ai_usage_log');

    /**
     * Create the tables and bring older data up to date.
     *
     * On a multisite network, the other sites do this on their next page view.
     *
     * @since    1.0.0
     */
    public static function activate()
    {
        self::upgrade();
    }

    /**
     * Run the upgrade once after an update. WordPress does not run the activation
     * code when a plugin is updated.
     */
    public static function maybe_upgrade()
    {
        // After a failure once an hour, not on every page view
        if (!self::is_up_to_date() && time() - (int) get_option('authyo_chatlead_schema_try', 0) > HOUR_IN_SECONDS) {
            self::upgrade();
        }
    }

    public static function is_up_to_date()
    {
        return (int) get_option('authyo_chatlead_schema', 0) >= self::DB_VERSION;
    }

    private static function tables_exist()
    {
        global $wpdb;
        foreach (self::TABLES as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $found = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $table)));
            if (strcasecmp($found, $wpdb->prefix . $table) !== 0) { // Some servers write names in small letters
                return false;
            }
        }
        return true;
    }

    /**
     * When a site of a network is deleted, its chat tables go too.
     *
     * @param string[] $tables Tables WordPress deletes with the site.
     * @return string[]
     */
    public static function add_tables_to_drop($tables)
    {
        global $wpdb;
        foreach (self::TABLES as $table) {
            $tables[] = $wpdb->prefix . $table;
        }
        return $tables;
    }

    /**
     * Every step can safely run again.
     */
    private static function upgrade()
    {
        self::migrate_data();
        self::create_tables();
        self::create_ai_tables();
        self::update_options();
        if (!self::tables_exist()) {
            update_option('authyo_chatlead_schema_try', time());
            return;
        }
        delete_option('authyo_chatlead_schema_try');
        update_option('authyo_chatlead_schema', self::DB_VERSION);
    }

    /**
     * Bring the options of older versions up to date.
     */
    private static function update_options()
    {
        // Up to 1.0.4 there was only the lead form, with its own on/off setting
        if (get_option('authyo_ai_enable_widget', null) === null && get_option('authyo_chatlead_enable_widget')) {
            update_option('authyo_ai_enable_widget', true);
            if (get_option('authyo_ai_chat_mode', null) === null && !get_option('authyo_ai_api_key')) {
                update_option('authyo_ai_chat_mode', 'lead_only');
            }
        }

        // The saved AI key belongs to the provider that was chosen with it
        if (get_option('authyo_ai_api_key') && !get_option('authyo_ai_key_provider')) {
            update_option('authyo_ai_key_provider', get_option('authyo_ai_provider', 'openai'));
        }

        // In older versions the webhook secret was saved as readable text. Only then: a secret that is
        // encrypted but can no longer be read must not be encrypted once more.
        $secret = (int) get_option('authyo_chatlead_schema', 0) < 1 ? (string) get_option('authyo_ai_webhook_secret', '') : '';
        if ($secret !== '' && Authyo_AI_Utils::decrypt_key($secret) === false) {
            $encrypted = Authyo_AI_Utils::encrypt($secret);
            if ($encrypted) {
                update_option('authyo_ai_webhook_secret', $encrypted);
            }
        }

        // In older versions the lead chat had its own position, with "middle" places that are gone
        $position = get_option('authyo_chatlead_position_desktop');
        if (is_string($position) && substr($position, -5) === '-left' && get_option('authyo_ai_widget_position', null) === null
            && get_option('authyo_ai_chat_mode', 'unified') === 'lead_only') {
            update_option('authyo_ai_widget_position', 'bottom-left');
        }

        // There is one greeting now, not one per line
        $greeting = get_option('authyo_chatlead_greeting_messages', '');
        if (is_string($greeting) && preg_match('/\R/', trim($greeting))) {
            $lines = preg_split('/\R\s*/', trim($greeting));
            update_option('authyo_chatlead_greeting_messages', $lines[0]);
        }

        // The country list is part of the plugin now
        wp_clear_scheduled_hook('authyo_chatlead_daily_country_refresh');
        wp_clear_scheduled_hook('cla_daily_country_refresh');

        // Replaced by authyo_ai_show_branding, which is off until the owner turns it on
        delete_option('authyo_ai_hide_branding');
        delete_option('authyo_lead_status_migrated');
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

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $old_table)) === $old_table) {
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $new_table)) !== $new_table) {
                // Table names cannot be prepared, so we must interpolate them. They are trusted (from wpdb->prefix).
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, its name comes from $wpdb->prefix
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
			message text,
			meta_json longtext DEFAULT NULL,
			lead_status varchar(20) DEFAULT 'new',
			session_id varchar(36) DEFAULT '',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY email (email),
			KEY phone (phone),
			KEY lead_status (lead_status),
			KEY session_id (session_id)
		) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // Also adds missing columns to an existing table
        dbDelta($sql);
    }

    /**
     * Create AI chatbot database tables.
     *
     * @since    1.1.0
     */
    private static function create_ai_tables()
    {
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/ai-chatbot/class-authyo-ai-chatbot.php';
        Authyo_AI_Chatbot::create_tables();
    }

}
