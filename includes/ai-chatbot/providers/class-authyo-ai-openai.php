<?php
/**
 * OpenAI Provider implementation.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_OpenAI extends Authyo_AI_Provider {

    protected $name = 'OpenAI';
    protected $slug = 'openai';

    private $api_base = 'https://api.openai.com/v1';

    /**
     * Get available OpenAI models.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'gpt-4o-mini'  => 'GPT-4o Mini (Fast, affordable)',
            'gpt-4o'       => 'GPT-4o (Powerful, multimodal)',
            'gpt-4.1-nano' => 'GPT-4.1 Nano (Fastest, cheapest)',
            'gpt-4.1-mini' => 'GPT-4.1 Mini (Balanced)',
            'gpt-4.1'      => 'GPT-4.1 (Most capable)',
        );
    }

    /**
     * Send a chat completion request to OpenAI.
     *
     * @param array  $messages     Array of message objects.
     * @param string $system_prompt System prompt with context.
     * @param array  $options      Additional options.
     * @return string|WP_Error
     */
    public function chat( $messages, $system_prompt = '', $options = array() ) {
        if ( ! $this->is_configured() ) {
            return new WP_Error( 'not_configured', __( 'OpenAI API key is not configured.', 'authyo-chatlead' ) );
        }

        $model      = ! empty( $this->model ) ? $this->model : 'gpt-4o-mini';
        $max_tokens = isset( $options['max_tokens'] ) ? (int) $options['max_tokens'] : 1024;
        $temperature = isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7;

        // Build the messages array for the API
        $api_messages = array();

        if ( ! empty( $system_prompt ) ) {
            $api_messages[] = array(
                'role'    => 'system',
                'content' => $system_prompt,
            );
        }

        foreach ( $messages as $msg ) {
            $api_messages[] = array(
                'role'    => sanitize_text_field( $msg['role'] ),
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

        $response = $this->make_request( $this->api_base . '/chat/completions', $body, $headers );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Capture token usage from response
        if ( isset( $response['usage'] ) ) {
            $this->last_usage = array(
                'prompt_tokens'     => isset( $response['usage']['prompt_tokens'] ) ? (int) $response['usage']['prompt_tokens'] : 0,
                'completion_tokens' => isset( $response['usage']['completion_tokens'] ) ? (int) $response['usage']['completion_tokens'] : 0,
                'total_tokens'      => isset( $response['usage']['total_tokens'] ) ? (int) $response['usage']['total_tokens'] : 0,
            );
        }

        if ( isset( $response['choices'][0]['message']['content'] ) ) {
            return trim( $response['choices'][0]['message']['content'] );
        }

        return new WP_Error( 'invalid_response', __( 'Unexpected response from OpenAI.', 'authyo-chatlead' ) );
    }
}
