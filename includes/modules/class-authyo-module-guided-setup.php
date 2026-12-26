<?php
/**
 * Guided setup: the most important settings one after the other, in a dialog on the dashboard.
 *
 * Every step saves the same options as the Settings page, with the same checks.
 *
 * @since      1.1.0
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/includes/modules
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Module_Guided_Setup {

    const NONCE = 'authyo_guided_setup';

    /**
     * Options saved by each step. The provider comes before its key.
     */
    const OPTIONS = array(
        'mode'      => array( 'authyo_ai_chat_mode' ),
        'ai'        => array( 'authyo_ai_provider', 'authyo_ai_model', 'authyo_ai_api_key' ),
        'knowledge' => array(),
        'form'      => array(),
        'email'     => array( 'authyo_chatlead_enable_email', 'authyo_chatlead_email_to' ),
        'otp'       => array( 'authyo_chatlead_app_id', 'authyo_chatlead_client_id', 'authyo_chatlead_client_secret' ),
        'look'      => array( 'authyo_ai_widget_title', 'authyo_ai_welcome_message', 'authyo_chatlead_lead_welcome', 'authyo_ai_widget_position', 'authyo_chatlead_theme_color' ),
        'finish'    => array( 'authyo_ai_enable_widget', 'authyo_ai_prune_days' ),
    );

    private $plugin_name;
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Register hooks via the loader.
     *
     * @param Authyo_ChatLead_Loader $loader
     */
    public function init( $loader ) {
        $loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets' );
        $loader->add_action( 'admin_footer', $this, 'render_dialog' );
        $loader->add_action( 'admin_notices', $this, 'render_welcome_notice' );
        $loader->add_action( 'authyo_dashboard_setup_button', $this, 'render_button' );
        $loader->add_action( 'wp_ajax_authyo_guided_setup_save', $this, 'ajax_save' );
    }

    /**
     * Names of the steps, and the chat modes that have them.
     *
     * @return array
     */
    private function get_steps() {
        return array(
            'mode'      => array( __( 'Chat mode', 'authyo-chatlead' ), '' ),
            'ai'        => array( __( 'AI provider', 'authyo-chatlead' ), 'unified ai_only' ),
            'knowledge' => array( __( 'Knowledge', 'authyo-chatlead' ), 'unified ai_only' ),
            'form'      => array( __( 'Questions', 'authyo-chatlead' ), 'unified lead_only' ),
            'email'     => array( __( 'Email', 'authyo-chatlead' ), 'unified lead_only' ),
            'otp'       => array( __( 'Codes (OTP)', 'authyo-chatlead' ), 'unified lead_only' ),
            'look'      => array( __( 'Look', 'authyo-chatlead' ), '' ),
            'finish'    => array( __( 'Finish', 'authyo-chatlead' ), '' ),
        );
    }

    /**
     * Load the script and styles on the dashboard only.
     */
    public function enqueue_assets( $hook ) {
        if ( 'toplevel_page_' . $this->plugin_name !== $hook ) {
            return;
        }
        wp_enqueue_style( 'authyo-guided-setup', AUTHYO_CHATLEAD_URL . 'admin/css/authyo-guided-setup.css', array(), $this->version );
        wp_enqueue_script( 'authyo-guided-setup', AUTHYO_CHATLEAD_URL . 'admin/js/authyo-guided-setup.js', array( 'jquery' ), $this->version, true );
        wp_localize_script( 'authyo-guided-setup', 'authyoGuidedSetup', array(
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( self::NONCE ),
            'restUrl'   => esc_url_raw( rest_url( 'authyo-chatlead/v1/' ) ),
            'restNonce' => wp_create_nonce( 'wp_rest' ),
            'providers' => Authyo_AI_Utils::get_providers(),
            'i18n'      => array(
                'next'      => __( 'Save and continue', 'authyo-chatlead' ),
                'finish'    => __( 'Finish', 'authyo-chatlead' ),
                'saving'    => __( 'Saving...', 'authyo-chatlead' ),
                'testing'   => __( 'Testing...', 'authyo-chatlead' ),
                'sending'   => __( 'Sending...', 'authyo-chatlead' ),
                'failed'    => __( 'That did not work. Please try again.', 'authyo-chatlead' ),
                /* translators: %s: AI provider */
                'get_key'   => __( 'Get a key from %s', 'authyo-chatlead' ),
                /* translators: %s: AI provider */
                'need_key'  => __( 'Please enter your key for %s, or choose "I will add this later".', 'authyo-chatlead' ),
                'code_sent' => __( 'The code was sent. Enter it below.', 'authyo-chatlead' ),
                'code_ok'   => __( 'The code is right. Your keys work.', 'authyo-chatlead' ),
            ),
        ) );
    }

    /**
     * After activation, tell the owner on the Plugins screen where to start.
     */
    public function render_welcome_notice() {
        $screen = get_current_screen();
        if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' )
            || get_option( 'authyo_ai_wizard_completed' ) || get_option( 'authyo_ai_enable_widget' ) ) {
            return;
        }
        ?>
        <div class="notice notice-info is-dismissible">
            <p>
                <?php esc_html_e( 'Authyo ChatLead is active, but your chat is not shown yet.', 'authyo-chatlead' ); ?>
                <a href="<?php echo esc_url( Authyo_Admin_Pages::url( '', array(), 'guided-setup' ) ); ?>"><?php esc_html_e( 'Set it up now', 'authyo-chatlead' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Button on the dashboard.
     */
    public function render_button() {
        $first = ! get_option( 'authyo_ai_wizard_completed' );
        ?>
        <button type="button" id="authyo-open-guided-setup" class="button<?php echo $first ? ' button-primary' : ''; ?>"><?php esc_html_e( 'Guided setup', 'authyo-chatlead' ); ?></button>
        <?php
    }

    /**
     * Print the dialog in the footer of the dashboard.
     */
    public function render_dialog() {
        $screen = get_current_screen();
        if ( ! $screen || 'toplevel_page_' . $this->plugin_name !== $screen->id ) {
            return;
        }
        ?>
        <dialog id="authyo-guided-setup" class="authyo-gs authyo-admin-wrap" aria-labelledby="authyo-gs-title">
            <div class="authyo-gs-head">
                <h1 id="authyo-gs-title"><?php esc_html_e( 'Guided setup', 'authyo-chatlead' ); ?></h1>
                <button type="button" class="button" id="authyo-gs-close"><?php esc_html_e( 'Close', 'authyo-chatlead' ); ?></button>
            </div>
            <p class="description" id="authyo-gs-hint"><?php esc_html_e( 'Each step is saved when you continue. You can close this at any time and go on later.', 'authyo-chatlead' ); ?></p>
            <ol class="authyo-gs-progress">
                <?php foreach ( $this->get_steps() as $id => $step ) : ?>
                    <li data-progress="<?php echo esc_attr( $id ); ?>" data-modes="<?php echo esc_attr( $step[1] ); ?>"><?php echo esc_html( $step[0] ); ?></li>
                <?php endforeach; ?>
            </ol>
            <form id="authyo-gs-form" novalidate>
                <?php foreach ( array_keys( $this->get_steps() ) as $id ) : ?>
                    <fieldset data-step="<?php echo esc_attr( $id ); ?>" hidden disabled>
                        <?php call_user_func( array( $this, 'step_' . $id ) ); ?>
                    </fieldset>
                <?php endforeach; ?>
                <p id="authyo-gs-error" class="authyo-gs-error" role="alert"></p>
                <div class="authyo-gs-actions">
                    <button type="button" class="button" id="authyo-gs-back"><?php esc_html_e( 'Back', 'authyo-chatlead' ); ?></button>
                    <button type="button" class="button" id="authyo-gs-skip"><?php esc_html_e( 'I will add this later', 'authyo-chatlead' ); ?></button>
                    <button type="submit" class="button button-primary" id="authyo-gs-next"></button>
                </div>
            </form>
            <div id="authyo-gs-done" hidden>
                <div id="authyo-gs-result"></div>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank"><?php esc_html_e( 'View my site', 'authyo-chatlead' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'authyo-chatlead' ); ?></span></a>
                    <button type="button" class="button" id="authyo-gs-dashboard"><?php esc_html_e( 'Go to the dashboard', 'authyo-chatlead' ); ?></button>
                </p>
            </div>
        </dialog>
        <?php
    }

    // =========================================================================
    // Steps
    // =========================================================================

    /**
     * Heading and first sentence of a step.
     */
    private function intro( $title, $text ) {
        echo '<h2 tabindex="-1">' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p>';
    }

    /**
     * One labelled input.
     *
     * @param string $name  Option name, also used as the field name.
     * @param string $label Label.
     * @param string $value Current value.
     * @param array  $args  'type', 'help', 'placeholder', 'rows' (then it is a textarea), 'modes'.
     */
    private function input( $name, $label, $value, $args = array() ) {
        $args += array( 'type' => 'text', 'help' => '', 'placeholder' => '', 'rows' => 0, 'modes' => '' );
        $id    = 'authyo-gs-' . $name;
        ?>
        <p data-modes="<?php echo esc_attr( $args['modes'] ); ?>">
            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
            <?php if ( $args['rows'] ) : ?>
                <textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="<?php echo esc_attr( $args['rows'] ); ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
            <?php else : ?>
                <input type="<?php echo esc_attr( $args['type'] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"
                    class="<?php echo 'color' === $args['type'] ? '' : 'regular-text'; ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" <?php echo 'password' === $args['type'] ? 'autocomplete="new-password"' : ''; ?>>
            <?php endif; ?>
            <?php if ( $args['help'] ) : ?>
                <span class="description"><?php echo esc_html( $args['help'] ); ?></span>
            <?php endif; ?>
        </p>
        <?php
    }

    /**
     * One labelled list of choices.
     */
    private function choices( $name, $label, $choices, $value ) {
        $id = 'authyo-gs-' . $name;
        echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
        foreach ( $choices as $key => $text ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
        }
        echo '</select></p>';
    }

    private function step_mode() {
        $this->intro( __( 'What should your chat do?', 'authyo-chatlead' ), __( 'You can change this at any time.', 'authyo-chatlead' ) );
        $current = get_option( 'authyo_ai_chat_mode', 'unified' );
        foreach ( Authyo_AI_Chatbot::get_modes() as $mode => $info ) :
            ?>
            <p>
                <label class="authyo-gs-choice">
                    <input type="radio" name="authyo_ai_chat_mode" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $current, $mode ); ?>>
                    <span>
                        <strong><?php echo esc_html( $info[0] ); ?></strong>
                        <?php if ( 'unified' === $mode ) : ?>
                            <span class="authyo-badge new"><?php esc_html_e( 'Recommended', 'authyo-chatlead' ); ?></span>
                        <?php endif; ?>
                        <br><?php echo esc_html( $info[1] ); ?>
                    </span>
                </label>
            </p>
            <?php
        endforeach;
    }

    private function step_ai() {
        $this->intro( __( 'Connect an AI provider', 'authyo-chatlead' ), __( 'The company whose AI writes the answers. You need your own account and key there; the provider bills you for the use.', 'authyo-chatlead' ) );
        $this->choices( 'authyo_ai_provider', __( 'Provider', 'authyo-chatlead' ), wp_list_pluck( Authyo_AI_Utils::get_providers(), 'name' ), get_option( 'authyo_ai_provider', 'openai' ) );
        $saved_for = get_option( 'authyo_ai_api_key' ) ? get_option( 'authyo_ai_key_provider', 'openai' ) : '';
        $this->input( 'authyo_ai_api_key', __( 'API key', 'authyo-chatlead' ), '', array( 'type' => 'password' ) );
        ?>
        <p id="authyo-gs-key-info" data-saved-for="<?php echo esc_attr( $saved_for ); ?>">
            <a href="#" target="_blank" rel="noopener"></a>
            <span class="description"><?php esc_html_e( 'A key for this provider is saved. Leave the box empty to keep it.', 'authyo-chatlead' ); ?></span>
        </p>
        <p>
            <label for="authyo-gs-authyo_ai_model"><?php esc_html_e( 'Model', 'authyo-chatlead' ); ?></label>
            <select id="authyo-gs-authyo_ai_model" name="authyo_ai_model" data-value="<?php echo esc_attr( get_option( 'authyo_ai_model', '' ) ); ?>"></select>
        </p>
        <p>
            <button type="button" class="button" id="authyo-gs-test-ai"><?php esc_html_e( 'Test the AI', 'authyo-chatlead' ); ?></button>
            <span class="authyo-test-result" role="status"></span>
        </p>
        <?php
    }

    private function step_knowledge() {
        $stats = ( new Authyo_AI_Knowledge_Base() )->get_stats();
        $count = (int) ( $stats['total_sources'] ?? 0 );
        $this->intro( __( 'Tell the AI about your business', 'authyo-chatlead' ), __( 'The AI only answers from what you add here. You can add more under Knowledge.', 'authyo-chatlead' ) );
        if ( $count ) {
            /* translators: %d: number of texts and web pages */
            echo '<p>' . esc_html( sprintf( _n( '%d text or web page is saved already.', '%d texts and web pages are saved already.', $count, 'authyo-chatlead' ), $count ) ) . '</p>';
        }
        $this->input( 'kb_url', __( 'Address of a web page', 'authyo-chatlead' ), '', array(
            'type'        => 'url',
            'placeholder' => home_url( '/about/' ),
            'help'        => __( 'For example your "About us" or "Contact" page. Its text is copied.', 'authyo-chatlead' ),
        ) );
        $this->input( 'kb_text', __( 'And/or a text', 'authyo-chatlead' ), '', array(
            'rows'        => 5,
            'placeholder' => __( 'What you offer, opening hours, prices, frequent questions...', 'authyo-chatlead' ),
        ) );
    }

    private function step_form() {
        $this->intro( __( 'What should the chat ask?', 'authyo-chatlead' ), __( 'Turn off what you do not need. You can change the texts and add questions under Lead Form.', 'authyo-chatlead' ) );
        if ( 'builtin' !== get_option( 'authyo_ai_form_source', 'builtin' ) ) {
            echo '<p>' . esc_html__( 'Your chat asks the fields of a form of another plugin. The questions below are used only if that form is not available.', 'authyo-chatlead' ) . '</p>';
        }
        $config = Authyo_ChatLead_Form_Manager::get_saved_config();
        $roles  = array_column( Authyo_ChatLead_Form_Manager::with_roles( $config['fields'] ), 'role' );
        ?>
        <ul class="authyo-gs-fields">
            <?php foreach ( $config['fields'] as $i => $field ) : ?>
                <?php $can_verify = in_array( $roles[ $i ], array( 'email', 'phone' ), true ); ?>
                <li>
                    <input type="hidden" name="fields[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo esc_attr( $field['label'] ); ?>">
                    <label>
                        <input type="checkbox" name="fields[<?php echo esc_attr( $i ); ?>][enabled]" value="1" <?php checked( $field['enabled'] ); ?>>
                        <?php echo esc_html( $field['label'] ); ?>
                    </label>
                    <?php if ( $can_verify ) : ?>
                        <input type="hidden" name="fields[<?php echo esc_attr( $i ); ?>][verify_otp]" value="0">
                        <label>
                            <input type="checkbox" name="fields[<?php echo esc_attr( $i ); ?>][verify_otp]" value="1" <?php checked( ! isset( $field['verify_otp'] ) || $field['verify_otp'] ); ?>>
                            <?php esc_html_e( 'Verify with a code (OTP)', 'authyo-chatlead' ); ?>
                        </label>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }

    private function step_email() {
        $this->intro( __( 'Get an email for new leads', 'authyo-chatlead' ), __( 'All leads are also listed under Leads & Chats.', 'authyo-chatlead' ) );
        ?>
        <p>
            <input type="hidden" name="authyo_chatlead_enable_email" value="0">
            <label><input type="checkbox" name="authyo_chatlead_enable_email" value="1" <?php checked( (bool) get_option( 'authyo_chatlead_enable_email' ) || ! get_option( 'authyo_ai_wizard_completed' ) ); ?>> <?php esc_html_e( 'Send me an email for every new lead', 'authyo-chatlead' ); ?></label>
        </p>
        <?php
        $this->input( 'authyo_chatlead_email_to', __( 'Send to', 'authyo-chatlead' ), get_option( 'authyo_chatlead_email_to' ) ?: get_option( 'admin_email' ), array(
            'help' => __( 'Separate several addresses with commas.', 'authyo-chatlead' ),
        ) );
    }

    private function step_otp() {
        $this->intro( __( 'Check email and phone with a code', 'authyo-chatlead' ), __( 'Optional. Visitors get a code by email, SMS, WhatsApp or call and enter it in the chat. This needs an Authyo account.', 'authyo-chatlead' ) );
        $this->input( 'authyo_chatlead_app_id', __( 'App ID', 'authyo-chatlead' ), get_option( 'authyo_chatlead_app_id', '' ) );
        $this->input( 'authyo_chatlead_client_id', __( 'Client ID', 'authyo-chatlead' ), get_option( 'authyo_chatlead_client_id', '' ) );
        $this->input( 'authyo_chatlead_client_secret', __( 'Client secret', 'authyo-chatlead' ), '', array(
            'type' => 'password',
            'help' => Authyo_AI_Utils::is_unreadable( 'authyo_chatlead_client_secret' ) ? __( 'The saved secret can no longer be read. Please enter it again.', 'authyo-chatlead' ) : ( get_option( 'authyo_chatlead_client_secret' ) ? __( 'A secret is saved. Leave the box empty to keep it.', 'authyo-chatlead' ) : '' ),
        ) );
        ?>
        <p><a href="https://app.authyo.io/account/welcome?utm_source=plugin-authyo-chatlead" target="_blank" rel="noopener"><?php esc_html_e( 'Get these three from your Authyo account', 'authyo-chatlead' ); ?></a></p>
        <details>
            <summary><?php esc_html_e( 'Test: send a code to myself', 'authyo-chatlead' ); ?></summary>
            <p>
                <label for="authyo-gs-test-email"><?php esc_html_e( 'Your email address', 'authyo-chatlead' ); ?></label>
                <input type="email" id="authyo-gs-test-email" class="regular-text" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
                <button type="button" class="button" id="authyo-gs-send-code"><?php esc_html_e( 'Save the keys and send a code', 'authyo-chatlead' ); ?></button>
            </p>
            <p id="authyo-gs-code-row" hidden>
                <label for="authyo-gs-code"><?php esc_html_e( 'Code', 'authyo-chatlead' ); ?></label>
                <input type="text" id="authyo-gs-code" inputmode="numeric" maxlength="8" autocomplete="one-time-code">
                <button type="button" class="button" id="authyo-gs-check-code"><?php esc_html_e( 'Check the code', 'authyo-chatlead' ); ?></button>
            </p>
            <p class="authyo-test-result" id="authyo-gs-code-result" role="status"></p>
        </details>
        <?php
    }

    private function step_look() {
        $this->intro( __( 'How should it look?', 'authyo-chatlead' ), __( 'More choices, with a preview, are in Settings under Design.', 'authyo-chatlead' ) );
        $this->input( 'authyo_ai_widget_title', __( 'Title', 'authyo-chatlead' ), get_option( 'authyo_ai_widget_title', '' ), array(
            'placeholder' => __( 'For example: Chat With Us', 'authyo-chatlead' ),
        ) );
        $this->input( 'authyo_ai_welcome_message', __( 'Welcome message', 'authyo-chatlead' ), get_option( 'authyo_ai_welcome_message', __( 'Hi! How can I help you today?', 'authyo-chatlead' ) ), array(
            'rows'  => 2,
            'modes' => 'unified ai_only',
        ) );
        $this->input( 'authyo_chatlead_lead_welcome', __( 'Welcome message', 'authyo-chatlead' ), get_option( 'authyo_chatlead_lead_welcome', '' ), array(
            'rows'        => 2,
            'placeholder' => __( 'Hi! Leave your details here and our team will contact you.', 'authyo-chatlead' ),
            'modes'       => 'lead_only',
        ) );
        $this->choices( 'authyo_ai_widget_position', __( 'Position', 'authyo-chatlead' ), array(
            'bottom-right' => __( 'Bottom Right', 'authyo-chatlead' ),
            'bottom-left'  => __( 'Bottom Left', 'authyo-chatlead' ),
        ), get_option( 'authyo_ai_widget_position', 'bottom-right' ) );
        $this->input( 'authyo_chatlead_theme_color', __( 'Main color', 'authyo-chatlead' ), get_option( 'authyo_chatlead_theme_color' ) ?: '#0073aa', array( 'type' => 'color' ) );
    }

    private function step_finish() {
        $this->intro( __( 'Last questions', 'authyo-chatlead' ), __( 'After this you see what is ready and what is still missing.', 'authyo-chatlead' ) );
        ?>
        <p>
            <input type="hidden" name="authyo_ai_enable_widget" value="0">
            <label><input type="checkbox" name="authyo_ai_enable_widget" value="1" <?php checked( (bool) get_option( 'authyo_ai_enable_widget' ) || ! get_option( 'authyo_ai_wizard_completed' ) ); ?>> <?php esc_html_e( 'Show the chat on all pages', 'authyo-chatlead' ); ?></label>
        </p>
        <?php
        $days    = get_option( 'authyo_ai_prune_days', null );
        $choices = array(
            0   => __( 'Never', 'authyo-chatlead' ),
            30  => __( 'After 30 days', 'authyo-chatlead' ),
            90  => __( 'After 90 days (recommended)', 'authyo-chatlead' ),
            365 => __( 'After one year', 'authyo-chatlead' ),
        );
        if ( null === $days ) {
            // Suggest 90 days, but never delete chats of an existing site by a preset choice
            $days = $this->has_old_chats() ? 0 : 90;
        }
        if ( ! isset( $choices[ (int) $days ] ) ) {
            /* translators: %d: number of days */
            $choices[ (int) $days ] = sprintf( __( 'After %d days', 'authyo-chatlead' ), $days );
        }
        $this->choices( 'authyo_ai_prune_days', __( 'Delete saved chats', 'authyo-chatlead' ), $choices, (int) $days );
        echo '<p class="description">' . esc_html__( 'Chats can contain personal details, so keep them only as long as you need them. Leads are not deleted.', 'authyo-chatlead' ) . '</p>';
    }

    /**
     * Whether there are chats that a limit of 90 days would delete.
     */
    private function has_old_chats() {
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . 'authyo_ai_conversations' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from trusted $wpdb->prefix
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE created_at < %s LIMIT 1", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
    }

    // =========================================================================
    // Saving
    // =========================================================================

    /**
     * Save one step.
     */
    public function ajax_save() {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'You are not allowed to do this.', 'authyo-chatlead' ), 403 );
        }
        $step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
        if ( ! isset( self::OPTIONS[ $step ] ) ) {
            wp_send_json_error( __( 'That did not work. Please try again.', 'authyo-chatlead' ), 400 );
        }

        foreach ( self::OPTIONS[ $step ] as $option ) {
            if ( isset( $_POST[ $option ] ) && is_string( $_POST[ $option ] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- update_option() runs the check registered for this option in Authyo_AI_Settings::register_settings().
                update_option( $option, trim( wp_unslash( $_POST[ $option ] ) ) );
            }
        }
        $errors = get_settings_errors();
        if ( $errors ) {
            wp_send_json_error( wp_strip_all_tags( $errors[0]['message'] ) );
        }

        $result = true;
        if ( 'knowledge' === $step ) {
            $result = $this->save_knowledge();
        } elseif ( 'form' === $step ) {
            $result = $this->save_form();
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        if ( 'finish' === $step ) {
            update_option( 'authyo_ai_wizard_completed', true );
            ob_start();
            ( new Authyo_Admin_Pages( $this->plugin_name, $this->version ) )->render_checklist( true );
            wp_send_json_success( ob_get_clean() );
        }
        wp_send_json_success( array( 'has_ai_key' => Authyo_AI_Utils::has_ai_key() ) );
    }

    /**
     * @return true|WP_Error
     */
    private function save_knowledge() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in ajax_save().
        $url  = isset( $_POST['kb_url'] ) ? esc_url_raw( wp_unslash( $_POST['kb_url'] ) ) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_lines() removes the tags and keeps the lines.
        $text = isset( $_POST['kb_text'] ) ? Authyo_AI_Utils::clean_lines( wp_unslash( $_POST['kb_text'] ) ) : '';
        // phpcs:enable
        $base   = new Authyo_AI_Knowledge_Base();
        $result = true;
        if ( '' !== $text ) {
            $result = $base->add_text( __( 'About us', 'authyo-chatlead' ), $text );
        }
        if ( '' !== $url && ! is_wp_error( $result ) ) {
            $result = $base->add_url( $url );
        }
        return is_wp_error( $result ) ? $result : true;
    }

    /**
     * Change only the switches of the questions; texts and order stay as they are.
     *
     * @return true|WP_Error
     */
    private function save_form() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in ajax_save(); only compared and read as on/off.
        $posted = isset( $_POST['fields'] ) ? (array) wp_unslash( $_POST['fields'] ) : array();
        $config = Authyo_ChatLead_Form_Manager::get_saved_config();
        foreach ( $config['fields'] as $i => $field ) {
            // The form was changed in another window. Older versions saved "<" as "&lt;", which the browser sends as "<".
            $label = isset( $posted[ $i ]['label'] ) && is_string( $posted[ $i ]['label'] ) ? $posted[ $i ]['label'] : '';
            if ( wp_specialchars_decode( $label, ENT_QUOTES ) !== wp_specialchars_decode( $field['label'], ENT_QUOTES ) ) {
                return new WP_Error( 'changed', __( 'The questions were changed somewhere else. Please reload this page.', 'authyo-chatlead' ) );
            }
            $config['fields'][ $i ]['enabled'] = ! empty( $posted[ $i ]['enabled'] );
            if ( isset( $posted[ $i ]['verify_otp'] ) ) {
                $config['fields'][ $i ]['verify_otp'] = ! empty( $posted[ $i ]['verify_otp'] );
            }
        }
        return Authyo_ChatLead_Form_Manager::save_fields( $config['fields'], $config['success_message'] );
    }
}
