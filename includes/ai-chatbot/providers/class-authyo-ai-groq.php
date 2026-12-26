<?php
/**
 * Groq Provider implementation.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Groq extends Authyo_AI_OpenAI_Compatible {

    protected $name          = 'Groq';
    protected $slug          = 'groq';
    protected $default_model = 'openai/gpt-oss-120b';
    protected $url           = 'https://api.groq.com/openai/v1/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5

    protected $replaced_models = array(
        'llama-3.3-70b-versatile' => 'openai/gpt-oss-120b',
        'llama-3.1-8b-instant' => 'openai/gpt-oss-20b',
        'gemma2-9b-it' => 'openai/gpt-oss-20b',
        'mixtral-8x7b-32768' => 'openai/gpt-oss-120b',
        'meta-llama/llama-4-scout-17b-16e-instruct' => 'openai/gpt-oss-120b',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'openai/gpt-oss-120b' => 'GPT-OSS 120B (Most capable)',
            'openai/gpt-oss-20b' => 'GPT-OSS 20B (Fastest, cheapest)',
        );
    }

    /**
     * These models always think first. Thinking counts as answer length, so there is extra room.
     */
    protected function get_model_fields( $max_tokens, $temperature ) {
        return array(
            'max_completion_tokens' => $max_tokens + 2048,
            'temperature'           => $temperature,
            'reasoning_effort'      => 'low',
            'include_reasoning'     => false,
        );
    }
}
