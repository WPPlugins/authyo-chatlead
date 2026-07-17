<?php
/**
 * Multi-Language KB Module - Unicode keyword extraction and language detection.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Multilang {

    public function init( $loader ) {
        // Setting registration is handled by Authyo_AI_Settings::register_settings()
        // to avoid duplicate register_setting() calls.
    }

    /**
     * Check if multi-language support is enabled.
     *
     * @return bool
     */
    public static function is_enabled() {
        return (bool) get_option( 'authyo_ai_multilang_enabled', false );
    }

    /**
     * Extract keywords from text with Unicode support.
     * Replaces the ASCII-only extraction in the KB class.
     *
     * @param string $text The text to extract keywords from.
     * @return array Array of keywords.
     */
    public static function extract_keywords_unicode( $text ) {
        $text = mb_strtolower( trim( $text ) );

        // Split on whitespace and punctuation (Unicode-aware)
        $words = preg_split( '/[\s\p{P}]+/u', $text );

        // English stop words (basic set)
        $stop_words = array(
            'a', 'an', 'the', 'is', 'it', 'in', 'on', 'at', 'to', 'of', 'for',
            'and', 'or', 'but', 'not', 'with', 'this', 'that', 'from', 'by',
            'are', 'was', 'were', 'be', 'been', 'have', 'has', 'had',
            'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may',
            'can', 'what', 'which', 'who', 'how', 'when', 'where', 'why',
            'i', 'me', 'my', 'we', 'our', 'you', 'your', 'he', 'she', 'they',
            'them', 'his', 'her', 'its', 'their', 'about', 'up', 'out', 'if',
        );

        $keywords = array();
        foreach ( $words as $word ) {
            $word = trim( $word );
            if ( mb_strlen( $word ) < 2 ) {
                continue;
            }
            // Skip stop words for Latin text
            if ( preg_match( '/^[a-z]+$/', $word ) && in_array( $word, $stop_words, true ) ) {
                continue;
            }
            $keywords[] = $word;
        }

        return array_unique( $keywords );
    }

    /**
     * Detect the visitor's preferred language from the Accept-Language header.
     *
     * @return string Two-letter language code (e.g., 'en', 'fr', 'ar').
     */
    public static function get_visitor_language() {
        if ( empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
            return 'en';
        }

        $accept = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) );
        // Parse the first language preference
        $parts = explode( ',', $accept );
        $lang  = explode( ';', $parts[0] );
        $code  = trim( $lang[0] );

        // Return 2-letter code
        if ( strpos( $code, '-' ) !== false ) {
            $code = explode( '-', $code )[0];
        }

        return strtolower( $code );
    }

    /**
     * Detect if text contains non-Latin characters (CJK, Arabic, Cyrillic, etc.).
     *
     * @param string $text The text to check.
     * @return bool
     */
    public static function is_non_latin( $text ) {
        // Check for CJK, Arabic, Cyrillic, Devanagari, Thai, Korean characters
        return (bool) preg_match( '/[\p{Han}\p{Arabic}\p{Cyrillic}\p{Devanagari}\p{Thai}\p{Hangul}]/u', $text );
    }
}
