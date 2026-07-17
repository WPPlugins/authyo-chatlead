(function ($) {
    'use strict';

    // Escape string for safe use in HTML attributes
    function escAttr(s) {
        return $('<div>').text(String(s || '')).html().replace(/"/g, '&quot;');
    }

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
            selectedAuthWay: 'sms',
            isMinimized: false,
            botMode: 'advanced', // 'advanced' or 'basic'
            isDragging: false,
            didDrag: false,
            dragStartPos: { x: 0, y: 0 },
            dragOffset: { x: 0, y: 0 },
            savedPosition: null
        },

        // Validation patterns
        patterns: {
            email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
            phone: /^\d+$/,
            name: /^.{2,}$/   // Accept any 2+ character name (international friendly)
        },

        init: function () {
            // Load bot mode from localized settings
            if (typeof authyoChatLeadParams !== 'undefined' && authyoChatLeadParams.botMode) {
                this.state.botMode = authyoChatLeadParams.botMode;
            }

            this.detectScreenSize();
            this.renderLauncher();

            // Apply bot mode settings
            if (this.state.botMode === 'basic') {
                this.applyBasicMode();
            }

            this.fetchConfig();
            // Countries are lazy-loaded when the phone field is reached (see askPhone)
            this.bindWindowResize();
        },

        applyBasicMode: function () {
            const $widget = $('#authyo-chatlead-widget');
            // Add basic mode class to disable animations via CSS
            $widget.addClass('authyo-bot-mode-basic');
        },

        initDraggable: function () {
            const $widget = $('#authyo-chatlead-widget');
            const $launcher = $('#authyo-chatlead-launcher');

            // Load saved position from localStorage
            this.loadWidgetPosition();

            // Helper: get clientX/clientY from mouse or touch event (viewport-relative)
            const getPointer = (e) => {
                if (e.touches && e.touches.length) {
                    return { clientX: e.touches[0].clientX, clientY: e.touches[0].clientY };
                }
                return { clientX: e.clientX, clientY: e.clientY };
            };

            // Drag start handler (mouse + touch)
            const onDragStart = (e) => {
                if ($(e.target).closest('.authyo-chatlead-close-btn, .authyo-robot-minimize-btn').length) {
                    return;
                }

                const ptr = getPointer(e);
                this.state.isDragging = true;
                this.state.didDrag = false;
                this.state.dragStartPos = { x: ptr.clientX, y: ptr.clientY };
                const rect = $widget[0].getBoundingClientRect();

                // Ensure widget stays fixed so it doesn't scroll with the page
                $widget.css({
                    position: 'fixed',
                    left: rect.left + 'px',
                    top: rect.top + 'px',
                    right: 'auto',
                    bottom: 'auto'
                });

                this.state.dragOffset = {
                    x: ptr.clientX - rect.left,
                    y: ptr.clientY - rect.top
                };

            };

            // Drag move handler (mouse + touch)
            const onDragMove = (e) => {
                if (!this.state.isDragging) return;

                const ptr = getPointer(e);

                // Mark as actual drag only after moving 5px+ (prevents click conflicts)
                if (!this.state.didDrag) {
                    const dx = ptr.clientX - this.state.dragStartPos.x;
                    const dy = ptr.clientY - this.state.dragStartPos.y;
                    if (Math.abs(dx) < 5 && Math.abs(dy) < 5) return;
                    this.state.didDrag = true;
                    $widget.addClass('authyo-dragging');
                }

                // Only prevent default (text selection, etc.) during actual drag
                if (e.cancelable) e.preventDefault();

                const newLeft = ptr.clientX - this.state.dragOffset.x;
                const newTop = ptr.clientY - this.state.dragOffset.y;

                const $launcher = $('#authyo-chatlead-launcher');
                const launcherWidth = $launcher.outerWidth() || 120;
                const launcherHeight = $launcher.outerHeight() || 140;
                const isChatOpen = $('#authyo-chatlead-window').hasClass('authyo-chatlead-open');
                const chatWindowWidth = isChatOpen ? ($('#authyo-chatlead-window').outerWidth() || 350) : 0;

                // Keep widget within viewport bounds (fixed positioning = viewport coords)
                const padding = 5;
                const viewportWidth = window.innerWidth;
                const viewportHeight = window.innerHeight;
                // Launcher extends LEFT from widget position, so minLeft must keep it on screen
                // Chat window also extends left, so use the wider of the two
                const leftExtent = Math.max(launcherWidth, chatWindowWidth);
                const minLeft = leftExtent + padding;
                const minTop = padding;
                // Widget position IS the right edge (0-width container), so go near viewport right
                const maxLeft = viewportWidth - padding;
                const maxTop = viewportHeight - launcherHeight - padding;

                const constrainedLeft = Math.max(minLeft, Math.min(newLeft, maxLeft));
                const constrainedTop = Math.max(minTop, Math.min(newTop, maxTop));

                $widget.css({
                    left: constrainedLeft + 'px',
                    top: constrainedTop + 'px',
                    right: 'auto',
                    bottom: 'auto'
                });
            };

            // Drag end handler (mouse + touch)
            const onDragEnd = () => {
                if (this.state.isDragging) {
                    this.state.isDragging = false;
                    const $widget = $('#authyo-chatlead-widget');
                    $widget.removeClass('authyo-dragging');

                    if (this.state.didDrag) {
                        const position = {
                            left: parseInt($widget.css('left')) || 0,
                            top: parseInt($widget.css('top')) || 0
                        };
                        this.saveWidgetPosition(position);

                        // Reset didDrag after click event fires (click fires after mouseup)
                        setTimeout(() => { this.state.didDrag = false; }, 50);
                    }
                }
            };

            // Bind mouse events
            $launcher.on('mousedown.authyoDrag', onDragStart);
            $(document).on('mousemove.authyoDrag', onDragMove);
            $(document).on('mouseup.authyoDrag', onDragEnd);

            // Bind touch events
            $launcher.on('touchstart.authyoDrag', onDragStart);
            $(document).on('touchmove.authyoDrag', onDragMove);
            $(document).on('touchend.authyoDrag touchcancel.authyoDrag', onDragEnd);
        },

        saveWidgetPosition: function (position) {
            try {
                localStorage.setItem('authyo_chatlead_position_' + window.location.hostname, JSON.stringify(position));
                this.state.savedPosition = position;
            } catch (e) {
                // localStorage might be unavailable in private mode
                console.warn('Could not save widget position:', e);
            }
        },

        loadWidgetPosition: function () {
            try {
                const saved = localStorage.getItem('authyo_chatlead_position_' + window.location.hostname);
                if (saved) {
                    const position = JSON.parse(saved);
                    const $widget = $('#authyo-chatlead-widget');
                    const $launcher = $('#authyo-chatlead-launcher');
                    const launcherWidth = $launcher.outerWidth() || 120;
                    const launcherHeight = $launcher.outerHeight() || 140;

                    // Validate position is within current viewport
                    const maxLeft = window.innerWidth - 5;
                    const maxTop = window.innerHeight - launcherHeight - 5;
                    const safeLeft = Math.max(launcherWidth + 5, Math.min(position.left, maxLeft));
                    const safeTop = Math.max(5, Math.min(position.top, maxTop));

                    $widget.css({
                        position: 'fixed',
                        left: safeLeft + 'px',
                        top: safeTop + 'px',
                        right: 'auto',
                        bottom: 'auto'
                    });
                    this.state.savedPosition = { left: safeLeft, top: safeTop };
                }
            } catch (e) {
                console.warn('Could not load widget position:', e);
            }
        },

        detectScreenSize: function () {
            const width = window.innerWidth;
            const $widget = $('#authyo-chatlead-widget');

            // Remove all existing size classes
            $widget.removeClass('authyo-size-phone authyo-size-tablet authyo-size-desktop authyo-size-wide');

            // Add appropriate size class based on screen width
            if (width < 480) {
                $widget.addClass('authyo-size-phone');
            } else if (width < 768) {
                $widget.addClass('authyo-size-tablet');
            } else if (width < 1920) {
                $widget.addClass('authyo-size-desktop');
            } else {
                $widget.addClass('authyo-size-wide');
            }
        },

        bindWindowResize: function () {
            let resizeTimeout;
            $(window).on('resize.authyoRobot', () => {
                clearTimeout(resizeTimeout);
                resizeTimeout = setTimeout(() => {
                    this.detectScreenSize();
                }, 250); // Debounce resize events
            });
        },

        minimizeChat: function () {
            const $widget = $('#authyo-chatlead-widget');
            const $launcher = $('#authyo-chatlead-launcher');
            const $window = $('#authyo-chatlead-window');
            const $minimizeBtn = $('#authyo-robot-minimize-btn');

            // Only show minimize button on smaller screens
            const screenWidth = window.innerWidth;
            if (screenWidth >= 768) {
                // On desktop, don't show minimize - just hide window
                $window.addClass('authyo-chatlead-minimized');
                this.state.isMinimized = true;
                return;
            }

            $widget.addClass('authyo-chatlead-widget-minimized');
            $launcher.addClass('authyo-robot-minimized');
            $window.addClass('authyo-chatlead-minimized');
            $minimizeBtn.hide();
            this.state.isMinimized = true;
        },

        maximizeChat: function () {
            const $widget = $('#authyo-chatlead-widget');
            const $launcher = $('#authyo-chatlead-launcher');
            const $window = $('#authyo-chatlead-window');
            const $minimizeBtn = $('#authyo-robot-minimize-btn');

            $widget.removeClass('authyo-chatlead-widget-minimized');
            $launcher.removeClass('authyo-robot-minimized');
            $window.removeClass('authyo-chatlead-minimized');

            // Show minimize button on smaller screens
            const screenWidth = window.innerWidth;
            if (screenWidth < 768) {
                $minimizeBtn.show();
            }

            this.state.isMinimized = false;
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

        fetchCountries: function (callback) {
            $.getJSON(authyoChatLeadParams.countryListUrl, (data) => {
                this.state.countries = data.data || data || [];
                if (typeof callback === 'function') {
                    callback();
                }
            }).fail(() => {
                // console.error('Authyo ChatLead: Failed to load countries');
                if (typeof callback === 'function') {
                    callback();
                }
            });
        },

        getRobotSVG: function () {
            return `
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 140" width="110" height="130" class="authyo-robot-svg">
                <defs>
                    <!-- Body gradient - white/cream 3D look -->
                    <radialGradient id="authyo-body-grad" cx="50%" cy="40%" r="50%">
                        <stop offset="0%" stop-color="#ffffff"/>
                        <stop offset="100%" stop-color="#e8e4df"/>
                    </radialGradient>
                    <!-- Head gradient -->
                    <radialGradient id="authyo-head-grad" cx="45%" cy="35%" r="55%">
                        <stop offset="0%" stop-color="#ffffff"/>
                        <stop offset="100%" stop-color="#e0dcd7"/>
                    </radialGradient>
                    <!-- Visor/face gradient - dark screen -->
                    <linearGradient id="authyo-visor-grad" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#2a2a3a"/>
                        <stop offset="100%" stop-color="#1a1a2a"/>
                    </linearGradient>
                    <!-- Orange accent gradient -->
                    <linearGradient id="authyo-accent-grad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#FF9A2E"/>
                        <stop offset="100%" stop-color="#FF7A00"/>
                    </linearGradient>
                    <!-- Cape gradient -->
                    <linearGradient id="authyo-cape-grad" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#FF8C00"/>
                        <stop offset="50%" stop-color="#E07800"/>
                        <stop offset="100%" stop-color="#CC6D00"/>
                    </linearGradient>
                    <!-- Eye glow -->
                    <radialGradient id="authyo-eye-glow" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="#B8F0FF"/>
                        <stop offset="60%" stop-color="#6DD8F7"/>
                        <stop offset="100%" stop-color="#44C8EE"/>
                    </radialGradient>
                    <!-- Shadow -->
                    <radialGradient id="authyo-shadow-grad" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="rgba(0,0,0,0.15)"/>
                        <stop offset="100%" stop-color="rgba(0,0,0,0)"/>
                    </radialGradient>
                </defs>

                <g class="authyo-robot-body-group">
                    <!-- Ground shadow -->
                    <ellipse cx="60" cy="136" rx="30" ry="4" fill="url(#authyo-shadow-grad)"/>

                    <!-- === CAPE === -->
                    <g class="authyo-robot-cape">
                        <path d="M42,68 Q38,70 35,90 Q33,105 38,118 Q40,122 45,120 L50,85 Z" fill="url(#authyo-cape-grad)"/>
                        <path d="M78,68 Q82,70 85,90 Q87,105 82,118 Q80,122 75,120 L70,85 Z" fill="url(#authyo-cape-grad)"/>
                        <!-- Cape back panel -->
                        <path d="M42,68 Q60,72 78,68 Q82,85 82,105 Q80,122 60,125 Q40,122 38,105 Q38,85 42,68Z" fill="url(#authyo-cape-grad)" opacity="0.6"/>
                    </g>

                    <!-- === LEGS === -->
                    <g class="authyo-robot-leg-left-group">
                        <rect x="43" y="108" width="12" height="14" rx="5" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                        <ellipse cx="49" cy="125" rx="10" ry="6" fill="url(#authyo-accent-grad)"/>
                    </g>
                    <g class="authyo-robot-leg-right-group">
                        <rect x="65" y="108" width="12" height="14" rx="5" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                        <ellipse cx="71" cy="125" rx="10" ry="6" fill="url(#authyo-accent-grad)"/>
                    </g>

                    <!-- === BODY/TORSO (with breathing group) === -->
                    <g class="authyo-robot-torso">
                        <ellipse cx="60" cy="88" rx="24" ry="26" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>

                        <!-- Body logo/emblem circle -->
                        <circle cx="60" cy="86" r="10" fill="none" stroke="url(#authyo-accent-grad)" stroke-width="2"/>
                        <!-- Emblem letter C -->
                        <path d="M64,81 A6,6 0 1,0 64,91" fill="none" stroke="url(#authyo-accent-grad)" stroke-width="2" stroke-linecap="round"/>
                        <!-- Small lightning accent on emblem -->
                        <path d="M62,83 L60,87 L63,86 L61,90" fill="none" stroke="url(#authyo-accent-grad)" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </g>

                    <!-- === ARMS === -->
                    <!-- Left arm (on hip) -->
                    <g class="authyo-robot-hand-left">
                        <path d="M37,78 Q28,82 30,92 Q31,95 34,94" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                        <circle cx="31" cy="93" r="5" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                    </g>
                    <!-- Right arm (waving) -->
                    <g class="authyo-robot-hand-right">
                        <path d="M83,78 Q92,74 90,65 Q89,62 86,63" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                        <circle cx="89" cy="63" r="5" fill="url(#authyo-body-grad)" stroke="#d5d0ca" stroke-width="0.5"/>
                    </g>

                    <!-- === HEAD GROUP (for tilt on hover) === -->
                    <g class="authyo-robot-head-group">
                        <!-- Head - large rounded -->
                        <ellipse cx="60" cy="42" rx="30" ry="28" fill="url(#authyo-head-grad)" stroke="#d5d0ca" stroke-width="0.5"/>

                        <!-- Orange head rim/visor frame -->
                        <path d="M34,42 Q34,28 60,24 Q86,28 86,42 Q86,48 82,50 L38,50 Q34,48 34,42Z" fill="none" stroke="url(#authyo-accent-grad)" stroke-width="2"/>

                        <!-- Visor/Face screen -->
                        <rect x="36" y="28" width="48" height="25" rx="12" fill="url(#authyo-visor-grad)"/>

                        <!-- === EYES === -->
                        <g class="authyo-robot-eyes-group">
                            <!-- Left eye -->
                            <circle class="authyo-robot-eye authyo-robot-eye-left" cx="50" cy="40" r="7" fill="#7DE4F7"/>
                            <circle class="authyo-robot-pupil authyo-robot-pupil-left" cx="48" cy="38.5" r="2.2" fill="white" opacity="0.8"/>
                            <!-- Right eye -->
                            <circle class="authyo-robot-eye authyo-robot-eye-right" cx="70" cy="40" r="7" fill="#7DE4F7"/>
                            <circle class="authyo-robot-pupil authyo-robot-pupil-right" cx="68" cy="38.5" r="2.2" fill="white" opacity="0.8"/>
                        </g>

                        <!-- Smile -->
                        <path class="authyo-robot-smile" d="M52,48 Q60,53 68,48" fill="none" stroke="#6DD8F7" stroke-width="1.5" stroke-linecap="round" opacity="0.9"/>

                        <!-- === EAR PIECES === -->
                        <rect x="28" y="37" width="6" height="10" rx="3" fill="url(#authyo-accent-grad)" opacity="0.8"/>
                        <rect x="86" y="37" width="6" height="10" rx="3" fill="url(#authyo-accent-grad)" opacity="0.8"/>

                        <!-- === ANTENNA/HORNS === -->
                        <g class="authyo-robot-antenna-group">
                            <polygon points="60,14 57,22 63,22" fill="url(#authyo-accent-grad)"/>
                            <circle class="authyo-robot-antenna-tip" cx="60" cy="13" r="2.5" fill="#FFB347"/>
                            <polygon points="42,20 40,26 44,26" fill="url(#authyo-accent-grad)" opacity="0.8"/>
                            <polygon points="78,20 76,26 80,26" fill="url(#authyo-accent-grad)" opacity="0.8"/>
                        </g>
                    </g>
                </g>
            </svg>`;
        },

        renderLauncher: function () {
            const robotSVG = this.getRobotSVG();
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
                    <div class="authyo-robot-speech" id="authyo-robot-speech">Hi! 👋</div>
                    <div class="authyo-robot-particles" id="authyo-robot-particles"></div>
                    <div class="authyo-robot-zzz" id="authyo-robot-zzz" style="display:none;"><span>Z</span><span>Z</span><span>Z</span></div>
                    <div class="authyo-robot-stars" id="authyo-robot-stars"><span>⭐</span><span>💫</span><span>⭐</span></div>
                    <div class="authyo-robot-minimize-btn" id="authyo-robot-minimize-btn" aria-label="Minimize chat" role="button" tabindex="0" style="display:none;">−</div>
                    ${robotSVG}
                </div>
            `;
            $('#authyo-chatlead-widget').html(html);

            // Initialize minimize button visibility based on screen size
            const screenWidth = window.innerWidth;
            if (screenWidth < 768) {
                $('#authyo-robot-minimize-btn').show();
            }

            this.bindEvents();
            this.initDraggable();
            this.startRobotGreeting();
        },

        // Rotating greeting messages (set by time-of-day on init)
        greetings: [],
        greetingIndex: 0,
        isWalking: false,
        scrollWalkTimeout: null,

        // Start greeting interval (clears any existing one first to prevent duplicates)
        startGreetInterval: function () {
            clearInterval(this.robotGreetInterval);
            if (!this.isGreetingEnabled()) return;
            this.robotGreetInterval = setInterval(() => {
                if (!$('#authyo-chatlead-window').hasClass('authyo-chatlead-open') && !this.isWalking && !this.isSleeping) {
                    this.showNextGreeting();
                }
            }, 6000);
        },

        startRobotGreeting: function () {
            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Set greetings from admin settings or time-based fallback
            this.greetings = this.getGreetingMessages();
            const greetingEnabled = this.isGreetingEnabled();

            // In basic mode, skip all animations completely
            if (this.state.botMode === 'basic') {
                if (greetingEnabled) {
                    speech.text(this.greetings[0]);
                    speech.addClass('authyo-speech-visible authyo-speech-idle');
                }
                // Just show static robot, no animation classes
                return;
            }

            if (greetingEnabled) {
                speech.text(this.greetings[0]);
            }

            // After entrance animation completes (0.8s), start waving + excited blink
            setTimeout(() => {
                launcher.addClass('authyo-robot-waving authyo-robot-greeting');
                this.setEmotion('happy', 2000);
                this.spawnParticles('sparkle', 4);
                // Head nod mid-wave for welcoming gesture
                setTimeout(() => {
                    launcher.addClass('authyo-robot-nodding');
                }, 500);
                setTimeout(() => {
                    launcher.removeClass('authyo-robot-nodding');
                }, 1700);
            }, 900);

            // After wave starts, show speech bubble (1.3s) - only if greeting enabled
            if (greetingEnabled) {
                setTimeout(() => {
                    speech.addClass('authyo-speech-visible');
                }, 1300);
            }

            // After wave animation ends, start idle bobbing (2.2s)
            setTimeout(() => {
                launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                launcher.addClass('authyo-robot-idle');
                if (greetingEnabled) {
                    speech.removeClass('authyo-speech-visible');
                    speech.addClass('authyo-speech-visible authyo-speech-idle');
                }
            }, 2200);

            // Repeat greeting every 6 seconds with rotating messages (only if enabled)
            this.startGreetInterval();

            // Listen for scroll to trigger walking
            this.bindScrollWalk();

            // Start random idle behaviors
            this.startIdleBehaviors();

            // Start sleep watcher
            this.startSleepWatch();
        },

        showNextGreeting: function () {
            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Cycle to next greeting
            this.greetingIndex = (this.greetingIndex + 1) % this.greetings.length;

            // Hide current speech
            speech.removeClass('authyo-speech-visible authyo-speech-idle');
            speech.addClass('authyo-speech-hiding');

            // Wave + excited blink + happy emotion
            launcher.addClass('authyo-robot-waving authyo-robot-greeting');
            this.setEmotion('happy', 1800);
            this.spawnParticles('sparkle', 2);

            // After short hide, update text and show new greeting
            setTimeout(() => {
                speech.text(this.greetings[this.greetingIndex]);
                speech.removeClass('authyo-speech-hiding');
                speech.addClass('authyo-speech-visible');
            }, 350);

            // End wave + go back to idle
            setTimeout(() => {
                launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                speech.addClass('authyo-speech-idle');
            }, 1400);
        },

        bindScrollWalk: function () {
            // Skip scroll walk in basic mode
            if (this.state.botMode === 'basic') {
                return;
            }

            let lastScrollY = window.scrollY || window.pageYOffset;
            let scrollDelta = 0;

            $(window).on('scroll.authyoRobot', () => {
                if ($('#authyo-chatlead-window').hasClass('authyo-chatlead-open')) return;
                if (this.isWalking) return;

                const currentScrollY = window.scrollY || window.pageYOffset;
                scrollDelta += Math.abs(currentScrollY - lastScrollY);
                lastScrollY = currentScrollY;

                // Trigger walk after scrolling 300px+ total
                if (scrollDelta >= 300) {
                    scrollDelta = 0;
                    this.triggerWalk();
                }

                // Reset delta after pause
                clearTimeout(this.scrollWalkTimeout);
                this.scrollWalkTimeout = setTimeout(() => {
                    scrollDelta = 0;
                }, 2000);
            });
        },

        triggerWalk: function () {
            if (this.isWalking) return;
            this.isWalking = true;

            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Hide speech and stop idle/hover
            speech.removeClass('authyo-speech-visible authyo-speech-idle');
            speech.addClass('authyo-speech-hiding');
            launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-greeting authyo-robot-hover-jump authyo-robot-hover-tilt');

            // Start 3D walking with dust effects
            launcher.addClass('authyo-robot-walking');
            this.setEmotion('neutral');

            // Spawn dust puffs during walk phases
            setTimeout(() => this.spawnParticles('dust', 3), 500);
            setTimeout(() => this.spawnParticles('dust', 3), 1800);
            setTimeout(() => this.spawnParticles('dust', 2), 3200);

            // After walk finishes (4.5s), return to idle with a new greeting
            setTimeout(() => {
                launcher.removeClass('authyo-robot-walking');
                launcher.addClass('authyo-robot-idle');

                // Show a greeting after the walk
                speech.removeClass('authyo-speech-hiding');
                this.greetingIndex = (this.greetingIndex + 1) % this.greetings.length;
                speech.text(this.greetings[this.greetingIndex]);
                speech.addClass('authyo-speech-visible');

                // Wave after walk
                launcher.addClass('authyo-robot-waving authyo-robot-greeting');
                setTimeout(() => {
                    launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                    speech.addClass('authyo-speech-idle');
                }, 1200);

                this.isWalking = false;
            }, 4700);
        },

        // Hover interaction state
        hoverCooldown: false,
        isHovering: false,

        // Multi-click fall detection
        rapidClickCount: 0,
        rapidClickTimer: null,
        isFalling: false,
        CLICK_WINDOW: 600, // ms between clicks to count as rapid

        bindEvents: function () {
            // Close button always works normally
            $('.authyo-chatlead-close-btn').on('click', () => {
                this.toggleChat();
            });

            // Launcher click: detect rapid clicks OR open chat
            $('#authyo-chatlead-launcher').on('click', (e) => {
                // Suppress click if user just dragged the widget
                if (this.state.didDrag) {
                    this.state.didDrag = false;
                    e.stopPropagation();
                    return;
                }

                // Basic mode: just toggle chat immediately, no easter eggs
                if (this.state.botMode === 'basic') {
                    this.toggleChat();
                    return;
                }

                // If falling/recovering, ignore clicks
                if (this.isFalling) {
                    e.stopPropagation();
                    return;
                }

                this.rapidClickCount++;
                clearTimeout(this.rapidClickTimer);

                if (this.rapidClickCount >= 5) {
                    // 5+ clicks: FALL DOWN!
                    e.stopPropagation();
                    this.rapidClickCount = 0;
                    this.triggerFallDown();
                    return;
                }

                if (this.rapidClickCount >= 3) {
                    // 3-4 clicks: dizzy wobble
                    e.stopPropagation();
                    this.triggerDizzy();
                    this.rapidClickTimer = setTimeout(() => {
                        this.rapidClickCount = 0;
                    }, this.CLICK_WINDOW);
                    return;
                }

                // 1-2 clicks: normal open (with small delay to detect rapid)
                this.rapidClickTimer = setTimeout(() => {
                    if (this.rapidClickCount <= 2 && !this.isFalling) {
                        this.rapidClickCount = 0;
                        this.toggleChat();
                    }
                    this.rapidClickCount = 0;
                }, this.CLICK_WINDOW);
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

            // Minimize button click
            $('#authyo-robot-minimize-btn').on('click', (e) => {
                e.stopPropagation();
                this.minimizeChat();
            });

            // Launcher hover on minimized state - show tooltip and expand on hover
            $('#authyo-chatlead-launcher').on('mouseenter', function() {
                if (App.state.isMinimized && window.innerWidth < 768) {
                    $(this).addClass('authyo-robot-hover-peek');
                }
            }).on('mouseleave', function() {
                $(this).removeClass('authyo-robot-hover-peek');
            });

            // Launcher click to maximize when minimized
            $('#authyo-chatlead-launcher').on('click.minimize', (e) => {
                if (App.state.isMinimized) {
                    e.stopPropagation();
                    App.maximizeChat();
                }
            });

            // Mouse hover interactions
            this.bindHoverEvents();
        },

        // ===== Multi-Click Fall Down Easter Egg =====

        triggerDizzy: function () {
            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Stop current animations
            launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-greeting authyo-robot-hover-jump authyo-robot-hover-tilt');

            // Dizzy wobble
            launcher.addClass('authyo-robot-dizzy');
            this.setEmotion('neutral');

            // Show dizzy message
            if (this.isGreetingEnabled()) {
                const dizzyMsgs = ['Whoa! 😵', 'Hey! 😅', 'Easy! 🫨', 'Dizzy! 💫'];
                speech.text(dizzyMsgs[Math.floor(Math.random() * dizzyMsgs.length)]);
                speech.removeClass('authyo-speech-hiding authyo-speech-idle');
                speech.addClass('authyo-speech-visible');
            }

            // Recover after wobble
            setTimeout(() => {
                launcher.removeClass('authyo-robot-dizzy');
                launcher.addClass('authyo-robot-idle');
            }, 1100);
        },

        triggerFallDown: function () {
            if (this.isFalling) return;
            this.isFalling = true;

            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');
            const stars = $('#authyo-robot-stars');

            // Stop everything
            launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-greeting authyo-robot-dizzy authyo-robot-hover-jump authyo-robot-hover-tilt authyo-robot-sleeping authyo-robot-looking authyo-robot-curious authyo-robot-stretching authyo-robot-dancing');
            this.isWalking = false;
            if (this.isSleeping) {
                this.isSleeping = false;
                launcher.removeClass('authyo-robot-sleeping');
                $('#authyo-robot-zzz').hide();
            }
            clearInterval(this.robotGreetInterval);

            // Scream on the way down
            if (this.isGreetingEnabled()) {
                speech.text('Whooaaa! 😱');
                speech.removeClass('authyo-speech-hiding authyo-speech-idle');
                speech.addClass('authyo-speech-visible');
            }

            // Phase 1: FALL
            launcher.addClass('authyo-robot-falling');
            this.spawnParticles('dust', 4);

            // Phase 2: FALLEN - show stars after hitting ground
            setTimeout(() => {
                launcher.removeClass('authyo-robot-falling');
                launcher.addClass('authyo-robot-fallen');
                stars.addClass('authyo-stars-visible');
                this.spawnParticles('dust', 6);

                // Show dazed message
                if (this.isGreetingEnabled()) {
                    const fallenMsgs = ['Ouch! 😵‍💫', 'I see stars... ⭐', 'That hurt! 💫', 'X_X 😵'];
                    speech.text(fallenMsgs[Math.floor(Math.random() * fallenMsgs.length)]);
                }
            }, 1000);

            // Phase 3: GET BACK UP after lying there
            setTimeout(() => {
                launcher.removeClass('authyo-robot-fallen');
                stars.removeClass('authyo-stars-visible');
                launcher.addClass('authyo-robot-getting-up');
                this.setEmotion('surprised', 2000);

                if (this.isGreetingEnabled()) {
                    speech.text('Getting up... 😤');
                }
            }, 3500);

            // Phase 4: DUST OFF + back to normal
            setTimeout(() => {
                launcher.removeClass('authyo-robot-getting-up');
                launcher.addClass('authyo-robot-dusting');
                this.spawnParticles('dust', 4);
                this.spawnParticles('sparkle', 3);

                if (this.isGreetingEnabled()) {
                    const recoveryMsgs = ['I\'m okay! 😅', 'Phew! 😮‍💨', 'Still here! 💪', 'Ta-da! 🎭'];
                    speech.text(recoveryMsgs[Math.floor(Math.random() * recoveryMsgs.length)]);
                }
            }, 5700);

            // Phase 5: Fully recovered - embarrassed wave
            setTimeout(() => {
                launcher.removeClass('authyo-robot-dusting');
                launcher.addClass('authyo-robot-idle');
                this.setEmotion('happy', 3000);

                // Embarrassed wave
                launcher.addClass('authyo-robot-waving authyo-robot-greeting');
                setTimeout(() => {
                    launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                    if (this.isGreetingEnabled()) {
                        speech.addClass('authyo-speech-idle');
                    }
                }, 1200);

                this.isFalling = false;

                // Restart greeting interval
                this.startGreetInterval();
            }, 6500);
        },

        bindHoverEvents: function () {
            const launcher = $('#authyo-chatlead-launcher');

            // Mouse enter: excited jump + head tilt + eyes brighten
            launcher.on('mouseenter', () => {
                if (this.isWalking || this.hoverCooldown) return;
                if ($('#authyo-chatlead-window').hasClass('authyo-chatlead-open')) return;
                this.isHovering = true;

                // Jump + tilt + surprised emotion
                launcher.addClass('authyo-robot-hover-jump authyo-robot-hover-tilt');
                this.setEmotion('surprised', 800);
                setTimeout(() => this.setEmotion('happy', 1500), 800);

                // Show a quick greeting (only if greeting is enabled)
                if (this.isGreetingEnabled()) {
                    const speech = $('#authyo-robot-speech');
                    const hoverGreetings = ['Hi! 👋', 'Click me! 😊', 'Chat? 💬', 'Hello! ✨'];
                    const randomGreet = hoverGreetings[Math.floor(Math.random() * hoverGreetings.length)];
                    speech.text(randomGreet);
                    speech.removeClass('authyo-speech-hiding authyo-speech-idle');
                    speech.addClass('authyo-speech-visible');
                }

                // Cooldown to prevent rapid re-triggering
                this.hoverCooldown = true;
                setTimeout(() => { this.hoverCooldown = false; }, 2000);
            });

            // Mouse leave: reset hover states
            launcher.on('mouseleave', () => {
                this.isHovering = false;
                setTimeout(() => {
                    if (!this.isHovering) {
                        launcher.removeClass('authyo-robot-hover-jump authyo-robot-hover-tilt');
                    }
                }, 600);
            });

            // Mouse move over robot: eyes track cursor
            launcher.on('mousemove', (e) => {
                if (this.isWalking) return;
                if ($('#authyo-chatlead-window').hasClass('authyo-chatlead-open')) return;
                this.trackEyes(e);
            });

            // Reset eyes when mouse leaves
            launcher.on('mouseleave', () => {
                this.resetEyes();
            });
        },

        trackEyes: function (e) {
            const launcher = document.getElementById('authyo-chatlead-launcher');
            if (!launcher) return;

            const rect = launcher.getBoundingClientRect();
            const centerX = rect.left + rect.width / 2;
            const centerY = rect.top + rect.height * 0.3; // eyes are in upper third

            // Calculate direction from robot center to mouse
            const dx = e.clientX - centerX;
            const dy = e.clientY - centerY;

            // Clamp pupil movement to ±3px
            const maxMove = 3;
            const dist = Math.sqrt(dx * dx + dy * dy);
            const moveX = dist > 0 ? (dx / dist) * Math.min(dist / 30, maxMove) : 0;
            const moveY = dist > 0 ? (dy / dist) * Math.min(dist / 30, maxMove) : 0;

            // Move both pupils (base positions: left 48,38.5 right 68,38.5)
            $('.authyo-robot-pupil-left').attr('cx', 48 + moveX).attr('cy', 38.5 + moveY);
            $('.authyo-robot-pupil-right').attr('cx', 68 + moveX).attr('cy', 38.5 + moveY);
        },

        resetEyes: function () {
            $('.authyo-robot-pupil-left').attr('cx', 48).attr('cy', 38.5);
            $('.authyo-robot-pupil-right').attr('cx', 68).attr('cy', 38.5);
        },

        // ===== FEATURE 1: Greeting Messages =====
        // Uses admin-configured messages if set, otherwise falls back to time-based greetings
        getGreetingMessages: function () {
            // Check if admin set custom greetings
            if (authyoChatLeadParams.customGreetings && authyoChatLeadParams.customGreetings.length > 0) {
                return authyoChatLeadParams.customGreetings;
            }
            // Fallback: time-of-day based greetings
            return this.getTimeGreetings();
        },

        getTimeGreetings: function () {
            const hour = new Date().getHours();
            if (hour >= 5 && hour < 12) {
                return ['Good morning! ☀️', 'Morning! 👋', 'Hello! Rise & shine! 🌅', 'Hey, good morning! 😊'];
            } else if (hour >= 12 && hour < 17) {
                return ['Good afternoon! 🌤️', 'Hey there! 👋', 'Hello! 😊', 'Hi! Need help? 💬'];
            } else if (hour >= 17 && hour < 21) {
                return ['Good evening! 🌇', 'Hey! 👋', 'Evening! How can I help? 💬', 'Hi there! ✨'];
            } else {
                return ['Hey, night owl! 🦉', 'Still up? 🌙', 'Hi there! 💫', 'Hello! 🌟'];
            }
        },

        // Check if greeting bubble is enabled from admin
        isGreetingEnabled: function () {
            return authyoChatLeadParams.enableGreeting !== false;
        },

        // Check if API credentials are configured (App ID, Client ID, Client Secret)
        // Note: wp_localize_script converts booleans to strings ("1" / ""), so use truthy check
        isApiConfigured: function () {
            return !!authyoChatLeadParams.apiConfigured;
        },

        // ===== FEATURE 2: Emotion System =====
        currentEmotion: 'neutral',
        emotionTimeout: null,

        setEmotion: function (emotion, duration) {
            const launcher = $('#authyo-chatlead-launcher');
            const smile = $('.authyo-robot-smile');
            duration = duration || 2000;

            // Clear previous emotion
            launcher.removeClass('authyo-emotion-happy authyo-emotion-surprised authyo-emotion-thinking authyo-emotion-sad');
            this.currentEmotion = emotion;

            // Set smile shape based on emotion
            switch (emotion) {
                case 'happy':
                    launcher.addClass('authyo-emotion-happy');
                    smile.attr('d', 'M49,47 Q60,56 71,47'); // big wide smile
                    break;
                case 'surprised':
                    launcher.addClass('authyo-emotion-surprised');
                    smile.attr('d', 'M56,49 Q60,53 64,49'); // small O mouth
                    break;
                case 'thinking':
                    launcher.addClass('authyo-emotion-thinking');
                    smile.attr('d', 'M54,49 Q58,48 62,49'); // flat/neutral line
                    break;
                case 'sad':
                    launcher.addClass('authyo-emotion-sad');
                    smile.attr('d', 'M53,50 Q60,46 67,50'); // frown
                    break;
                default: // neutral
                    smile.attr('d', 'M52,48 Q60,53 68,48'); // default smile
                    break;
            }

            // Auto-reset to neutral
            clearTimeout(this.emotionTimeout);
            if (emotion !== 'neutral') {
                this.emotionTimeout = setTimeout(() => {
                    this.setEmotion('neutral');
                }, duration);
            }
        },

        // ===== FEATURE 3: Random Idle Behaviors =====
        idleBehaviorInterval: null,
        isSleeping: false,

        startIdleBehaviors: function () {
            // Skip idle behaviors in basic mode
            if (this.state.botMode === 'basic') {
                return;
            }

            // Run a random idle behavior every 10-18 seconds
            const scheduleNext = () => {
                const delay = 10000 + Math.random() * 8000;
                this.idleBehaviorInterval = setTimeout(() => {
                    if (!$('#authyo-chatlead-window').hasClass('authyo-chatlead-open') &&
                        !this.isWalking && !this.isSleeping && !this.isHovering) {
                        this.playRandomIdle();
                    }
                    scheduleNext();
                }, delay);
            };
            scheduleNext();
        },

        playRandomIdle: function () {
            const launcher = $('#authyo-chatlead-launcher');
            const behaviors = ['look', 'curious', 'stretch', 'dance', 'emote-happy', 'emote-think', 'scratch', 'lean', 'shrug'];
            const pick = behaviors[Math.floor(Math.random() * behaviors.length)];

            // Stop idle bobbing temporarily
            launcher.removeClass('authyo-robot-idle');

            switch (pick) {
                case 'look':
                    launcher.addClass('authyo-robot-looking');
                    this.setEmotion('thinking', 2500);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-looking');
                        launcher.addClass('authyo-robot-idle');
                    }, 2500);
                    break;

                case 'curious':
                    launcher.addClass('authyo-robot-curious');
                    this.setEmotion('surprised', 2000);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-curious');
                        launcher.addClass('authyo-robot-idle');
                    }, 2200);
                    break;

                case 'stretch':
                    launcher.addClass('authyo-robot-stretching');
                    this.setEmotion('happy', 2500);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-stretching');
                        launcher.addClass('authyo-robot-idle');
                    }, 2700);
                    break;

                case 'dance':
                    launcher.addClass('authyo-robot-dancing');
                    this.setEmotion('happy', 2200);
                    this.spawnParticles('sparkle', 5);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-dancing');
                        launcher.addClass('authyo-robot-idle');
                    }, 2200);
                    break;

                case 'emote-happy':
                    this.setEmotion('happy', 2500);
                    this.spawnParticles('sparkle', 3);
                    launcher.addClass('authyo-robot-idle');
                    break;

                case 'emote-think':
                    this.setEmotion('thinking', 2500);
                    launcher.addClass('authyo-robot-idle');
                    break;

                case 'scratch':
                    launcher.addClass('authyo-robot-scratching');
                    this.setEmotion('thinking', 2000);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-scratching');
                        launcher.addClass('authyo-robot-idle');
                    }, 2200);
                    break;

                case 'lean':
                    launcher.addClass('authyo-robot-leaning');
                    this.setEmotion('thinking', 2500);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-leaning');
                        launcher.addClass('authyo-robot-idle');
                    }, 2700);
                    break;

                case 'shrug':
                    launcher.addClass('authyo-robot-shrugging');
                    this.setEmotion('surprised', 1500);
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-shrugging');
                        launcher.addClass('authyo-robot-idle');
                    }, 1700);
                    break;
            }
        },

        // ===== FEATURE 4: Sleep Mode =====
        sleepTimer: null,
        SLEEP_AFTER: 30000, // 30 seconds of no interaction

        startSleepWatch: function () {
            // Skip sleep watch in basic mode
            if (this.state.botMode === 'basic') {
                return;
            }

            this.resetSleepTimer();

            // Watch for any mouse movement on the page to reset timer
            $(document).on('mousemove.authyoSleep keydown.authyoSleep scroll.authyoSleep touchstart.authyoSleep', () => {
                if (this.isSleeping) {
                    this.wakeUp();
                }
                this.resetSleepTimer();
            });
        },

        resetSleepTimer: function () {
            clearTimeout(this.sleepTimer);
            this.sleepTimer = setTimeout(() => {
                if (!$('#authyo-chatlead-window').hasClass('authyo-chatlead-open') &&
                    !this.isWalking && !this.isHovering) {
                    this.fallAsleep();
                }
            }, this.SLEEP_AFTER);
        },

        fallAsleep: function () {
            if (this.isSleeping) return;
            this.isSleeping = true;

            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Stop everything
            launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-greeting authyo-robot-looking authyo-robot-curious authyo-robot-stretching authyo-robot-dancing');
            speech.removeClass('authyo-speech-visible authyo-speech-idle');
            speech.addClass('authyo-speech-hiding');

            // Enter sleep
            launcher.addClass('authyo-robot-sleeping');
            $('#authyo-robot-zzz').show();

            // Pause greeting interval
            clearInterval(this.robotGreetInterval);
        },

        wakeUp: function () {
            if (!this.isSleeping) return;
            this.isSleeping = false;

            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // Remove sleep state
            launcher.removeClass('authyo-robot-sleeping');
            $('#authyo-robot-zzz').hide();

            // Wake up animation
            launcher.addClass('authyo-robot-waking');
            this.setEmotion('surprised', 1500);

            setTimeout(() => {
                launcher.removeClass('authyo-robot-waking');
                launcher.addClass('authyo-robot-idle');

                // Show greeting after waking
                this.greetingIndex = (this.greetingIndex + 1) % this.greetings.length;
                speech.text(this.greetings[this.greetingIndex]);
                speech.removeClass('authyo-speech-hiding');
                speech.addClass('authyo-speech-visible');

                // Wave hello
                launcher.addClass('authyo-robot-waving authyo-robot-greeting');
                this.setEmotion('happy', 2000);

                setTimeout(() => {
                    launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                    speech.addClass('authyo-speech-idle');
                }, 1200);

                // Restart greetings interval
                this.startGreetInterval();
            }, 900);
        },

        // ===== FEATURE 5: Particle Effects =====
        spawnParticles: function (type, count) {
            const container = $('#authyo-robot-particles');
            if (!container.length) return;

            for (let i = 0; i < count; i++) {
                setTimeout(() => {
                    this.createParticle(type, container);
                }, i * 120);
            }
        },

        createParticle: function (type, container) {
            switch (type) {
                case 'sparkle':
                    this.createSparkle(container);
                    break;
                case 'dust':
                    this.createDust(container);
                    break;
                case 'confetti':
                    this.createConfetti(container);
                    break;
            }
        },

        createSparkle: function (container) {
            const sparkles = ['✨', '⭐', '💫', '🌟', '✦', '★'];
            const el = $('<span class="authyo-particle"></span>');
            el.text(sparkles[Math.floor(Math.random() * sparkles.length)]);

            const x = 20 + Math.random() * 80;
            const y = 10 + Math.random() * 60;
            const tx = (Math.random() - 0.5) * 50;
            const ty = -20 - Math.random() * 30;
            const dur = 0.8 + Math.random() * 0.6;

            el.css({ left: x + 'px', top: y + 'px', fontSize: (10 + Math.random() * 8) + 'px' });
            el[0].style.setProperty('--tx', tx + 'px');
            el[0].style.setProperty('--ty', ty + 'px');
            el[0].style.setProperty('--duration', dur + 's');

            container.append(el);
            setTimeout(() => el.remove(), dur * 1000 + 100);
        },

        createDust: function (container) {
            const el = $('<span class="authyo-particle-dust"></span>');
            const x = 30 + Math.random() * 60;
            const tx = (Math.random() - 0.5) * 20;

            el.css({ left: x + 'px', bottom: '15px' });
            el[0].style.setProperty('--tx', tx + 'px');

            container.append(el);
            setTimeout(() => el.remove(), 700);
        },

        createConfetti: function (container) {
            const colors = ['#FF6B6B', '#4ECDC4', '#45B7D1', '#F9CA24', '#FF8C00', '#A29BFE', '#6DD8F7'];
            const el = $('<span class="authyo-particle-confetti"></span>');

            const x = 30 + Math.random() * 60;
            const y = 20 + Math.random() * 40;
            const tx = (Math.random() - 0.5) * 80;
            const ty = -30 - Math.random() * 50;
            const rot = (Math.random() - 0.5) * 720;
            const dur = 1 + Math.random() * 1;

            el.css({
                left: x + 'px',
                top: y + 'px',
                backgroundColor: colors[Math.floor(Math.random() * colors.length)],
                width: (4 + Math.random() * 4) + 'px',
                height: (6 + Math.random() * 6) + 'px'
            });
            el[0].style.setProperty('--tx', tx + 'px');
            el[0].style.setProperty('--ty', ty + 'px');
            el[0].style.setProperty('--rot', rot + 'deg');
            el[0].style.setProperty('--duration', dur + 's');

            container.append(el);
            setTimeout(() => el.remove(), dur * 1000 + 100);
        },

        toggleChat: function () {
            const chatWindow = $('#authyo-chatlead-window');
            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');

            // If minimized, maximize before toggling
            if (this.state.isMinimized) {
                this.maximizeChat();
                return;
            }

            chatWindow.toggleClass('authyo-chatlead-open');

            if (chatWindow.hasClass('authyo-chatlead-open')) {
                // Wake up if sleeping
                if (this.isSleeping) {
                    this.isSleeping = false;
                    launcher.removeClass('authyo-robot-sleeping');
                    $('#authyo-robot-zzz').hide();
                }

                // Hide speech bubble and stop all robot animations
                speech.removeClass('authyo-speech-visible authyo-speech-idle');
                speech.addClass('authyo-speech-hiding');
                launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-walking authyo-robot-greeting authyo-robot-hover-jump authyo-robot-hover-tilt authyo-robot-sleeping authyo-robot-looking authyo-robot-curious authyo-robot-stretching authyo-robot-dancing');
                this.isWalking = false;
                this.setEmotion('neutral');
                this.resetEyes();

                if (this.state.step === 'init') {
                    if (this.state.config.length > 0) {
                        this.startFlow();
                    } else {
                        // Config not loaded yet — show loading and wait
                        this.addMessage(authyoChatLeadParams.i18n.loading, 'bot');
                        const waitForConfig = setInterval(() => {
                            if (this.state.config.length > 0) {
                                clearInterval(waitForConfig);
                                $('#authyo-chatlead-messages .authyo-chatlead-message:last').remove();
                                this.startFlow();
                            }
                        }, 500);
                        // Timeout after 10s
                        setTimeout(() => {
                            clearInterval(waitForConfig);
                            if (this.state.config.length === 0) {
                                $('#authyo-chatlead-messages .authyo-chatlead-message:last').remove();
                                this.addMessage(authyoChatLeadParams.i18n.unable_to_load, 'bot');
                            }
                        }, 10000);
                    }
                }
                setTimeout(() => $('#authyo-chatlead-input-val').focus(), 100);
            } else {
                // Chat closed - show robot greeting again
                speech.removeClass('authyo-speech-hiding');
                this.greetingIndex = (this.greetingIndex + 1) % this.greetings.length;
                speech.text(this.greetings[this.greetingIndex]);
                setTimeout(() => {
                    speech.addClass('authyo-speech-visible authyo-speech-idle');
                    launcher.addClass('authyo-robot-idle');
                    // Goodbye sequence: nod + emphatic wave
                    launcher.addClass('authyo-robot-nodding');
                    setTimeout(() => {
                        launcher.removeClass('authyo-robot-nodding');
                        launcher.addClass('authyo-robot-waving-bye authyo-robot-greeting');
                        setTimeout(() => {
                            launcher.removeClass('authyo-robot-waving-bye authyo-robot-greeting');
                        }, 2000);
                    }, 600);
                }, 300);
            }
        },

        addMessage: function (text, sender, isHtml = false) {
            const msgClass = sender === 'bot' ? 'bot' : 'user';
            const content = isHtml ? text : this.escapeHtml(text);
            $('#authyo-chatlead-messages').append(`<div class="authyo-chatlead-message ${msgClass}">${content}</div>`);
            this.scrollToBottom();
        },

        addVerificationBadge: function (type) {
            const badge = `<span class="authyo-chatlead-verified-badge">✓ ${type} ${authyoChatLeadParams.i18n.verified}</span>`;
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
                btn.text(authyoChatLeadParams.i18n.send).prop('disabled', false);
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

            // Robot listens while user types
            this.bindListeningAnimation();

            $('#authyo-chatlead-input-area form').on('submit', (e) => {
                e.preventDefault();
                const val = $('#authyo-chatlead-input-val').val().trim();
                const hpVal = $('input[name="authyo_chatlead_hp"]').val();

                if (!val && this.state.currentField.required) {
                    this.showError(authyoChatLeadParams.i18n.field_required);
                    return;
                }

                // Store honeypot value in state for later submission
                if (hpVal) {
                    this.state.data.authyo_chatlead_hp = hpVal;
                }

                callback(val);
            });
            setTimeout(() => $('#authyo-chatlead-input-val').focus(), 100);
        },

        // --- Field Handlers ---

        askName: function (field) {
            this.addMessage(field.bot_message || authyoChatLeadParams.i18n.ask_name, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="text" id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                           aria-label="${escAttr(field.label || 'Your name')}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send name">${authyoChatLeadParams.i18n.send}</button>
                </form>
            `, (val) => {
                if (!this.patterns.name.test(val)) {
                    this.showError(authyoChatLeadParams.i18n.invalid_name);
                    return;
                }
                this.addMessage(val, 'user');
                this.state.data.name = val;
                this.state.fieldIndex++;
                this.processNextField();
            });
        },

        askEmail: function (field) {
            this.addMessage(field.bot_message || authyoChatLeadParams.i18n.ask_email, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="email" id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                           aria-label="${escAttr(field.label || 'Your email')}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send email">${authyoChatLeadParams.i18n.send}</button>
                </form>
            `, (val) => {
                if (!this.patterns.email.test(val)) {
                    this.showError(authyoChatLeadParams.i18n.invalid_email);
                    return;
                }
                this.addMessage(val, 'user');
                this.state.data.email = val;

                if (field.verify_otp === false || !this.isApiConfigured()) {
                    this.state.emailVerified = true;
                    this.state.fieldIndex++;
                    this.processNextField();
                } else {
                    this.sendEmailOtp(val);
                }
            });
        },

        sendEmailOtp: function (email) {
            this.addMessage(authyoChatLeadParams.i18n.sending_otp_to + ' ' + email + '...', 'bot');
            this.setLoading(true);
            this.startProcessing();

            // console.log('Authyo ChatLead: Sending Email OTP request', { email: email });

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'send-email-otp',
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: { email: email },
                success: (res) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    if (res.success) {
                        this.addMessage(authyoChatLeadParams.i18n.otp_sent_email, 'bot');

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
                            this.state.data.emailMaskId = maskId;
                        }
                        this.askOtp('email');
                    } else {
                        this.showError(authyoChatLeadParams.i18n.error_sending_otp);
                        this.addRetryButton(() => this.sendEmailOtp(email));
                    }
                },
                error: (xhr) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    this.showError(authyoChatLeadParams.i18n.error_sending_otp);
                    this.addRetryButton(() => this.sendEmailOtp(email));
                }
            });
        },

        askOtp: function (type) {
            this.addMessage(authyoChatLeadParams.i18n.enter_otp, 'bot');
            const showFallback = type === 'phone';
            this.renderInput(`
                <form id="authyo-chatlead-otp-form" style="display:flex; width:100%; gap:5px; flex-direction:column;">
                    <div style="display:flex; width:100%; gap:5px;">
                        <input type="text" id="authyo-chatlead-input-val" placeholder="123456" 
                               aria-label="OTP code" maxlength="6" required style="flex:1;">
                        <button type="submit" aria-label="Verify OTP">${authyoChatLeadParams.i18n.verify}</button>
                    </div>
                </form>
                ${showFallback ? `
                <div style="text-align:center; margin-top:5px;">
                    <button type="button" class="authyo-chatlead-fallback-btn" style="background:none; border:none; color:white; text-decoration:underline; cursor:pointer; font-size:12px;">${authyoChatLeadParams.i18n.try_another_method}</button>
                </div>
                ` : ''}
            `, (otp) => {
                if (!/^\d{4,6}$/.test(otp)) {
                    this.showError(authyoChatLeadParams.i18n.invalid_otp);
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

            // Use the correct maskId for the OTP type
            const maskId = type === 'email' ? this.state.data.emailMaskId : this.state.data.phoneMaskId;
            if (maskId) {
                payload.maskId = maskId;
            }

            if (type === 'email') {
                payload.email = this.state.data.email;
            } else {
                payload.phone = this.state.data.phone;
                payload.country_code = this.state.data.country_code;
                payload.auth_way = this.state.selectedAuthWay;
            }

            this.setLoading(true);
            this.startProcessing();

            $.ajax({
                url: authyoChatLeadParams.restUrl + endpoint,
                method: 'POST',
                // Nonce removed for caching compatibility. Security handled by rate limiting and sanitization.
                data: payload,
                success: (res) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    if (res.success) {
                        // Celebrate verified with peek gesture
                        const launcher = $('#authyo-chatlead-launcher');
                        launcher.removeClass('authyo-robot-chat-open');
                        launcher.addClass('authyo-robot-gesture-peek authyo-robot-spinning');
                        this.setEmotion('happy', 2800);
                        this.spawnParticles('confetti', 6);
                        setTimeout(() => { launcher.addClass('authyo-robot-thumbsup'); }, 600);
                        setTimeout(() => {
                            launcher.removeClass('authyo-robot-gesture-peek authyo-robot-spinning authyo-robot-thumbsup');
                            launcher.addClass('authyo-robot-chat-open');
                        }, 2800);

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
                    this.setLoading(false);
                    this.stopProcessing();
                    this.handleOtpError(type);
                }
            });
        },

        handleOtpError: function (type) {
            // Show empathetic robot gesture
            const launcher = $('#authyo-chatlead-launcher');
            launcher.removeClass('authyo-robot-chat-open');
            launcher.addClass('authyo-robot-gesture-peek authyo-robot-shaking');
            this.setEmotion('sad', 2500);
            setTimeout(() => { launcher.addClass('authyo-robot-shrugging'); }, 1000);
            setTimeout(() => {
                launcher.removeClass('authyo-robot-gesture-peek authyo-robot-shaking authyo-robot-shrugging');
                launcher.addClass('authyo-robot-chat-open');
            }, 2800);

            this.addMessage(authyoChatLeadParams.i18n.otp_incorrect, 'bot');
            const changeLabel = type === 'email' ? authyoChatLeadParams.i18n.change_email : authyoChatLeadParams.i18n.change_phone;
            const isPhone = type === 'phone';

            $('#authyo-chatlead-input-area').html(`
                <div style="padding:10px; text-align:center; display:flex; flex-direction:column; gap:8px;">
                    <button class="authyo-chatlead-otp-retry-btn" style="background:#0073aa; color:white; border:none; padding:8px 15px; border-radius:4px; cursor:pointer;">${authyoChatLeadParams.i18n.retry_otp}</button>
                    ${isPhone ? `
                    <button class="authyo-chatlead-otp-method-btn" style="background:#f0f0f1; color:#2c3338; border:1px solid #c3c4c7; padding:8px 15px; border-radius:4px; cursor:pointer;">${authyoChatLeadParams.i18n.try_another_method}</button>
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
            // Lazy-load countries if not yet fetched
            if (this.state.countries.length === 0) {
                this.addMessage(authyoChatLeadParams.i18n.loading, 'bot');
                this.fetchCountries(() => {
                    $('#authyo-chatlead-messages .authyo-chatlead-message:last').remove();
                    this.renderPhoneCountrySelector(field);
                });
                return;
            }
            this.renderPhoneCountrySelector(field);
        },

        renderPhoneCountrySelector: function (field) {
            this.addMessage(field.bot_message || authyoChatLeadParams.i18n.select_country, 'bot');

            let options = `<option value="">${authyoChatLeadParams.i18n.select_country_option}</option>`;
            this.state.countries.forEach(c => {
                const code = c.countryCode || c.dial_code || '';
                options += `<option value="${escAttr(code)}" data-name="${escAttr(c.name)}">${escAttr(c.name)} (${escAttr(code)})</option>`;
            });

            $('#authyo-chatlead-input-area').html(`
                <form style="display:flex; width:100%; gap:5px;">
                    <select id="authyo-chatlead-input-country" aria-label="Select country" required>${options}</select>
                    <button type="submit" aria-label="Next">${authyoChatLeadParams.i18n.next}</button>
                </form>
            `);

            $('#authyo-chatlead-input-area form').on('submit', (e) => {
                e.preventDefault();
                const dialCode = $('#authyo-chatlead-input-country').val();
                const countryName = $('#authyo-chatlead-input-country option:selected').data('name');

                if (!dialCode) {
                    this.showError(authyoChatLeadParams.i18n.please_select_country);
                    return;
                }

                this.state.data.country_code = dialCode;
                this.state.data.country_name = countryName;
                this.addMessage(`${authyoChatLeadParams.i18n.selected}: ${countryName} (${dialCode})`, 'user');
                this.askPhoneNumber(field);
            });

            setTimeout(() => $('#authyo-chatlead-input-country').focus(), 100);
        },

        askPhoneNumber: function (field) {
            this.addMessage(field.bot_message || authyoChatLeadParams.i18n.enter_phone, 'bot');
            const willVerify = field.verify_otp !== false && this.isApiConfigured();
            const btnLabel = willVerify ? authyoChatLeadParams.i18n.send_otp : authyoChatLeadParams.i18n.next;
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <input type="tel" id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                           aria-label="${escAttr(field.label || 'Phone number')}" required>
                    <button type="submit" aria-label="${escAttr(btnLabel)}">${btnLabel}</button>
                </form>
            `, (phone) => {
                if (!this.patterns.phone.test(phone)) {
                    this.showError(authyoChatLeadParams.i18n.invalid_phone);
                    return;
                }
                this.state.data.phone = phone;

                if (field.verify_otp === false || !this.isApiConfigured()) {
                    this.state.phoneVerified = true;
                    this.state.fieldIndex++;
                    this.processNextField();
                } else {
                    this.askAuthWay(field);
                }
            });
        },

        askAuthWay: function (field) {
            this.addMessage(authyoChatLeadParams.i18n.choose_otp_method, 'bot');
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
            this.addMessage(`${authyoChatLeadParams.i18n.sending_otp_via} ${this.state.selectedAuthWay.toUpperCase()}...`, 'bot');
            this.setLoading(true);
            this.startProcessing();

            const payload = {
                phone: phone,
                country_code: this.state.data.country_code,
                auth_way: this.state.selectedAuthWay
            };

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'send-phone-otp',
                method: 'POST',
                data: payload,
                success: (res) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    if (res.success) {
                        this.addMessage(authyoChatLeadParams.i18n.otp_sent_phone, 'bot');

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
                            this.state.data.phoneMaskId = maskId;
                        }
                        this.askOtp('phone');
                    } else {
                        this.showError(authyoChatLeadParams.i18n.error_sending_otp);
                        this.addRetryButton(() => this.sendPhoneOtp(phone));
                    }
                },
                error: (xhr) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    this.showError(authyoChatLeadParams.i18n.error_sending_otp);
                    this.addRetryButton(() => this.sendPhoneOtp(phone));
                }
            });
        },

        askMessage: function (field) {
            this.addMessage(field.bot_message || field.label || authyoChatLeadParams.i18n.how_can_help, 'bot');
            this.renderInput(`
                <form style="display:flex; width:100%; gap:5px;">
                    <textarea id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                               aria-label="${escAttr(field.label || 'Your message')}" rows="2" ${field.required ? 'required' : ''}></textarea>
                    <button type="submit" aria-label="Send message">${authyoChatLeadParams.i18n.send}</button>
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
                    <input type="number" id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                           aria-label="${escAttr(field.label)}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send">${authyoChatLeadParams.i18n.send}</button>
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
                    <textarea id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                               aria-label="${escAttr(field.label)}" rows="2" ${field.required ? 'required' : ''}></textarea>
                    <button type="submit" aria-label="Send">${authyoChatLeadParams.i18n.send}</button>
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
                    <input type="text" id="authyo-chatlead-input-val" placeholder="${escAttr(field.placeholder)}"
                           aria-label="${escAttr(field.label)}" ${field.required ? 'required' : ''}>
                    <button type="submit" aria-label="Send">${authyoChatLeadParams.i18n.send}</button>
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
                    <button class="authyo-chatlead-retry-btn" aria-label="Retry">${authyoChatLeadParams.i18n.retry}</button>
                </div>
            `);
            $('.authyo-chatlead-retry-btn').on('click', callback);
        },

        submitLead: function () {
            this.addMessage(authyoChatLeadParams.i18n.submitting, 'bot');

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

            // Include honeypot value from state (DOM element is gone by now)
            data.authyo_chatlead_hp = this.state.data.authyo_chatlead_hp || '';

            this.startProcessing();

            $.ajax({
                url: authyoChatLeadParams.restUrl + 'submit-lead',
                method: 'POST',
                data: data,
                success: (res) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    if (res.success) {
                        const successMsg = this.state.successMessage || authyoChatLeadParams.i18n.default_success;
                        this.addMessage(successMsg, 'bot');
                        $('#authyo-chatlead-input-area').html('<div style="padding:10px; text-align:center; color:#0073aa; font-weight:bold;">✓ ' + authyoChatLeadParams.i18n.completed + '</div>');

                        // Auto-close chat and play thank-you celebration
                        setTimeout(() => {
                            this.toggleChat();
                            this.playThankYouCelebration();
                        }, 2500);
                    } else {
                        this.showError(authyoChatLeadParams.i18n.submission_failed);
                        this.addRetryButton(() => this.submitLead());
                    }
                },
                error: (xhr) => {
                    this.setLoading(false);
                    this.stopProcessing();
                    const errorMsg = (xhr.responseJSON && xhr.responseJSON.message) || authyoChatLeadParams.i18n.submission_failed;
                    this.addMessage(errorMsg, 'bot');
                    this.addRetryButton(() => this.submitLead());
                }
            });
        },

        // Robot tilts head and eyes glow when user is typing
        listeningTimeout: null,
        bindListeningAnimation: function () {
            if (this.state.botMode === 'basic') return;

            const launcher = $('#authyo-chatlead-launcher');
            $('#authyo-chatlead-input-area').off('input.authyoListen').on('input.authyoListen', 'input, textarea, select', () => {
                launcher.addClass('authyo-robot-listening');
                clearTimeout(this.listeningTimeout);
                // Stop listening animation 1s after user stops typing
                this.listeningTimeout = setTimeout(() => {
                    launcher.removeClass('authyo-robot-listening');
                }, 1000);
            });
        },

        // Robot shows processing animation during API calls
        startProcessing: function () {
            if (this.state.botMode === 'basic') return;
            const launcher = $('#authyo-chatlead-launcher');
            launcher.addClass('authyo-robot-processing');
            this.setEmotion('thinking', 30000);
        },

        stopProcessing: function () {
            const launcher = $('#authyo-chatlead-launcher');
            launcher.removeClass('authyo-robot-processing');
        },

        playThankYouCelebration: function () {
            if (this.state.botMode === 'basic') return;

            const launcher = $('#authyo-chatlead-launcher');
            const speech = $('#authyo-robot-speech');
            const thankYouMsgs = ['Thank you! 🎉', 'Thanks a lot! 💖', 'You\'re awesome! 🌟', 'Much appreciated! 🙏'];
            const randomMsg = thankYouMsgs[Math.floor(Math.random() * thankYouMsgs.length)];

            // Phase 1: Spin celebration + confetti burst
            launcher.removeClass('authyo-robot-idle authyo-robot-waving authyo-robot-greeting authyo-robot-nodding authyo-robot-waving-bye');
            launcher.addClass('authyo-robot-spinning');
            this.setEmotion('happy', 5000);
            this.spawnParticles('confetti', 15);
            this.spawnParticles('sparkle', 6);

            // Phase 2: Show thank-you speech + thumbs up (after spin)
            setTimeout(() => {
                launcher.removeClass('authyo-robot-spinning');
                launcher.addClass('authyo-robot-thumbsup');
                speech.text(randomMsg);
                speech.removeClass('authyo-speech-hiding authyo-speech-idle');
                speech.addClass('authyo-speech-visible');
                this.spawnParticles('confetti', 10);
                this.spawnParticles('sparkle', 4);
            }, 800);

            // Phase 3: Happy wave + more confetti
            setTimeout(() => {
                launcher.removeClass('authyo-robot-thumbsup');
                launcher.addClass('authyo-robot-waving authyo-robot-greeting');
                this.spawnParticles('sparkle', 5);
            }, 2500);

            // Phase 4: Nod + settle down
            setTimeout(() => {
                launcher.removeClass('authyo-robot-waving authyo-robot-greeting');
                launcher.addClass('authyo-robot-nodding');
                speech.addClass('authyo-speech-idle');
            }, 4000);

            // Phase 5: Back to idle
            setTimeout(() => {
                launcher.removeClass('authyo-robot-nodding');
                launcher.addClass('authyo-robot-idle');
            }, 5200);
        }
    };

    $(document).ready(() => {
        if ($('#authyo-chatlead-widget').length) {
            App.init();
        }
    });

})(jQuery);
