<?php
/**
 * Anthropic Claude Provider implementation.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Claude extends Authyo_AI_Provider {

    protected $name = 'Claude (Anthropic)';
    protected $slug = 'claude';

    private $api_base = 'https://api.anthropic.com/v1';

    /**
     * Get available Claude models.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5 (Fast, affordable)',
            'claude-sonnet-4-6'         => 'Claude Sonnet 4.6 (Balanced)',
            'claude-opus-4-6'           => 'Claude Opus 4.6 (Most capable)',
        );
    }

    /**
     * Send a chat request to Anthropic Messages API.
     *
     * @param array  $messages     Array of message objects.
     * @param string $system_prompt System prompt with context.
     * @param array  $options      Additional options.
     * @return string|WP_Error
     */
    public function chat( $messages, $system_prompt = '', $options = array() ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'Claude API key is not configured.', 'authyo-chatlead' ) );
        }

        $model      = ! empty( $this->model ) ? $this->model : 'claude-haiku-4-5-20251001';
        $max_tokens = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : 1024;
        $temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7;

        // Build messages for Claude API (system prompt is a separate top-level field)
        $api_messages = array();
        foreach ( $messages as $msg ) {
            $role = sanitize_text_field( $msg['role'] );
            // Claude API only accepts 'user' and 'assistant' roles in messages
            if ( $role === 'system' ) {
                continue;
            }
            $api_messages[] = array(
                'role'    => $role,
                'content' => $msg['content'],
            );
        }

        $body = array(
            'model'       => $model,
            'messages'    => $api_messages,
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
        );

        if ( ! empty( $system_prompt ) ) {
            $body['system'] = $system_prompt;
        }

        $headers = array(
            'x-api-key'         => $this->api_key,
            'anthropic-version' => '2023-06-01',
        );

        $response = $this->make_request( $this->api_base . '/messages', $body, $headers );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Capture token usage from response (Claude uses input_tokens/output_tokens)
        if ( isset( $response['usage'] ) ) {
            $prompt     = isset( $response['usage']['input_tokens'] ) ? (int) $response['usage']['input_tokens'] : 0;
            $completion = isset( $response['usage']['output_tokens'] ) ? (int) $response['usage']['output_tokens'] : 0;
            $this->last_usage = array(
                'prompt_tokens'     => $prompt,
                'completion_tokens' => $completion,
                'total_tokens'      => $prompt + $completion,
            );
        }

        // Claude returns content as an array of content blocks
        if ( isset( $response['content'][0]['text'] ) ) {
            return trim( $response['content'][0]['text'] );
        }

        return new WP_Error( 'invalid_response', __( 'Unexpected response from Claude.', 'authyo-chatlead' ) );
    }

    /**
     * Override make_request for Claude-specific error format.
     *
     * @param string $url     The API endpoint.
     * @param array  $body    Request body.
     * @param array  $headers Request headers.
     * @return array|WP_Error
     */
    protected function make_request( $url, $body, $headers = array() ) {
        $default_headers = array(
            'Content-Type' => 'application/json',
        );
        $headers = array_merge( $default_headers, $headers );

        $response = wp_remote_post( $url, array(
            'headers' => $headers,
            'body'    => wp_json_encode( $body ),
            'timeout' => 60,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );

        if ( $code >= 400 ) {
            // Claude error format: { "error": { "type": "...", "message": "..." } }
            $msg = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Claude API Error', 'authyo-chatlead' );
            return new WP_Error( 'ai_api_error', $msg . " (HTTP $code)", array( 'status' => $code ) );
        }

        return $data;
    }
}
