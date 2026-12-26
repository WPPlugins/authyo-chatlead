/**
 * Knowledge page: texts and web pages, and fixed answers.
 */
(function ($) {
    'use strict';

    var params = window.authyoKnowledge || {};
    var i18n = params.i18n || {};

    function ajax(path, method, data) {
        return $.ajax({
            url: params.restUrl + path,
            // PUT and DELETE are sent as POST, because some servers block them
            method: method === 'GET' ? 'GET' : 'POST',
            data: data,
            dataType: 'json',
            headers: { 'X-WP-Nonce': params.nonce, 'X-HTTP-Method-Override': method }
        });
    }

    function errorText(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.message) || i18n.error;
    }

    /**
     * Send a form and show how it went beside its button.
     */
    function submit($form, path, method, data, done) {
        var $button = $form.find('[type=submit]').prop('disabled', true);
        var $status = $form.find('.authyo-test-result').removeClass('ok error').text(i18n.saving);
        ajax(path, method, data).done(function (res) {
            $status.addClass('ok').text(res.message || i18n.saved);
            done();
        }).fail(function (xhr) {
            $status.addClass('error').text(errorText(xhr));
        }).always(function () {
            $button.prop('disabled', false);
        });
    }

    function button(text, name, action) {
        return $('<button type="button" class="button button-small">').text(text)
            .attr('aria-label', text + ': ' + name).on('click', action);
    }

    function confirmDelete(path, text, done) {
        if (!window.confirm(text)) return;
        ajax(path, 'DELETE').done(done).fail(function (xhr) { window.alert(errorText(xhr)); });
    }

    function row($title, notes, $actions, $extra) {
        return $('<li>').append(
            $('<div class="authyo-list-main">').append($title, $('<p class="description">').text(notes.filter(Boolean).join(' · ')), $extra),
            $('<div class="authyo-list-actions">').append($actions)
        );
    }

    function load(path, $list, show) {
        ajax(path, 'GET').done(show).fail(function (xhr) {
            $list.empty().append($('<p class="authyo-warn-text">').text(errorText(xhr)));
        });
    }

    // ===== Texts and web pages =====
    var editingText = null;

    function editText(source, text) {
        var form = $('#authyo-kb-text-form')[0];
        editingText = source;
        form.reset();
        $(form).find('.authyo-test-result').text('');
        $('#authyo-kb-text-cancel').prop('hidden', !source);
        $('#authyo-kb-text-heading').text(source ? i18n.edit_text : i18n.add_text);
        $(form).find('[type=submit]').text(source ? i18n.save_button : i18n.add_button);
        if (!source) return;
        form.elements.title.value = source.source_title;
        form.elements.content.value = text;
        form.elements.content.focus();
    }

    function loadSources() {
        var $list = $('#authyo-kb-list');
        load('knowledge-base', $list, function (res) {
            var sources = res.sources || [];
            $('#authyo-kb-clear').prop('hidden', !sources.length);
            $list.empty();
            if (!sources.length) {
                $list.append($('<p>').text(i18n.no_content));
                return;
            }
            var $items = $('<ul class="authyo-list">').appendTo($list);
            sources.forEach(function (source) {
                var $text = $('<pre class="authyo-source-text" hidden>');
                var $show = button(i18n.show, source.source_title, function () {
                    var open = $text.prop('hidden');
                    $show.text(open ? i18n.hide : i18n.show).attr('aria-expanded', String(open));
                    $text.prop('hidden', !open);
                    if (!open || $text.text()) return;
                    $text.text(i18n.loading);
                    ajax('knowledge-base/' + source.source_id + '/chunks', 'GET').done(function (res) {
                        $text.text(res.text);
                    }).fail(function (xhr) { $text.text(errorText(xhr)); });
                }).attr('aria-expanded', 'false');
                var $delete = button(i18n.remove, source.source_title, function () {
                    confirmDelete('knowledge-base/' + source.source_id, i18n.confirm_delete, function () {
                        if (editingText && editingText.source_id === source.source_id) editText(null);
                        loadSources();
                    });
                }).addClass('button-link-delete');
                // A web page is read again instead
                var $edit = source.source_type === 'text' ? button(i18n.edit, source.source_title, function () {
                    $edit.prop('disabled', true);
                    ajax('knowledge-base/' + source.source_id + '/chunks', 'GET').done(function (res) { editText(source, res.text); })
                        .fail(function (xhr) { window.alert(errorText(xhr)); })
                        .always(function () { $edit.prop('disabled', false); });
                }) : null;
                $items.append(row(
                    $('<strong>').text(source.source_title),
                    [source.source_type === 'url' ? source.source_ref : i18n.text, i18n.words.replace('%s', Number(source.total_words).toLocaleString())],
                    $edit ? [$show, $edit, $delete] : [$show, $delete],
                    $text
                ));
            });
        });
    }

    // ===== Fixed answers =====
    var editing = null;

    function edit(param) {
        var $form = $('#authyo-param-form');
        editing = param;
        $form[0].reset();
        $form.find('.authyo-test-result').text('');
        $('#authyo-param-cancel').prop('hidden', !param);
        $('#authyo-param-heading').text(param ? i18n.edit_answer : i18n.add_answer);
        if (!param) return;
        ['name', 'value', 'trigger_keywords', 'response_template'].forEach(function (name) {
            $form.find('[name=' + name + ']').val(param[name] || '');
        });
        $form.find('[name=use_ai_formatting]').prop('checked', param.use_ai_formatting == 1);
        $form.find('details').prop('open', !!param.response_template);
        $form.find('[name=name]').trigger('focus');
    }

    function loadParameters() {
        var $list = $('#authyo-param-list');
        load('parameters', $list, function (res) {
            $list.empty();
            if (!res.parameters.length) {
                $list.append($('<p>').text(i18n.no_answers));
                return;
            }
            var $items = $('<ul class="authyo-list">').appendTo($list);
            res.parameters.forEach(function (param) {
                var active = param.is_active == 1;
                var $title = $('<div>').append($('<strong>').text(param.name));
                if (!active) $title.append(' ', $('<span class="authyo-badge">').text(i18n.off));
                $items.append(row(
                    $title,
                    [i18n.keywords.replace('%s', param.trigger_keywords), i18n.used.replace('%s', Number(param.hit_count).toLocaleString())],
                    [
                        button(i18n.edit, param.name, function () { edit(param); }),
                        button(active ? i18n.turn_off : i18n.turn_on, param.name, function () {
                            ajax('parameters/' + param.id, 'PUT', { is_active: active ? 0 : 1 }).done(loadParameters)
                                .fail(function (xhr) { window.alert(errorText(xhr)); });
                        }),
                        button(i18n.remove, param.name, function () {
                            confirmDelete('parameters/' + param.id, i18n.confirm_delete, function () {
                                if (editing && editing.id === param.id) edit(null);
                                loadParameters();
                            });
                        }).addClass('button-link-delete')
                    ],
                    $('<p>').text(param.value)
                ));
            });
        });
    }

    $(function () {
        $('#authyo-kb-url-form').on('submit', function (e) {
            e.preventDefault();
            var form = this;
            submit($(form), 'knowledge-base/url', 'POST', { url: form.elements.url.value }, function () { form.reset(); loadSources(); });
        });
        $('#authyo-kb-text-form').on('submit', function (e) {
            e.preventDefault();
            var form = this;
            var data = { title: form.elements.title.value, content: form.elements.content.value };
            if (editingText) data.source_id = editingText.source_id;
            submit($(form), 'knowledge-base/text', 'POST', data, function () {
                var text = $(form).find('.authyo-test-result').text();
                editText(null);
                $(form).find('.authyo-test-result').text(text);
                loadSources();
            });
        });
        $('#authyo-kb-text-cancel').on('click', function () { editText(null); });
        $('#authyo-kb-clear button').on('click', function () {
            if (!window.confirm(i18n.confirm_clear)) return;
            ajax('knowledge-base/clear', 'POST').done(function () { editText(null); loadSources(); }).fail(function (xhr) { window.alert(errorText(xhr)); });
        });
        $('#authyo-param-form').on('submit', function (e) {
            e.preventDefault();
            var form = this;
            var data = { use_ai_formatting: form.elements.use_ai_formatting.checked ? 1 : 0 };
            ['name', 'value', 'trigger_keywords', 'response_template'].forEach(function (name) { data[name] = form.elements[name].value; });
            submit($(form), editing ? 'parameters/' + editing.id : 'parameters', editing ? 'PUT' : 'POST', data, function () {
                edit(null);
                $(form).find('.authyo-test-result').text(i18n.saved);
                loadParameters();
            });
        });
        $('#authyo-param-cancel').on('click', function () { edit(null); });
        loadSources();
        loadParameters();
    });
})(jQuery);
