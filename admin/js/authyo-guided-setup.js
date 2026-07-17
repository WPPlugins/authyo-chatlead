/**
 * Authyo Guided Setup Popup
 * Step-by-step wizard controller with dynamic step skipping and per-step saves.
 */
(function ($) {
    'use strict';

    var GS = {
        // All possible steps in order
        allSteps: [1, 2, 3, 4, 5, 6, 7, 8],
        // Steps that apply to the current mode
        activeSteps: [],
        // Current position index within activeSteps
        currentIndex: 0,
        // Collected data across steps
        data: {},
        // Steps that have been saved
        savedSteps: {},

        init: function () {
            this.recalcSteps(authyoGuidedSetup.currentMode || 'unified');
            this.bindEvents();
        },

        // ===== Step Calculation =====

        recalcSteps: function (mode) {
            if (mode === 'ai_only') {
                this.activeSteps = [1, 2, 3, 7, 8]; // skip OTP (4), Lead Form (5), Email (6)
            } else if (mode === 'lead_only') {
                this.activeSteps = [1, 4, 5, 6, 7, 8]; // skip AI (2) + KB (3)
            } else {
                this.activeSteps = [1, 2, 3, 4, 5, 6, 7, 8]; // unified = all
            }
            this.buildProgress();
        },

        // ===== Progress Bar =====

        buildProgress: function () {
            var $prog = $('#authyo-gs-progress');
            $prog.empty();
            var self = this;
            this.activeSteps.forEach(function (step, idx) {
                var dotClass = 'authyo-gs-progress-dot';
                if (idx < self.currentIndex) dotClass += ' done';
                else if (idx === self.currentIndex) dotClass += ' active';
                $prog.append('<div class="' + dotClass + '">' + (idx + 1) + '</div>');
                if (idx < self.activeSteps.length - 1) {
                    var lineClass = 'authyo-gs-progress-line';
                    if (idx < self.currentIndex) lineClass += ' done';
                    $prog.append('<div class="' + lineClass + '"></div>');
                }
            });
        },

        updateProgress: function () {
            var self = this;
            $('#authyo-gs-progress').find('.authyo-gs-progress-dot').each(function (idx) {
                $(this).removeClass('active done');
                if (idx < self.currentIndex) $(this).addClass('done').html('&#10003;');
                else if (idx === self.currentIndex) $(this).addClass('active').text(idx + 1);
                else $(this).text(idx + 1);
            });
            $('#authyo-gs-progress').find('.authyo-gs-progress-line').each(function (idx) {
                $(this).toggleClass('done', idx < self.currentIndex);
            });
        },

        // ===== Navigation =====

        currentStep: function () {
            return this.activeSteps[this.currentIndex];
        },

        showStep: function (stepNum) {
            // Hide all steps
            $('.authyo-gs-step').hide();
            // Show target
            var $target = $('.authyo-gs-step[data-step="' + stepNum + '"]');
            $target.css({ display: 'block', animation: 'none' });
            // Trigger reflow for animation
            $target[0].offsetHeight;
            $target.css({ animation: 'authyoGsStepIn 0.35s ease' });
            // Clear errors
            this.clearError(stepNum);
            // Update progress
            this.updateProgress();
        },

        goNext: function () {
            var self = this;
            var step = this.currentStep();

            // Validate
            if (!this.validate(step)) return;

            // Save the current step
            this.saveStep(step, function () {
                if (self.currentIndex < self.activeSteps.length - 1) {
                    self.currentIndex++;
                    self.showStep(self.currentStep());

                    // If entering review step, build summary
                    if (self.currentStep() === 8) self.buildSummary();
                }
            });
        },

        goBack: function () {
            if (this.currentIndex > 0) {
                this.currentIndex--;
                this.showStep(this.currentStep());
            }
        },

        skipStep: function () {
            if (this.currentIndex < this.activeSteps.length - 1) {
                this.currentIndex++;
                this.showStep(this.currentStep());
                if (this.currentStep() === 8) this.buildSummary();
            }
        },

        // ===== Validation =====

        validate: function (step) {
            switch (step) {
                case 1:
                    if (!$('input[name="gs_mode"]:checked').val()) {
                        this.showError(1, authyoGuidedSetup.i18n.select_mode);
                        return false;
                    }
                    return true;
                case 2:
                    if (!$('input[name="gs_provider"]:checked').val()) {
                        this.showError(2, authyoGuidedSetup.i18n.select_provider);
                        return false;
                    }
                    if (!$('#authyo-gs-api-key').val() && !authyoGuidedSetup.hasApiKey) {
                        this.showError(2, authyoGuidedSetup.i18n.enter_api_key);
                        return false;
                    }
                    return true;
                default:
                    return true;
            }
        },

        showError: function (step, msg) {
            $('#authyo-gs-err-' + step).text(msg);
        },
        clearError: function (step) {
            $('#authyo-gs-err-' + step).text('');
        },

        // ===== Save Step via AJAX =====

        saveStep: function (step, callback) {
            // Step 4: if credentials were already saved via the Save button, skip re-saving
            if (step === 4 && this.savedSteps[4]) {
                if (callback) callback();
                return;
            }

            var payload = { action: 'authyo_guided_setup_save', nonce: authyoGuidedSetup.nonce, step: step };

            switch (step) {
                case 1:
                    var mode = $('input[name="gs_mode"]:checked').val();
                    payload.mode = mode;
                    // Recalculate steps if mode changed
                    this.recalcSteps(mode);
                    // Keep currentIndex at 0 since we're on step 1
                    this.currentIndex = 0;
                    break;
                case 2:
                    payload.provider = $('input[name="gs_provider"]:checked').val();
                    payload.model = $('#authyo-gs-model').val() || '';
                    payload.api_key = $('#authyo-gs-api-key').val() || '';
                    break;
                case 3:
                    var activeTab = $('.authyo-gs-tab.active').data('tab');
                    payload.kb_type = activeTab === 'url' ? 'url' : 'text';
                    payload.kb_title = $('#authyo-gs-kb-title').val() || '';
                    payload.kb_text = $('#authyo-gs-kb-text').val() || '';
                    payload.kb_url = $('#authyo-gs-kb-url').val() || '';
                    break;
                case 4:
                    payload.app_id = $('#authyo-gs-app-id').val() || '';
                    payload.client_id = $('#authyo-gs-client-id').val() || '';
                    payload.client_secret = $('#authyo-gs-client-secret').val() || '';
                    break;
                case 5:
                    payload.fields = JSON.stringify(this.collectFields());
                    break;
                case 6:
                    payload.enable_email = $('#authyo-gs-enable-email').is(':checked') ? 1 : 0;
                    payload.email_to = $('#authyo-gs-email-to').val() || '';
                    payload.email_from = $('#authyo-gs-email-from').val() || '';
                    payload.email_subject = $('#authyo-gs-email-subject').val() || '';
                    break;
                case 7:
                    payload.widget_title = $('#authyo-gs-widget-title').val() || '';
                    payload.welcome_msg = $('#authyo-gs-welcome-msg').val() || '';
                    payload.theme_color = $('#authyo-gs-color').val() || '';
                    payload.position = $('#authyo-gs-position').val() || 'bottom-right';
                    break;
                case 8:
                    payload.enable_widget = $('#authyo-gs-enable-widget').is(':checked') ? 1 : 0;
                    break;
            }

            var self = this;
            var $nextBtn = $('.authyo-gs-step[data-step="' + step + '"] .authyo-gs-btn-next, #authyo-gs-finish');
            $nextBtn.prop('disabled', true).text(authyoGuidedSetup.i18n.saving);

            $.post(authyoGuidedSetup.ajaxUrl, payload, function (res) {
                $nextBtn.prop('disabled', false);
                self.restoreButtonText($nextBtn, step);

                if (res.success) {
                    self.savedSteps[step] = true;
                    if (callback) callback();
                } else {
                    self.showError(step, (res.data && res.data.message) || authyoGuidedSetup.i18n.error);
                }
            }).fail(function () {
                $nextBtn.prop('disabled', false);
                self.restoreButtonText($nextBtn, step);
                self.showError(step, authyoGuidedSetup.i18n.error);
            });
        },

        restoreButtonText: function ($btn, step) {
            if (step === 8) {
                $btn.html(authyoGuidedSetup.i18n.finish_msg ? 'Finish Setup &#10003;' : 'Finish Setup &#10003;');
            } else {
                $btn.html('Next &rarr;');
            }
        },

        // ===== Collect Form Fields (Step 5) =====

        collectFields: function () {
            var fields = [];
            $('.authyo-gs-field-row').each(function () {
                var $row = $(this);
                fields.push({
                    label: $row.find('.authyo-gs-field-label').text(),
                    type: $row.find('.authyo-gs-field-type').text(),
                    enabled: $row.find('.authyo-gs-field-enabled').is(':checked'),
                    required: true,
                    verify_otp: $row.find('.authyo-gs-field-otp').length ? $row.find('.authyo-gs-field-otp').is(':checked') : false,
                    placeholder: ''
                });
            });
            return fields;
        },

        // ===== Build Summary (Step 7) =====

        buildSummary: function () {
            var mode = $('input[name="gs_mode"]:checked').val() || authyoGuidedSetup.currentMode;
            var modeLabels = { unified: 'Unified (AI + Leads)', ai_only: 'AI Only', lead_only: 'Lead Only' };
            var provider = $('input[name="gs_provider"]:checked').val() || authyoGuidedSetup.currentProvider || '';
            var providerNames = {};
            $.each(authyoGuidedSetup.providers, function (k, v) { providerNames[k] = v.name; });

            var rows = [];
            rows.push(this.summaryRow('Chat Mode', modeLabels[mode] || mode, true));

            if (mode !== 'lead_only') {
                rows.push(this.summaryRow('AI Provider', providerNames[provider] || provider || null));
                rows.push(this.summaryRow('API Key', ($('#authyo-gs-api-key').val() || authyoGuidedSetup.hasApiKey) ? 'Configured' : null));
            }
            if (mode !== 'ai_only') {
                var hasOtp = $('#authyo-gs-app-id').val() || authyoGuidedSetup.hasOtpCreds;
                rows.push(this.summaryRow('OTP Credentials', hasOtp ? 'Configured' : null));
                var enabledFields = [];
                $('.authyo-gs-field-row').each(function () {
                    if ($(this).find('.authyo-gs-field-enabled').is(':checked')) {
                        enabledFields.push($(this).find('.authyo-gs-field-label').text());
                    }
                });
                rows.push(this.summaryRow('Lead Fields', enabledFields.length ? enabledFields.join(', ') : null));
            }
            // Email notifications
            if (mode !== 'ai_only') {
                var emailOn = $('#authyo-gs-enable-email').is(':checked');
                rows.push(this.summaryRow('Email Notifications', emailOn ? ('Enabled — ' + ($('#authyo-gs-email-to').val() || 'admin')) : 'Disabled'));
            }

            rows.push(this.summaryRow('Widget Title', $('#authyo-gs-widget-title').val() || null));
            rows.push(this.summaryRow('Theme Color', '<span style="display:inline-block;width:14px;height:14px;border-radius:3px;background:' + ($('#authyo-gs-color').val() || '#0073aa') + ';vertical-align:middle;margin-right:6px;"></span>' + ($('#authyo-gs-color').val() || '#0073aa'), true));

            $('#authyo-gs-summary').html(rows.join(''));
        },

        summaryRow: function (label, value, isHtml) {
            var valClass = value ? 'set' : 'not-set';
            var display = value || 'Not set';
            if (isHtml) {
                return '<div class="authyo-gs-summary-row"><span class="authyo-gs-summary-label">' + label + '</span><span class="authyo-gs-summary-value ' + valClass + '">' + display + '</span></div>';
            }
            return '<div class="authyo-gs-summary-row"><span class="authyo-gs-summary-label">' + this.esc(label) + '</span><span class="authyo-gs-summary-value ' + valClass + '">' + this.esc(display) + '</span></div>';
        },

        esc: function (s) {
            return $('<div>').text(String(s || '')).html();
        },

        // ===== Provider / Model Logic =====

        onProviderChange: function () {
            var prov = $('input[name="gs_provider"]:checked').val();
            if (!prov) {
                $('#authyo-gs-model-row').hide();
                $('#authyo-gs-provider-link').html('');
                return;
            }

            // Show model dropdown
            var models = authyoGuidedSetup.models[prov] || {};
            var $sel = $('#authyo-gs-model').empty();
            var currentModel = authyoGuidedSetup.currentModel;
            $.each(models, function (id, name) {
                $sel.append('<option value="' + id + '"' + (id === currentModel ? ' selected' : '') + '>' + GS.esc(name) + '</option>');
            });
            $('#authyo-gs-model-row').show();

            // Show provider link
            var info = authyoGuidedSetup.providers[prov];
            if (info && info.link) {
                $('#authyo-gs-provider-link').html(
                    'Get your key from <a href="' + info.link + '" target="_blank" rel="noopener">' + GS.esc(info.name) + ' Dashboard</a>'
                );
            }
        },

        // ===== Test Connection =====

        testConnection: function () {
            var prov = $('input[name="gs_provider"]:checked').val();
            var key = $('#authyo-gs-api-key').val();
            var model = $('#authyo-gs-model').val();

            if (!key) {
                $('#authyo-gs-test-result').removeClass('success error').addClass('error').text(authyoGuidedSetup.i18n.enter_api_key);
                return;
            }

            var $btn = $('#authyo-gs-test-btn');
            var $res = $('#authyo-gs-test-result');
            $btn.prop('disabled', true).text(authyoGuidedSetup.i18n.testing);
            $res.removeClass('success error').text('');

            $.post(authyoGuidedSetup.ajaxUrl, {
                action: 'authyo_guided_setup_test',
                nonce: authyoGuidedSetup.nonce,
                provider: prov,
                api_key: key,
                model: model
            }, function (res) {
                $btn.prop('disabled', false).text('Test Connection');
                if (res.success) {
                    $res.addClass('success').text(res.data.message || authyoGuidedSetup.i18n.test_ok);
                } else {
                    $res.addClass('error').text((res.data && res.data.message) || authyoGuidedSetup.i18n.test_fail);
                }
            }).fail(function () {
                $btn.prop('disabled', false).text('Test Connection');
                $res.addClass('error').text(authyoGuidedSetup.i18n.test_fail);
            });
        },

        // ===== Step 4: OTP Credential Save + Test =====

        // Internal state for OTP test
        _otpMaskId: null,
        _otpTestEmail: '',

        saveOtpCredentials: function () {
            var $btn = $('#authyo-gs-otp-save-btn');
            var $res = $('#authyo-gs-otp-save-result');

            $btn.prop('disabled', true).text(authyoGuidedSetup.i18n.saving);
            $res.removeClass('success error').text('');

            // Save via our existing step 4 handler
            $.post(authyoGuidedSetup.ajaxUrl, {
                action: 'authyo_guided_setup_save',
                nonce: authyoGuidedSetup.nonce,
                step: 4,
                app_id: $('#authyo-gs-app-id').val() || '',
                client_id: $('#authyo-gs-client-id').val() || '',
                client_secret: $('#authyo-gs-client-secret').val() || ''
            }, function (res) {
                $btn.prop('disabled', false).text('Save Credentials');
                if (res.success) {
                    $res.addClass('success').html('&#10003; ' + authyoGuidedSetup.i18n.saved);
                    GS.savedSteps[4] = true;
                    // Show the test OTP section
                    $('#authyo-gs-otp-test-section').slideDown(300);
                } else {
                    $res.addClass('error').text((res.data && res.data.message) || authyoGuidedSetup.i18n.error);
                }
            }).fail(function () {
                $btn.prop('disabled', false).text('Save Credentials');
                $res.addClass('error').text(authyoGuidedSetup.i18n.error);
            });
        },

        testSendOtp: function () {
            var email = $('#authyo-gs-otp-test-email').val();
            if (!email || email.indexOf('@') === -1) {
                $('#authyo-gs-otp-send-result').removeClass('success').addClass('error').text('Please enter a valid email.');
                return;
            }

            var $btn = $('#authyo-gs-otp-send-btn');
            var $res = $('#authyo-gs-otp-send-result');
            this._otpTestEmail = email;

            $btn.prop('disabled', true).text('Sending...');
            $res.removeClass('success error').text('');

            var self = this;
            $.ajax({
                url: authyoGuidedSetup.restUrl + 'send-email-otp',
                method: 'POST',
                data: { email: email },
                success: function (res) {
                    $btn.prop('disabled', false).text('Test Send OTP');
                    if (res.success) {
                        self._otpMaskId = res.maskId || null;
                        $res.addClass('success').text('OTP sent! Check your email.');
                        // Show verify section
                        $('#authyo-gs-otp-verify-row').slideDown(300);
                        $('#authyo-gs-otp-code').focus();
                    } else {
                        $res.addClass('error').text(res.message || 'Failed to send OTP.');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text('Test Send OTP');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to send OTP.';
                    $res.addClass('error').text(msg);
                }
            });
        },

        testVerifyOtp: function () {
            var otp = $('#authyo-gs-otp-code').val();
            if (!otp || !/^\d{4,6}$/.test(otp)) {
                $('#authyo-gs-otp-verify-result').removeClass('success').addClass('error').text('Enter a valid OTP (4-6 digits).');
                return;
            }

            var $btn = $('#authyo-gs-otp-verify-btn');
            var $res = $('#authyo-gs-otp-verify-result');

            $btn.prop('disabled', true).text('Verifying...');
            $res.removeClass('success error').text('');

            var self = this;
            $.ajax({
                url: authyoGuidedSetup.restUrl + 'verify-email-otp',
                method: 'POST',
                data: {
                    email: this._otpTestEmail,
                    otp: otp,
                    maskId: this._otpMaskId || ''
                },
                success: function (res) {
                    $btn.prop('disabled', false).text('Verify OTP');
                    if (res.success) {
                        // Replace the entire test section with a success badge
                        $('#authyo-gs-otp-test-section').html(
                            '<div class="authyo-gs-divider"></div>' +
                            '<div class="authyo-gs-otp-verified-badge">&#10003; OTP Verified — Credentials are working correctly!</div>'
                        );
                    } else {
                        $res.addClass('error').text(res.message || 'Invalid OTP. Please try again.');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text('Verify OTP');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Verification failed.';
                    $res.addClass('error').text(msg);
                }
            });
        },

        // ===== Finish =====

        finishSetup: function () {
            var self = this;
            this.saveStep(8, function () {
                // Show success screen
                $('.authyo-gs-step').hide();
                $('.authyo-gs-step[data-step="done"]').show();
                // Update progress to all done
                $('#authyo-gs-progress').find('.authyo-gs-progress-dot').removeClass('active').addClass('done').html('&#10003;');
                $('#authyo-gs-progress').find('.authyo-gs-progress-line').addClass('done');
            });
        },

        // ===== Open / Close =====

        open: function () {
            this.currentIndex = 0;
            this.showStep(this.activeSteps[0]);
            this.buildProgress();
            $('#authyo-gs-overlay').fadeIn(200);
            $('body').css('overflow', 'hidden');
        },

        close: function () {
            $('#authyo-gs-overlay').fadeOut(200);
            $('body').css('overflow', '');
            // Reload dashboard to reflect saved changes
            if (Object.keys(this.savedSteps).length > 0) {
                window.location.reload();
            }
        },

        // ===== Event Bindings =====

        bindEvents: function () {
            var self = this;

            // Open
            $(document).on('click', '#authyo-open-guided-setup', function () { self.open(); });

            // Close
            $(document).on('click', '.authyo-gs-close', function () { self.close(); });
            $(document).on('click', '.authyo-gs-overlay', function (e) {
                if ($(e.target).hasClass('authyo-gs-overlay')) self.close();
            });
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && $('#authyo-gs-overlay').is(':visible')) self.close();
            });

            // Navigation
            $(document).on('click', '.authyo-gs-btn-next', function () { self.goNext(); });
            $(document).on('click', '.authyo-gs-btn-back', function () { self.goBack(); });
            $(document).on('click', '.authyo-gs-btn-skip', function () { self.skipStep(); });

            // Finish
            $(document).on('click', '#authyo-gs-finish', function () { self.finishSetup(); });

            // Mode change (step 1)
            $(document).on('change', 'input[name="gs_mode"]', function () {
                self.clearError(1);
            });

            // Provider change (step 2)
            $(document).on('change', 'input[name="gs_provider"]', function () {
                self.onProviderChange();
                self.clearError(2);
            });

            // Toggle API key visibility
            $(document).on('click', '#authyo-gs-toggle-key', function () {
                var $input = $('#authyo-gs-api-key');
                if ($input.attr('type') === 'password') {
                    $input.attr('type', 'text');
                    $(this).text('Hide');
                } else {
                    $input.attr('type', 'password');
                    $(this).text('Show');
                }
            });

            // Test connection
            $(document).on('click', '#authyo-gs-test-btn', function () { self.testConnection(); });

            // KB tabs
            $(document).on('click', '.authyo-gs-tab', function () {
                var tab = $(this).data('tab');
                $('.authyo-gs-tab').removeClass('active');
                $(this).addClass('active');
                $('.authyo-gs-tab-panel').removeClass('active').hide();
                $('.authyo-gs-tab-panel[data-panel="' + tab + '"]').addClass('active').show();
            });

            // ===== Step 4: OTP Save + Test Flow =====

            // Save OTP credentials
            $(document).on('click', '#authyo-gs-otp-save-btn', function () { self.saveOtpCredentials(); });
            // Test Send OTP
            $(document).on('click', '#authyo-gs-otp-send-btn', function () { self.testSendOtp(); });
            // Verify OTP
            $(document).on('click', '#authyo-gs-otp-verify-btn', function () { self.testVerifyOtp(); });

            // Email toggle: show/hide fields
            $(document).on('change', '#authyo-gs-enable-email', function () {
                $('#authyo-gs-email-fields').toggle($(this).is(':checked'));
            });
            // Init email fields visibility
            if (!$('#authyo-gs-enable-email').is(':checked')) {
                $('#authyo-gs-email-fields').hide();
            }

            // Color picker label sync
            $(document).on('input', '#authyo-gs-color', function () {
                $('#authyo-gs-color-label').text($(this).val());
            });

            // Initialize provider UI if already selected
            if (authyoGuidedSetup.currentProvider) {
                this.onProviderChange();
            }
        }
    };

    $(document).ready(function () {
        if ($('#authyo-gs-overlay').length) {
            GS.init();
        }
    });

})(jQuery);
