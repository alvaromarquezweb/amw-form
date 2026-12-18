# Changelog

## 1.0.1

### Added

- Several forms: create more forms from the bar next to the Save button and place each one with `[amw_form id="..."]`. Each form has its own fields, recipient, subject, texts, messages and thank-you page; style, privacy, anti-spam, origin and visitor IP settings are shared.
- Send each dropdown or radio option to a different email with the `Option | email@example.com` syntax. The recipients stay on the server and are never printed in the public form or exported.
- New field types: radio buttons and web address (a missing `https://` is completed).
- Optional auto-reply to the visitor, per form. It only contains the text set in the panel (never what the visitor wrote, except a cleaned first name), and each address gets at most one per hour.
- Message origin in the email: campaign (UTM), entry page and referring site (domain only), kept by the browser until the tab closes. No cookies, nothing stored on the server. It can be turned off.
- The honeypot can be turned on and off from the Anti-spam tab (on by default).
- Visitor IP behind a proxy: choose Cloudflare or X-Forwarded-For in the Anti-spam tab (only a valid IP is accepted).
- Warning in the panel header when no SMTP plugin is detected, and a notice with the last failed send until the next one succeeds.
- Name field recognised by its id (name, nombre, etc.): autocomplete, shorter limit and the name in Reply-To.
- Hint box and placeholder example in the field editor for the per-option recipients.

### Changed

- The panel has four tabs: Fields, Email & texts, Style and Anti-spam. The Advanced tab and the Usage section are gone.
- The form switcher, the shortcode with a copy button and the New and Delete buttons live in the Save bar.
- Uninstalling always deletes all the plugin data (settings, last error and temporary counters), as the other AMW plugins do. The uninstall option is removed.
- The SMTP warning sits in the header, on the same line as the test email button.

### Fixed

- Starter presets do nothing when the browser blocks dialogs: the confirmation is now inline and the preset data travels in the button.
- Phone: the server accepted 6 to 12 digits while the field allowed 15. Both are 6 to 15 now.
- Number field: signs, exponents and spaces are refused (plain number with an optional decimal part).
- Minimum fill time: the AJAX submission now requires it (the no-JavaScript fallback still works without it).
- Anti-spam sum: a solved sum can be used only once.
- Dropdown options with numeric labels ("1", "10") were refused.

## 1.0.0

- First release.
- Built on AMW Core: panel under the AMW menu, shared header and styles.
- Configurable fields (8 types) with add, remove and reorder.
- Starter presets: basic contact, full contact, quote request, review.
- JSON export / import (site-specific values and secrets are never exported).
- Style presets (inherit, minimal, dark, Retro Space), overrides and custom CSS.
- Honeypot, minimum fill time, rate limit and optional Cloudflare Turnstile.
- Optional simple sum check as an alternative to Turnstile (signed, stateless, works with page caching). Off by default.
- AJAX submission with a no-JavaScript fallback.
- Phone field with country prefix selector and strict number checks; strict email check; length limits (name 60, other text 100, email 100, message 5000), filterable.
- Optional thank-you page redirect, plus `amw_form_sent` DOM event and `dataLayer` push for conversion tracking.
- "Use as email subject" option on text and dropdown fields.
- Character counter on message fields.
- "Send test email" button in the Tools tab.
- Optional deletion of all plugin data on uninstall.
- English source strings and Spanish (es_ES) translation.
- Hardening: strict string checks on every input, attempt flood guard, Turnstile secret never echoed, Reply-To name sanitising, import size limit and `index.php` guards.
- Updates from GitHub releases, through AMW Core.
