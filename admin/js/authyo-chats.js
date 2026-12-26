/**
 * Leads & Chats page: the list of saved chats.
 */
(function ($) {
    'use strict';

    var params = window.authyoChats || {};
    var i18n = params.i18n || {};
    var PER_PAGE = 20;
    var page = 1;
    var filter = {};
    var request = null;

    function ajax(path, method, data) {
        return $.ajax({
            url: params.restUrl + path,
            // DELETE is sent as POST, because some servers block it
            method: method === 'GET' ? 'GET' : 'POST',
            data: data,
            dataType: 'json',
            headers: { 'X-WP-Nonce': params.nonce, 'X-HTTP-Method-Override': method }
        });
    }

    function errorText(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.message) || i18n.error;
    }

    function showChat($row, chat, $button) {
        var $next = $row.next('.authyo-chat-text');
        if ($next.length) {
            $next.remove();
            $button.text(i18n.view).attr('aria-expanded', 'false');
            return;
        }
        $button.prop('disabled', true);
        ajax('conversations/' + chat.id, 'GET').done(function (res) {
            var $box = $('<div class="authyo-transcript">');
            (res.conversation.messages_parsed || []).forEach(function (message) {
                var visitor = message.role === 'user';
                $('<p>').addClass(visitor ? 'visitor' : 'bot')
                    .append($('<strong>').text(visitor ? i18n.visitor : i18n.chat), document.createTextNode(message.content)).appendTo($box);
            });
            $row.after($('<tr class="authyo-chat-text">').append($('<td colspan="5">').append($box)));
            $button.text(i18n.hide).attr('aria-expanded', 'true');
        }).fail(function (xhr) {
            window.alert(errorText(xhr));
        }).always(function () {
            $button.prop('disabled', false);
        });
    }

    function chatRow(chat) {
        var $row = $('<tr>');
        var $marks = $('<td>').attr('data-label', i18n.marks);
        var name = ': ' + chat.date;
        if (chat.has_lead) $marks.append($('<span class="authyo-badge ok">').text(i18n.lead), ' ');
        if (chat.has_fallback) $marks.append($('<span class="authyo-badge warn">').text(i18n.unanswered), ' ');
        if (chat.rating !== null) $marks.append($('<span class="authyo-badge">').text(chat.rating ? i18n.good : i18n.bad));
        var $view = $('<button type="button" class="button button-small" aria-expanded="false">').text(i18n.view)
            .attr('aria-label', i18n.view + name).on('click', function () { showChat($row, chat, $view); });
        var $delete = $('<button type="button" class="button button-small button-link-delete">').text(i18n.remove)
            .attr('aria-label', i18n.remove + name).on('click', function () {
                if (!window.confirm(i18n.confirm_delete)) return;
                ajax('conversations/' + chat.id, 'DELETE').done(load)
                    .fail(function (xhr) { window.alert(errorText(xhr)); });
            });
        return $row.append(
            $('<td>').attr('data-label', i18n.date).text(chat.date),
            $('<td>').attr('data-label', i18n.first).append(
                $('<div>').text(chat.first),
                $('<div class="description">').text([chat.visitor_page, chat.visitor_ip].filter(Boolean).join(' · '))
            ),
            $('<td>').attr('data-label', i18n.messages).text(chat.message_count),
            $marks,
            $('<td class="authyo-row-actions">').append($view, ' ', $delete)
        );
    }

    function showPages(total) {
        var pages = Math.ceil(total / PER_PAGE);
        var $box = $('#authyo-chats-pages').empty();
        if (pages < 2) return;
        var go = function (text, to) {
            return $('<button type="button" class="button">').text(text).prop('disabled', to < 1 || to > pages)
                .on('click', function () { page = to; load(); });
        };
        $box.append(go(i18n.newer, page - 1), $('<span>').text(i18n.page.replace('%1$s', page).replace('%2$s', pages)), go(i18n.older, page + 1));
    }

    function load() {
        if (request) request.abort();
        request = ajax('conversations', 'GET', $.extend({ page: page, per_page: PER_PAGE }, filter)).done(function (res) {
            var chats = res.conversations || [];
            // The last chat of the last page was deleted
            if (!chats.length && res.total > 0 && page > 1) {
                page = Math.ceil(res.total / PER_PAGE);
                load();
                return;
            }
            var $list = $('#authyo-chats').empty();
            showPages(res.total);
            if (!chats.length) {
                $list.append($('<p>').text($.isEmptyObject(filter) ? i18n.no_chats : i18n.no_match));
                return;
            }
            var $head = $('<tr>');
            [i18n.date, i18n.first, i18n.messages, i18n.marks].forEach(function (name) { $head.append($('<th scope="col">').text(name)); });
            $head.append('<td></td>');
            var $body = $('<tbody>').append(chats.map(chatRow));
            $list.append($('<table class="widefat authyo-chats-table">').append($('<thead>').append($head), $body));
        }).fail(function (xhr, status) {
            if (status !== 'abort') $('#authyo-chats').empty().append($('<p class="authyo-warn-text">').text(errorText(xhr)));
        });
    }

    $(function () {
        if (!$('#authyo-chats').length) return;
        $('#authyo-chats-filter').on('submit', function (e) {
            e.preventDefault();
            filter = {};
            $(this).serializeArray().forEach(function (field) { if (field.value) filter[field.name] = field.value; });
            page = 1;
            load();
        });
        load();
    });
})(jQuery);
