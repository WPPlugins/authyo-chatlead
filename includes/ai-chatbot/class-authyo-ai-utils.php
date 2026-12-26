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
     * @param string $encrypted The encrypted key (base64-encoded ciphertext::IV).
     * @return string|false The decrypted key, or false on failure.
     */
    public static function decrypt_key( $encrypted ) {
        if ( empty( $encrypted ) ) {
            return false;
        }

        $decoded = base64_decode( $encrypted );
        $parts   = explode( '::', $decoded, 2 );

        if ( count( $parts ) !== 2 || ! self::can_encrypt() ) {
            return false;
        }

        // The IV is 16 raw bytes; some old versions saved it base64-encoded
        $iv = strlen( $parts[1] ) === 16 ? $parts[1] : base64_decode( $parts[1] );
        if ( strlen( $iv ) !== 16 ) {
            return false;
        }

        // The second key was used before 1.0.4
        foreach ( array( self::get_cipher_key(), wp_salt( 'auth' ) ) as $key ) {
            $result = openssl_decrypt( $parts[0], 'aes-256-cbc', $key, 0, $iv );
            if ( $result !== false ) {
                return $result;
            }
        }

        return false;
    }

    /**
     * Encrypt a key or secret before it is saved.
     *
     * @param string $value Plain text.
     * @return string|false Text for the database, or false when the server has no OpenSSL.
     */
    public static function encrypt( $value ) {
        if ( ! self::can_encrypt() ) {
            return false;
        }
        $iv        = random_bytes( 16 );
        $encrypted = openssl_encrypt( $value, 'aes-256-cbc', self::get_cipher_key(), 0, $iv );
        return $encrypted === false ? false : base64_encode( $encrypted . '::' . $iv );
    }

    /**
     * Whether this server can save keys safely.
     *
     * @return bool
     */
    public static function can_encrypt() {
        return function_exists( 'openssl_encrypt' );
    }

    /**
     * Message for a server that cannot encrypt.
     *
     * @return string
     */
    public static function get_no_encryption_message() {
        return __( 'The key was not saved, because this server has no OpenSSL to encrypt it. Please ask your hosting company to turn on the PHP extension "openssl".', 'authyo-chatlead' );
    }

    /**
     * Encryption key of this site.
     *
     * @return string 32 bytes.
     */
    private static function get_cipher_key() {
        return hash( 'sha256', wp_salt( 'auth' ), true );
    }

    /**
     * Whether there is a key for the chosen AI provider.
     *
     * A key is only ever sent to the provider it was entered for.
     *
     * @return bool
     */
    public static function has_ai_key() {
        $provider = get_option( 'authyo_ai_provider', 'openai' );
        return self::decrypt_key( get_option( 'authyo_ai_api_key', '' ) ) && get_option( 'authyo_ai_key_provider', $provider ) === $provider;
    }

    /**
     * Whether a key or secret is saved but can no longer be read. This happens when the
     * security keys in wp-config.php change, for example when a site is moved.
     *
     * @param string $option Option with the encrypted value.
     * @return bool
     */
    public static function is_unreadable( $option ) {
        $saved = get_option( $option, '' );
        return $saved && self::decrypt_key( $saved ) === false;
    }

    /**
     * Lower case, also on servers without the PHP extension mbstring.
     *
     * @param string $text Text.
     * @return string
     */
    public static function lower( $text ) {
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text ) : strtolower( (string) $text );
    }

    /**
     * sanitize_text_field() that leaves "budget < 500 & more" as typed. WordPress would save
     * "budget &lt; 500 &amp; more", and "price%20list.pdf" as "pricelist.pdf", which breaks links.
     * Nothing in the result can be the start of an HTML tag.
     *
     * @param string $text      Text.
     * @param bool   $multiline Keep line breaks.
     * @return string
     */
    public static function clean_text( $text, $multiline = false ) {
        $mark = "\u{E000}"; // A character without a meaning takes the place of a "<" that starts no tag
        $code = "\u{E001}"; // The same for a "%" in codes such as %20
        $text = str_replace( array( $mark, $code ), '', is_scalar( $text ) ? (string) $text : '' );
        $text = preg_replace( '/%(?=[a-f0-9]{2})/i', $code, $text );
        $text = preg_replace( '/<(?![a-z\/!?])/i', $mark, $text );
        $text = $multiline ? sanitize_textarea_field( $text ) : sanitize_text_field( $text );
        // Cleaning can bring other characters next to it, so check again
        $text = preg_replace( "/{$mark}(?=(?:{$mark})*[a-z\/!?])/i", '&lt;', $text );
        return str_replace( array( $mark, $code ), array( '<', '%' ), $text );
    }

    /**
     * clean_text() that keeps line breaks.
     *
     * @param string $text Text.
     * @return string
     */
    public static function clean_lines( $text ) {
        return self::clean_text( $text, true );
    }

    /**
     * The extra answers of a lead, with a readable name for the ones the plugin adds itself.
     *
     * @param string $json Column meta_json of a lead.
     * @return array[] List of array( label, value ).
     */
    public static function get_extra_answers( $json ) {
        $meta = json_decode( (string) $json, true );
        $meta = is_array( $meta ) ? $meta : array();
        $own  = array( 'AI Question' => __( 'Question to the AI', 'authyo-chatlead' ) );
        if ( isset( $meta['source'], $meta['form_id'] ) ) {
            $own['source']  = __( 'Form plugin', 'authyo-chatlead' );
            $own['form_id'] = __( 'Form number', 'authyo-chatlead' );
            $names          = array( 'cf7' => 'Contact Form 7', 'wpforms' => 'WPForms' );
            $meta['source'] = is_string( $meta['source'] ) && isset( $names[ $meta['source'] ] ) ? $names[ $meta['source'] ] : $meta['source'];
        }
        $answers = array();
        foreach ( $meta as $label => $value ) {
            $answers[] = array( isset( $own[ $label ] ) ? $own[ $label ] : (string) $label, is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
        }
        return $answers;
    }

    /**
     * Name of the site as plain text: "Tom & Co", not "Tom &amp; Co".
     *
     * @return string
     */
    public static function get_site_name() {
        return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    }

    /**
     * Remember which provider a newly saved key is for. An error of the old key no longer counts.
     */
    public static function remember_key_provider() {
        update_option( 'authyo_ai_key_provider', get_option( 'authyo_ai_provider', 'openai' ) );
        self::set_last_error( null );
    }

    /**
     * Whether all Authyo keys for sending codes are saved.
     *
     * @return bool
     */
    public static function has_otp_keys() {
        return get_option( 'authyo_chatlead_app_id' ) && get_option( 'authyo_chatlead_client_id' ) && self::decrypt_key( get_option( 'authyo_chatlead_client_secret', '' ) );
    }

    /**
     * Address ranges of Cloudflare (https://www.cloudflare.com/ips/).
     */
    const CLOUDFLARE_RANGES = array(
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    );

    /**
     * Get the visitor's IP address.
     *
     * Proxy headers can be faked, so they are only used when the connection really
     * comes from a proxy: one on the local network, or Cloudflare. Sites behind
     * another proxy can turn them on with the authyo_chatlead_trust_proxy_headers filter.
     *
     * @return string A valid IP address, or 'unknown' if none found.
     */
    public static function get_visitor_ip() {
        $ip        = self::server_ip( 'REMOTE_ADDR' );
        $forwarded = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
        $forwarded = array_map( 'trim', explode( ',', $forwarded ) );

        if ( apply_filters( 'authyo_chatlead_trust_proxy_headers', false ) ) {
            $first = filter_var( $forwarded[0], FILTER_VALIDATE_IP ) ? $forwarded[0] : '';
            foreach ( array( self::server_ip( 'HTTP_CF_CONNECTING_IP' ), $first, self::server_ip( 'HTTP_X_REAL_IP' ), $ip ) as $found ) {
                if ( $found ) {
                    return $found;
                }
            }
            return 'unknown';
        }

        // Local proxy: use the last public address, the one the proxy itself added
        $public = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if ( $ip && ! filter_var( $ip, FILTER_VALIDATE_IP, $public ) ) {
            foreach ( array_reverse( $forwarded ) as $candidate ) {
                if ( filter_var( $candidate, FILTER_VALIDATE_IP, $public ) ) {
                    $ip = $candidate;
                    break;
                }
            }
        }

        $visitor = self::server_ip( 'HTTP_CF_CONNECTING_IP' );
        if ( $ip && $visitor && self::ip_in_ranges( $ip, self::CLOUDFLARE_RANGES ) ) {
            return $visitor;
        }

        return $ip ? $ip : 'unknown';
    }

    /**
     * A valid IP address from a server variable, or an empty string.
     *
     * @param string $name Key in $_SERVER.
     * @return string
     */
    private static function server_ip( $name ) {
        $ip = isset( $_SERVER[ $name ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) ) : '';
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    /**
     * Whether an IP address is inside one of the given CIDR ranges.
     *
     * @param string   $ip     Valid IPv4 or IPv6 address.
     * @param string[] $ranges Ranges such as 10.0.0.0/8.
     * @return bool
     */
    private static function ip_in_ranges( $ip, $ranges ) {
        $ip = inet_pton( $ip );
        foreach ( $ranges as $range ) {
            list( $start, $bits ) = explode( '/', $range );
            $start = inet_pton( $start );
            if ( strlen( $start ) !== strlen( $ip ) ) {
                continue;
            }
            $bytes = intdiv( (int) $bits, 8 );
            $rest  = (int) $bits % 8;
            $mask  = 0xff << ( 8 - $rest ) & 0xff;
            if ( substr( $ip, 0, $bytes ) === substr( $start, 0, $bytes )
                && ( ! $rest || ( ord( $ip[ $bytes ] ) & $mask ) === ( ord( $start[ $bytes ] ) & $mask ) ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Wait until no other request does the same thing. Where the database cannot lock,
     * the work simply goes on.
     *
     * @param string $name What is locked.
     * @return string Name for unlock().
     */
    public static function lock( $name ) {
        global $wpdb;
        $lock = 'authyo_' . md5( DB_NAME . $wpdb->prefix . $name );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no function for locks
        $wpdb->query( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) );
        return $lock;
    }

    public static function unlock( $lock ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no function for locks
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }

    /**
     * Count one attempt under a transient key.
     *
     * The time window starts at the first attempt and is not extended by later ones.
     *
     * @param string $key          Transient key.
     * @param int    $max_attempts Maximum attempts allowed within the window.
     * @param int    $window       Time window in minutes.
     * @param bool   $get_count    Return the number of attempts, not true.
     * @return true|int|WP_Error True if allowed, WP_Error if rate limited.
     */
    public static function hit_limit( $key, $max_attempts, $window, $get_count = false ) {
        $lock    = self::lock( $key ); // Many requests at the same moment are counted one by one
        $seconds = $window * MINUTE_IN_SECONDS;
        $saved   = get_transient( $key );
        $count   = is_array( $saved ) && isset( $saved['count'] ) ? (int) $saved['count'] : (int) ( is_scalar( $saved ) ? $saved : 0 );
        $ends    = is_array( $saved ) && isset( $saved['ends'] ) ? (int) $saved['ends'] : time() + $seconds;

        if ( $ends <= time() ) {
            $count = 0;
            $ends  = time() + $seconds;
        }
        if ( $count >= $max_attempts ) {
            self::unlock( $lock );
            return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again later.', 'authyo-chatlead' ), array( 'status' => 429 ) );
        }

        set_transient( $key, array( 'count' => $count + 1, 'ends' => $ends ), max( 1, $ends - time() ) );
        self::unlock( $lock );
        return $get_count ? $count + 1 : true;
    }

    /**
     * Earlier messages sent by the browser, cleaned and limited in number and size.
     *
     * Leading bot messages (the welcome text) are dropped: they carry no question,
     * and a visitor could use them to plant false information.
     *
     * @param mixed $history Raw list of { role, content }.
     * @return array
     */
    public static function clean_history( $history ) {
        $clean = array();
        foreach ( is_array( $history ) ? array_slice( $history, -10 ) : array() as $msg ) {
            if ( ! is_array( $msg ) || ! isset( $msg['role'], $msg['content'] ) || ! is_string( $msg['content'] )
                || ! in_array( $msg['role'], array( 'user', 'assistant' ), true ) ) {
                continue;
            }
            if ( ! $clean && $msg['role'] === 'assistant' ) {
                continue;
            }
            $content = mb_substr( sanitize_textarea_field( $msg['content'] ), 0, 2000 );
            if ( $content !== '' ) {
                $clean[] = array( 'role' => $msg['role'], 'content' => $content );
            }
        }
        return $clean;
    }

    /**
     * The AI providers with their name, the page where a key is made, and their models.
     *
     * @return array slug => array( name, link, models )
     */
    public static function get_providers() {
        $providers = array(
            'openai'   => array( 'OpenAI (ChatGPT)', 'https://platform.openai.com/api-keys' ),
            'claude'   => array( 'Claude (Anthropic)', 'https://console.anthropic.com/settings/keys' ),
            'gemini'   => array( 'Google Gemini', 'https://aistudio.google.com/apikey' ),
            'mistral'  => array( 'Mistral AI', 'https://console.mistral.ai/api-keys/' ),
            'deepseek' => array( 'DeepSeek', 'https://platform.deepseek.com/api_keys' ),
            'groq'     => array( 'Groq', 'https://console.groq.com/keys' ),
            'cohere'   => array( 'Cohere', 'https://dashboard.cohere.com/api-keys' ),
        );
        foreach ( $providers as $slug => $info ) {
            $providers[ $slug ] = array(
                'name'   => $info[0],
                'link'   => $info[1],
                'models' => self::create_provider( $slug, '', '' )->get_available_models(),
            );
        }
        return $providers;
    }

    /**
     * Ask a provider for one short answer, without saving anything.
     *
     * @param string $slug  Provider.
     * @param string $key   Key as typed, or '' to use the saved one.
     * @param string $model Model.
     * @return true|WP_Error
     */
    public static function test_provider( $slug, $key, $model ) {
        if ( ! array_key_exists( $slug, self::get_providers() ) ) {
            return new WP_Error( 'unknown_provider', __( 'Please choose an AI provider.', 'authyo-chatlead' ) );
        }
        $use_saved = $key === '' && get_option( 'authyo_ai_key_provider' ) === $slug;
        if ( $use_saved ) {
            $key = (string) self::decrypt_key( get_option( 'authyo_ai_api_key', '' ) );
        }
        if ( $key === '' ) {
            return new WP_Error( 'no_key', __( 'Please enter the API key of this provider first.', 'authyo-chatlead' ) );
        }

        $provider = self::create_provider( $slug, $key, $model );
        $reply    = $provider->chat(
            array( array( 'role' => 'user', 'content' => 'Say hello.' ) ),
            'Answer with one short word.',
            array( 'max_tokens' => 100, 'temperature' => 0 )
        );
        Authyo_AI_Chat_Handler::log_provider_usage( $provider, 'test' );
        if ( is_wp_error( $reply ) ) {
            return $reply;
        }
        if ( $use_saved && get_option( 'authyo_ai_provider', 'openai' ) === $slug && get_option( 'authyo_ai_model', '' ) === $model ) {
            self::set_last_error( null ); // What visitors use works again
        }
        return true;
    }

    /**
     * Remember the last problem with the AI, so the owner sees it on the dashboard.
     *
     * @param WP_Error|null $error Null when the AI answered.
     */
    public static function set_last_error( $error ) {
        if ( $error ) {
            update_option( 'authyo_ai_last_error', array(
                'time'    => time(),
                'message' => mb_substr( sanitize_text_field( $error->get_error_message() ), 0, 500 ),
            ) );
        } elseif ( get_option( 'authyo_ai_last_error' ) ) {
            delete_option( 'authyo_ai_last_error' );
        }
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
        $api_key       = self::has_ai_key() ? self::decrypt_key( get_option( 'authyo_ai_api_key', '' ) ) : '';
        $model         = get_option( 'authyo_ai_model', '' );

        if ( empty( $api_key ) ) {
            return new WP_Error( 'not_configured', __( 'AI API key not configured.', 'authyo-chatlead' ) );
        }

        return self::create_provider( $provider_slug, $api_key, $model );
    }
}
