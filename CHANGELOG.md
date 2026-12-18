# Changelog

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
