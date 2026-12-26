<?php
/**
 * The admin menu, the dashboard and the pages with tabs.
 *
 * @since      1.0.5
 * @package    Authyo_ChatLead
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Authyo_Admin_Pages {

    /**
     * Slug of the dashboard, and start of all other page slugs.
     */
    const SLUG = 'authyo-chatlead';

    /**
     * Pages of older versions: old slug => where it is now (page, arguments, tab).
     */
    const MOVED = array(
        'form-builder'      => array( 'form' ),
        'form-integrations' => array( 'form', array( 'tab' => 'source' ) ),
        'leads'             => array( 'leads-chats' ),
        'chat-records'      => array( 'leads-chats', array(), 'chats' ),
        'ai-chatbot'        => array( 'settings' ),
        'knowledge-base'    => array( 'knowledge' ),
        'parameters'        => array( 'knowledge', array(), 'params' ),
        'analytics'         => array( 'analytics-hub' ),
        'usage'             => array( 'analytics-hub', array(), 'usage' ),
        'setup-wizard'      => array( '', array(), 'guided-setup' ),
        // Hidden while the chat works without AI
        'knowledge'         => array( 'settings' ),
        'analytics-hub'     => array( 'settings' ),
    );

    private $plugin_name;
    private $version;

    /**
     * Hook suffix => page, for the scripts and styles.
     *
     * @var array
     */
    private $hooks = array();

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;
    }

    /**
     * Address of one of the plugin's pages.
     *
     * @param string $page Page without the common start, '' for the dashboard.
     * @param array  $args Extra URL arguments.
     * @param string $tab  Tab to open.
     * @return string
     */
    public static function url( $page = '', $args = array(), $tab = '' ) {
        $args = array( 'page' => self::SLUG . ( $page ? '-' . $page : '' ) ) + $args;
        return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) ) . ( $tab ? '#' . $tab : '' );
    }

    /**
     * Is AI part of the chosen chat mode?
     *
     * @return bool
     */
    private function uses_ai() {
        return get_option( 'authyo_ai_chat_mode', 'unified' ) !== 'lead_only';
    }

    // =========================================================================
    // Menu and assets
    // =========================================================================

    /**
     * Register the menu.
     */
    public function register_menu() {
        global $menu;

        $name = __( 'Authyo ChatLead', 'authyo-chatlead' );
        if ( ! current_user_can( 'manage_options' ) ) {
            // People who may only work with the leads see one page
            $hook = add_menu_page( __( 'Leads', 'authyo-chatlead' ), __( 'Chat Leads', 'authyo-chatlead' ), Authyo_ChatLead_Access::CAP, self::SLUG . '-leads-chats', array( $this, 'render_leads_chats' ), 'dashicons-format-chat', 26 );
            $this->hooks[ $hook ] = 'leads-chats';
            add_action( 'load-' . $hook, array( $this, 'add_screen_options' ) );
            return;
        }
        $hook = add_menu_page( $name, $name, 'manage_options', self::SLUG, array( $this, 'render_dashboard' ), 'dashicons-format-chat', 26 );
        $this->hooks[ $hook ] = '';

        $new   = self::count_leads( 'new' );
        $count = '';
        if ( $new ) {
            /* translators: %s: number of new leads */
            $label = sprintf( _n( '%s new lead', '%s new leads', $new, 'authyo-chatlead' ), number_format_i18n( $new ) );
            $count = ' <span class="awaiting-mod"><span aria-hidden="true">' . esc_html( number_format_i18n( $new ) ) . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
            // Added afterwards, because WordPress builds page names from the menu title
            foreach ( $menu as $i => $item ) {
                if ( isset( $item[2] ) && self::SLUG === $item[2] ) {
                    $menu[ $i ][0] .= $count; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- only adds the number to our own item.
                }
            }
        }

        $pages = array(
            ''            => array( __( 'Dashboard', 'authyo-chatlead' ), 'render_dashboard' ),
            'leads-chats' => array( __( 'Leads & Chats', 'authyo-chatlead' ), 'render_leads_chats' ),
            'form'        => array( __( 'Lead Form', 'authyo-chatlead' ), 'render_form' ),
        );
        if ( $this->uses_ai() ) {
            $pages['knowledge']     = array( __( 'Knowledge', 'authyo-chatlead' ), 'render_knowledge' );
            $pages['analytics-hub'] = array( __( 'Analytics', 'authyo-chatlead' ), 'render_analytics_hub' );
        }
        $pages['settings'] = array( __( 'Settings', 'authyo-chatlead' ), 'render_settings' );

        foreach ( $pages as $page => $info ) {
            $hook = add_submenu_page(
                self::SLUG,
                $info[0],
                $info[0] . ( 'leads-chats' === $page ? $count : '' ),
                'manage_options',
                self::SLUG . ( $page ? '-' . $page : '' ),
                array( $this, $info[1] )
            );
            $this->hooks[ $hook ] = $page;
            if ( 'leads-chats' === $page ) {
                add_action( 'load-' . $hook, array( $this, 'add_screen_options' ) );
            }
        }
    }

    /**
     * "Screen Options" of the list of leads.
     */
    public function add_screen_options() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides what is shown.
        if ( ! isset( $_GET['action'] ) || 'view' !== $_GET['action'] ) {
            add_screen_option( 'per_page', array( 'label' => __( 'Leads per page', 'authyo-chatlead' ), 'default' => 20, 'option' => 'authyo_leads_per_page' ) );
        }
    }

    /**
     * @param mixed  $keep   Value to save, false for none (not used).
     * @param string $option Name of the option (not used).
     * @param mixed  $value  Number typed by the user.
     * @return int
     */
    public static function save_leads_per_page( $keep, $option, $value ) {
        return max( 1, min( 500, absint( $value ) ) );
    }

    /**
     * Send bookmarks and links of older versions to the page that replaced them.
     */
    public function redirect_moved_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides where to go.
        $slug  = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $start = self::SLUG . '-';
        $old   = strpos( $slug, $start ) === 0 ? substr( $slug, strlen( $start ) ) : '';
        if ( isset( self::MOVED[ $old ] ) && current_user_can( 'manage_options' ) ) {
            wp_safe_redirect( self::url( ...self::MOVED[ $old ] ) );
            exit;
        }
    }

    /**
     * Load the scripts and styles of the open page.
     *
     * @param string $hook Hook suffix of the page.
     */
    public function enqueue_assets( $hook ) {
        if ( ! isset( $this->hooks[ $hook ] ) ) {
            return;
        }
        $this->style( 'authyo-ai-admin' );

        switch ( $this->hooks[ $hook ] ) {
            case 'settings':
                $this->script( 'authyo-settings', array(
                    'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                    'ajaxNonce' => wp_create_nonce( 'authyo_test_settings' ),
                    'restUrl'   => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                    'restNonce' => wp_create_nonce( 'wp_rest' ),
                    'providers' => Authyo_AI_Utils::get_providers(),
                    'i18n'      => array(
                        /* translators: %s: AI provider */
                        'get_key'   => __( 'Get a key from %s', 'authyo-chatlead' ),
                        /* translators: 1: AI provider of the saved key, 2: chosen AI provider */
                        'other_key' => __( 'The saved key is for %1$s. Enter a key for %2$s.', 'authyo-chatlead' ),
                        'testing'   => __( 'Testing...', 'authyo-chatlead' ),
                        'use_default' => __( 'Use the default', 'authyo-chatlead' ),
                        'failed'    => __( 'The test could not be run. Please reload the page and try again.', 'authyo-chatlead' ),
                        'title'     => __( 'Chat With Us', 'authyo-chatlead' ),
                        'welcome'   => __( 'Hi! How can I help you today?', 'authyo-chatlead' ),
                    ),
                ) );
                break;

            case 'form':
                $this->style( 'authyo-chatlead-form-builder' );
                if ( $this->is_form_source_tab() ) {
                    $this->script( 'authyo-form-source' );
                } else {
                    $this->script( 'authyo-chatlead-form-builder', Authyo_ChatLead_Admin::get_builder_params(), 'authyoFormBuilder' );
                }
                break;

            case 'knowledge':
                $this->script( 'authyo-knowledge', array(
                    'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                    'nonce'   => wp_create_nonce( 'wp_rest' ),
                    'i18n'    => array(
                        'error'          => __( 'That did not work. Please reload the page and try again.', 'authyo-chatlead' ),
                        'saving'         => __( 'Saving...', 'authyo-chatlead' ),
                        'saved'          => __( 'Saved.', 'authyo-chatlead' ),
                        'loading'        => __( 'Loading...', 'authyo-chatlead' ),
                        'show'           => __( 'Show text', 'authyo-chatlead' ),
                        'hide'           => __( 'Hide text', 'authyo-chatlead' ),
                        'remove'         => __( 'Delete', 'authyo-chatlead' ),
                        'edit'           => __( 'Edit', 'authyo-chatlead' ),
                        'turn_on'        => __( 'Turn on', 'authyo-chatlead' ),
                        'turn_off'       => __( 'Turn off', 'authyo-chatlead' ),
                        'off'            => __( 'Off', 'authyo-chatlead' ),
                        'text'           => __( 'Text', 'authyo-chatlead' ),
                        /* translators: %s: number of words */
                        'words'          => __( 'Words: %s', 'authyo-chatlead' ),
                        /* translators: %s: list of keywords */
                        'keywords'       => __( 'Keywords: %s', 'authyo-chatlead' ),
                        /* translators: %s: number */
                        'used'           => __( 'Times used: %s', 'authyo-chatlead' ),
                        'add_answer'     => __( 'Add a Fixed Answer', 'authyo-chatlead' ),
                        'edit_answer'    => __( 'Edit the Fixed Answer', 'authyo-chatlead' ),
                        'add_text'       => __( 'Add a Text', 'authyo-chatlead' ),
                        'edit_text'      => __( 'Edit the Text', 'authyo-chatlead' ),
                        'add_button'     => __( 'Add text', 'authyo-chatlead' ),
                        'save_button'    => __( 'Save', 'authyo-chatlead' ),
                        'no_content'     => __( 'Nothing here yet. Start with your "About us" or "Contact" page.', 'authyo-chatlead' ),
                        'no_answers'     => __( 'Nothing here yet.', 'authyo-chatlead' ),
                        'confirm_delete' => __( 'Delete this? This cannot be undone.', 'authyo-chatlead' ),
                        'confirm_clear'  => __( 'Delete all texts and web pages? The AI can then not answer questions. This cannot be undone.', 'authyo-chatlead' ),
                    ),
                ), 'authyoKnowledge' );
                break;

            case 'leads-chats':
                $this->style( 'authyo-chatlead-leads' );
                $this->script( 'authyo-chats', array(
                    'restUrl' => esc_url_raw( rest_url( 'authyo-chatlead/v1/ai/' ) ),
                    'nonce'   => wp_create_nonce( 'wp_rest' ),
                    'i18n'    => array(
                        'error'          => __( 'That did not work. Please reload the page and try again.', 'authyo-chatlead' ),
                        'date'           => __( 'Date', 'authyo-chatlead' ),
                        'first'          => __( 'First message', 'authyo-chatlead' ),
                        'messages'       => __( 'Messages', 'authyo-chatlead' ),
                        'marks'          => __( 'Notes', 'authyo-chatlead' ),
                        'lead'           => __( 'Lead', 'authyo-chatlead' ),
                        'unanswered'     => __( 'Question without answer', 'authyo-chatlead' ),
                        'good'           => __( 'Rated good', 'authyo-chatlead' ),
                        'bad'            => __( 'Rated bad', 'authyo-chatlead' ),
                        'view'           => __( 'Read', 'authyo-chatlead' ),
                        'hide'           => __( 'Close', 'authyo-chatlead' ),
                        'remove'         => __( 'Delete', 'authyo-chatlead' ),
                        'visitor'        => __( 'Visitor', 'authyo-chatlead' ),
                        'chat'           => __( 'Chat', 'authyo-chatlead' ),
                        'newer'          => __( 'Newer', 'authyo-chatlead' ),
                        'older'          => __( 'Older', 'authyo-chatlead' ),
                        /* translators: 1: page number, 2: number of pages */
                        'page'           => __( 'Page %1$s of %2$s', 'authyo-chatlead' ),
                        'no_chats'       => __( 'No chats yet. A chat is saved when a visitor writes something.', 'authyo-chatlead' ),
                        'no_match'       => __( 'No chats match your search.', 'authyo-chatlead' ),
                        'confirm_delete' => __( 'Delete this chat? This cannot be undone.', 'authyo-chatlead' ),
                    ),
                ), 'authyoChats' );
                break;

            case 'analytics-hub':
                Authyo_Module_Analytics::enqueue();
                break;
        }

        // Last, so that it sees the fields as the other scripts prepared them
        $this->script( 'authyo-admin' );
    }

    private function style( $file ) {
        wp_enqueue_style( $file, AUTHYO_CHATLEAD_URL . 'admin/css/' . $file . '.css', array(), $this->version );
    }

    /**
     * Load a script of the plugin, with its data.
     *
     * @param string $file   File name without .js, also the handle.
     * @param array  $params Data for the script.
     * @param string $name   Name of the JavaScript variable with the data.
     */
    private function script( $file, $params = array(), $name = 'authyoSettings' ) {
        wp_enqueue_script( $file, AUTHYO_CHATLEAD_URL . 'admin/js/' . $file . '.js', array( 'jquery' ), $this->version, true );
        if ( $params ) {
            wp_localize_script( $file, $name, $params );
        }
    }

    /**
     * Tell the owner about unusual use, on the pages of the plugin. Nothing was blocked.
     */
    public function show_use_notice() {
        $screen = get_current_screen();
        if ( ! $screen || ! isset( $this->hooks[ $screen->id ] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $texts = array(
            /* translators: 1: number, 2: date and time */
            'ai_chat'  => __( 'Many more AI answers than usual: %1$s in one hour (%2$s). The chat keeps working. If you did not expect so many visitors, check the use and the spending limit in your account at the AI provider.', 'authyo-chatlead' ),
            /* translators: 1: number, 2: date and time */
            'send_otp' => __( 'Many more codes than usual: %1$s in one hour (%2$s). The chat keeps working. If you did not expect so many visitors, check the use and the spending limit in your Authyo account.', 'authyo-chatlead' ),
        );
        foreach ( Authyo_ChatLead_Guard::get_noticed() as $action => $found ) {
            $time = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $found[0] );
            echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( $texts[ $action ], number_format_i18n( $found[1] ), $time ) ) . '</p></div>';
        }
    }

    // =========================================================================
    // Dashboard
    // =========================================================================

    /**
     * Number of leads.
     *
     * @param string $status Only leads with this status, or '' for all.
     * @return int
     */
    private static function count_leads( $status = '' ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}authyo_chatlead_leads WHERE %s = '' OR lead_status = %s",
            $status,
            $status
        ) );
    }

    /**
     * How many parts of the setup need the owner.
     *
     * @param array $rows See get_checklist().
     * @return int
     */
    private function count_missing( $rows ) {
        return count( array_filter( $rows, function ( $row ) {
            return 'todo' === $row[0];
        } ) );
    }

    private function get_status_text( $missing ) {
        return $missing
            /* translators: %d: number of things to do */
            ? sprintf( _n( '%d thing needs your attention', '%d things need your attention', $missing, 'authyo-chatlead' ), $missing )
            : ( get_option( 'authyo_ai_enable_widget' ) ? __( 'Your chat is running', 'authyo-chatlead' ) : __( 'The chat is off, except on pages with the shortcode', 'authyo-chatlead' ) );
    }

    /**
     * List what is ready and what is missing, with links.
     *
     * @param bool $heading Whether to start with the result as a heading.
     */
    public function render_checklist( $heading = false ) {
        $rows   = $this->get_checklist();
        $icons  = array( 'ok' => 'yes-alt', 'todo' => 'warning', 'info' => 'info-outline' );
        $states = array(
            'ok'   => __( 'Done', 'authyo-chatlead' ),
            'todo' => __( 'Needs attention', 'authyo-chatlead' ),
            'info' => __( 'Note', 'authyo-chatlead' ),
        );
        if ( $heading ) {
            echo '<h2>' . esc_html( $this->get_status_text( $this->count_missing( $rows ) ) ) . '</h2>';
        }
        ?>
        <ul class="authyo-checklist">
            <?php foreach ( $rows as $row ) : ?>
                <li class="<?php echo esc_attr( $row[0] ); ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr( $icons[ $row[0] ] ); ?>" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php echo esc_html( $states[ $row[0] ] ); ?>:</span>
                    <span class="authyo-checklist-text"><strong><?php echo esc_html( $row[1] ); ?></strong> <?php echo esc_html( $row[2] ); ?></span>
                    <?php if ( $row[4] ) : ?>
                        <a href="<?php echo esc_url( $row[4] ); ?>"><?php echo esc_html( $row[3] ); ?><span class="screen-reader-text">: <?php echo esc_html( $row[1] ); ?></span></a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }

    /**
     * The parts of the setup and how far they are.
     *
     * @return array Rows of state (ok, todo: the chat does not work without it, or info), name, text, link text and link.
     */
    private function get_checklist() {
        $mode    = get_option( 'authyo_ai_chat_mode', 'unified' );
        $rows    = array();
        $visible = (bool) get_option( 'authyo_ai_enable_widget' );

        $rows[] = array(
            $visible ? 'ok' : 'info',
            __( 'Chat on your site', 'authyo-chatlead' ),
            $visible ? __( 'Shown on all pages.', 'authyo-chatlead' ) : __( 'Off. It only appears on pages with the shortcode [authyo_chatlead].', 'authyo-chatlead' ),
            __( 'Change', 'authyo-chatlead' ),
            self::url( 'settings', array(), 'general' ),
        );

        if ( $this->uses_ai() ) {
            $providers = Authyo_AI_Utils::get_providers();
            $provider  = get_option( 'authyo_ai_provider', 'openai' );
            $provider  = isset( $providers[ $provider ] ) ? $providers[ $provider ]['name'] : $provider;
            $error     = get_option( 'authyo_ai_last_error' );
            $state     = 'ok';
            /* translators: %s: AI provider */
            $text = sprintf( __( '%s, key saved.', 'authyo-chatlead' ), $provider );
            if ( ! Authyo_AI_Utils::has_ai_key() ) {
                $state = 'todo';
                /* translators: %s: AI provider */
                $text = sprintf( __( 'The AI cannot answer yet. Enter your key for %s.', 'authyo-chatlead' ), $provider );
                if ( Authyo_AI_Utils::is_unreadable( 'authyo_ai_api_key' ) ) {
                    $text = __( 'The saved key can no longer be read, probably because the site was moved. Please enter it again.', 'authyo-chatlead' );
                }
            } elseif ( is_array( $error ) && isset( $error['time'], $error['message'] ) ) {
                $state = 'todo';
                /* translators: 1: time, for example "5 minutes", 2: error message */
                $text = sprintf( __( 'The last answer failed %1$s ago: %2$s', 'authyo-chatlead' ), human_time_diff( $error['time'] ), $error['message'] );
            }
            $rows[] = array( $state, __( 'AI provider', 'authyo-chatlead' ), $text, __( 'Change', 'authyo-chatlead' ), self::url( 'settings', array(), 'ai' ) );

            $knowledge  = ( new Authyo_AI_Knowledge_Base() )->get_stats();
            $parameters = ( new Authyo_AI_Parameters() )->get_stats();
            $sources    = (int) ( $knowledge['total_sources'] ?? 0 );
            $rows[]     = array(
                $sources ? 'ok' : 'todo',
                __( 'Knowledge', 'authyo-chatlead' ),
                $sources
                    /* translators: 1: number of texts and web pages, 2: number of fixed answers */
                    ? sprintf( __( 'Texts and web pages: %1$s. Fixed answers: %2$s.', 'authyo-chatlead' ), number_format_i18n( $sources ), number_format_i18n( $parameters['active'] ?? 0 ) )
                    : __( 'Empty. The AI only answers from what you add here.', 'authyo-chatlead' ),
                $sources ? __( 'Change', 'authyo-chatlead' ) : __( 'Add content', 'authyo-chatlead' ),
                self::url( 'knowledge' ),
            );
        }

        if ( 'ai_only' !== $mode ) {
            $sources = array( 'cf7' => __( 'Contact Form 7', 'authyo-chatlead' ), 'wpforms' => __( 'WPForms', 'authyo-chatlead' ) );
            $source  = get_option( 'authyo_ai_form_source', 'builtin' );
            $active  = array( 'cf7' => defined( 'WPCF7_VERSION' ), 'wpforms' => function_exists( 'wpforms' ) );
            $form    = ! empty( $active[ $source ] ) ? get_post( absint( get_option( 'authyo_ai_form_id', 0 ) ) ) : null;
            $rows[]  = array(
                'ok',
                __( 'Lead form', 'authyo-chatlead' ),
                $form ? $sources[ $source ] . ': ' . $form->post_title : __( 'Your own questions.', 'authyo-chatlead' ),
                __( 'Change', 'authyo-chatlead' ),
                self::url( 'form', $form ? array( 'tab' => 'source' ) : array() ),
            );

            $email  = (bool) get_option( 'authyo_chatlead_enable_email' );
            $rows[] = array(
                $email ? 'ok' : 'info',
                __( 'Email for new leads', 'authyo-chatlead' ),
                $email
                    /* translators: %s: email address */
                    ? sprintf( __( 'Sent to %s.', 'authyo-chatlead' ), get_option( 'authyo_chatlead_email_to' ) ?: get_option( 'admin_email' ) )
                    : __( 'Off. You only see new leads here.', 'authyo-chatlead' ),
                $email ? __( 'Change', 'authyo-chatlead' ) : __( 'Turn on', 'authyo-chatlead' ),
                self::url( 'settings', array(), 'notifications' ),
            );

            $otp    = Authyo_AI_Utils::has_otp_keys();
            $rows[] = array(
                $otp ? 'ok' : 'info',
                __( 'Check contacts with a code (OTP)', 'authyo-chatlead' ),
                $otp ? __( 'Your Authyo keys are saved.', 'authyo-chatlead' ) : ( Authyo_AI_Utils::is_unreadable( 'authyo_chatlead_client_secret' )
                    ? __( 'The saved client secret can no longer be read. Please enter it again.', 'authyo-chatlead' ) : __( 'Optional and not set up.', 'authyo-chatlead' ) ),
                $otp ? __( 'Change', 'authyo-chatlead' ) : __( 'Set up', 'authyo-chatlead' ),
                self::url( 'settings', array(), 'leads' ),
            );

            $webhook = get_option( 'authyo_ai_webhook_url' );
            if ( $webhook && ! Authyo_AI_Webhook::is_allowed( $webhook ) ) {
                $rows[] = array(
                    'todo',
                    __( 'Webhook', 'authyo-chatlead' ),
                    __( 'New leads are not sent: WordPress cannot use this address. It must be reachable from the internet.', 'authyo-chatlead' ),
                    __( 'Change', 'authyo-chatlead' ),
                    self::url( 'settings', array(), 'notifications' ),
                );
            } elseif ( $webhook && Authyo_AI_Webhook::get_problem() ) {
                $rows[] = array( 'todo', __( 'Webhook', 'authyo-chatlead' ), Authyo_AI_Webhook::get_problem(), __( 'Change', 'authyo-chatlead' ), self::url( 'settings', array(), 'notifications' ) );
            }
        }

        if ( ! Authyo_ChatLead_Activator::is_up_to_date() ) {
            $rows[] = array(
                'todo',
                __( 'Database', 'authyo-chatlead' ),
                __( 'Some tables could not be created. The plugin tries again every hour. If this stays, ask your hosting company to allow the database user to create tables.', 'authyo-chatlead' ),
                '',
                '',
            );
        }

        $days   = absint( get_option( 'authyo_ai_prune_days', 0 ) );
        $rows[] = array(
            $days ? 'ok' : 'info',
            __( 'Saved chats', 'authyo-chatlead' ),
            /* translators: %d: number of days */
            $days ? sprintf( __( 'Deleted after %d days.', 'authyo-chatlead' ), $days ) : __( 'Kept forever. They can contain personal details.', 'authyo-chatlead' ),
            __( 'Change', 'authyo-chatlead' ),
            self::url( 'settings', array(), 'data' ),
        );

        return $rows;
    }

    public function render_dashboard() {
        $missing = $this->count_missing( $this->get_checklist() );
        $modes   = Authyo_AI_Chatbot::get_modes();
        $mode    = $modes[ get_option( 'authyo_ai_chat_mode', 'unified' ) ] ?? $modes['unified'];
        $new     = self::count_leads( 'new' );
        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php esc_html_e( 'Authyo ChatLead', 'authyo-chatlead' ); ?></h1>

            <div class="authyo-status <?php echo $missing || ! get_option( 'authyo_ai_enable_widget' ) ? 'todo' : 'ok'; ?>">
                <div>
                    <p class="authyo-status-title">
                        <?php
                        echo esc_html( $this->get_status_text( $missing ) );
                        ?>
                    </p>
                    <p><strong><?php echo esc_html( $mode[0] ); ?>:</strong> <?php echo esc_html( $mode[1] ); ?></p>
                </div>
                <div class="authyo-status-actions">
                    <?php do_action( 'authyo_dashboard_setup_button' ); ?>
                    <a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank"><?php esc_html_e( 'View my site', 'authyo-chatlead' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'authyo-chatlead' ); ?></span></a>
                </div>
            </div>

            <div class="authyo-ai-section">
                <h2><?php esc_html_e( 'Leads', 'authyo-chatlead' ); ?></h2>
                <p>
                    <?php
                    /* translators: 1: number of new leads, 2: number of all leads */
                    echo esc_html( sprintf( __( 'New: %1$s. In total: %2$s.', 'authyo-chatlead' ), number_format_i18n( $new ), number_format_i18n( self::count_leads() ) ) );
                    ?>
                </p>
                <a class="button<?php echo $new ? ' button-primary' : ''; ?>" href="<?php echo esc_url( self::url( 'leads-chats' ) ); ?>"><?php esc_html_e( 'View leads', 'authyo-chatlead' ); ?></a>
                <a class="button" href="<?php echo esc_url( self::url( 'leads-chats', array(), 'chats' ) ); ?>"><?php esc_html_e( 'Read chats', 'authyo-chatlead' ); ?></a>
            </div>

            <div class="authyo-ai-section">
                <h2><?php esc_html_e( 'Setup', 'authyo-chatlead' ); ?></h2>
                <?php $this->render_checklist(); ?>
                <p class="description">
                    <?php
                    /* translators: %s: shortcode */
                    echo wp_kses( sprintf( __( 'To show the chat only on some pages, turn it off for all pages and add %s to those pages.', 'authyo-chatlead' ), '<code>[authyo_chatlead]</code>' ), array( 'code' => array() ) );
                    ?>
                </p>
            </div>
        </div>
        <?php
    }

    // =========================================================================
    // Settings
    // =========================================================================

    public function render_settings() {
        ( new Authyo_Settings_Page() )->render();
    }

    /**
     * Send the test email or test webhook with the values typed in the form.
     */
    public function ajax_test() {
        check_ajax_referer( 'authyo_test_settings', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'You are not allowed to do this.', 'authyo-chatlead' ), 403 );
        }
        $text = function ( $name ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
            return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
        };

        if ( 'webhook' === $text( 'what' ) ) {
            // Cleaned like the saved address, so both are the same
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
            $url    = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
            $result = ( new Authyo_AI_Webhook() )->test( $url );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            wp_send_json_success( __( 'The other service accepted the test lead.', 'authyo-chatlead' ) );
        }

        $wrong = Authyo_AI_Settings::get_wrong_emails( $text( 'to' ) );
        if ( $wrong ) {
            /* translators: %s: wrong email addresses */
            wp_send_json_error( sprintf( __( 'This is not an email address: %s', 'authyo-chatlead' ), implode( ', ', $wrong ) ) );
        }
        $error = '';
        add_action( 'wp_mail_failed', function ( $failed ) use ( &$error ) {
            $error = $failed->get_error_message();
        } );
        $to   = Authyo_AI_Settings::sanitize_email_list( $text( 'to' ) ) ?: get_option( 'admin_email' );
        $sent = ( new Authyo_ChatLead_Rest_Controller() )->send_lead_email(
            array(
                'name'       => __( 'Test Lead', 'authyo-chatlead' ),
                'email'      => 'test@example.com',
                'message'    => __( 'This is a test. Emails for new leads look like this.', 'authyo-chatlead' ),
                'created_at' => current_time( 'mysql' ),
            ),
            $to,
            sanitize_email( $text( 'from' ) ),
            $text( 'subject' )
        );
        if ( ! $sent ) {
            /* translators: %s: error message */
            wp_send_json_error( $error ? sprintf( __( 'The email could not be sent: %s', 'authyo-chatlead' ), $error ) : __( 'The email could not be sent.', 'authyo-chatlead' ) );
        }
        /* translators: %s: email address */
        wp_send_json_success( sprintf( __( 'Handed over to your mail server for %s. If it does not arrive, look in the spam folder.', 'authyo-chatlead' ), $to ) );
    }

    // =========================================================================
    // Pages with tabs
    // =========================================================================

    /**
     * Print a page with tabs. admin/js/authyo-admin.js switches between them.
     *
     * @param string $title Title of the page.
     * @param array  $tabs  Tab id => array( name, function that prints the content ).
     */
    private function render_tabs( $title, $tabs ) {
        $first = key( $tabs );
        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php echo esc_html( $title ); ?></h1>
            <div class="authyo-tabs" role="tablist" aria-label="<?php echo esc_attr( $title ); ?>">
                <?php foreach ( $tabs as $id => $tab ) : ?>
                    <button type="button" role="tab" class="authyo-tab<?php echo $first === $id ? ' active' : ''; ?>" id="authyo-tab-button-<?php echo esc_attr( $id ); ?>"
                        data-tab="<?php echo esc_attr( $id ); ?>" aria-controls="authyo-tab-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $tab[0] ); ?></button>
                <?php endforeach; ?>
            </div>
            <?php foreach ( $tabs as $id => $tab ) : ?>
                <div id="authyo-tab-<?php echo esc_attr( $id ); ?>" role="tabpanel" aria-labelledby="authyo-tab-button-<?php echo esc_attr( $id ); ?>"
                    class="authyo-tab-content<?php echo $first === $id ? ' active' : ''; ?>">
                    <?php call_user_func( $tab[1] ); ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private function is_form_source_tab() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the tab.
        return isset( $_GET['tab'] ) && 'source' === $_GET['tab'];
    }

    /**
     * Lead Form: the questions, or a form of another plugin. Two pages, because each has its own save button.
     */
    public function render_form() {
        $source = $this->is_form_source_tab();
        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php esc_html_e( 'Lead Form', 'authyo-chatlead' ); ?></h1>
            <nav class="authyo-tabs" aria-label="<?php esc_attr_e( 'Lead Form', 'authyo-chatlead' ); ?>">
                <a class="authyo-tab<?php echo $source ? '' : ' active'; ?>" <?php echo $source ? '' : 'aria-current="page"'; ?> href="<?php echo esc_url( self::url( 'form' ) ); ?>"><?php esc_html_e( 'Your Questions', 'authyo-chatlead' ); ?></a>
                <a class="authyo-tab<?php echo $source ? ' active' : ''; ?>" <?php echo $source ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( self::url( 'form', array( 'tab' => 'source' ) ) ); ?>"><?php esc_html_e( 'Contact Form 7 or WPForms', 'authyo-chatlead' ); ?></a>
            </nav>
            <?php
            $this->show_unused_form_notice( $source );
            if ( $source ) {
                ( new Authyo_Module_Form_Integration( $this->plugin_name, $this->version ) )->render_page();
            } else {
                ( new Authyo_ChatLead_Admin( $this->plugin_name, $this->version ) )->display_form_builder_page();
            }
            ?>
        </div>
        <?php
    }

    /**
     * Say that the chat does not use what is changed here.
     *
     * @param bool $source Whether the tab with the forms of other plugins is open.
     */
    private function show_unused_form_notice( $source ) {
        $text = '';
        if ( 'ai_only' === get_option( 'authyo_ai_chat_mode', 'unified' ) ) {
            $text = __( 'The chat does not ask these questions now, because it only answers with AI.', 'authyo-chatlead' );
            $link = array( __( 'Change what the chat does', 'authyo-chatlead' ), self::url( 'settings', array(), 'general' ) );
        } elseif ( ! $source && ( new Authyo_Module_Form_Integration( $this->plugin_name, $this->version ) )->get_active_fields() ) {
            $text = 'cf7' === get_option( 'authyo_ai_form_source' )
                ? __( 'The chat does not ask these questions now, because it uses a form of Contact Form 7.', 'authyo-chatlead' )
                : __( 'The chat does not ask these questions now, because it uses a form of WPForms.', 'authyo-chatlead' );
            $link = array( __( 'Choose another form', 'authyo-chatlead' ), self::url( 'form', array( 'tab' => 'source' ) ) );
        }
        if ( $text ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html( $text ) . ' <a href="' . esc_url( $link[1] ) . '">' . esc_html( $link[0] ) . '</a></p></div>';
        }
    }

    public function render_knowledge() {
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        $this->render_tabs( __( 'Knowledge', 'authyo-chatlead' ), array(
            'kb'     => array( __( 'Texts and Web Pages', 'authyo-chatlead' ), array( $settings, 'render_knowledge_base_page' ) ),
            'params' => array( __( 'Fixed Answers', 'authyo-chatlead' ), array( $settings, 'render_parameters_page' ) ),
        ) );
    }

    public function render_leads_chats() {
        $admin = new Authyo_ChatLead_Admin( $this->plugin_name, $this->version );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the page itself checks the nonce.
        if ( isset( $_GET['action'], $_GET['lead_id'] ) && 'view' === $_GET['action'] ) {
            $admin->display_leads_page();
            return;
        }
        $delete = $this->get_leads_to_delete();
        if ( $delete ) {
            $admin->display_delete_page( ...$delete );
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            echo '<div class="wrap authyo-admin-wrap"><h1>' . esc_html__( 'Leads', 'authyo-chatlead' ) . '</h1>';
            $admin->display_leads_page();
            echo '</div>';
            return;
        }
        $settings = new Authyo_AI_Settings( $this->plugin_name, $this->version );
        $this->render_tabs( __( 'Leads & Chats', 'authyo-chatlead' ), array(
            'leads' => array( __( 'Leads', 'authyo-chatlead' ), function () use ( $admin ) {
                $admin->display_leads_page();
            } ),
            'chats' => array( __( 'Chats', 'authyo-chatlead' ), array( $settings, 'render_chat_records_page' ) ),
        ) );
    }

    public function render_analytics_hub() {
        $this->render_tabs( __( 'Analytics', 'authyo-chatlead' ), array(
            'overview' => array( __( 'Overview', 'authyo-chatlead' ), array( new Authyo_Module_Analytics(), 'render_analytics_page' ) ),
            'usage'    => array( __( 'AI Usage and Costs', 'authyo-chatlead' ), array( new Authyo_Module_Usage_Tracker(), 'render_usage_page' ) ),
        ) );
    }

    /**
     * The leads somebody wants to delete. They are only deleted after the question on the next page.
     *
     * @return array { int[] $ids, empty for all leads that match the filters, int $up_to newest lead of them }, or empty.
     */
    private function get_leads_to_delete() {
        global $wpdb;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- nothing is changed here.
        if ( isset( $_POST['lead_ids'] ) ) {
            $ids = array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['lead_ids'] ) ) ) );
            return $ids && 'delete' === $this->get_bulk_action() ? array( $ids, 0 ) : array();
        }
        if ( ! isset( $_GET['action'] ) || 'delete' !== $_GET['action'] ) {
            return array();
        }
        if ( ! empty( $_GET['lead_id'] ) ) {
            return array( array( absint( $_GET['lead_id'] ) ), 0 );
        }
        // phpcs:enable
        // Leads that arrive while the question is open are kept
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $newest = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}authyo_chatlead_leads" );
        return $newest && Authyo_ChatLead_Leads_List::get_filters() ? array( array(), $newest ) : array();
    }

    /**
     * What was chosen above or below the list.
     *
     * @return string
     */
    private function get_bulk_action() {
        foreach ( array( 'action', 'action2' ) as $name ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checks the nonce before it changes something.
            $action = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_key( wp_unslash( $_POST[ $name ] ) ) : '-1';
            if ( '-1' !== $action ) {
                return $action;
            }
        }
        return '';
    }

    /**
     * Change or delete leads, before anything is printed. Runs on admin_init.
     */
    public function process_lead_actions() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- each action checks its own nonce below.
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( self::SLUG . '-leads-chats' !== $page || ! current_user_can( Authyo_ChatLead_Access::CAP ) ) {
            return;
        }
        require_once __DIR__ . '/class-authyo-chatlead-leads-list.php';

        $nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
        $args  = Authyo_ChatLead_Leads_List::get_args();

        // The answer to the question before deleting
        if ( isset( $_POST['authyo_delete_ids'], $_POST['authyo_delete_up_to'] ) && is_string( $_POST['authyo_delete_ids'] ) ) {
            $ids   = array_filter( wp_parse_id_list( sanitize_text_field( wp_unslash( $_POST['authyo_delete_ids'] ) ) ) );
            $up_to = absint( $_POST['authyo_delete_up_to'] );
            if ( ( $ids || ( $up_to && Authyo_ChatLead_Leads_List::get_filters() ) ) && wp_verify_nonce( $nonce, 'delete-leads' ) ) {
                $done  = Authyo_ChatLead_Leads_List::delete_leads( $ids, $up_to, ! empty( $_POST['authyo_delete_chats'] ) );
                $args += array( 'deleted' => $done[0], 'chats_deleted' => $done[1] );
                wp_safe_redirect( self::url( 'leads-chats', $args ) );
                exit;
            }
            return;
        }

        // Several leads: only from the form around the list
        if ( isset( $_POST['lead_ids'] ) ) {
            $ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['lead_ids'] ) ) );
            if ( $ids && wp_verify_nonce( $nonce, 'bulk-leads' ) ) {
                $this->change_leads( $ids, preg_replace( '/^mark_/', '', $this->get_bulk_action() ), $args );
            }
            return;
        }

        // One lead: from a link
        $action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        $lead_id = isset( $_GET['lead_id'] ) ? absint( $_GET['lead_id'] ) : 0;
        if ( ! $lead_id ) {
            return;
        }
        if ( 'mark_status' === $action && wp_verify_nonce( $nonce, 'mark_status_' . $lead_id ) ) {
            $status = isset( $_GET['new_status'] ) ? sanitize_key( wp_unslash( $_GET['new_status'] ) ) : '';
            $back   = isset( $_GET['from'] ) && 'lead' === $_GET['from'];
            $this->change_leads( array( $lead_id ), $status, $args, $back && 'new' !== $status ? $lead_id : 0 );
        } elseif ( 'view' === $action && wp_verify_nonce( $nonce, 'view_lead_' . $lead_id ) ) {
            // An opened lead is no longer new
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $wpdb->update( $wpdb->prefix . 'authyo_chatlead_leads', array( 'lead_status' => 'read' ), array( 'id' => $lead_id, 'lead_status' => 'new' ), array( '%s' ), array( '%d', '%s' ) );
        }
        // phpcs:enable
    }

    /**
     * Change the status of leads, then show the list or the lead again.
     *
     * @param int[]  $ids    Lead IDs.
     * @param string $status New status. Nothing happens if there is no such status.
     * @param array  $args   Filters, sorting and page of the list.
     * @param int    $lead   Lead to show afterwards, 0 for the list.
     */
    private function change_leads( $ids, $status, $args, $lead = 0 ) {
        global $wpdb;
        $table = $wpdb->prefix . 'authyo_chatlead_leads';
        if ( ! isset( Authyo_ChatLead_Leads_List::get_statuses()[ $status ] ) ) {
            return;
        }

        $done = 0;
        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $done += (int) $wpdb->update( $table, array( 'lead_status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
        }
        // wp_nonce_url() prepares the address for HTML, a redirect needs a plain &
        wp_safe_redirect( $lead ? html_entity_decode( Authyo_ChatLead_Leads_List::view_url( $lead, $args ) ) : self::url( 'leads-chats', $args + array( 'status_updated' => $done ) ) );
        exit;
    }
}
