/**
 * Authyo ChatLead Setup Wizard - jQuery Controller
 *
 * Handles step navigation, validation, API key testing,
 * and final AJAX save for the 5-step onboarding wizard.
 *
 * @since 1.2.0
 */
/* global authyoWizardParams, jQuery */
( function ( $ ) {
	'use strict';

	var Wizard = {

		currentStep: 1,
		totalSteps: 5,

		/**
		 * Bootstrap the wizard.
		 */
		init: function () {
			this.bindEvents();
			this.populateModelSelect( this.getSelectedProvider() );
			this.updateProgressBar( 1 );
		},

		/**
		 * Bind all UI events.
		 */
		bindEvents: function () {
			var self = this;

			// Next buttons.
			$( document ).on( 'click', '.authyo-wizard-next', function () {
				var step = parseInt( $( this ).data( 'step' ), 10 );
				self.handleNext( step );
			} );

			// Back buttons.
			$( document ).on( 'click', '.authyo-wizard-back', function () {
				var step = parseInt( $( this ).data( 'step' ), 10 );
				self.goToStep( step - 1 );
			} );

			// Provider radio change → update model select + link.
			$( document ).on( 'change', 'input[name="wizard_provider"]', function () {
				var provider = $( this ).val();
				self.populateModelSelect( provider );
				self.updateProviderLink( provider );
			} );

			// Show/hide API key.
			$( document ).on( 'click', '#authyo-wizard-toggle-key', function () {
				var $input = $( '#wizard_api_key' );
				if ( 'password' === $input.attr( 'type' ) ) {
					$input.attr( 'type', 'text' );
					$( this ).text( authyoWizardParams.i18n.hide || 'Hide' );
				} else {
					$input.attr( 'type', 'password' );
					$( this ).text( authyoWizardParams.i18n.show || 'Show' );
				}
			} );

			// Test connection button.
			$( document ).on( 'click', '#authyo-wizard-test-btn', function () {
				self.testConnection();
			} );

			// KB tab switching.
			$( document ).on( 'click', '.authyo-wizard-tab', function () {
				var tab = $( this ).data( 'tab' );
				$( '.authyo-wizard-tab' ).removeClass( 'active' );
				$( this ).addClass( 'active' );
				$( '.authyo-wizard-tab-panel' ).removeClass( 'active' );
				$( '#authyo-wizard-panel-' + tab ).addClass( 'active' );
			} );

			// Finish Setup button.
			$( document ).on( 'click', '#authyo-wizard-finish', function () {
				self.finishSetup();
			} );

			// Skip wizard — just need lead capture, no AI
			$( document ).on( 'click', '#authyo-wizard-skip-all', function () {
				var $btn = $( this );
				$btn.prop( 'disabled', true ).text( authyoWizardParams.i18n.saving || 'Saving...' );
				$.post( authyoWizardParams.ajaxUrl, {
					action: 'authyo_chatlead_wizard_save',
					nonce: authyoWizardParams.nonce,
					provider: 'openai',
					api_key: '',
					model: '',
					suggested_questions: '',
					enable_widget: 0,
					kb_type: '',
					kb_text: '',
					kb_title: '',
					kb_url: ''
				}, function () {
					window.location.href = authyoWizardParams.settingsUrl || ( authyoWizardParams.ajaxUrl.replace( 'admin-ajax.php', 'admin.php?page=authyo-chatlead' ) );
				} ).fail( function () {
					window.location.href = authyoWizardParams.settingsUrl || ( authyoWizardParams.ajaxUrl.replace( 'admin-ajax.php', 'admin.php?page=authyo-chatlead' ) );
				} );
			} );

			// Update enable_widget summary toggle.
			$( document ).on( 'change', '#wizard_enable_widget', function () {
				// Summary will update when step 5 is opened.
			} );
		},

		// ---------------------------------------------------------------
		// Step Navigation
		// ---------------------------------------------------------------

		/**
		 * Handle clicking Next on a given step, with validation.
		 *
		 * @param {number} step Current step number.
		 */
		handleNext: function ( step ) {
			if ( ! this.validateStep( step ) ) {
				return;
			}

			if ( 4 === step ) {
				// About to show step 5: build summary first.
				this.buildSummary();
			}

			this.goToStep( step + 1 );
		},

		/**
		 * Transition to a specific step.
		 *
		 * @param {number} step Target step number.
		 */
		goToStep: function ( step ) {
			var self = this;

			if ( step < 1 || step > this.totalSteps ) {
				return;
			}

			// Animate out current step.
			$( '.authyo-wizard-step.active' ).addClass( 'leaving' );

			setTimeout( function () {
				$( '.authyo-wizard-step' ).removeClass( 'active leaving' );
				$( '#authyo-wizard-step-' + step ).addClass( 'active entering' );

				setTimeout( function () {
					$( '#authyo-wizard-step-' + step ).removeClass( 'entering' );
				}, 50 );

				self.currentStep = step;
				self.updateProgressBar( step );

				// When landing on step 2, show provider link.
				if ( 2 === step ) {
					self.updateProviderLink( self.getSelectedProvider() );
				}
			}, 200 );
		},

		/**
		 * Animate and update the progress bar.
		 *
		 * @param {number} step Active step number.
		 */
		updateProgressBar: function ( step ) {
			$( '.authyo-wizard-progress-step' ).each( function () {
				var s = parseInt( $( this ).data( 'step' ), 10 );
				$( this ).removeClass( 'active completed' );
				if ( s < step ) {
					$( this ).addClass( 'completed' );
				} else if ( s === step ) {
					$( this ).addClass( 'active' );
				}
			} );

			$( '.authyo-wizard-progress-line' ).each( function ( idx ) {
				if ( idx < step - 1 ) {
					$( this ).addClass( 'completed' );
				} else {
					$( this ).removeClass( 'completed' );
				}
			} );
		},

		// ---------------------------------------------------------------
		// Validation
		// ---------------------------------------------------------------

		/**
		 * Validate a step before allowing progression.
		 *
		 * @param  {number}  step Step to validate.
		 * @return {boolean}      True if valid.
		 */
		validateStep: function ( step ) {
			$( '.authyo-wizard-validation' ).hide();

			if ( 1 === step ) {
				if ( ! this.getSelectedProvider() ) {
					$( '#authyo-step1-error' ).slideDown( 200 );
					return false;
				}
			}

			if ( 2 === step ) {
				var key = $( '#wizard_api_key' ).val().trim();
				var hasExisting = $( '.authyo-wizard-key-set' ).length > 0;
				if ( ! key && ! hasExisting ) {
					$( '#authyo-step2-error' ).slideDown( 200 );
					return false;
				}
			}

			return true;
		},

		// ---------------------------------------------------------------
		// Provider & Model Utilities
		// ---------------------------------------------------------------

		/**
		 * Get the currently selected provider value.
		 *
		 * @return {string}
		 */
		getSelectedProvider: function () {
			return $( 'input[name="wizard_provider"]:checked' ).val() || '';
		},

		/**
		 * Populate the model <select> for a given provider.
		 *
		 * @param {string} provider Provider key.
		 */
		populateModelSelect: function ( provider ) {
			var $row    = $( '#authyo-wizard-model-row' );
			var $select = $( '#wizard_model' );
			var models  = authyoWizardParams.models || {};

			$select.empty();

			if ( ! provider || ! models[ provider ] ) {
				$row.hide();
				return;
			}

			var providerModels = models[ provider ];
			$.each( providerModels, function ( value, label ) {
				$select.append( $( '<option>', { value: value, text: label } ) );
			} );

			$row.slideDown( 200 );
		},

		/**
		 * Update the API key help link for the selected provider.
		 *
		 * @param {string} provider Provider key.
		 */
		updateProviderLink: function ( provider ) {
			var providers = authyoWizardParams.providers || {};
			var $el       = $( '#authyo-wizard-provider-link' );

			if ( ! provider || ! providers[ provider ] ) {
				$el.empty();
				return;
			}

			var info = providers[ provider ];
			$el.html(
				'<p class="authyo-wizard-hint">' +
				'Get your API key from ' +
				'<a href="' + info.link + '" target="_blank" rel="noopener noreferrer">' +
				info.link_label + '</a></p>'
			);
		},

		// ---------------------------------------------------------------
		// Test Connection
		// ---------------------------------------------------------------

		/**
		 * Send the API key to the server-side test endpoint.
		 */
		testConnection: function () {
			var $btn    = $( '#authyo-wizard-test-btn' );
			var $result = $( '#authyo-wizard-test-result' );
			var apiKey  = $( '#wizard_api_key' ).val().trim();
			var provider = this.getSelectedProvider();
			var model    = $( '#wizard_model' ).val() || '';

			$result.removeClass( 'success error' ).text( authyoWizardParams.i18n.testing );
			$btn.prop( 'disabled', true );

			$.ajax( {
				url: authyoWizardParams.ajaxUrl,
				method: 'POST',
				data: {
					action:   'authyo_chatlead_wizard_test',
					nonce:    authyoWizardParams.nonce,
					provider: provider,
					api_key:  apiKey,
					model:    model,
				},
				success: function ( response ) {
					if ( response.success ) {
						$result.addClass( 'success' ).text( authyoWizardParams.i18n.test_success );
					} else {
						var msg = ( response.data && response.data.message )
							? response.data.message
							: authyoWizardParams.i18n.test_fail;
						$result.addClass( 'error' ).text( msg );
					}
				},
				error: function () {
					$result.addClass( 'error' ).text( authyoWizardParams.i18n.test_fail );
				},
				complete: function () {
					$btn.prop( 'disabled', false );
				},
			} );
		},

		// ---------------------------------------------------------------
		// Summary (Step 5)
		// ---------------------------------------------------------------

		/**
		 * Build the configuration summary on step 5.
		 */
		buildSummary: function () {
			var providers = authyoWizardParams.providers || {};
			var provider  = this.getSelectedProvider();
			var model     = $( '#wizard_model' ).val() || '';
			var apiKey    = $( '#wizard_api_key' ).val().trim();
			var models    = authyoWizardParams.models || {};

			// Provider.
			var providerLabel = ( providers[ provider ] ) ? providers[ provider ].name : ( provider || '—' );
			$( '#summary-provider' ).text( providerLabel );

			// Model.
			var modelLabel = '—';
			if ( model && models[ provider ] && models[ provider ][ model ] ) {
				modelLabel = models[ provider ][ model ];
			} else if ( model ) {
				modelLabel = model;
			}
			$( '#summary-model' ).text( modelLabel );

			// API Key.
			if ( apiKey ) {
				$( '#summary-api-key' ).text( apiKey.substring( 0, 6 ) + '••••••••••••' );
			} else if ( $( '.authyo-wizard-key-set' ).length ) {
				$( '#summary-api-key' ).text( '✓ Using existing saved key' );
			} else {
				$( '#summary-api-key' ).text( '—' );
			}

			// Content.
			var activeTab  = $( '.authyo-wizard-tab.active' ).data( 'tab' );
			var kbText     = $( '#wizard_kb_text' ).val().trim();
			var kbUrl      = $( '#wizard_kb_url' ).val().trim();
			var kbTitle    = $( '#wizard_kb_title' ).val().trim();

			if ( 'kb-text' === activeTab && kbText ) {
				var titleLabel = kbTitle ? kbTitle + ': ' : '';
				$( '#summary-content' ).text( titleLabel + kbText.substring( 0, 60 ) + ( kbText.length > 60 ? '…' : '' ) );
			} else if ( 'kb-url' === activeTab && kbUrl ) {
				$( '#summary-content' ).text( kbUrl );
			} else {
				$( '#summary-content' ).text( 'None (can add later)' );
			}

			// Suggested Questions.
			var questions = $( '#wizard_suggested_questions' ).val().trim();
			if ( questions ) {
				var lines = questions.split( '\n' ).filter( function ( l ) { return l.trim(); } );
				$( '#summary-questions' ).text( lines.length + ' question(s) set' );
			} else {
				$( '#summary-questions' ).text( 'None' );
			}
		},

		// ---------------------------------------------------------------
		// Finish / Save
		// ---------------------------------------------------------------

		/**
		 * Collect all form data and POST to the wizard save endpoint.
		 */
		finishSetup: function () {
			var self    = this;
			var $btn    = $( '#authyo-wizard-finish' );
			var $error  = $( '#authyo-wizard-save-error' );
			var activeTab = $( '.authyo-wizard-tab.active' ).data( 'tab' ) || 'kb-text';

			$error.hide();
			$btn.prop( 'disabled', true ).text( authyoWizardParams.i18n.saving );

			var kbType  = ( 'kb-url' === activeTab ) ? 'url' : 'text';
			var kbText  = $( '#wizard_kb_text' ).val().trim();
			var kbUrl   = $( '#wizard_kb_url' ).val().trim();
			var kbTitle = $( '#wizard_kb_title' ).val().trim();

			$.ajax( {
				url: authyoWizardParams.ajaxUrl,
				method: 'POST',
				data: {
					action:              'authyo_chatlead_wizard_save',
					nonce:               authyoWizardParams.nonce,
					provider:            self.getSelectedProvider(),
					api_key:             $( '#wizard_api_key' ).val().trim(),
					model:               $( '#wizard_model' ).val() || '',
					suggested_questions: $( '#wizard_suggested_questions' ).val().trim(),
					enable_widget:       $( '#wizard_enable_widget' ).is( ':checked' ) ? 1 : 0,
					kb_type:             kbType,
					kb_text:             kbText,
					kb_title:            kbTitle,
					kb_url:              kbUrl,
				},
				success: function ( response ) {
					if ( response.success ) {
						// Redirect to AI Chatbot settings page with success flag.
						var redirectUrl = authyoWizardParams.settingsUrl + '&wizard_done=1';
						window.location.href = redirectUrl;
					} else {
						var msg = ( response.data && response.data.message )
							? response.data.message
							: authyoWizardParams.i18n.saving_error;
						$error.text( msg ).slideDown( 200 );
						$btn.prop( 'disabled', false ).text( 'Finish Setup ✓' );
					}
				},
				error: function () {
					$error.text( authyoWizardParams.i18n.saving_error ).slideDown( 200 );
					$btn.prop( 'disabled', false ).text( 'Finish Setup ✓' );
				},
			} );
		},
	};

	// Boot wizard on DOM ready.
	$( function () {
		Wizard.init();
	} );

} )( jQuery );
