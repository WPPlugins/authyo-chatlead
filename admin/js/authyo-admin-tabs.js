(function ($) {
    'use strict';

    $(document).ready(function () {
        var params = window.authyoAdminTabsParams || {};

        // Tab navigation
        $('.authyo-tab').on('click', function () {
            var tab = $(this).data('tab');
            $(this).siblings().removeClass('active');
            $(this).addClass('active');
            $(this).closest('.wrap').find('.authyo-tab-content').removeClass('active');
            $('#authyo-tab-' + tab).addClass('active');
            if (history.replaceState) history.replaceState(null, null, '#' + tab);
        });

        // Preserve active tab on form submit
        $('form[action="options.php"]').on('submit', function () {
            var activeTab = $(this).closest('.wrap').find('.authyo-tab.active').data('tab');
            if (activeTab) {
                try { sessionStorage.setItem('authyo_active_tab', activeTab); } catch (e) { /* noop */ }
            }
        });

        // Restore tab from URL hash or sessionStorage
        var hash = window.location.hash.replace('#', '');
        if (!hash) {
            try { hash = sessionStorage.getItem('authyo_active_tab') || ''; sessionStorage.removeItem('authyo_active_tab'); } catch (e) { /* noop */ }
        }
        if (hash && $('.authyo-tab[data-tab="' + hash + '"]').length) {
            $('.authyo-tab[data-tab="' + hash + '"]').trigger('click');
        }

        // Dashboard card clicks
        $('.authyo-dash-clickable').on('click', function () {
            var popup = $(this).data('popup');
            var link = $(this).data('link');
            if (popup) { $('#authyo-popup-' + popup).fadeIn(200); }
            else if (link) { window.location.href = link; }
        });

        // Close popup
        $('.authyo-popup-close, .authyo-popup-overlay').on('click', function (e) {
            if (e.target === this) $(this).closest('.authyo-popup-overlay').fadeOut(200);
        });

        // Prevent close when clicking inside modal
        $('.authyo-popup-modal').on('click', function (e) { e.stopPropagation(); });

        // ESC to close popup
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') $('.authyo-popup-overlay:visible').fadeOut(200);
        });

        // Save popup settings via AJAX
        $('.authyo-popup-save').on('click', function () {
            var btn = $(this);
            var modal = btn.closest('.authyo-popup-modal');
            var data = { action: 'authyo_dashboard_save', _nonce: params.nonce || '' };

            // Collect all popup_ prefixed fields in this modal
            modal.find('[name^="popup_"]').each(function () {
                var key = $(this).attr('name').replace('popup_', '');
                if ($(this).is(':checkbox')) {
                    data[key] = $(this).is(':checked') ? '1' : '';
                } else if ($(this).is(':radio')) {
                    if ($(this).is(':checked')) data[key] = $(this).val();
                } else {
                    data[key] = $(this).val();
                }
            });

            btn.prop('disabled', true).text(params.i18n_saving || 'Saving...');

            $.post(ajaxurl, data, function (res) {
                btn.prop('disabled', false).text(params.i18n_save || 'Save');
                if (res.success) {
                    btn.before('<span class="authyo-popup-success">&#10003; ' + (params.i18n_saved || 'Saved!') + '</span>');
                    setTimeout(function () { location.reload(); }, 800);
                } else {
                    alert(res.data || params.i18n_save_failed || 'Save failed');
                }
            }).fail(function () {
                btn.prop('disabled', false).text(params.i18n_save || 'Save');
                alert(params.i18n_save_failed || 'Save failed');
            });
        });
    });
})(jQuery);
