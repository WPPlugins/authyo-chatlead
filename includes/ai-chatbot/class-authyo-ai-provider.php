<?php
/**
 * Abstract AI Provider.
 *
 * All AI providers (OpenAI, Claude, etc.) must extend this class.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class Authyo_AI_Provider {

    /**
     * Provider display name.
     *
     * @var string
     */
    protected $name;

    /**
     * Provider slug (used as identifier in settings).
     *
     * @var string
     */
    protected $slug;

    /**
     * API key.
     *
     * @var string
     */
    protected $api_key;

    /**
     * Model identifier.
     *
     * @var string
     */
    protected $model;

    /**
     * Token usage from the last API call.
     *
     * Set by concrete providers after a successful chat() call.
     * Format: { prompt_tokens: int, completion_tokens: int, total_tokens: int }
     *
     * @var array|null
     */
    protected $last_usage = null;

    /**
     * Get the token usage data from the last API call.
     *
     * @return array|null Usage array or null if not available.
     */
    public function get_last_usage() {
        return $this->last_usage;
    }

    /**
     * Constructor.
     *
     * @param string $api_key The API key.
     * @param string $model   The model identifier.
     */
    public function __construct( $api_key = '', $model = '' ) {
        $this->api_key = $api_key;
        $this->model   = $model;
    }

    /**
     * Get provider display name.
     *
     * @return string
     */
    public function get_name() {
        return $this->name;
    }

    /**
     * Get provider slug.
     *
     * @return string
     */
    public function get_slug() {
        return $this->slug;
    }

    /**
     * Get the model identifier.
     *
     * @return string
     */
    public function get_model() {
        return $this->model;
    }

    /**
     * Get available models for this provider.
     *
     * @return array Associative array of model_id => display_name.
     */
    abstract public function get_available_models();

    /**
     * Send a chat completion request.
     *
     * @param array  $messages    Array of message objects [{role, content}, ...].
     * @param string $system_prompt The system prompt with knowledge base context.
     * @param array  $options     Additional options (max_tokens, temperature).
     * @return string|WP_Error The assistant's reply text, or WP_Error on failure.
     */
    abstract public function chat( $messages, $system_prompt = '', $options = array() );

    /**
     * Validate that the API key is set and non-empty.
     *
     * @return bool
     */
    public function is_configured() {
        return ! empty( $this->api_key );
    }

    /**
     * Make an HTTP request to the provider API.
     *
     * @param string $url     The API endpoint URL.
     * @param array  $body    The request body (will be JSON-encoded).
     * @param array  $headers Additional headers.
     * @return array|WP_Error Decoded response body or WP_Error.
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
            $msg = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'AI API Error', 'authyo-chatlead' );
            return new WP_Error( 'ai_api_error', $msg . " (HTTP $code)", array( 'status' => $code ) );
        }

        return $data;
    }
}
