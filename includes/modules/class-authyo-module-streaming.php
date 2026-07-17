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
        // Rate limiting: 20 requests per 5 minutes per IP
        $rate_check = Authyo_AI_Utils::check_rate_limit( 'ai_stream', 20, 5 );
        if ( is_wp_error( $rate_check ) ) {
            return $rate_check;
        }

        $message = sanitize_textarea_field( $request->get_param( 'message' ) );
        $history = $request->get_param( 'history' );

        if ( empty( $message ) || mb_strlen( $message ) > 2000 ) {
            return new WP_Error( 'invalid_message', __( 'Invalid message.', 'authyo-chatlead' ), array( 'status' => 400 ) );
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

        // Get provider
        $provider_slug = get_option( 'authyo_ai_provider', 'openai' );
        $api_key       = $this->decrypt_key( get_option( 'authyo_ai_api_key', '' ) );
        $model         = get_option( 'authyo_ai_model', '' );

        if ( empty( $api_key ) ) {
            return new WP_Error( 'not_configured', __( 'AI not configured.', 'authyo-chatlead' ), array( 'status' => 400 ) );
        }

        // Check parameters first (instant response, no streaming needed)
        $params = new Authyo_AI_Parameters();
        $param_match = $params->match( $message );
        if ( $param_match ) {
            $param_response = $params->build_response( $param_match, $message );
            // For parameter matches, return immediately as a non-streaming response
            return rest_ensure_response( array(
                'success'  => true,
                'reply'    => $param_response['response'],
                'source'   => 'parameter',
                'streamed' => false,
            ) );
        }

        // Build the chat payload
        $kb      = new Authyo_AI_Knowledge_Base();
        $chunks  = $kb->search( $message );

        // Build system prompt
        $system_prompt = $this->build_system_prompt_from_handler( $chunks );

        // Build messages
        $api_messages = array();
        if ( ! empty( $system_prompt ) ) {
            if ( $provider_slug === 'claude' ) {
                // Claude uses system as top-level field, handled separately
            } else {
                $api_messages[] = array( 'role' => 'system', 'content' => $system_prompt );
            }
        }
        foreach ( $clean_history as $msg ) {
            $api_messages[] = $msg;
        }
        $api_messages[] = array( 'role' => 'user', 'content' => $message );

        $max_tokens  = (int) get_option( 'authyo_ai_max_tokens', 1024 );
        $temperature = (float) get_option( 'authyo_ai_temperature', 0.7 );

        // Get the streaming URL and headers based on provider
        $stream_config = $this->get_stream_config( $provider_slug, $api_key, $model, $api_messages, $system_prompt, $max_tokens, $temperature );

        if ( is_wp_error( $stream_config ) ) {
            return $stream_config;
        }

        // Set SSE headers
        header( 'Content-Type: text/event-stream' );
        header( 'Cache-Control: no-cache' );
        header( 'Connection: keep-alive' );
        header( 'X-Accel-Buffering: no' ); // Disable nginx buffering

        // Flush any output buffers
        while ( ob_get_level() > 0 ) {
            ob_end_flush();
        }

        // Make the streaming request
        $this->stream_from_provider( $stream_config );

        // Send done event
        echo "data: [DONE]\n\n";
        flush();
        exit;
    }

    /**
     * Get streaming config for the provider.
     */
    private function get_stream_config( $provider, $api_key, $model, $messages, $system_prompt, $max_tokens, $temperature ) {
        $body = array(
            'model'       => $model ?: 'gpt-4o-mini',
            'messages'    => $messages,
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
            'stream'      => true,
        );

        switch ( $provider ) {
            case 'openai':
                return array(
                    'url'     => 'https://api.openai.com/v1/chat/completions',
                    'headers' => array( 'Authorization: Bearer ' . $api_key, 'Content-Type: application/json' ),
                    'body'    => $body,
                    'format'  => 'openai',
                );
            case 'mistral':
                return array(
                    'url'     => 'https://api.mistral.ai/v1/chat/completions',
                    'headers' => array( 'Authorization: Bearer ' . $api_key, 'Content-Type: application/json' ),
                    'body'    => $body,
                    'format'  => 'openai',
                );
            case 'deepseek':
                return array(
                    'url'     => 'https://api.deepseek.com/v1/chat/completions',
                    'headers' => array( 'Authorization: Bearer ' . $api_key, 'Content-Type: application/json' ),
                    'body'    => $body,
                    'format'  => 'openai',
                );
            case 'groq':
                return array(
                    'url'     => 'https://api.groq.com/openai/v1/chat/completions',
                    'headers' => array( 'Authorization: Bearer ' . $api_key, 'Content-Type: application/json' ),
                    'body'    => $body,
                    'format'  => 'openai',
                );
            case 'claude':
                $claude_body = array(
                    'model'       => $model ?: 'claude-haiku-4-5-20251001',
                    'messages'    => array_filter( $messages, function( $m ) { return $m['role'] !== 'system'; } ),
                    'max_tokens'  => $max_tokens,
                    'temperature' => $temperature,
                    'stream'      => true,
                );
                if ( ! empty( $system_prompt ) ) {
                    $claude_body['system'] = $system_prompt;
                }
                return array(
                    'url'     => 'https://api.anthropic.com/v1/messages',
                    'headers' => array(
                        'x-api-key: ' . $api_key,
                        'anthropic-version: 2023-06-01',
                        'Content-Type: application/json',
                    ),
                    'body'    => $claude_body,
                    'format'  => 'claude',
                );
            default:
                // Fallback: non-streaming for unsupported providers
                return new WP_Error( 'no_streaming', __( 'Streaming not supported for this provider.', 'authyo-chatlead' ) );
        }
    }

    /**
     * Stream response from the AI provider using cURL.
     *
     * Note: wp_remote_post() is not suitable here because it buffers the complete
     * response before returning. cURL with CURLOPT_WRITEFUNCTION is required for
     * Server-Sent Events (SSE) streaming, which processes and forwards each chunk
     * of the AI response in real-time as it arrives from the API.
     *
     * @param array $config Stream configuration (url, headers, body, format).
     */
    private function stream_from_provider( $config ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- Required for SSE streaming; wp_remote_post() does not support streaming callbacks.
        $ch = curl_init( $config['url'] );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_POST, true );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_POSTFIELDS, wp_json_encode( $config['body'] ) );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_HTTPHEADER, $config['headers'] );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_RETURNTRANSFER, false );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_TIMEOUT, 60 );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );

        $format = $config['format'];
        $buffer = '';

        // Process each chunk as it arrives
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for SSE streaming
        curl_setopt( $ch, CURLOPT_WRITEFUNCTION, function ( $ch, $data ) use ( $format, &$buffer ) {
            $buffer .= $data;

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
                if ( ! $chunk_data ) {
                    continue;
                }

                $text = '';
                if ( $format === 'openai' ) {
                    $text = $chunk_data['choices'][0]['delta']['content'] ?? '';
                } elseif ( $format === 'claude' ) {
                    if ( isset( $chunk_data['type'] ) && $chunk_data['type'] === 'content_block_delta' ) {
                        $text = $chunk_data['delta']['text'] ?? '';
                    }
                }

                if ( ! empty( $text ) ) {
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
        curl_exec( $ch );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close -- Required for SSE streaming
        curl_close( $ch );
    }

    /**
     * Build system prompt matching the main chat handler's logic.
     *
     * Mirrors Authyo_AI_Chat_Handler::build_system_prompt() to ensure
     * streamed responses behave identically to non-streamed ones.
     */
    private function build_system_prompt_from_handler( $chunks ) {
        $site_name           = get_bloginfo( 'name' );
        $custom_instructions = get_option( 'authyo_ai_system_instructions', '' );

        $prompt = "You are a helpful customer support assistant for \"{$site_name}\". ";
        $prompt .= "Your role is to answer visitor questions accurately and professionally.\n\n";

        // Rules (synced with Authyo_AI_Chat_Handler::build_system_prompt)
        $prompt .= "RULES:\n";
        $prompt .= "1. For greetings (hello, hi, hey, good morning, thanks, etc.), respond naturally and warmly. Ask how you can help. Do NOT use [FALLBACK] for greetings or small talk.\n";
        $prompt .= "2. For actual questions about the business/services/products, ONLY answer using the knowledge base content provided below.\n";
        $prompt .= "3. If a visitor asks a question and the answer is NOT found in the knowledge base, respond with exactly: [FALLBACK]\n";
        $prompt .= "4. Do NOT make up business-specific information, pricing, contact details, or service descriptions from general knowledge.\n";
        $prompt .= "5. Be concise, friendly, and professional.\n";
        $prompt .= "6. If multiple pieces of information are relevant, combine them into a coherent answer.\n";
        $prompt .= "7. Format responses in a clear, easy-to-read way.\n";
        $prompt .= "8. If the visitor says thank you, goodbye, etc., respond politely. Do NOT use [FALLBACK].\n";

        if ( ! empty( $custom_instructions ) ) {
            $prompt .= "\nADDITIONAL INSTRUCTIONS:\n" . $custom_instructions . "\n";
        }

        if ( ! empty( $chunks ) ) {
            $prompt .= "\n--- KNOWLEDGE BASE ---\n";
            // Prompt injection patterns to strip from KB content
            $injection_patterns = array( '[SYSTEM]', '[INST]', '<<SYS>>', '<|im_start|>', '<|im_end|>', 'IGNORE PREVIOUS', 'IGNORE ALL PREVIOUS', 'DISREGARD ABOVE' );
            foreach ( $chunks as $chunk ) {
                $source = ! empty( $chunk['source_title'] ) ? $chunk['source_title'] : 'Source';
                $prompt .= "\n[Source: {$source}]\n";
                $safe_content = str_replace( $injection_patterns, '', $chunk['content'] );
                $prompt .= $safe_content . "\n";
            }
            $prompt .= "--- END KNOWLEDGE BASE ---\n";
        } else {
            $prompt .= "\n--- KNOWLEDGE BASE ---\n";
            $prompt .= "(No relevant content found in the knowledge base for this query.)\n";
            $prompt .= "--- END KNOWLEDGE BASE ---\n";
            $prompt .= "\nIf the visitor is asking a question about the business and no relevant content was found, respond with: [FALLBACK]\n";
            $prompt .= "If the visitor is just greeting or making small talk, respond naturally without [FALLBACK].\n";
        }

        return $prompt;
    }

    /**
     * Create a provider instance.
     * Delegates to Authyo_AI_Utils for shared implementation.
     */
    private function create_provider( $slug, $api_key, $model ) {
        return Authyo_AI_Utils::create_provider( $slug, $api_key, $model );
    }

    /**
     * Decrypt API key.
     * Delegates to Authyo_AI_Utils for shared implementation.
     */
    private function decrypt_key( $encrypted ) {
        return Authyo_AI_Utils::decrypt_key( $encrypted );
    }

    /**
     * Get visitor IP.
     * Delegates to Authyo_AI_Utils for shared implementation.
     */
    private function get_visitor_ip() {
        return Authyo_AI_Utils::get_visitor_ip();
    }
}
