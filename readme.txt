=== Authyo ChatLead - Chatbot Lead Capture ===
Contributors: konceptwise
Tags: lead capture, otp verification, chatbot, contact form, lead generation
Requires at least: 5.0
Tested up to: 7.1
Stable tag: 1.0.6
Requires PHP: 7.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Capture and verify leads with Authyo OTP APIs. Interactive chatbot with email and phone verification, customizable forms, and lead management.

== Description ==

Authyo ChatLead – Chatbot Lead Capture is a powerful lead capture plugin that combines an interactive chatbot interface with secure OTP (One-Time Password) verification for both email and phone numbers. Perfect for businesses that want to collect verified contact information from their website visitors.

**Video Tutorial – How to Use Authyo ChatLead Plugin**

https://www.youtube.com/watch?v=m52uu9W3eS8

This plugin helps reduce spam and ensures that only verified users can submit your forms.

Note: OTP verification requires valid Authyo API credentials and sufficient wallet balance.

= Key Features =

* **Interactive Chatbot** - Engaging conversational interface for lead capture
* **Email OTP Verification** - Verify email addresses with one-time passwords
* **Phone OTP Verification** - Verify phone numbers with SMS OTP
* **Country Selection** - Automatic country code handling with cached country list
* **Form Builder** - Drag-and-drop interface to customize chatbot fields
* **Lead Management** - View, filter, and search leads from admin dashboard
* **Accessibility** - ARIA labels, keyboard navigation, screen reader support
* **Responsive Design** - Works perfectly on desktop, tablet, and mobile devices
* **AI Chatbot** - Answer visitor questions using your own knowledge base with OpenAI, Claude, Gemini, Mistral, DeepSeek, Groq, or Cohere
* **Knowledge Base** - Add text content or import webpage URLs for the AI to learn from
* **Unified Mode** - AI chatbot + lead capture in one seamless conversation
* **Widget Support** - Optional floating widget for site-wide deployment
* **Shortcode** - `[authyo_chatlead]`, `[authyo_ai_chat]`, or the legacy `[chatlead_by_authyo]` for embedding in pages/posts

= Supported Field Types =

* Name
* Email (with OTP verification)
* Phone (with country code and OTP verification)
* Message
* Number
* Address

= Use Cases =

* Lead generation for sales teams
* Contact form with verified information
* Newsletter signups with email verification
* Customer support inquiries
* Event registrations
* Quote requests

= Requirements =

* Authyo API credentials (get them at [authyo.io](https://authyo.io))
* WordPress 5.0 or higher
* PHP 7.2 or higher

== Installation ==

1. Upload the `authyo-chatlead` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to **Authyo ChatLead → Settings** and enter your Authyo API credentials
4. Click "Refresh Country List" to cache the country data
5. Go to **Authyo ChatLead → Form Builder** to customize your chatbot fields
6. Add the shortcode `[authyo_chatlead]` to any page or post
7. Alternatively, enable the floating widget in settings for site-wide deployment

== Frequently Asked Questions ==

= How do I get Authyo API credentials? =

Visit [authyo.io](https://authyo.io) to sign up for an account and obtain your App ID, Client ID, and Client Secret.

= Can I customize which fields appear in the chatbot? =

Yes! Go to **Authyo ChatLead → Form Builder** to add, remove, reorder, and configure fields. You can enable/disable fields, change labels and placeholders, and set required status.

= Can I use the chatbot on multiple pages? =

Yes! You can either:
1. Add the `[authyo_chatlead]` shortcode to specific pages/posts
2. Enable the floating widget in settings for site-wide deployment

= Is the plugin GDPR compliant? =

The plugin stores lead data in your WordPress database. You are responsible for ensuring compliance with GDPR and other privacy regulations. We recommend adding appropriate privacy notices and obtaining consent before collecting personal data.

= What happens to my data if I uninstall the plugin? =

When you uninstall (not just deactivate) the plugin, all data is permanently removed including:
* Plugin settings
* Lead database table
* Cached country list
* Scheduled events

== Changelog ==

= 1.0.6 =
* Update: Compatibility and stability improvements.

= 1.0.5 =
* New: AI Chatbot module — answer visitor questions using OpenAI, Claude, Gemini, Mistral, DeepSeek, Groq, or Cohere
* New: Knowledge Base — add text content or import webpage URLs for the AI to learn from
* New: Unified chat mode — AI chatbot and lead capture in a single widget conversation
* New: Guided Setup popup — step-by-step wizard to configure the entire plugin in minutes
* New: Lead status tracking — mark leads as New, Read, or Connected with colored badges
* New: Lead status bulk actions — mark multiple leads at once from the leads table
* New: Lead status filter — filter leads by status in the admin leads list
* New: Chat mode selector (Unified / AI Only / Lead Capture Only)
* New: Email notification settings in guided setup
* New: OTP test and verify flow in guided setup
* New: Configuration status dashboard on AI settings page
* New: Session persistence — chat conversations survive page navigation
* New: Fallback behavior — when AI can't answer, smoothly transition to lead capture
* New: [authyo_ai_chat] shortcode for embedding the AI chatbot
* Fix: OTP verification now works correctly on all frontend widgets
* Fix: Encryption consistency — all encrypt/decrypt methods use the same IV format
* Fix: Prevented double-encryption of API keys and OTP secrets
* Fix: Lead status changes no longer cause "headers already sent" error
* Fix: MySQL strict mode compatibility for TEXT column defaults
* Security: Encrypted storage for AI API keys (AES-256-CBC)
* Security: Rate limiting on AI chat endpoint (20 requests per 5 minutes per IP)
* Security: Frontend no longer exposes technical API error messages

= 1.0.4 =
* Added internationalization support (i18n) with text domain loading
* Added color customization settings for robot, eyes, and message styling
* Added chatbot display mode selector (Advanced Robot / Basic Chatbot)
* Added robot greeting messages configuration
* Added email notification settings for new leads
* Security: Improved encryption key derivation using sha256 hash

= 1.0.3 =
* Performance improvement: Phone number button now shows "Next" instead of "Send OTP" when Authyo API keys are not configured
* Performance improvement: Fixed chatbot widget scrolling with the page — widget now stays fixed in place on both desktop and mobile

= 1.0.2 =
* Performance improvement

= 1.0.1 =
* Added credential help links in admin settings
* Version bumped to 1.0.1

= 1.0.0 =
* Initial release
* Interactive chatbot with conversational flow
* Email OTP verification via Authyo API
* Phone OTP verification with country code support
* Admin form builder with 6 field types
* Lead management with filters, search, and pagination
* Accessibility features (ARIA labels, keyboard navigation)
* Responsive design for all devices
* Optional floating widget
* Shortcode support
* Complete uninstall cleanup

== Upgrade Notice ==

= 1.0.3 =
Performance improvement: Smarter button labels based on API configuration. Recommended update for all users.

= 1.0.2 =
Performance improvement and security hardening. Recommended update for all users.

= 1.0.0 =
Initial release of Authyo ChatLead – Chatbot Lead Capture.

== Privacy Policy ==

This plugin stores lead information (name, email, phone, message) in your WordPress database.

= Third-Party Services =

This plugin connects to external services when configured by the site administrator. No data is sent to any external service unless the administrator explicitly enters API credentials and enables the feature.

**1. Authyo API** (for OTP verification)
The plugin uses the Authyo API (`app.authyo.io`) to send and verify OTP codes for email and phone number verification. User email addresses and phone numbers are sent to this service during the OTP verification process.

* Service URL: [https://app.authyo.io](https://app.authyo.io)
* Privacy Policy: [https://authyo.io/privacy-policy/](https://authyo.io/privacy-policy/)
* Terms of Service: [https://authyo.io/terms/](https://authyo.io/terms/)

**2. OpenAI API** (for AI chatbot — optional)
When the AI chatbot feature is enabled with an OpenAI API key, visitor chat messages and knowledge base content are sent to OpenAI's API (`api.openai.com`) to generate responses.

* Service URL: [https://api.openai.com](https://api.openai.com)
* Privacy Policy: [https://openai.com/privacy/](https://openai.com/privacy/)
* Terms of Use: [https://openai.com/terms/](https://openai.com/terms/)

**3. Anthropic Claude API** (for AI chatbot — optional)
When the AI chatbot feature is enabled with a Claude API key, visitor chat messages and knowledge base content are sent to Anthropic's API (`api.anthropic.com`) to generate responses.

* Service URL: [https://api.anthropic.com](https://api.anthropic.com)
* Privacy Policy: [https://www.anthropic.com/privacy](https://www.anthropic.com/privacy)
* Terms of Service: [https://www.anthropic.com/terms](https://www.anthropic.com/terms)

**4. Google Gemini API** (for AI chatbot — optional)
* Service URL: [https://generativelanguage.googleapis.com](https://generativelanguage.googleapis.com)
* Privacy Policy: [https://policies.google.com/privacy](https://policies.google.com/privacy)
* Terms of Service: [https://policies.google.com/terms](https://policies.google.com/terms)

**5. Mistral AI API** (for AI chatbot — optional)
* Service URL: [https://api.mistral.ai](https://api.mistral.ai)
* Privacy Policy: [https://mistral.ai/terms/#privacy-policy](https://mistral.ai/terms/#privacy-policy)
* Terms of Service: [https://mistral.ai/terms](https://mistral.ai/terms)

**6. DeepSeek API** (for AI chatbot — optional)
* Service URL: [https://api.deepseek.com](https://api.deepseek.com)
* Privacy Policy: [https://www.deepseek.com/privacy](https://www.deepseek.com/privacy)
* Terms of Service: [https://www.deepseek.com/terms](https://www.deepseek.com/terms)

**7. Groq API** (for AI chatbot — optional)
* Service URL: [https://api.groq.com](https://api.groq.com)
* Privacy Policy: [https://groq.com/privacy-policy/](https://groq.com/privacy-policy/)
* Terms of Service: [https://groq.com/terms-of-use/](https://groq.com/terms-of-use/)

**8. Cohere API** (for AI chatbot — optional)
* Service URL: [https://api.cohere.com](https://api.cohere.com)
* Privacy Policy: [https://cohere.com/privacy](https://cohere.com/privacy)
* Terms of Service: [https://cohere.com/terms-of-use](https://cohere.com/terms-of-use)

The plugin connects to only ONE of the above AI providers at a time, based on the administrator's selection. No data is sent to any provider unless the administrator explicitly configures the API key.

**9. URL Import** (for knowledge base — optional)
When an administrator imports a webpage URL into the knowledge base, the plugin makes an HTTP request to the specified URL to fetch its content. Only URLs explicitly provided by the administrator are fetched.

**10. Webhook URL** (admin-configurable — optional)
When the site administrator configures a webhook URL, lead submission data (name, email, phone, message) is sent as a JSON POST to the configured external URL. Only activated when explicitly configured by the administrator.

All API keys are encrypted using AES-256-CBC before storage in the WordPress database. No visitor data is shared with external services beyond what is described above.

== Support ==

For support, please visit [authyo.io/contact](https://authyo.io/contact-us/) or contact us at support@authyo.io.

== Credits ==

Developed by Authyo - Secure authentication and verification solutions.

Konceptwise is the main company and Authyo is a product under Konceptwise Digital Media Pvt Ltd.
