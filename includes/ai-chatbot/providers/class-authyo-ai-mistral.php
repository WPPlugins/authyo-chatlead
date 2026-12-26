<?php
/**
 * Mistral AI Provider implementation.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Mistral extends Authyo_AI_OpenAI_Compatible {

    protected $name          = 'Mistral AI';
    protected $slug          = 'mistral';
    protected $default_model = 'mistral-small-latest';
    protected $url           = 'https://api.mistral.ai/v1/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5

    protected $replaced_models = array(
        'mistral-large-latest' => 'mistral-large-4-0',
        'open-mistral-nemo' => 'ministral-8b-latest',
        'codestral-latest' => 'mistral-small-latest',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'mistral-small-latest' => 'Mistral Small (Fast, affordable)',
            'ministral-8b-latest' => 'Ministral 8B (Cheapest)',
            'mistral-medium-latest' => 'Mistral Medium (Older, ends April 2027)',
            'mistral-large-4-0' => 'Mistral Large 4 (Most capable)',
        );
    }

    /**
     * Large 4 always thinks first, and thinking counts as answer length, so it gets extra room.
     */
    protected function get_model_fields( $max_tokens, $temperature ) {
        $fields = array(
            'max_tokens'  => $max_tokens,
            'temperature' => min( 1.5, $temperature ), // Highest value Mistral accepts
        );
        if ( $this->model === 'mistral-large-4-0' ) {
            $fields['max_tokens']      += 2048;
            $fields['reasoning_effort'] = 'low';
        } elseif ( $this->model === 'mistral-small-latest' ) {
            $fields['reasoning_effort'] = 'none';
        }
        return $fields;
    }

    /**
     * Mistral sends the token counts without being asked, and refuses unknown fields.
     */
    public function get_stream_request( $messages, $system_prompt, $options ) {
        $request = parent::get_stream_request( $messages, $system_prompt, $options );
        if ( ! is_wp_error( $request ) ) {
            unset( $request['body']['stream_options'] );
        }
        return $request;
    }
}
