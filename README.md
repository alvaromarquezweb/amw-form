# AMW Form

Lightweight, configurable contact form for WordPress. Several forms, no database tables, no bloat.

## Features

- **Configurable fields**: text, email, web address, phone, number, date, dropdown, radio buttons, textarea and checkbox. Add, remove and reorder from the settings page.
- **Several forms**: create more forms from the bar next to the Save button and use `[amw_form id="..."]`. Each form has its own fields, recipient, subject, texts and thank-you page; style, privacy and anti-spam are shared.
- **Recipient by option**: in a dropdown or radio field write `Sales | sales@example.com` and the message goes to that address. The addresses stay on the server.
- **Auto-reply** to the visitor (optional, per form): only your text goes out, never what the visitor wrote, and one per address and hour.
- **Message origin** in the email: campaign (UTM), entry page and referring domain, with no cookies and nothing stored on the server.
- **Starter presets**: basic contact, full contact, quote request and review.
- **Export / import** from the AMW panel: the main form configuration as JSON to replicate it on another site (recipients, Turnstile keys, the visitor IP setting and extra forms are never exported or overwritten).
- **Style presets**: Inherit from theme, Minimal (the look of alvaromarquezweb.com), Dark and Retro Space (black and yellow, same palette as AMW Reservas), plus color/radius overrides and a custom CSS field. The form container has no background or padding: set those in your page builder.
- **Built-in anti-spam**: honeypot (can be turned off), minimum fill time and a small per-visitor rate limit. Optional extra check: simple sum or Cloudflare Turnstile.
- **Phone with country prefix**, strict email check and sensible length limits per field.
- **Conversion tracking**: optional thank-you page, plus an `amw_form_sent` DOM event and a `dataLayer` push.
- **Email subject** can include the value of a chosen field. A **test email** button in the panel header checks your mail setup, and the panel warns when no SMTP plugin is detected and shows the last failed send.
- **Privacy consent** checkbox always required, with a link to your privacy page.
- **AJAX submission** with a plain `admin-post` fallback when JavaScript is off.
- **Assets only where needed**: CSS and JS load only on pages that render the shortcode.
- **Clean uninstall**: deleting the plugin removes all its data.
- English source strings with a Spanish (es_ES) translation.

## Usage

1. Install and activate **AMW Core**, then activate this plugin and open **AMW → AMW Form**.
2. Pick a field preset (or build your own), set the recipient, texts and style.
3. Add `[amw_form]` to a page, a Divi code/text module or a widget. For another form, create it in the bar next to Save and use its shortcode, `[amw_form id="quote"]`.

Messages are sent with `wp_mail()` and are **not stored** by the plugin. For reliable delivery and a safety net, use an SMTP plugin with logging enabled (for example FluentSMTP).

## Notes

- **No nonce on purpose**: a public contact form is cached by most page caches (LiteSpeed, etc.) and a cached nonce would expire and break the form. Protection comes from the honeypot, the minimum fill time, the rate limit and the optional sum or Turnstile check.
- For multi-step forms, payments or file uploads use a full form plugin such as Fluent Forms.
- Behind a reverse proxy or Cloudflare the visitor IP may be the proxy IP. Choose the header in Anti-spam, or use the `amw_form_client_ip` filter.

## Security notes

- All settings are saved only by users with `manage_options`; the JSON import also checks a nonce and never overwrites recipients or the Turnstile keys.
- Every posted value is sanitised and validated on the server (type, length, allowed dropdown and radio values). Output is escaped. Nothing the visitor types is ever stored: it only goes into the email.
- Header injection is blocked: line breaks are stripped from all values, the subject and the Reply-To name.
- The Turnstile secret key is never printed back in the settings page and is excluded from export/import.
- Rate limiting stores only a salted hash of the visitor IP in a transient that expires after 10 minutes. The auto-reply and the sum check keep a salted hash too (of the address and the token) to limit repeats.
- The auto-reply never includes what the visitor typed, so the form cannot be used to send text to a third party.
- If you enable Turnstile, the visitor's browser loads a script from Cloudflare and the visitor IP is shared with Cloudflare for the check. Mention it in your privacy policy.
- The custom CSS field is for administrators only and has HTML tags stripped.

## Hooks

| Hook | Type | Purpose |
|------|------|---------|
| `amw_form_min_time_ms` | filter | Minimum fill time in ms (default 3000). |
| `amw_form_rate_limit` | filter | Messages sent per visitor per 10 minutes (default 5, 0 = off). |
| `amw_form_attempt_limit` | filter | Submission attempts (valid or not) per visitor per 10 minutes (default 30, 0 = off). |
| `amw_form_client_ip` | filter | Visitor IP used for the rate limit and Turnstile. |
| `amw_form_max_length` | filter | Max length of a field (receives the value and the field). |
| `amw_form_default_country` | filter | Default phone prefix (ISO code, `ES` by default). |
| `amw_form_math_ttl` | filter | Seconds the sum token stays valid (12 hours by default). |
| `amw_form_recipient` | filter | Recipients of the message (receives the address, the values and the options). |
| `amw_form_has_mailer` | filter | Force the SMTP detection used by the panel warning. |
| `amw_form_name_field_ids` | filter | Field ids treated as the visitor name. |
| `amw_form_autoreply_interval` | filter | Seconds between two auto-replies to the same address (default 3600). |
| `amw_form_sent` | action | Fires after a successful `wp_mail()`; receives the values and the options. |

## Requirements

WordPress 6.3+, PHP 7.4+ and the AMW Core plugin (1.0.0 or later), installed and active. Without the Core the plugin does not load.

## License

GPL-2.0-or-later.

## Releasing

Bump only the `Version:` line in `amw-form.php`, tag the release as `vX.Y.Z` and publish it.
