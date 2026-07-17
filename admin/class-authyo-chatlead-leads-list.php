<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leads List Table
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/admin
 */

if (!class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class Authyo_ChatLead_Leads_List extends WP_List_Table
{

    /**
     * Constructor
     */
    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'lead',
            'plural' => 'leads',
            'ajax' => false
        ));
    }

    /**
     * Get columns
     */
    public function get_columns()
    {
        return array(
            'cb' => '<input type="checkbox" />',
            'name' => __('Name', 'authyo-chatlead'),
            'email' => __('Email', 'authyo-chatlead'),
            'country' => __('Country', 'authyo-chatlead'),
            'phone' => __('Phone', 'authyo-chatlead'),
            'message' => __('Message', 'authyo-chatlead'),
            'lead_status' => __('Status', 'authyo-chatlead'),
            'date' => __('Date', 'authyo-chatlead'),
        );
    }

    /**
     * Get sortable columns
     */
    public function get_sortable_columns()
    {
        return array(
            'name' => array('name', false),
            'email' => array('email', false),
            'lead_status' => array('lead_status', false),
            'date' => array('created_at', true), // Default sort
        );
    }

    /**
     * Column default
     */
    /**
     * Lead status labels and colors.
     */
    public static function get_status_config()
    {
        return array(
            'new'       => array( 'label' => __( 'New', 'authyo-chatlead' ),       'color' => '#0073aa', 'bg' => '#e8f4fa' ),
            'read'      => array( 'label' => __( 'Read', 'authyo-chatlead' ),      'color' => '#996800', 'bg' => '#fff3cd' ),
            'connected' => array( 'label' => __( 'Connected', 'authyo-chatlead' ), 'color' => '#00a32a', 'bg' => '#e6f7e9' ),
        );
    }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'name':
            case 'country':
                return esc_html($item[$column_name]);
            case 'message':
                return esc_html(wp_trim_words($item[$column_name], 10));
            case 'date':
                return esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($item['created_at'])));
            default:
                return '';
        }
    }

    /**
     * Column checkbox
     */
    public function column_cb($item)
    {
        /* translators: %d: lead ID */
        return sprintf('<input type="checkbox" name="lead_ids[]" value="%1$d" aria-label="%2$s" />', $item['id'], esc_attr(sprintf(__('Select lead %d', 'authyo-chatlead'), $item['id'])));
    }

    /**
     * Column lead_status — render a colored badge.
     */
    public function column_lead_status($item)
    {
        $status  = isset( $item['lead_status'] ) && ! empty( $item['lead_status'] ) ? $item['lead_status'] : 'new';
        $configs = self::get_status_config();
        $cfg     = isset( $configs[ $status ] ) ? $configs[ $status ] : $configs['new'];

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

        // Build status-change links (show only the statuses that differ from current)
        $status_actions = array();
        foreach ( $configs as $key => $c ) {
            if ( $key === $status ) {
                continue;
            }
            $status_actions[ 'mark_' . $key ] = sprintf(
                '<a href="?page=%s&action=mark_status&lead_id=%d&new_status=%s&_wpnonce=%s">%s</a>',
                esc_attr( $page ),
                $item['id'],
                esc_attr( $key ),
                wp_create_nonce( 'mark_status_' . $item['id'] ),
                /* translators: %s: status label */
                esc_html( sprintf( __( 'Mark %s', 'authyo-chatlead' ), $c['label'] ) )
            );
        }

        $badge = sprintf(
            '<span class="authyo-lead-status-badge" style="background:%s;color:%s;">%s</span>',
            esc_attr( $cfg['bg'] ),
            esc_attr( $cfg['color'] ),
            esc_html( $cfg['label'] )
        );

        return $badge . $this->row_actions( $status_actions );
    }

    /**
     * Column email
     */
    public function column_email($item)
    {
        $verified_icon = $item['email_verified'] ? ' <span class="authyo-chatlead-verified-icon" title="' . esc_attr__('Verified', 'authyo-chatlead') . '">✓</span>' : '';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        $actions = array(
            'view' => sprintf(
                '<a href="?page=%s&action=view&lead_id=%d&_wpnonce=%s">%s</a>',
                esc_attr($page),
                $item['id'],
                wp_create_nonce('view_lead_' . $item['id']),
                esc_html__('View', 'authyo-chatlead')
            ),
            'delete' => sprintf(
                '<a href="?page=%s&action=delete&lead_id=%d&_wpnonce=%s" onclick="return confirm(\'%s\')">%s</a>',
                esc_attr($page),
                $item['id'],
                wp_create_nonce('delete_lead_' . $item['id']),
                esc_js(esc_html__('Are you sure you want to delete this lead?', 'authyo-chatlead')),
                esc_html__('Delete', 'authyo-chatlead')
            ),
        );

        return sprintf('%s%s %s', esc_html($item['email']), $verified_icon, $this->row_actions($actions));
    }

    /**
     * Column phone
     */
    public function column_phone($item)
    {
        if (empty($item['phone'])) {
            return '—';
        }

        $verified_icon = $item['phone_verified'] ? ' <span class="authyo-chatlead-verified-icon" title="' . esc_attr__('Verified', 'authyo-chatlead') . '">✓</span>' : '';
        return esc_html($item['phone']) . $verified_icon;
    }

    /**
     * Column country
     */
    public function column_country($item)
    {
        if (empty($item['country_name'])) {
            return '—';
        }
        return esc_html($item['country_name']) . ' ' . esc_html($item['country_code']);
    }

    /**
     * Get bulk actions
     */
    public function get_bulk_actions()
    {
        return array(
            'mark_read'      => __('Mark as Read', 'authyo-chatlead'),
            'mark_connected' => __('Mark as Connected', 'authyo-chatlead'),
            'mark_new'       => __('Mark as New', 'authyo-chatlead'),
            'delete'         => __('Delete', 'authyo-chatlead'),
        );
    }

    /**
     * Process bulk actions
     */
    public function process_bulk_action()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'authyo_chatlead_leads';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : 'authyo-chatlead-leads';
        $allowed_statuses = array( 'new', 'read', 'connected' );

        // Single lead: mark status
        if ('mark_status' === $this->current_action()) {
            $lead_id    = isset($_GET['lead_id']) ? absint($_GET['lead_id']) : 0;
            $new_status = isset($_GET['new_status']) ? sanitize_text_field(wp_unslash($_GET['new_status'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

            if ($lead_id && in_array($new_status, $allowed_statuses, true) && wp_verify_nonce($nonce, 'mark_status_' . $lead_id)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update($table_name, array('lead_status' => $new_status), array('id' => $lead_id), array('%s'), array('%d'));
                wp_safe_redirect(admin_url('admin.php?page=' . $page . '&status_updated=1'));
                exit;
            }
        }

        // Single lead: delete
        if ('delete' === $this->current_action() && !isset($_REQUEST['lead_ids'])) {
            $lead_id = isset($_GET['lead_id']) ? absint($_GET['lead_id']) : 0;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

            if ($lead_id && wp_verify_nonce($nonce, 'delete_lead_' . $lead_id)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete($table_name, array('id' => $lead_id), array('%d'));
                wp_safe_redirect(admin_url('admin.php?page=' . $page . '&deleted=1'));
                exit;
            }
        }

        // Bulk actions (require lead_ids + nonce)
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        if (isset($_REQUEST['lead_ids']) && isset($_REQUEST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'bulk-leads')) {
            $action   = $this->current_action();
            $lead_ids = array_map('absint', wp_unslash($_REQUEST['lead_ids']));

            if ('delete' === $action) {
                foreach ($lead_ids as $lid) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->delete($table_name, array('id' => $lid), array('%d'));
                }
                wp_safe_redirect(admin_url('admin.php?page=' . $page . '&deleted=' . count($lead_ids)));
                exit;
            }

            // Bulk mark status (mark_read, mark_connected, mark_new)
            if (strpos($action, 'mark_') === 0) {
                $new_status = str_replace('mark_', '', $action);
                if (in_array($new_status, $allowed_statuses, true)) {
                    foreach ($lead_ids as $lid) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update($table_name, array('lead_status' => $new_status), array('id' => $lid), array('%s'), array('%d'));
                    }
                    wp_safe_redirect(admin_url('admin.php?page=' . $page . '&status_updated=' . count($lead_ids)));
                    exit;
                }
            }
        }
    }

    /**
     * Prepare items
     */
    public function prepare_items()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'authyo_chatlead_leads';

        $per_page = 20;
        $current_page = $this->get_pagenum();

        // Process bulk actions
        $this->process_bulk_action();

        // Columns
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = $this->get_sortable_columns();
        $this->_column_headers = array($columns, $hidden, $sortable);

        // Filters
        $where = array('1=1');
        $params = array();
        $cache_args = array();

        // Search
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['s']) && !empty($_GET['s'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $search_term = sanitize_text_field(wp_unslash($_GET['s']));
            $where[] = '(name LIKE %s OR email LIKE %s)';
            $like = '%' . $wpdb->esc_like($search_term) . '%';
            $params[] = $like;
            $params[] = $like;
            $cache_args['s'] = $search_term;
        }

        // Date range
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['date_from']) && !empty($_GET['date_from'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $date_from = sanitize_text_field(wp_unslash($_GET['date_from']));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
                $where[] = 'created_at >= %s';
                $params[] = $date_from . ' 00:00:00';
                $cache_args['date_from'] = $date_from;
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['date_to']) && !empty($_GET['date_to'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $date_to = sanitize_text_field(wp_unslash($_GET['date_to']));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
                $where[] = 'created_at <= %s';
                $params[] = $date_to . ' 23:59:59';
                $cache_args['date_to'] = $date_to;
            }
        }

        // Verification status
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['verification']) && !empty($_GET['verification'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $verification = sanitize_text_field(wp_unslash($_GET['verification']));
            $allowed_statuses = array('email_verified', 'phone_verified', 'both_verified');
            
            if (in_array($verification, $allowed_statuses, true)) {
                if ($verification === 'email_verified') {
                    $where[] = 'email_verified = %d';
                    $params[] = 1;
                } elseif ($verification === 'phone_verified') {
                    $where[] = 'phone_verified = %d';
                    $params[] = 1;
                } elseif ($verification === 'both_verified') {
                    $where[] = '(email_verified = %d AND phone_verified = %d)';
                    $params[] = 1;
                    $params[] = 1;
                }
                $cache_args['verification'] = $verification;
            }
        }

        // Lead status filter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['lead_status']) && !empty($_GET['lead_status'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $lead_status_filter = sanitize_text_field(wp_unslash($_GET['lead_status']));
            $valid_statuses = array('new', 'read', 'connected');
            if (in_array($lead_status_filter, $valid_statuses, true)) {
                $where[] = 'lead_status = %s';
                $params[] = $lead_status_filter;
                $cache_args['lead_status'] = $lead_status_filter;
            }
        }

        // Build WHERE clause
        $where_sql = implode(' AND ', $where);

        // Sorting
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $orderby = isset($_GET['orderby']) ? sanitize_sql_orderby(wp_unslash($_GET['orderby'])) : 'created_at';
        // Validate orderby against allow-list
        $allowed_sort_columns = array('name', 'email', 'lead_status', 'created_at');
        if (!in_array($orderby, $allowed_sort_columns, true)) {
            $orderby = 'created_at';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $order = isset($_GET['order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) === 'ASC' ? 'ASC' : 'DESC';

        // Caching for Total Items
        $cache_key = 'authyo_chatlead_leads_count_' . md5(serialize($cache_args));
        $total_items = wp_cache_get($cache_key, 'authyo_chatlead');

        if (false === $total_items) {
            // Count Query
            $query_count = "SELECT COUNT(id) FROM $table_name WHERE $where_sql";
            
            if (!empty($params)) {
                $total_items = $wpdb->get_var($wpdb->prepare($query_count, ...$params)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            } else {
                $total_items = $wpdb->get_var($query_count); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
            }
            
            wp_cache_set($cache_key, $total_items, 'authyo_chatlead', 300); // Cache for 5 minutes
        }

        // Pagination
        $this->set_pagination_args(array(
            'total_items' => $total_items,
            'per_page' => $per_page,
            'total_pages' => ($per_page > 0) ? ceil($total_items / $per_page) : 1
        ));

        // Get items
        $offset = ($current_page - 1) * $per_page;
        $query_items = "SELECT * FROM $table_name WHERE $where_sql ORDER BY $orderby $order LIMIT %d OFFSET %d";

        // Add limit/offset parameters
        $query_params = $params;
        $query_params[] = $per_page;
        $query_params[] = $offset;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $this->items = $wpdb->get_results($wpdb->prepare($query_items, ...$query_params), ARRAY_A);
    }

    /**
     * Display filters
     */
    public function extra_tablenav($which)
    {
        if ($which !== 'top') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $verification = isset($_GET['verification']) ? sanitize_text_field(wp_unslash($_GET['verification'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $status_filter = isset($_GET['lead_status']) ? sanitize_text_field(wp_unslash($_GET['lead_status'])) : '';

        ?>
        <div class="alignleft actions">
            <select name="lead_status">
                <option value=""><?php esc_html_e('All Statuses', 'authyo-chatlead'); ?></option>
                <?php foreach ( self::get_status_config() as $key => $cfg ) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($status_filter, $key); ?>>
                    <?php echo esc_html($cfg['label']); ?>
                </option>
                <?php endforeach; ?>
            </select>

            <label for="authyo-chatlead-date-from" class="screen-reader-text"><?php esc_html_e('From date', 'authyo-chatlead'); ?></label>
            <input type="date" id="authyo-chatlead-date-from" name="date_from" value="<?php echo esc_attr($date_from); ?>"
                placeholder="<?php esc_attr_e('From', 'authyo-chatlead'); ?>">
            <label for="authyo-chatlead-date-to" class="screen-reader-text"><?php esc_html_e('To date', 'authyo-chatlead'); ?></label>
            <input type="date" id="authyo-chatlead-date-to" name="date_to" value="<?php echo esc_attr($date_to); ?>"
                placeholder="<?php esc_attr_e('To', 'authyo-chatlead'); ?>">

            <select name="verification">
                <option value=""><?php esc_html_e('All Verification Status', 'authyo-chatlead'); ?></option>
                <option value="email_verified" <?php selected($verification, 'email_verified'); ?>>
                    <?php esc_html_e('Email Verified', 'authyo-chatlead'); ?>
                </option>
                <option value="phone_verified" <?php selected($verification, 'phone_verified'); ?>>
                    <?php esc_html_e('Phone Verified', 'authyo-chatlead'); ?>
                </option>
                <option value="both_verified" <?php selected($verification, 'both_verified'); ?>>
                    <?php esc_html_e('Both Verified', 'authyo-chatlead'); ?>
                </option>
            </select>

            <?php submit_button(__('Filter', 'authyo-chatlead'), 'secondary', 'filter_action', false); ?>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $has_filter = (isset($_GET['s']) && !empty($_GET['s'])) || !empty($date_from) || !empty($date_to) || !empty($verification);
            if ($has_filter): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=authyo-chatlead-leads')); ?>" class="button">
                    <?php esc_html_e('Reset', 'authyo-chatlead'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
}
