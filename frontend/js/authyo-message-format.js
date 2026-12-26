/**
 * Turns the simple Markdown of an AI answer into safe HTML.
 * Shared by the main chat and the AI-only chat.
 */
(function () {
    'use strict';

    function escape(text) {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    window.authyoFormatMessage = function (text) {
        // Finished pieces are kept aside, so characters inside a web address or code are not
        // treated as formatting. \uE000 marks their place and is removed from the input.
        var kept = [];
        function keep(html) {
            return '\uE000' + (kept.push(html) - 1) + '\uE000';
        }
        function link(url, label) {
            return keep('<a href="' + escape(url) + '" target="_blank" rel="noopener noreferrer">' + escape(label) + '</a>');
        }

        text = String(text === null || text === undefined ? '' : text).replace(/\uE000/g, '').replace(/\r\n?/g, '\n');

        text = text.replace(/`([^`\n]+)`/g, function (match, code) {
            return keep('<code>' + escape(code) + '</code>');
        });
        // [label](address)
        text = text.replace(/\[([^\[\]\n\uE000]+)\]\((https?:\/\/[^\s<>"'`()\uE000]+)\)/gi, function (match, label, url) {
            return link(url, label.replace(/\*\*|__/g, ''));
        });
        // Bare addresses, without the punctuation of the sentence around them
        text = text.replace(/https?:\/\/[^\s<>"'`\uE000]+/gi, function (url) {
            var end = url.match(/[.,;:!?*_\]]*$/)[0];
            if (url.indexOf('(') === -1) end = url.match(/[).,;:!?*_\]]*$/)[0];
            url = url.slice(0, url.length - end.length);
            return /^https?:\/\/./i.test(url) ? link(url, url) + end : url + end;
        });

        text = escape(text);
        text = text.replace(/\*\*(\S(?:.*?\S)?)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/__(\S(?:.*?\S)?)__/g, '<strong>$1</strong>');
        text = text.replace(/(^|[^*\w])\*([^*\s](?:[^*\n]*[^*\s])?)\*(?![*\w])/gm, '$1<em>$2</em>');

        // Lines: lists, headings and normal text
        var html = '';
        var list = '';      // Open list: 'ul', 'ol' or ''
        var blank = 0;      // Blank lines waiting to be written
        var needBreak = false;

        text.split('\n').forEach(function (line) {
            var item = line.match(/^\s*(?:([-*\u2022])|(\d{1,3})[.)])\s+(.+)$/);
            if (!line.trim()) {
                blank++;
                return;
            }
            if (item) {
                var type = item[1] ? 'ul' : 'ol';
                if (list !== type) {
                    if (list) html += '</' + list + '>';
                    html += '<' + type + ' class="authyo-msg-list"' + (type === 'ol' && item[2] !== '1' ? ' start="' + parseInt(item[2], 10) + '"' : '') + '>';
                    list = type;
                }
                html += '<li>' + item[3] + '</li>';
                needBreak = false;
            } else {
                if (list) {
                    html += '</' + list + '>';
                    list = '';
                }
                if (needBreak) html += blank ? '<br><br>' : '<br>';
                html += line.replace(/^#{1,6}\s+(.+)$/, '<strong>$1</strong>');
                needBreak = true;
            }
            blank = 0;
        });
        if (list) html += '</' + list + '>';

        return html.replace(/\uE000(\d+)\uE000/g, function (match, i) {
            return kept[i];
        });
    };
})();
