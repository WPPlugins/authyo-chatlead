/**
 * Lead Form, second tab: show only the forms of the chosen plugin.
 */
(function ($) {
    'use strict';

    $(function () {
        var $select = $('#authyo-form-id');
        var $groups = $select.find('optgroup').detach();

        function refresh() {
            var source = $('[name=authyo_ai_form_source]:checked').val();
            var value = $select.val();
            // Safari shows hidden options, so they are really taken out
            $select.find('optgroup').detach();
            $select.append($groups.filter('[data-source="' + source + '"]')).val(value);
            if ($select.val() === null) $select.val('0');
            $('#authyo-form-choice').prop('hidden', source === 'builtin');
            showFields();
        }

        function showFields() {
            var chosen = $('[name=authyo_ai_form_source]:checked').val() + ':' + $select.val();
            var $fields = $('[data-chosen]');
            var shown = $fields.attr('data-chosen') === chosen;
            $fields.prop('hidden', !shown);
            $('#authyo-save-first').prop('hidden', shown || $select.val() === '0');
        }

        var start = $groups.find('option[selected]').val();
        $select.append($groups).val(start || '0');
        $('[name=authyo_ai_form_source]').on('change', refresh);
        $select.on('change', showFields);
        refresh();
    });
})(jQuery);
