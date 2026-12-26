=== Authyo ChatLead - Chatbot Lead Capture ===
Contributors: konceptwise
Tags: lead capture, otp verification, chatbot, contact form, lead generation
Requires at least: 5.5
Tested up to: 7.2
Stable tag: 1.0.7
Requires PHP: 7.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Capture and verify leads with Authyo OTP APIs. Interactive chatbot with email and phone verification, customizable forms, and lead management.

== Description ==

Authyo ChatLead – Chatbot Lead Capture is a powerful lead capture plugin that combines an interactive chatbot interface with secure OTP (One-Time Password) verification for both email and phone numbers. Perfect for businesses that want to collect verified contact information from their website visitors.

**Video Tutorial – How to Use Authyo ChatLead Plugin**

https://www.youtube.com/watch?v=m52uu9W3eS8

This plugin helps reduce spam. If you turn on "Require the code", only visitors with a verified email address or phone number can send your form.

Codes (OTP) are optional and need an Authyo account with enough balance. The AI is optional too and needs an account with one of the AI providers below.

= Key Features =

* **Three chat modes** - AI + Lead Capture, AI Only, or Lead Capture Only
* **Lead chat** - Asks your questions one by one and shows a summary before sending
* **Email and phone verification** - One-time codes by email, SMS, WhatsApp or call, through Authyo
* **Lead Form** - Add, reorder and turn off questions, or use a Contact Form 7 or WPForms form
* **Leads** - Search, filter, mark, export as CSV, and read the chat that belongs to a lead. You choose which roles can see them
* **AI chat** - Answers from your own content with OpenAI, Claude, Gemini, Mistral, DeepSeek, Groq or Cohere
* **Knowledge** - Add texts, web pages and fixed answers
* **Analytics** - Chats, unanswered questions and AI use
* **Accessibility** - Keyboard and screen reader support
* **Privacy** - Works with the WordPress tools to export and erase personal data, and can delete old chats and leads
* **Shortcode** - `[authyo_chatlead]` shows the chat only on the pages you choose. The older `[authyo_ai_chat]` and `[chatlead_by_authyo]` still work

= Supported Field Types =

* Name
* Email (with OTP verification)
* Phone (with country code and OTP verification)
* Message
* Number
* Address
* Other question (your own question with a text answer)

= Use Cases =

* Lead generation for sales teams
* Contact form with verified information
* Newsletter signups with email verification
* Customer support inquiries
* Event registrations
* Quote requests

= Requirements =

* WordPress 5.5 or higher
* PHP 7.2 or higher, with the openssl extension to save keys
* For codes (OTP): an account at [authyo.io](https://authyo.io)
* For the AI: an API key of one of the supported AI providers

== Installation ==

1. Upload the `authyo-chatlead` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Open **Authyo ChatLead** and click **Guided setup**. It asks for everything the chat needs, step by step
4. Look at the checklist on the dashboard. It shows what is ready and what is still missing

To show the chat only on some pages, turn off "Show the chat on all pages" under **Settings > General** and add the shortcode `[authyo_chatlead]` to those pages.

== Frequently Asked Questions ==

= How do I get Authyo API credentials? =

Visit [authyo.io](https://authyo.io) to sign up for an account and get your App ID, Client ID and Client Secret. Enter them under **Settings > Leads**. After that, the email and phone questions of your own form ask for a code. You can turn this off for each question under **Lead Form**.

= Can I choose which questions the chat asks? =

Yes. Under **Lead Form** you can add, remove, reorder and turn off questions, and change their texts. You can also use the fields of a Contact Form 7 or WPForms form.

= What happens when a code cannot be sent or does not arrive? =

By default the visitor can continue without it, and the lead is marked "Not verified". Turn on "Require the code" under **Settings > Leads** if you only want verified leads.

= The chat did not change after an update. What can I do? =

Clear the cache of your cache plugin or hosting, then reload the page.

= Is there a limit for AI answers or codes? =

There is no limit for the whole site, so a busy site keeps working. Each visitor is counted on their own, which stops scripts that send many requests. If there are many more AI answers or codes than usual, you see a note on the pages of the plugin. Set a spending limit in your account at the AI provider and at Authyo too. Under **Settings > Leads** you can also choose the countries that can get codes by phone.

= Can someone who is not an administrator work with the leads? =

Yes. Choose the roles under **Settings > Leads > Who Can See Leads**. They can read, mark, download and delete leads, and nothing else in this plugin.

= My site is behind a proxy or CDN. Does the limit for repeated requests work? =

Yes with Cloudflare and with a proxy in your own network. Behind another public proxy all visitors can look like one, so they share one limit. In that case ask your developer to turn on the filter `authyo_chatlead_trust_proxy_headers`, but only if visitors cannot reach your server without the proxy.

= Is the plugin GDPR compliant? =

You are responsible for how you use personal data. The plugin helps: it shows a privacy note with a link to your privacy policy, suggests a text for that policy (**Settings > Privacy > Policy Guide**), supports the WordPress tools to export and erase personal data, and can delete old chats and leads after a number of days.

= What happens to my data if I uninstall the plugin? =

Turning the plugin off keeps everything. Deleting it removes all settings, leads, chats, knowledge and scheduled tasks of the plugin, on a multisite network from every site. Download your leads as CSV first if you want to keep them.

== Changelog ==

= 1.0.7 =
* New: Easier setup, with a step-by-step guide, one Settings page and a checklist on the dashboard.
* New: Visitors can check and change their answers before sending, and skip optional questions.
* New: If a code does not arrive, visitors can still send their details. The lead is then marked "Not verified". You can also choose to accept verified leads only.
* New: If the AI is not available, visitors can use the contact form instead.
* New: Each lead has its own page with the full chat. You can filter leads, delete many at once and choose who in your team can see them.
* New: The chat can open by itself after some time, after scrolling or when a visitor is about to leave. Off by default.
* New: Protection against misuse of codes and AI answers, and a choice of countries that can get codes by phone.
* New: You can edit the texts you added in Knowledge.
* Update: Works better on phones, with a keyboard, with screen readers and in languages written from right to left.
* Update: Contact Form 7 and WPForms forms work better in the chat, with their own emails and spam checks.
* Update: The "Powered by" link is now off unless you turn it on.
* Security: Better protection of visitor details, codes and leads.
* Fix: Leads are marked "Verified" only after the visitor has entered a correct code.
* Fix: Visitors no longer lose what they typed when the connection drops.
* Fix: Many smaller problems in the chat, the settings and the lead list.
* Removed: Moving the robot by dragging, and adding WooCommerce products automatically.
* Needs WordPress 5.5 and PHP 7.2 or newer.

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

= 1.0.7 =
One chat window for all modes, simpler settings, better protection against costs from scripts, and many fixes. Clear your page cache after the update. Your settings and leads are kept.

= 1.0.3 =
Performance improvement: Smarter button labels based on API configuration. Recommended update for all users.

= 1.0.2 =
Performance improvement and security hardening. Recommended update for all users.

= 1.0.0 =
Initial release of Authyo ChatLead – Chatbot Lead Capture.

== Privacy Policy ==

= What is saved on your site =

* **Leads:** the answers a visitor sends (for example name, email address, phone number, country, message and your own questions), whether they were verified, the status you give them, the question asked to the AI before, the form they came from, a link to the chat, and the date. Leads stay until you delete them, or for the number of days you choose under **Settings > Data**.
* **Chats:** in all modes, the messages of the visitor and the chat, the address of the page, a shortened IP address, a rating if given, and the date. You can delete old chats automatically under **Settings > Data**. Answers in the contact form are not part of it. They are only saved with the lead, after the visitor presses Send.
* **Unanswered questions:** the text of questions the AI could not answer, until you delete them under **Analytics**, erase the person's data or delete the plugin. If old chats are deleted automatically, old questions are deleted too.
* **Saved AI answers:** first questions of a chat with their answers, for the number of hours you choose.
* **AI use:** the number of tokens per answer, and how many AI answers and codes there were in the current hour, without personal details.
* **Webhook problem:** the time and the reason when a lead could not be sent.
* **For up to 30 minutes:** a code made from the IP address, email address or phone number, and the random number of the browser, to limit misuse and to remember who is verified.

In the visitor's browser, the chat is kept in the browser storage so that it is still there on the next page. Contact details are removed from it after sending. The browser also keeps a random number for one hour, which protects the chat against scripts. The plugin sets no cookies.

= Third-Party Services =

This plugin connects to external services when configured by the site administrator. No data is sent to an external service unless the administrator sets up or uses the feature that needs it.

**1. Authyo API** (for OTP verification)
The plugin uses the Authyo API (`app.authyo.io`) to send and verify OTP codes for email and phone number verification. The email address or phone number of the visitor and the code they enter are sent to this service, together with the address of your site. This happens only when you saved Authyo keys, and only for questions with "Verify with a code" on. In your own form this is on for email and phone until you turn it off.

* Service URL: [https://app.authyo.io](https://app.authyo.io)
* Privacy Policy: [https://authyo.io/privacy-policy/](https://authyo.io/privacy-policy/)
* Terms of Service: [https://authyo.io/terms-service/](https://authyo.io/terms-service/)

**AI providers (2 to 8, optional, only the one you choose)**
In the modes with AI, the plugin sends to the chosen provider: the visitor's message, the earlier messages of the same chat, the matching parts of your knowledge, the name of your site, and your instructions. A fixed answer is sent too if "friendly sentence" is on for it. If a visitor types personal details in the chat, they are part of that message. Answers to the questions of the lead form are not sent. When you click "Test", one short test message is sent.

**2. OpenAI API** (for AI chatbot — optional)
* Service URL: [https://api.openai.com](https://api.openai.com)
* Privacy Policy: [https://openai.com/privacy/](https://openai.com/privacy/)
* Terms of Use: [https://openai.com/terms/](https://openai.com/terms/)

**3. Anthropic Claude API** (for AI chatbot — optional)
* Service URL: [https://api.anthropic.com](https://api.anthropic.com)
* Privacy Policy: [https://www.anthropic.com/privacy](https://www.anthropic.com/privacy)
* Terms of Service: [https://www.anthropic.com/terms](https://www.anthropic.com/terms)

**4. Google Gemini API** (for AI chatbot — optional)
* Service URL: [https://generativelanguage.googleapis.com](https://generativelanguage.googleapis.com)
* Privacy Policy: [https://policies.google.com/privacy](https://policies.google.com/privacy)
* Terms of Service: [https://policies.google.com/terms](https://policies.google.com/terms)

**5. Mistral AI API** (for AI chatbot — optional)
* Service URL: [https://api.mistral.ai](https://api.mistral.ai)
* Privacy Policy: [https://legal.mistral.ai/terms/privacy-policy/](https://legal.mistral.ai/terms/privacy-policy/)
* Terms of Service: [https://mistral.ai/terms](https://mistral.ai/terms)

**6. DeepSeek API** (for AI chatbot — optional)
* Service URL: [https://api.deepseek.com](https://api.deepseek.com)
* Privacy Policy: [https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* Terms of Service: [https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html)

**7. Groq API** (for AI chatbot — optional)
* Service URL: [https://api.groq.com](https://api.groq.com)
* Privacy Policy: [https://groq.com/privacy-policy/](https://groq.com/privacy-policy/)
* Terms of Service: [https://groq.com/terms-of-use/](https://groq.com/terms-of-use/)

**8. Cohere API** (for AI chatbot — optional)
* Service URL: [https://api.cohere.com](https://api.cohere.com)
* Privacy Policy: [https://cohere.com/privacy](https://cohere.com/privacy)
* Terms of Service: [https://cohere.com/terms-of-use](https://cohere.com/terms-of-use)

**9. URL Import** (for knowledge base — optional)
When an administrator imports a webpage URL into the knowledge base, the plugin makes an HTTP request to the specified URL to fetch its content. Only URLs explicitly provided by the administrator are fetched.

**10. Webhook URL** (admin-configurable — optional)
When the site administrator configures a webhook URL, each new lead with all its answers is sent as a JSON POST to that address. If that fails, it is tried again for about a day. Only activated when explicitly configured by the administrator.

**11. Contact Form 7, WPForms and Akismet** (optional)
If you use a form of one of these plugins in the chat, the answers are also given to that plugin, which can send emails, save entries, or check for spam, as you set it up there. For WPForms, the only spam check used in the chat is Akismet.

**12. Email notification** (optional)
If you turn on the email for new leads, it contains all answers of the lead and is sent with the email system of your site.

API keys, the client secret and the webhook secret are encrypted (AES-256-CBC) before they are saved. The App ID and Client ID are not secret and are saved as they are. No visitor data is sent to other services than those described here.

== Support ==

For support, please visit [authyo.io/contact](https://authyo.io/contact-us/) or contact us at support@authyo.io.

== Credits ==

The charts under Analytics use [Chart.js](https://github.com/chartjs/Chart.js) 4.4.0 (MIT license), which is included in the plugin.

Developed by Authyo - Secure authentication and verification solutions.

Konceptwise is the main company and Authyo is a product under Konceptwise Digital Media Pvt Ltd.
