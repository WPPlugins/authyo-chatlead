<?php
/**
 * GDPR Privacy Support for Authyo ChatLead.
 *
 * Registers personal data exporters and erasers with WordPress privacy tools.
 *
 * @since      1.0.6
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_ChatLead_Privacy {

    /**
     * Initialize privacy hooks.
     */
    public function init() {
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
        add_action( 'admin_init', array( $this, 'suggest_policy_text' ) );
    }

    /**
     * Suggest a text for the site's privacy policy (Settings > Privacy > Policy Guide).
     * It only names what is turned on at this site.
     */
    public function suggest_policy_text() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        $mode = get_option( 'authyo_ai_chat_mode', 'unified' );
        $days = (int) get_option( 'authyo_ai_prune_days', 0 );
        $text = array( __( 'When you use the chat on this site, your browser keeps the chat so that it is still there on the next page. It also keeps a random number for one hour, which protects the chat against automatic misuse.', 'authyo-chatlead' ) );

        if ( 'ai_only' !== $mode ) {
            $text[] = __( 'If you send your contact details in the chat, we save your answers (for example your name, email address, phone number and message) to reply to your request.', 'authyo-chatlead' );
            $lead_days = (int) get_option( 'authyo_chatlead_prune_leads_days', 0 );
            if ( $lead_days > 0 ) {
                /* translators: %d: number of days */
                $text[] = sprintf( _n( 'We delete these details after %d day.', 'We delete these details after %d days.', $lead_days, 'authyo-chatlead' ), $lead_days );
            }
            if ( Authyo_AI_Utils::has_otp_keys() ) {
                $text[] = __( 'To check your email address or phone number, we send it to Authyo (authyo.io), which sends you a code.', 'authyo-chatlead' );
            }
            if ( get_option( 'authyo_ai_webhook_url' ) ) {
                $text[] = __( 'We also pass these details on to this service: [name the service that receives your leads].', 'authyo-chatlead' );
            }
        }
        if ( 'lead_only' !== $mode ) {
            $providers = Authyo_AI_Utils::get_providers();
            $provider  = get_option( 'authyo_ai_provider', 'openai' );
            /* translators: %s: name of the AI provider, for example OpenAI */
            $text[] = sprintf( __( 'Your questions in the chat are answered by an AI. For this, your messages are sent to %s. Please do not enter sensitive information.', 'authyo-chatlead' ), isset( $providers[ $provider ]['name'] ) ? $providers[ $provider ]['name'] : $provider );
        }
        $text[] = __( 'We save the chat together with the page you were on and a shortened IP address.', 'authyo-chatlead' );
        $text[] = $days > 0
            /* translators: %d: number of days */
            ? sprintf( _n( 'Chats and questions without an answer are deleted after %d day.', 'Chats and questions without an answer are deleted after %d days.', $days, 'authyo-chatlead' ), $days )
            : __( 'Chats are kept until we delete them.', 'authyo-chatlead' );
        wp_add_privacy_policy_content( 'Authyo ChatLead', wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', $text ) ) . '</p>' ) );
    }

    /**
     * Register the personal data exporter.
     *
     * @param array $exporters Registered exporters.
     * @return array
     */
    public function register_exporter( $exporters ) {
        $exporters['authyo-chatlead-leads'] = array(
            'exporter_friendly_name' => __( 'Authyo ChatLead Leads', 'authyo-chatlead' ),
            'callback'               => array( $this, 'export_leads' ),
        );
        $exporters['authyo-chatlead-conversations'] = array(
            'exporter_friendly_name' => __( 'Authyo ChatLead Conversations', 'authyo-chatlead' ),
            'callback'               => array( $this, 'export_conversations' ),
        );
        return $exporters;
    }

    /**
     * Register the personal data eraser.
     *
     * @param array $erasers Registered erasers.
     * @return array
     */
    public function register_eraser( $erasers ) {
        $erasers['authyo-chatlead-leads'] = array(
            'eraser_friendly_name' => __( 'Authyo ChatLead Leads', 'authyo-chatlead' ),
            'callback'             => array( $this, 'erase_leads' ),
        );
        $erasers['authyo-chatlead-conversations'] = array(
            'eraser_friendly_name' => __( 'Authyo ChatLead Conversations', 'authyo-chatlead' ),
            'callback'             => array( $this, 'erase_conversations' ),
        );
        return $erasers;
    }

    /**
     * Export leads data for a given email address.
     *
     * @param string $email_address The email to export data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function export_leads( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        $per_page = 50;
        $offset = ( $page - 1 ) * $per_page;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed parts only, all values go through prepare()
        $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id LIMIT %d OFFSET %d", $email_address, $per_page, $offset ), ARRAY_A );

        $export_items = array();
        foreach ( $leads as $lead ) {
            $data = array(
                array( 'name' => __( 'Name', 'authyo-chatlead' ), 'value' => $lead['name'] ),
                array( 'name' => __( 'Email', 'authyo-chatlead' ), 'value' => $lead['email'] ),
                array( 'name' => __( 'Phone', 'authyo-chatlead' ), 'value' => trim( $lead['country_code'] . ' ' . $lead['phone'] ) ),
                array( 'name' => __( 'Country', 'authyo-chatlead' ), 'value' => $lead['country_name'] ),
                array( 'name' => __( 'Message', 'authyo-chatlead' ), 'value' => $lead['message'] ),
                array( 'name' => __( 'Date', 'authyo-chatlead' ), 'value' => $lead['created_at'] ),
            );
            foreach ( Authyo_AI_Utils::get_extra_answers( $lead['meta_json'] ) as $answer ) {
                $data[] = array( 'name' => $answer[0], 'value' => $answer[1] );
            }

            $export_items[] = array(
                'group_id'          => 'authyo-chatlead-leads',
                'group_label'       => __( 'Chat Lead Submissions', 'authyo-chatlead' ),
                'group_description' => __( 'Lead data captured via the Authyo ChatLead plugin.', 'authyo-chatlead' ),
                'item_id'           => 'lead-' . $lead['id'],
                'data'              => $data,
            );
        }

        return array(
            'data' => $export_items,
            'done' => count( $leads ) < $per_page,
        );
    }

    /**
     * Whether a text contains exactly this address: bob@x.com is not part of jimbob@x.com.
     *
     * @param string $text          Text of a visitor.
     * @param string $email_address Address to find.
     * @return bool
     */
    private static function contains_email( $text, $email_address ) {
        return (bool) preg_match( '/(?<![a-z0-9._%+\'-])' . preg_quote( $email_address, '/' ) . '(?![a-z0-9-]|\.[a-z0-9])/i', $text );
    }

    /**
     * Find the chats of a person: chats in which the visitor wrote this address,
     * and chats that belong to a lead with this address.
     *
     * @param string $email_address The email to find.
     * @return array[] Database rows.
     */
    private function find_conversations( $email_address ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_ai_conversations';
        $leads = $wpdb->prefix . 'authyo_chatlead_leads';
        if ( '' === trim( $email_address ) ) {
            return array();
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from trusted $wpdb->prefix.
        if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
            return array();
        }
        $sessions = $wpdb->get_col( $wpdb->prepare( "SELECT session_id FROM {$leads} WHERE email = %s AND session_id <> ''", $email_address ) );
        $rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE messages LIKE %s ORDER BY id", '%' . $wpdb->esc_like( $email_address ) . '%' ), ARRAY_A );
        $found    = array();
        foreach ( $sessions as $session ) {
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE session_id = %s", $session ), ARRAY_A );
            if ( $row ) {
                $found[ $row['id'] ] = $row;
            }
        }
        // phpcs:enable

        foreach ( $rows as $row ) {
            foreach ( (array) json_decode( $row['messages'], true ) as $message ) {
                // Not the answers of the chat: they can contain the address of the site itself
                if ( isset( $message['role'], $message['content'] ) && 'user' === $message['role'] && self::contains_email( $message['content'], $email_address ) ) {
                    $found[ $row['id'] ] = $row;
                    break;
                }
            }
        }
        return array_values( $found );
    }

    /**
     * Find questions to the AI with this address that are kept outside the chats:
     * the list of unanswered questions, and the answers saved to be used again.
     *
     * @param string $email_address The email to find.
     * @return array[] List of table, id, question and answer.
     */
    private function find_questions( $email_address ) {
        global $wpdb;
        $found = array();
        if ( '' === trim( $email_address ) ) {
            return $found;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from trusted $wpdb->prefix.
        foreach ( array( 'authyo_ai_fallback_questions', 'authyo_ai_response_cache' ) as $name ) {
            $table = $wpdb->prefix . $name;
            if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                continue;
            }
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE question LIKE %s", '%' . $wpdb->esc_like( $email_address ) . '%' ), ARRAY_A );
            foreach ( $rows as $row ) {
                if ( self::contains_email( $row['question'], $email_address ) ) {
                    $found[] = array(
                        'table'    => $table,
                        'id'       => $row['id'],
                        'question' => $row['question'],
                        'answer'   => isset( $row['response'] ) ? $row['response'] : '',
                    );
                }
            }
        }
        // phpcs:enable
        return $found;
    }

    /**
     * Export conversation data for a given email address.
     *
     * @param string $email_address The email to export data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function export_conversations( $email_address, $page = 1 ) {
        $per_page     = 50;
        $found        = $this->find_conversations( $email_address );
        $export_items = array();
        foreach ( array_slice( $found, ( $page - 1 ) * $per_page, $per_page ) as $convo ) {
            $text = array();
            foreach ( (array) json_decode( $convo['messages'], true ) as $message ) {
                if ( isset( $message['role'], $message['content'] ) ) {
                    $text[] = ( 'user' === $message['role'] ? __( 'Visitor', 'authyo-chatlead' ) : __( 'Chat', 'authyo-chatlead' ) ) . ': ' . $message['content'];
                }
            }
            $export_items[] = array(
                'group_id'          => 'authyo-chatlead-conversations',
                'group_label'       => __( 'Chat Conversations', 'authyo-chatlead' ),
                'group_description' => __( 'Chats saved by the Authyo ChatLead plugin.', 'authyo-chatlead' ),
                'item_id'           => 'convo-' . $convo['id'],
                'data'              => array(
                    array( 'name' => __( 'Messages', 'authyo-chatlead' ), 'value' => implode( "\n", $text ) ),
                    array( 'name' => __( 'IP address', 'authyo-chatlead' ), 'value' => $convo['visitor_ip'] ),
                    array( 'name' => __( 'Page', 'authyo-chatlead' ), 'value' => $convo['visitor_page'] ),
                    array( 'name' => __( 'Date', 'authyo-chatlead' ), 'value' => $convo['created_at'] ),
                ),
            );
        }

        foreach ( 1 === (int) $page ? $this->find_questions( $email_address ) : array() as $i => $item ) {
            $export_items[] = array(
                'group_id'          => 'authyo-chatlead-questions',
                'group_label'       => __( 'Questions to the AI', 'authyo-chatlead' ),
                'group_description' => __( 'Questions kept by the Authyo ChatLead plugin apart from the chats.', 'authyo-chatlead' ),
                'item_id'           => 'question-' . $i,
                'data'              => array(
                    array( 'name' => __( 'Question', 'authyo-chatlead' ), 'value' => $item['question'] ),
                    array( 'name' => __( 'Answer', 'authyo-chatlead' ), 'value' => $item['answer'] ),
                ),
            );
        }

        return array(
            'data' => $export_items,
            'done' => count( $found ) <= $page * $per_page,
        );
    }

    /**
     * Erase leads data for a given email address.
     *
     * @param string $email_address The email to erase data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function erase_leads( $email_address, $page = 1 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';

        // The chats first: without the lead they can no longer be found
        $chats = $this->erase_conversations( $email_address );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $deleted = $wpdb->delete( $table, array( 'email' => $email_address ), array( '%s' ) );

        return array(
            'items_removed'  => (int) $deleted + $chats['items_removed'],
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }

    /**
     * Erase conversation data for a given email address.
     *
     * @param string $email_address The email to erase data for.
     * @param int    $page          Page number.
     * @return array
     */
    public function erase_conversations( $email_address, $page = 1 ) {
        global $wpdb;
        $removed = 0;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables of the plugin
        foreach ( $this->find_conversations( $email_address ) as $convo ) {
            $removed += (int) $wpdb->delete( $wpdb->prefix . 'authyo_ai_conversations', array( 'id' => $convo['id'] ), array( '%d' ) );
        }
        foreach ( $this->find_questions( $email_address ) as $item ) {
            $removed += (int) $wpdb->delete( $item['table'], array( 'id' => $item['id'] ), array( '%d' ) );
        }
        // phpcs:enable

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }
}
