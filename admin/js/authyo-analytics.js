/**
 * Analytics page: figures, charts and the questions without an answer.
 *
 * @package Authyo_ChatLead
 */
/* global Chart, authyoAnalyticsParams */
(function ($) {
    'use strict';

    var params = window.authyoAnalyticsParams || {};
    var i18n = params.i18n || {};
    var charts = {};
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

    function showError(show) {
        $('#authyo-analytics-error').prop('hidden', !show).find('p').text(i18n.error);
    }

    /**
     * Draw a chart, or say that there is nothing to draw yet.
     */
    function draw(id, type, label, names, numbers) {
        var canvas = document.getElementById(id);
        if (!canvas) return;
        var empty = !numbers.some(function (number) { return number > 0; });
        $(canvas).prop('hidden', empty).siblings('.authyo-no-data').text(i18n.no_data).prop('hidden', !empty);
        if (empty) return;

        if (charts[id]) {
            charts[id].data.labels = names;
            charts[id].data.datasets[0].data = numbers;
            charts[id].update();
            return;
        }
        var bar = type === 'bar';
        charts[id] = new Chart(canvas, {
            type: type,
            data: {
                labels: names,
                datasets: [{
                    label: label,
                    data: numbers,
                    borderColor: '#2271b1',
                    backgroundColor: bar ? '#2271b1' : 'rgba(34, 113, 177, 0.12)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 2,
                    maxBarThickness: 28
                }]
            },
            options: {
                indexAxis: bar ? 'y' : 'x',
                animation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                plugins: { legend: { display: false } },
                scales: bar
                    ? { x: { beginAtZero: true, ticks: { precision: 0 } } }
                    : { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    function drawDays(id, label, rows) {
        draw(id, 'line', label,
            rows.map(function (row) { return row.day; }),
            rows.map(function (row) { return row.number; }));
    }

    function showGaps(gaps, total, focus) {
        var $box = $('#authyo-top-gaps-table').empty();
        if (!gaps.length) {
            $box.append($('<p>').text(i18n.no_gaps));
            return;
        }
        var $body = $('<tbody>');
        gaps.forEach(function (gap, index) {
            var $delete = $('<button type="button" class="button button-small button-link-delete">').text(i18n.delete)
                .attr('aria-label', i18n.delete + ': ' + gap.question)
                .on('click', function () {
                    $box.find('button').prop('disabled', true);
                    ajax('fallback-gaps/' + gap.id, 'DELETE').done(function (data) {
                        showGaps(data.top_gaps, data.gaps_total, index);
                    }).fail(function () {
                        $box.find('button').prop('disabled', false);
                        showError(true);
                    });
                });
            $body.append($('<tr>').append(
                $('<td>').text(gap.question),
                $('<td>').text(gap.count),
                $('<td>').text(gap.last_seen),
                $('<td>').append($delete)
            ));
        });
        var $head = $('<tr>');
        [i18n.question, i18n.count, i18n.last_seen, ''].forEach(function (name) {
            $head.append($(name ? '<th scope="col">' : '<td>').text(name));
        });
        $box.append($('<table class="widefat striped authyo-gaps">').append($('<thead>').append($head), $body));
        if (total > gaps.length) {
            $box.append($('<p class="description">').text(i18n.more_gaps.replace('%1$s', gaps.length).replace('%2$s', total.toLocaleString())));
        }
        // Stay at the same place after deleting
        if (focus !== undefined) $box.find('button').eq(Math.min(focus, gaps.length - 1)).trigger('focus');
    }

    function load(range) {
        if (request) request.abort();
        showError(false);
        request = ajax('analytics', 'GET', { range: range }).done(function (data) {
            $('#authyo-analytics-overview [data-figure]').each(function () {
                var value = data.overview[$(this).data('figure')];
                $(this).text(value === null ? '-' : value.toLocaleString() + $(this).data('unit'));
            });
            var sources = data.sources_chart;
            drawDays('authyo-chart-conversations', i18n.chats, data.conversations_chart);
            drawDays('authyo-chart-tokens', i18n.tokens, data.tokens_chart);
            draw('authyo-chart-sources', 'bar', i18n.count, [i18n.ai, i18n.cache, i18n.parameter], [sources.ai, sources.cache, sources.parameter]);
            showGaps(data.top_gaps, data.gaps_total);
        }).fail(function (xhr, status) {
            if (status === 'abort') return;
            $('#authyo-analytics-overview [data-figure]').text('-');
            showError(true);
        });
    }

    $(function () {
        $('.authyo-range-btn').on('click', function () {
            $('.authyo-range-btn').attr('aria-pressed', 'false');
            $(this).attr('aria-pressed', 'true');
            load($(this).data('range'));
        });
        load(30);
    });
})(jQuery);
