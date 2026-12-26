/**
 * Parts used on all admin pages of the plugin: tabs, rows that depend on other
 * choices, and the warning about unsaved changes.
 */
(function ($) {
    'use strict';

    // ===== Tabs =====
    function openTab($tab, focus) {
        var id = $tab.data('tab');
        $tab.siblings('.authyo-tab').removeClass('active').attr({ 'aria-selected': 'false', tabindex: -1 });
        $tab.addClass('active').attr({ 'aria-selected': 'true', tabindex: 0 });
        var $panel = $('#authyo-tab-' + id);
        $panel.siblings('.authyo-tab-content').removeClass('active');
        $panel.addClass('active');
        if (focus) $tab.trigger('focus');
        $(document).trigger('authyo-tab', [id]);
    }

    function tabFromAddress() {
        var id = window.location.hash.slice(1);
        return $('.authyo-tab').filter(function () { return $(this).data('tab') === id; });
    }

    function initTabs() {
        var $tabs = $('.authyo-tab[data-tab]'); // The tabs of Lead Form are links to two pages
        if (!$tabs.length) return;

        $tabs.on('click', function () {
            openTab($(this));
            history.replaceState(null, '', '#' + $(this).data('tab'));
        }).on('keydown', function (e) {
            var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
            if (!step) return;
            e.preventDefault();
            if (document.documentElement.dir === 'rtl' && /Left|Right/.test(e.key)) step = -step;
            var $visible = $(this).parent().children('.authyo-tab:not([hidden])');
            $visible.eq(($visible.index(this) + step) % $visible.length).trigger('click').trigger('focus');
        });

        // After saving, WordPress loads the page again without the tab in its address
        var saved = null;
        try {
            saved = sessionStorage.getItem('authyo_active_tab');
            sessionStorage.removeItem('authyo_active_tab');
        } catch (e) { /* storage not available */ }
        if (!window.location.hash && saved) history.replaceState(null, '', '#' + saved);

        var $start = tabFromAddress().first();
        openTab($start.length && !$start.prop('hidden') ? $start : $tabs.first());
        $(window).on('hashchange', function () {
            var $tab = tabFromAddress().first();
            if ($tab.length && !$tab.prop('hidden')) openTab($tab);
        });
        $('#authyo-settings-form').on('submit', function () {
            try { sessionStorage.setItem('authyo_active_tab', $('.authyo-tab.active').data('tab')); } catch (e) { /* storage not available */ }
        });
    }

    // ===== Show only what applies =====
    function valueOf($form, name) {
        var $fields = $form.find('[name="' + name + '"]').not('[type=hidden]');
        if ($fields.is('[type=radio], [type=checkbox]')) $fields = $fields.filter(':checked');
        return $fields.length ? $fields.val() : '0';
    }

    function applyConditions($form) {
        var mode = valueOf($form, 'authyo_ai_chat_mode');
        $form.find('[data-modes], [data-when]').each(function () {
            var modes = $(this).attr('data-modes');
            var when = ($(this).attr('data-when') || '').split(/=(?=[^=]*$)/);
            var show = !modes || modes.split(' ').indexOf(mode) !== -1;
            if (show && when[0]) show = when[1].split('|').indexOf(valueOf($form, when[0])) !== -1;
            $(this).prop('hidden', !show);
        });
    }

    function initConditions() {
        var $form = $('#authyo-settings-form');
        if (!$form.length) return;
        applyConditions($form);
        $form.on('change', 'input, select', function () { applyConditions($form); });

        // The browser cannot point at a wrong value in a closed tab
        $form.find('[type=submit]').on('click', function () {
            $form.find('input').each(function () {
                if (this.checkValidity()) return;
                if ($(this).closest('[hidden]').length) {
                    this.value = this.defaultValue;
                    return;
                }
                $(this).parents('details').prop('open', true);
                openTab($('#' + $(this).closest('.authyo-tab-content').attr('aria-labelledby')));
                return false;
            });
        });
    }

    // ===== Unsaved changes =====
    function initUnsaved() {
        var $form = $('.authyo-watch-changes');
        if (!$form.length) return;
        var before = $form.serialize();
        var leaving = false;
        var changed = function () { return !leaving && $form.serialize() !== before; };
        $form.on('input change', function () { $form.find('.authyo-unsaved').prop('hidden', !changed()); });
        $form.on('submit', function () { leaving = true; });
        $(window).on('beforeunload', function (e) {
            if (!changed()) return;
            e.preventDefault();
            return ''; // The browser shows its own text
        });
    }

    $(function () {
        initConditions();
        initTabs();
        initUnsaved();
    });
})(jQuery);
