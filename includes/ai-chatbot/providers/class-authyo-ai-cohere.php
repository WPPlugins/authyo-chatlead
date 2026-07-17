<?php
/**
 * Cohere Provider implementation.
 *
 * Uses Cohere Chat API v2.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Cohere extends Authyo_AI_Provider {

    protected $name = 'Cohere';
    protected $slug = 'cohere';

    private $api_base = 'https://api.cohere.com/v2';

    /**
     * Get available Cohere models.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'command-a-08-2025'  => 'Command A (Most capable)',
            'command-r-plus-08-2024' => 'Command R+ (Powerful, RAG-optimized)',
            'command-r-08-2024'      => 'Command R (Fast, affordable)',
            'command-light'          => 'Command Light (Fastest)',
        );
    }

    /**
     * Send a chat request to Cohere API.
     *
     * @param array  $messages     Array of message objects.
     * @param string $system_prompt System prompt with context.
     * @param array  $options      Additional options.
     * @return string|WP_Error
     */
    public function chat( $messages, $system_prompt = '', $options = array() ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'Cohere API key is not configured.', 'authyo-chatlead' ) );
        }

        $model       = ! empty( $this->model ) ? $this->model : 'command-r-08-2024';
        $max_tokens  = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : 1024;
        $temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7;

        // Build Cohere v2 chat format
        $api_messages = array();

        if ( ! empty( $system_prompt ) ) {
            $api_messages[] = array( 'role' => 'system', 'content' => $system_prompt );
        }

        foreach ( $messages as $msg ) {
            $role = sanitize_text_field( $msg['role'] );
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

        $headers = array(
            'Authorization' => 'Bearer ' . $this->api_key,
        );

        $response = $this->make_request( $this->api_base . '/chat', $body, $headers );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Capture token usage from response (Cohere uses usage.tokens)
        if ( isset( $response['usage']['tokens'] ) ) {
            $prompt     = isset( $response['usage']['tokens']['input_tokens'] ) ? (int) $response['usage']['tokens']['input_tokens'] : 0;
            $completion = isset( $response['usage']['tokens']['output_tokens'] ) ? (int) $response['usage']['tokens']['output_tokens'] : 0;
            $this->last_usage = array(
                'prompt_tokens'     => $prompt,
                'completion_tokens' => $completion,
                'total_tokens'      => $prompt + $completion,
            );
        }

        // Cohere v2 returns { message: { content: [{ text: "..." }] } }
        if ( isset( $response['message']['content'][0]['text'] ) ) {
            return trim( $response['message']['content'][0]['text'] );
        }

        return new WP_Error( 'invalid_response', __( 'Unexpected response from Cohere.', 'authyo-chatlead' ) );
    }
}
