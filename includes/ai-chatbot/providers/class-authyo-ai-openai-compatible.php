<?php
/**
 * Shared code for providers that use the OpenAI chat format.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class Authyo_AI_OpenAI_Compatible extends Authyo_AI_Provider {

    /**
     * Address for chat requests.
     *
     * @var string
     */
    protected $url;

    /**
     * Fields that differ per provider and model: token limit, temperature, reasoning.
     *
     * @param int   $max_tokens  Longest answer, in tokens.
     * @param float $temperature Temperature from the settings.
     * @return array
     */
    abstract protected function get_model_fields( $max_tokens, $temperature );

    protected function build_request( $messages, $system_prompt, $max_tokens, $temperature ) {
        if ( ! empty( $system_prompt ) ) {
            array_unshift( $messages, array( 'role' => 'system', 'content' => $system_prompt ) );
        }
        return array(
            'url'     => $this->url,
            'headers' => array( 'Authorization' => 'Bearer ' . $this->api_key ),
            'body'    => array( 'model' => $this->model, 'messages' => $messages ) + $this->get_model_fields( $max_tokens, $temperature ),
        );
    }

    protected function read_reply( $response ) {
        return $this->join_text( isset( $response['choices'][0]['message']['content'] ) ? $response['choices'][0]['message']['content'] : '' );
    }

    protected function read_usage( $response ) {
        return isset( $response['usage']['prompt_tokens'], $response['usage']['completion_tokens'] )
            ? array( $response['usage']['prompt_tokens'], $response['usage']['completion_tokens'] )
            : null;
    }

    public function can_stream() {
        return true;
    }

    public function get_stream_request( $messages, $system_prompt, $options ) {
        $request = parent::get_stream_request( $messages, $system_prompt, $options );
        if ( ! is_wp_error( $request ) ) {
            $request['body']['stream_options'] = array( 'include_usage' => true );
        }
        return $request;
    }

    public function read_stream_event( $event ) {
        $this->set_usage( $this->read_usage( $event ) );
        return $this->join_text( isset( $event['choices'][0]['delta']['content'] ) ? $event['choices'][0]['delta']['content'] : '' );
    }
}
