<?php
/**
 * Shared AI Utilities.
 *
 * Centralizes common helper methods used by the REST controller,
 * streaming module, and other AI components to eliminate code duplication.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Utils {

    /**
     * Decrypt an AES-256-CBC encrypted API key.
     *
     * Supports both the current format (base64-encoded IV) and the legacy
     * format (raw binary IV from before v1.1.0).
     *
     * @param string $encrypted The encrypted key (base64-encoded ciphertext::IV).
     * @return string|false The decrypted key, or false on failure.
     */
    public static function decrypt_key( $encrypted ) {
        if ( empty( $encrypted ) ) {
            return false;
        }

        $decoded = base64_decode( $encrypted );
        $parts   = explode( '::', $decoded, 2 );

        if ( count( $parts ) !== 2 ) {
            return false;
        }

        $key = substr( hash( 'sha256', wp_salt( 'auth' ), true ), 0, 32 );

        // Try new format first: IV is base64-encoded separately
        $iv        = base64_decode( $parts[1] );
        $iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );

        if ( strlen( $iv ) === $iv_length ) {
            $result = openssl_decrypt( $parts[0], 'aes-256-cbc', $key, 0, $iv );
            if ( $result !== false ) {
                return $result;
            }
        }

        // Fallback: try raw binary IV (old format before v1.1.0)
        $raw_iv = $parts[1];
        if ( strlen( $raw_iv ) === $iv_length ) {
            $result = openssl_decrypt( $parts[0], 'aes-256-cbc', $key, 0, $raw_iv );
            if ( $result !== false ) {
                return $result;
            }
        }

        return false;
    }

    /**
     * Get the real visitor IP address, accounting for proxies and CDNs.
     *
     * Checks common proxy headers in priority order:
     * Cloudflare > X-Forwarded-For > X-Real-IP > REMOTE_ADDR.
     *
     * @return string A valid IP address, or 'unknown' if none found.
     */
    public static function get_visitor_ip() {
        // Use REMOTE_ADDR by default (safest, not spoofable).
        // Only trust proxy headers if explicitly configured via filter.
        $trust_proxy = apply_filters( 'authyo_chatlead_trust_proxy_headers', false );

        if ( $trust_proxy ) {
            $headers = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
            foreach ( $headers as $header ) {
                if ( ! empty( $_SERVER[ $header ] ) ) {
                    $ip = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
                    // X-Forwarded-For may contain multiple IPs; take the first (client IP)
                    if ( strpos( $ip, ',' ) !== false ) {
                        $ip = trim( explode( ',', $ip )[0] );
                    }
                    if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                        return $ip;
                    }
                }
            }
        }

        if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
            if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                return $ip;
            }
        }

        return 'unknown';
    }

    /**
     * Rate limiting per IP using WordPress transients.
     *
     * @param string $action       Action identifier (used in transient key).
     * @param int    $max_attempts Maximum attempts allowed within the window.
     * @param int    $window       Time window in minutes.
     * @return true|WP_Error True if allowed, WP_Error if rate limited.
     */
    public static function check_rate_limit( $action, $max_attempts = 20, $window = 5 ) {
        $ip    = self::get_visitor_ip();
        $key   = 'authyo_rl_' . $action . '_' . md5( $ip );
        $count = (int) get_transient( $key );

        if ( $count >= $max_attempts ) {
            return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again later.', 'authyo-chatlead' ), array( 'status' => 429 ) );
        }

        set_transient( $key, $count + 1, $window * MINUTE_IN_SECONDS );
        return true;
    }

    /**
     * Instantiate the configured AI provider.
     *
     * @param string $slug    Provider slug (openai, claude, gemini, etc.).
     * @param string $api_key Decrypted API key.
     * @param string $model   Model name.
     * @return Authyo_AI_Provider The provider instance.
     */
    public static function create_provider( $slug, $api_key, $model ) {
        switch ( $slug ) {
            case 'claude':
                return new Authyo_AI_Claude( $api_key, $model );
            case 'gemini':
                return new Authyo_AI_Gemini( $api_key, $model );
            case 'mistral':
                return new Authyo_AI_Mistral( $api_key, $model );
            case 'deepseek':
                return new Authyo_AI_DeepSeek( $api_key, $model );
            case 'groq':
                return new Authyo_AI_Groq( $api_key, $model );
            case 'cohere':
                return new Authyo_AI_Cohere( $api_key, $model );
            case 'openai':
            default:
                return new Authyo_AI_OpenAI( $api_key, $model );
        }
    }

    /**
     * Get the configured and decrypted AI provider instance.
     *
     * Reads provider, API key, and model from options, decrypts the key,
     * and returns the provider or a WP_Error if not configured.
     *
     * @return Authyo_AI_Provider|WP_Error The provider instance or error.
     */
    public static function get_configured_provider() {
        $provider_slug = get_option( 'authyo_ai_provider', 'openai' );
        $api_key       = self::decrypt_key( get_option( 'authyo_ai_api_key', '' ) );
        $model         = get_option( 'authyo_ai_model', '' );

        if ( empty( $api_key ) ) {
            return new WP_Error( 'not_configured', __( 'AI API key not configured.', 'authyo-chatlead' ) );
        }

        return self::create_provider( $provider_slug, $api_key, $model );
    }
}
