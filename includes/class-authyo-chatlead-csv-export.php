<?php
/**
 * Download of leads as a CSV file.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_ChatLead_CSV_Export {

    /**
     * Send the leads that match the filters in the address, then stop.
     */
    public function export() {
        if ( ! current_user_can( Authyo_ChatLead_Access::CAP ) ) {
            wp_die( esc_html__( 'You do not have permission to export leads.', 'authyo-chatlead' ), '', array( 'response' => 403 ) );
        }
        $nonce = isset( $_REQUEST['authyo_export_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['authyo_export_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'authyo_chatlead_export_leads' ) ) {
            wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'authyo-chatlead' ), '', array( 'response' => 403 ) );
        }

        while ( ob_get_level() && ob_end_clean() ) {
            continue;
        }
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="authyo-leads-' . current_time( 'Y-m-d' ) . '.csv"' );

        require_once plugin_dir_path( __DIR__ ) . 'admin/class-authyo-chatlead-leads-list.php';
        $this->write( Authyo_ChatLead_Leads_List::get_filters() );
        exit;
    }

    /**
     * Print all matching leads, newest first, in small groups to save memory.
     *
     * @param array $filters See Authyo_ChatLead_Leads_List::get_filters().
     */
    public function write( $filters ) {
        global $wpdb;
        $table                  = esc_sql( $wpdb->prefix . 'authyo_chatlead_leads' );
        list( $where, $values ) = Authyo_ChatLead_Leads_List::get_where( $filters );

        echo "\xEF\xBB\xBF"; // So that Excel reads special letters correctly
        $this->write_line( array(
            __( 'ID', 'authyo-chatlead' ),
            __( 'Date', 'authyo-chatlead' ),
            __( 'Status', 'authyo-chatlead' ),
            __( 'Name', 'authyo-chatlead' ),
            __( 'Email', 'authyo-chatlead' ),
            __( 'Email verified', 'authyo-chatlead' ),
            __( 'Phone', 'authyo-chatlead' ),
            __( 'Phone verified', 'authyo-chatlead' ),
            __( 'Country', 'authyo-chatlead' ),
            __( 'Message', 'authyo-chatlead' ),
            __( 'More answers', 'authyo-chatlead' ),
        ) );

        $last_id = PHP_INT_MAX;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is made of fixed parts; all values go through prepare().
            $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT 500", array_merge( $values, array( $last_id ) ) ), ARRAY_A );
            foreach ( $leads as $lead ) {
                $this->write_line( $this->get_cells( $lead ) );
                $last_id = (int) $lead['id'];
            }
        } while ( count( $leads ) === 500 );
    }

    /**
     * The cells of one lead.
     *
     * @param array $lead Database row.
     * @return array
     */
    private function get_cells( $lead ) {
        $yes    = __( 'Yes', 'authyo-chatlead' );
        $no     = __( 'No', 'authyo-chatlead' );
        $status = Authyo_ChatLead_Leads_List::get_statuses()[ Authyo_ChatLead_Leads_List::get_status( $lead ) ];
        $more   = array();
        foreach ( Authyo_AI_Utils::get_extra_answers( $lead['meta_json'] ) as $answer ) {
            $more[] = $answer[0] . ': ' . $answer[1];
        }
        return array(
            $lead['id'],
            $lead['created_at'],
            $status['label'],
            $lead['name'],
            $lead['email'],
            $lead['email_verified'] ? $yes : $no,
            '' === (string) $lead['phone'] ? '' : trim( $lead['country_code'] . ' ' . $lead['phone'] ),
            $lead['phone_verified'] ? $yes : $no,
            $lead['country_name'],
            $lead['message'],
            implode( "\n", $more ),
        );
    }

    /**
     * Print one line of the file.
     *
     * @param array $cells Values.
     */
    private function write_line( $cells ) {
        $line = array();
        foreach ( $cells as $cell ) {
            $line[] = '"' . str_replace( '"', '""', self::safe_cell( (string) $cell ) ) . '"';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML.
        echo implode( ',', $line ) . "\r\n";
    }

    /**
     * Spreadsheet programs run cells that start with = + - @ as formulas.
     * A leading ' makes them text. Plain phone numbers are left as they are.
     *
     * @param string $cell Value.
     * @return string
     */
    public static function safe_cell( $cell ) {
        if ( preg_match( '/^\+[0-9][0-9 ]*$/D', $cell ) ) {
            return $cell;
        }
        // The second part: the same signs in full width, as typed in East Asia
        $risky = preg_match( '/^[\t\r\n]|^\s*[=+\-@]/', $cell ) || preg_match( '/^\s*[\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $cell );
        return $risky ? "'" . $cell : $cell;
    }
}
