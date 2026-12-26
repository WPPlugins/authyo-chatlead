/**
 * Form Builder: the questions of the lead form.
 */
(function ($) {
    'use strict';

    var P = window.authyoFormBuilder;
    var T = P.i18n;
    var fields = P.config.fields;
    var undo = null; // The questions before the last removal or reset
    var saved;
    var nextId = 0;
    var $list;

    function say(text, name) {
        return text.replace('%s', function () { return name; });
    }

    // Email and phone answers can be verified with a code
    function canVerify(field) {
        return field.type === 'email' || field.type === 'tel' || /phone|mobile|tel[eéè][fp]on|^tel\b|telemóvel|móvil|movil|celular|cellulare|handy|puhelin|телефон|τηλέφωνο|फ़ोन|फोन|मोबाइल|ફોન|મોબાઇલ|ফোন|هاتف|جوال|טלפון|điện thoại|電話|电话|전화|โทรศัพท์/i.test(field.label);
    }

    function current() {
        return JSON.stringify([fields, $('#authyo-success-message').val()]);
    }

    function changed() {
        $('.authyo-unsaved').prop('hidden', current() === saved);
        if (current() !== saved) status('');
    }

    function status(text, isError) {
        $('#authyo-builder-status').text(text).toggleClass('authyo-error', !!isError);
    }

    function setUndo(before) {
        undo = before;
        $('#authyo-builder-undo').prop('hidden', !before);
    }

    // ===== One question =====

    function textField(field, key, options) {
        var id = 'authyo-q-' + (++nextId);
        var $input = $(options.rows ? '<textarea class="large-text">' : '<input type="text" class="regular-text">')
            .attr({ id: id, rows: options.rows }).val(field[key] || '').on('input', function () {
                field[key] = this.value;
                if (options.after) options.after();
                changed();
            });
        var $wrap = $('<p>').append($('<label>').attr('for', id).text(T[key === 'label' ? 'name' : key]), $input);
        if (options.hint) {
            $input.attr('aria-describedby', id + '-hint');
            $wrap.append($('<span class="description">').attr('id', id + '-hint').text(options.hint));
        }
        return $wrap;
    }

    function checkbox(field, key, text, after) {
        return $('<label class="authyo-question-check">').append(
            $('<input type="checkbox">').attr('data-key', key).prop('checked', !!field[key]).on('change', function () {
                field[key] = this.checked;
                if (after) after();
                changed();
            }), document.createTextNode(' ' + text));
    }

    function button(icon, key, field, action) {
        return $('<button type="button" class="button">').attr('data-action', key)
            .append($('<span aria-hidden="true">').addClass('dashicons dashicons-' + icon))
            .on('click', function () { action(fields.indexOf(field)); });
    }

    function buildQuestion(field) {
        var $item = $('<li class="authyo-question">');
        var $title = $('<strong class="authyo-question-title">');
        var $otp;
        var id = 'authyo-q-' + (++nextId);

        function refresh() {
            var name = field.label || T.name;
            $title.text(name);
            $item.toggleClass('off', !field.enabled);
            if ($otp) $otp.prop('hidden', !canVerify(field));
            $item.find('[data-action]').each(function () {
                var text = say(T[$(this).attr('data-action')], name);
                $(this).attr({ 'aria-label': text, title: text });
            });
        }

        var $type = $('<select>').attr('id', id);
        $.each(P.types, function (value, name) { $type.append($('<option>').val(value).text(name)); });
        // Keep a kind that cannot be chosen here
        if (!P.types[field.type]) $type.append($('<option>').val(field.type).text(field.type));
        $type.val(field.type).on('change', function () {
            field.type = this.value;
            refresh();
            changed();
        });
        $otp = checkbox(field, 'verify_otp', T.otp);

        $item.append(
            $('<div class="authyo-question-head">').append(
                $('<span class="authyo-question-handle dashicons dashicons-menu" aria-hidden="true">').attr('draggable', 'true'),
                $title,
                checkbox(field, 'enabled', T.on, refresh),
                button('arrow-up-alt2', 'up', field, function (i) { move(i, i - 1, 'up'); }),
                button('arrow-down-alt2', 'down', field, function (i) { move(i, i + 1, 'down'); }),
                button('trash', 'remove', field, remove)),
            $('<div class="authyo-question-body">').append(
                textField(field, 'bot_message', { rows: 2, hint: T.bot_hint }),
                $('<div class="authyo-question-row">').append(
                    textField(field, 'label', { after: refresh, hint: field.type === 'tel' ? '' : T[field.role + '_hint'] }),
                    textField(field, 'placeholder', {}),
                    $('<p>').append($('<label>').attr('for', id).text(T.type), $type)),
                $('<div class="authyo-question-checks">').append(checkbox(field, 'required', T.required), $otp)));
        refresh();
        return $item.data('field', field);
    }

    // ===== The list =====

    function render() {
        $list.empty().append(fields.map(buildQuestion));
        $list.find('[data-action=up]').first().prop('disabled', true);
        $list.find('[data-action=down]').last().prop('disabled', true);
        changed();
    }

    function move(from, to, action) {
        if (to < 0 || to >= fields.length) return;
        fields.splice(to, 0, fields.splice(from, 1)[0]);
        setUndo(null);
        render();
        // Stay on the same question, so the button can be pressed again
        var $button = $list.children().eq(to).find('[data-action=' + action + ']');
        ($button.prop('disabled') ? $button.siblings('[data-action=up], [data-action=down]') : $button).first().trigger('focus');
    }

    function remove(index) {
        var before = fields.slice();
        var name = fields[index].label || T.name;
        fields.splice(index, 1);
        setUndo(before);
        render();
        status(say(T.removed, name));
        $('#authyo-builder-undo').trigger('focus');
    }

    function normalize(field) {
        return {
            type: field.type || 'text',
            role: field.role || '',
            label: field.label || '',
            placeholder: field.placeholder || '',
            bot_message: field.bot_message || '',
            required: !!field.required,
            verify_otp: field.verify_otp !== false,
            enabled: field.enabled !== false
        };
    }

    function initDrag() {
        var dragged = null;
        $list.on('dragstart', '.authyo-question-handle', function (e) {
            dragged = $(this).closest('li').addClass('dragging')[0];
            e.originalEvent.dataTransfer.effectAllowed = 'move';
            e.originalEvent.dataTransfer.setData('text/plain', '');
            e.originalEvent.dataTransfer.setDragImage(dragged, 10, 10);
        }).on('dragover', 'li', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var box = this.getBoundingClientRect();
            if (this !== dragged) $(this)[e.originalEvent.clientY < box.top + box.height / 2 ? 'before' : 'after'](dragged);
        }).on('drop', function (e) {
            if (dragged) e.preventDefault();
        }).on('dragend', function () {
            if (!dragged) return;
            dragged = null;
            fields = $list.children().map(function () { return $(this).data('field'); }).get();
            setUndo(null);
            render();
        });
    }

    function save(e) {
        e.preventDefault();
        var sent = current();
        var $button = $('#authyo-form-builder [type=submit]').prop('disabled', true);
        status(T.saving);
        $.ajax({
            url: P.restUrl + 'form-config',
            method: 'POST',
            contentType: 'application/json',
            headers: { 'X-WP-Nonce': P.nonce },
            data: JSON.stringify({ fields: fields, success_message: $('#authyo-success-message').val() })
        }).done(function () {
            saved = sent;
            changed();
            status(T.saved);
        }).fail(function (xhr) {
            // Only messages about the questions help here, not "Cookie check failed"
            var data = xhr.responseJSON || {};
            status(data.code === 'invalid_data' ? data.message : T.failed, true);
        }).always(function () {
            $button.prop('disabled', false);
        });
    }

    $(function () {
        $list = $('#authyo-questions');
        if (!$list.length) return;
        fields = fields.map(normalize);
        $('#authyo-success-message').val(P.config.success_message).on('input', changed);
        saved = current();
        render();
        initDrag();

        $('[data-add]').on('click', function () {
            fields.push(normalize(P.newFields[$(this).attr('data-add')]));
            setUndo(null);
            render();
            $list.children().last().find('textarea').first().trigger('focus');
        });
        $('#authyo-builder-reset').on('click', function () {
            var before = fields;
            fields = P.defaults.map(normalize);
            setUndo(before);
            render();
            status(T.reset_done);
        });
        $('#authyo-builder-undo').on('click', function () {
            fields = undo;
            setUndo(null);
            render();
            status('');
            $('#authyo-builder-reset').trigger('focus');
        });
        $('#authyo-form-builder').on('submit', save);
        $(window).on('beforeunload', function (e) {
            if (current() === saved) return;
            e.preventDefault();
            return ''; // The browser shows its own text
        });
    });
})(jQuery);
