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

class Authyo_AI_OpenAI extends Authyo_AI_OpenAI_Compatible {

    protected $name          = 'OpenAI';
    protected $slug          = 'openai';
    protected $default_model = 'gpt-6-luna';
    protected $url           = 'https://api.openai.com/v1/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5

    protected $replaced_models = array(
        'gpt-4o-mini' => 'gpt-6-luna',
        'gpt-4o' => 'gpt-6-luna',
        'gpt-4.1-nano' => 'gpt-6-luna',
        'gpt-4.1-mini' => 'gpt-6-luna',
        'gpt-4.1' => 'gpt-6-luna',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'gpt-6-luna' => 'GPT-6 Luna (Fast, affordable)',
            'gpt-6.1-terra' => 'GPT-6.1 Terra (Balanced)',
            'gpt-6.2-sol' => 'GPT-6.2 Sol (Powerful)',
            'gpt-6.3-astra' => 'GPT-6.3 Astra (Most capable)',
        );
    }

    /**
     * These models do not take a temperature. Sol and Astra always think first,
     * and thinking counts as answer length, so they get extra room.
     */
    protected function get_model_fields( $max_tokens, $temperature ) {
        $thinks = in_array( $this->model, array( 'gpt-6.2-sol', 'gpt-6.3-astra' ), true );
        return array(
            'max_completion_tokens' => $max_tokens + ( $thinks ? 2048 : 0 ),
            'reasoning_effort'      => $thinks ? 'low' : 'none',
        );
    }
}
