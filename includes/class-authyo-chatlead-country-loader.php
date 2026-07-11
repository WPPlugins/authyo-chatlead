<?php

/**
 * Handles fetching and caching of the country list from Authyo API.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Authyo_ChatLead_Country_Loader
{

    /**
     * Fetch country list from Authyo API and save to file.
     *
     * @since    1.0.0
     */
    public function refresh_country_list()
    {
        $api_url = 'https://app.authyo.io/api/v1/user/getcountrylist';
        $response = wp_remote_get($api_url);

        if (is_wp_error($response)) {
            return false;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code < 200 || $status_code >= 300) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || empty($data)) {
            return false;
        }

        $upload_dir = wp_upload_dir();
        $authyo_chatlead_upload_dir = $upload_dir['basedir'] . '/authyo-chatlead';

        if (!file_exists($authyo_chatlead_upload_dir) && !wp_mkdir_p($authyo_chatlead_upload_dir)) {
            return false;
        }

        $file_path = $authyo_chatlead_upload_dir . '/countries.json';

        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if (!$wp_filesystem->put_contents($file_path, $body, FS_CHMOD_FILE)) {
            return false;
        }

        return true;
    }

    /**
     * Manual refresh handler.
     *
     * @since    1.0.0
     */
    public function manual_refresh()
    {

        // Security check
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'authyo-chatlead'));
        }

        check_admin_referer('authyo_chatlead_refresh_countries');

        $success = $this->refresh_country_list();

        $redirect_url = admin_url('admin.php?page=authyo-chatlead');

        if ($success) {
            $redirect_url = add_query_arg('authyo_chatlead_message', 'countries_refreshed', $redirect_url);
        } else {
            $redirect_url = add_query_arg('authyo_chatlead_error', 'refresh_failed', $redirect_url);
        }

        wp_safe_redirect($redirect_url);
        exit;
    }
}
