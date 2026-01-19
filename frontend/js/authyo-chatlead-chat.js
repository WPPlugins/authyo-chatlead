(function ($) {
    'use strict';

    const App = {
        state: {
            step: 'init',
            data: {},
            config: [],
            countries: [],
            emailVerified: false,
            phoneVerified: false,
            fieldIndex: 0,
            currentField: null,
            selectedAuthWay: 'sms'
        },

        // Validation patterns
        patterns: {
            email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
            phone: /^\d+$/,
            name: /^[a-zA-Z\s'-]{2,}$/
        },

        init: function () {
            this.renderLauncher();
            this.fetchConfig();
            this.fetchCountries();
        },

        fetchConfig: function () {
            $.ajax({
                url: authyoChatLeadParams.restUrl + 'form-config',
                method: 'GET',
                success: (response) => {
                    this.state.config = response.fields || [];
                    this.state.successMessage = response.success_message || '';
                    // console.log('Authyo ChatLead: Form Config:', this.state.config);
                },
                error: () => {
                    // console.error('Authyo ChatLead: Failed to load form config');
                }
            });
        },

        fetchCountries: function () {
            $.getJSON(authyoChatLeadParams.countryListUrl, (data) => {
                this.state.countries = data.data || data || [];
            }).fail(() => {
                // console.error('Authyo ChatLead: Failed to load countries');
            });
        },

        renderLauncher: function () {
            const html = `
                <div class="authyo-chatlead-window" id="authyo-chatlead-window">
                    <div class="authyo-chatlead-header">
                        <span>${authyoChatLeadParams.widgetTitle || 'Chat With Us'}</span>
                        <span class="authyo-chatlead-close-btn" aria-label="Close chat" role="button" tabindex="0">&times;</span>
                    </div>
                    <div class="authyo-chatlead-messages" id="authyo-chatlead-messages" role="log" aria-live="polite"></div>
                    <div class="authyo-chatlead-input-area" id="authyo-chatlead-input-area">
                        <!-- Dynamic Input -->
                    </div>
                </div>
                <div class="authyo-chatlead-launcher" id="authyo-chatlead-launcher" role="button" aria-label="Open chat" tabindex="0">
                    <span>&#128172;</span>
                </div>
            `;
            $('#authyo-chatlead-widget').html(html);
            this.bindEvents();
        },

        bindEvents: function () {
            $('#authyo-chatlead-launcher, .authyo-chatlead-close-btn').on('click', () => {
                this.toggleChat();
            });

            // Keyboard accessibility
            $('#authyo-chatlead-launcher, .authyo-chatlead-close-btn').on('keypress', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.toggleChat();
                }
            });

            // ESC key to close
            $(document).on('keydown', (e) => {
                if (e.key === 'Escape' && $('#authyo-chatlead-window').hasClass('authyo-chatlead-open')) {
                    this.toggleChat();
                }
            });
        },

        toggleChat: function () {
            $('#authyo-chatlead-window').toggleClass('authyo-chatlead-open');
            if ($('#authyo-chatlead-window').hasClass('authyo-chatlead-open')) {
                if (this.state.step === 'init') {
                    this.startFlow();
                }
                // Focus first input when opening
                setTimeout(() => $('#authyo-chatlead-input-val').focus(), 100);
            }
        },

        addMessage: function (text, sender, isHtml = false) {
            const msgClass = sender === 'bot' ? 'bot' : 'user';
            const content = isHtml ? text : this.escapeHtml(text);
            $('#authyo-chatlead-messages').append(`<div class="authyo-chatlead-message ${msgClass}">${content}</div>`);
            this.scrollToBottom();
        },

        addVerificationBadge: function (type) {
            const badge = `<span class="authyo-chatlead-verified-badge">✓ ${type} verified</span>`;
            $('#authyo-chatlead-messages').append(`<div class="authyo-chatlead-message bot">${badge}</div>`);
            this.scrollToBottom();
        },

        scrollToBottom: function () {
            const msgs = document.getElementById('authyo-chatlead-messages');
            if (msgs) {
                msgs.scrollTop = msgs.scrollHeight;
            }
        },

        escapeHtml: function (text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        setLoading: function (isLoading) {
            const btn = $('#authyo-chatlead-input-area button');
            if (isLoading) {
                btn.html('<span class="authyo-chatlead-spinner"></span>').prop('disabled', true);
            } else {
                btn.text('Send').prop('disabled', false);
            }
        },

        showError: function (message) {
            $('#authyo-chatlead-error-msg').remove();
            $('#authyo-chatlead-input-area').append(`<div id="authyo-chatlead-error-msg" class="authyo-chatlead-error" role="alert">${this.escapeHtml(message)}</div>`);
            setTimeout(() => $('#authyo-chatlead-error-msg').fadeOut(() => $('#authyo-chatlead-error-msg').remove()), 5000);
        },

        startFlow: function () {
            this.state.step = 'flow';
            this.state.fieldIndex = 0;
            this.processNextField();
        },

        processNextField: function () {
            if (this.state.fieldIndex >= this.state.config.length) {
                this.submitLead();
                return;
            }

            const field = this.state.config[this.state.fieldIndex];
            this.state.currentField = field;

            const fieldType = field.type;
            const fieldLabel = field.label.toLowerCase();

            // More robust routing: Check type first, then fallback to label keywords
            if (fieldType === 'email') {
                this.askEmail(field);
            } else if (fieldLabel.includes('name')) {
                this.askName(field);
            } else if (fieldLabel.includes('phone') || fieldLabel.includes('mobile') || fieldLabel.includes('whatsapp')) {
                this.askPhone(field);
            } else if (fieldLabel.includes('message') || fieldType === 'textarea') {
                this.askMessage(field);
            } else if (fieldType === 'number') {
                this.askNumber(field);
            } else if (fieldLabel.includes('address')) {
                this.askAddress(field);
            } else {
                this.askGeneric(field);
            }
        },

        renderInput: function (html, callback) {
            // Add honeypot field for bot protection (caching compatible security)
            const honeypotHtml = '<input type="text" name="authyo_chatlead_hp" class="authyo-chatlead-hp" style="display:none !important;" tabindex="-1" autocomplete="off">';
            $('#authyo-chatlead-input-area').html(html);
            $('#authyo-chatlead-input-area form').prepend(honeypotHtml);

            $('#authyo-chatlead-input-area form').on('submit', (e) => {
                e.preventDefault();
                const val = $('#authyo-chatlead-input-val').val().trim();
                const hpVal = $('input[name="authyo_chatlead_hp"]').val();

                if (!val && this.state.currentField.required) {
                    this.showError('This field is required');
                    return;
                }

                // If honeypot is filled, it's likely a bot. We can ignore or let server handle.
                if (hpVal) {
                    // console.warn('Authyo ChatLead: Bot detected via honeypot');
                }

                callback(val);
            });
            setTimeout(() => $('#authyo-chatlead-input-val').focus(), 100);
        },

        // --- Field Handlers ---

        askName: function (field) {
            this.addMessage(field.bot_message || `What is your name?`, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="text" id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                           aria-label="Your name" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send name">Send</button>
                </form>
            `, (val) => {
                if (!this.patterns.name.test(val)) {
                    this.showError('Please enter a valid name (at least 2 characters)');
                    return;
                }
                this.addMessage(val, 'user');
                this.state.data.name = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        askEmail: function (field) {
            this.addMessage(field.bot_message || `What is your email address?`, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="email" id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                           aria-label="Your email" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send email">Send</button>
                </form>
            `, (val) => {
                if (!this.patterns.email.test(val)) {
                    this.showError('Please enter a valid email address');
                    return;
                }
                this.addMessage(val, 'user');
                this.state.data.email = val;

                if (field.verify_otp === false) {
                    this.state.emailVerified = true;
                    this.state.fieldIndex++;
                    this.processNextField();
                } else {
                    this.sendEmailOtp(val);
                }
            });
        },

        sendEmailOtp: function (email) {
            this.addMessage('Sending OTP to ' + email + '...', 'bot');
            this.setLoading(true);

            // console.log('Authyo ChatLead: Sending Email OTP request', { email: email });

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'send-email-otp',
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: { email: email },
                success: (res) => {
                    // console.log('Authyo ChatLead: Send Email OTP response', res);
                    this.setLoading(false);
                    if (res.success) {
                        this.addMessage('OTP sent! Please check your email.', 'bot');

                        // console.log('Authyo ChatLead: Extracting maskId from response', res);
                        // Robust maskId extraction
                        let maskId = null;
                        if (res.maskId) {
                            maskId = res.maskId;
                        } else if (res.data && res.data.results && res.data.results[0] && res.data.results[0].maskId) {
                            maskId = res.data.results[0].maskId;
                        } else if (res.data && res.data.data && res.data.data.results && res.data.data.results[0] && res.data.data.results[0].maskId) {
                            maskId = res.data.data.results[0].maskId;
                        } else if (res.data && res.data.maskId) {
                            maskId = res.data.maskId;
                        }

                        if (maskId) {
                            this.state.data.maskId = maskId;
                            // console.log('Authyo ChatLead: Stored maskId from response', maskId);
                        } else {
                            // console.warn('Authyo ChatLead: maskId NOT found in response object', res);
                        }
                        this.askOtp('email');
                    } else {
                        // console.warn('Authyo ChatLead: Send Email OTP failed with success:false', res);
                        this.showError('Error sending OTP. Please try again.');
                        this.addRetryButton(() => this.sendEmailOtp(email));
                    }
                },
                error: (xhr) => {
                    // console.error('Authyo ChatLead: Send Email OTP AJAX error', xhr);
                    this.setLoading(false);
                    const errorMsg = xhr.responseJSON?.message || 'Error sending OTP';
                    this.addMessage(errorMsg, 'bot');
                    this.addRetryButton(() => this.sendEmailOtp(email));
                }
            });
        },

        askOtp: function (type) {
            this.addMessage('Please enter the OTP sent to you.', 'bot');
            const showFallback = type === 'phone';
            this.renderInput(`
                <form id="authyo-chatlead-otp-form" style="display:flex; width:100%; gap:5px; flex-direction:column;">
                    <div style="display:flex; width:100%; gap:5px;">
                        <input type="text" id="authyo-chatlead-input-val" placeholder="123456" 
                               aria-label="OTP code" maxlength="6" required style="flex:1;">
                        <button type="submit" aria-label="Verify OTP">Verify</button>
                    </div>
                </form>
                ${showFallback ? `
                <div style="text-align:center; margin-top:5px;">
                    <button type="button" class="authyo-chatlead-fallback-btn" style="background:none; border:none; color:white; text-decoration:underline; cursor:pointer; font-size:12px;">Try another method</button>
                </div>
                ` : ''}
            `, (otp) => {
                if (!/^\d{4,6}$/.test(otp)) {
                    this.showError('Please enter a valid OTP (4-6 digits)');
                    return;
                }
                this.addMessage(otp, 'user');
                this.verifyOtp(type, otp);
            });

            if (showFallback) {
                $('.authyo-chatlead-fallback-btn').on('click', () => {
                    this.askAuthWay(this.state.currentField);
                });
            }
        },

        verifyOtp: function (type, otp) {
            const endpoint = type === 'email' ? 'verify-email-otp' : 'verify-phone-otp';
            const payload = { otp: otp };

            if (this.state.data.maskId) {
                payload.maskId = this.state.data.maskId;
            }

            if (type === 'email') {
                payload.email = this.state.data.email;
            } else {
                payload.phone = this.state.data.phone;
                payload.country_code = this.state.data.country_code;
                payload.auth_way = this.state.selectedAuthWay;
            }

            this.setLoading(true);
            // console.log('Authyo ChatLead: Sending Verify OTP request', { endpoint: endpoint, payload: payload });

            $.ajax({
                url: authyoChatLeadParams.restUrl + endpoint,
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: payload,
                success: (res) => {
                    // console.log('Authyo ChatLead: Verify OTP response', res);
                    this.setLoading(false);
                    if (res.success) {
                        if (type === 'email') {
                            this.state.emailVerified = true;
                            this.addVerificationBadge('Email');
                        } else {
                            this.state.phoneVerified = true;
                            this.addVerificationBadge('Phone');
                        }
                        this.state.fieldIndex++;
                        this.processNextField();
                    } else {
                        // console.warn('Authyo ChatLead: Verify OTP failed with success:false', res);
                        this.handleOtpError(type);
                    }
                },
                error: (xhr) => {
                    // console.error('Authyo ChatLead: Verify OTP AJAX error', xhr);
                    this.setLoading(false);
                    this.handleOtpError(type);
                }
            });
        },

        handleOtpError: function (type) {
            this.addMessage('The entered OTP is incorrect.', 'bot');
            const changeLabel = type === 'email' ? 'Change Email' : 'Change Phone Number';
            const isPhone = type === 'phone';

            $('#authyo-chatlead-input-area').html(`
                <div style="padding:10px; text-align:center; display:flex; flex-direction:column; gap:8px;">
                    <button class="authyo-chatlead-otp-retry-btn" style="background:#0073aa; color:white; border:none; padding:8px 15px; border-radius:4px; cursor:pointer;">Retry OTP</button>
                    ${isPhone ? `
                    <button class="authyo-chatlead-otp-method-btn" style="background:#f0f0f1; color:#2c3338; border:1px solid #c3c4c7; padding:8px 15px; border-radius:4px; cursor:pointer;">Try another method</button>
                    ` : ''}
                    <button class="authyo-chatlead-otp-change-btn" style="background:#f0f0f1; color:#2c3338; border:1px solid #c3c4c7; padding:8px 15px; border-radius:4px; cursor:pointer;">${changeLabel}</button>
                </div>
            `);

            $('.authyo-chatlead-otp-retry-btn').on('click', () => {
                this.askOtp(type);
            });

            if (isPhone) {
                $('.authyo-chatlead-otp-method-btn').on('click', () => {
                    this.askAuthWay(this.state.currentField);
                });
            }

            $('.authyo-chatlead-otp-change-btn').on('click', () => {
                if (type === 'email') {
                    this.askEmail(this.state.currentField);
                } else {
                    this.askPhone(this.state.currentField);
                }
            });
        },

        askPhone: function (field) {
            this.addMessage(field.bot_message || 'Please select your country.', 'bot');

            let options = '<option value="">Select Country</option>';
            this.state.countries.forEach(c => {
                const code = c.countryCode || c.dial_code || '';
                options += `<option value="${code}" data-name="${c.name}">${c.name} (${code})</option>`;
            });

            $('#authyo-chatlead-input-area').html(`
                <form style="display:flex; width:100%; gap:5px;">
                    <select id="authyo-chatlead-input-country" aria-label="Select country" required>${options}</select>
                    <button type="submit" aria-label="Next">Next</button>
                </form>
            `);

            $('#authyo-chatlead-input-area form').on('submit', (e) => {
                e.preventDefault();
                const dialCode = $('#authyo-chatlead-input-country').val();
                const countryName = $('#authyo-chatlead-input-country option:selected').data('name');

                if (!dialCode) {
                    this.showError('Please select a country');
                    return;
                }

                this.state.data.country_code = dialCode;
                this.state.data.country_name = countryName;
                this.addMessage(`Selected: ${countryName} (${dialCode})`, 'user');
                this.askPhoneNumber(field);
            });

            setTimeout(() => $('#authyo-chatlead-input-country').focus(), 100);
        },

        askPhoneNumber: function (field) {
            this.addMessage(field.bot_message || 'Please enter your phone number (without country code).', 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="tel" id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                           aria-label="Phone number" required>
                    <button type="submit" aria-label="Send OTP">Send OTP</button>
                </form>
            `, (phone) => {
                if (!this.patterns.phone.test(phone)) {
                    this.showError('Please enter a valid phone number (digits only)');
                    return;
                }
                this.state.data.phone = phone;

                if (field.verify_otp === false) {
                    this.state.phoneVerified = true;
                    this.state.fieldIndex++;
                    this.processNextField();
                } else {
                    this.askAuthWay(field);
                }
            });
        },

        askAuthWay: function (field) {
            this.addMessage('How would you like to receive your OTP?', 'bot');
            this.renderInput(`
                <div style="display:flex; flex-direction:column; gap:5px; width:100%;">
                    <button class="authyo-chatlead-method-btn" data-way="whatsapp" style="background:#25D366; color:white;">WhatsApp</button>
                    <button class="authyo-chatlead-method-btn" data-way="sms" style="background:#0073aa; color:white;">SMS</button>
                    <button class="authyo-chatlead-method-btn" data-way="voicecall" style="background:#4CAF50; color:white;">Voice Call</button>
                </div>
            `, null);

            $('.authyo-chatlead-method-btn').on('click', (e) => {
                const way = $(e.currentTarget).data('way');
                this.state.selectedAuthWay = way;
                this.addMessage(way.charAt(0).toUpperCase() + way.slice(1), 'user');
                this.sendPhoneOtp(this.state.data.phone);
            });
        },

        sendPhoneOtp: function (phone) {
            this.addMessage(`Sending OTP via ${this.state.selectedAuthWay.toUpperCase()}...`, 'bot');
            this.setLoading(true);

            const payload = {
                phone: phone,
                country_code: this.state.data.country_code,
                auth_way: this.state.selectedAuthWay
            };
            // console.log('Authyo ChatLead: Sending Phone OTP request', payload);

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'send-phone-otp',
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: payload,
                success: (res) => {
                    // console.log('Authyo ChatLead: Send Phone OTP response', res);
                    this.setLoading(false);
                    if (res.success) {
                        this.addMessage('OTP sent! Please check your phone.', 'bot');

                        // console.log('Authyo ChatLead: Extracting maskId from response', res);
                        // Robust maskId extraction
                        let maskId = null;
                        if (res.maskId) {
                            maskId = res.maskId;
                        } else if (res.data && res.data.results && res.data.results[0] && res.data.results[0].maskId) {
                            maskId = res.data.results[0].maskId;
                        } else if (res.data && res.data.data && res.data.data.results && res.data.data.results[0] && res.data.data.results[0].maskId) {
                            maskId = res.data.data.results[0].maskId;
                        } else if (res.data && res.data.maskId) {
                            maskId = res.data.maskId;
                        }

                        if (maskId) {
                            this.state.data.maskId = maskId;
                            // console.log('Authyo ChatLead: Stored maskId from response', maskId);
                        } else {
                            // console.warn('Authyo ChatLead: maskId NOT found in response object', res);
                        }
                        this.askOtp('phone');
                    } else {
                        // console.warn('Authyo ChatLead: Send Phone OTP failed with success:false', res);
                        this.showError('Error sending OTP. Please try again.');
                        this.addRetryButton(() => this.sendPhoneOtp(phone));
                    }
                },
                error: (xhr) => {
                    // console.error('Authyo ChatLead: Send Phone OTP AJAX error', xhr);
                    this.setLoading(false);
                    const errorMsg = xhr.responseJSON?.message || 'Error sending OTP';
                    this.addMessage(errorMsg, 'bot');
                    this.addRetryButton(() => this.sendPhoneOtp(phone));
                }
            });
        },

        askMessage: function (field) {
            this.addMessage(field.bot_message || field.label || 'How can we help you?', 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <textarea id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                               aria-label="Your message" rows="2" ${field.required ? 'required' : ''}></textarea>
                    <button type="submit" aria-label="Send message">Send</button>
                </form>
            `, (val) => {
                this.addMessage(val, 'user');
                this.state.data.message = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        askNumber: function (field) {
            this.addMessage(field.bot_message || field.label, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="number" id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                           aria-label="${field.label}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send">Send</button>
                </form>
            `, (val) => {
                this.addMessage(val, 'user');
                if (!this.state.data.meta) this.state.data.meta = {};
                this.state.data.meta[field.label] = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        askAddress: function (field) {
            this.addMessage(field.bot_message || field.label, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <textarea id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                               aria-label="${field.label}" rows="2" ${field.required ? 'required' : ''}></textarea>
                    <button type="submit" aria-label="Send">Send</button>
                </form>
            `, (val) => {
                this.addMessage(val, 'user');
                if (!this.state.data.meta) this.state.data.meta = {};
                this.state.data.meta[field.label] = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        askGeneric: function (field) {
            this.addMessage(field.bot_message || field.label, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="text" id="authyo-chatlead-input-val" placeholder="${field.placeholder}" 
                           aria-label="${field.label}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send">Send</button>
                </form>
            `, (val) => {
                this.addMessage(val, 'user');
                if (!this.state.data.meta) this.state.data.meta = {};
                this.state.data.meta[field.label] = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        addRetryButton: function (callback) {
            $('#authyo-chatlead-input-area').html(`
                <div style="padding:10px; text-align:center;">
                    <button class="authyo-chatlead-retry-btn" aria-label="Retry">Retry</button>
                </div>
            `);
            $('.authyo-chatlead-retry-btn').on('click', callback);
        },

        submitLead: function () {
            this.addMessage('Submitting your details...', 'bot');

            // Safety check: ensure name and email are present at top level.
            // If missing (due to custom labels), search in meta.
            const data = { ...this.state.data };
            if (!data.name && data.meta) {
                for (let key in data.meta) {
                    if (key.toLowerCase().includes('name')) {
                        data.name = data.meta[key];
                        break;
                    }
                }
            }
            if (!data.email && data.meta) {
                for (let key in data.meta) {
                    if (key.toLowerCase().includes('email') || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.meta[key])) {
                        data.email = data.meta[key];
                        break;
                    }
                }
            }

            // Include honeypot value in submission
            data.authyo_chatlead_hp = $('input[name="authyo_chatlead_hp"]').val();

            // console.log('Authyo ChatLead: Submitting lead payload', data);

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'submit-lead',
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: data,
                success: (res) => {
                    // console.log('Authyo ChatLead: Submit lead response', res);
                    this.setLoading(false);
                    if (res.success) {
                        const successMsg = this.state.successMessage || 'Thank you! We will contact you soon. 🎉';
                        this.addMessage(successMsg, 'bot');
                        $('#authyo-chatlead-input-area').html('<div style="padding:10px; text-align:center; color:#0073aa; font-weight:bold;">✓ Completed</div>');
                    } else {
                        this.showError('Submission failed. Please try again.');
                        this.addRetryButton(() => this.submitLead());
                    }
                },
                error: (xhr) => {
                    this.setLoading(false);
                    const errorMsg = xhr.responseJSON?.message || 'Submission failed';
                    this.addMessage(errorMsg, 'bot');
                    this.addRetryButton(() => this.submitLead());
                }
            });
        }
    };

    $(document).ready(() => {
        if ($('#authyo-chatlead-widget').length) {
            App.init();
        }
    });

})(jQuery);
