/**
 * Settings page: AI models and keys, test buttons and the preview of the design.
 */
(function ($) {
    'use strict';

    var params = window.authyoSettings || {};
    var i18n = params.i18n || {};

    function field(name) { return $('#field-' + name.replace(/[^a-z0-9]+/g, '-')); }

    function fill(text) {
        var values = Array.prototype.slice.call(arguments, 1);
        return text.replace(/%(?:(\d)\$)?s/g, function (all, number) { return values[number ? number - 1 : 0]; });
    }

    // ===== AI provider =====
    function initProvider() {
        var $provider = field('authyo_ai_provider');
        var $model = field('authyo_ai_model');
        var $note = $('#authyo-ai-key-note');

        function update() {
            var info = params.providers[$provider.val()];
            var savedFor = $note.data('saved-for');
            $model.empty();
            $.each(info.models, function (id, name) { $model.append($('<option>').val(id).text(name)); });
            if (info.models[$model.data('value')]) $model.val($model.data('value'));

            $('#authyo-ai-key-link').attr('href', info.link).text(fill(i18n.get_key, info.name));
            $note.text(savedFor && savedFor !== $provider.val()
                ? fill(i18n.other_key, (params.providers[savedFor] || { name: savedFor }).name, info.name)
                : '');
        }
        $provider.on('change', update);
        update();
    }

    // ===== Tests =====
    function initTests() {
        $('.authyo-test').on('click', function () {
            var $button = $(this).prop('disabled', true);
            var $result = $button.siblings('.authyo-test-result').removeClass('ok error').text(i18n.testing);
            var what = $button.data('test');
            var request = { method: 'POST', dataType: 'json' };

            if (what === 'ai') {
                request.url = params.restUrl + 'test-connection';
                request.headers = { 'X-WP-Nonce': params.restNonce };
                request.data = {
                    provider: field('authyo_ai_provider').val(),
                    api_key: field('authyo_ai_api_key').val(),
                    model: field('authyo_ai_model').val()
                };
            } else {
                request.url = params.ajaxUrl;
                request.data = {
                    action: 'authyo_test_settings',
                    nonce: params.ajaxNonce,
                    what: what,
                    url: field('authyo_ai_webhook_url').val(),
                    to: field('authyo_chatlead_email_to').val(),
                    from: field('authyo_chatlead_email_from').val(),
                    subject: field('authyo_chatlead_email_subject').val()
                };
            }

            $.ajax(request).done(function (res) {
                $result.addClass(res.success ? 'ok' : 'error').text(res.message || res.data || i18n.failed);
            }).fail(function (xhr) {
                var res = xhr.responseJSON || {};
                $result.addClass('error').text(res.message || (typeof res.data === 'string' ? res.data : i18n.failed));
            }).always(function () {
                $button.prop('disabled', false);
            });
        });
    }

    // ===== Preview =====
    function textColor(color) {
        // Same rule as Authyo_AI_Chatbot::get_text_color()
        var light = [1, 3, 5].map(function (at) {
            var part = parseInt(color.substr(at, 2), 16) / 255;
            return part <= 0.03928 ? part / 12.92 : Math.pow((part + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * light[0] + 0.7152 * light[1] + 0.0722 * light[2] > 0.3 ? '#111' : '#fff';
    }

    function initPreview() {
        var preview = document.getElementById('authyo-preview');
        if (!preview) return;

        function update() {
            var main = field('authyo_chatlead_theme_color').val();
            var leadOnly = $('[name=authyo_ai_chat_mode]:checked').val() === 'lead_only';
            var $welcome = field(leadOnly ? 'authyo_chatlead_lead_welcome' : 'authyo_ai_welcome_message');
            var colors = {
                '--main': main,
                '--on-main': textColor(main),
                '--bot-bg': field('authyo_chatlead_bot_msg_bg').val(),
                '--bot-text': field('authyo_chatlead_bot_msg_color').val(),
                '--cape': field('authyo_chatlead_robot_accent_color').val(),
                '--eyes': field('authyo_chatlead_robot_eye_color').val()
            };
            $.each(colors, function (name, value) { preview.style.setProperty(name, value); });
            $(preview)
                .toggleClass('left', field('authyo_ai_widget_position').val() === 'bottom-left')
                .toggleClass('small', field('authyo_chatlead_robot_size').val() === 'small')
                .toggleClass('dark', field('authyo_ai_dark_mode').val() === 'dark');
            $(preview).find('.authyo-preview-header').text(field('authyo_ai_widget_title').val() || i18n.title);
            $(preview).find('.authyo-preview-bot').text($welcome.val() || $welcome.attr('placeholder') || i18n.welcome);
        }

        // "Use the default" beside every colour that was changed
        $('#authyo-settings-form input[type=color]').each(function () {
            var input = this;
            var $reset = $('<button type="button" class="button-link authyo-color-reset">').text(i18n.use_default).insertAfter(input);
            var toggle = function () { $reset.prop('hidden', input.value.toLowerCase() === $(input).data('default').toLowerCase()); };
            $reset.on('click', function () { $(input).val($(input).data('default')).trigger('input').trigger('focus'); });
            $(input).on('input change', toggle);
            toggle();
        });

        $('#authyo-settings-form').on('input change', update);
        update();
    }

    $(function () {
        initProvider();
        initTests();
        initPreview();
    });
})(jQuery);
