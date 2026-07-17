(function ($) {
    'use strict';

    // Version banner removed for production.

    function escAttr(s) {
        return $('<div>').text(String(s || '')).html().replace(/"/g, '&quot;');
    }

    var Unified = {

        // ===== State =====
        state: {
            mode: 'ai',          // 'ai' | 'lead_capture' | 'completed'
            chatOpen: false,
            history: [],         // [{role, content}, ...]
            isSending: false,
            leadData: {},
            leadConfig: [],
            leadFieldIndex: 0,
            currentField: null,
            countries: [],
            emailVerified: false,
            phoneVerified: false,
            selectedAuthWay: 'sms',
            fallbackCount: 0,
            leadContext: '',      // What the visitor asked before fallback
            successMessage: ''
        },

        patterns: {
            email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
            phone: /^\d+$/,
            name: /^.{2,}$/       // Accept any 2+ character name (international friendly)
        },

        // ===== Init =====
        init: function () {
            if (!$('#authyo-ai-chat-widget').length) return;

            this.loadSessionState();
            this.loadSoundPreference();
            this.render();
            this.bindEvents();
            this.fetchFormConfig();
            this.initProactiveTriggers();
            this.bindScrollWalk();
        },

        // ===== Chat Persistence (localStorage - survives refresh, tab close, connection loss) =====
        storageKey: 'authyo_unified_chat_' + (window.location.hostname || 'local'),

        loadSessionState: function () {
            try {
                var saved = localStorage.getItem(this.storageKey);
                if (saved) {
                    var parsed = JSON.parse(saved);

                    // Check if saved data is stale (older than 24 hours)
                    if (parsed.savedAt && (Date.now() - parsed.savedAt) > 86400000) {
                        localStorage.removeItem(this.storageKey);
                        return;
                    }

                    if (Array.isArray(parsed.history)) this.state.history = parsed.history;
                    if (parsed.leadData && typeof parsed.leadData === 'object') this.state.leadData = parsed.leadData;
                    if (typeof parsed.leadFieldIndex === 'number') this.state.leadFieldIndex = parsed.leadFieldIndex;
                    if (parsed.sessionId) this._sessionId = parsed.sessionId;
                    // Only restore lead_capture mode if we have meaningful data
                    if (parsed.mode === 'lead_capture' && parsed.leadData && Object.keys(parsed.leadData).length > 0) {
                        this.state.mode = parsed.mode;
                    } else if (parsed.mode === 'ai') {
                        this.state.mode = 'ai';
                    }
                }
            } catch (e) { /* localStorage unavailable or corrupted */ }
        },

        saveSessionState: function () {
            try {
                localStorage.setItem(this.storageKey, JSON.stringify({
                    history: this.state.history.slice(-30),
                    leadData: this.state.leadData,
                    leadFieldIndex: this.state.leadFieldIndex,
                    mode: this.state.mode,
                    sessionId: this.getSessionId(),
                    savedAt: Date.now()
                }));
            } catch (e) { /* localStorage unavailable */ }

            // Also save conversation to server for admin viewing
            this.saveToServer();
        },

        saveToServer: function () {
            if (this.state.history.length < 2) return; // Don't save empty chats
            // Debounce: only save every 5 seconds max
            if (this._saveTimer) clearTimeout(this._saveTimer);
            var self = this;
            this._saveTimer = setTimeout(function () {
                self._doSaveToServer();
            }, 5000);
        },

        // Immediately flush any pending save (used on chat close / page unload)
        flushSaveToServer: function () {
            if (this._saveTimer) {
                clearTimeout(this._saveTimer);
                this._saveTimer = null;
            }
            this._doSaveToServer();
        },

        // Actual save request
        _doSaveToServer: function () {
            if (this.state.history.length < 2) return;
            var data = JSON.stringify({
                session_id: this.getSessionId(),
                messages: this.state.history.slice(-30),
                has_fallback: this.state.fallbackCount > 0 ? 1 : 0
            });
            // Use sendBeacon for page unload reliability, fallback to AJAX
            if (navigator.sendBeacon) {
                navigator.sendBeacon(
                    authyoUnifiedParams.restUrl + 'log',
                    new Blob([data], { type: 'application/json' })
                );
            }
        },

        // ===== Fetch Form Config =====
        fetchFormConfig: function () {
            var self = this;
            var formSource = authyoUnifiedParams.formSource || 'builtin';

            if (formSource !== 'builtin') {
                // Load external form config (CF7 / WPForms)
                $.ajax({
                    url: authyoUnifiedParams.restUrl + 'form-config-external',
                    method: 'GET',
                    success: function (res) {
                        if (res.success && res.fields && res.fields.length > 0) {
                            self.state.leadConfig = res.fields;
                            self.state.successMessage = '';
                        } else {
                            // Fallback to built-in form config
                            self.fetchBuiltinFormConfig();
                        }
                    },
                    error: function () {
                        self.fetchBuiltinFormConfig();
                    }
                });
            } else {
                this.fetchBuiltinFormConfig();
            }
        },

        fetchBuiltinFormConfig: function () {
            var self = this;
            $.ajax({
                url: authyoUnifiedParams.leadRestUrl + 'form-config',
                method: 'GET',
                success: function (res) {
                    self.state.leadConfig = res.fields || [];
                    self.state.successMessage = res.success_message || '';
                },
                error: function () {
                    self.state.leadConfig = [];
                }
            });
        },

        // ===== Robot SVG =====
        getRobotSVG: function () {
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 140" width="110" height="130" class="authyo-robot-svg">' +
                '<defs>' +
                '<radialGradient id="authyo-ub-grad" cx="50%" cy="40%" r="50%"><stop offset="0%" stop-color="#ffffff"/><stop offset="100%" stop-color="#e8e4df"/></radialGradient>' +
                '<radialGradient id="authyo-uh-grad" cx="45%" cy="35%" r="55%"><stop offset="0%" stop-color="#ffffff"/><stop offset="100%" stop-color="#e0dcd7"/></radialGradient>' +
                '<linearGradient id="authyo-uv-grad" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#2a2a3a"/><stop offset="100%" stop-color="#1a1a2a"/></linearGradient>' +
                '<linearGradient id="authyo-ua-grad" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#FF9A2E"/><stop offset="100%" stop-color="#FF7A00"/></linearGradient>' +
                '<linearGradient id="authyo-uc-grad" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#FF8C00"/><stop offset="50%" stop-color="#E07800"/><stop offset="100%" stop-color="#CC6D00"/></linearGradient>' +
                '<radialGradient id="authyo-ue-glow" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="#B8F0FF"/><stop offset="60%" stop-color="#6DD8F7"/><stop offset="100%" stop-color="#44C8EE"/></radialGradient>' +
                '<radialGradient id="authyo-us-grad" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="rgba(0,0,0,0.15)"/><stop offset="100%" stop-color="rgba(0,0,0,0)"/></radialGradient>' +
                '</defs>' +
                '<g class="authyo-robot-body-group">' +
                '<ellipse cx="60" cy="136" rx="30" ry="4" fill="url(#authyo-us-grad)"/>' +
                '<g class="authyo-robot-cape"><path d="M42,68 Q38,70 35,90 Q33,105 38,118 Q40,122 45,120 L50,85 Z" fill="url(#authyo-uc-grad)"/><path d="M78,68 Q82,70 85,90 Q87,105 82,118 Q80,122 75,120 L70,85 Z" fill="url(#authyo-uc-grad)"/><path d="M42,68 Q60,72 78,68 Q82,85 82,105 Q80,122 60,125 Q40,122 38,105 Q38,85 42,68Z" fill="url(#authyo-uc-grad)" opacity="0.6"/></g>' +
                '<g class="authyo-robot-leg-left-group"><rect x="43" y="108" width="12" height="14" rx="5" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/><ellipse cx="49" cy="125" rx="10" ry="6" fill="url(#authyo-ua-grad)"/></g>' +
                '<g class="authyo-robot-leg-right-group"><rect x="65" y="108" width="12" height="14" rx="5" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/><ellipse cx="71" cy="125" rx="10" ry="6" fill="url(#authyo-ua-grad)"/></g>' +
                '<g class="authyo-robot-torso"><ellipse cx="60" cy="88" rx="24" ry="26" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/><circle cx="60" cy="86" r="10" fill="none" stroke="url(#authyo-ua-grad)" stroke-width="2"/><path d="M64,81 A6,6 0 1,0 64,91" fill="none" stroke="url(#authyo-ua-grad)" stroke-width="2" stroke-linecap="round"/><path d="M62,83 L60,87 L63,86 L61,90" fill="none" stroke="url(#authyo-ua-grad)" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></g>' +
                '<g class="authyo-robot-hand-left"><path d="M37,78 Q28,82 30,92 Q31,95 34,94" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/><circle cx="31" cy="93" r="5" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/></g>' +
                '<g class="authyo-robot-hand-right"><path d="M83,78 Q92,74 90,65 Q89,62 86,63" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/><circle cx="89" cy="63" r="5" fill="url(#authyo-ub-grad)" stroke="#d5d0ca" stroke-width="0.5"/></g>' +
                '<g class="authyo-robot-head-group">' +
                '<ellipse cx="60" cy="42" rx="30" ry="28" fill="url(#authyo-uh-grad)" stroke="#d5d0ca" stroke-width="0.5"/>' +
                '<path d="M34,42 Q34,28 60,24 Q86,28 86,42 Q86,48 82,50 L38,50 Q34,48 34,42Z" fill="none" stroke="url(#authyo-ua-grad)" stroke-width="2"/>' +
                '<rect x="36" y="28" width="48" height="25" rx="12" fill="url(#authyo-uv-grad)"/>' +
                '<g class="authyo-robot-eyes-group"><circle class="authyo-robot-eye authyo-robot-eye-left" cx="50" cy="40" r="7" fill="#7DE4F7"/><circle class="authyo-robot-pupil" cx="48" cy="38.5" r="2.2" fill="white" opacity="0.8"/><circle class="authyo-robot-eye authyo-robot-eye-right" cx="70" cy="40" r="7" fill="#7DE4F7"/><circle class="authyo-robot-pupil" cx="68" cy="38.5" r="2.2" fill="white" opacity="0.8"/></g>' +
                '<path class="authyo-robot-smile" d="M52,48 Q60,53 68,48" fill="none" stroke="#6DD8F7" stroke-width="1.5" stroke-linecap="round" opacity="0.9"/>' +
                '<rect x="28" y="37" width="6" height="10" rx="3" fill="url(#authyo-ua-grad)" opacity="0.8"/><rect x="86" y="37" width="6" height="10" rx="3" fill="url(#authyo-ua-grad)" opacity="0.8"/>' +
                '<g class="authyo-robot-antenna-group"><polygon points="60,14 57,22 63,22" fill="url(#authyo-ua-grad)"/><circle class="authyo-robot-antenna-tip" cx="60" cy="13" r="2.5" fill="#FFB347"/><polygon points="42,20 40,26 44,26" fill="url(#authyo-ua-grad)" opacity="0.8"/><polygon points="78,20 76,26 80,26" fill="url(#authyo-ua-grad)" opacity="0.8"/></g>' +
                '</g></g></svg>';
        },

        // ===== Render =====
        render: function () {
            var p = authyoUnifiedParams;
            var color = p.themeColor || '#0073aa';

            var html = '';

            // Chat Window
            html += '<div class="authyo-unified-window" id="authyo-unified-window">';
            html += '  <div class="authyo-unified-header" style="background-color:' + escAttr(color) + ';">';
            html += '    <div class="authyo-unified-header-left">';
            html += '      <div class="authyo-unified-header-avatar">' + this.getRobotMiniSVG() + '</div>';
            html += '      <div class="authyo-unified-header-info">';
            html += '        <span class="authyo-unified-header-title">' + this.escHtml(p.widgetTitle) + '</span>';
            html += '        <span class="authyo-unified-header-status" id="authyo-unified-status">' + this.escHtml(p.i18n.online) + '</span>';
            html += '      </div>';
            html += '    </div>';
            html += '    <div class="authyo-unified-header-actions">';
            html += '      <button class="authyo-unified-sound-btn" id="authyo-unified-sound-toggle" aria-label="Toggle sound" title="Toggle sound">&#128264;</button>';
            html += '      <button class="authyo-unified-new-btn" id="authyo-unified-new" aria-label="' + escAttr(p.i18n.new_chat) + '" title="' + escAttr(p.i18n.new_chat) + '">&#43;</button>';
            html += '      <button class="authyo-unified-minimize-btn" id="authyo-unified-minimize" aria-label="Minimize" title="Minimize">&#8722;</button>';
            html += '      <button class="authyo-unified-close-btn" id="authyo-unified-close" aria-label="' + escAttr(p.i18n.close) + '">&times;</button>';
            html += '    </div>';
            html += '  </div>';

            // Messages area
            html += '  <div class="authyo-unified-messages" id="authyo-unified-messages" role="log" aria-live="polite"></div>';

            // Quick actions bar
            // Quick actions - hidden in lead_only mode (lead capture starts automatically)
            var isLeadOnly = (p.chatMode === 'lead_only');
            html += '  <div class="authyo-unified-quick-actions" id="authyo-unified-quick-actions"' + (isLeadOnly ? ' style="display:none;"' : '') + '>';
            if (!isLeadOnly) {
                // Parameter buttons (instant answers)
                var paramButtons = p.parameterButtons || [];
                for (var pi = 0; pi < paramButtons.length; pi++) {
                    html += '    <button class="authyo-unified-quick-btn authyo-unified-param-btn" data-action="parameter" data-trigger="' + escAttr(paramButtons[pi].trigger) + '">' + this.escHtml(paramButtons[pi].name) + '</button>';
                }
                // Suggested questions
                var suggestions = p.suggestedQuestions || [];
                for (var si = 0; si < suggestions.length; si++) {
                    html += '    <button class="authyo-unified-quick-btn" data-action="suggest" data-question="' + escAttr(suggestions[si]) + '">' + this.escHtml(suggestions[si]) + '</button>';
                }
            }
            html += '    <button class="authyo-unified-quick-btn authyo-unified-quick-contact" data-action="contact">' + this.escHtml(p.i18n.contact_us) + '</button>';
            html += '  </div>';

            // Input area
            html += '  <div class="authyo-unified-input-area" id="authyo-unified-input-area">';
            html += '    <form class="authyo-unified-input-form" id="authyo-unified-input-form">';
            html += '      <textarea id="authyo-unified-input" placeholder="' + escAttr(p.placeholder) + '" rows="1"></textarea>';
            html += '      <button type="submit" class="authyo-unified-send-btn" style="background-color:' + escAttr(color) + ';">';
            html += '        <svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
            html += '      </button>';
            html += '    </form>';
            html += '  </div>';

            // Footer (optional branding)
            if (!p.hideBranding) {
                html += '  <div class="authyo-unified-footer">';
                html += '    <a href="https://authyo.io" target="_blank" rel="noopener">' + this.escHtml(p.i18n.powered_by) + '</a>';
                html += '  </div>';
            }
            html += '</div>';

            // Robot Launcher
            html += '<button class="authyo-unified-launcher" id="authyo-unified-launcher" aria-label="' + escAttr(p.widgetTitle) + '">';
            html += '  <div class="authyo-unified-launcher-robot">' + this.getRobotSVG() + '</div>';
            html += '</button>';

            $('#authyo-ai-chat-widget').html(html);

            // Restore previous messages if any
            if (this.state.history.length > 0) {
                this.restoreMessages();
            }
        },

        getRobotMiniSVG: function () {
            return '<svg viewBox="30 15 60 55" width="32" height="32" class="authyo-unified-mini-robot">' +
                '<rect x="36" y="28" width="48" height="25" rx="12" fill="#2a2a3a"/>' +
                '<circle cx="50" cy="40" r="5" fill="#7DE4F7"/><circle cx="70" cy="40" r="5" fill="#7DE4F7"/>' +
                '<path d="M52,48 Q60,53 68,48" fill="none" stroke="#6DD8F7" stroke-width="1.5" stroke-linecap="round"/>' +
                '<polygon points="60,14 57,22 63,22" fill="#FF9A2E"/><circle cx="60" cy="13" r="2" fill="#FFB347"/>' +
                '</svg>';
        },

        // ===== Events =====
        bindEvents: function () {
            var self = this;

            // Open/close
            $('#authyo-unified-launcher').on('click', function () { self.toggleChat(); });
            $('#authyo-unified-close').on('click', function () { self.toggleChat(); });

            // Send message (AI mode)
            $('#authyo-unified-input-form').on('submit', function (e) {
                e.preventDefault();
                if (self.state.mode === 'ai') {
                    self.sendAIMessage();
                }
            });

            // Textarea auto-resize + Enter to send
            $('#authyo-unified-input').on('input', function () {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 100) + 'px';
            }).on('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey && self.state.mode === 'ai') {
                    e.preventDefault();
                    self.sendAIMessage();
                }
            });

            // New conversation
            $('#authyo-unified-new').on('click', function () { self.newConversation(); });

            // Quick action: Contact Us
            $(document).on('click', '.authyo-unified-quick-btn[data-action="contact"]', function () {
                self.startLeadCapture('visitor_initiated');
            });

            // Quick action: Parameter button (instant answer)
            $(document).on('click', '.authyo-unified-quick-btn[data-action="parameter"]', function () {
                var trigger = $(this).data('trigger');
                if (trigger) {
                    $('#authyo-unified-input').val(trigger);
                    self.sendAIMessage();
                }
            });

            // Quick action: Suggested question
            $(document).on('click', '.authyo-unified-quick-btn[data-action="suggest"]', function () {
                var question = $(this).data('question');
                if (question) {
                    $('#authyo-unified-input').val(question);
                    self.sendAIMessage();
                }
            });

            // Sound toggle
            $('#authyo-unified-sound-toggle').on('click', function () { self.toggleSound(); });

            // Minimize
            $('#authyo-unified-minimize').on('click', function (e) {
                e.stopPropagation();
                self.minimizeChat();
            });

            // ESC to close
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && self.state.chatOpen) self.toggleChat();
            });

            // Save conversation to server when user navigates away or switches tab
            $(window).on('beforeunload', function () {
                self.flushSaveToServer();
            });
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'hidden') {
                    self.flushSaveToServer();
                }
            });
        },

        // ===== Toggle Chat =====
        toggleChat: function () {
            // If minimized, maximize instead of toggling
            if (this.state.minimized) {
                this.maximizeChat();
                return;
            }

            this.state.chatOpen = !this.state.chatOpen;
            var $window = $('#authyo-unified-window');
            var $launcher = $('#authyo-unified-launcher');

            if (this.state.chatOpen) {
                $window.addClass('authyo-unified-visible');
                $launcher.addClass('authyo-unified-launcher-open');
                this.clearUnreadBadge();

                // Welcome message on first open
                if (this.state.history.length === 0) {
                    // In lead_only mode - show greeting then go straight to lead form
                    if (authyoUnifiedParams.chatMode === 'lead_only') {
                        this.addBotMessage(authyoUnifiedParams.i18n.lead_only_greeting || "We're happy to help! Please leave your details and our team will connect with you shortly.");
                        var self = this;
                        setTimeout(function () {
                            self.startLeadCapture('auto');
                        }, 800);
                        return;
                    }

                    // AI modes - check business hours then show welcome
                    var isOnline = this.checkBusinessHours();
                    if (!isOnline) {
                        this.addBotMessage(this.getOfflineMessage());
                    } else {
                        var welcomeMsg = authyoUnifiedParams.welcomeMessage || 'Hi! How can I help you today?';
                        this.addBotMessage(welcomeMsg);
                    }
                }
                setTimeout(function () { $('#authyo-unified-input').focus(); }, 200);
                // Start ambient robot animations
                this.startAmbientCycle();
            } else {
                // Stop ambient robot animations
                this.stopAmbientCycle();
                // Show rating prompt if conversation had meaningful messages (3+) and not rated yet
                if (this.state.history.length >= 4 && !this.state.rated) {
                    this.showRatingPrompt();
                    this.state.rated = true;
                }
                // Immediately save conversation to server on close
                this.flushSaveToServer();
                $window.removeClass('authyo-unified-visible');
                $launcher.removeClass('authyo-unified-launcher-open');
            }
        },

        // ===== Minimize/Maximize =====
        minimizeChat: function () {
            this.state.minimized = true;
            // Pause ambient animations when minimized
            this.stopAmbientCycle();
            $('#authyo-unified-window').removeClass('authyo-unified-visible').addClass('authyo-unified-minimized');
            $('#authyo-unified-launcher').removeClass('authyo-unified-launcher-open');

            // Show a small minimized indicator bar
            var $mini = $('#authyo-unified-mini-bar');
            if (!$mini.length) {
                var color = authyoUnifiedParams.themeColor || '#0073aa';
                $mini = $('<div id="authyo-unified-mini-bar" class="authyo-unified-mini-bar" style="background-color:' + escAttr(color) + ';">' +
                    '<span>' + this.escHtml(authyoUnifiedParams.widgetTitle) + '</span>' +
                    '<span class="authyo-unified-mini-badge">' + this.state.history.length + ' msgs</span>' +
                    '</div>');
                $('#authyo-ai-chat-widget').append($mini);
                var self = this;
                $mini.on('click', function () { self.maximizeChat(); });
            } else {
                $mini.find('.authyo-unified-mini-badge').text(this.state.history.length + ' msgs');
                $mini.show();
            }
        },

        maximizeChat: function () {
            this.state.minimized = false;
            $('#authyo-unified-mini-bar').hide();
            $('#authyo-unified-window').removeClass('authyo-unified-minimized').addClass('authyo-unified-visible');
            $('#authyo-unified-launcher').addClass('authyo-unified-launcher-open');
            this.scrollToBottom();
            setTimeout(function () { $('#authyo-unified-input').focus(); }, 200);
            // Resume ambient robot animations
            this.startAmbientCycle();
        },

        // ===== New Conversation =====
        newConversation: function () {
            // Increment generation to invalidate any in-flight AJAX callbacks
            this.state.generation = (this.state.generation || 0) + 1;
            this.state.history = [];
            this.state.leadData = {};
            this.state.mode = 'ai';
            this.state.isSending = false;
            this.state.leadFieldIndex = 0;
            this.state.currentField = null;
            this.state.emailVerified = false;
            this.state.phoneVerified = false;
            this.state.selectedAuthWay = 'sms';
            this.state.fallbackCount = 0;
            this.state.leadContext = '';
            this.state.rated = false;
            this.state.minimized = false;
            // Generate new session ID for the new conversation
            this._sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            try { sessionStorage.setItem('authyo_session_id', this._sessionId); } catch (e) {}

            // Clear UI
            $('#authyo-unified-messages').empty();
            $('#authyo-unified-mini-bar').remove();
            this.showAIInput();
            this.showQuickActions();
            this.addBotMessage(authyoUnifiedParams.welcomeMessage);

            // Clear old localStorage and save fresh state
            try { localStorage.removeItem(this.storageKey); } catch (e) {}
            this.saveSessionState();
        },

        // ===== Restore Messages =====
        restoreMessages: function () {
            var self = this;
            this.state.history.forEach(function (msg) {
                if (msg.role === 'user') {
                    self.appendMessage(msg.content, 'user');
                } else {
                    self.appendMessage(msg.content, 'bot');
                }
            });
            this.scrollToBottom();

            // Restore correct input mode
            if (this.state.mode === 'lead_capture') {
                // Wait for leadConfig to load before processing fields
                if (this.state.leadConfig.length > 0) {
                    this.processNextLeadField();
                } else {
                    var waitInterval = setInterval(function () {
                        if (self.state.leadConfig.length > 0) {
                            clearInterval(waitInterval);
                            self.processNextLeadField();
                        }
                    }, 500);
                    setTimeout(function () {
                        clearInterval(waitInterval);
                        // Config never loaded, fallback to AI mode
                        self.state.mode = 'ai';
                        self.showAIInput();
                        self.showQuickActions();
                    }, 10000);
                }
            } else {
                this.showAIInput();
            }
        },

        // ===== AI Chat =====
        sendAIMessage: function () {
            if (this.state.isSending) return;
            var $input = $('#authyo-unified-input');
            var message = $input.val().trim();
            if (!message) return;

            this.addUserMessage(message);
            $input.val('').css('height', 'auto');
            $('#authyo-char-count').text('0');

            this.state.isSending = true;
            this.setInputDisabled(true);

            var self = this;
            var gen = this.state.generation || 0;
            var historyToSend = self.state.history.slice(0, -1).slice(-10);

            // Try streaming first, fallback to regular AJAX
            if (window.fetch && window.ReadableStream) {
                this.sendStreamingMessage(message, historyToSend, gen);
            } else {
                this.sendRegularMessage(message, historyToSend, gen);
            }
        },

        // Streaming AI response (word-by-word via SSE)
        sendStreamingMessage: function (message, history, gen) {
            var self = this;
            self.showTyping();

            var timeoutId = setTimeout(function () {
                if ((self.state.generation || 0) !== gen) return;
                self.hideTyping();
                self.state.isSending = false;
                self.setInputDisabled(false);
                self.addBotMessage(authyoUnifiedParams.i18n.timeout);
            }, 60000);

            fetch(authyoUnifiedParams.restUrl + 'chat-stream', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message: message, history: history })
            }).then(function (response) {
                clearTimeout(timeoutId);
                if ((self.state.generation || 0) !== gen) return;

                // Check if response is JSON (non-streaming: parameter match or error)
                var contentType = response.headers.get('content-type') || '';
                if (contentType.indexOf('application/json') !== -1) {
                    return response.json().then(function (res) {
                        self.hideTyping();
                        self.state.isSending = false;
                        self.setInputDisabled(false);
                        if (res.success) {
                            if (res.is_fallback && !res.is_error) {
                                // Don't show the raw reply — handleFallback shows the proper message
                                self.state.fallbackCount++;
                                self.state.leadContext = message;
                                self.handleFallback(res);
                            } else {
                                self.addBotMessage(res.reply);
                            }
                        } else {
                            self.addBotMessage(authyoUnifiedParams.i18n.error);
                        }
                        $('#authyo-unified-input').focus();
                    });
                }

                // Streaming response - read chunks
                self.hideTyping();
                var reader = response.body.getReader();
                var decoder = new TextDecoder();
                var fullText = '';
                var $botMsg = null;

                function processChunk(result) {
                    if (result.done || (self.state.generation || 0) !== gen) {
                        // Stream complete — remove cursor and streaming class
                        if ($botMsg) {
                            $botMsg.find('.authyo-streaming-cursor').remove();
                            $botMsg.find('.authyo-streaming').removeClass('authyo-streaming');
                        }
                        self.state.isSending = false;
                        self.setInputDisabled(false);
                        if (fullText) {
                            // Check for fallback
                            if (fullText.indexOf('[FALLBACK]') !== -1) {
                                // Remove the [FALLBACK] bubble — handleFallback shows the proper message
                                if ($botMsg) {
                                    $botMsg.remove();
                                }
                                self.state.fallbackCount++;
                                self.state.leadContext = message;
                                self.handleFallback({ is_fallback: true, fallback_message: authyoUnifiedParams.fallbackMessage });
                                // Save cleaned text to history (without [FALLBACK] marker)
                                var cleanText = fullText.replace('[FALLBACK]', '').trim();
                                if (cleanText) {
                                    self.state.history.push({ role: 'assistant', content: cleanText });
                                }
                            } else {
                                self.state.history.push({ role: 'assistant', content: fullText });
                            }
                            self.saveSessionState();
                        }
                        // Robot talking animation when stream completes
                        self.setRobotAnimation('talking', 800);
                        self.playNotificationSound();
                        $('#authyo-unified-input').focus();
                        return;
                    }

                    var text = decoder.decode(result.value, { stream: true });
                    var lines = text.split('\n');

                    lines.forEach(function (line) {
                        line = line.trim();
                        if (!line || line.indexOf('data: ') !== 0) return;
                        var jsonStr = line.substring(6);
                        if (jsonStr === '[DONE]') return;

                        try {
                            var data = JSON.parse(jsonStr);
                            if (data.chunk) {
                                fullText += data.chunk;
                                if (!$botMsg) {
                                    // Create bot message bubble for streaming
                                    var avatarHtml = '<div class="authyo-unified-msg-avatar">' + self.getRobotMiniSVG() + '</div>';
                                    $botMsg = $('<div class="authyo-unified-msg-row bot">' + avatarHtml +
                                        '<div class="authyo-unified-msg-bubble bot authyo-streaming">' +
                                        '<span class="authyo-streaming-text"></span>' +
                                        '<span class="authyo-streaming-cursor">|</span>' +
                                        '</div></div>');
                                    $('#authyo-unified-messages').append($botMsg);
                                }
                                $botMsg.find('.authyo-streaming-text').html(self.formatMessage(fullText));
                                self.scrollToBottom();
                            }
                        } catch (e) { /* ignore parse errors */ }
                    });

                    return reader.read().then(processChunk);
                }

                return reader.read().then(processChunk);
            }).catch(function (err) {
                clearTimeout(timeoutId);
                if ((self.state.generation || 0) !== gen) return;
                // Fallback to regular AJAX on fetch error
                self.hideTyping();
                self.sendRegularMessage(message, history, gen);
            });
        },

        // Regular (non-streaming) AI response
        sendRegularMessage: function (message, history, gen) {
            var self = this;
            self.showTyping();

            var timeoutId = setTimeout(function () {
                if ((self.state.generation || 0) !== gen) return;
                self.hideTyping();
                self.state.isSending = false;
                self.setInputDisabled(false);
                self.addBotMessage(authyoUnifiedParams.i18n.timeout);
            }, 45000);

            $.ajax({
                url: authyoUnifiedParams.restUrl + 'chat',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ message: message, history: history }),
                success: function (res) {
                    clearTimeout(timeoutId);
                    if ((self.state.generation || 0) !== gen) return;
                    self.hideTyping();
                    self.state.isSending = false;
                    self.setInputDisabled(false);

                    if (res.success) {
                        if (res.is_error && res.error_debug) {
                            // Error debug info available in res.error_debug if needed.
                        }
                        if (res.is_fallback && !res.is_error) {
                            // Don't show the raw [FALLBACK] reply — handleFallback shows the proper message
                            self.state.fallbackCount++;
                            self.state.leadContext = message;
                            self.handleFallback(res);
                        } else {
                            self.addBotMessage(res.reply);
                        }
                    } else {
                        self.addBotMessage(authyoUnifiedParams.i18n.error);
                    }
                    $('#authyo-unified-input').focus();
                },
                error: function (xhr) {
                    clearTimeout(timeoutId);
                    if ((self.state.generation || 0) !== gen) return;
                    self.hideTyping();
                    self.state.isSending = false;
                    self.setInputDisabled(false);
                    var msg = authyoUnifiedParams.i18n.error;
                    if (xhr.status === 429) msg = authyoUnifiedParams.i18n.rate_limited;
                    self.addBotMessage(msg);
                    $('#authyo-unified-input').focus();
                }
            });
        },

        // ===== Fallback Handling =====
        handleFallback: function (res) {
            var self = this;
            var p = authyoUnifiedParams;
            var fallbackMsg = res.fallback_message || p.fallbackMessage;

            if (fallbackMsg) {
                this.addBotMessage(fallbackMsg);
            }

            // In unified mode: always offer lead capture
            if (p.chatMode === 'unified') {
                this.addBotMessage(p.i18n.contact_prompt);
                this.showFallbackButtons();
            }
            // In ai_only mode: just show the message (already shown above)
        },

        showFallbackButtons: function () {
            var self = this;
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var p = authyoUnifiedParams;

            var $btns = $('<div class="authyo-unified-fallback-btns"></div>');
            $btns.append('<button class="authyo-unified-fb-btn primary" style="background-color:' + escAttr(color) + ';">' + this.escHtml(p.i18n.yes_contact) + '</button>');
            $btns.append('<button class="authyo-unified-fb-btn secondary">' + this.escHtml(p.i18n.no_thanks) + '</button>');

            $('#authyo-unified-messages').append($btns);
            this.scrollToBottom();

            var fbClicked = false;
            $btns.find('.primary').on('click', function () {
                if (fbClicked) return;
                fbClicked = true;
                $btns.remove();
                self.addUserMessage(p.i18n.yes_contact);
                self.startLeadCapture('fallback');
            });

            $btns.find('.secondary').on('click', function () {
                if (fbClicked) return;
                fbClicked = true;
                $btns.remove();
                self.addUserMessage(p.i18n.no_thanks);
                self.addBotMessage(p.i18n.no_thanks_reply);
            });
        },

        // ===== Lead Capture Mode =====
        startLeadCapture: function (trigger) {
            this.state.mode = 'lead_capture';
            this.state.leadFieldIndex = 0;
            this.state.emailVerified = false;
            this.state.phoneVerified = false;
            this.hideQuickActions();
            // Robot welcoming animation (auto-reverts to idle after 1.6s)
            this.setRobotAnimation('welcoming', 1600);

            if (trigger === 'visitor_initiated') {
                this.addBotMessage(authyoUnifiedParams.i18n.lead_intro);
            }

            if (this.state.leadConfig.length === 0) {
                // Config not loaded yet, wait
                this.addBotMessage(authyoUnifiedParams.i18n.loading);
                var self = this;
                var waitInterval = setInterval(function () {
                    if (self.state.leadConfig.length > 0) {
                        clearInterval(waitInterval);
                        self.removeLastBotMessage();
                        self.processNextLeadField();
                    }
                }, 500);
                setTimeout(function () {
                    clearInterval(waitInterval);
                    if (self.state.leadConfig.length === 0) {
                        self.removeLastBotMessage();
                        self.addBotMessage(authyoUnifiedParams.i18n.error);
                        self.state.mode = 'ai';
                        self.showAIInput();
                        self.showQuickActions();
                    }
                }, 10000);
                return;
            }

            this.processNextLeadField();
        },

        processNextLeadField: function () {
            if (this.state.leadFieldIndex >= this.state.leadConfig.length) {
                this.submitLead();
                return;
            }

            var field = this.state.leadConfig[this.state.leadFieldIndex];
            this.state.currentField = field;
            var label = (field.label || '').toLowerCase();
            var type = field.type || 'text';

            // Skip fields we already have from AI conversation context
            if (label.includes('name') && this.state.leadData.name) {
                this.state.leadFieldIndex++;
                this.processNextLeadField();
                return;
            }

            if (type === 'email') {
                this.askEmail(field);
            } else if (label.includes('name')) {
                this.askName(field);
            } else if (type === 'tel' || label.includes('phone') || label.includes('mobile')) {
                this.askPhone(field);
            } else if (label.includes('message') || type === 'textarea') {
                this.askMessage(field);
            } else if (type === 'select') {
                this.askSelect(field);
            } else if (type === 'radio') {
                this.askRadio(field);
            } else if (type === 'checkbox') {
                this.askCheckbox(field);
            } else if (type === 'number') {
                this.askGenericField(field, 'number');
            } else if (type === 'date') {
                this.askGenericField(field, 'date');
            } else if (label.includes('address')) {
                this.askGenericField(field, 'textarea');
            } else {
                this.askGenericField(field, 'text');
            }
        },

        // --- Lead Field: Name ---
        askName: function (field) {
            this.addBotMessage(field.bot_message || authyoUnifiedParams.i18n.ask_name);
            this.showLeadInput(field, 'text', function (val) {
                if (!Unified.patterns.name.test(val)) {
                    Unified.showInputError(authyoUnifiedParams.i18n.invalid_name);
                    return;
                }
                Unified.addUserMessage(val);
                Unified.state.leadData.name = val;
                if (field.name) Unified.state.leadData[field.name] = val;
                Unified.state.leadFieldIndex++;
                Unified.processNextLeadField();
            });
        },

        // --- Lead Field: Email ---
        askEmail: function (field) {
            this.addBotMessage(field.bot_message || authyoUnifiedParams.i18n.ask_email);
            this.showLeadInput(field, 'email', function (val) {
                if (!Unified.patterns.email.test(val)) {
                    Unified.showInputError(authyoUnifiedParams.i18n.invalid_email);
                    return;
                }
                Unified.addUserMessage(val);
                Unified.state.leadData.email = val;
                if (field.name) Unified.state.leadData[field.name] = val;

                if (field.verify_otp === false || !authyoUnifiedParams.apiConfigured) {
                    Unified.state.emailVerified = true;
                    Unified.state.leadFieldIndex++;
                    Unified.processNextLeadField();
                } else {
                    Unified.sendEmailOtp(val);
                }
            });
        },

        sendEmailOtp: function (email) {
            this.addBotMessage(authyoUnifiedParams.i18n.sending_otp + ' ' + email + '...');
            this.setInputDisabled(true);
            var self = this;
            var url = authyoUnifiedParams.leadRestUrl + 'send-email-otp';
            var payload = { email: email };

            $.ajax({
                url: url,
                method: 'POST',
                data: payload,
                success: function (res) {
                    self.setInputDisabled(false);
                    if (res.success) {
                        self.addBotMessage(authyoUnifiedParams.i18n.otp_sent_email);
                        var maskId = res.maskId || (res.data && res.data.maskId) || null;
                        if (maskId) self.state.leadData.emailMaskId = maskId;
                        self.askOtp('email');
                    } else {
                        var errMsg = res.message || authyoUnifiedParams.i18n.otp_error;
                        self.addBotMessage(errMsg);
                        self.showRetryButton(function () { self.sendEmailOtp(email); });
                    }
                },
                error: function (xhr) {
                    self.setInputDisabled(false);
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || authyoUnifiedParams.i18n.otp_error;
                    self.addBotMessage(msg);
                    self.showRetryButton(function () { self.sendEmailOtp(email); });
                }
            });
        },

        // --- Lead Field: OTP ---
        _resendTimer: null,

        askOtp: function (type) {
            this.addBotMessage(authyoUnifiedParams.i18n.enter_otp);
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var inputHtml = '<form class="authyo-unified-lead-form" id="authyo-unified-lead-form">' +
                '<input type="text" id="authyo-unified-lead-input" placeholder="123456" maxlength="6" inputmode="numeric" pattern="\\d*" required style="flex:1;">' +
                '<button type="submit" style="background-color:' + escAttr(color) + ';">' + this.escHtml(authyoUnifiedParams.i18n.verify) + '</button>' +
                '</form>' +
                '<div class="authyo-unified-resend-row" id="authyo-unified-resend-row">' +
                '<button type="button" id="authyo-unified-resend-btn" class="authyo-unified-resend-btn" disabled>' +
                this.escHtml(authyoUnifiedParams.i18n.resend_otp || 'Resend OTP') +
                ' (<span id="authyo-unified-resend-timer">60</span>s)' +
                '</button>' +
                '</div>';

            this.setInputArea(inputHtml);
            var self = this;

            // Start 60-second countdown for resend
            this.startResendTimer(type);

            $('#authyo-unified-lead-form').on('submit', function (e) {
                e.preventDefault();
                var otp = $('#authyo-unified-lead-input').val().trim();
                if (!/^\d{4,6}$/.test(otp)) {
                    self.showInputError(authyoUnifiedParams.i18n.invalid_otp);
                    return;
                }
                self.clearResendTimer();
                self.addUserMessage('\u2022\u2022\u2022\u2022\u2022\u2022'); // Mask OTP in chat
                self.verifyOtp(type, otp);
            });

            // Resend OTP button click
            $('#authyo-unified-resend-btn').on('click', function () {
                if ($(this).prop('disabled')) return;
                self.clearResendTimer();
                if (type === 'email') {
                    self.addBotMessage(authyoUnifiedParams.i18n.sending_otp + ' ' + self.state.leadData.email + '...');
                    self.sendEmailOtp(self.state.leadData.email);
                } else {
                    self.addBotMessage(authyoUnifiedParams.i18n.sending_otp_via + ' ' + self.state.selectedAuthWay.toUpperCase() + '...');
                    self.sendPhoneOtp();
                }
            });

            setTimeout(function () { $('#authyo-unified-lead-input').focus(); }, 100);
        },

        startResendTimer: function (type) {
            this.clearResendTimer();
            var seconds = 60;
            var $btn = $('#authyo-unified-resend-btn');
            var $timer = $('#authyo-unified-resend-timer');

            $btn.prop('disabled', true);
            $timer.text(seconds);

            this._resendTimer = setInterval(function () {
                seconds--;
                $timer.text(seconds);
                if (seconds <= 0) {
                    clearInterval(this._resendTimer);
                    this._resendTimer = null;
                    $btn.prop('disabled', false);
                    $btn.html(authyoUnifiedParams.i18n.resend_otp || 'Resend OTP');
                }
            }.bind(this), 1000);
        },

        clearResendTimer: function () {
            if (this._resendTimer) {
                clearInterval(this._resendTimer);
                this._resendTimer = null;
            }
        },

        verifyOtp: function (type, otp) {
            var endpoint = type === 'email' ? 'verify-email-otp' : 'verify-phone-otp';
            var payload = { otp: otp };

            if (type === 'email') {
                payload.email = this.state.leadData.email;
                payload.maskId = this.state.leadData.emailMaskId || '';
            } else {
                payload.phone = this.state.leadData.phone;
                payload.country_code = this.state.leadData.country_code;
                payload.auth_way = this.state.selectedAuthWay;
                payload.maskId = this.state.leadData.phoneMaskId || '';
            }

            var url = authyoUnifiedParams.leadRestUrl + endpoint;

            this.setInputDisabled(true);
            var self = this;

            $.ajax({
                url: url,
                method: 'POST',
                data: payload,
                success: function (res) {
                    self.setInputDisabled(false);
                    if (res.success) {
                        var badge = '<span class="authyo-unified-verified">' + (type === 'email' ? 'Email' : 'Phone') + ' ' + Unified.escHtml(authyoUnifiedParams.i18n.verified) + ' &#10003;</span>';
                        self.appendMessage(badge, 'bot', true);
                        if (type === 'email') self.state.emailVerified = true;
                        else self.state.phoneVerified = true;
                        self.state.leadFieldIndex++;
                        self.processNextLeadField();
                    } else {
                        self.addBotMessage(authyoUnifiedParams.i18n.otp_incorrect);
                        self.askOtp(type); // retry
                    }
                },
                error: function (xhr) {
                    self.setInputDisabled(false);
                    self.addBotMessage(authyoUnifiedParams.i18n.otp_incorrect);
                    self.askOtp(type);
                }
            });
        },

        // --- Lead Field: Phone ---
        askPhone: function (field) {
            if (this.state.countries.length === 0) {
                this.addBotMessage(authyoUnifiedParams.i18n.loading);
                var self = this;
                $.getJSON(authyoUnifiedParams.countryListUrl, function (data) {
                    self.state.countries = data.data || data || [];
                    self.removeLastBotMessage();
                    self.showCountrySelector(field);
                }).fail(function () {
                    self.removeLastBotMessage();
                    self.showCountrySelector(field);
                });
                return;
            }
            this.showCountrySelector(field);
        },

        showCountrySelector: function (field) {
            this.addBotMessage(field.bot_message || authyoUnifiedParams.i18n.select_country);
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var options = '<option value="">' + this.escHtml(authyoUnifiedParams.i18n.select_country_option) + '</option>';
            this.state.countries.forEach(function (c) {
                var code = c.countryCode || c.dial_code || '';
                options += '<option value="' + escAttr(code) + '" data-name="' + escAttr(c.name) + '">' + Unified.escHtml(c.name) + ' (' + Unified.escHtml(code) + ')</option>';
            });

            var html = '<form class="authyo-unified-lead-form" id="authyo-unified-lead-form">' +
                '<select id="authyo-unified-lead-input" required>' + options + '</select>' +
                '<button type="submit" style="background-color:' + escAttr(color) + ';">' + this.escHtml(authyoUnifiedParams.i18n.next) + '</button>' +
                '</form>';

            this.setInputArea(html);
            var self = this;

            $('#authyo-unified-lead-form').on('submit', function (e) {
                e.preventDefault();
                var dialCode = $('#authyo-unified-lead-input').val();
                var countryName = $('#authyo-unified-lead-input option:selected').data('name');
                if (!dialCode) { self.showInputError(authyoUnifiedParams.i18n.please_select_country); return; }

                self.state.leadData.country_code = dialCode;
                self.state.leadData.country_name = countryName;
                self.addUserMessage(countryName + ' (' + dialCode + ')');
                self.askPhoneNumber(field);
            });
        },

        askPhoneNumber: function (field) {
            this.addBotMessage(authyoUnifiedParams.i18n.enter_phone);
            var willVerify = field.verify_otp !== false && !!authyoUnifiedParams.apiConfigured;
            var btnLabel = willVerify ? authyoUnifiedParams.i18n.send_otp : authyoUnifiedParams.i18n.next;
            var color = authyoUnifiedParams.themeColor || '#0073aa';

            var html = '<form class="authyo-unified-lead-form" id="authyo-unified-lead-form">' +
                '<input type="tel" id="authyo-unified-lead-input" placeholder="' + escAttr(field.placeholder || '') + '" inputmode="tel" required style="flex:1;">' +
                '<button type="submit" style="background-color:' + escAttr(color) + ';">' + this.escHtml(btnLabel) + '</button>' +
                '</form>';

            this.setInputArea(html);
            var self = this;

            $('#authyo-unified-lead-form').on('submit', function (e) {
                e.preventDefault();
                var phone = $('#authyo-unified-lead-input').val().trim();
                if (!Unified.patterns.phone.test(phone)) { self.showInputError(authyoUnifiedParams.i18n.invalid_phone); return; }

                self.state.leadData.phone = phone;
                self.addUserMessage(phone);

                if (!willVerify) {
                    self.state.phoneVerified = true;
                    self.state.leadFieldIndex++;
                    self.processNextLeadField();
                } else {
                    self.askAuthWay(field);
                }
            });
        },

        askAuthWay: function () {
            this.addBotMessage(authyoUnifiedParams.i18n.choose_otp_method);
            var html = '<div class="authyo-unified-method-btns">' +
                '<button class="authyo-unified-method-btn" data-way="whatsapp" style="background:#25D366;">WhatsApp</button>' +
                '<button class="authyo-unified-method-btn" data-way="sms" style="background:#0073aa;">SMS</button>' +
                '<button class="authyo-unified-method-btn" data-way="voicecall" style="background:#4CAF50;">Voice Call</button>' +
                '</div>';

            this.setInputArea(html);
            var self = this;

            $('.authyo-unified-method-btn').on('click', function () {
                var way = $(this).data('way');
                self.state.selectedAuthWay = way;
                self.addUserMessage(way.charAt(0).toUpperCase() + way.slice(1));
                self.sendPhoneOtp();
            });
        },

        sendPhoneOtp: function () {
            var phone = this.state.leadData.phone;
            this.addBotMessage(authyoUnifiedParams.i18n.sending_otp_via + ' ' + this.state.selectedAuthWay.toUpperCase() + '...');
            this.setInputDisabled(true);
            var self = this;
            var url = authyoUnifiedParams.leadRestUrl + 'send-phone-otp';
            var payload = { phone: phone, country_code: this.state.leadData.country_code, auth_way: this.state.selectedAuthWay };

            $.ajax({
                url: url,
                method: 'POST',
                data: payload,
                success: function (res) {
                    self.setInputDisabled(false);
                    if (res.success) {
                        self.addBotMessage(authyoUnifiedParams.i18n.otp_sent_phone);
                        var maskId = res.maskId || (res.data && res.data.maskId) || null;
                        if (maskId) self.state.leadData.phoneMaskId = maskId;
                        self.askOtp('phone');
                    } else {
                        var errMsg = res.message || authyoUnifiedParams.i18n.otp_error;
                        self.addBotMessage(errMsg);
                        self.showRetryButton(function () { self.sendPhoneOtp(); });
                    }
                },
                error: function (xhr) {
                    self.setInputDisabled(false);
                    var errMsg = (xhr.responseJSON && xhr.responseJSON.message) || authyoUnifiedParams.i18n.otp_error;
                    self.addBotMessage(errMsg);
                    self.showRetryButton(function () { self.sendPhoneOtp(); });
                }
            });
        },

        // --- Lead Field: Message ---
        askMessage: function (field) {
            this.addBotMessage(field.bot_message || authyoUnifiedParams.i18n.how_can_help);
            this.showLeadInput(field, 'textarea', function (val) {
                Unified.addUserMessage(val);
                Unified.state.leadData.message = val;
                if (field.name) Unified.state.leadData[field.name] = val;
                Unified.state.leadFieldIndex++;
                Unified.processNextLeadField();
            });
        },

        // --- Lead Field: Generic ---
        askGenericField: function (field, inputType) {
            this.addBotMessage(field.bot_message || field.label);
            this.showLeadInput(field, inputType, function (val) {
                Unified.addUserMessage(val);
                if (!Unified.state.leadData.meta) Unified.state.leadData.meta = {};
                Unified.state.leadData.meta[field.label] = val;
                // Also store by field name for CF7/WPForms native submission
                if (field.name) Unified.state.leadData[field.name] = val;
                Unified.state.leadFieldIndex++;
                Unified.processNextLeadField();
            });
        },

        // --- Lead Field: Select (dropdown rendered as buttons) ---
        askSelect: function (field) {
            this.addBotMessage(field.bot_message || field.label);
            var options = field.options || [];
            if (options.length === 0) {
                this.askGenericField(field, 'text');
                return;
            }
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var html = '<div class="authyo-unified-option-btns">';
            options.forEach(function (opt) {
                html += '<button class="authyo-unified-option-btn" data-value="' + escAttr(opt) + '" style="border-color:' + escAttr(color) + ';color:' + escAttr(color) + ';">' + Unified.escHtml(opt) + '</button>';
            });
            html += '</div>';
            this.setInputArea(html);
            $('.authyo-unified-option-btn').on('click', function () {
                var val = $(this).data('value');
                Unified.addUserMessage(val);
                if (!Unified.state.leadData.meta) Unified.state.leadData.meta = {};
                Unified.state.leadData.meta[field.label || field.name] = val;
                // Also store by field name for CF7/WPForms submission
                Unified.state.leadData[field.name] = val;
                Unified.state.leadFieldIndex++;
                Unified.processNextLeadField();
            });
        },

        // --- Lead Field: Radio (rendered as buttons, same as select) ---
        askRadio: function (field) {
            this.askSelect(field); // Same UI as select
        },

        // --- Lead Field: Checkbox ---
        askCheckbox: function (field) {
            this.addBotMessage(field.bot_message || field.label);
            var options = field.options || [];
            var color = authyoUnifiedParams.themeColor || '#0073aa';

            if (options.length === 0) {
                // Single checkbox (e.g., "I agree to terms")
                var html = '<div class="authyo-unified-option-btns">';
                html += '<button class="authyo-unified-option-btn" data-value="yes" style="border-color:' + escAttr(color) + ';color:' + escAttr(color) + ';">' + Unified.escHtml(authyoUnifiedParams.i18n.yes_contact || 'Yes') + '</button>';
                html += '<button class="authyo-unified-option-btn" data-value="no" style="border-color:#adb5bd;color:#6c757d;">' + Unified.escHtml(authyoUnifiedParams.i18n.no_thanks || 'No') + '</button>';
                html += '</div>';
                this.setInputArea(html);
            } else {
                // Multi-checkbox: show as multi-select buttons
                var html = '<div class="authyo-unified-option-btns authyo-multi-select">';
                options.forEach(function (opt) {
                    html += '<button class="authyo-unified-option-btn authyo-toggle-btn" data-value="' + escAttr(opt) + '" style="border-color:' + escAttr(color) + ';">' + Unified.escHtml(opt) + '</button>';
                });
                html += '</div>';
                html += '<button class="authyo-unified-option-done" style="background-color:' + escAttr(color) + ';color:#fff;border:none;padding:8px 20px;border-radius:12px;margin-top:8px;cursor:pointer;">' + Unified.escHtml(authyoUnifiedParams.i18n.next || 'Next') + '</button>';
                this.setInputArea(html);

                // Toggle selection on click
                $('.authyo-toggle-btn').on('click', function () {
                    $(this).toggleClass('authyo-selected');
                    if ($(this).hasClass('authyo-selected')) {
                        $(this).css({ 'background-color': color, 'color': '#fff' });
                    } else {
                        $(this).css({ 'background-color': '', 'color': color });
                    }
                });
            }

            // Handle submission
            if (options.length === 0) {
                $('.authyo-unified-option-btn').on('click', function () {
                    var val = $(this).data('value');
                    Unified.addUserMessage(val);
                    if (!Unified.state.leadData.meta) Unified.state.leadData.meta = {};
                    Unified.state.leadData.meta[field.label || field.name] = val;
                    Unified.state.leadData[field.name] = val;
                    Unified.state.leadFieldIndex++;
                    Unified.processNextLeadField();
                });
            } else {
                $('.authyo-unified-option-done').on('click', function () {
                    var selected = [];
                    $('.authyo-toggle-btn.authyo-selected').each(function () {
                        selected.push($(this).data('value'));
                    });
                    var val = selected.join(', ') || 'None';
                    Unified.addUserMessage(val);
                    if (!Unified.state.leadData.meta) Unified.state.leadData.meta = {};
                    Unified.state.leadData.meta[field.label || field.name] = val;
                    Unified.state.leadData[field.name] = val;
                    Unified.state.leadFieldIndex++;
                    Unified.processNextLeadField();
                });
            }
        },

        // --- Submit Lead ---
        submitLead: function () {
            this.addBotMessage(authyoUnifiedParams.i18n.submitting);
            this.setInputDisabled(true);

            var data = $.extend(true, {}, this.state.leadData); // deep copy to avoid mutation
            // Attach the question context
            if (this.state.leadContext) {
                if (!data.meta) data.meta = {};
                data.meta['AI Question'] = this.state.leadContext;
                data._ai_question = this.state.leadContext;
            }
            data.authyo_chatlead_hp = '';
            data._email_verified = this.state.emailVerified ? 1 : 0;
            data._phone_verified = this.state.phoneVerified ? 1 : 0;

            // Determine submission endpoint based on form source
            var formSource = authyoUnifiedParams.formSource || 'builtin';
            var submitUrl = (formSource !== 'builtin')
                ? authyoUnifiedParams.restUrl + 'submit-external-form'
                : authyoUnifiedParams.leadRestUrl + 'submit-lead';

            var self = this;
            $.ajax({
                url: submitUrl,
                method: 'POST',
                data: data,
                success: function (res) {
                    self.setInputDisabled(false);
                    if (res.success) {
                        var msg = self.state.successMessage || authyoUnifiedParams.i18n.lead_success;
                        self.addBotMessage(msg);

                        // Robot celebration animation (auto-reverts to idle after 1.5s)
                        self.setRobotAnimation('celebrating', 1500);

                        // Return to AI mode
                        self.state.mode = 'ai';
                        self.state.leadContext = '';
                        self.showAIInput();
                        self.showQuickActions();

                        var name = self.state.leadData.name || '';
                        if (name) {
                            setTimeout(function () {
                                self.addBotMessage(authyoUnifiedParams.i18n.anything_else.replace('{name}', name));
                            }, 1500);
                        }
                    } else {
                        self.addBotMessage(authyoUnifiedParams.i18n.error);
                        self.showRetryButton(function () { self.submitLead(); });
                    }
                    self.saveSessionState();
                },
                error: function () {
                    self.setInputDisabled(false);
                    self.addBotMessage(authyoUnifiedParams.i18n.error);
                    self.showRetryButton(function () { self.submitLead(); });
                }
            });
        },

        // ===== Input Helpers =====
        showLeadInput: function (field, inputType, callback) {
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var tag = inputType === 'textarea' ? 'textarea' : 'input';
            var typeAttr = inputType === 'textarea' ? '' : ' type="' + escAttr(inputType) + '"';
            var extra = inputType === 'textarea' ? ' rows="2"' : '';
            if (inputType === 'email') extra += ' inputmode="email"';

            var html = '<form class="authyo-unified-lead-form" id="authyo-unified-lead-form">' +
                '<' + tag + typeAttr + ' id="authyo-unified-lead-input" placeholder="' + escAttr(field.placeholder || '') + '"' +
                (field.required ? ' required' : '') + extra + ' style="flex:1;"></' + tag + '>' +
                '<button type="submit" style="background-color:' + escAttr(color) + ';">' + this.escHtml(authyoUnifiedParams.i18n.send) + '</button>' +
                '</form>';

            this.setInputArea(html);

            $('#authyo-unified-lead-form').on('submit', function (e) {
                e.preventDefault();
                var val = $('#authyo-unified-lead-input').val().trim();
                if (!val && field.required) {
                    Unified.showInputError(authyoUnifiedParams.i18n.required);
                    return;
                }
                callback(val);
            });
            setTimeout(function () { $('#authyo-unified-lead-input').focus(); }, 100);
        },

        showAIInput: function () {
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var html = '<form class="authyo-unified-input-form" id="authyo-unified-input-form">' +
                '<textarea id="authyo-unified-input" placeholder="' + escAttr(authyoUnifiedParams.placeholder) + '" rows="1" maxlength="2000"></textarea>' +
                '<button type="submit" class="authyo-unified-send-btn" style="background-color:' + escAttr(color) + ';">' +
                '<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>' +
                '</button></form>' +
                '<div class="authyo-unified-char-counter" id="authyo-unified-char-counter"><span id="authyo-char-count">0</span> / 2000</div>';

            this.setInputArea(html);

            var self = this;
            $('#authyo-unified-input-form').off('submit').on('submit', function (e) {
                e.preventDefault();
                self.sendAIMessage();
            });
            $('#authyo-unified-input').off('input keydown').on('input', function () {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 100) + 'px';
                // Update char counter
                var len = this.value.length;
                $('#authyo-char-count').text(len);
                var $counter = $('#authyo-unified-char-counter');
                if (len > 1800) $counter.addClass('authyo-char-warn');
                else $counter.removeClass('authyo-char-warn');
            }).on('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    self.sendAIMessage();
                }
            });
        },

        setInputArea: function (html) {
            $('#authyo-unified-input-area').html(html);
        },

        showRetryButton: function (callback) {
            var color = authyoUnifiedParams.themeColor || '#0073aa';
            var html = '<div class="authyo-unified-retry-wrap">' +
                '<button class="authyo-unified-retry-btn" style="background-color:' + escAttr(color) + ';">' + this.escHtml(authyoUnifiedParams.i18n.retry) + '</button></div>';
            this.setInputArea(html);
            $('#authyo-unified-input-area .authyo-unified-retry-btn').off('click').on('click', callback);
        },

        showInputError: function (msg) {
            $('.authyo-unified-input-error').remove();
            $('#authyo-unified-input-area').append('<div class="authyo-unified-input-error">' + this.escHtml(msg) + '</div>');
            setTimeout(function () { $('.authyo-unified-input-error').fadeOut(function () { $(this).remove(); }); }, 4000);
        },

        showQuickActions: function () {
            $('#authyo-unified-quick-actions').show();
        },

        hideQuickActions: function () {
            $('#authyo-unified-quick-actions').hide();
        },

        // ===== Message Helpers =====
        addUserMessage: function (text) {
            this.state.history.push({ role: 'user', content: text });
            var $msg = this.appendMessageWithStatus(text, 'user');
            this._lastUserMsg = $msg;
            this.saveSessionState();
        },

        addBotMessage: function (text) {
            this.state.history.push({ role: 'assistant', content: text });
            this.appendMessage(text, 'bot');
            // Mark previous user message as delivered
            if (this._lastUserMsg) {
                this.markDelivered(this._lastUserMsg);
                this._lastUserMsg = null;
            }
            // Robot talking animation (auto-reverts to idle after 800ms)
            this.setRobotAnimation('talking', 800);
            // Play notification sound if chat is open
            if (this.state.chatOpen) {
                this.playNotificationSound();
            } else {
                // Increment unread badge when chat is closed
                this.state.unreadCount = (this.state.unreadCount || 0) + 1;
                this.updateUnreadBadge();
            }
            this.saveSessionState();
        },

        // ===== Unread Badge =====
        updateUnreadBadge: function () {
            var count = this.state.unreadCount || 0;
            var $badge = $('#authyo-unified-unread-badge');
            if (count > 0) {
                if (!$badge.length) {
                    $badge = $('<span id="authyo-unified-unread-badge" class="authyo-unified-unread-badge"></span>');
                    $('#authyo-unified-launcher').append($badge);
                }
                $badge.text(count > 9 ? '9+' : count).show();
            } else if ($badge.length) {
                $badge.hide();
            }
        },

        clearUnreadBadge: function () {
            this.state.unreadCount = 0;
            $('#authyo-unified-unread-badge').hide();
        },

        // ===== Timestamp helper =====
        getTimeString: function () {
            var now = new Date();
            var h = now.getHours();
            var m = now.getMinutes();
            var ampm = h >= 12 ? 'PM' : 'AM';
            h = h % 12 || 12;
            return h + ':' + (m < 10 ? '0' : '') + m + ' ' + ampm;
        },

        appendMessage: function (text, sender, isHtml) {
            var color = sender === 'user' ? ' style="background-color:' + escAttr(authyoUnifiedParams.themeColor || '#0073aa') + ';"' : '';
            var content = isHtml ? text : this.formatMessage(text);
            var timeStr = this.getTimeString();

            // Bot messages get an avatar
            var avatarHtml = '';
            if (sender === 'bot') {
                avatarHtml = '<div class="authyo-unified-msg-avatar">' + this.getRobotMiniSVG() + '</div>';
            }

            var msgHtml = avatarHtml +
                '<div class="authyo-unified-msg-bubble ' + sender + '"' + color + '>' +
                content +
                '<span class="authyo-unified-msg-time">' + timeStr + '</span>' +
                '</div>';

            var $msg = $('<div class="authyo-unified-msg-row ' + sender + '">' + msgHtml + '</div>');
            $('#authyo-unified-messages').append($msg);
            this.scrollToBottom();
            return $msg;
        },

        removeLastBotMessage: function () {
            $('#authyo-unified-messages').children('.authyo-unified-msg-row.bot, .authyo-unified-msg.bot').last().remove();
            if (this.state.history.length > 0 && this.state.history[this.state.history.length - 1].role === 'assistant') {
                this.state.history.pop();
            }
        },

        formatMessage: function (text) {
            text = this.escHtml(text);
            // Bold: **text** or __text__
            text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
            text = text.replace(/__(.*?)__/g, '<strong>$1</strong>');
            // Italic: *text* or _text_
            text = text.replace(/(?<!\*)\*(?!\*)(.*?)(?<!\*)\*(?!\*)/g, '<em>$1</em>');
            // Inline code: `code`
            text = text.replace(/`([^`]+)`/g, '<code style="background:#f0f0f0;padding:1px 4px;border-radius:3px;font-size:12px;">$1</code>');
            // Clickable URLs
            text = text.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;">$1</a>');
            // Bullet lists: lines starting with - or *
            text = text.replace(/^[\-\*]\s+(.+)$/gm, '<li style="margin-left:16px;list-style:disc;">$1</li>');
            // Numbered lists: lines starting with 1. 2. etc
            text = text.replace(/^\d+\.\s+(.+)$/gm, '<li style="margin-left:16px;list-style:decimal;">$1</li>');
            // Line breaks
            text = text.replace(/\n/g, '<br>');
            return text;
        },

        showTyping: function () {
            var $t = $('<div class="authyo-unified-typing" id="authyo-unified-typing"><span></span><span></span><span></span></div>');
            $('#authyo-unified-messages').append($t);
            this.scrollToBottom();
            // Robot enters thinking animation while waiting for AI
            this.setRobotAnimation('thinking', 0);
        },

        hideTyping: function () {
            $('#authyo-unified-typing').remove();
            // Clear thinking animation (will be replaced by talking)
            this.setRobotAnimation('idle');
        },

        setInputDisabled: function (disabled) {
            $('#authyo-unified-input-area').find('input, textarea, select, button').prop('disabled', disabled);
        },

        scrollToBottom: function () {
            var el = document.getElementById('authyo-unified-messages');
            if (el) el.scrollTop = el.scrollHeight;
        },

        escHtml: function (str) {
            var div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        },

        // ===== FEATURE: Suggested Questions / Quick Replies =====
        showSuggestedQuestions: function () {
            var suggestions = authyoUnifiedParams.suggestedQuestions || [];
            if (suggestions.length === 0) return;

            var self = this;
            var $container = $('<div class="authyo-unified-suggestions"></div>');
            suggestions.forEach(function (q) {
                $container.append(
                    '<button class="authyo-unified-suggest-btn">' + self.escHtml(q) + '</button>'
                );
            });
            $('#authyo-unified-messages').append($container);
            this.scrollToBottom();

            $container.find('.authyo-unified-suggest-btn').on('click', function () {
                var question = $(this).text();
                $container.remove();
                $('#authyo-unified-input').val(question);
                self.sendAIMessage();
            });
        },

        // ===== FEATURE: Robot Interaction Animations =====
        _robotAnimTimer: null,
        _allRobotClasses: 'authyo-robot-thinking authyo-robot-talking authyo-robot-welcoming authyo-robot-celebrating authyo-robot-watching authyo-robot-nodding authyo-robot-waving authyo-robot-heartbeat authyo-robot-walking',

        /**
         * Set the robot launcher animation state.
         *
         * @param {string} state - One of: 'thinking', 'talking', 'welcoming', 'celebrating', 'idle'
         * @param {number} duration - Auto-revert to idle after this many ms (0 = manual clear)
         */
        setRobotAnimation: function (state, duration) {
            var $launcher = $('#authyo-unified-launcher');
            var self = this;

            // Clear any pending auto-revert timer
            if (this._robotAnimTimer) {
                clearTimeout(this._robotAnimTimer);
                this._robotAnimTimer = null;
            }

            // Pause ambient cycle during interaction animations
            if (state && state !== 'idle') {
                this._ambientPaused = true;
            }

            // Remove all animation state classes (interaction + ambient)
            $launcher.removeClass(this._allRobotClasses);

            // Apply new state (idle = just remove classes, back to default)
            if (state && state !== 'idle') {
                $launcher.addClass('authyo-robot-' + state);

                // Auto-revert to idle after duration
                if (duration && duration > 0) {
                    this._robotAnimTimer = setTimeout(function () {
                        $launcher.removeClass('authyo-robot-' + state);
                        self._robotAnimTimer = null;
                        // Resume ambient cycle
                        self._ambientPaused = false;
                    }, duration);
                }
            } else {
                // Resuming idle — unpause ambient
                this._ambientPaused = false;
            }
        },

        // ===== FEATURE: Ambient Robot Animations (cycle while chat is open) =====
        _ambientTimer: null,
        _ambientIndex: 0,
        _ambientPaused: false,
        _ambientStates: [
            { name: 'watching',  duration: 2000 },
            { name: 'nodding',   duration: 1800 },
            { name: 'waving',    duration: 2000 },
            { name: 'heartbeat', duration: 3600 }
        ],

        /**
         * Start the ambient animation cycle.
         * First animation plays after 5 seconds, then cycles every 12 seconds.
         */
        startAmbientCycle: function () {
            this.stopAmbientCycle();
            this._ambientIndex = 0;
            var self = this;

            // First ambient animation after 5 seconds
            this._ambientTimer = setTimeout(function () {
                self._playNextAmbient();
            }, 5000);
        },

        /**
         * Stop the ambient animation cycle.
         */
        stopAmbientCycle: function () {
            if (this._ambientTimer) {
                clearTimeout(this._ambientTimer);
                this._ambientTimer = null;
            }
            // Remove any ambient classes
            var $launcher = $('#authyo-unified-launcher');
            $launcher.removeClass('authyo-robot-watching authyo-robot-nodding authyo-robot-waving authyo-robot-heartbeat');
        },

        /**
         * Play the next ambient animation in the cycle.
         */
        _playNextAmbient: function () {
            var self = this;
            var $launcher = $('#authyo-unified-launcher');

            // Skip if chat is closed or an interaction animation is playing
            if (!this.state.chatOpen) {
                this.stopAmbientCycle();
                return;
            }

            if (!this._ambientPaused) {
                var anim = this._ambientStates[this._ambientIndex];

                // Remove previous ambient classes
                $launcher.removeClass('authyo-robot-watching authyo-robot-nodding authyo-robot-waving authyo-robot-heartbeat');

                // Apply the ambient animation
                $launcher.addClass('authyo-robot-' + anim.name);

                // Remove the class after its duration
                setTimeout(function () {
                    $launcher.removeClass('authyo-robot-' + anim.name);
                }, anim.duration);

                // Advance to next animation in cycle
                this._ambientIndex = (this._ambientIndex + 1) % this._ambientStates.length;
            }

            // Schedule next ambient animation (12 seconds between each)
            this._ambientTimer = setTimeout(function () {
                self._playNextAmbient();
            }, 12000);
        },

        // ===== FEATURE: Scroll Walk Animation =====
        _isWalking: false,
        _scrollDelta: 0,
        _lastScrollY: 0,
        _scrollWalkTimeout: null,

        /**
         * Bind scroll event to trigger walking animation.
         * Robot walks when user scrolls 300px+ while chat is closed.
         */
        bindScrollWalk: function () {
            var self = this;
            this._lastScrollY = window.scrollY || window.pageYOffset;

            $(window).on('scroll.authyoRobotWalk', function () {
                // Don't walk if chat is open or already walking
                if (self.state.chatOpen || self._isWalking) return;

                var currentScrollY = window.scrollY || window.pageYOffset;
                self._scrollDelta += Math.abs(currentScrollY - self._lastScrollY);
                self._lastScrollY = currentScrollY;

                // Trigger walk after scrolling 300px+ total
                if (self._scrollDelta >= 300) {
                    self._scrollDelta = 0;
                    self.triggerWalk();
                }

                // Reset delta after 2 seconds of no scrolling
                clearTimeout(self._scrollWalkTimeout);
                self._scrollWalkTimeout = setTimeout(function () {
                    self._scrollDelta = 0;
                }, 2000);
            });
        },

        /**
         * Trigger the robot walking animation.
         * Robot walks left, turns, walks right, then returns to center.
         */
        triggerWalk: function () {
            if (this._isWalking || this.state.chatOpen) return;
            this._isWalking = true;

            var $launcher = $('#authyo-unified-launcher');
            var self = this;

            // Clear any other animations and start walking
            $launcher.removeClass(this._allRobotClasses);
            $launcher.addClass('authyo-robot-walking');

            // After walk finishes (4.5s), return to idle
            setTimeout(function () {
                $launcher.removeClass('authyo-robot-walking');
                self._isWalking = false;
            }, 4700);
        },

        // ===== FEATURE: Sound Notifications =====
        soundEnabled: true,

        playNotificationSound: function () {
            if (!this.soundEnabled) return;
            try {
                var ctx = new (window.AudioContext || window.webkitAudioContext)();
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = 800;
                osc.type = 'sine';
                gain.gain.value = 0.08;
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
                osc.start(ctx.currentTime);
                osc.stop(ctx.currentTime + 0.3);
            } catch (e) { /* AudioContext not available */ }
        },

        toggleSound: function () {
            this.soundEnabled = !this.soundEnabled;
            var $btn = $('#authyo-unified-sound-toggle');
            $btn.html(this.soundEnabled ? '&#128264;' : '&#128263;');
            $btn.attr('title', this.soundEnabled ? 'Mute' : 'Unmute');
            try { localStorage.setItem('authyo_sound', this.soundEnabled ? '1' : '0'); } catch (e) {}
        },

        loadSoundPreference: function () {
            try {
                var pref = localStorage.getItem('authyo_sound');
                if (pref === '0') this.soundEnabled = false;
            } catch (e) {}
        },

        // ===== FEATURE: Visitor Satisfaction Rating =====
        showRatingPrompt: function () {
            var self = this;
            var $rating = $('<div class="authyo-unified-rating">' +
                '<span class="authyo-unified-rating-text">' + this.escHtml(authyoUnifiedParams.i18n.rate_chat || 'Was this helpful?') + '</span>' +
                '<button class="authyo-unified-rate-btn" data-rating="1" title="Yes">&#128077;</button>' +
                '<button class="authyo-unified-rate-btn" data-rating="0" title="No">&#128078;</button>' +
                '</div>');
            $('#authyo-unified-messages').append($rating);
            this.scrollToBottom();

            $rating.find('.authyo-unified-rate-btn').on('click', function () {
                var rating = $(this).data('rating');
                $rating.html('<span class="authyo-unified-rating-text">' + self.escHtml(authyoUnifiedParams.i18n.thanks_rating || 'Thanks for your feedback!') + '</span>');
                // Send rating to server
                $.ajax({
                    url: authyoUnifiedParams.restUrl + 'rate',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({ session_id: self.getSessionId(), rating: rating })
                });
            });
        },

        getSessionId: function () {
            if (!this._sessionId) {
                try {
                    this._sessionId = sessionStorage.getItem('authyo_session_id');
                    if (!this._sessionId) {
                        this._sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
                        sessionStorage.setItem('authyo_session_id', this._sessionId);
                    }
                } catch (e) {
                    this._sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
                }
            }
            return this._sessionId;
        },

        // ===== FEATURE: Read Receipts / Message Status =====
        appendMessageWithStatus: function (text, sender, isHtml) {
            var color = sender === 'user' ? ' style="background-color:' + escAttr(authyoUnifiedParams.themeColor || '#0073aa') + ';"' : '';
            var content = isHtml ? text : this.formatMessage(text);
            var timeStr = this.getTimeString();
            var statusHtml = sender === 'user' ? '<span class="authyo-unified-msg-status">&#10003;</span>' : '';

            var msgHtml = '<div class="authyo-unified-msg-bubble ' + sender + '"' + color + '>' +
                content +
                '<span class="authyo-unified-msg-time">' + timeStr + ' ' + statusHtml + '</span>' +
                '</div>';

            var $msg = $('<div class="authyo-unified-msg-row ' + sender + '">' + msgHtml + '</div>');
            $('#authyo-unified-messages').append($msg);
            this.scrollToBottom();
            return $msg;
        },

        markDelivered: function ($msg) {
            $msg.find('.authyo-unified-msg-status').html('&#10003;&#10003;');
        },

        // ===== FEATURE: Proactive Chat Triggers =====
        initProactiveTriggers: function () {
            var triggers = authyoUnifiedParams.proactiveTriggers || [];
            if (triggers.length === 0) return;

            var self = this;
            var currentPath = window.location.pathname;

            triggers.forEach(function (trigger) {
                // Check if trigger matches current page
                if (trigger.page && currentPath.indexOf(trigger.page) === -1) return;

                if (trigger.type === 'time') {
                    // Open chat after N seconds
                    setTimeout(function () {
                        if (!self.state.chatOpen && self.state.history.length === 0) {
                            self.toggleChat();
                            if (trigger.message) {
                                self.addBotMessage(trigger.message);
                            }
                        }
                    }, (trigger.delay || 10) * 1000);
                } else if (trigger.type === 'exit_intent') {
                    // Detect mouse leaving viewport (desktop only)
                    $(document).on('mouseleave.authyoProactive', function (e) {
                        if (e.clientY < 5 && !self.state.chatOpen && self.state.history.length === 0) {
                            $(document).off('mouseleave.authyoProactive');
                            self.toggleChat();
                            if (trigger.message) {
                                self.addBotMessage(trigger.message);
                            }
                        }
                    });
                } else if (trigger.type === 'scroll') {
                    // Open after scrolling N% of page
                    var triggered = false;
                    $(window).on('scroll.authyoProactive', function () {
                        if (triggered || self.state.chatOpen) return;
                        var scrollPct = ($(window).scrollTop() / ($(document).height() - $(window).height())) * 100;
                        if (scrollPct >= (trigger.scroll_percent || 50)) {
                            triggered = true;
                            self.toggleChat();
                            if (trigger.message) {
                                self.addBotMessage(trigger.message);
                            }
                        }
                    });
                }
            });
        },

        // ===== FEATURE: Email Transcript =====
        offerTranscript: function () {
            var self = this;
            var $offer = $('<div class="authyo-unified-transcript-offer">' +
                '<button class="authyo-unified-transcript-btn">' + this.escHtml(authyoUnifiedParams.i18n.email_transcript || 'Email me this conversation') + '</button>' +
                '</div>');
            $('#authyo-unified-messages').append($offer);
            this.scrollToBottom();

            $offer.find('.authyo-unified-transcript-btn').on('click', function () {
                $offer.html(
                    '<div class="authyo-unified-transcript-form">' +
                    '<input type="email" id="authyo-unified-transcript-email" placeholder="your@email.com" style="flex:1;padding:6px 10px;border:1px solid #dee2e6;border-radius:8px;font-size:13px;">' +
                    '<button id="authyo-unified-transcript-send" style="padding:6px 14px;border:none;border-radius:8px;background:' + escAttr(authyoUnifiedParams.themeColor || '#0073aa') + ';color:#fff;cursor:pointer;font-size:13px;">Send</button>' +
                    '</div>'
                );
                $('#authyo-unified-transcript-send').on('click', function () {
                    var email = $('#authyo-unified-transcript-email').val().trim();
                    if (!email) return;
                    $.ajax({
                        url: authyoUnifiedParams.restUrl + 'send-transcript',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({ email: email, session_id: self.getSessionId(), messages: self.state.history })
                    });
                    $offer.html('<span style="font-size:12px;color:#6c757d;">' + self.escHtml(authyoUnifiedParams.i18n.transcript_sent || 'Transcript sent!') + '</span>');
                });
            });
        },

        // ===== FEATURE: Business Hours / Offline Mode =====
        checkBusinessHours: function () {
            var hours = authyoUnifiedParams.businessHours;
            if (!hours || !hours.enabled) return true; // no restriction

            var now = new Date();
            var day = now.getDay(); // 0=Sun, 6=Sat
            var time = now.getHours() * 100 + now.getMinutes(); // e.g., 930, 1730

            var schedule = hours.schedule || {};
            var dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
            var today = schedule[dayNames[day]];

            if (!today || today.closed) return false; // closed today

            var open = parseInt(today.open.replace(':', ''), 10);
            var close = parseInt(today.close.replace(':', ''), 10);

            return time >= open && time <= close;
        },

        getOfflineMessage: function () {
            return authyoUnifiedParams.businessHours && authyoUnifiedParams.businessHours.offlineMessage
                ? authyoUnifiedParams.businessHours.offlineMessage
                : authyoUnifiedParams.i18n.offline_message || "We're currently offline. Please leave a message and we'll get back to you!";
        }
    };

    $(document).ready(function () {
        Unified.init();
    });

})(jQuery);
