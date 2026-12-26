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

    protected $name          = 'Claude (Anthropic)';
    protected $slug          = 'claude';
    protected $default_model = 'claude-haiku-5-5';

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'claude-haiku-5-5' => 'Claude Haiku 5.5 (Fast, affordable)',
            'claude-sonnet-5-6' => 'Claude Sonnet 5.6 (Balanced)',
            'claude-opus-5-6' => 'Claude Opus 5.6 (Most capable)',
            'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5 (Older)',
            'claude-sonnet-4-6' => 'Claude Sonnet 4.6 (Older)',
            'claude-opus-4-6' => 'Claude Opus 4.6 (Older)',
        );
    }

    /**
     * The 5.x models do not take a temperature. Haiku can answer without thinking first;
     * the others always think, and thinking counts as answer length, so they get extra room.
     */
    protected function build_request( $messages, $system_prompt, $max_tokens, $temperature ) {
        $body = array(
            'model'      => $this->model,
            'messages'   => $messages,
            'max_tokens' => $max_tokens,
        );

        if ( in_array( $this->model, array( 'claude-haiku-4-5-20251001', 'claude-sonnet-4-6', 'claude-opus-4-6' ), true ) ) {
            $body['temperature'] = min( 1, $temperature ); // Highest value Claude accepts
        } elseif ( $this->model === 'claude-haiku-5-5' ) {
            $body['thinking'] = array( 'type' => 'disabled' );
        } else {
            $body['output_config'] = array( 'effort' => 'low' );
            $body['max_tokens']   += 2048;
        }

        if ( ! empty( $system_prompt ) ) {
            $body['system'] = $system_prompt;
        }

        return array(
            'url'     => 'https://api.anthropic.com/v1/messages', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5
            'headers' => array(
                'x-api-key'         => $this->api_key,
                'anthropic-version' => '2023-06-01',
            ),
            'body'    => $body,
        );
    }

    protected function read_reply( $response ) {
        return $this->join_text( isset( $response['content'] ) ? $response['content'] : '' );
    }

    protected function read_usage( $response ) {
        return isset( $response['usage']['input_tokens'], $response['usage']['output_tokens'] )
            ? array( $response['usage']['input_tokens'], $response['usage']['output_tokens'] )
            : null;
    }

    public function can_stream() {
        return true;
    }

    public function read_stream_event( $event ) {
        $type = isset( $event['type'] ) ? $event['type'] : '';
        if ( $type === 'message_start' && isset( $event['message'] ) ) {
            $this->set_usage( $this->read_usage( $event['message'] ) );
        } elseif ( $type === 'message_delta' && isset( $event['usage']['output_tokens'] ) ) {
            $this->set_usage( array( $this->last_usage ? $this->last_usage['prompt_tokens'] : 0, $event['usage']['output_tokens'] ) );
        } elseif ( $type === 'content_block_delta' && isset( $event['delta']['text'] ) ) {
            return $event['delta']['text'];
        }
        return '';
    }
}
