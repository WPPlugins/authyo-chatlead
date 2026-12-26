<?php
/**
 * Google Gemini Provider implementation.
 *
 * Uses the Google Generative AI REST API.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot/providers
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Gemini extends Authyo_AI_Provider {

    protected $name          = 'Google Gemini';
    protected $slug          = 'gemini';
    protected $default_model = 'gemini-3.5-flash-lite';

    protected $replaced_models = array(
        'gemini-2.0-flash' => 'gemini-3.5-flash-lite',
        'gemini-2.0-flash-lite' => 'gemini-3.5-flash-lite',
        'gemini-2.5-flash' => 'gemini-3.5-flash-lite',
        'gemini-2.5-pro' => 'gemini-3.8-flash',
    );

    /**
     * Get available models. The first one is used when the provider is chosen.
     *
     * @return array
     */
    public function get_available_models() {
        return array(
            'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (Fast, affordable)',
            'gemini-3.8-flash' => 'Gemini 3.8 Flash (Balanced)',
            'gemini-4-carbon' => 'Gemini 4 Carbon (Most capable)',
        );
    }

    /**
     * These models ignore the temperature. They cannot fully switch thinking off, and
     * thinking counts as answer length, so there is extra room.
     */
    protected function build_request( $messages, $system_prompt, $max_tokens, $temperature ) {
        $contents = array();
        foreach ( $messages as $msg ) {
            $contents[] = array(
                'role'  => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => array( array( 'text' => $msg['content'] ) ),
            );
        }

        $body = array(
            'contents'         => $contents,
            'generationConfig' => array(
                'maxOutputTokens' => $max_tokens + 2048,
                'thinkingConfig'  => array( 'thinkingLevel' => $this->model === 'gemini-3.5-flash-lite' ? 'minimal' : 'low' ),
            ),
        );

        if ( ! empty( $system_prompt ) ) {
            $body['systemInstruction'] = array( 'parts' => array( array( 'text' => $system_prompt ) ) );
        }

        return array(
            'url'     => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $this->model ) . ':generateContent', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- The site owner chooses the provider and uses their own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 5.5
            'headers' => array( 'x-goog-api-key' => $this->api_key ), // Not in the address, where logs could keep it
            'body'    => $body,
        );
    }

    protected function read_reply( $response ) {
        $text = '';
        foreach ( isset( $response['candidates'][0]['content']['parts'] ) ? $response['candidates'][0]['content']['parts'] : array() as $part ) {
            if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
                $text .= $part['text'];
            }
        }
        return $text;
    }

    protected function read_usage( $response ) {
        if ( ! isset( $response['usageMetadata']['promptTokenCount'] ) ) {
            return null;
        }
        $usage = $response['usageMetadata'] + array( 'candidatesTokenCount' => 0, 'thoughtsTokenCount' => 0 );
        return array( $usage['promptTokenCount'], $usage['candidatesTokenCount'] + $usage['thoughtsTokenCount'] );
    }
}
