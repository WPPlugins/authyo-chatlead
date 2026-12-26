<?php
/**
 * Streaming AI Responses Module.
 *
 * Enables word-by-word streaming of AI responses via Server-Sent Events.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Streaming {

    public function init( $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_routes' );
    }

    /**
     * Register the streaming chat endpoint.
     */
    public function register_routes() {
        register_rest_route( 'authyo-chatlead/v1/ai', '/chat-stream', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_stream' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /**
     * Handle streaming chat request.
     *
     * Sends the AI response as Server-Sent Events (SSE), word by word.
     *
     * @param WP_REST_Request $request The request.
     */
    public function handle_stream( $request ) {
        if ( Authyo_AI_Chatbot::get_chat_mode() === 'lead_only' ) {
            return Authyo_ChatLead_Rest_Controller::not_available_error();
        }

        $provider = Authyo_AI_Utils::get_configured_provider();
        if ( is_wp_error( $provider ) ) {
            return new WP_Error( 'not_configured', __( 'AI not configured.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Before the request limit: the browser now asks /chat, which counts the message
        if ( ! $provider->can_stream() || ! $this->can_use_curl() ) {
            return new WP_Error( 'no_streaming', __( 'Streaming not supported for this provider.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Shared with /chat
        $rate_check = Authyo_ChatLead_Guard::check( 'ai_chat', $request );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $message = $request->get_param( 'message' );
        $message = is_string( $message ) ? sanitize_textarea_field( $message ) : '';
        if ( $message === '' || mb_strlen( $message ) > 2000 ) {
            return new WP_Error( 'invalid_message', __( 'Invalid message.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // A fixed or saved answer is ready at once and is sent as normal JSON
        $handler  = new Authyo_AI_Chat_Handler( $provider, new Authyo_AI_Knowledge_Base() );
        $prepared = $handler->prepare( $message, Authyo_AI_Utils::clean_history( $request->get_param( 'history' ) ) );
        if ( isset( $prepared['result'] ) ) {
            return rest_ensure_response( array(
                'success'     => true,
                'reply'       => $handler->clean_reply( $prepared['result']['reply'] ),
                'is_fallback' => $prepared['result']['is_fallback'],
                'source'      => isset( $prepared['result']['source'] ) ? $prepared['result']['source'] : 'cache',
                'streamed'    => false,
            ) );
        }

        $api_request = $provider->get_stream_request( $prepared['messages'], $prepared['system_prompt'], $prepared['options'] );

        // Set SSE headers
        header( 'Content-Type: text/event-stream' );
        header( 'Cache-Control: no-cache' );
        header( 'Connection: keep-alive' );
        header( 'X-Accel-Buffering: no' ); // Disable nginx buffering

        // Flush any output buffers
        while ( ob_get_level() > 0 ) {
            ob_end_flush();
        }

        // Finish even if the visitor leaves, so the token use is still counted
        ignore_user_abort( true );

        // Make the streaming request
        list( $reply, $complete, $error ) = $this->stream_from_provider( $provider, $api_request );

        Authyo_AI_Chat_Handler::log_provider_usage( $provider );
        if ( $reply === '' && $error ) {
            Authyo_AI_Utils::set_last_error( $error );
            echo 'data: ' . wp_json_encode( array( 'error' => true ) ) . "\n\n";
        } elseif ( $reply !== '' ) { // Without both, the browser asks /chat, which works without streaming
            Authyo_AI_Utils::set_last_error( null );
            // The AI can also say in its own words that it has no answer: tell the browser
            if ( $handler->finish( $message, $prepared, $reply, $complete ) ) {
                echo 'data: ' . wp_json_encode( array( 'fallback' => true ) ) . "\n\n";
            }
            if ( ! $complete ) {
                echo 'data: ' . wp_json_encode( array( 'cut' => true ) ) . "\n\n";
            }
        }

        // Send done event
        echo "data: [DONE]\n\n";
        flush();
        exit;
    }

    /**
     * cURL does not know the site's proxy and "block outside requests" settings.
     * Sites that use them get the whole answer at once, through the WordPress functions.
     *
     * @return bool
     */
    private function can_use_curl() {
        return function_exists( 'curl_init' )
            && ! ( defined( 'WP_PROXY_HOST' ) && WP_PROXY_HOST )
            && ! ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL );
    }

    /**
     * Stream response from the AI provider using cURL.
     *
     * Note: wp_remote_post() is not suitable here because it buffers the complete
     * response before returning. cURL with CURLOPT_WRITEFUNCTION is required for
     * Server-Sent Events (SSE) streaming, which processes and forwards each chunk
     * of the AI response in real-time as it arrives from the API.
     *
     * @param Authyo_AI_Provider $provider The AI provider.
     * @param array              $request  API request (url, headers, body).
     * @return array The answer, whether it arrived completely, and the WP_Error if there is no
     *               answer and asking again would not help.
     */
    private function stream_from_provider( $provider, $request ) {
        $headers = array( 'Content-Type: application/json' );
        foreach ( $request['headers'] as $name => $value ) {
            $headers[] = $name . ': ' . $value;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- Required for SSE streaming; wp_remote_post() does not support streaming callbacks.
        $ch = curl_init( $request['url'] );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_POST, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_POSTFIELDS, wp_json_encode( $request['body'] ) );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_RETURNTRANSFER, false );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_TIMEOUT, 60 );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- WordPress brings its own list of trusted certificates
        curl_setopt( $ch, CURLOPT_CAINFO, ABSPATH . WPINC . '/certificates/ca-bundle.crt' );

        $buffer = '';
        $reply  = '';
        $failed = false;
        $raw    = ''; // Start of the reply, to read the reason of an error

        // Process each chunk as it arrives
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_WRITEFUNCTION, function ( $ch, $data ) use ( $provider, &$buffer, &$reply, &$failed, &$raw ) {
            $buffer .= $data;
            $raw    .= strlen( $raw ) < 20000 ? $data : '';

            // Process complete SSE lines
            while ( ( $pos = strpos( $buffer, "\n" ) ) !== false ) {
                $line = substr( $buffer, 0, $pos );
                $buffer = substr( $buffer, $pos + 1 );
                $line = trim( $line );

                if ( empty( $line ) || strpos( $line, 'data: ' ) !== 0 ) {
                    continue;
                }

                $json_str = substr( $line, 6 ); // Remove 'data: '
                if ( $json_str === '[DONE]' ) {
                    continue;
                }

                $chunk_data = json_decode( $json_str, true );
                if ( ! is_array( $chunk_data ) ) {
                    continue;
                }

                if ( ! empty( $chunk_data['error'] ) ) {
                    $failed = true; // A problem in the middle of the answer
                }

                $text = $provider->read_stream_event( $chunk_data );
                if ( is_string( $text ) && $text !== '' ) { // not empty(): that would drop a "0"
                    $reply .= $text;
                    echo 'data: ' . wp_json_encode( array( 'chunk' => $text ) ) . "\n\n";
                    if ( ob_get_level() > 0 ) {
                        ob_flush();
                    }
                    flush();
                }
            }

            return strlen( $data );
        } );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec -- Required for SSE streaming
        $done = curl_exec( $ch );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- Required for SSE streaming
        $code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
        if ( PHP_VERSION_ID < 80000 ) { // Newer versions close it themselves, and PHP 8.5 shows a notice
            // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close -- Required for SSE streaming
            curl_close( $ch );
        }

        // Not reached, or the request was refused, maybe only because of the streaming:
        // that costs nothing, and the same question without streaming can still work
        $can_repeat = $code === 0 || in_array( $code, array( 400, 403, 404, 422 ), true );
        $error      = $reply === '' && ! $can_repeat ? $provider->read_error( $code, json_decode( preg_replace( '/^\s*(event:.*\s+)?data:\s*/', '', trim( $raw ) ), true ) ) : null;

        return array( $reply, $done && ! $failed, $error );
    }
}
