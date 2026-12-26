<?php
/**
 * The Settings page: one form with tabs.
 *
 * Every option is always part of the form. admin/js/authyo-admin.js shows only the
 * tabs, sections and rows that apply to the chosen chat mode (data-modes) and to
 * other choices (data-when="option=value"). Without JavaScript everything is shown.
 *
 * @since      1.0.7
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Settings_Page {

    /**
     * Settings group in Authyo_AI_Settings::register_settings().
     */
    const GROUP = 'authyo-chatlead-ai';

    const WITH_AI    = 'unified ai_only';
    const WITH_LEADS = 'unified lead_only';

    /**
     * Render the page.
     */
    public function render() {
        $tabs = array(
            'general'       => array( __( 'General', 'authyo-chatlead' ), '' ),
            'design'        => array( __( 'Design', 'authyo-chatlead' ), '' ),
            'ai'            => array( __( 'AI', 'authyo-chatlead' ), self::WITH_AI ),
            'leads'         => array( __( 'Leads', 'authyo-chatlead' ), self::WITH_LEADS ),
            'notifications' => array( __( 'Notifications', 'authyo-chatlead' ), self::WITH_LEADS ),
            'hours'         => array( __( 'Opening & Hours', 'authyo-chatlead' ), '' ),
            'data'          => array( __( 'Data', 'authyo-chatlead' ), '' ),
        );
        ?>
        <div class="wrap authyo-admin-wrap authyo-ai-settings-wrap">
            <h1><?php esc_html_e( 'Settings', 'authyo-chatlead' ); ?></h1>
            <?php settings_errors(); ?>

            <form method="post" action="options.php" class="authyo-watch-changes" id="authyo-settings-form">
                <?php settings_fields( self::GROUP ); ?>

                <div class="authyo-tabs" role="tablist">
                    <?php foreach ( $tabs as $id => $tab ) : ?>
                        <button type="button" role="tab" class="authyo-tab<?php echo 'general' === $id ? ' active' : ''; ?>" id="authyo-tab-button-<?php echo esc_attr( $id ); ?>"
                            data-tab="<?php echo esc_attr( $id ); ?>" aria-controls="authyo-tab-<?php echo esc_attr( $id ); ?>"
                            data-modes="<?php echo esc_attr( $tab[1] ); ?>"><?php echo esc_html( $tab[0] ); ?></button>
                    <?php endforeach; ?>
                </div>

                <?php foreach ( $tabs as $id => $tab ) : ?>
                    <div id="authyo-tab-<?php echo esc_attr( $id ); ?>" role="tabpanel" aria-labelledby="authyo-tab-button-<?php echo esc_attr( $id ); ?>"
                        class="authyo-tab-content<?php echo 'general' === $id ? ' active' : ''; ?>">
                        <?php call_user_func( array( $this, 'tab_' . $id ) ); ?>
                    </div>
                <?php endforeach; ?>

                <div class="authyo-save-bar">
                    <?php submit_button( __( 'Save Changes', 'authyo-chatlead' ), 'primary', 'submit', false ); ?>
                    <span class="authyo-unsaved" hidden><?php esc_html_e( 'You have unsaved changes.', 'authyo-chatlead' ); ?></span>
                </div>
            </form>
        </div>
        <?php
    }

    // ===== Tabs =====

    private function tab_general() {
        $this->open_section( __( 'Chat Mode', 'authyo-chatlead' ) );
        $current = get_option( 'authyo_ai_chat_mode', 'unified' );
        ?>
        <tr>
            <th scope="row"><?php esc_html_e( 'What the chat does', 'authyo-chatlead' ); ?></th>
            <td>
                <fieldset>
                    <legend class="screen-reader-text"><?php esc_html_e( 'Chat Mode', 'authyo-chatlead' ); ?></legend>
                    <?php foreach ( Authyo_AI_Chatbot::get_modes() as $mode => $texts ) : ?>
                        <label class="authyo-choice">
                            <input type="radio" name="authyo_ai_chat_mode" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $current, $mode ); ?>>
                            <span>
                                <strong><?php echo esc_html( $texts[0] ); ?></strong>
                                <?php if ( 'unified' === $mode ) : ?>
                                    <span class="authyo-badge ok"><?php esc_html_e( 'Recommended', 'authyo-chatlead' ); ?></span>
                                <?php endif; ?>
                                <span class="description"><?php echo esc_html( $texts[1] ); ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            </td>
        </tr>
        <?php
        $this->close_section();

        $this->open_section( __( 'Chat Window', 'authyo-chatlead' ) );
        $this->checkbox( 'authyo_ai_enable_widget', __( 'Show the chat', 'authyo-chatlead' ), __( 'Show the chat on all pages', 'authyo-chatlead' ), array(
            'help' => __( 'When this is off, the chat only appears on pages with the shortcode [authyo_chatlead].', 'authyo-chatlead' ),
        ) );
        $this->text( 'authyo_ai_widget_title', __( 'Title', 'authyo-chatlead' ), array(
            'placeholder' => __( 'For example: Chat With Us', 'authyo-chatlead' ),
        ) );
        $this->textarea( 'authyo_ai_welcome_message', __( 'Welcome message', 'authyo-chatlead' ), array(
            'default' => __( 'Hi! How can I help you today?', 'authyo-chatlead' ),
            'modes'   => self::WITH_AI,
        ) );
        $this->textarea( 'authyo_chatlead_lead_welcome', __( 'Welcome message', 'authyo-chatlead' ), array(
            'placeholder' => __( 'Hi! Leave your details here and our team will contact you.', 'authyo-chatlead' ),
            'help'        => __( 'Shown before the first question. Leave empty to use the default text.', 'authyo-chatlead' ),
            'modes'       => 'lead_only',
        ) );
        $this->text( 'authyo_ai_placeholder', __( 'Text in the empty message box', 'authyo-chatlead' ), array(
            'default' => __( 'Type your question...', 'authyo-chatlead' ),
            'modes'   => self::WITH_AI,
        ) );
        $this->textarea( 'authyo_ai_suggested_questions', __( 'Suggested questions', 'authyo-chatlead' ), array(
            'rows'        => 4,
            'placeholder' => __( "What services do you offer?\nHow can I contact you?", 'authyo-chatlead' ),
            'help'        => __( 'One per line, up to 6. Visitors see them as buttons.', 'authyo-chatlead' ),
            'modes'       => self::WITH_AI,
        ) );
        $this->checkbox( 'authyo_chatlead_enable_greeting', __( 'Greeting', 'authyo-chatlead' ), __( 'Show a short greeting beside the chat button', 'authyo-chatlead' ), array(
            'default' => 'lead_only' === $current,
            'help'    => __( 'Shown once per visit, and not to visitors who already have a chat.', 'authyo-chatlead' ),
        ) );
        $this->text( 'authyo_chatlead_greeting_messages', __( 'Greeting text', 'authyo-chatlead' ), array(
            'placeholder' => __( 'Hi! Can we help you?', 'authyo-chatlead' ),
            'when'        => 'authyo_chatlead_enable_greeting=1',
        ) );
        $this->checkbox( 'authyo_ai_show_branding', __( 'Powered by', 'authyo-chatlead' ), __( 'Show a small "Powered by Authyo ChatLead" link in the chat', 'authyo-chatlead' ) );
        $this->close_section();
    }

    private function tab_design() {
        ?>
        <div class="authyo-design">
            <div class="authyo-design-settings">
        <?php
        $this->open_section( __( 'Position and Size', 'authyo-chatlead' ) );
        $this->select( 'authyo_ai_widget_position', __( 'Position', 'authyo-chatlead' ), array(
            'bottom-right' => __( 'Bottom Right', 'authyo-chatlead' ),
            'bottom-left'  => __( 'Bottom Left', 'authyo-chatlead' ),
        ) );
        $this->select( 'authyo_chatlead_robot_size', __( 'Robot size', 'authyo-chatlead' ), array(
            'normal' => __( 'Normal', 'authyo-chatlead' ),
            'small'  => __( 'Small', 'authyo-chatlead' ),
        ), array( 'help' => __( 'Small covers less of the page.', 'authyo-chatlead' ) ) );
        $this->select( 'authyo_chatlead_bot_mode', __( 'Robot movement', 'authyo-chatlead' ), array(
            'advanced' => __( 'The robot moves and waves', 'authyo-chatlead' ),
            'basic'    => __( 'The robot stands still', 'authyo-chatlead' ),
        ) );
        $this->select( 'authyo_ai_dark_mode', __( 'Dark mode', 'authyo-chatlead' ), array(
            'auto'  => __( "Follow the visitor's device", 'authyo-chatlead' ),
            'light' => __( 'Always light', 'authyo-chatlead' ),
            'dark'  => __( 'Always dark', 'authyo-chatlead' ),
        ) );
        $this->close_section();

        $this->open_section( __( 'Colors', 'authyo-chatlead' ) );
        $this->color( 'authyo_chatlead_theme_color', __( 'Main color', 'authyo-chatlead' ), '#0073aa', __( 'Header, buttons and links.', 'authyo-chatlead' ) );
        $this->color( 'authyo_chatlead_bot_msg_bg', __( 'Message background', 'authyo-chatlead' ), '#e0e0e0', __( 'Bubbles of the chat, not of the visitor.', 'authyo-chatlead' ) );
        $this->color( 'authyo_chatlead_bot_msg_color', __( 'Message text', 'authyo-chatlead' ), '#333333', '' );
        $this->color( 'authyo_chatlead_robot_accent_color', __( 'Robot cape and feet', 'authyo-chatlead' ), '#FF8C00', '' );
        $this->color( 'authyo_chatlead_robot_eye_color', __( 'Robot eyes', 'authyo-chatlead' ), '#7DE4F7', '' );
        $this->close_section();
        ?>
            </div>
            <div class="authyo-preview" id="authyo-preview" aria-hidden="true">
                <p class="authyo-preview-title"><?php esc_html_e( 'Preview', 'authyo-chatlead' ); ?></p>
                <div class="authyo-preview-window">
                    <div class="authyo-preview-header"></div>
                    <div class="authyo-preview-body">
                        <div class="authyo-preview-bot"></div>
                        <div class="authyo-preview-user"><?php esc_html_e( 'I have a question', 'authyo-chatlead' ); ?></div>
                    </div>
                </div>
                <div class="authyo-preview-robot"><span class="authyo-preview-face"><i></i><i></i></span><span class="authyo-preview-cape"></span></div>
            </div>
        </div>
        <?php
    }

    private function tab_ai() {
        $providers = array();
        foreach ( Authyo_AI_Utils::get_providers() as $slug => $info ) {
            $providers[ $slug ] = $info['name'];
        }
        $saved_for = get_option( 'authyo_ai_api_key' ) ? get_option( 'authyo_ai_key_provider', 'openai' ) : '';

        $this->open_section( __( 'AI Provider', 'authyo-chatlead' ), __( 'The company whose AI writes the answers. You need your own account and key there; the provider bills you for the use.', 'authyo-chatlead' ) );
        $this->select( 'authyo_ai_provider', __( 'Provider', 'authyo-chatlead' ), $providers );
        $this->secret( 'authyo_ai_api_key', __( 'API key', 'authyo-chatlead' ), array(
            'note' => '<a href="#" target="_blank" rel="noopener" id="authyo-ai-key-link"></a> <span id="authyo-ai-key-note" class="authyo-warn-text" data-saved-for="' . esc_attr( $saved_for ) . '"></span>',
        ) );
        $this->select( 'authyo_ai_model', __( 'Model', 'authyo-chatlead' ), array(), array(
            'help' => __( 'Larger models answer better but cost more.', 'authyo-chatlead' ),
        ) );
        $this->test_button( 'ai', __( 'Test the AI', 'authyo-chatlead' ), __( 'Tests the choices above. It does not save them.', 'authyo-chatlead' ) );
        $this->tip( __( 'Tip: set a spending limit in your account at the provider too. It is the last protection against unexpected costs.', 'authyo-chatlead' ) );
        $this->close_section();

        $this->open_section( __( 'Answers', 'authyo-chatlead' ) );
        $this->textarea( 'authyo_ai_system_instructions', __( 'Extra instructions for the AI', 'authyo-chatlead' ), array(
            'rows'        => 3,
            'placeholder' => __( 'For example: Answer briefly. Always be polite. Never promise a delivery date.', 'authyo-chatlead' ),
        ) );
        $this->textarea( 'authyo_ai_fallback_message', __( 'When the AI does not know the answer', 'authyo-chatlead' ), array(
            'placeholder' => __( "I couldn't find the answer to your question.", 'authyo-chatlead' ),
            'help'        => __( 'Leave empty to use the default text.', 'authyo-chatlead' ),
        ) );
        $this->select( 'authyo_ai_fallback_action', __( 'And then', 'authyo-chatlead' ), array(
            'contact_form' => __( 'Offer the contact form', 'authyo-chatlead' ),
            'message'      => __( 'Show only the message', 'authyo-chatlead' ),
        ), array( 'modes' => 'unified' ) );
        $this->close_section();
        ?>
        <details class="authyo-ai-section authyo-advanced">
            <summary><?php esc_html_e( 'Advanced AI settings', 'authyo-chatlead' ); ?></summary>
            <p class="description"><?php esc_html_e( 'The defaults work well for most sites.', 'authyo-chatlead' ); ?></p>
            <table class="form-table" role="presentation">
        <?php
        $this->number( 'authyo_ai_max_tokens', __( 'Longest answer (tokens)', 'authyo-chatlead' ), 1024, 100, 4096, array(
            'help' => __( '1000 tokens are about 750 English words.', 'authyo-chatlead' ),
        ) );
        $this->number( 'authyo_ai_temperature', __( 'Creativity (temperature)', 'authyo-chatlead' ), 0.7, 0, 2, array(
            'step' => '0.1',
            'help' => __( 'Lower gives steady answers, higher more varied ones. Some models ignore this.', 'authyo-chatlead' ),
        ) );
        $this->number( 'authyo_ai_cache_ttl', __( 'Reuse answers for (hours)', 'authyo-chatlead' ), 12, 0, 168, array(
            'help' => __( 'If another visitor asks the same first question, the saved answer is used. This saves costs. 0 turns it off.', 'authyo-chatlead' ),
        ) );
        $this->close_section( 'details' );
    }

    private function tab_leads() {
        $this->open_section( __( 'Lead Form', 'authyo-chatlead' ) );
        ?>
        <tr>
            <th scope="row"><?php esc_html_e( 'Questions', 'authyo-chatlead' ); ?></th>
            <td>
                <a class="button" href="<?php echo esc_url( Authyo_Admin_Pages::url( 'form' ) ); ?>"><?php esc_html_e( 'Edit the questions', 'authyo-chatlead' ); ?></a>
                <a class="button" href="<?php echo esc_url( Authyo_Admin_Pages::url( 'form', array( 'tab' => 'source' ) ) ); ?>"><?php esc_html_e( 'Use a Contact Form 7 or WPForms form', 'authyo-chatlead' ); ?></a>
            </td>
        </tr>
        <?php
        $this->textarea( 'authyo_chatlead_privacy_note', __( 'Privacy note', 'authyo-chatlead' ), array(
            'placeholder' => __( 'We use your details only to answer your request.', 'authyo-chatlead' ),
            'help'        => __( 'Shown before visitors enter their details, with a link to your privacy policy page if you have one (Settings > Privacy). Leave empty to use the default text.', 'authyo-chatlead' ),
        ) );
        $this->close_section();

        $this->open_section(
            __( 'Check Email and Phone with a Code (OTP)', 'authyo-chatlead' ),
            __( 'Optional. Visitors get a code by email, SMS, WhatsApp or call and enter it in the chat. This needs an Authyo account.', 'authyo-chatlead' )
        );
        $this->text( 'authyo_chatlead_app_id', __( 'App ID', 'authyo-chatlead' ) );
        $this->text( 'authyo_chatlead_client_id', __( 'Client ID', 'authyo-chatlead' ) );
        $this->secret( 'authyo_chatlead_client_secret', __( 'Client secret', 'authyo-chatlead' ), array(
            'note' => '<a href="https://app.authyo.io/account/welcome?utm_source=plugin-authyo-chatlead" target="_blank" rel="noopener">' . esc_html__( 'Get these three from your Authyo account', 'authyo-chatlead' ) . '</a>',
        ) );
        $this->checkbox( 'authyo_chatlead_require_otp', __( 'Require the code', 'authyo-chatlead' ), __( 'Do not accept a lead until its email or phone is verified', 'authyo-chatlead' ), array(
            'help' => __( 'Applies to questions with "Verify with a code (OTP)" turned on. While this is on, visitors cannot send the form when no code can be delivered. While it is off, they can continue and the lead is marked "Not verified".', 'authyo-chatlead' ),
        ) );
        $this->text( 'authyo_chatlead_otp_countries', __( 'Countries for codes by phone', 'authyo-chatlead' ), array(
            'placeholder' => __( 'All countries', 'authyo-chatlead' ),
            'help'        => __( 'Country codes separated by commas, for example +91, +44. Codes by SMS, WhatsApp or call then only go to these countries. Leave empty for all countries.', 'authyo-chatlead' ),
        ) );
        $this->tip( __( 'Tip: set a spending limit in your Authyo account too. It is the last protection against unexpected costs.', 'authyo-chatlead' ) );
        $this->close_section();

        $this->open_section( __( 'Who Can See Leads', 'authyo-chatlead' ), __( 'Administrators always can. Other roles you choose here can read, mark, download and delete leads, and nothing else in this plugin.', 'authyo-chatlead' ) );
        ?>
        <tr>
            <th scope="row"><?php esc_html_e( 'Other roles', 'authyo-chatlead' ); ?></th>
            <td>
                <fieldset>
                    <legend class="screen-reader-text"><?php esc_html_e( 'Other roles', 'authyo-chatlead' ); ?></legend>
                    <input type="hidden" name="authyo_chatlead_lead_roles[]" value="">
                    <?php foreach ( Authyo_ChatLead_Access::get_possible_roles() as $role => $name ) : ?>
                        <label><input type="checkbox" name="authyo_chatlead_lead_roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) get_option( Authyo_ChatLead_Access::OPTION, array() ), true ) ); ?>> <?php echo esc_html( $name ); ?></label><br>
                    <?php endforeach; ?>
                </fieldset>
            </td>
        </tr>
        <?php
        $this->close_section();
    }

    private function tab_notifications() {
        $this->open_section( __( 'Email Notifications', 'authyo-chatlead' ) );
        $this->checkbox( 'authyo_chatlead_enable_email', __( 'New leads', 'authyo-chatlead' ), __( 'Send me an email for every new lead', 'authyo-chatlead' ) );
        $this->text( 'authyo_chatlead_email_to', __( 'Send to', 'authyo-chatlead' ), array(
            'default' => get_option( 'admin_email' ),
            'help'    => __( 'Separate several addresses with commas.', 'authyo-chatlead' ),
            'when'    => 'authyo_chatlead_enable_email=1',
        ) );
        $this->text( 'authyo_chatlead_email_from', __( 'Sender address', 'authyo-chatlead' ), array(
            'type'    => 'email',
            'default' => get_option( 'admin_email' ),
            'help'    => __( 'Use an address of your own domain, or the emails may land in spam.', 'authyo-chatlead' ),
            'when'    => 'authyo_chatlead_enable_email=1',
        ) );
        $this->text( 'authyo_chatlead_email_subject', __( 'Subject', 'authyo-chatlead' ), array(
            'default' => __( 'New Lead from {site_name}', 'authyo-chatlead' ),
            'help'    => __( 'You can use {site_name}, {name}, {email} and {phone}.', 'authyo-chatlead' ),
            'when'    => 'authyo_chatlead_enable_email=1',
        ) );
        $this->test_button( 'email', __( 'Send a test email', 'authyo-chatlead' ), __( 'Sends an example to the addresses above.', 'authyo-chatlead' ), 'authyo_chatlead_enable_email=1' );
        $this->close_section();
        ?>
        <details class="authyo-ai-section authyo-advanced" <?php echo get_option( 'authyo_ai_webhook_url' ) ? 'open' : ''; ?>>
            <summary><?php esc_html_e( 'Send leads to another service (webhook)', 'authyo-chatlead' ); ?></summary>
            <p class="description"><?php esc_html_e( 'For Zapier, Make, n8n or your own system. Every new lead is sent to this address. If that fails, it is tried again for about a day.', 'authyo-chatlead' ); ?></p>
            <table class="form-table" role="presentation">
        <?php
        $problem = Authyo_AI_Webhook::get_problem();
        if ( $problem ) {
            echo '<tr><td colspan="2" style="padding-left:0"><div class="notice notice-warning inline"><p>' . esc_html( $problem ) . '</p></div></td></tr>';
        }
        $this->text( 'authyo_ai_webhook_url', __( 'Webhook address', 'authyo-chatlead' ), array(
            'type'        => 'url',
            'placeholder' => 'https://hooks.zapier.com/...',
        ) );
        $this->secret( 'authyo_ai_webhook_secret', __( 'Webhook secret', 'authyo-chatlead' ), array(
            'help' => __( 'Optional, for developers. Requests then carry an X-Authyo-Signature header (HMAC-SHA256 of the body), so the receiver can check that they come from this site.', 'authyo-chatlead' ),
        ) );
        $this->test_button( 'webhook', __( 'Send a test lead', 'authyo-chatlead' ), __( 'Sends an example lead to the address above. Uses the saved secret.', 'authyo-chatlead' ) );
        $this->close_section( 'details' );
    }

    private function tab_hours() {
        $triggers = array_values( (array) get_option( 'authyo_ai_proactive_triggers', array() ) );
        $trigger  = isset( $triggers[0] ) && is_array( $triggers[0] ) ? $triggers[0] : array();
        $name     = 'authyo_ai_proactive_triggers';

        $this->open_section( __( 'Open the Chat Automatically', 'authyo-chatlead' ), __( 'The chat opens at most once per visit, and never for visitors who already have a chat or are filling in a form.', 'authyo-chatlead' ) );
        $this->select( $name . '[type]', __( 'When', 'authyo-chatlead' ), array(
            'off'         => __( 'Never, visitors open it', 'authyo-chatlead' ),
            'time'        => __( 'After some seconds', 'authyo-chatlead' ),
            'scroll'      => __( 'After scrolling down the page', 'authyo-chatlead' ),
            'exit_intent' => __( 'When the mouse leaves the page at the top (computers only)', 'authyo-chatlead' ),
        ), array( 'value' => $trigger['type'] ?? 'off' ) );
        $this->number( $name . '[delay]', __( 'Seconds', 'authyo-chatlead' ), 10, 1, 600, array(
            'value' => $trigger['delay'] ?? 10,
            'when'  => $name . '[type]=time',
        ) );
        $this->number( $name . '[scroll_percent]', __( 'Part of the page (%)', 'authyo-chatlead' ), 50, 1, 100, array(
            'value' => $trigger['scroll_percent'] ?? 50,
            'when'  => $name . '[type]=scroll',
        ) );
        $this->textarea( $name . '[message]', __( 'Extra message', 'authyo-chatlead' ), array(
            'value' => $trigger['message'] ?? '',
            'help'  => __( 'Optional. Shown after the welcome message when the chat opens by itself.', 'authyo-chatlead' ),
            'when'  => $name . '[type]=time|scroll|exit_intent',
        ) );
        $this->close_section();

        $this->open_section( __( 'Business Hours', 'authyo-chatlead' ), __( 'Outside these hours the chat shows "Offline". Visitors can still write and leave their details.', 'authyo-chatlead' ) );
        $this->checkbox( 'authyo_ai_business_hours_enabled', __( 'Business hours', 'authyo-chatlead' ), __( 'We have fixed hours', 'authyo-chatlead' ) );
        $this->textarea( 'authyo_ai_offline_message', __( 'Message when closed', 'authyo-chatlead' ), array(
            'placeholder' => __( "We're currently offline, but feel free to leave a message!", 'authyo-chatlead' ),
            'when'        => 'authyo_ai_business_hours_enabled=1',
            'modes'       => self::WITH_AI,
        ) );
        $this->schedule();
        $this->close_section();
    }

    private function tab_data() {
        $this->open_section( __( 'Saved Chats', 'authyo-chatlead' ), __( 'Chats can contain names, addresses and other personal details. Many privacy laws ask you to delete them when you no longer need them.', 'authyo-chatlead' ) );
        $this->select( 'authyo_ai_prune_days', __( 'Delete old chats', 'authyo-chatlead' ), $this->get_day_choices( 'authyo_ai_prune_days', array( 30, 60, 90, 180, 365 ) ), array(
            'help' => __( 'Also deletes old questions the AI could not answer. We suggest 90 days. Leads are not deleted by this.', 'authyo-chatlead' ),
        ) );
        $this->close_section();

        $this->open_section( __( 'Saved Leads', 'authyo-chatlead' ) );
        $this->select( 'authyo_chatlead_prune_leads_days', __( 'Delete old leads', 'authyo-chatlead' ), $this->get_day_choices( 'authyo_chatlead_prune_leads_days', array( 90, 180, 365, 730, 1095 ) ), array(
            'help' => __( 'Runs once a day and cannot be undone. Leads that are older today are deleted too, so download them first if you need them. Chats have their own time limit above.', 'authyo-chatlead' ),
        ) );
        $this->close_section();
    }

    /**
     * Choices for a time limit.
     *
     * @param string $option Option name.
     * @param int[]  $counts Numbers of days.
     * @return string[]
     */
    private function get_day_choices( $option, $counts ) {
        $days   = array( 0 => __( 'Never, keep them forever', 'authyo-chatlead' ) );
        $counts = array_unique( array_filter( array_merge( $counts, array( absint( get_option( $option, 0 ) ) ) ) ) ); // Keep a number set in another way
        sort( $counts );
        foreach ( $counts as $count ) {
            /* translators: %d: number of days */
            $days[ $count ] = sprintf( __( 'After %d days', 'authyo-chatlead' ), $count );
        }
        return $days;
    }

    // ===== Parts of a tab =====

    /**
     * Open a white box with a table for the rows.
     *
     * @param string $title Heading.
     * @param string $help  One line under the heading.
     */
    private function open_section( $title, $help = '' ) {
        echo '<div class="authyo-ai-section"><h2>' . esc_html( $title ) . '</h2>';
        if ( $help ) {
            echo '<p class="description">' . esc_html( $help ) . '</p>';
        }
        echo '<table class="form-table" role="presentation">';
    }

    /**
     * Close the box.
     *
     * @param string $tag Element that was opened: div or details.
     */
    private function close_section( $tag = 'div' ) {
        echo '</table></' . ( 'details' === $tag ? 'details' : 'div' ) . '>';
    }

    /**
     * Open a row with its label.
     *
     * @param string $name  Option name.
     * @param string $label Label.
     * @param array  $args  'modes' and 'when' decide when the row is shown.
     */
    private function open_row( $name, $label, $args = array() ) {
        echo '<tr data-modes="' . esc_attr( $args['modes'] ?? '' ) . '" data-when="' . esc_attr( $args['when'] ?? '' ) . '">'
            . '<th scope="row"><label for="' . esc_attr( self::id( $name ) ) . '">' . esc_html( $label ) . '</label></th><td>';
    }

    private function close_row( $args = array() ) {
        if ( ! empty( $args['help'] ) ) {
            echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
        }
        echo '</td></tr>';
    }

    /**
     * Element id for an option.
     *
     * @param string $name Option name.
     * @return string
     */
    private static function id( $name ) {
        return 'field-' . trim( preg_replace( '/[^a-z0-9]+/', '-', $name ), '-' );
    }

    private static function value( $name, $args ) {
        return $args['value'] ?? get_option( $name, $args['default'] ?? '' );
    }

    private function text( $name, $label, $args = array() ) {
        $this->open_row( $name, $label, $args );
        printf(
            '<input type="%s" id="%s" name="%s" value="%s" placeholder="%s" class="regular-text">',
            esc_attr( $args['type'] ?? 'text' ),
            esc_attr( self::id( $name ) ),
            esc_attr( $name ),
            esc_attr( self::value( $name, $args ) ),
            esc_attr( $args['placeholder'] ?? '' )
        );
        $this->close_row( $args );
    }

    private function textarea( $name, $label, $args = array() ) {
        $this->open_row( $name, $label, $args );
        printf(
            '<textarea id="%s" name="%s" rows="%d" placeholder="%s" class="large-text">%s</textarea>',
            esc_attr( self::id( $name ) ),
            esc_attr( $name ),
            (int) ( $args['rows'] ?? 2 ),
            esc_attr( $args['placeholder'] ?? '' ),
            esc_textarea( self::value( $name, $args ) )
        );
        $this->close_row( $args );
    }

    private function number( $name, $label, $default, $min, $max, $args = array() ) {
        $args['default'] = $default;
        $this->open_row( $name, $label, $args );
        printf(
            '<input type="number" id="%s" name="%s" value="%s" min="%s" max="%s" step="%s" class="small-text">',
            esc_attr( self::id( $name ) ),
            esc_attr( $name ),
            esc_attr( self::value( $name, $args ) ),
            esc_attr( $min ),
            esc_attr( $max ),
            esc_attr( $args['step'] ?? '1' )
        );
        $this->close_row( $args );
    }

    private function select( $name, $label, $options, $args = array() ) {
        $this->open_row( $name, $label, $args );
        $value = self::value( $name, $args );
        echo '<select id="' . esc_attr( self::id( $name ) ) . '" name="' . esc_attr( $name ) . '" data-value="' . esc_attr( $value ) . '">';
        foreach ( $options as $key => $text ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
        }
        echo '</select>';
        $this->close_row( $args );
    }

    private function checkbox( $name, $label, $text, $args = array() ) {
        $this->open_row( $name, $label, $args );
        // The hidden 0 is sent when the box is not ticked
        printf(
            '<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s> %4$s</label>',
            esc_attr( $name ),
            esc_attr( self::id( $name ) ),
            checked( (bool) self::value( $name, $args ), true, false ),
            esc_html( $text )
        );
        $this->close_row( $args );
    }

    private function color( $name, $label, $default, $help ) {
        $this->open_row( $name, $label );
        $value = get_option( $name ) ?: $default;
        if ( preg_match( '/^#[0-9a-f]{3}$/i', $value ) ) {
            $value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3]; // The colour box needs six digits
        }
        printf(
            '<input type="color" id="%s" name="%s" value="%s" data-default="%s">',
            esc_attr( self::id( $name ) ),
            esc_attr( $name ),
            esc_attr( $value ),
            esc_attr( $default )
        );
        $this->close_row( array( 'help' => $help ) );
    }

    /**
     * A key or secret. The saved value is never shown again.
     */
    private function secret( $name, $label, $args = array() ) {
        $saved = (bool) get_option( $name );
        $this->open_row( $name, $label, $args );
        printf(
            '<input type="password" id="%s" name="%s" value="" class="regular-text" autocomplete="new-password" placeholder="%s"> ',
            esc_attr( self::id( $name ) ),
            esc_attr( $name ),
            esc_attr( $saved ? __( 'Saved. Enter a new one to replace it', 'authyo-chatlead' ) : __( 'Not saved yet', 'authyo-chatlead' ) )
        );
        if ( $saved ) {
            if ( Authyo_AI_Utils::is_unreadable( $name ) ) {
                echo '<span class="authyo-badge">' . esc_html__( 'Can no longer be read. Please enter it again', 'authyo-chatlead' ) . '</span>';
            } else {
                echo '<span class="authyo-badge ok">' . esc_html__( 'Saved and encrypted', 'authyo-chatlead' ) . '</span>';
            }
            echo '<p><label><input type="checkbox" name="authyo_remove_secret[]" value="' . esc_attr( $name ) . '"> ' . esc_html__( 'Delete the saved one', 'authyo-chatlead' ) . '</label></p>';
        } else {
            echo '<span class="authyo-badge">' . esc_html__( 'Not saved yet', 'authyo-chatlead' ) . '</span>';
        }
        if ( ! empty( $args['note'] ) ) {
            echo '<p class="description">' . wp_kses( $args['note'], array(
                'a'    => array( 'href' => true, 'target' => true, 'rel' => true, 'id' => true ),
                'span' => array( 'id' => true, 'class' => true, 'data-saved-for' => true ),
            ) ) . '</p>';
        }
        $this->close_row( $args );
    }

    /**
     * A line of advice below the fields of a section.
     */
    private function tip( $text ) {
        echo '<tr><td colspan="2" style="padding-left:0"><p class="description">' . esc_html( $text ) . '</p></td></tr>';
    }

    private function test_button( $what, $label, $help, $when = '' ) {
        ?>
        <tr data-when="<?php echo esc_attr( $when ); ?>">
            <th scope="row"><?php esc_html_e( 'Test', 'authyo-chatlead' ); ?></th>
            <td>
                <button type="button" class="button authyo-test" data-test="<?php echo esc_attr( $what ); ?>"><?php echo esc_html( $label ); ?></button>
                <span class="authyo-test-result" role="status"></span>
                <p class="description"><?php echo esc_html( $help ); ?></p>
            </td>
        </tr>
        <?php
    }

    private function schedule() {
        global $wp_locale;
        $saved = (array) get_option( 'authyo_ai_business_schedule', array() );
        ?>
        <tr data-when="authyo_ai_business_hours_enabled=1">
            <th scope="row"><?php esc_html_e( 'Hours', 'authyo-chatlead' ); ?></th>
            <td>
                <?php foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $i => $day ) : ?>
                    <?php
                    $label = $wp_locale->get_weekday( ( $i + 1 ) % 7 );
                    $times = wp_parse_args( isset( $saved[ $day ] ) && is_array( $saved[ $day ] ) ? $saved[ $day ] : array(), array( 'open' => '09:00', 'close' => '17:00', 'closed' => false ) );
                    $name  = 'authyo_ai_business_schedule[' . $day . ']';
                    ?>
                    <div class="authyo-day">
                        <span class="authyo-day-name"><?php echo esc_html( $label ); ?></span>
                        <?php
                        foreach ( array(
                            /* translators: %s: day of the week */
                            'open'  => __( '%s: opens at', 'authyo-chatlead' ),
                            /* translators: %s: day of the week */
                            'close' => __( '%s: closes at', 'authyo-chatlead' ),
                        ) as $key => $aria ) :
                            ?>
                            <input type="time" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $times[ $key ] ); ?>" aria-label="<?php echo esc_attr( sprintf( $aria, $label ) ); ?>">
                        <?php endforeach; ?>
                        <label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[closed]" value="1" <?php checked( ! empty( $times['closed'] ) ); ?>> <?php esc_html_e( 'Closed', 'authyo-chatlead' ); ?></label>
                    </div>
                <?php endforeach; ?>
                <p class="description">
                    <?php
                    /* translators: %s: time zone, for example Europe/Paris */
                    printf( esc_html__( 'In the time zone of your site: %s.', 'authyo-chatlead' ), esc_html( wp_timezone_string() ) );
                    ?>
                    <a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"><?php esc_html_e( 'Change', 'authyo-chatlead' ); ?></a>
                </p>
            </td>
        </tr>
        <?php
    }
}
