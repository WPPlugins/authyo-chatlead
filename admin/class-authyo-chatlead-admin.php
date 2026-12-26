<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.1
 * @package    Authyo_ChatLead
 * @subpackage Authyo_ChatLead/admin
 */

class Authyo_ChatLead_Admin
{

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name    The name of this plugin.
     * @param    string    $version        The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

    }

    /**
     * Kinds of questions that can be added. The labels stay English: they decide
     * which answer is the name, phone and message of the lead.
     *
     * @return array
     */
    private static function get_new_fields()
    {
        return array(
            array('name' => __('Name', 'authyo-chatlead'), 'type' => 'text', 'label' => 'Name', 'role' => 'name', 'placeholder' => __('Your Name', 'authyo-chatlead')),
            array('name' => __('Email', 'authyo-chatlead'), 'type' => 'email', 'label' => 'Email', 'placeholder' => 'your@email.com'),
            array('name' => __('Phone', 'authyo-chatlead'), 'type' => 'tel', 'label' => 'Phone', 'placeholder' => __('Your Phone', 'authyo-chatlead')),
            array('name' => __('Message', 'authyo-chatlead'), 'type' => 'textarea', 'label' => 'Message', 'placeholder' => __('How can we help?', 'authyo-chatlead')),
            array('name' => __('Number', 'authyo-chatlead'), 'type' => 'number', 'label' => __('Number', 'authyo-chatlead'), 'placeholder' => ''),
            array('name' => __('Address', 'authyo-chatlead'), 'type' => 'textarea', 'label' => __('Address', 'authyo-chatlead'), 'placeholder' => __('Your Address', 'authyo-chatlead')),
            array('name' => __('Other question', 'authyo-chatlead'), 'type' => 'text', 'label' => __('New question', 'authyo-chatlead'), 'placeholder' => ''),
        );
    }

    /**
     * Data for the script of the Form Builder.
     *
     * @return array
     */
    public static function get_builder_params()
    {
        $config = Authyo_ChatLead_Form_Manager::get_saved_config();
        $config['fields'] = Authyo_ChatLead_Form_Manager::with_roles($config['fields']);
        return array(
            'restUrl' => esc_url_raw(rest_url('authyo-chatlead/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'config' => $config,
            'defaults' => Authyo_ChatLead_Form_Manager::with_roles(Authyo_ChatLead_Form_Manager::get_default_fields()),
            'newFields' => self::get_new_fields(),
            'types' => array(
                'text' => __('Short text', 'authyo-chatlead'),
                'textarea' => __('Long text', 'authyo-chatlead'),
                'email' => __('Email', 'authyo-chatlead'),
                'tel' => __('Phone', 'authyo-chatlead'),
                'number' => __('Number', 'authyo-chatlead'),
            ),
            'i18n' => array(
                /* translators: %s: name of the question */
                'up' => __('Move %s up', 'authyo-chatlead'),
                /* translators: %s: name of the question */
                'down' => __('Move %s down', 'authyo-chatlead'),
                /* translators: %s: name of the question */
                'remove' => __('Remove %s', 'authyo-chatlead'),
                /* translators: %s: name of the question */
                'removed' => __('%s was removed.', 'authyo-chatlead'),
                'reset_done' => __('The standard questions are back. Save to use them.', 'authyo-chatlead'),
                'saving' => __('Saving...', 'authyo-chatlead'),
                'saved' => __('Saved.', 'authyo-chatlead'),
                'failed' => __('Saving did not work. Please try again. If it keeps happening, copy your texts and reload the page.', 'authyo-chatlead'),
                'on' => __('Ask this', 'authyo-chatlead'),
                'required' => __('Required', 'authyo-chatlead'),
                'otp' => Authyo_AI_Utils::has_otp_keys() ? __('Verify with a code (OTP)', 'authyo-chatlead') : __('Verify with a code (OTP). Works after you save your Authyo keys in the settings', 'authyo-chatlead'),
                'name_hint' => __('Keep the word "Name" in it. Otherwise the answer is not saved as the name of the lead. To ask in your own words, change the text above.', 'authyo-chatlead'),
                'phone_hint' => __('Keep the word "Phone" in it, or choose "Phone" as the kind of answer. Otherwise the answer is not saved as the phone number of the lead.', 'authyo-chatlead'),
                'name' => __('Name of the question', 'authyo-chatlead'),
                'type' => __('Kind of answer', 'authyo-chatlead'),
                'placeholder' => __('Example in the text box', 'authyo-chatlead'),
                'bot_message' => __('What the chat asks', 'authyo-chatlead'),
                'bot_hint' => __('Leave empty to use the standard question.', 'authyo-chatlead'),
            ),
        );
    }

    /**
     * Render the form builder page. The questions are added by the script.
     */
    public function display_form_builder_page()
    {
        ?>
        <form id="authyo-form-builder" novalidate>
            <p><?php esc_html_e('The chat asks these questions one after the other, from top to bottom.', 'authyo-chatlead'); ?></p>
            <ul id="authyo-questions" class="authyo-questions"></ul>

            <h2><?php esc_html_e('Add a Question', 'authyo-chatlead'); ?></h2>
            <p class="authyo-add-questions">
                <?php foreach (self::get_new_fields() as $i => $field): ?>
                    <button type="button" class="button" data-add="<?php echo esc_attr($i); ?>"><?php echo esc_html($field['name']); ?></button>
                <?php endforeach; ?>
            </p>

            <h2><label for="authyo-success-message"><?php esc_html_e('Thank-You Message', 'authyo-chatlead'); ?></label></h2>
            <textarea id="authyo-success-message" class="large-text" rows="3" aria-describedby="authyo-success-hint"></textarea>
            <p class="description" id="authyo-success-hint"><?php esc_html_e('Shown after the visitor has sent the answers. Leave empty to use the standard text.', 'authyo-chatlead'); ?></p>

            <div class="authyo-save-bar">
                <button type="submit" class="button button-primary"><?php esc_html_e('Save Changes', 'authyo-chatlead'); ?></button>
                <button type="button" class="button" id="authyo-builder-reset"><?php esc_html_e('Use the standard questions', 'authyo-chatlead'); ?></button>
                <button type="button" class="button" id="authyo-builder-undo" hidden><?php esc_html_e('Undo', 'authyo-chatlead'); ?></button>
                <span id="authyo-builder-status" role="status"></span>
                <span class="authyo-unsaved" hidden><?php esc_html_e('You have unsaved changes.', 'authyo-chatlead'); ?></span>
            </div>
        </form>
        <?php
    }

    /**
     * Render the list of leads, or one lead.
     */
    public function display_leads_page()
    {
        require_once __DIR__ . '/class-authyo-chatlead-leads-list.php';

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display_lead_detail() checks the nonce; the rest are numbers for a notice.
        if (isset($_GET['action'], $_GET['lead_id']) && 'view' === $_GET['action']) {
            $this->display_lead_detail(absint($_GET['lead_id']));
            return;
        }
        $deleted = isset($_GET['deleted']) ? absint($_GET['deleted']) : 0;
        $chats = isset($_GET['chats_deleted']) ? absint($_GET['chats_deleted']) : 0;
        $updated = isset($_GET['status_updated']) ? absint($_GET['status_updated']) : 0;
        // phpcs:enable

        // The links for sorting and paging must not repeat the notice
        $_SERVER['REQUEST_URI'] = remove_query_arg(array('deleted', 'chats_deleted', 'status_updated'));
        $leads_table = new Authyo_ChatLead_Leads_List();
        $leads_table->prepare_items();

        if ($deleted) {
            /* translators: %d: number of leads */
            $text = sprintf(_n('%d lead deleted.', '%d leads deleted.', $deleted, 'authyo-chatlead'), $deleted);
            if ($chats) {
                /* translators: %d: number of chats */
                $text .= ' ' . sprintf(_n('%d chat deleted.', '%d chats deleted.', $chats, 'authyo-chatlead'), $chats);
            }
            $this->notice($text);
        }
        if ($updated) {
            /* translators: %d: number of leads */
            $this->notice(sprintf(_n('Status of %d lead changed.', 'Status of %d leads changed.', $updated, 'authyo-chatlead'), $updated));
        }
        $leads_table->render_filters();
        ?>
        <form method="post" class="authyo-leads">
            <?php $leads_table->display(); ?>
        </form>
        <?php
    }

    /**
     * Ask before leads are deleted. The chats are only deleted when the user chooses it.
     *
     * @param int[] $ids   Lead IDs, or empty for all that match the filters in the address.
     * @param int   $up_to Newest lead that may match the filters.
     */
    public function display_delete_page($ids, $up_to)
    {
        require_once __DIR__ . '/class-authyo-chatlead-leads-list.php';
        $args = Authyo_ChatLead_Leads_List::get_args();
        list($leads, $chats) = Authyo_ChatLead_Leads_List::count_chosen($ids, $up_to);
        $list_url = Authyo_Admin_Pages::url('leads-chats', $args);
        /* translators: %s: number of leads */
        $title = $leads ? sprintf(_n('Delete %s lead?', 'Delete %s leads?', $leads, 'authyo-chatlead'), number_format_i18n($leads)) : __('These leads were already deleted.', 'authyo-chatlead');
        ?>
        <div class="wrap authyo-admin-wrap">
            <h1><?php echo esc_html($title); ?></h1>
            <?php if (!$leads): ?>
                <p><a class="button" href="<?php echo esc_url($list_url); ?>"><?php esc_html_e('All leads', 'authyo-chatlead'); ?></a></p>
            <?php else: ?>
                <form method="post" action="<?php echo esc_url($list_url); ?>">
                    <?php wp_nonce_field('delete-leads', '_wpnonce', false); ?>
                    <input type="hidden" name="authyo_delete_ids" value="<?php echo esc_attr(implode(',', $ids)); ?>">
                    <input type="hidden" name="authyo_delete_up_to" value="<?php echo esc_attr($up_to); ?>">
                    <p><?php esc_html_e('This cannot be undone.', 'authyo-chatlead'); ?></p>
                    <?php if ($chats): ?>
                        <p>
                            <label><input type="checkbox" name="authyo_delete_chats" value="1" aria-describedby="authyo-delete-chats-hint"> <?php
                                /* translators: %s: number of chats */
                                echo esc_html(sprintf(_n('Also delete the chat (%s)', 'Also delete the chats (%s)', $chats, 'authyo-chatlead'), number_format_i18n($chats)));
                            ?></label><br>
                            <span class="description" id="authyo-delete-chats-hint"><?php esc_html_e('A chat can hold personal details too. Without the tick it stays under Chats.', 'authyo-chatlead'); ?></span>
                        </p>
                    <?php endif; ?>
                    <p>
                        <button type="submit" class="button button-primary"><?php esc_html_e('Delete', 'authyo-chatlead'); ?></button>
                        <a class="button" href="<?php echo esc_url($list_url); ?>"><?php esc_html_e('Cancel', 'authyo-chatlead'); ?></a>
                    </p>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    private function notice($text)
    {
        echo '<div class="notice notice-success inline is-dismissible"><p>' . esc_html($text) . '</p></div>';
    }

    /**
     * Render one lead with everything known about it.
     */
    private function display_lead_detail($lead_id)
    {
        global $wpdb;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        $lead = null;
        if (wp_verify_nonce($nonce, 'view_lead_' . $lead_id)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
            $lead = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}authyo_chatlead_leads WHERE id = %d", $lead_id), ARRAY_A);
        }
        $args = Authyo_ChatLead_Leads_List::get_args();
        $list_url = Authyo_Admin_Pages::url('leads-chats', $args);

        echo '<div class="wrap authyo-admin-wrap">';
        echo '<p><a href="' . esc_url($list_url) . '">' . esc_html__('All leads', 'authyo-chatlead') . '</a></p>';
        if (!$lead) {
            echo '<h1>' . esc_html__('Lead', 'authyo-chatlead') . '</h1><p>' . esc_html__('This lead cannot be opened: it was deleted, or the link is too old. Please open it from the list.', 'authyo-chatlead') . '</p></div>';
            return;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table of the plugin
        $newer = $wpdb->get_var($wpdb->prepare("SELECT MIN(id) FROM {$wpdb->prefix}authyo_chatlead_leads WHERE id > %d", $lead_id));
        $older = $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM {$wpdb->prefix}authyo_chatlead_leads WHERE id < %d", $lead_id));
        // phpcs:enable

        $statuses = Authyo_ChatLead_Leads_List::get_statuses();
        $status = Authyo_ChatLead_Leads_List::get_status($lead);
        $phone = trim($lead['country_code'] . ' ' . $lead['phone']);
        $conversation = empty($lead['session_id']) ? null : (new Authyo_AI_Conversation_Log())->get_conversation($lead['session_id']);
        $messages = $conversation ? json_decode((string) $conversation['messages'], true) : array();
        /* translators: %d: number of the lead */
        $title = '' === trim((string) $lead['name']) ? sprintf(__('Lead %d', 'authyo-chatlead'), $lead_id) : $lead['name'];
        ?>
            <h1><?php echo esc_html($title); ?> <?php echo wp_kses_post(Authyo_ChatLead_Leads_List::status_badge($lead)); ?></h1>

            <p class="authyo-lead-actions">
                <?php foreach ($statuses as $key => $info): ?>
                    <?php if ($key !== $status): ?>
                        <a class="button<?php echo 'connected' === $key ? ' button-primary' : ''; ?>" href="<?php echo esc_url(Authyo_ChatLead_Leads_List::status_url($lead_id, $key, array('from' => 'lead') + $args)); ?>"><?php
                            /* translators: %s: lead status, for example Connected */
                            echo esc_html(sprintf(__('Mark as %s', 'authyo-chatlead'), $info['label']));
                        ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($newer): ?>
                    <a class="button" href="<?php echo esc_url(Authyo_ChatLead_Leads_List::view_url($newer, $args)); ?>"><?php esc_html_e('Newer lead', 'authyo-chatlead'); ?></a>
                <?php endif; ?>
                <?php if ($older): ?>
                    <a class="button" href="<?php echo esc_url(Authyo_ChatLead_Leads_List::view_url($older, $args)); ?>"><?php esc_html_e('Older lead', 'authyo-chatlead'); ?></a>
                <?php endif; ?>
                <?php echo wp_kses_post(Authyo_ChatLead_Leads_List::delete_link($lead_id, $args, 'button button-link-delete')); ?>
            </p>

            <table class="widefat striped authyo-lead-detail">
                <tbody>
                    <?php if ('' !== (string) $lead['email']): ?>
                        <tr>
                            <th scope="row"><?php esc_html_e('Email', 'authyo-chatlead'); ?></th>
                            <td>
                                <a href="<?php echo esc_url('mailto:' . $lead['email']); ?>"><?php echo esc_html($lead['email']); ?></a>
                                <?php echo wp_kses_post(Authyo_ChatLead_Leads_List::verified_badge($lead['email_verified'])); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php if ('' !== (string) $lead['phone']): ?>
                        <tr>
                            <th scope="row"><?php esc_html_e('Phone', 'authyo-chatlead'); ?></th>
                            <td>
                                <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $phone)); ?>"><?php echo esc_html($phone); ?></a>
                                <?php echo wp_kses_post(Authyo_ChatLead_Leads_List::verified_badge($lead['phone_verified'])); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php
                    $rows = array(__('Country', 'authyo-chatlead') => $lead['country_name'], __('Message', 'authyo-chatlead') => $lead['message']);
                    foreach (Authyo_AI_Utils::get_extra_answers($lead['meta_json']) as $answer) {
                        // Keep an extra answer whose label is the same as a row above
                        $label = isset($rows[$answer[0]]) ? $answer[0] . ' (2)' : $answer[0];
                        $rows[$label] = $answer[1];
                    }
                    $rows[__('Received', 'authyo-chatlead')] = mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $lead['created_at']);
                    foreach ($rows as $label => $value):
                        if ('' === trim((string) $value)) {
                            continue;
                        }
                        ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($label); ?></th>
                            <td><?php echo nl2br(esc_html($value)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($messages): ?>
                <h2><?php esc_html_e('Chat', 'authyo-chatlead'); ?></h2>
                <?php Authyo_AI_Settings::render_transcript($messages); ?>
            <?php endif; ?>
        </div>
        <?php
    }
}
