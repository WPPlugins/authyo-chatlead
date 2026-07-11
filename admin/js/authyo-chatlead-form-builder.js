(function ($) {
    'use strict';

    // Escape string for safe use in HTML
    function escHtml(s) { return $('<div>').text(String(s || '')).html(); }
    // Escape string for safe use in HTML attributes
    function escAttr(s) { return $('<div>').text(String(s || '')).html().replace(/"/g, '&quot;'); }

    const FormBuilder = {
        fields: [],
        successMessage: '',
        availableFieldTypes: [
            { type: 'text', label: 'Name', placeholder: 'Your Name', icon: '👤' },
            { type: 'email', label: 'Email', placeholder: 'your@email.com', icon: '📧' },
            { type: 'text', label: 'Phone', placeholder: 'Your Phone', icon: '📱' },
            { type: 'textarea', label: 'Message', placeholder: 'How can we help?', icon: '💬' },
            { type: 'number', label: 'Number', placeholder: 'Enter number', icon: '🔢' },
            { type: 'textarea', label: 'Address', placeholder: 'Your Address', icon: '📍' }
        ],

        init: function () {
            this.loadConfig();
            this.bindEvents();
            this.initDragAndDrop();
        },

        loadConfig: function () {
            $.ajax({
                url: authyoChatLeadAdminParams.restUrl + 'form-config',
                method: 'GET',
                beforeSend: (xhr) => xhr.setRequestHeader('X-WP-Nonce', authyoChatLeadAdminParams.nonce),
                success: (response) => {
                    this.fields = response.fields || [];
                    this.successMessage = response.success_message || '';
                    this.render();
                },
                error: () => {
                    this.showMessage('Failed to load configuration', 'error');
                }
            });
        },

        render: function () {
            const $list = $('#authyo-chatlead-field-list');
            $list.empty();

            if (this.fields.length === 0) {
                $list.html(`
                    <div class="authyo-chatlead-empty-state">
                        <div class="authyo-chatlead-empty-state-icon">📝</div>
                        <p>No fields configured yet. Add fields from the right panel.</p>
                    </div>
                `);
            } else {
                this.fields.forEach((field, index) => {
                    const icon = this.getFieldIcon(field);
                    const showOtpToggle = field.type === 'email' || field.label.toLowerCase().includes('phone');
                    const html = `
                        <li class="authyo-chatlead-field-item" data-index="${index}">
                            <div class="authyo-chatlead-field-item-header">
                                <div class="authyo-chatlead-field-item-title">
                                    <span class="authyo-chatlead-drag-handle">⋮⋮</span>
                                    <span>${escHtml(icon)} ${escHtml(field.label)}</span>
                                </div>
                                <div class="authyo-chatlead-field-item-actions">
                                    <label class="authyo-chatlead-field-toggle">
                                        <input type="checkbox" class="authyo-chatlead-field-enabled" ${field.enabled !== false ? 'checked' : ''}>
                                        <span class="authyo-chatlead-toggle-slider"></span>
                                    </label>
                                    <button class="authyo-chatlead-field-remove" data-index="${index}">✕</button>
                                </div>
                            </div>
                            <div class="authyo-chatlead-field-details">
                                <div>
                                    <label style="display:block; font-size:12px; margin-bottom:3px;">Label</label>
                                    <input type="text" class="authyo-chatlead-field-input authyo-chatlead-field-label" value="${escAttr(field.label)}" placeholder="Field Label">
                                </div>
                                <div>
                                    <label style="display:block; font-size:12px; margin-bottom:3px;">Placeholder</label>
                                    <input type="text" class="authyo-chatlead-field-input authyo-chatlead-field-placeholder" value="${escAttr(field.placeholder)}" placeholder="Placeholder text">
                                </div>
                                <div class="authyo-chatlead-field-checkbox">
                                    <input type="checkbox" class="authyo-chatlead-field-required" ${field.required ? 'checked' : ''}>
                                    <label>Required</label>
                                </div>
                                ${showOtpToggle ? `
                                <div class="authyo-chatlead-field-checkbox">
                                    <input type="checkbox" class="authyo-chatlead-field-verify-otp" ${field.verify_otp !== false ? 'checked' : ''}>
                                    <label>Verify OTP</label>
                                </div>
                                ` : '<div></div>'}
                                <div style="grid-column: span 2;">
                                    <label style="display:block; font-size:12px; margin-bottom:3px;">Bot Prompt (Question)</label>
                                    <textarea class="authyo-chatlead-field-input authyo-chatlead-field-bot-message" rows="2" placeholder="What the bot will ask user...">${escHtml(field.bot_message || '')}</textarea>
                                    <p style="font-size:10px; color:#666; margin:2px 0 0 0;">Leave empty to use default prompt.</p>
                                </div>
                                <div>
                                    <label style="display:block; font-size:12px; margin-bottom:3px;">Type</label>
                                    <select class="authyo-chatlead-field-input authyo-chatlead-field-type">
                                        <option value="text" ${field.type === 'text' ? 'selected' : ''}>Text</option>
                                        <option value="email" ${field.type === 'email' ? 'selected' : ''}>Email</option>
                                        <option value="textarea" ${field.type === 'textarea' ? 'selected' : ''}>Textarea</option>
                                        <option value="number" ${field.type === 'number' ? 'selected' : ''}>Number</option>
                                    </select>
                                </div>
                            </div>
                        </li>
                    `;
                    $list.append(html);
                });
            }

            // Render Form Settings Section
            const $builder = $('#authyo-chatlead-form-builder');
            $('#authyo-chatlead-form-settings').remove(); // Clear existing
            $builder.after(`
                <div id="authyo-chatlead-form-settings" class="authyo-chatlead-form-settings-panel" style="margin-top:20px; padding:20px; background:white; border-radius:8px; box-shadow:0 2px 4px rgba(0,0,0,0.1);">
                    <h3 style="margin-top:0;">Form Settings</h3>
                    <div style="margin-bottom:15px;">
                        <label style="display:block; font-weight:bold; margin-bottom:5px;">Success Message</label>
                        <textarea id="authyo-chatlead-success-message" class="authyo-chatlead-field-input" rows="3" style="width:100%; box-sizing:border-box;" placeholder="Enter message to show after form submission...">${escHtml(this.successMessage)}</textarea>
                        <p class="description">This message will be shown to the user once they complete all fields.</p>
                    </div>
                </div>
            `);

            this.bindFieldEvents();
        },

        getFieldIcon: function (field) {
            const label = field.label.toLowerCase();
            if (label.includes('name')) return '👤';
            if (label.includes('email')) return '📧';
            if (label.includes('phone')) return '📱';
            if (label.includes('message')) return '💬';
            if (label.includes('address')) return '📍';
            if (field.type === 'number') return '🔢';
            return '📝';
        },

        bindEvents: function () {
            // Add field buttons
            $('.authyo-chatlead-add-field-btn').on('click', (e) => {
                const type = $(e.currentTarget).data('type');
                this.addField(type);
            });

            // Save button
            $('#authyo-chatlead-save-config').on('click', () => {
                this.saveConfig();
            });

            // Reset button
            $('#authyo-chatlead-reset-config').on('click', () => {
                if (confirm('Are you sure you want to reset to default configuration?')) {
                    this.resetConfig();
                }
            });
        },

        bindFieldEvents: function () {
            // Remove field
            $('.authyo-chatlead-field-remove').off('click').on('click', (e) => {
                const index = $(e.currentTarget).data('index');
                this.removeField(index);
            });

            // Update field on input change
            $('.authyo-chatlead-field-label, .authyo-chatlead-field-placeholder, .authyo-chatlead-field-type, .authyo-chatlead-field-bot-message').off('input change').on('input change', (e) => {
                this.updateFieldFromDOM();
            });

            // Update required checkbox
            $('.authyo-chatlead-field-required, .authyo-chatlead-field-enabled, .authyo-chatlead-field-verify-otp').off('change').on('change', () => {
                this.updateFieldFromDOM();
            });

            // Update success message
            $('#authyo-chatlead-success-message').off('input').on('input', (e) => {
                this.successMessage = $(e.target).val();
            });
        },

        updateFieldFromDOM: function () {
            this.fields = [];
            $('.authyo-chatlead-field-item').each((index, item) => {
                const $item = $(item);
                const field = {
                    type: $item.find('.authyo-chatlead-field-type').val(),
                    label: $item.find('.authyo-chatlead-field-label').val(),
                    placeholder: $item.find('.authyo-chatlead-field-placeholder').val(),
                    bot_message: $item.find('.authyo-chatlead-field-bot-message').val(),
                    required: $item.find('.authyo-chatlead-field-required').is(':checked'),
                    enabled: $item.find('.authyo-chatlead-field-enabled').is(':checked'),
                    verify_otp: $item.find('.authyo-chatlead-field-verify-otp').length ? $item.find('.authyo-chatlead-field-verify-otp').is(':checked') : true
                };
                this.fields.push(field);
            });
            // Update success message from DOM too to be safe
            this.successMessage = $('#authyo-chatlead-success-message').val();
        },

        addField: function (typeIndex) {
            const fieldTemplate = this.availableFieldTypes[typeIndex];
            const newField = {
                type: fieldTemplate.type,
                label: fieldTemplate.label,
                placeholder: fieldTemplate.placeholder,
                bot_message: '',
                required: false,
                enabled: true
            };
            this.fields.push(newField);
            this.render();
        },

        removeField: function (index) {
            this.fields.splice(index, 1);
            this.render();
        },

        initDragAndDrop: function () {
            const list = document.getElementById('authyo-chatlead-field-list');
            if (!list) return;

            let draggedItem = null;

            $(document).on('dragstart', '.authyo-chatlead-field-item', function (e) {
                draggedItem = this;
                $(this).addClass('authyo-chatlead-dragging');
                e.originalEvent.dataTransfer.effectAllowed = 'move';
            });

            $(document).on('dragend', '.authyo-chatlead-field-item', function () {
                $(this).removeClass('authyo-chatlead-dragging');
            });

            $(document).on('dragover', '.authyo-chatlead-field-item', function (e) {
                e.preventDefault();
                e.originalEvent.dataTransfer.dropEffect = 'move';

                if (draggedItem !== this) {
                    const rect = this.getBoundingClientRect();
                    const midpoint = rect.top + rect.height / 2;
                    if (e.originalEvent.clientY < midpoint) {
                        $(this).before(draggedItem);
                    } else {
                        $(this).after(draggedItem);
                    }
                }
            });

            $(document).on('drop', '.authyo-chatlead-field-item', function (e) {
                e.preventDefault();
                FormBuilder.updateFieldFromDOM();
            });

            // Make items draggable
            $(document).on('mouseenter', '.authyo-chatlead-field-item', function () {
                $(this).attr('draggable', 'true');
            });
        },

        saveConfig: function () {
            this.updateFieldFromDOM();

            // Filter only enabled fields for saving
            const enabledFields = this.fields.filter(f => f.enabled !== false).map(f => ({
                type: f.type,
                label: f.label,
                placeholder: f.placeholder,
                bot_message: f.bot_message,
                required: f.required,
                verify_otp: f.verify_otp !== false
            }));

            $('#authyo-chatlead-save-config').prop('disabled', true).text('Saving...');

            $.ajax({
                url: authyoChatLeadAdminParams.restUrl + 'form-config',
                method: 'POST',
                beforeSend: (xhr) => xhr.setRequestHeader('X-WP-Nonce', authyoChatLeadAdminParams.nonce),
                data: JSON.stringify({
                    fields: enabledFields,
                    success_message: this.successMessage
                }),
                contentType: 'application/json',
                success: () => {
                    this.showMessage('Configuration saved successfully!', 'success');
                    $('#authyo-chatlead-save-config').prop('disabled', false).text('Save Configuration');
                },
                error: () => {
                    this.showMessage('Failed to save configuration', 'error');
                    $('#authyo-chatlead-save-config').prop('disabled', false).text('Save Configuration');
                }
            });
        },

        resetConfig: function () {
            $.ajax({
                url: authyoChatLeadAdminParams.restUrl + 'form-config',
                method: 'POST',
                beforeSend: (xhr) => xhr.setRequestHeader('X-WP-Nonce', authyoChatLeadAdminParams.nonce),
                data: JSON.stringify({ fields: [], success_message: '' }),
                contentType: 'application/json',
                success: () => {
                    this.loadConfig();
                    this.showMessage('Configuration reset to default', 'success');
                },
                error: () => {
                    this.showMessage('Failed to reset configuration', 'error');
                }
            });
        },

        showMessage: function (message, type) {
            const $msg = $('#authyo-chatlead-status-message');
            $msg.removeClass('success error').addClass(type).text(message).addClass('show');
            setTimeout(() => {
                $msg.removeClass('show');
            }, 5000);
        }
    };

    $(document).ready(() => {
        if ($('#authyo-chatlead-form-builder').length) {
            FormBuilder.init();
        }
    });

})(jQuery);
