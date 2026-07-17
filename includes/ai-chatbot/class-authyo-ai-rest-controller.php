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

        // Admin: KB export as JSON
        register_rest_route( $this->namespace, '/knowledge-base/export', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'export_kb' ),
            'permission_callback' => array( $this, 'check_admin' ),
        ) );

        // Admin: KB import from JSON
        register_rest_route( $this->namespace, '/knowledge-base/import', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'import_kb' ),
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

        // Public: Send email transcript
        register_rest_route( $this->namespace, '/send-transcript', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'send_transcript' ),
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

        // Admin: Get fallback gaps
        register_rest_route( $this->namespace, '/fallback-gaps', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'get_fallback_gaps' ),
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
    public function test_connection() {
        $provider = $this->get_provider();

        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( array(
                'success' => false,
                'message' => $provider->get_error_message(),
            ) );
        }

        // Send a simple test message
        $reply = $provider->chat(
            array( array( 'role' => 'user', 'content' => 'Say "Connection successful" in exactly those words.' ) ),
            'You are a test bot. Respond with exactly: Connection successful',
            array( 'max_tokens' => 20, 'temperature' => 0 )
        );

        // Log test usage
        $usage = $provider->get_last_usage();
        if ( ! empty( $usage ) && class_exists( 'Authyo_Module_Usage_Tracker' ) ) {
            $tracker = new Authyo_Module_Usage_Tracker();
            $tracker->log_usage( array(
                'provider'          => $provider->get_slug(),
                'model'             => $provider->get_model(),
                'prompt_tokens'     => $usage['prompt_tokens'],
                'completion_tokens' => $usage['completion_tokens'],
                'total_tokens'      => $usage['total_tokens'],
                'request_type'      => 'test',
            ) );
        }

        if ( is_wp_error( $reply ) ) {
            return rest_ensure_response( array(
                'success' => false,
                'message' => $reply->get_error_message(),
            ) );
        }

        return rest_ensure_response( array(
            'success' => true,
            'message' => __( 'Connection successful! AI provider is working.', 'authyo-chatlead' ),
            'reply'   => $reply,
        ) );
    }

    /**
     * Handle a public chat message.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_chat( $request ) {
        // Rate limiting
        $rate_check = $this->check_rate_limit( 'ai_chat', 20, 5 );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $message = sanitize_textarea_field( $request->get_param( 'message' ) );
        $history = $request->get_param( 'history' );

        if ( empty( $message ) ) {
            return new WP_Error( 'empty_message', __( 'Message cannot be empty.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Prevent token abuse: limit message length
        if ( mb_strlen( $message ) > 2000 ) {
            return new WP_Error( 'message_too_long', __( 'Message exceeds 2000 character limit.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Sanitize history
        $clean_history = array();
        if ( is_array( $history ) ) {
            foreach ( $history as $msg ) {
                if ( isset( $msg['role'], $msg['content'] ) ) {
                    $role = sanitize_text_field( $msg['role'] );
                    if ( in_array( $role, array( 'user', 'assistant' ), true ) ) {
                        $clean_history[] = array(
                            'role'    => $role,
                            'content' => sanitize_textarea_field( $msg['content'] ),
                        );
                    }
                }
            }
        }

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
        $kb      = new Authyo_AI_Knowledge_Base();
        $sources = $kb->get_sources();
        $stats   = $kb->get_stats();

        return rest_ensure_response( array(
            'success'      => true,
            'sources'      => $sources,
            'total_chunks' => $kb->get_total_chunks(),
            'stats'        => $stats,
        ) );
    }

    /**
     * Get all chunks for a specific source.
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
        ) );
    }

    /**
     * Add text content to knowledge base.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|WP_Error
     */
    public function add_text( $request ) {
        $title   = sanitize_text_field( $request->get_param( 'title' ) );
        $content = sanitize_textarea_field( $request->get_param( 'content' ) );

        if ( empty( $title ) ) {
            $title = __( 'Text Content', 'authyo-chatlead' );
        }

        $kb     = new Authyo_AI_Knowledge_Base();
        $result = $kb->add_text( $title, $content );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response( array(
            'success'      => true,
            'chunks_added' => $result,
            'message'      => sprintf(
                /* translators: %d: number of chunks */
                __( 'Content added successfully. Created %d chunks.', 'authyo-chatlead' ),
                $result
            ),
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
            'message'      => sprintf(
                /* translators: %d: number of chunks */
                __( 'URL content imported successfully. Created %d chunks.', 'authyo-chatlead' ),
                $result
            ),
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

        return rest_ensure_response( array(
            'success' => $result !== false,
            'deleted' => $result,
        ) );
    }

    /**
     * Clear entire knowledge base.
     *
     * @return WP_REST_Response
     */
    public function clear_kb() {
        $kb = new Authyo_AI_Knowledge_Base();
        $kb->clear_all();

        return rest_ensure_response( array(
            'success' => true,
            'message' => __( 'Knowledge base cleared.', 'authyo-chatlead' ),
        ) );
    }

    /**
     * Export KB as JSON.
     *
     * @return WP_REST_Response
     */
    public function export_kb() {
        $kb      = new Authyo_AI_Knowledge_Base();
        $sources = $kb->get_sources();
        $export  = array();

        foreach ( $sources as $source ) {
            $chunks = $kb->get_chunks_by_source( $source['source_id'] );
            $content = '';
            foreach ( $chunks as $chunk ) {
                $content .= $chunk['content'] . "\n\n";
            }
            $export[] = array(
                'title'       => $source['source_title'],
                'type'        => $source['source_type'],
                'ref'         => $source['source_ref'],
                'content'     => trim( $content ),
            );
        }

        return rest_ensure_response( array( 'success' => true, 'data' => $export ) );
    }

    /**
     * Import KB from JSON.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function import_kb( $request ) {
        $items = $request->get_param( 'data' );
        if ( ! is_array( $items ) ) {
            return new WP_Error( 'invalid_data', __( 'Invalid import data.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        $kb = new Authyo_AI_Knowledge_Base();
        $imported = 0;

        foreach ( $items as $item ) {
            $title   = sanitize_text_field( isset( $item['title'] ) ? $item['title'] : 'Imported' );
            $content = sanitize_textarea_field( isset( $item['content'] ) ? $item['content'] : '' );
            if ( ! empty( $content ) ) {
                $result = $kb->add_text( $title, $content );
                if ( ! is_wp_error( $result ) ) {
                    $imported++;
                }
            }
        }

        return rest_ensure_response( array(
            'success'  => true,
            'imported' => $imported,
            'message'  => sprintf(
                /* translators: %d: number of sources imported */
                __( '%d sources imported successfully.', 'authyo-chatlead' ),
                $imported
            ),
        ) );
    }

    /**
     * Rate a conversation (public, from visitor).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function rate_conversation( $request ) {
        // Rate limiting: 10 requests per 5 minutes per IP
        $rate_check = $this->check_rate_limit( 'ai_rate', 10, 5 );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $session_id = sanitize_text_field( $request->get_param( 'session_id' ) );
        $rating     = (int) $request->get_param( 'rating' );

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
        // Rate limiting: 30 requests per 5 minutes per IP
        $rate_check = $this->check_rate_limit( 'ai_log', 30, 5 );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $session_id = sanitize_text_field( $request->get_param( 'session_id' ) );
        $messages   = $request->get_param( 'messages' );

        if ( empty( $session_id ) || ! is_array( $messages ) ) {
            return rest_ensure_response( array( 'success' => false ) );
        }

        // Sanitize messages
        $clean = array();
        foreach ( $messages as $msg ) {
            if ( isset( $msg['role'], $msg['content'] ) ) {
                $clean[] = array(
                    'role'    => sanitize_text_field( $msg['role'] ),
                    'content' => sanitize_textarea_field( $msg['content'] ),
                );
            }
        }

        $raw_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $ip     = function_exists( 'wp_privacy_anonymize_ip' ) ? wp_privacy_anonymize_ip( $raw_ip ) : $raw_ip;
        $page   = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';

        $has_fallback = $request->get_param( 'has_fallback' ) ? 1 : 0;

        $log = new Authyo_AI_Conversation_Log();
        $log->create_or_update( $session_id, array(
            'messages'      => wp_json_encode( $clean ),
            'visitor_ip'    => $ip,
            'visitor_page'  => $page,
            'message_count' => count( $clean ),
            'has_fallback'  => $has_fallback,
        ) );

        return rest_ensure_response( array( 'success' => true ) );
    }

    /**
     * Send email transcript of conversation.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function send_transcript( $request ) {
        $rate_check = $this->check_rate_limit( 'transcript', 3, 10 );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $email      = sanitize_email( $request->get_param( 'email' ) );
        $session_id = sanitize_text_field( $request->get_param( 'session_id' ) );
        $messages   = $request->get_param( 'messages' );

        if ( ! is_email( $email ) || ! is_array( $messages ) ) {
            return rest_ensure_response( array( 'success' => false ) );
        }

        // Security: only allow sending transcript to an email that appears in the
        // conversation messages (i.e. the visitor's own verified email), or to the
        // site admin email. This prevents abuse as an email relay to arbitrary addresses.
        $admin_email     = get_option( 'admin_email', '' );
        $email_in_convo  = false;
        foreach ( $messages as $msg ) {
            if ( isset( $msg['content'] ) && stripos( $msg['content'], $email ) !== false ) {
                $email_in_convo = true;
                break;
            }
        }

        // Also check if this email exists in a logged conversation for this session
        if ( ! $email_in_convo && ! empty( $session_id ) ) {
            $log = new Authyo_AI_Conversation_Log();
            global $wpdb;
            $table = $wpdb->prefix . 'authyo_ai_conversations';
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from trusted $wpdb->prefix
            $convo = $wpdb->get_var( $wpdb->prepare(
                "SELECT messages FROM {$table} WHERE session_id = %s LIMIT 1",
                $session_id
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ( $convo && stripos( $convo, $email ) !== false ) {
                $email_in_convo = true;
            }
        }

        if ( ! $email_in_convo && strcasecmp( $email, $admin_email ) !== 0 ) {
            return rest_ensure_response( array(
                'success' => false,
                'message' => __( 'Transcript can only be sent to your own email address.', 'authyo-chatlead' ),
            ) );
        }

        $site_name = get_bloginfo( 'name' );
        $subject   = sprintf(
            /* translators: %s: site name */
            __( 'Chat Transcript from %s', 'authyo-chatlead' ),
            $site_name
        );

        $body = __( 'Here is your chat conversation:', 'authyo-chatlead' ) . "\n\n";
        foreach ( $messages as $msg ) {
            if ( isset( $msg['role'], $msg['content'] ) ) {
                $role = $msg['role'] === 'user' ? __( 'You', 'authyo-chatlead' ) : $site_name;
                $body .= $role . ': ' . sanitize_textarea_field( $msg['content'] ) . "\n\n";
            }
        }
        /* translators: %s: site name */
        $body .= "---\n" . sprintf( __( 'Sent from %s', 'authyo-chatlead' ), $site_name );

        wp_mail( $email, $subject, $body );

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

        return rest_ensure_response( array(
            'success'       => true,
            'conversations' => $log->get_conversations( $args ),
            'total'         => $log->get_total_count( $args ),
            'stats'         => $log->get_stats(),
        ) );
    }

    /**
     * Get fallback gap analysis (admin).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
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
        $log->delete_conversation( $id );

        return rest_ensure_response( array( 'success' => true ) );
    }

    public function get_fallback_gaps( $request ) {
        $tracker = new Authyo_AI_Fallback_Tracker();

        return rest_ensure_response( array(
            'success' => true,
            'gaps'    => $tracker->get_top_gaps( 50 ),
        ) );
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
            'stats'      => $params->get_stats(),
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
            'name'              => sanitize_text_field( $request->get_param( 'name' ) ),
            'value'             => sanitize_textarea_field( $request->get_param( 'value' ) ),
            'trigger_keywords'  => sanitize_text_field( $request->get_param( 'trigger_keywords' ) ),
            'response_template' => sanitize_textarea_field( $request->get_param( 'response_template' ) ),
            'priority'          => absint( $request->get_param( 'priority' ) ),
            'is_active'         => (int) (bool) $request->get_param( 'is_active' ),
            'use_ai_formatting' => (int) (bool) $request->get_param( 'use_ai_formatting' ),
        ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response( array(
            'success' => true,
            'id'      => $result,
            'message' => __( 'Parameter added successfully.', 'authyo-chatlead' ),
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
        if ( $request->get_param( 'name' ) !== null ) $data['name'] = sanitize_text_field( $request->get_param( 'name' ) );
        if ( $request->get_param( 'value' ) !== null ) $data['value'] = sanitize_textarea_field( $request->get_param( 'value' ) );
        if ( $request->get_param( 'trigger_keywords' ) !== null ) $data['trigger_keywords'] = sanitize_text_field( $request->get_param( 'trigger_keywords' ) );
        if ( $request->get_param( 'response_template' ) !== null ) $data['response_template'] = sanitize_textarea_field( $request->get_param( 'response_template' ) );
        if ( $request->get_param( 'priority' ) !== null ) $data['priority'] = absint( $request->get_param( 'priority' ) );
        if ( $request->get_param( 'is_active' ) !== null ) $data['is_active'] = (int) (bool) $request->get_param( 'is_active' );
        if ( $request->get_param( 'use_ai_formatting' ) !== null ) $data['use_ai_formatting'] = (int) (bool) $request->get_param( 'use_ai_formatting' );

        $result = $params->update( $id, $data );

        return rest_ensure_response( array( 'success' => $result ) );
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

        return rest_ensure_response( array(
            'success' => $params->delete( $id ),
        ) );
    }

    /**
     * Rate limiting per IP.
     * Delegates to Authyo_AI_Utils for shared implementation.
     *
     * @param string $action       Action identifier.
     * @param int    $max_attempts Max attempts.
     * @param int    $window       Window in minutes.
     * @return true|WP_Error
     */
    private function check_rate_limit( $action, $max_attempts = 20, $window = 5 ) {
        return Authyo_AI_Utils::check_rate_limit( $action, $max_attempts, $window );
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
