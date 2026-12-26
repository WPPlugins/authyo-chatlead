/**
 * The chat window. One script for all chat modes:
 *   unified   - AI chat that can also collect contact details
 *   ai_only   - AI chat only
 *   lead_only - contact form as a conversation, no AI
 */
(function ($) {
    'use strict';

    var params = window.authyoUnifiedParams || {};
    var FALLBACK_MARK = '[FALLBACK]';
    var MAX_MESSAGE = 2000;
    var RESEND_WAIT = 60000;

    // Texts added later: a page from a cache can still have the list of an older version
    var NEW_TEXTS = {
        first_code_works: 'If you already got a code, you can still enter it.',
        back_to_chat: 'Back to chat',
        form_kept: 'Your answers are kept. Press "Contact Us" to go on with them.',
        confirm_new: 'Start a new chat? This chat will be deleted.',
        confirm_yes: 'Start new chat',
        cancel: 'Cancel',
        error_contact: 'You can also leave your contact details, and our team will answer you.',
        cut_off: 'The answer is not complete. Please ask again.',
        you_said: 'You:',
        bot_said: 'Assistant:',
        writing: 'The assistant is writing',
        see_lead: '(contact form answer, see the lead)'
    };

    // Text from the settings and translations, with {placeholders} filled in.
    function t(key, values) {
        var text = (params.i18n && params.i18n[key]) || NEW_TEXTS[key] || '';
        $.each(values || {}, function (name, value) {
            text = text.split('{' + name + '}').join(value);
        });
        return text;
    }

    function button(className, text) {
        return $('<button type="button"></button>').addClass(className).text(text || '');
    }

    function icon(path) {
        return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
    }

    var ICONS = {
        soundOn: icon('<path d="M11 5 6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/>'),
        soundOff: icon('<path d="M11 5 6 9H3v6h3l5 4z"/><path d="m16 9 5 6"/><path d="m21 9-5 6"/>'),
        restart: icon('<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/>'),
        close: icon('<path d="M6 6l12 12"/><path d="M18 6 6 18"/>'),
        send: '<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18" aria-hidden="true"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>'
    };

    // Which contact detail a field holds. The server decides; the label is only a fallback.
    function roleOf(field) {
        if (typeof field.role === 'string') return field.role;
        var label = (field.label || '').toLowerCase();
        var type = field.type || 'text';
        if (type === 'email') return 'email';
        if (label.includes('name')) return 'name';
        if (type === 'tel' || label.includes('phone') || label.includes('mobile')) return 'phone';
        if (label.includes('message') || type === 'textarea') return 'message';
        return '';
    }

    // Dial codes where a 0 at the start is part of the number, also from abroad
    var KEEP_ZERO = ['39', '225', '226', '227', '229', '241', '242', '378'];

    // Dial codes where people write something else than 0 before a number at home
    var HOME_PREFIX = { '36': '06', '7': '8', '370': '8' };

    // Digits of a typed phone number, or '' if it cannot be right for the dial code.
    // Without a dial code the number must include one, and keeps its "+".
    function cleanPhone(value, dialCode) {
        // "0044" is another way to write "+44"
        var phone = value.replace(/[\s\-().\/]/g, '').replace(/^00(?=[1-9])/, '+');
        var dial = String(dialCode || '').replace(/\D/g, '');
        if (!dial) return /^\+?[1-9]\d{7,14}$/.test(phone) ? '+' + phone.replace('+', '') : '';
        if (phone.charAt(0) === '+') {
            if (phone.indexOf('+' + dial) !== 0) return '';
            phone = phone.slice(dial.length + 1);
        }
        if (!/^\d+$/.test(phone)) return '';

        // How many digits a number of this country has, where that is known
        var known = (params.phoneLengths || {})[dial.length === 4 && dial.charAt(0) === '1' ? '1x' : dial];
        var range = known || [4, 15 - dial.length];
        function fits(number) {
            return number.length >= range[0] && number.length <= range[1];
        }
        function without(prefix) {
            if (!prefix || phone.indexOf(prefix) !== 0) return '';
            var rest = noZero(phone.slice(prefix.length));
            return fits(rest) ? rest : '';
        }
        // "07911 123456" is dialled as +44 7911 123456
        function noZero(number) {
            return KEEP_ZERO.indexOf(dial) === -1 ? number.replace(/^0/, '') : number;
        }

        var home = without(HOME_PREFIX[dial]);
        if (home) return home;
        if (fits(noZero(phone))) return noZero(phone);
        // Too long: maybe the country code was typed again, without "+"
        return known ? without(dial) || (dial.length === 4 && without(dial.slice(1))) || '' : '';
    }

    var SHA_K = [], SHA_START = [];
    (function () {
        // The constants of SHA-256: parts of the roots of the first 64 prime numbers
        for (var n = 2; SHA_K.length < 64; n++) {
            var prime = true;
            for (var d = 2; d * d <= n; d++) if (n % d === 0) prime = false;
            if (!prime) continue;
            if (SHA_START.length < 8) SHA_START.push((Math.pow(n, 1 / 2) % 1) * 4294967296 | 0);
            SHA_K.push((Math.pow(n, 1 / 3) % 1) * 4294967296 | 0);
        }
    })();

    // The first 32 bits of the SHA-256 hash of a plain text. Browsers offer SHA-256 only on
    // https pages, and one call at a time would be slow.
    function hashStart(text) {
        var length = text.length;
        var words = [];
        var i;
        for (i = 0; i < length; i++) words[i >> 2] |= text.charCodeAt(i) << (24 - i % 4 * 8);
        words[length >> 2] |= 0x80 << (24 - length % 4 * 8);
        var last = ((length + 8 >> 6) + 1) * 16;
        words[last - 1] = length * 8;
        var h = SHA_START.slice();
        var w = [];
        for (var at = 0; at < last; at += 16) {
            var a = h[0], b = h[1], c = h[2], d = h[3], e = h[4], f = h[5], g = h[6], k = h[7];
            for (i = 0; i < 64; i++) {
                if (i < 16) {
                    w[i] = words[at + i] | 0;
                } else {
                    var x = w[i - 15], y = w[i - 2];
                    w[i] = (w[i - 16] + w[i - 7] + ((x >>> 7 | x << 25) ^ (x >>> 18 | x << 14) ^ x >>> 3) +
                        ((y >>> 17 | y << 15) ^ (y >>> 19 | y << 13) ^ y >>> 10)) | 0;
                }
                var t1 = (k + ((e >>> 6 | e << 26) ^ (e >>> 11 | e << 21) ^ (e >>> 25 | e << 7)) + (e & f ^ ~e & g) + SHA_K[i] + w[i]) | 0;
                var t2 = (((a >>> 2 | a << 30) ^ (a >>> 13 | a << 19) ^ (a >>> 22 | a << 10)) + (a & b ^ a & c ^ b & c)) | 0;
                k = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
            }
            h[0] = h[0] + a | 0; h[1] = h[1] + b | 0; h[2] = h[2] + c | 0; h[3] = h[3] + d | 0;
            h[4] = h[4] + e | 0; h[5] = h[5] + f | 0; h[6] = h[6] + g | 0; h[7] = h[7] + k | 0;
        }
        return h[0] >>> 0;
    }

    // Whether an element is in use with the keyboard. After a tap it can have the focus too.
    function keyboardFocus(element) {
        try {
            return element.matches(':focus-visible');
        } catch (e) {
            return document.activeElement === element; // Older browsers
        }
    }

    // "john@example.com" becomes "j***@example.com", "+919876543210" becomes "***3210".
    function maskContact(value) {
        var at = value.indexOf('@');
        return at > 0 ? value.charAt(0) + '***' + value.slice(at) : '***' + value.slice(-4);
    }

    // Text to show while a reply streams in: never the fallback mark, or the start of one.
    function visibleText(text) {
        var at = text.indexOf(FALLBACK_MARK);
        if (at !== -1) return text.slice(0, at);
        for (var n = Math.min(FALLBACK_MARK.length - 1, text.length); n > 0; n--) {
            if (text.slice(-n) === FALLBACK_MARK.slice(0, n)) return text.slice(0, -n);
        }
        return text;
    }

    function emptyState() {
        return {
            mode: 'ai',             // 'ai' or 'lead_capture'
            history: [],            // [{role, content, time, form}], form: part of the contact form (1, or 2 when it was sent)
            leadData: {},
            leadFieldIndex: 0,
            paused: null,           // The visitor went from the form back to the chat: {otp, checking}
            returnAfter: null,      // After this question, go on with returnTo instead of the next question
            returnTo: 'review',     // 'review' or 'submit'
            otp: null,              // Waiting for a code: {type, resendAt}
            sent: null,             // The last code that was sent: {type, contact, way}
            checking: '',           // 'email' or 'phone': a code is needed, but none was sent yet
            authWay: 'sms',
            emailVerified: false,
            phoneVerified: false,
            leadContext: '',        // What the visitor asked before the form
            leadSent: false,
            fallbackCount: 0,
            answers: 0,
            rated: false
        };
    }

    var Chat = {
        state: emptyState(),
        fields: [],                 // Questions of the contact form
        successMessage: '',
        externalForm: false,        // The questions come from Contact Form 7 or WPForms
        countries: [],
        chatOpen: false,
        isSending: false,           // Waiting for an AI answer
        isSubmitting: false,        // Sending the contact details
        generation: 0,              // Goes up when running requests must be ignored
        unread: 0,
        quiet: true,                // The visitor has not used the chat yet: leave their cursor alone

        patterns: {
            // Mail systems and WordPress accept plain letters only
            email: /^[\x21-\x3F\x41-\x7E]+@[A-Za-z0-9.\-]+\.[A-Za-z0-9\-]{2,}$/,
            otp: /^\d{4,6}$/
        },

        init: function () {
            this.$widget = $('#authyo-ai-chat-widget');
            if (!this.$widget.length) {
                if (!params.restUrl) return;
                // The page was built twice, for example by an SEO plugin, and lost the element
                this.$widget = $('<div id="authyo-ai-chat-widget"></div>').addClass(params.containerClass || 'authyo-chat').appendTo('body');
            }

            this.still = !params.animate ||
                !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
            this.$widget.toggleClass('authyo-robot-still', this.still);

            this.loadSessionState();
            this.loadSoundPreference();
            this.render();
            this.bindEvents();
            this.initProactiveTriggers();
            this.initGreeting();
            this.bindScroll();
        },

        // ===== Saved chat (survives a reload, a closed tab and a lost connection) =====
        storageKey: 'authyo_unified_chat_' + (window.location.hostname || 'local'),

        readStorage: function () {
            try {
                var saved = JSON.parse(localStorage.getItem(this.storageKey));
                if (!saved || !Array.isArray(saved.history)) return null;
                if (!saved.savedAt || Date.now() - saved.savedAt > 86400000) { // One day
                    localStorage.removeItem(this.storageKey);
                    return null;
                }
                return saved;
            } catch (e) {
                return null; // Storage not available or damaged
            }
        },

        loadSessionState: function () {
            var saved = this.readStorage();
            if (!saved) return;
            var state = emptyState();
            $.each(state, function (key, empty) {
                if (empty === null || typeof saved[key] === typeof empty) state[key] = saved[key] === undefined ? empty : saved[key];
            });
            state.leadData = state.leadData || {};
            this.state = state;
            this.savedAt = saved.savedAt;
            if (saved.sessionId) this.sessionId = saved.sessionId;
        },

        saveSessionState: function () {
            if (this.starting) return; // Showing the saved chat changes nothing
            this.savedAt = Date.now();
            try {
                localStorage.setItem(this.storageKey, JSON.stringify($.extend({}, this.state, {
                    history: this.state.history.slice(-100),
                    sessionId: this.getSessionId(),
                    savedAt: this.savedAt
                })));
            } catch (e) { /* storage not available */ }

            // The owner's chat record: at most every 5 seconds
            this.unsaved = true;
            clearTimeout(this.saveTimer);
            this.saveTimer = setTimeout(this.saveToServer.bind(this), 5000);
        },

        // Only chats in which the visitor wrote something, and only when something changed.
        saveToServer: function () {
            clearTimeout(this.saveTimer);
            var written = this.state.history.some(function (msg) { return msg.role === 'user'; });
            if (!this.unsaved || !written || !navigator.sendBeacon) return;
            this.unsaved = false;
            var url = params.restUrl + 'log';
            var body = JSON.stringify({
                authyo_pass: this.getPass(),
                session_id: this.getSessionId(),
                messages: this.state.history.slice(-100).map(function (msg) {
                    // Contact details are saved with the lead only, not in the chat record
                    var hidden = msg.form && msg.role === 'user' ? t(msg.form === 1 ? 'not_sent' : 'see_lead') : '';
                    return { role: msg.role, content: hidden || msg.content };
                }),
                has_fallback: this.state.fallbackCount > 0 ? 1 : 0,
                has_lead: this.state.leadSent ? 1 : 0
            });
            // Browsers refuse a beacon of more than 64 KB, which a long chat can reach
            if (!navigator.sendBeacon(url, new Blob([body], { type: 'application/json' }))) {
                $.ajax({ url: url, method: 'POST', contentType: 'application/json', data: body });
            }
        },

        // The chat went on in another tab: show that one, so the tabs do not overwrite each other.
        syncFromOtherTab: function () {
            if (this.isSending || this.isSubmitting) return;
            var saved = this.readStorage();
            if (!saved || saved.savedAt <= (this.savedAt || 0)) return;
            var draft = $('#authyo-unified-input').val();
            var $answer = $('#authyo-unified-lead-input');
            this.leadDraft = $answer.val() ? { label: $answer.attr('aria-label'), text: $answer.val() } : null;
            this.generation++;
            this.loadSessionState();
            $('#authyo-unified-messages').empty();
            this.restore();
            if (draft) $('#authyo-unified-input').val(draft).trigger('input');
        },

        newSessionId: function () {
            this.sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).slice(2, 11);
            try { sessionStorage.setItem('authyo_session_id', this.sessionId); } catch (e) { /* storage not available */ }
        },

        getSessionId: function () {
            if (!this.sessionId) {
                try { this.sessionId = sessionStorage.getItem('authyo_session_id'); } catch (e) { /* storage not available */ }
                if (!this.sessionId) this.newSessionId();
            }
            return this.sessionId;
        },

        // ===== Requests =====
        // Calls done(result, status) once, unless the visitor started a new chat meanwhile.
        // A failed request gives {success: false, code, message, data, timeout}.
        post: function (url, data, done, json, again) {
            var self = this;
            var generation = this.generation;
            data = $.extend({}, data, { authyo_pass: this.getPass() });
            $.ajax({
                url: url,
                method: 'POST',
                timeout: 45000,
                contentType: json ? 'application/json' : 'application/x-www-form-urlencoded; charset=UTF-8',
                data: json ? JSON.stringify(data) : data
            }).done(function (res) {
                if (self.generation === generation) done(res || {}, 200);
            }).fail(function (xhr) {
                if (self.generation !== generation) return;
                var res = xhr.responseJSON || {};
                if (res.code === 'check_needed' && !again) {
                    self.passUntil = 0;
                    self.makePass(function () {
                        if (self.generation === generation) self.post(url, data, done, json, true);
                    });
                    return;
                }
                done({
                    success: false,
                    code: res.code,
                    data: res.data,
                    message: res.message || (xhr.status === 0 ? t('network_error') : ''),
                    timeout: xhr.statusText === 'timeout'
                }, xhr.status);
            });
        },

        // ===== Visitor check =====
        // The browser solves a small calculation and gets a pass. With it the server counts
        // this visitor alone, and not everybody in the same office or mobile network.
        // Nothing waits for it: without a pass the chat works too.
        getPass: function () {
            if (!this.passUntil) {
                try {
                    var saved = JSON.parse(localStorage.getItem('authyo_visitor_pass')) || {};
                    this.pass = String(saved.pass || '');
                    this.passUntil = +saved.until || 0;
                } catch (e) { /* storage not available */ }
            }
            if (this.pass && this.passUntil > Date.now()) return this.pass;
            this.makePass();
            return '';
        },

        makePass: function (done) {
            var self = this;
            this.passWaiting = this.passWaiting || [];
            if (done) this.passWaiting.push(done);
            if (this.passRunning) return;
            this.passRunning = true;

            function end() {
                self.passRunning = false;
                self.passWaiting.splice(0).forEach(function (next) { next(); });
            }

            $.ajax({ url: params.leadRestUrl + 'visitor-check', method: 'POST', timeout: 15000 }).done(function (res) {
                if (!res || !res.check || !(res.bits <= 24)) { end(); return; }
                var limit = Math.pow(2, 32 - res.bits);
                var answer = 0;
                (function work() {
                    var stop = Date.now() + 12; // Short pieces, so the page stays smooth
                    do {
                        if (hashStart(res.check + ':' + answer) < limit) {
                            self.pass = res.check + '.' + answer;
                            self.passUntil = Date.now() + res.seconds * 1000;
                            try {
                                localStorage.setItem('authyo_visitor_pass', JSON.stringify({ pass: self.pass, until: self.passUntil }));
                            } catch (e) { /* storage not available */ }
                            end();
                            return;
                        }
                        answer++;
                    } while (answer % 50 || Date.now() < stop);
                    setTimeout(work, 0);
                })();
            }).fail(end);
        },

        // Questions of the contact form, loaded once when needed.
        loadForm: function () {
            var self = this;
            if (this.formRequest) return this.formRequest;

            function builtin() {
                return $.ajax({ url: params.leadRestUrl + 'form-config' }).then(function (res) {
                    return { fields: res.fields || [], success: res.success_message || '', external: false, codes: res.codes };
                });
            }

            this.formRequest = !params.formSource || params.formSource === 'builtin' ? builtin() :
                $.ajax({ url: params.restUrl + 'form-config-external' }).then(function (res) {
                    return res.success && res.fields && res.fields.length ? { fields: res.fields, success: '', external: true, codes: res.codes } : builtin();
                }, builtin);
            this.formRequest.then(function (form) {
                self.fields = form.fields;
                self.successMessage = form.success;
                self.externalForm = form.external;
                // The page can come from a cache; this is how the settings are now
                if (form.codes) $.extend(params, form.codes);
            }, function () {
                self.formRequest = null; // Try again next time
            });
            return this.formRequest;
        },

        // ===== Robot =====
        getRobotSVG: function () {
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 140" width="110" height="130" class="authyo-robot-svg" aria-hidden="true">' +
                '<defs>' +
                '<radialGradient id="authyo-ub-grad" cx="50%" cy="40%" r="50%"><stop offset="0%" stop-color="#ffffff"/><stop offset="100%" stop-color="#e8e4df"/></radialGradient>' +
                '<radialGradient id="authyo-uh-grad" cx="45%" cy="35%" r="55%"><stop offset="0%" stop-color="#ffffff"/><stop offset="100%" stop-color="#e0dcd7"/></radialGradient>' +
                '<linearGradient id="authyo-uv-grad" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#2a2a3a"/><stop offset="100%" stop-color="#1a1a2a"/></linearGradient>' +
                '<linearGradient id="authyo-ua-grad" x1="0%" y1="0%" x2="100%" y2="100%"><stop class="authyo-accent-stop" offset="0%" stop-color="#FF9A2E"/><stop class="authyo-accent-stop" offset="100%" stop-color="#FF7A00"/></linearGradient>' +
                '<linearGradient id="authyo-uc-grad" x1="0%" y1="0%" x2="0%" y2="100%"><stop class="authyo-accent-stop" offset="0%" stop-color="#FF8C00"/><stop class="authyo-accent-stop" offset="50%" stop-color="#E07800"/><stop class="authyo-accent-stop" offset="100%" stop-color="#CC6D00"/></linearGradient>' +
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

        getRobotMiniSVG: function () {
            return '<svg viewBox="30 5 60 55" width="32" height="32" class="authyo-unified-mini-robot" aria-hidden="true">' +
                '<rect x="36" y="28" width="48" height="25" rx="12" fill="#2a2a3a"/>' +
                '<circle class="authyo-robot-eye" cx="50" cy="40" r="5" fill="#7DE4F7"/><circle class="authyo-robot-eye" cx="70" cy="40" r="5" fill="#7DE4F7"/>' +
                '<path d="M52,48 Q60,53 68,48" fill="none" stroke="#6DD8F7" stroke-width="1.5" stroke-linecap="round"/>' +
                '<polygon class="authyo-accent-fill" points="60,14 57,22 63,22" fill="#FF9A2E"/><circle cx="60" cy="13" r="2" fill="#FFB347"/>' +
                '</svg>';
        },

        // ===== Window =====
        render: function () {
            var $window = $('<div class="authyo-unified-window" id="authyo-unified-window" role="dialog"></div>').attr('aria-label', params.widgetTitle);

            var $info = $('<div class="authyo-unified-header-info"></div>').append(
                $('<span class="authyo-unified-header-title"></span>').text(params.widgetTitle),
                $('<span class="authyo-unified-header-status" id="authyo-unified-status"></span>')
            );
            var $actions = $('<div class="authyo-unified-header-actions"></div>').append(
                this.headerButton('authyo-unified-sound-toggle', '', ''),
                this.headerButton('authyo-unified-new', ICONS.restart, t('new_chat')),
                this.headerButton('authyo-unified-close', ICONS.close, t('close'))
            );
            $window.append(
                $('<div class="authyo-unified-header"></div>').append(
                    $('<div class="authyo-unified-header-left"></div>').append('<div class="authyo-unified-header-avatar">' + this.getRobotMiniSVG() + '</div>', $info),
                    $actions
                ),
                '<div class="authyo-unified-messages" id="authyo-unified-messages" role="log" aria-live="polite" tabindex="0"></div>',
                this.renderQuickActions(),
                '<div class="authyo-unified-input-area" id="authyo-unified-input-area"></div>'
            );
            $window.find('#authyo-unified-messages').attr('aria-label', t('messages'));
            if (params.showBranding) {
                $window.append($('<div class="authyo-unified-footer"></div>').append(
                    $('<a href="https://authyo.io" target="_blank" rel="noopener"></a>').text(t('powered_by'))
                ));
            }

            var $launcher = $('<button type="button" class="authyo-unified-launcher" id="authyo-unified-launcher" aria-expanded="false" aria-controls="authyo-unified-window"></button>')
                .attr('aria-label', t('open_chat', { title: params.widgetTitle }))
                .append('<span class="authyo-unified-launcher-robot">' + this.getRobotSVG() + '</span>');

            this.$widget.empty().append($window, $launcher);
            this.showSoundState();
            this.updateStatus();
            this.restore();
        },

        headerButton: function (id, svg, title) {
            return button('authyo-unified-header-btn').attr({ id: id, title: title, 'aria-label': title }).html(svg);
        },

        // Ready questions and "Contact Us" above the input.
        renderQuickActions: function () {
            var $bar = $('<div class="authyo-unified-quick-actions" id="authyo-unified-quick-actions"></div>');
            if (params.chatMode === 'lead_only') return $bar;
            if (params.chatMode === 'unified') {
                button('authyo-unified-quick-btn authyo-unified-quick-contact', t('contact_us')).appendTo($bar);
            }
            (params.parameterButtons || []).forEach(function (item) {
                button('authyo-unified-quick-btn authyo-unified-param-btn', item.name).attr('data-question', item.trigger).appendTo($bar);
            });
            (params.suggestedQuestions || []).forEach(function (question) {
                button('authyo-unified-quick-btn', question).attr('data-question', question).appendTo($bar);
            });
            return $bar;
        },

        bindEvents: function () {
            var self = this;

            this.$widget
                .on('pointerdown keydown', function () { self.quiet = false; })
                .on('click', '#authyo-unified-launcher', function () { self.quiet = false; self.toggleChat(); })
                .on('click', '#authyo-unified-close', function () { self.closeChat(); })
                .on('click', '#authyo-unified-new', function () { self.confirmNewConversation(); })
                .on('click', '#authyo-unified-sound-toggle', function () { self.toggleSound(); })
                .on('click', '.authyo-unified-quick-contact', function () { self.startLeadCapture('visitor_initiated'); })
                .on('click', '.authyo-unified-quick-btn[data-question]', function () {
                    self.sendAIMessage($(this).attr('data-question'));
                });

            // Escape closes the chat, unless the visitor is busy elsewhere on the page
            $(document).on('keydown', function (e) {
                if (e.key !== 'Escape' || !self.chatOpen || (e.target !== document.body && !self.$widget[0].contains(e.target))) return;
                if (!self.closeConfirm()) self.closeChat();
            });

            // Save when the visitor leaves; look for news from another tab when they come back
            $(window).on('pagehide', function () { self.saveToServer(); }).on('focus', function () { self.syncFromOtherTab(); });
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'hidden') self.saveToServer();
                else self.syncFromOtherTab();
            });
        },

        toggleChat: function () {
            if (this.chatOpen) this.closeChat();
            else this.openChat();
        },

        openChat: function () {
            if (this.chatOpen) return;
            this.chatOpen = true;
            this.hideGreeting();
            $('#authyo-unified-window').addClass('authyo-unified-visible');
            $('#authyo-unified-launcher').addClass('authyo-unified-launcher-open').removeClass('authyo-unified-launcher-away').attr('aria-expanded', 'true');
            this.unread = 0;
            this.showUnread();
            this.updateStatus();
            this.getPass();
            if (params.chatMode !== 'ai_only') this.loadForm(); // Ready when it is needed
            if (!this.state.history.length) this.greet();
            this.scrollToBottom();
            this.focusInput();
            this.startAmbientCycle();
        },

        closeChat: function () {
            if (!this.chatOpen) return;
            this.chatOpen = false;
            this.stopAmbientCycle();
            $('#authyo-unified-confirm').remove();
            this.saveToServer();
            $('#authyo-unified-window').removeClass('authyo-unified-visible');
            $('#authyo-unified-launcher').removeClass('authyo-unified-launcher-open').attr('aria-expanded', 'false').trigger('focus');
        },

        greet: function () {
            if (params.chatMode === 'lead_only') {
                this.addBotMessage(params.leadWelcome || t('lead_only_greeting'));
                this.startLeadCapture('auto');
            } else {
                this.addBotMessage(this.isOpenNow() ? params.welcomeMessage : this.getOfflineMessage());
            }
        },

        // Ask first when there is something to lose.
        confirmNewConversation: function () {
            var self = this;
            if (this.closeConfirm()) return;
            if (!this.state.history.some(function (msg) { return msg.role === 'user'; })) {
                this.newConversation();
                return;
            }
            var $yes = button('authyo-unified-fb-btn primary', t('confirm_yes')).on('click', function () { self.newConversation(); });
            $('<div class="authyo-unified-confirm" id="authyo-unified-confirm" role="group"></div>').attr('aria-label', t('confirm_new')).append(
                $('<span></span>').text(t('confirm_new')), $yes,
                button('authyo-unified-fb-btn', t('cancel')).on('click', function () { self.closeConfirm(); })
            ).insertBefore('#authyo-unified-messages');
            $yes.trigger('focus');
        },

        closeConfirm: function () {
            var $confirm = $('#authyo-unified-confirm');
            if (!$confirm.length) return false;
            $confirm.remove();
            $('#authyo-unified-new').trigger('focus');
            return true;
        },

        newConversation: function () {
            $('#authyo-unified-confirm').remove();
            this.saveToServer(); // The end of the old chat
            this.generation++;
            this.starting = false;
            this.isSending = false;
            this.isSubmitting = false;
            this.state = emptyState();
            this.newSessionId();
            this.stopResendTimer();
            this.removeContactOffer();
            $('#authyo-unified-messages').empty();
            this.showIdleInput();
            this.greet();
            this.saveSessionState();
            this.focusInput();
        },

        // Show the saved chat and go on where the visitor was.
        restore: function () {
            var self = this;
            this.starting = true;
            this.removeContactOffer();
            this.state.history.forEach(function (msg) { self.appendMessage(msg); });
            this.scrollToBottom();
            if (this.state.mode !== 'lead_capture' || params.chatMode === 'ai_only') {
                this.showIdleInput();
                this.starting = false;
                return;
            }
            this.showQuickActions(false);
            this.setInputArea();
            this.restoring = true; // Do not ask the question again that is already on screen
            this.withForm(function () {
                self.goOnWithForm();
                self.starting = false;
            });
        },

        goOnWithForm: function () {
            if (this.state.otp) this.askOtp();
            else if (this.state.checking === 'phone') this.askAuthWay();
            else if (this.state.checking === 'email') this.offerRetry('email');
            else this.nextQuestion();
        },

        // Leave the form without losing the answers.
        backToChat: function () {
            this.stopResendTimer();
            this.state.paused = { otp: this.state.otp, checking: this.state.checking };
            this.showIdleInput();
            this.addBotMessage(t('form_kept'));
            this.focusInput();
        },

        // Normal input after the form: the AI box, or without AI a button to start again.
        showIdleInput: function () {
            var self = this;
            this.state.mode = 'ai';
            this.state.otp = null;
            if (params.chatMode !== 'lead_only') {
                this.showAIInput();
                this.showQuickActions(true);
                return;
            }
            this.showQuickActions(false);
            this.setInputArea(this.primaryButton(t(this.state.leadSent ? 'start_again' : 'leave_details'), function () {
                self.startLeadCapture('visitor_initiated');
            }));
        },

        // ===== AI chat =====
        sendAIMessage: function (text) {
            if (this.isSending || this.state.mode !== 'ai') return;
            var $input = $('#authyo-unified-input');
            var message = (text || $input.val() || '').trim().slice(0, MAX_MESSAGE);
            if (!message) return;

            // Answers given in the contact form are personal: they do not go to the AI
            var history = this.state.history.filter(function (msg) { return !msg.form; }).slice(-10).map(function (msg) {
                return { role: msg.role, content: msg.content };
            });

            this.removeContactOffer();
            this.addUserMessage(message);
            if (!text) $input.val('').trigger('input');
            this.askAI(message, history);
        },

        askAI: function (message, history) {
            this.isSending = true;
            this.setInputDisabled(true);
            this.showTyping();

            if (window.fetch && window.ReadableStream && !this.noStreaming) {
                this.sendStreamingMessage(message, history);
            } else {
                this.sendRegularMessage(message, history);
            }
        },

        // No answer from the AI: offer to ask again, and the contact form.
        aiFailed: function (message, history, text) {
            var self = this;
            var contact = params.chatMode === 'unified';
            this.addBotMessage(text || t('error'));
            if (contact) this.addBotMessage(t('error_contact'));

            var $offer = $('<div class="authyo-unified-fallback-btns"></div>').append(
                button('authyo-unified-fb-btn' + (contact ? '' : ' primary'), t('retry')).on('click', function () {
                    if (self.isSending || self.state.mode !== 'ai') return;
                    self.removeContactOffer();
                    self.askAI(message, history);
                })
            );
            if (contact) {
                button('authyo-unified-fb-btn primary', t('contact_us')).on('click', function () {
                    self.state.leadContext = message;
                    self.startLeadCapture('visitor_initiated');
                }).prependTo($offer);
                this.$widget.addClass('authyo-offers-contact');
            }
            $('#authyo-unified-messages').append($offer);
            this.scrollToBottom();
        },

        // The answer is complete: free the input and show it.
        endAnswer: function (show) {
            this.hideTyping();
            this.isSending = false;
            this.setInputDisabled(false);
            show();
            this.saveSessionState();
            this.focusInput();
        },

        // Answer word by word (server-sent events).
        sendStreamingMessage: function (message, history) {
            var self = this;
            var generation = this.generation;
            var decoder = new TextDecoder();
            var reader = null;
            var timer = null;
            var ended = false;
            var buffer = '';      // Unfinished line from the last network chunk
            var fullText = '';
            var noAnswer = false; // The server says the AI had no answer
            var failed = false;   // The server says the AI has a problem
            var cutOff = false;   // The answer ended too early
            var $partial = null;

            // Every way out goes through here, once. Returns false if there is nothing left to do.
            function end() {
                if (ended) return false;
                ended = true;
                clearTimeout(timer);
                if (reader) reader.cancel().catch(function () {});
                if ($partial) $partial.remove(); // The final answer is added as a normal message
                return self.generation === generation; // false: the visitor started a new chat
            }

            function endWith(show) {
                var el = document.getElementById('authyo-unified-messages');
                var place = $partial && el && !self.isAtEnd() ? el.scrollTop : -1;
                if (end()) self.endAnswer(show);
                if (place >= 0) el.scrollTop = place; // The visitor reads further up
            }

            function endWithProblem(text) {
                endWith(function () { self.aiFailed(message, history, text); });
            }

            function endWithMessage(text) {
                endWith(function () { self.addBotMessage(text); });
            }

            function useRegular() {
                if (end()) self.sendRegularMessage(message, history);
            }

            function wait(ms, onTimeout) {
                clearTimeout(timer);
                timer = setTimeout(onTimeout, ms);
            }

            function finish() {
                if (!fullText.trim()) {
                    if (failed) endWithProblem();
                    else useRegular(); // This server cannot stream: get the answer in one piece
                } else if (noAnswer || fullText.indexOf(FALLBACK_MARK) !== -1) {
                    endWith(function () { self.showFallback(message); });
                } else {
                    endWith(function () {
                        self.addBotMessage(fullText + (cutOff ? '\n\n' + t('cut_off') : ''));
                        self.maybeAskRating();
                    });
                }
            }

            // Returns true when the server says the answer is complete.
            function readLine(line) {
                line = line.trim();
                if (line.indexOf('data: ') !== 0) return false;
                line = line.substring(6);
                if (line === '[DONE]') return true;
                try {
                    var data = JSON.parse(line);
                    fullText += data.chunk || '';
                    if (data.fallback) noAnswer = true;
                    if (data.error) failed = true;
                    if (data.cut) cutOff = true;
                } catch (e) { /* not one of ours */ }
                return false;
            }

            function showPartial() {
                var text = visibleText(fullText);
                if (!text.trim()) return;
                var atEnd = self.isAtEnd();
                if (!$partial) {
                    self.hideTyping();
                    // aria-hidden: screen readers get the finished message instead of every word
                    $partial = $('<div class="authyo-unified-msg-row bot" aria-hidden="true">' +
                        '<div class="authyo-unified-msg-avatar">' + self.getRobotMiniSVG() + '</div>' +
                        '<div class="authyo-unified-msg-bubble bot" dir="auto"><span class="authyo-streaming-text"></span></div></div>');
                    $('#authyo-unified-messages').append($partial);
                }
                $partial.find('.authyo-streaming-text').html(window.authyoFormatMessage(text));
                if (atEnd) self.scrollToBottom();
            }

            function processChunk(result) {
                if (ended) return;
                if (self.generation !== generation) { end(); return; }

                buffer += result.done ? '\n' : decoder.decode(result.value, { stream: true });
                var lines = buffer.split('\n');
                buffer = lines.pop();
                var complete = lines.some(readLine);
                if (!complete && result.done) cutOff = true;
                if (complete || result.done) { finish(); return; }

                showPartial();
                wait(45000, function () { cutOff = true; finish(); }); // Connection went quiet: keep what we have
                return reader.read().then(processChunk);
            }

            wait(60000, function () { endWithProblem(t('timeout')); });

            fetch(params.restUrl + 'chat-stream', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message: message, history: history, authyo_pass: this.getPass() })
            }).then(function (response) {
                if (ended) return;

                // JSON means no stream: a ready answer or an error
                var contentType = response.headers.get('content-type') || '';
                if (contentType.indexOf('application/json') !== -1) {
                    return response.json().then(function (res) {
                        if (res.code === 'check_needed') {
                            useRegular(); // Gets a pass first
                        } else if (res.code === 'no_streaming') {
                            self.noStreaming = true; // This AI provider cannot stream; do not try again
                            useRegular();
                        } else if (response.status === 429) {
                            endWithMessage(t('rate_limited'));
                        } else if (res.success) {
                            endWith(function () { self.showReply(res, message); });
                        } else {
                            endWithProblem();
                        }
                    });
                }

                reader = response.body.getReader();
                return reader.read().then(processChunk);
            }).catch(function () {
                cutOff = true;
                if (fullText.trim()) finish(); // The connection broke: do not pay for a second answer
                else useRegular();
            });
        },

        // Answer in one piece.
        sendRegularMessage: function (message, history) {
            var self = this;
            if (!$('#authyo-unified-typing').length) this.showTyping();
            this.post(params.restUrl + 'chat', { message: message, history: history }, function (res, status) {
                self.endAnswer(function () {
                    if (res.success && res.is_error) self.aiFailed(message, history, res.reply);
                    else if (res.success) self.showReply(res, message);
                    else if (status === 429) self.addBotMessage(t('rate_limited'));
                    else self.aiFailed(message, history, res.timeout ? t('timeout') : status === 0 ? t('network_error') : '');
                });
            }, true);
        },

        showReply: function (res, message) {
            if (res.is_fallback && !res.is_error) {
                this.showFallback(message);
                return;
            }
            this.addBotMessage(res.reply || t('error'));
            if (!res.is_error) this.maybeAskRating();
        },

        // The AI has no answer: say so, and offer the contact form if the owner wants that.
        showFallback: function (question) {
            this.state.fallbackCount++;
            this.state.leadContext = question;
            this.addBotMessage(params.fallbackMessage);
            if (params.chatMode === 'unified' && params.fallbackAction !== 'message') {
                this.addBotMessage(t('contact_prompt'));
                this.showContactOffer();
            }
        },

        showContactOffer: function () {
            var self = this;
            var $offer = $('<div class="authyo-unified-fallback-btns"></div>').append(
                button('authyo-unified-fb-btn primary', t('yes_contact')).on('click', function () {
                    self.addUserMessage(t('yes_contact'));
                    self.startLeadCapture('fallback');
                }),
                button('authyo-unified-fb-btn secondary', t('no_thanks')).on('click', function () {
                    self.removeContactOffer();
                    self.addUserMessage(t('no_thanks'));
                    self.addBotMessage(t('no_thanks_reply'));
                    self.focusInput();
                })
            );
            $('#authyo-unified-messages').append($offer);
            this.$widget.addClass('authyo-offers-contact'); // Hides "Contact Us", which does the same
            this.scrollToBottom();
        },

        removeContactOffer: function () {
            $('.authyo-unified-fallback-btns').remove();
            this.$widget.removeClass('authyo-offers-contact');
        },

        // ===== Contact form =====
        startLeadCapture: function (trigger) {
            if (this.state.mode === 'lead_capture') return; // Already answering: keep the answers
            var self = this;
            if (this.isSending) {
                // An answer still on its way would land in the middle of the form
                this.generation++;
                this.isSending = false;
                this.hideTyping();
            }
            this.removeContactOffer();
            if (this.state.paused) {
                // Go on where the visitor left the form
                $.extend(this.state, { mode: 'lead_capture', paused: null }, this.state.paused);
                this.showQuickActions(false);
                this.setInputArea();
                this.withForm(function () {
                    if (self.state.otp) self.addBotMessage(self.codeSentText(self.state.otp.type));
                    self.goOnWithForm();
                });
                return;
            }
            $.extend(this.state, {
                mode: 'lead_capture', leadData: {}, leadFieldIndex: 0, returnAfter: null,
                otp: null, sent: null, checking: '', emailVerified: false, phoneVerified: false
            });
            this.showQuickActions(false);
            this.setInputArea();
            this.setRobotAnimation('welcoming', 1600);

            if (trigger === 'visitor_initiated') this.addBotMessage(t('lead_intro'));
            if (params.privacyNote) {
                this.addBotMessage(params.privacyNote + (params.privacyUrl ? ' [' + t('privacy_policy') + '](' + params.privacyUrl + ')' : ''));
            }
            this.withForm(function () { self.nextQuestion(); });
        },

        // Run next when the questions are known.
        withForm: function (next) {
            var self = this;
            var generation = this.generation;
            function failed() {
                if (self.generation !== generation) return;
                self.hideTyping();
                self.formRequest = null;
                self.starting = false;
                var last = self.state.history[self.state.history.length - 1];
                if (!last || last.content !== t('error')) self.addBotMessage(t('error'));
                // The answers so far are kept
                self.setInputArea(self.primaryButton(t('retry'), function () {
                    self.setInputArea();
                    self.withForm(next);
                }));
            }
            if (!this.fields.length) this.showTyping();
            this.loadForm().then(function () {
                if (self.generation !== generation) return;
                if (!self.fields.length) { failed(); return; }
                self.hideTyping();
                next();
            }, failed);
        },

        // Two questions may have the same label: the second is kept as "Label (2)".
        metaKey: function (field) {
            var label = field.label || field.name || '';
            var same = this.fields.filter(function (other) { return (other.label || other.name || '') === label && !roleOf(other); });
            var number = same.indexOf(field) + 1;
            return number > 1 ? label + ' (' + number + ')' : label;
        },

        // Keep an answer under its label, and under its field name for CF7/WPForms.
        saveAnswer: function (field, value) {
            var data = this.state.leadData;
            var role = roleOf(field);
            if (role) {
                data[role] = value;
            } else {
                if (!data.meta) data.meta = {};
                data.meta[this.metaKey(field)] = value;
            }
            if (field.name && field.name !== 'phone') {
                data[field.name] = role === 'phone' ? (data.country_code || '') + value : value;
            }
        },

        answerTo: function (field) {
            var data = this.state.leadData;
            var role = roleOf(field);
            if (role === 'phone' && data.phone) return ((data.country_code || '') + ' ' + data.phone).trim();
            return (role ? data[role] : (data.meta || {})[this.metaKey(field)]) || '';
        },

        // Forget an answer, for example when the question is skipped after "Change email".
        clearAnswer: function (field) {
            var data = this.state.leadData;
            var role = roleOf(field);
            if (role) delete data[role];
            if (data.meta) delete data.meta[this.metaKey(field)];
            if (field.name) delete data[field.name];
            if (role === 'email') this.state.emailVerified = false;
            if (role === 'phone') {
                delete data.country_code;
                delete data.country_name;
                this.state.phoneVerified = false;
            }
        },

        questionDone: function () {
            this.state.otp = null;
            this.state.checking = '';
            this.state.leadFieldIndex++;
            this.nextQuestion();
        },

        skipQuestion: function (field) {
            this.clearAnswer(field);
            this.addUserMessage(t('skip'));
            this.questionDone();
        },

        // Ask one question again, then go back to the summary or send at once.
        askAgain: function (index, returnTo) {
            this.state.leadFieldIndex = index;
            this.state.returnAfter = index;
            this.state.returnTo = returnTo;
            this.nextQuestion();
        },

        // The server does not accept a contact detail: ask for it again, then send.
        askContactAgain: function (role) {
            for (var i = 0; i < this.fields.length; i++) {
                if (roleOf(this.fields[i]) === role) {
                    this.state[role + 'Verified'] = false;
                    this.askAgain(i, 'submit');
                    return true;
                }
            }
            return false;
        },

        nextQuestion: function () {
            var self = this;
            var state = this.state;
            state.checking = '';
            if (state.returnAfter !== null && state.leadFieldIndex > state.returnAfter) {
                state.returnAfter = null;
                state.leadFieldIndex = this.fields.length;
                if (state.returnTo === 'submit') {
                    this.submitLead();
                    return;
                }
            }
            if (state.leadFieldIndex >= this.fields.length) {
                if (this.fields.length > 1) this.showReview();
                else this.submitLead();
                return;
            }

            var field = this.fields[state.leadFieldIndex];
            var role = roleOf(field);
            var type = field.type || 'text';
            var own = field.bot_message; // The owner's own question text

            if (role === 'email') {
                this.askEmail(field);
            } else if (role === 'phone') {
                this.askPhone(field);
            } else if (role === 'name') {
                this.askText(field, own || t('ask_name'), 'text');
            } else if (role === 'message') {
                this.askText(field, own && own !== field.label ? own : t('how_can_help'), 'textarea');
            } else if ((type === 'select' || type === 'radio') && (field.options || []).length) {
                this.askChoice(field);
            } else if (type === 'checkbox') {
                this.askCheckbox(field);
            } else if (type === 'email') {
                this.askText(field, own || field.label, type, function (value) { return self.checkEmail(value); });
            } else if (['number', 'date', 'tel', 'textarea'].indexOf(type) !== -1) {
                this.askText(field, own || field.label, type);
            } else {
                this.askText(field, own || field.label, /address/i.test(field.label || '') ? 'textarea' : 'text');
            }
        },

        // Ask in the chat. After a reload the question may still be the last message.
        ask: function (text) {
            var last = this.state.history[this.state.history.length - 1];
            if (this.restoring && last && last.role !== 'user' && last.content === text) return;
            this.addBotMessage(text);
        },

        // --- Text answers ---
        askText: function (field, question, inputType, check) {
            var self = this;
            var role = roleOf(field);
            this.ask(question);

            var $input = inputType === 'textarea' ? $('<textarea rows="2" maxlength="2000"></textarea>') : $('<input maxlength="200">').attr('type', inputType);
            if (inputType === 'number') $input.attr('step', 'any');
            if (role === 'name' || role === 'email') $input.attr('autocomplete', role);
            $input.attr({
                placeholder: field.placeholder || (role && t('ph_' + role)) || '',
                'aria-label': field.label || question
            }).val(this.answerTo(field));

            this.showForm($input, t('next'), function (value) {
                if (!value) {
                    if (self.canSkip(field)) self.skipQuestion(field);
                    else self.showInputError(t('required'));
                    return;
                }
                var problem = role === 'name' && value.length < 2 ? t('invalid_name') : '';
                if (problem) {
                    self.showInputError(problem);
                    return;
                }
                if (check && !check(value)) return;
                self.addUserMessage(value);
                self.saveAnswer(field, value);
                if (role !== 'email') self.questionDone();
                else self.verifyContact(field, 'email');
            });
            this.addSkipLink(field);
        },

        checkEmail: function (value) {
            if (this.patterns.email.test(value)) return true;
            this.showInputError(t('invalid_email'));
            return false;
        },

        askEmail: function (field) {
            var self = this;
            this.askText(field, field.bot_message || t('ask_email'), 'email', function (value) {
                if (!self.checkEmail(value)) return false;
                if (value !== self.state.leadData.email) self.state.emailVerified = false;
                return true;
            });
        },

        // --- Phone: country, number, then how to receive the code ---
        askPhone: function (field) {
            var self = this;
            var data = this.state.leadData;
            var last = this.state.history[this.state.history.length - 1];
            if (this.restoring && data.country_code && last && last.content === t('enter_phone')) {
                this.askPhoneNumber(field);
                return;
            }
            if (this.countries.length) {
                this.askCountry(field);
                return;
            }
            var generation = this.generation;
            this.setInputArea();
            this.showTyping();
            $.getJSON(params.countryListUrl).then(function (res) {
                var list = res && (res.data || res);
                if (Array.isArray(list)) self.countries = list;
            }).always(function () {
                if (self.generation !== generation) return;
                self.hideTyping();
                if (self.countries.length) {
                    self.askCountry(field);
                } else {
                    // No country list on this site: ask for the full number instead
                    data.country_code = '';
                    data.country_name = '';
                    self.askPhoneNumber(field);
                }
            });
        },

        askCountry: function (field) {
            var self = this;
            var data = this.state.leadData;
            this.ask(field.bot_message || t('select_country'));

            var $select = $('<select autocomplete="off"></select>').attr('aria-label', t('select_country_option'))
                .append($('<option value=""></option>').text(t('select_country_option')));
            this.listCountries().forEach(function (country) {
                // The owner gets the English name, whatever the visitor sees
                $('<option></option>').val(country.code).attr('data-name', country.name).text(country.shown + ' (' + country.code + ')')
                    .prop('selected', !!data.country_name && country.name === data.country_name).appendTo($select);
            });

            this.showForm($select, t('next'), function (code) {
                if (!code) {
                    self.showInputError(t('please_select_country'));
                    return;
                }
                data.country_code = code;
                data.country_name = $select.find('option:selected').attr('data-name');
                self.addUserMessage($select.find('option:selected').text());
                self.askPhoneNumber(field);
            });
            this.addSkipLink(field);
        },

        // Countries in the language of the page, the country of the site first.
        listCountries: function () {
            var lang = document.documentElement.lang || 'en';
            var names = null;
            if (!/^en/i.test(lang)) {
                try { names = new Intl.DisplayNames([lang], { type: 'region' }); } catch (e) { /* older browser: English */ }
            }
            var list = this.countries.map(function (country) {
                var shown = country.name;
                try { if (names && country.iso) shown = names.of(country.iso); } catch (e) { /* unknown there */ }
                return { name: country.name, shown: shown, iso: country.iso, code: country.countryCode || country.dial_code || '' };
            });
            if (names) list.sort(function (a, b) { return a.shown.localeCompare(b.shown, lang); });
            var own = list.filter(function (country) { return country.iso && country.iso === params.siteCountry; });
            return own.concat(list);
        },

        askPhoneNumber: function (field) {
            var self = this;
            var data = this.state.leadData;
            var dialCode = data.country_code;
            this.ask(dialCode ? t('enter_phone') : t('enter_full_phone'));

            var $input = $('<input type="tel" inputmode="tel" maxlength="30">').attr({
                placeholder: field.placeholder || t('ph_phone'),
                'aria-label': field.label || t('ph_phone'),
                autocomplete: dialCode ? 'tel-national' : 'tel'
            }).val(data.phone || '');

            this.showForm($input, t('next'), function (value) {
                var phone = cleanPhone(value, dialCode);
                if (!phone) {
                    self.showInputError(dialCode ? t('invalid_phone') : t('enter_full_phone'));
                    return;
                }
                self.addUserMessage(((dialCode || '') + ' ' + phone).trim()); // The full number, to check it
                self.saveAnswer(field, phone);
                var contact = (dialCode || '') + phone;
                if (contact !== self.verifiedPhone) self.state.phoneVerified = false;
                self.verifyContact(field, 'phone');
            });
            this.addSkipLink(field);
        },

        // --- Codes (OTP) ---
        verifyContact: function (field, type) {
            if (field.verify_otp === false || !params.apiConfigured || this.state[type + 'Verified']) this.questionDone();
            else if (type === 'email') this.sendCode('email');
            else this.askAuthWay();
        },

        askAuthWay: function () {
            var self = this;
            this.state.otp = null;
            this.state.checking = 'phone';
            this.ask(t('choose_otp_method'));
            var $list = $('<div class="authyo-unified-option-btns"></div>');
            [['whatsapp', 'WhatsApp'], ['sms', 'SMS'], ['voicecall', t('voice_call')]].forEach(function (way) {
                button('authyo-unified-option-btn', way[1]).on('click', function () {
                    self.state.authWay = way[0];
                    self.addUserMessage(way[1]);
                    self.sendCode('phone');
                }).appendTo($list);
            });
            this.setInputArea($list);
            this.addInputLink(t('change_phone'), function () { self.nextQuestion(); });
        },

        sendCode: function (type) {
            var self = this;
            var data = this.state.leadData;
            var contact = this.contactOf(type);
            var sent = this.state.sent;
            if (!sent || sent.type !== type || sent.contact !== contact) sent = null;
            if (!sent) this.state.otp = null;
            this.state.checking = type;
            this.saveSessionState();
            this.stopResendTimer();
            this.setInputDisabled(true);
            this.showTyping();

            var request = type === 'email' ? { email: data.email } :
                { phone: data.phone, country_code: data.country_code, auth_way: this.state.authWay };
            this.post(params.leadRestUrl + 'send-' + type + '-otp', request, function (res) {
                self.hideTyping();
                self.setInputDisabled(false);
                if (!res.success) {
                    self.addBotMessage(res.message || t('otp_error'));
                    if (!sent) {
                        self.offerRetry(type);
                        return;
                    }
                    // The code from before can still arrive and be entered
                    self.addBotMessage(t('first_code_works'));
                    self.state.authWay = sent.way;
                    self.state.otp = { type: type, resendAt: Date.now() };
                    self.state.checking = '';
                    self.askOtp();
                    return;
                }
                self.state.sent = { type: type, contact: contact, way: self.state.authWay };
                data[type + 'MaskId'] = res.maskId || (res.data && res.data.maskId) || '';
                self.state.otp = { type: type, resendAt: Date.now() + RESEND_WAIT };
                self.state.checking = '';
                self.addBotMessage(self.codeSentText(type));
                self.askOtp();
            });
        },

        codeSentText: function (type) {
            var data = this.state.leadData;
            return type === 'email' ? t('code_sent_email', { contact: maskContact(data.email || '') }) :
                t('code_sent_phone', { contact: maskContact(data.phone || ''), method: { whatsapp: 'WhatsApp', sms: 'SMS' }[this.state.authWay] || t('voice_call') });
        },

        contactOf: function (type) {
            var data = this.state.leadData;
            return type === 'email' ? data.email || '' : (data.country_code || '') + (data.phone || '');
        },

        offerRetry: function (type) {
            var self = this;
            this.setInputArea(this.primaryButton(t('retry'), function () { self.sendCode(type); }));
            this.addCodeLinks(type);
            this.addUnverifiedLink();
        },

        // Only where the owner does not require a code
        addUnverifiedLink: function () {
            var self = this;
            if (params.requireOtp || $('#authyo-unified-unverified').length) return;
            this.addInputLink(t('continue_unverified'), function () {
                self.stopResendTimer();
                self.addUserMessage(t('continue_unverified'));
                self.questionDone();
            }).attr('id', 'authyo-unified-unverified');
        },

        // Ways out for a visitor whose code does not arrive.
        addCodeLinks: function (type) {
            var self = this;
            if (type === 'phone') {
                this.addInputLink(t('try_another_method'), function () { self.stopResendTimer(); self.askAuthWay(); });
            }
            this.addInputLink(t('change_' + type), function () {
                self.stopResendTimer();
                self.state.otp = null;
                self.nextQuestion(); // Still on this question, so it is asked again
            });
        },

        // The code box. It stays open after a wrong code.
        askOtp: function () {
            var self = this;
            var type = this.state.otp.type;
            var $input = $('<input type="text" inputmode="numeric" autocomplete="one-time-code" placeholder="123456">').attr('aria-label', t('otp_code'))
                .on('input', function () {
                    // A pasted code can have spaces, such as "123 456"
                    var digits = this.value.replace(/\D/g, '').slice(0, 6);
                    if (this.value !== digits) this.value = digits;
                });

            this.showForm($input, t('verify'), function (code) {
                if (!self.patterns.otp.test(code)) {
                    self.showInputError(t('invalid_otp'));
                    return;
                }
                self.addUserMessage('\u2022\u2022\u2022\u2022\u2022\u2022'); // The code itself is not shown or saved
                self.verifyCode(type, code);
            });
            this.addInputLink('', function () { self.sendCode(type); }).attr('id', 'authyo-unified-resend-btn');
            this.startResendTimer();
            this.addCodeLinks(type);
        },

        // "Send a new code (42s)", usable when the time is up.
        startResendTimer: function () {
            var self = this;
            var resendAt = this.state.otp.resendAt;
            this.stopResendTimer();
            function update() {
                var seconds = Math.ceil((resendAt - Date.now()) / 1000);
                $('#authyo-unified-resend-btn').prop('disabled', seconds > 0)
                    .text(t('resend_otp') + (seconds > 0 ? ' (' + seconds + 's)' : ''));
                if (seconds > 0) return;
                self.stopResendTimer();
                self.addUnverifiedLink(); // The code did not come in time
            }
            this.resendTimer = setInterval(update, 1000);
            update();
        },

        stopResendTimer: function () {
            clearInterval(this.resendTimer);
        },

        verifyCode: function (type, code) {
            var self = this;
            var data = this.state.leadData;
            var request = { otp: code, maskId: data[type + 'MaskId'] || '' };
            if (type === 'email') {
                request.email = data.email;
            } else {
                request.phone = data.phone;
                request.country_code = data.country_code;
                request.auth_way = this.state.authWay;
            }
            this.stopResendTimer();
            this.setInputDisabled(true);
            this.showTyping();
            this.post(params.leadRestUrl + 'verify-' + type + '-otp', request, function (res) {
                self.hideTyping();
                if (!res.success) {
                    self.addBotMessage(res.message || t('otp_incorrect'));
                    self.askOtp();
                    return;
                }
                self.state[type + 'Verified'] = true;
                self.state.sent = null; // Used, it does not work a second time
                if (type === 'phone') self.verifiedPhone = (data.country_code || '') + data.phone;
                self.addBotMessage(t(type + '_verified'));
                self.questionDone();
            });
        },

        // --- Choices ---
        askChoice: function (field) {
            var self = this;
            var options = field.options;
            this.ask(field.bot_message || field.label);

            function choose(value) {
                self.addUserMessage(value);
                self.saveAnswer(field, value);
                self.questionDone();
            }

            if (options.length > 8) {
                // A long list of buttons would fill the whole chat
                var $select = $('<select></select>').attr('aria-label', field.label).append($('<option value=""></option>').text(t('choose_option')));
                options.forEach(function (option) { $('<option></option>').val(option).text(option).appendTo($select); });
                this.showForm($select, t('next'), function (value) {
                    if (value) choose(value);
                    else self.showInputError(t('choose_one'));
                });
            } else {
                var $list = $('<div class="authyo-unified-option-btns" role="group"></div>').attr('aria-label', field.label);
                options.forEach(function (option) {
                    button('authyo-unified-option-btn', option).on('click', function () { choose(option); }).appendTo($list);
                });
                this.setInputArea($list);
            }
            this.addSkipLink(field);
        },

        askCheckbox: function (field) {
            var self = this;
            var options = field.options || [];
            var $list = $('<div class="authyo-unified-option-btns" role="group"></div>').attr('aria-label', field.label);
            this.ask(field.bot_message || field.label);

            if (!options.length) {
                // One box, such as "I agree to the terms": Yes or No
                ['yes', 'no'].forEach(function (value) {
                    button('authyo-unified-option-btn', t(value)).on('click', function () {
                        if (value === 'no' && field.required) {
                            self.showInputError(t('must_accept'));
                            return;
                        }
                        self.addUserMessage(t(value));
                        self.saveAnswer(field, value);
                        self.questionDone();
                    }).appendTo($list);
                });
                this.setInputArea($list);
                return;
            }

            options.forEach(function (option) {
                button('authyo-unified-option-btn', option).attr('aria-pressed', 'false').on('click', function () {
                    $(this).attr('aria-pressed', $(this).attr('aria-pressed') === 'true' ? 'false' : 'true');
                }).appendTo($list);
            });
            this.setInputArea($list, this.primaryButton(t('next'), function () {
                var chosen = $list.find('[aria-pressed="true"]').map(function () { return $(this).text(); }).get().join(', ');
                if (!chosen) {
                    if (field.required) self.showInputError(t('choose_one'));
                    else self.skipQuestion(field);
                    return;
                }
                self.addUserMessage(chosen);
                self.saveAnswer(field, chosen);
                self.questionDone();
            }));
        },

        // --- Summary and sending ---
        showReview: function () {
            var self = this;
            this.saveSessionState();
            this.ask(t('check_details'));
            var $rows = $('<div class="authyo-unified-review" role="group" tabindex="-1"></div>').attr('aria-label', t('check_details'));
            this.fields.forEach(function (field, index) {
                var label = field.label || field.name;
                $('<div class="authyo-unified-review-row"></div>').append(
                    $('<span class="authyo-unified-review-label"></span>').text(label),
                    $('<span class="authyo-unified-review-value"></span>').text(self.shownAnswer(field)),
                    button('authyo-unified-link-btn', t('edit')).attr('aria-label', t('edit') + ': ' + label).on('click', function () {
                        self.askAgain(index, 'review');
                    })
                ).appendTo($rows);
            });
            this.setInputArea($rows, this.primaryButton(t('send'), function () { self.submitLead(); }));
        },

        shownAnswer: function (field) {
            var answer = this.answerTo(field);
            if (field.type === 'checkbox' && !(field.options || []).length && answer) return t(answer);
            return answer || '-';
        },

        submitLead: function () {
            if (this.isSubmitting) return;
            var self = this;
            this.isSubmitting = true;
            this.setInputDisabled(true);
            this.showTyping();

            var data = $.extend(true, {}, this.state.leadData);
            if (this.state.leadContext) {
                data.meta = $.extend({ 'AI Question': this.state.leadContext }, data.meta);
                data._ai_question = this.state.leadContext;
            }
            data.authyo_chatlead_hp = '';
            data.authyo_session_id = this.getSessionId();

            var url = this.externalForm ? params.restUrl + 'submit-external-form' : params.leadRestUrl + 'submit-lead';
            this.post(url, data, function (res) {
                self.isSubmitting = false;
                self.hideTyping();
                self.setInputDisabled(false);
                if (res.success) self.leadSent();
                else self.leadRefused(res);
            });
        },

        leadSent: function () {
            // The answers are with the owner now: they do not stay in this browser
            this.state.history.forEach(function (msg) {
                if (!msg.form) return;
                msg.form = 2;
                if (msg.role === 'user') msg.content = '\u2022\u2022\u2022\u2022';
            });
            this.addBotMessage(this.successMessage || t('lead_success'));
            this.setRobotAnimation('celebrating', 1500);
            // This lead is done: forget it, so the next one starts clean
            $.extend(this.state, {
                leadData: {}, leadFieldIndex: 0, returnAfter: null, leadContext: '',
                emailVerified: false, phoneVerified: false, leadSent: true
            });
            this.showIdleInput();
            this.saveSessionState();
            this.focusInput();
        },

        leadRefused: function (res) {
            var self = this;
            this.addBotMessage(res.message || t('error'));
            var contact = res.code === 'invalid_email' ? 'email' : res.code === 'invalid_phone' ? 'phone' :
                res.code === 'otp_required' && res.data ? res.data.contact : '';
            if (contact && this.askContactAgain(contact)) return;
            if (contact) {
                // The owner changed the form meanwhile: ask the new questions, with the answers so far
                this.formRequest = null;
                this.fields = [];
                this.state.leadFieldIndex = 0;
                this.withForm(function () { self.nextQuestion(); });
                return;
            }
            if (res.code === 'missing_data') {
                // Everything was skipped: start the form again
                this.state.leadFieldIndex = 0;
                this.nextQuestion();
                return;
            }
            this.setInputArea(this.primaryButton(t('retry'), function () { self.submitLead(); }));
        },

        // ===== Input area =====
        showAIInput: function () {
            var self = this;
            var $counter = $('<div class="authyo-unified-char-counter" id="authyo-unified-char-counter"></div>').hide();
            var $input = $('<textarea id="authyo-unified-input" rows="1"></textarea>').attr({
                placeholder: params.placeholder,
                'aria-label': t('message'),
                maxlength: MAX_MESSAGE
            }).on('input', function () {
                var before = this.offsetHeight;
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight + 2, 100) + 'px';
                if (this.offsetHeight !== before) self.scrollToBottom(); // The box covers the end of the chat
                // Shown only near the end, when it matters
                $counter.text(this.value.length + ' / ' + MAX_MESSAGE).toggle(this.value.length > MAX_MESSAGE * 0.8);
            }).on('keydown', function (e) {
                // isComposing: Enter chooses a word while typing Japanese or Chinese
                if (e.key === 'Enter' && !e.shiftKey && !e.originalEvent.isComposing && e.keyCode !== 229) {
                    e.preventDefault();
                    self.sendAIMessage();
                }
            });
            var $form = $('<form class="authyo-unified-input-form" id="authyo-unified-input-form"></form>').append(
                $input,
                $('<button type="submit" class="authyo-unified-send-btn"></button>').attr({ 'aria-label': t('send'), title: t('send') }).html(ICONS.send)
            ).on('submit', function (e) {
                e.preventDefault();
                self.sendAIMessage();
            });
            this.setInputArea($form, $counter);
        },

        // One question of the contact form. submit(value) gets the trimmed answer.
        showForm: function ($input, buttonText, submit) {
            var self = this;
            var $form = $('<form class="authyo-unified-lead-form" id="authyo-unified-lead-form" novalidate></form>').append(
                $input.attr('id', 'authyo-unified-lead-input'),
                $('<button type="submit" class="authyo-unified-primary-btn"></button>').text(buttonText)
            ).on('submit', function (e) {
                e.preventDefault();
                if ($input.prop('disabled')) return;
                if ($input[0].validity && $input[0].validity.badInput) {
                    self.showInputError($input[0].validationMessage);
                    return;
                }
                submit(($input.val() || '').trim());
            });
            var draft = this.leadDraft; // Typed before another tab was shown
            this.leadDraft = null;
            if (draft && draft.label === $input.attr('aria-label')) $input.val(draft.text);
            this.setInputArea($form);
        },

        primaryButton: function (text, onClick) {
            return button('authyo-unified-primary-btn authyo-unified-wide-btn', text).on('click', onClick);
        },

        // Replace everything under the messages.
        setInputArea: function () {
            var $area = $('#authyo-unified-input-area').empty();
            var state = this.state;
            if (arguments.length && state.mode === 'lead_capture') {
                var $top = $('<div class="authyo-unified-form-top"></div>').appendTo($area);
                if (state.returnAfter === null && state.leadFieldIndex < this.fields.length && this.fields.length > 1) {
                    $('<div class="authyo-unified-progress"></div>').text(t('progress', { current: state.leadFieldIndex + 1, total: this.fields.length })).appendTo($top);
                }
                if (params.chatMode === 'unified') {
                    button('authyo-unified-link-btn authyo-unified-back', t('back_to_chat')).on('click', this.backToChat.bind(this)).appendTo($top);
                }
            }
            $area.append.apply($area, arguments).toggle(arguments.length > 0);
            if (arguments.length) this.restoring = false;
            this.saveSessionState();
            this.scrollToBottom();
            // The button that was used is gone: keyboards and screen readers go on at the new question
            if (arguments.length && !this.starting) this.focusInput();
        },

        // Small text button under the current input.
        addInputLink: function (text, onClick) {
            var $row = $('#authyo-unified-input-area .authyo-unified-link-row');
            if (!$row.length) $row = $('<div class="authyo-unified-link-row"></div>').appendTo('#authyo-unified-input-area');
            var $link = button('authyo-unified-link-btn', text).on('click', onClick).appendTo($row);
            this.scrollToBottom();
            return $link;
        },

        // Where a code is required, the visitor has to verify the email or the phone, but not both.
        canSkip: function (field) {
            if (field.required) return false;
            var role = roleOf(field);
            if (!params.requireOtp || (role !== 'email' && role !== 'phone') || field.verify_otp === false) return true;
            var other = role === 'email' ? 'phone' : 'email';
            return this.state[other + 'Verified'] || (this.state.returnAfter === null &&
                this.fields.slice(this.state.leadFieldIndex + 1).some(function (next) {
                    return roleOf(next) === other && next.verify_otp !== false;
                }));
        },

        addSkipLink: function (field) {
            var self = this;
            if (this.canSkip(field)) this.addInputLink(t('skip'), function () { self.skipQuestion(field); });
        },

        showInputError: function (text) {
            var $area = $('#authyo-unified-input-area');
            var $error = $area.find('.authyo-unified-input-error');
            if (!$error.length) $error = $('<div class="authyo-unified-input-error" id="authyo-unified-input-error" role="alert"></div>').appendTo($area);
            $error.text(text);
            $area.find('input, textarea, select').first().attr({ 'aria-invalid': 'true', 'aria-describedby': 'authyo-unified-input-error' })
                .trigger('focus').one('input change', function () {
                    $(this).removeAttr('aria-invalid aria-describedby');
                    $error.remove();
                });
            this.scrollToBottom();
        },

        showQuickActions: function (show) {
            var $bar = $('#authyo-unified-quick-actions');
            $bar.toggle(show && $bar.children().length > 0).find('button').prop('disabled', false);
            if (show) this.scrollToBottom(); // The bar takes space from the messages
        },

        setInputDisabled: function (disabled) {
            $('#authyo-unified-input-area').find('input, textarea, select, button').prop('disabled', disabled);
            $('#authyo-unified-quick-actions [data-question]').prop('disabled', disabled); // "Contact Us" always works
        },

        focusInput: function () {
            if (this.quiet) return;
            setTimeout(function () {
                if (!Chat.chatOpen || $('#authyo-unified-confirm').length) return;
                var $box = $('#authyo-unified-input, #authyo-unified-lead-input');
                if (!$box.length) $box = $('#authyo-unified-input-area').find('.authyo-unified-review, .authyo-unified-option-btn, .authyo-unified-primary-btn');
                $box.first().trigger('focus');
            }, 100);
        },

        // ===== Messages =====
        addUserMessage: function (text) {
            this.addMessage('user', text);
        },

        addBotMessage: function (text) {
            if (!text) return; // For example an empty welcome text in the settings
            this.addMessage('assistant', text);
            this.setRobotAnimation('talking', 800);
            if (this.chatOpen) {
                this.playNotificationSound();
            } else {
                this.unread++;
                this.showUnread();
            }
        },

        addMessage: function (role, text) {
            var msg = { role: role, content: text, time: Date.now() };
            if (this.state.mode === 'lead_capture') msg.form = 1;
            this.state.history.push(msg);
            this.appendMessage(msg);
            this.scrollToBottom();
            this.saveSessionState();
        },

        appendMessage: function (msg) {
            var sender = msg.role === 'user' ? 'user' : 'bot';
            var $row = $('<div class="authyo-unified-msg-row"></div>').addClass(sender);
            if (sender === 'bot') $row.append('<div class="authyo-unified-msg-avatar">' + this.getRobotMiniSVG() + '</div>');
            var $bubble = $('<div class="authyo-unified-msg-bubble" dir="auto"></div>').addClass(sender).html(window.authyoFormatMessage(msg.content));
            $('<span class="authyo-unified-hidden"></span>').text(t(sender === 'user' ? 'you_said' : 'bot_said') + ' ').prependTo($row);
            if (msg.time) {
                $('<span class="authyo-unified-msg-time"></span>').text(this.timeText(msg.time)).appendTo($bubble);
            }
            $('#authyo-unified-messages').append($row.append($bubble));
        },

        timeText: function (time) {
            return new Date(time).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        },

        showTyping: function () {
            this.hideTyping();
            $('<div class="authyo-unified-typing" id="authyo-unified-typing"><span></span><span></span><span></span></div>')
                .append($('<div class="authyo-unified-hidden"></div>').text(t('writing'))).appendTo('#authyo-unified-messages');
            this.scrollToBottom();
            this.setRobotAnimation('thinking', 0);
        },

        hideTyping: function () {
            $('#authyo-unified-typing').remove();
            this.setRobotAnimation('idle');
        },

        scrollToBottom: function () {
            var el = document.getElementById('authyo-unified-messages');
            if (el) el.scrollTop = el.scrollHeight;
        },

        isAtEnd: function () {
            var el = document.getElementById('authyo-unified-messages');
            return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 40;
        },

        showUnread: function () {
            $('#authyo-unified-unread-badge').remove();
            if (this.unread) {
                $('<span id="authyo-unified-unread-badge" class="authyo-unified-unread-badge"></span>').text(this.unread > 9 ? '9+' : this.unread).appendTo('#authyo-unified-launcher');
            }
        },

        // ===== Greeting beside the robot: once per visit, then it goes away by itself =====
        initGreeting: function () {
            var self = this;
            if (!params.greeting || this.state.history.length) return;
            try { if (sessionStorage.getItem('authyo_greeted')) return; } catch (e) { return; }

            setTimeout(function () {
                if (self.chatOpen) return;
                try { sessionStorage.setItem('authyo_greeted', '1'); } catch (e) { /* storage not available */ }
                self.$widget.append($('<div class="authyo-unified-greeting"></div>').append(
                    button('authyo-unified-greeting-text', params.greeting).on('click', function () { self.quiet = false; self.openChat(); }),
                    button('authyo-unified-greeting-close').attr('aria-label', t('dismiss')).html(ICONS.close).on('click', function () { self.hideGreeting(); })
                ));
                setTimeout(function () { self.hideGreeting(); }, 12000);
            }, 4000);
        },

        hideGreeting: function () {
            $('.authyo-unified-greeting').remove();
        },

        // ===== Robot movements =====
        robotStates: 'authyo-robot-thinking authyo-robot-talking authyo-robot-welcoming authyo-robot-celebrating authyo-robot-watching authyo-robot-nodding authyo-robot-waving authyo-robot-heartbeat authyo-robot-walking',
        ambientStates: [['watching', 2000], ['nodding', 1800], ['waving', 2000], ['heartbeat', 3600]],
        ambientIndex: 0,

        // duration 0: until the next change
        setRobotAnimation: function (name, duration) {
            var self = this;
            if (this.still) return;
            var $launcher = $('#authyo-unified-launcher').removeClass(this.robotStates);
            clearTimeout(this.robotTimer);
            this.robotState = name === 'idle' ? '' : name;
            if (!this.robotState) return;
            $launcher.addClass('authyo-robot-' + name);
            if (duration) this.robotTimer = setTimeout(function () { self.setRobotAnimation('idle'); }, duration);
        },

        // Small movements while the chat is open: after 5 seconds, then every 12.
        startAmbientCycle: function () {
            var self = this;
            if (this.still) return;
            this.stopAmbientCycle();
            this.ambientTimer = setTimeout(function next() {
                if (!self.robotState) {
                    var item = self.ambientStates[self.ambientIndex++ % self.ambientStates.length];
                    self.setRobotAnimation(item[0], item[1]);
                }
                self.ambientTimer = setTimeout(next, 12000);
            }, 5000);
        },

        stopAmbientCycle: function () {
            clearTimeout(this.ambientTimer);
        },

        // While the visitor scrolls: on phones the robot makes room for the text, on larger screens it walks.
        bindScroll: function () {
            var self = this;
            var lastY = window.pageYOffset;
            var walked = 0;
            var resetTimer;
            $(window).on('scroll', function () {
                var y = window.pageYOffset;
                var moved = y - lastY;
                var $launcher = $('#authyo-unified-launcher');
                if (window.innerWidth <= 480) {
                    if (Math.abs(moved) < 10) return;
                    lastY = y;
                    $launcher.toggleClass('authyo-unified-launcher-away', moved > 0 && y > 0 && !self.chatOpen && !keyboardFocus($launcher[0]));
                    return;
                }
                lastY = y;
                $launcher.removeClass('authyo-unified-launcher-away');
                if (self.still || self.chatOpen || self.robotState) return;
                walked += Math.abs(moved);
                clearTimeout(resetTimer);
                resetTimer = setTimeout(function () { walked = 0; }, 2000);
                if (walked >= 300) {
                    walked = 0;
                    self.setRobotAnimation('walking', 4700);
                }
            });
        },

        // ===== Sound =====
        soundEnabled: true,

        playNotificationSound: function () {
            if (!this.soundEnabled || this.quiet) return; // Browsers allow sound only after a click
            try {
                this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)();
                var ctx = this.audio;
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = 800;
                osc.type = 'sine';
                gain.gain.setValueAtTime(0.08, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
                osc.start(ctx.currentTime);
                osc.stop(ctx.currentTime + 0.3);
            } catch (e) { /* no sound on this device */ }
        },

        toggleSound: function () {
            this.soundEnabled = !this.soundEnabled;
            this.showSoundState();
            try { localStorage.setItem('authyo_sound', this.soundEnabled ? '1' : '0'); } catch (e) { /* storage not available */ }
        },

        showSoundState: function () {
            var title = t(this.soundEnabled ? 'sound_off' : 'sound_on'); // What a click does
            $('#authyo-unified-sound-toggle').html(this.soundEnabled ? ICONS.soundOn : ICONS.soundOff).attr({ title: title, 'aria-label': title });
        },

        loadSoundPreference: function () {
            try { this.soundEnabled = localStorage.getItem('authyo_sound') !== '0'; } catch (e) { /* storage not available */ }
        },

        // ===== Rating: once, after the third answer =====
        maybeAskRating: function () {
            var self = this;
            this.state.answers++;
            if (this.state.answers < 3 || this.state.rated) return;
            this.state.rated = true;

            var $rating = $('<div class="authyo-unified-rating"></div>').append($('<span></span>').text(t('rate_chat')));
            [[1, 'yes', '\uD83D\uDC4D'], [0, 'no', '\uD83D\uDC4E']].forEach(function (choice) {
                button('authyo-unified-rate-btn', choice[2]).attr({ title: t(choice[1]), 'aria-label': t(choice[1]) }).on('click', function () {
                    $rating.empty().append($('<span></span>').text(t('thanks_rating')));
                    self.unsaved = true;
                    self.saveToServer(); // The rating belongs to the saved chat
                    self.post(params.restUrl + 'rate', { session_id: self.getSessionId(), rating: choice[0] }, function () {}, true);
                }).appendTo($rating);
            });
            $('#authyo-unified-messages').append($rating);
            this.scrollToBottom();
        },

        // ===== Open by itself (settings) =====
        initProactiveTriggers: function () {
            var self = this;

            // At most once per visit, never over an existing chat or while typing in a form
            function openOnce(trigger) {
                var seen = self.autoOpened;
                try { seen = seen || sessionStorage.getItem('authyo_auto_opened'); } catch (e) { /* storage not available */ }
                var el = document.activeElement;
                var typing = el && (/^(INPUT|TEXTAREA|SELECT|IFRAME)$/.test(el.tagName) || el.isContentEditable);
                if (seen || typing || self.chatOpen || self.state.history.length) return;

                self.autoOpened = true;
                try { sessionStorage.setItem('authyo_auto_opened', '1'); } catch (e) { /* storage not available */ }
                self.openChat();
                if (params.chatMode !== 'lead_only') self.addBotMessage(trigger.message);
            }

            (params.proactiveTriggers || []).forEach(function (trigger) {
                if (trigger.page && window.location.pathname.indexOf(trigger.page) === -1) return;

                if (trigger.type === 'time') {
                    setTimeout(function () { openOnce(trigger); }, (trigger.delay || 10) * 1000);
                } else if (trigger.type === 'exit_intent') {
                    // The mouse leaves at the top of the page (computers only)
                    $(document).on('mouseleave', function (e) {
                        if (e.clientY < 5) openOnce(trigger);
                    });
                } else if (trigger.type === 'scroll') {
                    $(window).on('scroll', function () {
                        var percent = ($(window).scrollTop() / ($(document).height() - $(window).height())) * 100;
                        if (percent >= (trigger.scroll_percent || 50)) openOnce(trigger);
                    });
                }
            });
        },

        // ===== Business hours =====
        isOpenNow: function () {
            var hours = params.businessHours;
            if (!hours || !hours.enabled) return true;

            var now = this.siteTime(hours);
            var dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

            // [opening, closing] of a day as numbers like 930 and 1730, or null when closed
            function hoursOf(day) {
                var d = (hours.schedule || {})[dayNames[day]];
                if (!d || d.closed || !d.open || !d.close) return null;
                var open = parseInt(d.open.replace(':', ''), 10);
                var close = parseInt(d.close.replace(':', ''), 10);
                return open === close ? [0, 2400] : [open, close]; // 00:00 to 00:00: the whole day
            }

            var today = hoursOf(now.day);
            if (today) {
                var overnight = today[1] < today[0]; // For example 18:00 to 02:00
                if (now.time >= today[0] && (overnight || now.time <= today[1])) return true;
            }
            // Past midnight, still in yesterday's overnight hours
            var yesterday = hoursOf((now.day + 6) % 7);
            return !!yesterday && yesterday[1] < yesterday[0] && now.time <= yesterday[1];
        },

        // Day (0 = Sunday) and time (for example 1730) at the site, not on the visitor's clock.
        siteTime: function (hours) {
            if (hours.timezone) {
                try {
                    var parts = {};
                    new Intl.DateTimeFormat('en-US', {
                        timeZone: hours.timezone, weekday: 'short', hour: '2-digit', minute: '2-digit', hour12: false
                    }).formatToParts(new Date()).forEach(function (part) { parts[part.type] = part.value; });
                    return {
                        day: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(parts.weekday),
                        time: (parseInt(parts.hour, 10) % 24) * 100 + parseInt(parts.minute, 10)
                    };
                } catch (e) { /* very old browser: use the offset */ }
            }
            var site = new Date(Date.now() + (parseFloat(hours.gmtOffset) || 0) * 3600000);
            return { day: site.getUTCDay(), time: site.getUTCHours() * 100 + site.getUTCMinutes() };
        },

        updateStatus: function () {
            $('#authyo-unified-status').text(t(this.isOpenNow() ? 'online' : 'offline'));
        },

        getOfflineMessage: function () {
            return (params.businessHours && params.businessHours.offlineMessage) || t('offline_message');
        }
    };

    $(function () { Chat.init(); });

})(jQuery);
