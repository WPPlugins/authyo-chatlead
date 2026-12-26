<?php
/**
 * AI Chatbot Admin Settings.
 *
 * Renders settings pages for AI configuration and knowledge base management.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/ai-chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_AI_Settings {

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Register the options of the Settings page.
     *
     * The order matters: the provider is saved before the key, so the key is
     * remembered for the right provider.
     */
    public function register_settings() {
        $choice = function ( ...$allowed ) {
            return function ( $value ) use ( $allowed ) {
                return in_array( $value, $allowed, true ) ? $value : $allowed[0];
            };
        };
        $number = function ( $min, $max ) {
            return function ( $value ) use ( $min, $max ) {
                return max( $min, min( $max, absint( $value ) ) );
            };
        };

        // 0, not false: WordPress does not save false when the option does not exist yet,
        // so a setting that is on by default could not be turned off
        $on_off = function ( $value ) {
            return rest_sanitize_boolean( $value ) ? 1 : 0;
        };
        $line  = array( 'Authyo_AI_Utils', 'clean_text' );
        $lines = array( 'Authyo_AI_Utils', 'clean_lines' );
        $options = array(
            // General
            'authyo_ai_chat_mode'                => $choice( ...array_keys( Authyo_AI_Chatbot::get_modes() ) ),
            'authyo_ai_enable_widget'            => $on_off,
            'authyo_ai_widget_title'             => $line,
            'authyo_ai_welcome_message'          => $lines,
            'authyo_chatlead_lead_welcome'       => $lines,
            'authyo_ai_placeholder'              => $line,
            'authyo_ai_suggested_questions'      => $lines,
            'authyo_chatlead_enable_greeting'    => $on_off,
            'authyo_chatlead_greeting_messages'  => $lines,
            'authyo_ai_show_branding'            => $on_off,

            // Design
            'authyo_ai_widget_position'          => $choice( 'bottom-right', 'bottom-left' ),
            'authyo_chatlead_robot_size'         => $choice( 'normal', 'small' ),
            'authyo_chatlead_bot_mode'           => $choice( 'advanced', 'basic' ),
            'authyo_ai_dark_mode'                => $choice( 'auto', 'light', 'dark' ),
            'authyo_chatlead_theme_color'        => 'sanitize_hex_color',
            'authyo_chatlead_robot_accent_color' => 'sanitize_hex_color',
            'authyo_chatlead_robot_eye_color'    => 'sanitize_hex_color',
            'authyo_chatlead_bot_msg_bg'         => 'sanitize_hex_color',
            'authyo_chatlead_bot_msg_color'      => 'sanitize_hex_color',

            // AI
            'authyo_ai_provider'                 => $choice( ...array_keys( Authyo_AI_Utils::get_providers() ) ),
            'authyo_ai_api_key'                  => array( $this, 'sanitize_api_key' ),
            'authyo_ai_model'                    => 'sanitize_text_field',
            'authyo_ai_system_instructions'      => $lines,
            'authyo_ai_fallback_message'         => $lines,
            'authyo_ai_fallback_action'          => $choice( 'contact_form', 'message' ),
            'authyo_ai_max_tokens'               => $number( 100, 4096 ),
            'authyo_ai_temperature'              => array( $this, 'sanitize_temperature' ),
            'authyo_ai_cache_ttl'                => $number( 0, 168 ),

            // Leads
            'authyo_chatlead_privacy_note'       => $lines,
            'authyo_chatlead_app_id'             => 'sanitize_text_field',
            'authyo_chatlead_client_id'          => 'sanitize_text_field',
            'authyo_chatlead_client_secret'      => array( $this, 'sanitize_otp_secret' ),
            'authyo_chatlead_require_otp'        => $on_off,
            'authyo_chatlead_otp_countries'      => array( 'Authyo_ChatLead_Guard', 'sanitize_countries' ),
            'authyo_chatlead_lead_roles'         => array( 'Authyo_ChatLead_Access', 'sanitize_roles' ),

            // Notifications
            'authyo_chatlead_enable_email'       => $on_off,
            'authyo_chatlead_email_to'           => array( $this, 'sanitize_email_to' ),
            'authyo_chatlead_email_from'         => array( $this, 'sanitize_email_from' ),
            'authyo_chatlead_email_subject'      => $line,
            'authyo_ai_webhook_url'              => 'esc_url_raw',
            'authyo_ai_webhook_secret'           => array( $this, 'sanitize_webhook_secret' ),

            // Opening, hours and data
            'authyo_ai_proactive_triggers'       => array( $this, 'sanitize_proactive_triggers' ),
            'authyo_ai_business_hours_enabled'   => $on_off,
            'authyo_ai_offline_message'          => $lines,
            'authyo_ai_business_schedule'        => array( $this, 'sanitize_schedule' ),
            'authyo_ai_prune_days'               => 'absint',
            'authyo_chatlead_prune_leads_days'   => 'absint',
        );
        foreach ( $options as $name => $sanitize ) {
            register_setting( $this->plugin_name . '-ai', $name, array( 'sanitize_callback' => $sanitize ) );
        }
    }

    /**
     * Leave options that the submitted form did not contain unchanged.
     *
     * WordPress saves every registered option of a group and blanks the missing
     * ones, which wiped settings hidden in the current chat mode. Checkboxes are
     * not affected: the forms send a hidden 0 for them.
     *
     * @param array $allowed Allowed options by settings group.
     * @return array
     */
    public function keep_unsubmitted_options( $allowed ) {
        $group = $this->plugin_name . '-ai';
        if ( isset( $allowed[ $group ] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks which keys exist; options.php verifies the nonce before saving.
            $allowed[ $group ] = array_intersect( $allowed[ $group ], array_keys( $_POST ) );
        }
        return $allowed;
    }

    /**
     * Clean and encrypt the key of the AI provider.
     *
     * @param string $input Text from the form.
     * @return string
     */
    public function sanitize_api_key( $input ) {
        return $this->sanitize_secret( 'authyo_ai_api_key', $input );
    }

    /**
     * Clean and encrypt the secret of the Authyo account.
     *
     * @param string $input Text from the form.
     * @return string
     */
    public function sanitize_otp_secret( $input ) {
        return $this->sanitize_secret( 'authyo_chatlead_client_secret', $input );
    }

    /**
     * Clean and encrypt the secret that signs webhook requests.
     *
     * @param string $input Text from the form.
     * @return string
     */
    public function sanitize_webhook_secret( $input ) {
        return $this->sanitize_secret( 'authyo_ai_webhook_secret', $input );
    }

    /**
     * An empty box keeps the saved secret, unless "Delete the saved one" is ticked.
     *
     * @param string $option Option name.
     * @param mixed  $input  Text from the form, or a value that is already encrypted.
     * @return string Encrypted value for the database.
     */
    private function sanitize_secret( $option, $input ) {
        $saved = (string) get_option( $option, '' );
        $input = is_string( $input ) ? trim( sanitize_text_field( $input ) ) : '';
        if ( $input === '' ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verifies the nonce before saving.
            $remove = isset( $_POST['authyo_remove_secret'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['authyo_remove_secret'] ) ) : array();
            return in_array( $option, $remove, true ) ? '' : $saved;
        }
        // WordPress cleans a value twice when an option is saved for the first time
        if ( Authyo_AI_Utils::decrypt_key( $input ) !== false ) {
            return $input;
        }
        $encrypted = Authyo_AI_Utils::encrypt( $input );
        if ( ! $encrypted ) {
            add_settings_error( $option, 'no_encryption', Authyo_AI_Utils::get_no_encryption_message() );
            return $saved;
        }
        return $encrypted;
    }

    /**
     * Clean a comma-separated list of email addresses.
     *
     * @param mixed $value Text from the form.
     * @return string
     */
    public static function sanitize_email_list( $value ) {
        return implode( ', ', array_unique( array_filter( self::split_emails( $value ), 'is_email' ) ) );
    }

    private static function split_emails( $value ) {
        return array_filter( array_map( 'trim', preg_split( '/[,;]/', is_string( $value ) ? sanitize_text_field( $value ) : '' ) ) );
    }

    /**
     * The parts of a list that are not an email address.
     *
     * @param mixed $value Text from the form.
     * @return string[]
     */
    public static function get_wrong_emails( $value ) {
        return array_values( array_filter( self::split_emails( $value ), function ( $email ) {
            return ! is_email( $email );
        } ) );
    }

    /**
     * Addresses for new leads. The saved ones stay when none of the new ones is right.
     *
     * @param mixed $value Text from the form.
     * @return string
     */
    public function sanitize_email_to( $value ) {
        $emails = self::sanitize_email_list( $value );
        return $this->has_wrong_email( 'authyo_chatlead_email_to', $value ) && '' === $emails ? (string) get_option( 'authyo_chatlead_email_to', '' ) : $emails;
    }

    /**
     * @param mixed $value Text from the form.
     * @return string
     */
    public function sanitize_email_from( $value ) {
        $value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
        if ( '' === $value || is_email( $value ) ) {
            return $value;
        }
        $this->has_wrong_email( 'authyo_chatlead_email_from', $value );
        return (string) get_option( 'authyo_chatlead_email_from', '' );
    }

    private function has_wrong_email( $option, $value ) {
        $wrong = self::get_wrong_emails( $value );
        if ( $wrong ) {
            /* translators: %s: wrong email addresses */
            add_settings_error( $option, 'wrong_email', esc_html( sprintf( __( 'Not saved, because it is not an email address: %s', 'authyo-chatlead' ), implode( ', ', $wrong ) ) ) );
        }
        return (bool) $wrong;
    }

    /**
     * Save the current model when the saved one no longer exists at the provider,
     * so the settings show the model that is really used.
     */
    public function replace_retired_model() {
        $saved = get_option( 'authyo_ai_model', '' );
        if ( ! $saved ) {
            return;
        }
        $model = Authyo_AI_Utils::create_provider( get_option( 'authyo_ai_provider', 'openai' ), '', $saved )->get_model();
        if ( $model !== $saved ) {
            update_option( 'authyo_ai_model', $model );
        }
    }

    /**
     * Sanitize temperature value (0.0 - 2.0).
     *
     * @param mixed $value The input value.
     * @return float
     */
    public function sanitize_temperature( $value ) {
        $value = (float) $value;
        return max( 0.0, min( 2.0, $value ) );
    }

    /**
     * Sanitize the "open chat automatically" setting.
     *
     * The settings page edits the first trigger. A page filter on it and further
     * triggers added by custom code are kept, unless the feature is switched off.
     *
     * @param mixed $value Form values, or an already clean list of triggers.
     * @return array List of triggers for the chat widget.
     */
    public function sanitize_proactive_triggers( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }
        if ( isset( $value['type'] ) ) {
            $old   = array_values( (array) get_option( 'authyo_ai_proactive_triggers', array() ) );
            $first = $value;
            if ( isset( $old[0]['page'] ) ) {
                $first['page'] = $old[0]['page'];
            }
            $value = 'off' === $value['type'] ? array() : array_merge( array( $first ), array_slice( $old, 1 ) );
        }

        $clean = array();
        foreach ( $value as $trigger ) {
            if ( ! is_array( $trigger ) || ! isset( $trigger['type'] ) || ! in_array( $trigger['type'], array( 'time', 'scroll', 'exit_intent' ), true ) ) {
                continue;
            }
            $item = array(
                'type'           => $trigger['type'],
                'delay'          => min( 600, absint( $trigger['delay'] ?? 0 ) ?: 10 ),
                'scroll_percent' => min( 100, absint( $trigger['scroll_percent'] ?? 0 ) ?: 50 ),
                'message'        => Authyo_AI_Utils::clean_lines( $trigger['message'] ?? '' ),
            );
            if ( ! empty( $trigger['page'] ) ) {
                $item['page'] = sanitize_text_field( $trigger['page'] );
            }
            $clean[] = $item;
        }
        return $clean;
    }

    /**
     * Sanitize business hours schedule.
     *
     * @param mixed $value The input value.
     * @return array
     */
    public function sanitize_schedule( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }
        $days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
        $clean = array();
        foreach ( $days as $day ) {
            if ( isset( $value[ $day ] ) && is_array( $value[ $day ] ) ) {
                $clean[ $day ] = array(
                    'open'   => sanitize_text_field( isset( $value[ $day ]['open'] ) ? $value[ $day ]['open'] : '09:00' ),
                    'close'  => sanitize_text_field( isset( $value[ $day ]['close'] ) ? $value[ $day ]['close'] : '17:00' ),
                    'closed' => ! empty( $value[ $day ]['closed'] ),
                );
            }
        }
        return $clean;
    }

    /**
     * Print the "Texts and Web Pages" tab. admin/js/authyo-knowledge.js does the rest.
     */
    public function render_knowledge_base_page() {
        ?>
        <p class="description"><?php esc_html_e( 'The AI answers only from what you add here. Good content: what you offer, prices, delivery, opening hours, frequent questions.', 'authyo-chatlead' ); ?></p>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Add a Web Page', 'authyo-chatlead' ); ?></h2>
            <form id="authyo-kb-url-form" class="authyo-stack">
                <label for="authyo-kb-url"><?php esc_html_e( 'Address of the page', 'authyo-chatlead' ); ?></label>
                <input type="url" id="authyo-kb-url" name="url" class="large-text" required placeholder="<?php echo esc_attr( home_url( '/about-us' ) ); ?>">
                <p class="description"><?php esc_html_e( 'The text of the page is copied once. If the page changes, add it again and the new text replaces the old one.', 'authyo-chatlead' ); ?></p>
                <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add page', 'authyo-chatlead' ); ?></button> <span class="authyo-test-result" role="status"></span></p>
            </form>
        </div>

        <div class="authyo-ai-section">
            <h2 id="authyo-kb-text-heading"><?php esc_html_e( 'Add a Text', 'authyo-chatlead' ); ?></h2>
            <form id="authyo-kb-text-form" class="authyo-stack">
                <label for="authyo-kb-title"><?php esc_html_e( 'Title', 'authyo-chatlead' ); ?></label>
                <input type="text" id="authyo-kb-title" name="title" class="regular-text" placeholder="<?php esc_attr_e( 'For example: Delivery', 'authyo-chatlead' ); ?>">
                <label for="authyo-kb-content"><?php esc_html_e( 'Text', 'authyo-chatlead' ); ?></label>
                <textarea id="authyo-kb-content" name="content" rows="8" class="large-text" required></textarea>
                <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add text', 'authyo-chatlead' ); ?></button> <button type="button" class="button" id="authyo-kb-text-cancel" hidden><?php esc_html_e( 'Cancel', 'authyo-chatlead' ); ?></button> <span class="authyo-test-result" role="status"></span></p>
            </form>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Your Content', 'authyo-chatlead' ); ?></h2>
            <div id="authyo-kb-list" aria-live="polite"></div>
            <p id="authyo-kb-clear" hidden><button type="button" class="button button-link-delete"><?php esc_html_e( 'Delete all content', 'authyo-chatlead' ); ?></button></p>
        </div>
        <?php
    }

    /**
     * Print the "Fixed Answers" tab. In the code they are called parameters.
     */
    public function render_parameters_page() {
        ?>
        <p class="description"><?php esc_html_e( 'For questions that always have the same answer, such as opening hours or a phone number. When a question contains one of the keywords, visitors get this answer at once and the AI does not have to search.', 'authyo-chatlead' ); ?></p>

        <div class="authyo-ai-section">
            <h2 id="authyo-param-heading"><?php esc_html_e( 'Add a Fixed Answer', 'authyo-chatlead' ); ?></h2>
            <form id="authyo-param-form" class="authyo-stack">
                <label for="authyo-param-name"><?php esc_html_e( 'Name', 'authyo-chatlead' ); ?></label>
                <input type="text" id="authyo-param-name" name="name" class="regular-text" required placeholder="<?php esc_attr_e( 'For example: Opening hours', 'authyo-chatlead' ); ?>" aria-describedby="authyo-param-name-hint">
                <p class="description" id="authyo-param-name-hint"><?php esc_html_e( 'Visitors can see this name: the first 6 are buttons in the chat.', 'authyo-chatlead' ); ?></p>
                <label for="authyo-param-keywords"><?php esc_html_e( 'Keywords', 'authyo-chatlead' ); ?></label>
                <input type="text" id="authyo-param-keywords" name="trigger_keywords" class="large-text" required placeholder="<?php esc_attr_e( 'opening hours, when are you open, closed', 'authyo-chatlead' ); ?>">
                <p class="description"><?php esc_html_e( 'Separate them with commas. One keyword in the question is enough, so use words that only fit this answer.', 'authyo-chatlead' ); ?></p>
                <label for="authyo-param-value"><?php esc_html_e( 'Answer', 'authyo-chatlead' ); ?></label>
                <textarea id="authyo-param-value" name="value" rows="3" class="large-text" required placeholder="<?php esc_attr_e( 'Monday to Friday, 9:00 to 17:00', 'authyo-chatlead' ); ?>"></textarea>
                <p><label><input type="checkbox" name="use_ai_formatting" value="1" checked> <?php esc_html_e( 'Let the AI put the answer in a friendly sentence (uses a few tokens)', 'authyo-chatlead' ); ?></label></p>
                <details class="authyo-advanced">
                    <summary><?php esc_html_e( 'Text around the answer', 'authyo-chatlead' ); ?></summary>
                    <label for="authyo-param-template"><?php esc_html_e( 'Text', 'authyo-chatlead' ); ?></label>
                    <textarea id="authyo-param-template" name="response_template" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'We are open: {value}', 'authyo-chatlead' ); ?>"></textarea>
                    <p class="description"><?php esc_html_e( 'Optional. {value} is replaced with the answer.', 'authyo-chatlead' ); ?></p>
                </details>
                <p>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'authyo-chatlead' ); ?></button>
                    <button type="button" class="button" id="authyo-param-cancel" hidden><?php esc_html_e( 'Cancel', 'authyo-chatlead' ); ?></button>
                    <span class="authyo-test-result" role="status"></span>
                </p>
            </form>
        </div>

        <div class="authyo-ai-section">
            <h2><?php esc_html_e( 'Your Fixed Answers', 'authyo-chatlead' ); ?></h2>
            <div id="authyo-param-list" aria-live="polite"></div>
        </div>
        <?php
    }

    /**
     * Print the "Chats" tab. admin/js/authyo-chats.js loads the list.
     */
    public function render_chat_records_page() {
        $stats = ( new Authyo_AI_Conversation_Log() )->get_stats();
        ?>
        <p>
            <?php
            /* translators: 1: number of chats, 2: number of chats today, 3: number of chats with a lead */
            echo esc_html( sprintf( __( 'Chats: %1$s. Today: %2$s. With a lead: %3$s.', 'authyo-chatlead' ), number_format_i18n( $stats['total_conversations'] ), number_format_i18n( $stats['total_today'] ), number_format_i18n( $stats['total_with_leads'] ) ) );
            ?>
        </p>
        <form id="authyo-chats-filter" class="authyo-filter" role="search">
            <label><?php esc_html_e( 'Search', 'authyo-chatlead' ); ?> <input type="search" name="search" placeholder="<?php esc_attr_e( 'Text, name, email or page', 'authyo-chatlead' ); ?>"></label>
            <label><?php esc_html_e( 'From', 'authyo-chatlead' ); ?> <input type="date" name="date_from"></label>
            <label><?php esc_html_e( 'To', 'authyo-chatlead' ); ?> <input type="date" name="date_to"></label>
            <label><input type="checkbox" name="has_lead" value="1"> <?php esc_html_e( 'With a lead', 'authyo-chatlead' ); ?></label>
            <label><input type="checkbox" name="has_fallback" value="1"> <?php esc_html_e( 'With a question the AI could not answer', 'authyo-chatlead' ); ?></label>
            <button type="submit" class="button"><?php esc_html_e( 'Search chats', 'authyo-chatlead' ); ?></button>
        </form>
        <div id="authyo-chats" aria-live="polite"></div>
        <div id="authyo-chats-pages" class="authyo-pages"></div>
        <?php
    }

    /**
     * Print the messages of a chat.
     *
     * @param array $messages Rows with role and content.
     */
    public static function render_transcript( $messages ) {
        echo '<div class="authyo-transcript">';
        foreach ( (array) $messages as $message ) {
            if ( ! isset( $message['role'], $message['content'] ) ) {
                continue;
            }
            $visitor = 'user' === $message['role'];
            printf(
                '<p class="%s"><strong>%s</strong>%s</p>',
                $visitor ? 'visitor' : 'bot',
                $visitor ? esc_html__( 'Visitor', 'authyo-chatlead' ) : esc_html__( 'Chat', 'authyo-chatlead' ),
                esc_html( $message['content'] )
            );
        }
        echo '</div>';
    }
}
