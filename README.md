# AMW Form

Lightweight, configurable contact form for WordPress. One form per site, no database tables, no bloat.

## Features

- **Configurable fields**: text, email, phone, number, date, dropdown, textarea and checkbox. Add, remove and reorder from the settings page.
- **Starter presets**: basic contact, full contact, quote request and review.
- **Export / import** from the AMW panel: the whole configuration as JSON to replicate a form on another site (the recipient email, Turnstile keys and uninstall option are never exported or overwritten).
- **Style presets**: Inherit from theme, Minimal (the look of alvaromarquezweb.com), Dark and Retro Space (black and yellow, same palette as AMW Reservas), plus color/radius overrides and a custom CSS field. The form container has no background or padding: set those in your page builder.
- **Built-in anti-spam**: honeypot, minimum fill time and a small per-visitor rate limit. Optional extra check: simple sum or Cloudflare Turnstile.
- **Phone with country prefix**, strict email check and sensible length limits per field.
- **Conversion tracking**: optional thank-you page, plus an `amw_form_sent` DOM event and a `dataLayer` push.
- **Email subject** can include the value of a chosen field. A **test email** button in the panel header checks your mail setup.
- **Privacy consent** checkbox always required, with a link to your privacy page.
- **AJAX submission** with a plain `admin-post` fallback when JavaScript is off.
- **Assets only where needed**: CSS and JS load only on pages that render the shortcode.
- **Uninstall option**: delete all plugin data when the plugin is deleted (off by default).
- English source strings with a Spanish (es_ES) translation.

## Usage

1. Install and activate **AMW Core**, then activate this plugin and open **AMW → AMW Form**.
2. Pick a field preset (or build your own), set the recipient, texts and style.
3. Add `[amw_form]` to a page, a Divi code/text module or a widget.

Messages are sent with `wp_mail()` and are **not stored** by the plugin. For reliable delivery and a safety net, use an SMTP plugin with logging enabled (for example FluentSMTP).

## Notes

- **No nonce on purpose**: a public contact form is cached by most page caches (LiteSpeed, etc.) and a cached nonce would expire and break the form. Protection comes from the honeypot, the minimum fill time, the rate limit and the optional sum or Turnstile check.
- **One form per site.** For several forms use Fluent Forms or Contact Form 7.
- Behind a reverse proxy the visitor IP may be the proxy IP. Use the `amw_form_client_ip` filter to return the real one.

## Security notes

- All settings are saved only by users with `manage_options`; the JSON import also checks a nonce and never overwrites the recipient email or the Turnstile keys.
- Every posted value is sanitised and validated on the server (type, length, allowed dropdown values). Output is escaped. Nothing the visitor types is ever stored: it only goes into the email.
- Header injection is blocked: line breaks are stripped from all values, the subject and the Reply-To name.
- The Turnstile secret key is never printed back in the settings page and is excluded from export/import.
- Rate limiting stores only a salted hash of the visitor IP in a transient that expires after 10 minutes.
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
| `amw_form_sent` | action | Fires after a successful `wp_mail()`; receives the values and the options. |

## Requirements

WordPress 6.3+, PHP 7.4+ and the AMW Core plugin (1.0.0 or later), installed and active. Without the Core the plugin does not load.

## License

GPL-2.0-or-later.

## Releasing

Bump only the `Version:` line in `amw-form.php`, tag the release as `vX.Y.Z` and publish it.
