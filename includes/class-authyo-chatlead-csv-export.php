<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CSV Export for Leads.
 *
 * Streams all (or a filtered subset of) leads from the database directly to
 * the browser as a downloadable CSV file.  Both public methods verify the
 * current user's capability and a nonce before any data is emitted.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */
class Authyo_ChatLead_CSV_Export {

    /**
     * The leads table name (without prefix — prefix added at runtime).
     */
    const TABLE_SUFFIX = 'authyo_chatlead_leads';

    /**
     * CSV column headers, in order.
     *
     * @var string[]
     */
    private $columns = array(
        'ID',
        'Name',
        'Email',
        'Email Verified',
        'Country',
        'Phone',
        'Phone Verified',
        'Message',
        'Additional Data',
        'Date',
    );

    /**
     * Returns the fully-qualified leads table name.
     *
     * @return string
     */
    private function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Verify the request is authorised.
     *
     * Checks both capability and the nonce that must be passed as
     * `authyo_export_nonce` in the request (GET or POST).
     *
     * @return void  Calls wp_die() on failure.
     */
    private function verify_request() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to export leads.', 'authyo-chatlead' ) );
        }

        $nonce = isset( $_REQUEST['authyo_export_nonce'] )
            ? sanitize_text_field( wp_unslash( $_REQUEST['authyo_export_nonce'] ) )
            : '';

        if ( ! wp_verify_nonce( $nonce, 'authyo_chatlead_export_leads' ) ) {
            wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'authyo-chatlead' ) );
        }
    }

    /**
     * Send HTTP headers that instruct the browser to download a CSV file.
     *
     * @return void
     */
    private function send_headers() {
        $filename = 'authyo-leads-' . gmdate( 'Y-m-d' ) . '.csv';

        // Prevent any output buffering from interfering.
        if ( ob_get_level() ) {
            ob_end_clean();
        }

        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
    }

    /**
     * Map a single database row to a CSV row array.
     *
     * @param object $row stdClass row from $wpdb->get_results().
     * @return array Ordered values matching $this->columns.
     */
    private function row_to_csv( $row ) {
        return array(
            isset( $row->id )             ? (int) $row->id                                      : '',
            isset( $row->name )           ? $row->name                                           : '',
            isset( $row->email )          ? $row->email                                          : '',
            isset( $row->email_verified ) ? ( $row->email_verified ? 'Yes' : 'No' )             : 'No',
            isset( $row->country_name )   ? $row->country_name . ' ' . ( $row->country_code ?? '' ) : '',
            isset( $row->phone )          ? $row->phone                                          : '',
            isset( $row->phone_verified ) ? ( $row->phone_verified ? 'Yes' : 'No' )             : 'No',
            isset( $row->message )        ? $row->message                                        : '',
            isset( $row->meta_json )      ? $row->meta_json                                      : '',
            isset( $row->created_at )     ? $row->created_at                                     : '',
        );
    }

    /**
     * Write all leads to a CSV stream.
     *
     * Verifies capability + nonce, then streams every row from the leads table
     * as a CSV download. Calls exit after output is complete.
     *
     * @return void  Never returns; calls exit.
     */
    public function export() {
        $this->verify_request();

        global $wpdb;
        $table_name = $this->get_table_name();

        $this->send_headers();

        $output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( false === $output ) {
            wp_die( esc_html__( 'Could not open output stream for CSV export.', 'authyo-chatlead' ) );
        }

        // UTF-8 BOM so Excel opens the file with the correct encoding.
        fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        fputcsv( $output, $this->columns );

        // Chunked processing to avoid memory exhaustion on large tables
        $offset = 0;
        $batch_size = 1000;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
            $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_name} ORDER BY id DESC LIMIT %d OFFSET %d", $batch_size, $offset ) );
            $offset += $batch_size;

            if ( ! empty( $leads ) ) {
                foreach ( $leads as $row ) {
                    fputcsv( $output, $this->row_to_csv( $row ) );
                }
            }
        } while ( ! empty( $leads ) );

        fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    /**
     * Write a filtered subset of leads to a CSV stream.
     *
     * Accepts an associative array of filter arguments. All string inputs are
     * sanitized before use in queries.
     *
     * @param array $args {
     *     Optional filter parameters.
     *
     *     @type string $date_from     ISO date string "YYYY-MM-DD" — include leads from this date.
     *     @type string $date_to       ISO date string "YYYY-MM-DD" — include leads up to this date.
     *     @type bool   $verified_only If true, only export leads where email_verified = 1.
     *     @type string $search        Search term matched against name, email, or phone.
     * }
     * @return void  Never returns; calls exit.
     */
    public function export_filtered( $args = array() ) {
        $this->verify_request();

        global $wpdb;
        $table_name = $this->get_table_name();

        // Sanitize all filter inputs.
        $date_from     = isset( $args['date_from'] )     ? sanitize_text_field( $args['date_from'] )     : '';
        $date_to       = isset( $args['date_to'] )       ? sanitize_text_field( $args['date_to'] )       : '';
        $verified_only = isset( $args['verified_only'] ) ? (bool) $args['verified_only']                 : false;
        $search        = isset( $args['search'] )        ? sanitize_text_field( $args['search'] )        : '';

        $where_clauses = array( '1=1' );
        $query_args    = array();

        if ( ! empty( $date_from ) ) {
            $where_clauses[] = 'created_at >= %s';
            $query_args[]    = $date_from . ' 00:00:00';
        }

        if ( ! empty( $date_to ) ) {
            $where_clauses[] = 'created_at <= %s';
            $query_args[]    = $date_to . ' 23:59:59';
        }

        if ( $verified_only ) {
            $where_clauses[] = 'email_verified = 1';
        }

        if ( ! empty( $search ) ) {
            $like            = '%' . $wpdb->esc_like( $search ) . '%';
            $where_clauses[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s)';
            $query_args[]    = $like;
            $query_args[]    = $like;
            $query_args[]    = $like;
        }

        $where_sql = implode( ' AND ', $where_clauses );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name from trusted $wpdb->prefix; WHERE clause built from whitelisted placeholders
        $sql = "SELECT * FROM {$table_name} WHERE {$where_sql} ORDER BY id DESC";

        if ( ! empty( $query_args ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic SQL built from whitelisted placeholders
            $sql = $wpdb->prepare( $sql, $query_args );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $leads = $wpdb->get_results( $sql );

        $this->send_headers();

        $output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( false === $output ) {
            wp_die( esc_html__( 'Could not open output stream for CSV export.', 'authyo-chatlead' ) );
        }

        // UTF-8 BOM for Excel compatibility.
        fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        fputcsv( $output, $this->columns );

        if ( ! empty( $leads ) ) {
            foreach ( $leads as $row ) {
                fputcsv( $output, $this->row_to_csv( $row ) );
            }
        }

        fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }
}
