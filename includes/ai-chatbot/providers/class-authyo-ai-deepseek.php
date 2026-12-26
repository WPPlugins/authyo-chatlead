<?php
/**
 * DeepSeek Provider implementation.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_DeepSeek extends Authyo_AI_OpenAI_Compatible {

    protected $name          = 'DeepSeek';
    protected $slug          = 'deepseek';
    protected $default_model = 'deepseek-flash';
    protected $url           = 'https://api.deepseek.com/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5

    protected $replaced_models = array(
        'deepseek-chat' => 'deepseek-flash',
        'deepseek-reasoner' => 'deepseek-flash',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'deepseek-flash' => 'DeepSeek Flash (Fast, affordable)',
            'deepseek-v4-pro' => 'DeepSeek V4 Pro (Most capable)',
        );
    }

    /**
     * Thinking is on by default at DeepSeek; a chat needs the answer without that wait.
     */
    protected function get_model_fields( $max_tokens, $temperature ) {
        return array(
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
            'thinking'    => array( 'type' => 'disabled' ),
        );
    }
}
