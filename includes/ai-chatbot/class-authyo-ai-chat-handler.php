<?php
/**
 * AI Chat Handler.
 *
 * Builds prompts with knowledge base context, manages conversation flow,
 * and determines fallback behavior.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Chat_Handler {

    /**
     * @var Authyo_AI_Provider
     */
    private $provider;

    /**
     * @var Authyo_AI_Knowledge_Base
     */
    private $knowledge_base;

    /**
     * Constructor.
     *
     * @param Authyo_AI_Provider       $provider       The AI provider instance.
     * @param Authyo_AI_Knowledge_Base $knowledge_base The knowledge base instance.
     */
    public function __construct( $provider, $knowledge_base ) {
        $this->provider       = $provider;
        $this->knowledge_base = $knowledge_base;
    }

    /**
     * Process a chat message and return the AI response.
     *
     * @param string $user_message  The user's question.
     * @param array  $history       Previous messages in this session [{role, content}, ...].
     * @return array {
     *     @type string $reply       The AI's response text.
     *     @type bool   $from_kb     Whether the answer came from knowledge base.
     *     @type bool   $is_fallback Whether this is a fallback response (no KB match).
     * }
     */
    public function handle_message( $user_message, $history = array() ) {
        $prepared = $this->prepare( $user_message, $history );
        if ( isset( $prepared['result'] ) ) {
            return $prepared['result'];
        }

        // Call the AI provider
        $reply = $this->provider->chat( $prepared['messages'], $prepared['system_prompt'], $prepared['options'] );

        // Log token usage for analytics
        self::log_provider_usage( $this->provider );

        Authyo_AI_Utils::set_last_error( is_wp_error( $reply ) ? $reply : null );
        if ( is_wp_error( $reply ) ) {
            return array(
                'reply'       => $this->get_error_message( $reply ),
                'from_kb'     => false,
                'is_fallback' => true,
                'error'       => true,
                'error_debug' => $this->get_error_debug( $reply ),
            );
        }

        return array(
            'reply'       => $reply,
            'from_kb'     => $prepared['from_kb'],
            'is_fallback' => $this->finish( $user_message, $prepared, $reply ),
            'error'       => false,
        );
    }

    /**
     * Find an answer that needs no new AI text (a fixed or saved one), or prepare the question for the AI.
     *
     * @param string $user_message The visitor's question.
     * @param array  $history      Previous messages.
     * @return array 'result' with the answer, or messages, system_prompt, options, from_kb, cache and chunk_ids.
     */
    public function prepare( $user_message, $history = array() ) {
        // ===== Step 1: Check Parameters (instant, zero tokens) =====
        $parameters = new Authyo_AI_Parameters();
        $param_match = $parameters->match( $user_message );

        if ( $param_match ) {
            $param_response = $parameters->build_response( $param_match, $user_message );

            if ( $param_response['use_ai'] && $this->provider->is_configured() ) {
                // Use AI to format the parameter value into a natural response (minimal tokens)
                $format_prompt = "You are a helpful assistant for \"" . Authyo_AI_Utils::get_site_name() . "\". "
                    . "The visitor asked: \"" . $user_message . "\"\n\n"
                    . "Answer using ONLY this information:\n" . $param_response['response'] . "\n\n"
                    . "Be concise, friendly, and natural. Do not add information beyond what is provided.";

                $reply = $this->provider->chat(
                    array( array( 'role' => 'user', 'content' => $user_message ) ),
                    $format_prompt,
                    array( 'max_tokens' => 200, 'temperature' => 0.5 )
                );

                // Log token usage for parameter formatting
                self::log_provider_usage( $this->provider, 'parameter_format' );

                if ( ! is_wp_error( $reply ) ) {
                    return array( 'result' => array(
                        'reply'       => $reply,
                        'from_kb'     => false,
                        'is_fallback' => false,
                        'error'       => false,
                        'source'      => 'parameter',
                        'param_name'  => $param_match['name'],
                    ) );
                }
                // If AI formatting fails, fall through to raw response
            }

            // Return raw parameter response (no AI call at all)
            Authyo_Module_Usage_Tracker::count_free_answer( 'parameter' );
            return array( 'result' => array(
                'reply'       => $param_response['response'],
                'from_kb'     => false,
                'is_fallback' => false,
                'error'       => false,
                'source'      => 'parameter',
                'param_name'  => $param_match['name'],
            ) );
        }

        // ===== Step 2: Search Knowledge Base =====
        $chunks = $this->knowledge_base->search( $user_message );

        $has_context = ! empty( $chunks );

        // Use saved answers only for a first question. A later answer can depend on what
        // this visitor wrote before, so it must never be shown to somebody else.
        $cache = empty( $history ) ? new Authyo_AI_Response_Cache() : null;
        $chunk_ids = array();
        foreach ( $chunks as $c ) {
            $chunk_ids[] = isset( $c['id'] ) ? (int) $c['id'] : 0;
        }
        $cached_reply = $cache ? $cache->get( $user_message, $chunk_ids ) : null;
        if ( $cached_reply !== null ) {
            // Serve cached response
            $is_fallback = self::detect_fallback( $cached_reply );
            if ( $is_fallback ) {
                ( new Authyo_AI_Fallback_Tracker() )->track( $user_message ); // Asked once more
            }
            return array( 'result' => array(
                'reply'       => $cached_reply,
                'from_kb'     => $has_context,
                'is_fallback' => $is_fallback,
                'error'       => false,
                'cached'      => true,
            ) );
        }

        // Build the system prompt
        $system_prompt = self::build_system_prompt( $chunks );

        // Build conversation messages
        $messages = array();

        // Include recent history (last 10 messages to stay within token limits)
        $recent_history = array_slice( $history, -10 );
        foreach ( $recent_history as $msg ) {
            $messages[] = array(
                'role'    => $msg['role'],
                'content' => $msg['content'],
            );
        }

        // Add the current user message
        $messages[] = array(
            'role'    => 'user',
            'content' => $user_message,
        );

        return array(
            'messages'      => $messages,
            'system_prompt' => $system_prompt,
            'options'       => array(
                'max_tokens'  => (int) get_option( 'authyo_ai_max_tokens', 1024 ),
                'temperature' => (float) get_option( 'authyo_ai_temperature', 0.7 ),
            ),
            'from_kb'       => $has_context,
            'cache'         => $cache,
            'chunk_ids'     => $chunk_ids,
        );
    }

    /**
     * Keep a new answer of the AI, and note a question it could not answer.
     *
     * @param string $user_message The visitor's question.
     * @param array  $prepared     Result of prepare().
     * @param string $reply        The AI's reply.
     * @param bool   $complete     False when the answer was cut off: it is not used again.
     * @return bool Whether the AI had no answer.
     */
    public function finish( $user_message, $prepared, $reply, $complete = true ) {
        if ( $prepared['cache'] && $complete ) {
            $prepared['cache']->set( $user_message, $prepared['chunk_ids'], $reply );
        }

        // Check if the AI indicated it couldn't find an answer
        $is_fallback = self::detect_fallback( $reply );

        // Track fallback questions for KB gap analysis
        if ( $is_fallback ) {
            $tracker = new Authyo_AI_Fallback_Tracker();
            $tracker->track( $user_message );
        }

        return $is_fallback;
    }

    /**
     * Build the system prompt with knowledge base context.
     *
     * Public so streamed answers use the same prompt.
     *
     * @param array $chunks Relevant KB chunks.
     * @return string
     */
    public static function build_system_prompt( $chunks ) {
        $site_name   = Authyo_AI_Utils::get_site_name();
        $custom_instructions = get_option( 'authyo_ai_system_instructions', '' );

        $prompt = "You are a helpful customer support assistant for \"{$site_name}\". ";
        $prompt .= "Your role is to answer visitor questions accurately and professionally.\n\n";

        // Rules
        $prompt .= "RULES:\n";
        $prompt .= "1. For greetings (hello, hi, hey, good morning, thanks, etc.), respond naturally and warmly. Ask how you can help. Do NOT use [FALLBACK] for greetings or small talk.\n";
        $prompt .= "2. For actual questions about the business/services/products, ONLY answer using the knowledge base content provided below.\n";
        $prompt .= "3. If a visitor asks a question and the answer is NOT found in the knowledge base, respond with exactly: [FALLBACK]\n";
        $prompt .= "4. Do NOT make up business-specific information, pricing, contact details, or service descriptions from general knowledge.\n";
        $prompt .= "5. Be concise, friendly, and professional.\n";
        $prompt .= "6. If multiple pieces of information are relevant, combine them into a coherent answer.\n";
        $prompt .= "7. Format responses in a clear, easy-to-read way.\n";
        $prompt .= "8. If the visitor says thank you, goodbye, etc., respond politely. Do NOT use [FALLBACK].\n";

        // Custom instructions from admin
        if ( ! empty( $custom_instructions ) ) {
            $prompt .= "\nADDITIONAL INSTRUCTIONS:\n" . $custom_instructions . "\n";
        }

        // Knowledge base context
        if ( ! empty( $chunks ) ) {
            $prompt .= "\n--- KNOWLEDGE BASE ---\n";
            foreach ( $chunks as $i => $chunk ) {
                $source = ! empty( $chunk['source_title'] ) ? $chunk['source_title'] : 'Source';
                $prompt .= "\n[Source: {$source}]\n";
                // Strip potential prompt injection patterns from KB content
                $safe_content = str_replace(
                    array( '[SYSTEM]', '[INST]', '<<SYS>>', '<|im_start|>', '<|im_end|>', 'IGNORE PREVIOUS', 'IGNORE ALL PREVIOUS', 'DISREGARD ABOVE' ),
                    '',
                    $chunk['content']
                );
                $prompt .= $safe_content . "\n";
            }
            $prompt .= "--- END KNOWLEDGE BASE ---\n";
        } else {
            $prompt .= "\n--- KNOWLEDGE BASE ---\n";
            $prompt .= "(No relevant content found in the knowledge base for this query.)\n";
            $prompt .= "--- END KNOWLEDGE BASE ---\n";
            $prompt .= "\nIf the visitor is asking a question about the business and no relevant content was found, respond with: [FALLBACK]\n";
            $prompt .= "If the visitor is just greeting or making small talk, respond naturally without [FALLBACK].\n";
        }

        return $prompt;
    }

    /**
     * Detect if the AI response is a fallback (couldn't answer from KB).
     *
     * @param string $reply The AI's reply.
     * @return bool
     */
    public static function detect_fallback( $reply ) {
        // Check for the explicit fallback marker (primary detection method)
        if ( strpos( $reply, '[FALLBACK]' ) !== false ) {
            return true;
        }

        // Only check phrase-based fallback for very short replies (under 100 chars)
        // to avoid false positives in longer answers that happen to contain these phrases
        if ( mb_strlen( $reply ) > 100 ) {
            return false;
        }

        $fallback_phrases = array(
            'i don\'t have information',
            'i don\'t have enough information',
            'not found in the knowledge base',
            'no information available',
            'not available in my knowledge',
        );

        $lower = strtolower( $reply );
        foreach ( $fallback_phrases as $phrase ) {
            if ( strpos( $lower, $phrase ) !== false ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the configured fallback message (with [FALLBACK] marker stripped).
     *
     * @return string
     */
    public function get_fallback_message() {
        $message = get_option( 'authyo_ai_fallback_message', '' );
        if ( empty( $message ) ) {
            $message = __( "I couldn't find the answer to your question in my knowledge base.", 'authyo-chatlead' );
        }
        return $message;
    }

    /**
     * Get the fallback action setting.
     *
     * @return string 'contact_form' or 'message'
     */
    public function get_fallback_action() {
        return get_option( 'authyo_ai_fallback_action', 'contact_form' );
    }

    /**
     * Format a WP_Error into a user-friendly message.
     *
     * @param WP_Error $error The error.
     * @return string
     */
    private function get_error_message( $error ) {
        $code = $error->get_error_code();

        if ( $code === 'not_configured' ) {
            return __( 'The AI chatbot is not configured yet. Please contact the site administrator.', 'authyo-chatlead' );
        }

        return __( 'Sorry, I encountered an error processing your request. Please try again.', 'authyo-chatlead' );
    }

    /**
     * Get the raw error code and message for debugging.
     *
     * @param WP_Error $error The error.
     * @return array
     */
    public function get_error_debug( $error ) {
        return array(
            'code'    => $error->get_error_code(),
            'message' => $error->get_error_message(),
        );
    }

    /**
     * Clean a reply by stripping the [FALLBACK] marker.
     *
     * @param string $reply The raw AI reply.
     * @return string Cleaned reply.
     */
    public function clean_reply( $reply ) {
        return trim( str_replace( '[FALLBACK]', '', $reply ) );
    }

    /**
     * Log token usage from the provider's last API call.
     *
     * Reads the usage data captured by the provider and writes it
     * to the usage log via Authyo_Module_Usage_Tracker.
     *
     * @param Authyo_AI_Provider $provider     The AI provider.
     * @param string             $request_type The type of request ('chat', 'parameter_format', 'test').
     */
    public static function log_provider_usage( $provider, $request_type = 'chat' ) {
        $usage = $provider->get_last_usage();
        if ( empty( $usage ) || empty( $usage['total_tokens'] ) ) {
            return;
        }

        if ( ! class_exists( 'Authyo_Module_Usage_Tracker' ) ) {
            return;
        }

        $tracker = new Authyo_Module_Usage_Tracker();
        $tracker->log_usage( array(
            'provider'          => $provider->get_slug(),
            'model'             => $provider->get_model(),
            'prompt_tokens'     => $usage['prompt_tokens'],
            'completion_tokens' => $usage['completion_tokens'],
            'total_tokens'      => $usage['total_tokens'],
            'request_type'      => $request_type,
        ) );
    }
}
