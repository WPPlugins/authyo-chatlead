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
     * Model used when none is chosen.
     *
     * @var string
     */
    protected $default_model = '';

    /**
     * Models the provider has switched off (or soon will) => the model to use instead.
     *
     * @var array
     */
    protected $replaced_models = array();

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
        $this->model   = $model ? $model : $this->default_model;
        if ( isset( $this->replaced_models[ $this->model ] ) ) {
            $this->model = $this->replaced_models[ $this->model ];
        }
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
     * Build the API request for a chat.
     *
     * @param array  $messages      Array of message objects [{role, content}, ...].
     * @param string $system_prompt The system prompt with knowledge base context.
     * @param int    $max_tokens    Longest answer, in tokens.
     * @param float  $temperature   Temperature from the settings.
     * @return array { url, headers, body }
     */
    abstract protected function build_request( $messages, $system_prompt, $max_tokens, $temperature );

    /**
     * Get the answer text from an API response.
     *
     * @param array $response Decoded response.
     * @return string Empty if there is no text.
     */
    abstract protected function read_reply( $response );

    /**
     * Get the token counts from an API response.
     *
     * @param array $response Decoded response.
     * @return array|null [ prompt tokens, completion tokens ] or null.
     */
    abstract protected function read_usage( $response );

    /**
     * Send a chat request.
     *
     * @param array  $messages      Array of message objects [{role, content}, ...].
     * @param string $system_prompt The system prompt with knowledge base context.
     * @param array  $options       Additional options (max_tokens, temperature).
     * @return string|WP_Error The assistant's reply text, or WP_Error on failure.
     */
    public function chat( $messages, $system_prompt = '', $options = array() ) {
        $this->last_usage = null;
        $request          = $this->get_request( $messages, $system_prompt, $options );
        if ( is_wp_error( $request ) ) {
            return $request;
        }

        $response = $this->make_request( $request['url'], $request['body'], $request['headers'] );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $this->set_usage( $this->read_usage( $response ) );

        $reply = trim( $this->read_reply( $response ) );
        if ( $reply === '' ) {
            /* translators: %s: AI provider name */
            return new WP_Error( 'invalid_response', sprintf( __( 'Unexpected response from %s.', 'authyo-chatlead' ), $this->name ) );
        }
        return $reply;
    }

    /**
     * Whether answers can be streamed word by word.
     *
     * @return bool
     */
    public function can_stream() {
        return false;
    }

    /**
     * Build the request for a streamed answer.
     *
     * @param array  $messages      Same as chat().
     * @param string $system_prompt Same as chat().
     * @param array  $options       Same as chat().
     * @return array|WP_Error { url, headers, body }
     */
    public function get_stream_request( $messages, $system_prompt, $options ) {
        $this->last_usage = null;
        $request          = $this->get_request( $messages, $system_prompt, $options );
        if ( ! is_wp_error( $request ) ) {
            $request['body']['stream'] = true;
        }
        return $request;
    }

    /**
     * Read one event of a streamed answer. Also collects the token counts.
     *
     * @param array $event Decoded event.
     * @return string New text, may be empty.
     */
    public function read_stream_event( $event ) {
        return '';
    }

    /**
     * Check the key and build the request with the given options.
     */
    private function get_request( $messages, $system_prompt, $options ) {
        if ( ! $this->is_configured() ) {
            /* translators: %s: AI provider name */
            return new WP_Error( 'not_configured', sprintf( __( '%s API key is not configured.', 'authyo-chatlead' ), $this->name ) );
        }
        return $this->build_request(
            $messages,
            $system_prompt,
            isset( $options['max_tokens'] ) ? max( 1, (int) $options['max_tokens'] ) : 1024,
            isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.7
        );
    }

    /**
     * Store token counts for get_last_usage().
     *
     * @param array|null $tokens [ prompt tokens, completion tokens ]
     */
    protected function set_usage( $tokens ) {
        if ( $tokens ) {
            $this->last_usage = array(
                'prompt_tokens'     => (int) $tokens[0],
                'completion_tokens' => (int) $tokens[1],
                'total_tokens'      => (int) $tokens[0] + (int) $tokens[1],
            );
        }
    }

    /**
     * Join the text blocks of an answer, leaving out the model's reasoning.
     *
     * @param mixed $content A string, or a list of { type, text } blocks.
     * @return string
     */
    protected function join_text( $content ) {
        if ( is_string( $content ) ) {
            return $content;
        }
        $text = '';
        foreach ( is_array( $content ) ? $content : array() as $block ) {
            if ( isset( $block['type'], $block['text'] ) && $block['type'] === 'text' && is_string( $block['text'] ) ) {
                $text .= $block['text'];
            }
        }
        return $text;
    }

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
            return $this->read_error( $code, $data );
        }

        return is_array( $data ) ? $data : array();
    }

    /**
     * The reason a provider gives for an error.
     *
     * @param int   $code HTTP status.
     * @param mixed $data Decoded answer.
     * @return WP_Error
     */
    public function read_error( $code, $data ) {
        // Most providers use error.message, some only message
        $msg = isset( $data['error']['message'] ) ? $data['error']['message'] : ( isset( $data['message'] ) ? $data['message'] : '' );
        if ( ! is_string( $msg ) || $msg === '' ) {
            /* translators: %s: AI provider name */
            $msg = sprintf( __( '%s API error', 'authyo-chatlead' ), $this->name );
        }
        return new WP_Error( 'ai_api_error', $msg . " (HTTP $code)", array( 'status' => $code ) );
    }
}
