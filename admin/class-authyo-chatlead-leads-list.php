<?php
/**
 * The table with all leads.
 *
 * @since      1.0.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Authyo_ChatLead_Leads_List extends WP_List_Table {

    /**
     * Names of the URL arguments that limit the list.
     */
    const FILTERS = array( 's', 'lead_status', 'verification', 'date_from', 'date_to' );

    public function __construct() {
        parent::__construct( array(
            'singular' => 'lead',
            'plural'   => 'leads',
            'ajax'     => false,
        ) );
    }

    /**
     * Lead statuses: value => name and badge style.
     *
     * @return array
     */
    public static function get_statuses() {
        return array(
            'new'       => array( 'label' => __( 'New', 'authyo-chatlead' ), 'badge' => 'new' ),
            'read'      => array( 'label' => __( 'Read', 'authyo-chatlead' ), 'badge' => '' ),
            'connected' => array( 'label' => __( 'Connected', 'authyo-chatlead' ), 'badge' => 'ok' ),
        );
    }

    /**
     * Status of a lead; anything unknown counts as new.
     *
     * @param array $lead Database row.
     * @return string
     */
    public static function get_status( $lead ) {
        return isset( $lead['lead_status'], self::get_statuses()[ $lead['lead_status'] ] ) ? $lead['lead_status'] : 'new';
    }

    /**
     * Status as a badge (escaped HTML).
     *
     * @param array $lead Database row.
     * @return string
     */
    public static function status_badge( $lead ) {
        $status = self::get_statuses()[ self::get_status( $lead ) ];
        return sprintf( '<span class="authyo-badge %s">%s</span>', esc_attr( $status['badge'] ), esc_html( $status['label'] ) );
    }

    /**
     * "Verified" or "Not verified" (escaped HTML).
     *
     * @param bool $verified Whether the visitor entered the right code.
     * @return string
     */
    public static function verified_badge( $verified ) {
        return $verified
            ? '<span class="authyo-badge ok">' . esc_html__( 'Verified', 'authyo-chatlead' ) . '</span>'
            : '<span class="authyo-badge">' . esc_html__( 'Not verified', 'authyo-chatlead' ) . '</span>';
    }

    /**
     * Address that opens a lead.
     *
     * @param int   $id   Lead ID.
     * @param array $args Extra URL arguments, to come back to the same list.
     * @return string
     */
    public static function view_url( $id, $args = array() ) {
        return wp_nonce_url( Authyo_Admin_Pages::url( 'leads-chats', array( 'action' => 'view', 'lead_id' => (int) $id ) + $args ), 'view_lead_' . (int) $id );
    }

    /**
     * Address that changes the status of a lead.
     *
     * @param int    $id     Lead ID.
     * @param string $status New status.
     * @param array  $args   Extra URL arguments.
     * @return string
     */
    public static function status_url( $id, $status, $args = array() ) {
        $args += array( 'action' => 'mark_status', 'lead_id' => (int) $id, 'new_status' => $status );
        return wp_nonce_url( Authyo_Admin_Pages::url( 'leads-chats', $args ), 'mark_status_' . (int) $id );
    }

    /**
     * Link to the question whether to delete a lead (escaped HTML).
     *
     * @param int    $id    Lead ID.
     * @param array  $args  Extra URL arguments.
     * @param string $class CSS class.
     * @return string
     */
    public static function delete_link( $id, $args = array(), $class = '' ) {
        $args += array( 'action' => 'delete', 'lead_id' => (int) $id );
        return sprintf(
            '<a href="%s" class="%s">%s</a>',
            esc_url( Authyo_Admin_Pages::url( 'leads-chats', $args ) ),
            esc_attr( $class ),
            esc_html__( 'Delete', 'authyo-chatlead' )
        );
    }

    /**
     * The filters in the address of this page.
     *
     * @return array Only filters that are set.
     */
    public static function get_filters() {
        $filters = array();
        foreach ( self::FILTERS as $name ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only limits what is shown.
            $value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
            if ( '' !== $value ) {
                $filters[ $name ] = $value;
            }
        }
        return $filters;
    }

    /**
     * Filters, sorting and page of the list, to come back to the same place.
     *
     * @return array URL arguments.
     */
    public static function get_args() {
        $args = self::get_filters();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides what is shown.
        $orderby = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
        if ( in_array( $orderby, array( 'name', 'email', 'lead_status', 'created_at' ), true ) ) {
            $args['orderby'] = $orderby;
            $args['order']   = isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'asc' : 'desc';
        }
        $page = isset( $_REQUEST['paged'] ) && is_scalar( $_REQUEST['paged'] ) ? absint( $_REQUEST['paged'] ) : 1;
        // phpcs:enable
        if ( $page > 1 ) {
            $args['paged'] = $page;
        }
        return $args;
    }

    /**
     * Choose leads by their numbers, or all that match the filters in the address.
     *
     * @param int[] $ids   Lead IDs, or empty for all that match.
     * @param int   $up_to Newest lead that may match.
     * @return array { string $where, array $values for prepare() }
     */
    private static function get_choice( $ids, $up_to ) {
        if ( $ids ) {
            return array( 'id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_values( $ids ) );
        }
        list( $where, $values ) = self::get_where( self::get_filters() );
        $values[]               = (int) $up_to;
        return array( $where . ' AND id <= %d', $values );
    }

    /**
     * Number of chosen leads, and of the chats in which they were sent.
     *
     * @param int[] $ids   See get_choice().
     * @param int   $up_to See get_choice().
     * @return int[] { leads, chats }
     */
    public static function count_chosen( $ids, $up_to ) {
        global $wpdb;
        $leads                  = esc_sql( $wpdb->prefix . 'authyo_chatlead_leads' );
        $chats                  = esc_sql( $wpdb->prefix . 'authyo_ai_conversations' );
        list( $where, $values ) = self::get_choice( $ids, $up_to );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is made of fixed parts; all values go through prepare().
        return array(
            (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$leads} WHERE {$where}", $values ) ),
            (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$chats} WHERE session_id IN ( SELECT session_id FROM {$leads} WHERE session_id <> '' AND {$where} )", $values ) ),
        );
        // phpcs:enable
    }

    /**
     * Delete the chosen leads, in groups.
     *
     * @param int[] $ids        See get_choice().
     * @param int   $up_to      See get_choice().
     * @param bool  $with_chats Whether to delete their chats too.
     * @return int[] Number of deleted leads and chats.
     */
    public static function delete_leads( $ids, $up_to, $with_chats ) {
        global $wpdb;
        $leads                  = esc_sql( $wpdb->prefix . 'authyo_chatlead_leads' );
        $chats                  = esc_sql( $wpdb->prefix . 'authyo_ai_conversations' );
        list( $where, $values ) = self::get_choice( $ids, $up_to );
        $done                   = array( 0, 0 );
        do {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where and $marks are made of fixed parts; all values go through prepare().
            $rows     = $wpdb->get_results( $wpdb->prepare( "SELECT id, session_id FROM {$leads} WHERE {$where} ORDER BY id LIMIT 500", $values ), ARRAY_A );
            $sessions = $with_chats ? array_values( array_unique( array_filter( array_column( $rows, 'session_id' ) ) ) ) : array();
            if ( $sessions ) {
                $marks    = implode( ',', array_fill( 0, count( $sessions ), '%s' ) );
                $done[1] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$chats} WHERE session_id IN ({$marks})", $sessions ) );
            }
            $deleted = 0;
            if ( $rows ) {
                $marks   = implode( ',', array_fill( 0, count( $rows ), '%d' ) );
                $deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$leads} WHERE id IN ({$marks})", array_column( $rows, 'id' ) ) );
            }
            // phpcs:enable
            $done[0] += $deleted;
        } while ( $deleted && 500 === count( $rows ) );
        return $done;
    }

    /**
     * Turn the filters into SQL.
     *
     * @param array $filters See get_filters().
     * @return array { string $where, array $values for prepare() }
     */
    public static function get_where( $filters ) {
        global $wpdb;
        $filters += array_fill_keys( self::FILTERS, '' );
        $where    = array( '1 = %d' );
        $values   = array( 1 );

        if ( '' !== $filters['s'] ) {
            $like = '%' . $wpdb->esc_like( $filters['s'] ) . '%';
            // A phone number can be typed with or without spaces and country code
            $digits  = preg_replace( '/[\s().-]+/', '', $filters['s'] );
            // Extra answers are saved as JSON, in which é is written as \u00e9. The second test: found in an answer, not in the name of a question.
            $json    = substr( wp_json_encode( $filters['s'] ), 1, -1 );
            $where[] = "(name LIKE %s OR email LIKE %s OR message LIKE %s OR CONCAT(COALESCE(country_code, ''), COALESCE(phone, '')) LIKE %s OR (meta_json LIKE %s AND meta_json REGEXP %s))";
            array_push( $values, $like, $like, $like, '%' . $wpdb->esc_like( '' === $digits ? $filters['s'] : $digits ) . '%', '%' . $wpdb->esc_like( $json ) . '%', '":"[^"]*' . preg_quote( $json ) );
        }
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'] ) ) {
            $where[]  = 'created_at >= %s';
            $values[] = $filters['date_from'] . ' 00:00:00';
        }
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'] ) ) {
            $where[]  = 'created_at <= %s';
            $values[] = $filters['date_to'] . ' 23:59:59';
        }
        if ( isset( self::get_statuses()[ $filters['lead_status'] ] ) ) {
            $where[]  = 'lead_status = %s';
            $values[] = $filters['lead_status'];
        }
        $verified = array(
            'email_verified' => 'email_verified = 1',
            'phone_verified' => 'phone_verified = 1',
            'both_verified'  => 'email_verified = 1 AND phone_verified = 1',
            'not_verified'   => 'email_verified = 0 AND phone_verified = 0',
        );
        if ( isset( $verified[ $filters['verification'] ] ) ) {
            $where[] = $verified[ $filters['verification'] ];
        }

        return array( implode( ' AND ', $where ), $values );
    }

    public function get_columns() {
        return array(
            'cb'          => '<input type="checkbox" />',
            'name'        => __( 'Name', 'authyo-chatlead' ),
            'lead_status' => __( 'Status', 'authyo-chatlead' ),
            'email'       => __( 'Email', 'authyo-chatlead' ),
            'phone'       => __( 'Phone', 'authyo-chatlead' ),
            'message'     => __( 'Message', 'authyo-chatlead' ),
            'date'        => __( 'Date', 'authyo-chatlead' ),
        );
    }

    public function get_sortable_columns() {
        return array(
            'name'        => array( 'name', false ),
            'email'       => array( 'email', false ),
            'lead_status' => array( 'lead_status', false ),
            'date'        => array( 'created_at', true ),
        );
    }

    public function get_bulk_actions() {
        return array(
            'mark_read'      => __( 'Mark as Read', 'authyo-chatlead' ),
            'mark_connected' => __( 'Mark as Connected', 'authyo-chatlead' ),
            'mark_new'       => __( 'Mark as New', 'authyo-chatlead' ),
            'delete'         => __( 'Delete', 'authyo-chatlead' ),
        );
    }

    public function no_items() {
        if ( self::get_filters() ) {
            esc_html_e( 'No leads match your search.', 'authyo-chatlead' );
        } else {
            esc_html_e( 'No leads yet. A lead appears here when a visitor completes the form in the chat.', 'authyo-chatlead' );
        }
    }

    public function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="lead_ids[]" value="%d" aria-label="%s" />',
            (int) $item['id'],
            /* translators: %s: name of the lead */
            esc_attr( sprintf( __( 'Select %s', 'authyo-chatlead' ), $this->get_title( $item ) ) )
        );
    }

    /**
     * Something to click on, also for a lead without a name.
     */
    private function get_title( $item ) {
        foreach ( array( 'name', 'email', 'phone' ) as $key ) {
            if ( '' !== trim( (string) $item[ $key ] ) ) {
                return $item[ $key ];
            }
        }
        /* translators: %d: number of the lead */
        return sprintf( __( 'Lead %d', 'authyo-chatlead' ), $item['id'] );
    }

    public function column_name( $item ) {
        $url     = self::view_url( $item['id'], self::get_args() );
        $actions = array( 'view' => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'View', 'authyo-chatlead' ) ) );
        if ( 'connected' !== self::get_status( $item ) ) {
            $actions['connected'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url( self::status_url( $item['id'], 'connected', self::get_args() ) ),
                esc_html__( 'Mark as Connected', 'authyo-chatlead' )
            );
        }
        $actions['delete'] = self::delete_link( $item['id'], self::get_args() );

        return sprintf( '<a class="row-title" href="%s">%s</a>', esc_url( $url ), esc_html( $this->get_title( $item ) ) )
            . $this->row_actions( $actions, true );
    }

    public function column_lead_status( $item ) {
        return self::status_badge( $item );
    }

    public function column_email( $item ) {
        return '' === (string) $item['email'] ? '&ndash;' : esc_html( $item['email'] ) . '<br>' . self::verified_badge( $item['email_verified'] );
    }

    public function column_phone( $item ) {
        return '' === (string) $item['phone'] ? '&ndash;' : esc_html( trim( $item['country_code'] . ' ' . $item['phone'] ) ) . '<br>' . self::verified_badge( $item['phone_verified'] );
    }

    public function column_message( $item ) {
        return esc_html( wp_trim_words( $item['message'], 12 ) );
    }

    public function column_date( $item ) {
        return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created_at'] ) );
    }

    public function prepare_items() {
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'authyo_chatlead_leads' );

        $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );

        list( $where, $values ) = self::get_where( self::get_filters() );

        $args     = self::get_args();
        $orderby  = $args['orderby'] ?? 'created_at';
        $order    = 'asc' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
        $per_page = min( 500, $this->get_items_per_page( 'authyo_leads_per_page', 20 ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where, $orderby and $order are made of fixed parts; all values go through prepare().
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $values ) );
        // The last page can be gone after deleting leads
        $_REQUEST['paged'] = max( 1, min( $args['paged'] ?? 1, (int) ceil( $total / $per_page ) ) );
        $this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per_page ) );

        array_push( $values, $per_page, ( $this->get_pagenum() - 1 ) * $per_page );
        $this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d", $values ), ARRAY_A );
        // phpcs:enable
    }

    /**
     * Search and filters. A form of its own, so searching can never run a bulk action.
     */
    public function render_filters() {
        $filters = self::get_filters();
        $value   = $filters + array_fill_keys( self::FILTERS, '' );
        $export  = wp_nonce_url( add_query_arg( array( 'action' => 'authyo_chatlead_export_leads' ) + array_map( 'rawurlencode', $filters ), admin_url( 'admin-post.php' ) ), 'authyo_chatlead_export_leads', 'authyo_export_nonce' );
        ?>
        <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="authyo-filters">
            <input type="hidden" name="page" value="<?php echo esc_attr( Authyo_Admin_Pages::SLUG . '-leads-chats' ); ?>">
            <p>
                <label for="authyo-lead-search"><?php esc_html_e( 'Search', 'authyo-chatlead' ); ?></label>
                <input type="search" id="authyo-lead-search" name="s" value="<?php echo esc_attr( $value['s'] ); ?>">
            </p>
            <p>
                <label for="authyo-lead-status"><?php esc_html_e( 'Status', 'authyo-chatlead' ); ?></label>
                <select id="authyo-lead-status" name="lead_status">
                    <option value=""><?php esc_html_e( 'All', 'authyo-chatlead' ); ?></option>
                    <?php foreach ( self::get_statuses() as $key => $status ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value['lead_status'], $key ); ?>><?php echo esc_html( $status['label'] ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="authyo-lead-verification"><?php esc_html_e( 'Verification', 'authyo-chatlead' ); ?></label>
                <select id="authyo-lead-verification" name="verification">
                    <option value=""><?php esc_html_e( 'All', 'authyo-chatlead' ); ?></option>
                    <option value="email_verified" <?php selected( $value['verification'], 'email_verified' ); ?>><?php esc_html_e( 'Email verified', 'authyo-chatlead' ); ?></option>
                    <option value="phone_verified" <?php selected( $value['verification'], 'phone_verified' ); ?>><?php esc_html_e( 'Phone verified', 'authyo-chatlead' ); ?></option>
                    <option value="both_verified" <?php selected( $value['verification'], 'both_verified' ); ?>><?php esc_html_e( 'Both verified', 'authyo-chatlead' ); ?></option>
                    <option value="not_verified" <?php selected( $value['verification'], 'not_verified' ); ?>><?php esc_html_e( 'Not verified', 'authyo-chatlead' ); ?></option>
                </select>
            </p>
            <p>
                <label for="authyo-lead-from"><?php esc_html_e( 'From', 'authyo-chatlead' ); ?></label>
                <input type="date" id="authyo-lead-from" name="date_from" value="<?php echo esc_attr( $value['date_from'] ); ?>">
            </p>
            <p>
                <label for="authyo-lead-to"><?php esc_html_e( 'To', 'authyo-chatlead' ); ?></label>
                <input type="date" id="authyo-lead-to" name="date_to" value="<?php echo esc_attr( $value['date_to'] ); ?>">
            </p>
            <p>
                <button type="submit" class="button"><?php esc_html_e( 'Search', 'authyo-chatlead' ); ?></button>
                <?php if ( $filters ) : ?>
                    <a class="button" href="<?php echo esc_url( Authyo_Admin_Pages::url( 'leads-chats' ) ); ?>"><?php esc_html_e( 'Reset', 'authyo-chatlead' ); ?></a>
                <?php endif; ?>
                <?php if ( $this->items ) : ?>
                    <a class="button" href="<?php echo esc_url( $export ); ?>"><?php echo $filters ? esc_html__( 'Download these leads (CSV)', 'authyo-chatlead' ) : esc_html__( 'Download all leads (CSV)', 'authyo-chatlead' ); ?></a>
                    <?php if ( $filters ) : ?>
                        <a class="button button-link-delete" href="<?php echo esc_url( Authyo_Admin_Pages::url( 'leads-chats', array( 'action' => 'delete' ) + self::get_args() ) ); ?>"><?php esc_html_e( 'Delete these leads', 'authyo-chatlead' ); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </p>
        </form>
        <?php
    }
}
