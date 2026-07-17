<?php
/**
 * Google Gemini Provider implementation.
 *
 * Uses the Google Generative AI REST API.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Gemini extends Authyo_AI_Provider {

    protected $name = 'Google Gemini';
    protected $slug = 'gemini';

    private $api_base = 'https://generativelanguage.googleapis.com/v1beta/models';

    /**
     * Get available Gemini models.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'gemini-2.0-flash'     => 'Gemini 2.0 Flash (Fast, multimodal)',
            'gemini-2.0-flash-lite' => 'Gemini 2.0 Flash Lite (Fastest, cheapest)',
            'gemini-2.5-flash'     => 'Gemini 2.5 Flash (Latest, thinking)',
            'gemini-2.5-pro'       => 'Gemini 2.5 Pro (Most capable)',
        );
    }

    /**
     * Send a chat request to Google Gemini API.
     *
     * @param array  $messages     Array of message objects.
     * @param string $system_prompt System prompt with context.
     * @param array  $options      Additional options.
     * @return string|WP_Error
     */
    public function chat( $messages, $system_prompt = '', $options = array() ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'Google Gemini API key is not configured.', 'authyo-chatlead' ) );
        }

        $model       = ! empty( $this->model ) ? $this->model : 'gemini-2.0-flash';
        $max_tokens  = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : 1024;
        $temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7;

        // Build Gemini API format (different from OpenAI)
        $contents = array();

        foreach ( $messages as $msg ) {
            $role = sanitize_text_field( $msg['role'] );
            // Gemini uses 'user' and 'model' (not 'assistant')
            if ( $role === 'assistant' ) {
                $role = 'model';
            }
            if ( $role === 'system' ) {
                continue; // System prompt handled separately
            }
            $contents[] = array(
                'role'  => $role,
                'parts' => array( array( 'text' => $msg['content'] ) ),
            );
        }

        $body = array(
            'contents'         => $contents,
            'generationConfig' => array(
                'maxOutputTokens' => $max_tokens,
                'temperature'     => $temperature,
            ),
        );

        // System instruction as top-level field
        if ( ! empty( $system_prompt ) ) {
            $body['systemInstruction'] = array(
                'parts' => array( array( 'text' => $system_prompt ) ),
            );
        }

        $url = $this->api_base . '/' . $model . ':generateContent?key=' . $this->api_key;

        $response = $this->make_request( $url, $body );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Capture token usage from response (Gemini uses usageMetadata)
        if ( isset( $response['usageMetadata'] ) ) {
            $prompt     = isset( $response['usageMetadata']['promptTokenCount'] ) ? (int) $response['usageMetadata']['promptTokenCount'] : 0;
            $completion = isset( $response['usageMetadata']['candidatesTokenCount'] ) ? (int) $response['usageMetadata']['candidatesTokenCount'] : 0;
            $this->last_usage = array(
                'prompt_tokens'     => $prompt,
                'completion_tokens' => $completion,
                'total_tokens'      => isset( $response['usageMetadata']['totalTokenCount'] ) ? (int) $response['usageMetadata']['totalTokenCount'] : ( $prompt + $completion ),
            );
        }

        if ( isset( $response['candidates'][0]['content']['parts'][0]['text'] ) ) {
            return trim( $response['candidates'][0]['content']['parts'][0]['text'] );
        }

        return new WP_Error( 'invalid_response', __( 'Unexpected response from Google Gemini.', 'authyo-chatlead' ) );
    }

    /**
     * Override make_request for Gemini-specific error format.
     *
     * @param string $url     The API endpoint.
     * @param array  $body    Request body.
     * @param array  $headers Request headers.
     * @return array|WP_Error
     */
    protected function make_request( $url, $body, $headers = array() ) {
        $default_headers = array( 'Content-Type' => 'application/json' );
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
            $msg = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Google Gemini API Error', 'authyo-chatlead' );
            return new WP_Error( 'ai_api_error', $msg . " (HTTP $code)", array( 'status' => $code ) );
        }

        return $data;
    }
}
