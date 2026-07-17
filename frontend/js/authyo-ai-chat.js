(function ($) {
    'use strict';

    var AIChat = {
        isOpen: false,
        history: [],
        isSending: false,
        fallbackShown: false,

        init: function () {
            if (!$('#authyo-ai-chat-widget').length) return;
            this.render();
            this.bindEvents();
        },

        render: function () {
            var p = authyoAIChatParams;
            var color = p.themeColor || '#0073aa';

            var html = '';

            // Chat Window
            html += '<div class="authyo-ai-window" id="authyo-ai-window">';
            // Header
            html += '  <div class="authyo-ai-header" style="background-color:' + this.escAttr(color) + ';">';
            html += '    <span class="authyo-ai-header-title">';
            html += '      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a5 5 0 0 1 5 5v3H7V7a5 5 0 0 1 5-5z"/><rect x="3" y="10" width="18" height="11" rx="2"/><circle cx="9" cy="16" r="1" fill="currentColor"/><circle cx="15" cy="16" r="1" fill="currentColor"/></svg>';
            html += '      ' + this.escHtml(p.widgetTitle);
            html += '    </span>';
            html += '    <button class="authyo-ai-close-btn" aria-label="' + this.escAttr(p.i18n.close) + '">&times;</button>';
            html += '  </div>';
            // Messages
            html += '  <div class="authyo-ai-messages" id="authyo-ai-messages" role="log" aria-live="polite"></div>';
            // Input
            html += '  <div class="authyo-ai-input-area" id="authyo-ai-input-area">';
            html += '    <form class="authyo-ai-input-form" id="authyo-ai-input-form">';
            html += '      <textarea id="authyo-ai-input" placeholder="' + this.escAttr(p.placeholder) + '" rows="1" aria-label="' + this.escAttr(p.placeholder) + '"></textarea>';
            html += '      <button type="submit" class="authyo-ai-send-btn" style="background-color:' + this.escAttr(color) + ';" aria-label="' + this.escAttr(p.i18n.send) + '">';
            html += '        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
            html += '      </button>';
            html += '    </form>';
            html += '  </div>';
            // Footer (optional branding)
            if (!p.hideBranding) {
                html += '  <div class="authyo-ai-footer">';
                html += '    <a href="https://authyo.io" target="_blank" rel="noopener">' + this.escHtml(p.i18n.powered_by) + '</a>';
                html += '  </div>';
            }
            html += '</div>';

            // Launcher Button
            html += '<button class="authyo-ai-launcher" id="authyo-ai-launcher" style="background-color:' + this.escAttr(color) + ';" aria-label="' + this.escAttr(p.widgetTitle) + '">';
            html += '  <span class="authyo-ai-icon-chat">';
            html += '    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12z"/><circle cx="8" cy="10" r="1.2"/><circle cx="12" cy="10" r="1.2"/><circle cx="16" cy="10" r="1.2"/></svg>';
            html += '  </span>';
            html += '  <span class="authyo-ai-icon-close">';
            html += '    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>';
            html += '  </span>';
            html += '</button>';

            $('#authyo-ai-chat-widget').html(html);
        },

        bindEvents: function () {
            var self = this;

            // Toggle chat
            $('#authyo-ai-launcher').on('click', function () {
                self.toggleChat();
            });

            // Close button
            $('.authyo-ai-close-btn').on('click', function () {
                self.toggleChat();
            });

            // Send message
            $('#authyo-ai-input-form').on('submit', function (e) {
                e.preventDefault();
                self.sendMessage();
            });

            // Auto-resize textarea
            $('#authyo-ai-input').on('input', function () {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 100) + 'px';
            });

            // Enter to send (Shift+Enter for new line)
            $('#authyo-ai-input').on('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    self.sendMessage();
                }
            });

            // ESC to close
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && self.isOpen) {
                    self.toggleChat();
                }
            });
        },

        toggleChat: function () {
            this.isOpen = !this.isOpen;
            var $window = $('#authyo-ai-window');
            var $launcher = $('#authyo-ai-launcher');

            if (this.isOpen) {
                $window.addClass('authyo-ai-visible');
                $launcher.addClass('authyo-ai-open');

                // Show welcome message if first open
                if (this.history.length === 0) {
                    this.addMessage(authyoAIChatParams.welcomeMessage, 'bot');
                }

                setTimeout(function () {
                    $('#authyo-ai-input').focus();
                }, 200);
            } else {
                $window.removeClass('authyo-ai-visible');
                $launcher.removeClass('authyo-ai-open');
            }
        },

        sendMessage: function () {
            if (this.isSending) return;

            var $input = $('#authyo-ai-input');
            var message = $input.val().trim();
            if (!message) return;

            // Add user message
            this.addMessage(message, 'user');
            this.history.push({ role: 'user', content: message });

            // Clear input
            $input.val('').css('height', 'auto');

            // Show typing indicator
            this.showTyping();
            this.isSending = true;
            this.setInputDisabled(true);

            var self = this;

            $.ajax({
                url: authyoAIChatParams.restUrl + 'chat',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    message: message,
                    history: self.history.slice(-10) // Send last 10 messages for context
                }),
                success: function (res) {
                    self.hideTyping();
                    self.isSending = false;
                    self.setInputDisabled(false);

                    if (res.success) {
                        var reply = res.reply;
                        self.addMessage(reply, 'bot');
                        self.history.push({ role: 'assistant', content: reply });

                        // Handle fallback
                        if (res.is_fallback && !self.fallbackShown) {
                            self.fallbackShown = true;
                            self.handleFallback(res);
                        }
                    } else {
                        self.addMessage(authyoAIChatParams.i18n.error, 'bot');
                    }

                    $('#authyo-ai-input').focus();
                },
                error: function (xhr) {
                    self.hideTyping();
                    self.isSending = false;
                    self.setInputDisabled(false);

                    var msg = authyoAIChatParams.i18n.error;
                    if (xhr.status === 429) {
                        msg = authyoAIChatParams.i18n.rate_limited;
                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                        msg = xhr.responseJSON.message;
                    }
                    self.addMessage(msg, 'bot');
                    $('#authyo-ai-input').focus();
                }
            });
        },

        handleFallback: function (res) {
            var self = this;
            var action = res.fallback_action || authyoAIChatParams.fallbackAction;
            var fallbackMsg = res.fallback_message || authyoAIChatParams.fallbackMessage;

            // Show fallback message
            if (fallbackMsg) {
                this.addMessage(fallbackMsg, 'bot');
            }

            if (action === 'contact_form') {
                // Ask if they want to leave contact details
                this.addMessage(authyoAIChatParams.i18n.contact_prompt, 'bot');
                this.showFallbackButtons();
            }
            // For 'message' action, the fallback message above is sufficient
        },

        showFallbackButtons: function () {
            var self = this;
            var color = authyoAIChatParams.themeColor || '#0073aa';
            var $msgs = $('#authyo-ai-messages');

            var $buttons = $('<div class="authyo-ai-fallback-actions"></div>');
            $buttons.append(
                '<button class="authyo-ai-fallback-btn primary" style="background-color:' + this.escAttr(color) + ';">' + this.escHtml(authyoAIChatParams.i18n.yes_contact) + '</button>'
            );
            $buttons.append(
                '<button class="authyo-ai-fallback-btn secondary">' + this.escHtml(authyoAIChatParams.i18n.no_thanks) + '</button>'
            );

            $msgs.append($buttons);
            this.scrollToBottom();

            // Yes - show contact form
            $buttons.find('.primary').on('click', function () {
                $buttons.remove();
                self.addMessage(authyoAIChatParams.i18n.yes_contact, 'user');
                self.showContactForm();
            });

            // No - dismiss
            $buttons.find('.secondary').on('click', function () {
                $buttons.remove();
                self.addMessage(authyoAIChatParams.i18n.no_thanks, 'user');
                self.addMessage(authyoAIChatParams.i18n.no_thanks_reply || 'No problem! Feel free to ask me anything else.', 'bot');
                self.fallbackShown = false; // Allow fallback again for future questions
            });
        },

        showContactForm: function () {
            var self = this;
            var fields = authyoAIChatParams.leadFormFields || [];
            var color = authyoAIChatParams.themeColor || '#0073aa';
            var $msgs = $('#authyo-ai-messages');

            if (fields.length === 0) {
                // Default minimal form
                fields = [
                    { type: 'text', label: 'Name', placeholder: 'Your Name', required: true },
                    { type: 'email', label: 'Email', placeholder: 'your@email.com', required: true },
                    { type: 'textarea', label: 'Message', placeholder: 'How can we help?', required: false }
                ];
            }

            var $form = $('<div class="authyo-ai-contact-form"></div>');
            var formHtml = '';

            fields.forEach(function (field, i) {
                var fieldId = 'authyo-ai-cf-' + i;
                var required = field.required ? ' required' : '';
                var reqMark = field.required ? ' *' : '';

                formHtml += '<label for="' + fieldId + '">' + self.escHtml(field.label) + reqMark + '</label>';

                if (field.type === 'textarea') {
                    formHtml += '<textarea id="' + fieldId + '" placeholder="' + self.escAttr(field.placeholder || '') + '"' + required + ' rows="2"></textarea>';
                } else if (field.type === 'email') {
                    formHtml += '<input type="email" id="' + fieldId + '" placeholder="' + self.escAttr(field.placeholder || '') + '"' + required + ' />';
                } else {
                    formHtml += '<input type="text" id="' + fieldId + '" placeholder="' + self.escAttr(field.placeholder || '') + '"' + required + ' />';
                }
            });

            formHtml += '<button type="button" class="authyo-ai-contact-submit" style="background-color:' + this.escAttr(color) + ';">' + this.escHtml(authyoAIChatParams.i18n.submit) + '</button>';

            $form.html(formHtml);
            $msgs.append($form);
            this.scrollToBottom();

            // Submit handler
            $form.find('.authyo-ai-contact-submit').on('click', function () {
                self.submitContactForm($form, fields);
            });
        },

        submitContactForm: function ($form, fields) {
            var self = this;
            var data = {};
            var valid = true;

            // Remove previous errors
            $form.find('.authyo-ai-contact-error').remove();

            fields.forEach(function (field, i) {
                var $field = $form.find('#authyo-ai-cf-' + i);
                var val = $field.val().trim();

                if (field.required && !val) {
                    $field.after('<div class="authyo-ai-contact-error">' + authyoAIChatParams.i18n.required + '</div>');
                    valid = false;
                    return;
                }

                var label = field.label.toLowerCase();
                if (label.includes('name')) {
                    data.name = val;
                } else if (label.includes('email') || field.type === 'email') {
                    data.email = val;
                } else if (label.includes('phone')) {
                    data.phone = val;
                } else if (label.includes('message') || field.type === 'textarea') {
                    data.message = val;
                } else {
                    if (!data.meta) data.meta = {};
                    data.meta[field.label] = val;
                }
            });

            if (!valid) return;

            // Honeypot field for bot protection
            data.authyo_chatlead_hp = '';

            var $btn = $form.find('.authyo-ai-contact-submit');
            $btn.prop('disabled', true).text(authyoAIChatParams.i18n.submitting);

            $.ajax({
                url: authyoAIChatParams.leadRestUrl + 'submit-lead',
                method: 'POST',
                data: data,
                success: function (res) {
                    $form.remove();
                    if (res.success) {
                        self.addMessage(authyoAIChatParams.i18n.contact_submitted, 'bot');
                    } else {
                        self.addMessage(authyoAIChatParams.i18n.error, 'bot');
                    }
                    self.fallbackShown = false;
                },
                error: function () {
                    $btn.prop('disabled', false).text(authyoAIChatParams.i18n.submit);
                    self.addMessage(authyoAIChatParams.i18n.error, 'bot');
                }
            });
        },

        addMessage: function (text, sender) {
            var cssClass = sender === 'bot' ? 'bot' : 'user';
            var color = '';
            if (sender === 'user') {
                color = ' style="background-color:' + this.escAttr(authyoAIChatParams.themeColor || '#0073aa') + ';"';
            }
            var $msg = $('<div class="authyo-ai-msg ' + cssClass + '"' + color + '>' + this.formatMessage(text) + '</div>');
            $('#authyo-ai-messages').append($msg);
            this.scrollToBottom();
        },

        formatMessage: function (text) {
            // Escape HTML first
            text = this.escHtml(text);
            // Convert markdown-like formatting
            // Bold: **text** or __text__
            text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
            text = text.replace(/__(.*?)__/g, '<strong>$1</strong>');
            // Line breaks
            text = text.replace(/\n/g, '<br>');
            return text;
        },

        showTyping: function () {
            var $typing = $(
                '<div class="authyo-ai-typing" id="authyo-ai-typing">' +
                '  <span class="authyo-ai-typing-dot"></span>' +
                '  <span class="authyo-ai-typing-dot"></span>' +
                '  <span class="authyo-ai-typing-dot"></span>' +
                '</div>'
            );
            $('#authyo-ai-messages').append($typing);
            this.scrollToBottom();
        },

        hideTyping: function () {
            $('#authyo-ai-typing').remove();
        },

        setInputDisabled: function (disabled) {
            $('#authyo-ai-input').prop('disabled', disabled);
            $('#authyo-ai-input-form button[type="submit"]').prop('disabled', disabled);
        },

        scrollToBottom: function () {
            var msgs = document.getElementById('authyo-ai-messages');
            if (msgs) {
                msgs.scrollTop = msgs.scrollHeight;
            }
        },

        escHtml: function (str) {
            var div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        },

        escAttr: function (str) {
            return this.escHtml(str).replace(/"/g, '&quot;');
        }
    };

    $(document).ready(function () {
        AIChat.init();
    });

})(jQuery);
