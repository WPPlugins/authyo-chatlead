<?php
/**
 * REST API Controller for AI Chatbot.
 *
 * Handles chat messages (public) and knowledge base management (admin).
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Rest_Controller {

    private $namespace = 'authyo-chatlead/v1/ai';

    /**
     * Register all REST routes.
     */
    public function register_routes() {
        // Admin: Test AI connection
        register_rest_route( $this->namespace, '/test-connection', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'test_connection' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Public: Send a chat message
        register_rest_route( $this->namespace, '/chat', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_chat' ),
            'permission_callback' => '__return_true',
        ) );

        // Admin: Knowledge base sources
        register_rest_route( $this->namespace, '/knowledge-base', array(
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_sources' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
        ) );

        // Admin: Add text content
        register_rest_route( $this->namespace, '/knowledge-base/text', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'add_text' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: Add URL content
        register_rest_route( $this->namespace, '/knowledge-base/url', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'add_url' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: View chunks for a source
        register_rest_route( $this->namespace, '/knowledge-base/(?P<source_id>[a-f0-9-]+)/chunks', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_chunks' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: Delete a source
        register_rest_route( $this->namespace, '/knowledge-base/(?P<source_id>[a-f0-9-]+)', array(
            'methods'             => 'DELETE',
            'callback'            => array( $this, 'delete_source' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: Clear all KB data
        register_rest_route( $this->namespace, '/knowledge-base/clear', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'clear_kb' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Public: Rate a conversation
        register_rest_route( $this->namespace, '/rate', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rate_conversation' ),
            'permission_callback' => '__return_true',
        ) );

        // Public: Save conversation log
        register_rest_route( $this->namespace, '/log', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'log_conversation' ),
            'permission_callback' => '__return_true',
        ) );


        // Admin: Get conversation logs
        register_rest_route( $this->namespace, '/conversations', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_conversations' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: Single conversation detail + delete
        register_rest_route( $this->namespace, '/conversations/(?P<id>\d+)', array(
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_conversation_detail' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
            array(
                'methods'             => 'DELETE',
                'callback'            => array( $this, 'delete_conversation' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
        ) );

        // Admin: Delete a question from the list of unanswered ones
        register_rest_route( $this->namespace, '/fallback-gaps/(?P<id>\d+)', array(
            'methods'             => 'DELETE',
            'callback'            => array( $this, 'delete_fallback_gap' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: Parameters CRUD
        register_rest_route( $this->namespace, '/parameters', array(
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'get_parameters' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'add_parameter' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
        ) );

        register_rest_route( $this->namespace, '/parameters/(?P<id>\d+)', array(
            array(
                'methods'             => 'PUT',
                'callback'            => array( $this, 'update_parameter' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
            array(
                'methods'             => 'DELETE',
                'callback'            => array( $this, 'delete_parameter' ),
                'permission_callback' => array( $this, 'check_admin' ),
            ),
        ) );
    }

    /**
     * Admin permission check with nonce verification.
     *
     * @param WP_REST_Request $request The request object.
     * @return bool|WP_Error
     */
    public function check_admin( $request ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $nonce = $request->get_header( 'X-WP-Nonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error( 'rest_forbidden', __( 'Nonce verification failed.', 'authyo-chatlead' ), array( 'status' => 403 ) );
        }

        return true;
    }

    /**
     * Test the AI provider connection.
     *
     * @return WP_REST_Response
     */
    public function test_connection( $request ) {
        $text = function ( $name, $default = '' ) use ( $request ) {
            $value = $request->get_param( $name );
            return is_string( $value ) ? trim( sanitize_text_field( $value ) ) : $default;
        };
        $result = Authyo_AI_Utils::test_provider(
            $text( 'provider', get_option( 'authyo_ai_provider', 'openai' ) ),
            $text( 'api_key' ),
            $text( 'model', get_option( 'authyo_ai_model', '' ) )
        );
        return rest_ensure_response( array(
            'success' => $result === true,
            'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'It works. The AI answered.', 'authyo-chatlead' ),
        ) );
    }

    /**
     * Handle a public chat message.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_chat( $request ) {
        if ( Authyo_AI_Chatbot::get_chat_mode() === 'lead_only' ) {
            return Authyo_ChatLead_Rest_Controller::not_available_error();
        }

        $rate_check = Authyo_ChatLead_Guard::check( 'ai_chat', $request );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $message = $request->get_param( 'message' );
        $message = is_string( $message ) ? sanitize_textarea_field( $message ) : '';

        if ( $message === '' ) {
            return new WP_Error( 'empty_message', __( 'Message cannot be empty.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Prevent token abuse: limit message length
        if ( mb_strlen( $message ) > 2000 ) {
            return new WP_Error( 'message_too_long', __( 'Message exceeds 2000 character limit.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        $clean_history = Authyo_AI_Utils::clean_history( $request->get_param( 'history' ) );

        // Get the AI provider
        $provider = $this->get_provider();
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( array(
                'success'     => true,
                'reply'       => __( 'AI chatbot is not configured. Please contact the site administrator.', 'authyo-chatlead' ),
                'is_fallback' => false,
                'is_error'    => true,
            ) );
        }

        // Get the chat handler
        $kb      = new Authyo_AI_Knowledge_Base();
        $handler = new Authyo_AI_Chat_Handler( $provider, $kb );

        // Process the message
        $result = $handler->handle_message( $message, $clean_history );

        // If the AI API itself errored (not a "can't find answer" fallback),
        // return the error message WITHOUT triggering lead capture fallback
        if ( ! empty( $result['error'] ) ) {
            $error_response = array(
                'success'     => true,
                'reply'       => $result['reply'],
                'is_fallback' => false,
                'is_error'    => true,
            );

            // Include debug info only for admin users
            if ( ! empty( $result['error_debug'] ) && current_user_can( 'manage_options' ) ) {
                $error_response['error_debug'] = $result['error_debug'];
            }

            return rest_ensure_response( $error_response );
        }

        // Build response
        $response_data = array(
            'success'     => true,
            'reply'       => $result['is_fallback'] ? $handler->clean_reply( $result['reply'] ) : $result['reply'],
            'is_fallback' => $result['is_fallback'],
        );

        // If fallback (AI couldn't answer from KB), include configured behavior
        if ( $result['is_fallback'] ) {
            $response_data['fallback_action']  = $handler->get_fallback_action();
            $response_data['fallback_message'] = $handler->get_fallback_message();
        }

        return rest_ensure_response( $response_data );
    }

    /**
     * Get knowledge base sources and stats.
     *
     * @return WP_REST_Response
     */
    public function get_sources() {
        return rest_ensure_response( array(
            'success' => true,
            'sources' => ( new Authyo_AI_Knowledge_Base() )->get_sources(),
        ) );
    }

    /**
     * Get the text of a source, whole and in the pieces the AI gets.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_chunks( $request ) {
        $source_id = sanitize_text_field( $request->get_param( 'source_id' ) );

        $kb     = new Authyo_AI_Knowledge_Base();
        $chunks = $kb->get_chunks_by_source( $source_id );

        return rest_ensure_response( array(
            'success' => true,
            'chunks'  => $chunks,
            'text'    => $kb->get_text( $source_id ),
        ) );
    }

    /**
     * Add text content to knowledge base.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function add_text( $request ) {
        $title   = Authyo_AI_Utils::clean_text( $request->get_param( 'title' ) );
        $content = Authyo_AI_Utils::clean_lines( $request->get_param( 'content' ) );

        if ( empty( $title ) ) {
            $title = __( 'Text Content', 'authyo-chatlead' );
        }

        $kb     = new Authyo_AI_Knowledge_Base();
        $edited = sanitize_text_field( $request->get_param( 'source_id' ) );
        $result = $kb->add_text( $title, $content, $edited );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response( array(
            'success'      => true,
            'chunks_added' => $result,
            'message'      => $edited ? __( 'The text was saved.', 'authyo-chatlead' ) : __( 'The text was added.', 'authyo-chatlead' ),
        ) );
    }

    /**
     * Add URL content to knowledge base.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function add_url( $request ) {
        $url = esc_url_raw( $request->get_param( 'url' ) );

        if ( empty( $url ) ) {
            return new WP_Error( 'invalid_url', __( 'Please provide a valid URL.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        $kb     = new Authyo_AI_Knowledge_Base();
        $result = $kb->add_url( $url );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response( array(
            'success'      => true,
            'chunks_added' => $result,
            'message'      => __( 'The page was added. Click "Show text" to check what the AI will read.', 'authyo-chatlead' ),
        ) );
    }

    /**
     * Delete a knowledge base source.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function delete_source( $request ) {
        $source_id = sanitize_text_field( $request->get_param( 'source_id' ) );

        $kb     = new Authyo_AI_Knowledge_Base();
        $result = $kb->delete_source( $source_id );

        return $this->get_result( false !== $result );
    }

    /**
     * Answer for a change in the database. A failure must not look like a success.
     *
     * @param bool $done Whether it worked.
     * @return WP_REST_Response|WP_Error
     */
    private function get_result( $done ) {
        return $done
            ? rest_ensure_response( array( 'success' => true ) )
            : new WP_Error( 'db_error', __( 'The change could not be saved in the database. Please try again.', 'authyo-chatlead' ), array( 'status' => 500 ) );
    }

    /**
     * Clear entire knowledge base.
     *
     * @return WP_REST_Response
     */
    public function clear_kb() {
        $kb = new Authyo_AI_Knowledge_Base();
        return $this->get_result( false !== $kb->clear_all() );
    }

    /**
     * Rate a conversation (public, from visitor).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function rate_conversation( $request ) {
        $rate_check = Authyo_ChatLead_Guard::check( 'ai_rate', $request );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $session_id = $request->get_param( 'session_id' );
        $session_id = is_string( $session_id ) ? sanitize_text_field( $session_id ) : '';
        $rating     = $request->get_param( 'rating' );

        if ( empty( $session_id ) ) {
            return rest_ensure_response( array( 'success' => false ) );
        }

        $log = new Authyo_AI_Conversation_Log();
        $log->set_rating( $session_id, $rating ? 1 : 0 );

        return rest_ensure_response( array( 'success' => true ) );
    }

    /**
     * Log/update a conversation (public, from visitor browser).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function log_conversation( $request ) {
        $rate_check = Authyo_ChatLead_Guard::check( 'ai_log', $request );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $session_id = $request->get_param( 'session_id' );
        $session_id = is_string( $session_id ) ? sanitize_text_field( $session_id ) : '';
        $messages   = $request->get_param( 'messages' );

        if ( empty( $session_id ) || strlen( $session_id ) > 36 || ! is_array( $messages ) ) {
            return rest_ensure_response( array( 'success' => false ) );
        }

        // Sanitize messages, and limit how much one visitor can store: the newest 64 KB
        $clean   = array();
        $visitor = false;
        $size    = 0;
        foreach ( array_reverse( array_slice( $messages, -100 ) ) as $msg ) {
            if ( is_array( $msg ) && isset( $msg['role'], $msg['content'] ) && is_string( $msg['content'] ) ) {
                $role    = $msg['role'] === 'user' ? 'user' : 'assistant';
                $content = mb_substr( Authyo_AI_Utils::clean_lines( $msg['content'] ), 0, 5000 );
                $size   += strlen( $content );
                if ( $size > 65536 ) {
                    break;
                }
                $visitor = $visitor || $role === 'user';
                array_unshift( $clean, array( 'role' => $role, 'content' => $content ) );
            }
        }

        // The visitor has not written anything, so there is no chat to keep
        if ( ! $visitor ) {
            return rest_ensure_response( array( 'success' => false ) );
        }

        $ip   = wp_privacy_anonymize_ip( Authyo_AI_Utils::get_visitor_ip() );
        $page = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
        $page = strlen( $page ) > 500 ? substr( strtok( $page, '?#' ), 0, 500 ) : $page; // Size of the database column

        $has_fallback = $request->get_param( 'has_fallback' ) ? 1 : 0;

        $entry = array(
            'messages'      => wp_json_encode( $clean ),
            'visitor_ip'    => $ip,
            'visitor_page'  => $page,
            'message_count' => count( $clean ),
            'has_fallback'  => $has_fallback,
        );
        $log = new Authyo_AI_Conversation_Log();
        if ( $request->get_param( 'has_lead' ) && $log->find_lead( $session_id ) ) {
            $entry['has_lead'] = 1;
        }

        $log->create_or_update( $session_id, $entry );

        return rest_ensure_response( array( 'success' => true ) );
    }

    /**
     * Get conversation logs (admin).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_conversations( $request ) {
        $log = new Authyo_AI_Conversation_Log();

        $args = array(
            'page'     => (int) $request->get_param( 'page' ) ?: 1,
            'per_page' => (int) $request->get_param( 'per_page' ) ?: 20,
        );

        $search = sanitize_text_field( $request->get_param( 'search' ) );
        if ( ! empty( $search ) ) {
            $args['search'] = $search;
        }

        if ( $request->get_param( 'has_fallback' ) ) {
            $args['has_fallback'] = true;
        }

        if ( $request->get_param( 'has_lead' ) ) {
            $args['has_lead'] = true;
        }

        $date_from = sanitize_text_field( $request->get_param( 'date_from' ) );
        if ( ! empty( $date_from ) ) {
            $args['date_from'] = $date_from;
        }

        $date_to = sanitize_text_field( $request->get_param( 'date_to' ) );
        if ( ! empty( $date_to ) ) {
            $args['date_to'] = $date_to;
        }

        $rows = array_map( function ( $row ) {
            $first = '';
            foreach ( (array) json_decode( $row['messages'], true ) as $message ) {
                if ( isset( $message['role'], $message['content'] ) && 'user' === $message['role'] ) {
                    $first = wp_html_excerpt( $message['content'], 120, '...' );
                    break;
                }
            }
            return array(
                'id'            => (int) $row['id'],
                'first'         => $first,
                'date'          => mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created_at'] ),
                'visitor_page'  => $row['visitor_page'],
                'visitor_ip'    => $row['visitor_ip'],
                'message_count' => (int) $row['message_count'],
                'has_fallback'  => (bool) $row['has_fallback'],
                'has_lead'      => (bool) $row['has_lead'],
                'rating'        => null === $row['rating'] ? null : (int) $row['rating'],
            );
        }, $log->get_conversations( $args ) );

        return rest_ensure_response( array(
            'success'       => true,
            'conversations' => $rows,
            'total'         => $log->get_total_count( $args ),
        ) );
    }

    /**
     * Get a single conversation detail.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_conversation_detail( $request ) {
        $id  = (int) $request->get_param( 'id' );
        $log = new Authyo_AI_Conversation_Log();

        global $wpdb;
        $table = $wpdb->prefix . 'authyo_ai_conversations';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

        if ( ! $row ) {
            return new WP_Error( 'not_found', __( 'Conversation not found.', 'authyo-chatlead' ), array( 'status' => 404 ) );
        }

        // Decode messages JSON
        $row['messages_parsed'] = json_decode( $row['messages'], true );

        return rest_ensure_response( array( 'success' => true, 'conversation' => $row ) );
    }

    /**
     * Delete a conversation.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function delete_conversation( $request ) {
        $id  = (int) $request->get_param( 'id' );
        $log = new Authyo_AI_Conversation_Log();
        return $this->get_result( false !== $log->delete_conversation( $id ) );
    }

    /**
     * Delete a question from the list of unanswered ones, and send the list as it is now.
     */
    public function delete_fallback_gap( $request ) {
        $done = ( new Authyo_AI_Fallback_Tracker() )->delete_question( (int) $request->get_param( 'id' ) );
        return false === $done ? $this->get_result( false ) : rest_ensure_response( array( 'success' => true ) + Authyo_Module_Analytics::get_gaps() );
    }

    /**
     * Get all parameters (admin).
     *
     * @return WP_REST_Response
     */
    public function get_parameters() {
        $params = new Authyo_AI_Parameters();
        return rest_ensure_response( array(
            'success'    => true,
            'parameters' => $params->get_all(),
        ) );
    }

    /**
     * Add a new parameter (admin).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function add_parameter( $request ) {
        $params = new Authyo_AI_Parameters();
        $result = $params->add( array(
            'name'              => Authyo_AI_Utils::clean_text( $request->get_param( 'name' ) ),
            'value'             => Authyo_AI_Utils::clean_lines( $request->get_param( 'value' ) ),
            'trigger_keywords'  => Authyo_AI_Utils::clean_text( $request->get_param( 'trigger_keywords' ) ),
            'response_template' => Authyo_AI_Utils::clean_lines( $request->get_param( 'response_template' ) ),
            // Not sent: add() uses its own default, for example "turned on"
            'priority'          => $request->get_param( 'priority' ),
            'is_active'         => $request->get_param( 'is_active' ),
            'use_ai_formatting' => $request->get_param( 'use_ai_formatting' ),
        ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response( array(
            'success' => true,
            'id'      => $result,
        ) );
    }

    /**
     * Update a parameter (admin).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function update_parameter( $request ) {
        $id     = (int) $request->get_param( 'id' );
        $params = new Authyo_AI_Parameters();
        $data = array();
        if ( ! $params->get( $id ) ) {
            return new WP_Error( 'not_found', __( 'This answer was deleted in another window. Please reload the page.', 'authyo-chatlead' ), array( 'status' => 404 ) );
        }
        if ( $request->get_param( 'name' ) !== null ) $data['name'] = Authyo_AI_Utils::clean_text( $request->get_param( 'name' ) );
        if ( $request->get_param( 'value' ) !== null ) $data['value'] = Authyo_AI_Utils::clean_lines( $request->get_param( 'value' ) );
        if ( $request->get_param( 'trigger_keywords' ) !== null ) $data['trigger_keywords'] = Authyo_AI_Utils::clean_text( $request->get_param( 'trigger_keywords' ) );
        if ( $request->get_param( 'response_template' ) !== null ) $data['response_template'] = Authyo_AI_Utils::clean_lines( $request->get_param( 'response_template' ) );
        if ( $request->get_param( 'priority' ) !== null ) $data['priority'] = absint( $request->get_param( 'priority' ) );
        if ( $request->get_param( 'is_active' ) !== null ) $data['is_active'] = (int) (bool) $request->get_param( 'is_active' );
        if ( $request->get_param( 'use_ai_formatting' ) !== null ) $data['use_ai_formatting'] = (int) (bool) $request->get_param( 'use_ai_formatting' );

        foreach ( array( 'name', 'value', 'trigger_keywords' ) as $key ) {
            if ( isset( $data[ $key ] ) && '' === $data[ $key ] ) {
                return new WP_Error( 'missing_fields', __( 'Please fill in the name, the keywords and the answer.', 'authyo-chatlead' ), array( 'status' => 400 ) );
            }
        }

        return $this->get_result( $params->update( $id, $data ) );
    }

    /**
     * Delete a parameter (admin).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function delete_parameter( $request ) {
        $id     = (int) $request->get_param( 'id' );
        $params = new Authyo_AI_Parameters();

        return $this->get_result( $params->delete( $id ) );
    }

    /**
     * Get the real visitor IP address, accounting for proxies and CDNs.
     * Delegates to Authyo_AI_Utils for shared implementation.
     *
     * @return string
     */
    private function get_visitor_ip() {
        return Authyo_AI_Utils::get_visitor_ip();
    }

    /**
     * Instantiate the configured AI provider.
     * Delegates to Authyo_AI_Utils for shared implementation.
     *
     * @return Authyo_AI_Provider|WP_Error
     */
    private function get_provider() {
        return Authyo_AI_Utils::get_configured_provider();
    }

    /**
     * Decrypt an API key.
     * Delegates to Authyo_AI_Utils for shared implementation.
     *
     * @param string $encrypted The encrypted key.
     * @return string|false
     */
    private function decrypt_key( $encrypted ) {
        return Authyo_AI_Utils::decrypt_key( $encrypted );
    }
}
