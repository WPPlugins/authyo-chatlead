/**
 * Guided setup on the dashboard: shows one step at a time and saves it.
 */
(function ($) {
    'use strict';

    var P = window.authyoGuidedSetup;
    var T = P.i18n;
    var dialog;
    var step = 'mode';
    var saved = false;
    var maskId = '';

    function input(name) { return $('#authyo-gs-' + name); }
    function mode() { return $('#authyo-guided-setup [name=authyo_ai_chat_mode]:checked').val() || 'unified'; }
    function fits(element) {
        var modes = $(element).attr('data-modes');
        return !modes || modes.split(' ').indexOf(mode()) !== -1;
    }
    function steps() {
        return $('[data-progress]').filter(function () { return fits(this); }).map(function () { return $(this).data('progress'); }).get();
    }
    function error(text) { $('#authyo-gs-error').text(text || ''); }

    function show(id, focus) {
        step = id;
        var all = steps();
        var at = all.indexOf(id);
        error();
        // Fields of other steps are off, so that only this step is sent
        $('[data-step]').each(function () {
            var here = $(this).data('step') === id;
            $(this).prop({ hidden: !here, disabled: !here });
        });
        $('#authyo-gs-form p[data-modes]').each(function () { $(this).prop('hidden', !fits(this)); });
        $('[data-progress]').each(function () {
            var index = all.indexOf($(this).data('progress'));
            $(this).prop('hidden', index < 0).toggleClass('done', index < at)
                .attr('aria-current', index === at ? 'step' : null);
        });
        $('#authyo-gs-back').prop('hidden', at === 0);
        $('#authyo-gs-skip').prop('hidden', ['ai', 'knowledge', 'otp', 'email'].indexOf(id) < 0);
        $('#authyo-gs-next').text(id === 'finish' ? T.finish : T.next);
        dialog.scrollTop = 0;
        if (focus) $('[data-step="' + id + '"] h2').trigger('focus');
    }

    function go(by) {
        var all = steps();
        show(all[all.indexOf(step) + by], true);
    }

    // ===== Saving =====

    function save(done) {
        var $buttons = $('.authyo-gs-actions .button').prop('disabled', true);
        var label = $('#authyo-gs-next').text();
        $('#authyo-gs-next').text(T.saving);
        error();
        var data = $('#authyo-gs-form').serializeArray().concat(
            { name: 'action', value: 'authyo_guided_setup_save' },
            { name: 'nonce', value: P.nonce },
            { name: 'step', value: step });
        return $.post(P.ajaxUrl, data).always(function () {
            $buttons.prop('disabled', false);
            $('#authyo-gs-next').text(label);
        }).done(function (res) {
            if (!res.success) return error(typeof res.data === 'string' ? res.data : T.failed);
            saved = true;
            if (step === 'ai' && res.data.has_ai_key) keySaved();
            if (step === 'knowledge') $('#authyo-gs-kb_url, #authyo-gs-kb_text').val('');
            done(res.data);
        }).fail(function (xhr) {
            var res = xhr.responseJSON;
            error(res && typeof res.data === 'string' ? res.data : T.failed);
        });
    }

    function next(e) {
        e.preventDefault();
        if (step === 'ai' && !input('authyo_ai_api_key').val().trim() && $('#authyo-gs-key-info').data('saved-for') !== provider()) {
            error(T.need_key.replace('%s', function () { return P.providers[provider()].name; }));
            input('authyo_ai_api_key').trigger('focus');
            return;
        }
        save(function (data) {
            if (step !== 'finish') return go(1);
            $('#authyo-gs-form, .authyo-gs-progress, #authyo-gs-hint').prop('hidden', true);
            $('#authyo-gs-result').html(data); // Escaped by the server
            $('#authyo-gs-done').prop('hidden', false);
            $('#authyo-gs-result h2').attr('tabindex', -1).trigger('focus');
        });
    }

    // ===== AI provider =====

    function provider() { return input('authyo_ai_provider').val(); }

    function updateProvider() {
        var info = P.providers[provider()];
        var $model = input('authyo_ai_model').empty();
        $.each(info.models, function (id, name) { $model.append($('<option>').val(id).text(name)); });
        if (info.models[$model.data('value')]) $model.val($model.data('value'));
        var $info = $('#authyo-gs-key-info');
        $info.find('a').attr('href', info.link).text(T.get_key.replace('%s', function () { return info.name; }));
        $info.find('span').prop('hidden', $info.data('saved-for') !== provider());
    }

    function keySaved() {
        $('#authyo-gs-key-info').data('saved-for', provider());
        input('authyo_ai_api_key').val('');
        input('authyo_ai_model').data('value', input('authyo_ai_model').val());
        updateProvider();
    }

    // ===== Tests =====

    function test($button, $result, waiting, request, done) {
        $button.prop('disabled', true);
        $result.removeClass('ok error').text(waiting);
        $.ajax($.extend({ method: 'POST', dataType: 'json' }, request)).done(function (res) {
            $result.addClass(res.success ? 'ok' : 'error').text(res.success && done ? done(res) : res.message || T.failed);
        }).fail(function (xhr) {
            $result.addClass('error').text((xhr.responseJSON && xhr.responseJSON.message) || T.failed);
        }).always(function () {
            $button.prop('disabled', false);
        });
    }

    function testAi() {
        test($(this), $(this).siblings('.authyo-test-result'), T.testing, {
            url: P.restUrl + 'ai/test-connection',
            headers: { 'X-WP-Nonce': P.restNonce },
            data: { provider: provider(), api_key: input('authyo_ai_api_key').val(), model: input('authyo_ai_model').val() }
        });
    }

    function sendCode() {
        var $button = $(this);
        save(function () {
            test($button, $('#authyo-gs-code-result'), T.sending, {
                url: P.restUrl + 'send-email-otp',
                data: { email: $('#authyo-gs-test-email').val() }
            }, function (res) {
                maskId = res.maskId || '';
                $('#authyo-gs-code-row').prop('hidden', false);
                $('#authyo-gs-code').val('').trigger('focus');
                return T.code_sent;
            });
        });
    }

    function checkCode() {
        test($(this), $('#authyo-gs-code-result'), T.testing, {
            url: P.restUrl + 'verify-email-otp',
            data: { email: $('#authyo-gs-test-email').val(), otp: $('#authyo-gs-code').val().trim(), maskId: maskId }
        }, function () { return T.code_ok; });
    }

    // ===== Open and close =====

    function open() {
        if (dialog.open) return;
        dialog.showModal();
        show('mode', true);
    }

    // The notice on the Plugins screen links to #guided-setup
    function openFromLink() {
        if (window.location.hash !== '#guided-setup') return;
        history.replaceState(null, '', window.location.pathname + window.location.search);
        open();
    }

    $(function () {
        dialog = document.getElementById('authyo-guided-setup');
        if (!dialog || !dialog.showModal) return;

        input('authyo_ai_provider').on('change', updateProvider);
        updateProvider();
        $('#authyo-gs-form').on('submit', next);
        $('#authyo-gs-back').on('click', function () { go(-1); });
        $('#authyo-gs-skip').on('click', function () { go(1); });
        $('[name=authyo_ai_chat_mode]', dialog).on('change', function () { show('mode'); });
        $('#authyo-gs-test-ai').on('click', testAi);
        $('#authyo-gs-send-code').on('click', sendCode);
        $('#authyo-gs-check-code').on('click', checkCode);
        // Enter in these boxes means their own button, not the next step
        $('#authyo-gs-test-email, #authyo-gs-code').on('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            $(this).siblings('button').trigger('click');
        });

        $('#authyo-open-guided-setup').on('click', open);
        $('#authyo-gs-close, #authyo-gs-dashboard').on('click', function () { dialog.close(); });
        $(dialog).on('close', function () {
            // Show the new state on the dashboard
            if (saved) window.location.reload();
        });
        // A link to a tab of this same page would not leave the dialog
        $('#authyo-gs-result').on('click', 'a', function () { saved = false; });
        $(window).on('hashchange', openFromLink);
        openFromLink();
    });
})(jQuery);
