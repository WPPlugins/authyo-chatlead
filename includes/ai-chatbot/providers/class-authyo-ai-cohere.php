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

    protected $name          = 'Cohere';
    protected $slug          = 'cohere';
    protected $default_model = 'command-r-08-2024';

    protected $replaced_models = array(
        'command-a-08-2025' => 'command-a-03-2025',
        'command-light' => 'command-r-08-2024',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'command-r-08-2024' => 'Command R (Balanced)',
            'command-r7b-12-2024' => 'Command R7B (Fastest, cheapest)',
            'command-r-plus-08-2024' => 'Command R+ (Powerful)',
            'command-a-03-2025' => 'Command A (Most capable)',
        );
    }

    protected function build_request( $messages, $system_prompt, $max_tokens, $temperature ) {
        if ( ! empty( $system_prompt ) ) {
            array_unshift( $messages, array( 'role' => 'system', 'content' => $system_prompt ) );
        }
        return array(
            'url'     => 'https://api.cohere.com/v2/chat', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5
            'headers' => array( 'Authorization' => 'Bearer ' . $this->api_key ),
            'body'    => array(
                'model'       => $this->model,
                'messages'    => $messages,
                'max_tokens'  => $max_tokens,
                'temperature' => min( 1, $temperature ),
            ),
        );
    }

    protected function read_reply( $response ) {
        return $this->join_text( isset( $response['message']['content'] ) ? $response['message']['content'] : '' );
    }

    protected function read_usage( $response ) {
        return isset( $response['usage']['tokens']['input_tokens'], $response['usage']['tokens']['output_tokens'] )
            ? array( $response['usage']['tokens']['input_tokens'], $response['usage']['tokens']['output_tokens'] )
            : null;
    }
}
