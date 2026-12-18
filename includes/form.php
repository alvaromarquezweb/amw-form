<?php
/**
 * AMW Form - front end: shortcode, rendering, submission and mail.
 *
 * Usage: [amw_form]
 *
 * @package AMW_Form
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_shortcode( 'amw_form', 'amw_form_shortcode' );
add_action( 'wp_enqueue_scripts', 'amw_form_register_assets' );

// Submission endpoints: AJAX (normal path) and admin-post (fallback without JavaScript).
add_action( 'wp_ajax_amw_form_submit', 'amw_form_ajax' );
add_action( 'wp_ajax_nopriv_amw_form_submit', 'amw_form_ajax' );
add_action( 'admin_post_amw_form_submit', 'amw_form_post' );
add_action( 'admin_post_nopriv_amw_form_submit', 'amw_form_post' );

// ─────────────────────────────────────────────────────────────
// 1. ASSETS (registered always, enqueued only when the shortcode renders)
// ─────────────────────────────────────────────────────────────

function amw_form_register_assets() {
    $css = AMW_FORM_DIR . 'assets/css/form.css';
    $js  = AMW_FORM_DIR . 'assets/js/form.js';

    wp_register_style(
        'amw-form',
        AMW_FORM_URL . 'assets/css/form.css',
        [],
        file_exists( $css ) ? filemtime( $css ) : AMW_FORM_VERSION
    );
    wp_register_script(
        'amw-form',
        AMW_FORM_URL . 'assets/js/form.js',
        [],
        file_exists( $js ) ? filemtime( $js ) : AMW_FORM_VERSION,
        true
    );
    wp_register_script(
        'amw-turnstile',
        'https://challenges.cloudflare.com/turnstile/v0/api.js',
        [],
        null, // Cloudflare serves the latest version from this URL.
        [ 'strategy' => 'defer', 'in_footer' => true ]
    );
}

// ─────────────────────────────────────────────────────────────
// 2. SHORTCODE
// ─────────────────────────────────────────────────────────────

function amw_form_shortcode( $atts = [] ) {
    static $instance = 0;
    static $seen     = [];

    $atts = is_array( $atts ) ? $atts : [];
    $form = isset( $atts['id'] ) ? sanitize_key( $atts['id'] ) : '';
    if ( 'default' === $form ) {
        $form = '';
    }
    if ( '' !== $form && ! isset( amw_form_forms_list()[ $form ] ) ) {
        // Unknown form: nothing for visitors, a hint for the person who can fix it.
        return current_user_can( 'manage_options' )
            ? '<p class="amw-form__missing"><strong>AMW Form:</strong> ' . esc_html( sprintf( /* translators: %s: form id */ __( 'There is no form with the id "%s".', 'amw-form' ), $form ) ) . '</p>'
            : '';
    }
    $instance++;

    $opts  = amw_form_get_options( $form );
    $uid   = 'amw-form-' . $instance;
    $first = ! isset( $seen[ $form ] ); // Only the first copy of a form on the page shows the result of a no-JS submit.
    $seen[ $form ] = true;

    wp_enqueue_style( 'amw-form' );
    wp_enqueue_script( 'amw-form' );
    if ( 1 === $instance ) {
        wp_localize_script( 'amw-form', 'amwForm', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'origin'  => '1' === $opts['include_origin'] ? '1' : '',
            'i18n'    => [
                'sending' => __( 'Sending…', 'amw-form' ),
                'network' => __( 'Connection error. Please check your connection and try again.', 'amw-form' ),
            ],
        ] );
        if ( '' !== trim( $opts['custom_css'] ) ) {
            wp_add_inline_style( 'amw-form', $opts['custom_css'] );
        }
    }

    $use_turnstile = amw_form_turnstile_active( $opts );
    if ( $use_turnstile ) {
        wp_enqueue_script( 'amw-turnstile' );
    }

    // Result of a submission made without JavaScript.
    $flash = isset( $_GET['amw_form'] ) ? sanitize_key( wp_unslash( $_GET['amw_form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $flash_form = isset( $_GET['amw_form_id'] ) ? sanitize_key( wp_unslash( $_GET['amw_form_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $show_flash = $first && $flash_form === $form;
    $flash_messages = [
        'sent'    => [ 'ok', $opts['success_message'] ],
        'error'   => [ 'error', $opts['error_message'] ],
        'invalid' => [ 'error', __( 'Please fill in all the required fields correctly.', 'amw-form' ) ],
    ];

    // Look: preset class plus optional CSS variable overrides.
    $preset = isset( amw_form_style_presets()[ $opts['style_preset'] ] ) ? $opts['style_preset'] : 'minimal';
    $vars   = [];
    if ( sanitize_hex_color( $opts['color_accent'] ) ) {
        $vars[] = '--amw-accent:' . sanitize_hex_color( $opts['color_accent'] );
    }
    if ( sanitize_hex_color( $opts['color_accent_fg'] ) ) {
        $vars[] = '--amw-accent-fg:' . sanitize_hex_color( $opts['color_accent_fg'] );
    }
    if ( '' !== (string) $opts['radius'] ) {
        $vars[] = '--amw-radius:' . (int) $opts['radius'] . 'px';
    }

    $privacy_url = $opts['privacy_url'] ? $opts['privacy_url'] : get_privacy_policy_url();

    ob_start();
    ?>
    <span id="amw-form-at-<?php echo esc_attr( '' === $form ? 'main' : $form ); ?>"></span>
    <div class="amw-form amw-form--<?php echo esc_attr( $preset ); ?><?php echo $opts['labels_visible'] ? ' amw-form--labels' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>"<?php echo $vars ? ' style="' . esc_attr( implode( ';', $vars ) ) . '"' : ''; ?>>
        <div class="amw-form__status<?php echo ( $show_flash && isset( $flash_messages[ $flash ] ) ) ? ' is-' . esc_attr( $flash_messages[ $flash ][0] ) : ''; ?>" role="status" aria-live="polite" tabindex="-1"><?php
            if ( $show_flash && isset( $flash_messages[ $flash ] ) ) {
                echo esc_html( $flash_messages[ $flash ][1] );
            }
        ?></div>

        <?php if ( ! ( $show_flash && 'sent' === $flash ) ) : ?>
        <form class="amw-form__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-amw-form>
            <input type="hidden" name="action" value="amw_form_submit">
            <input type="hidden" name="amw_t" value="">
            <?php if ( '' !== $form ) : ?>
                <input type="hidden" name="amw_form_id" value="<?php echo esc_attr( $form ); ?>">
            <?php endif; ?>

            <?php foreach ( $opts['fields'] as $field ) : ?>
                <?php amw_form_render_field( $field, $uid, $opts ); ?>
            <?php endforeach; ?>

            <?php if ( '1' === $opts['honeypot'] ) : ?>
                <?php // Honeypot: hidden bait field. Humans never see it; bots fill it in. ?>
                <div class="amw-form__hp" aria-hidden="true">
                    <label><?php esc_html_e( 'Leave this field empty', 'amw-form' ); ?>
                        <input type="text" name="amw_website" value="" tabindex="-1" autocomplete="off">
                    </label>
                </div>
            <?php endif; ?>

            <div class="amw-form__field amw-form__field--consent">
                <label class="amw-form__check" for="<?php echo esc_attr( $uid ); ?>-consent">
                    <input type="checkbox" id="<?php echo esc_attr( $uid ); ?>-consent" name="amw_consent" value="1" required aria-describedby="<?php echo esc_attr( $uid ); ?>-consent-err">
                    <span>
                        <?php echo esc_html( $opts['consent_label'] ); ?>
                        <?php if ( $privacy_url ) : ?>
                            <a href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $opts['privacy_link_text'] ); ?><span class="amw-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'amw-form' ); ?></span></a>
                        <?php else : ?>
                            <?php echo esc_html( $opts['privacy_link_text'] ); ?>
                        <?php endif; ?>
                    </span>
                </label>
                <span class="amw-form__error" id="<?php echo esc_attr( $uid ); ?>-consent-err" data-amw-error="consent"></span>
            </div>

            <?php if ( 'math' === $opts['captcha'] ) : ?>
                <?php $challenge = amw_form_math_challenge(); ?>
                <div class="amw-form__field amw-form__field--math">
                    <label class="amw-form__label" for="<?php echo esc_attr( $uid ); ?>-math" data-amw-math-label><?php echo esc_html( $challenge['label'] ); ?></label>
                    <input type="text" id="<?php echo esc_attr( $uid ); ?>-math" name="amw_math" class="amw-form__control" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" autocomplete="off" required aria-describedby="<?php echo esc_attr( $uid ); ?>-math-err">
                    <input type="hidden" name="amw_math_token" value="<?php echo esc_attr( $challenge['token'] ); ?>">
                    <span class="amw-form__error" id="<?php echo esc_attr( $uid ); ?>-math-err" data-amw-error="math"></span>
                </div>
            <?php endif; ?>

            <?php if ( $use_turnstile ) : ?>
                <div class="cf-turnstile amw-form__turnstile" data-sitekey="<?php echo esc_attr( $opts['turnstile_site_key'] ); ?>"></div>
            <?php endif; ?>

            <div class="amw-form__actions">
                <button type="submit" class="amw-form__submit"><?php echo esc_html( $opts['button_text'] ); ?></button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Renders a single field.
 */
function amw_form_render_field( $field, $uid, $opts ) {
    $id       = $field['id'];
    $type     = $field['type'];
    $label    = $field['label'];
    $required = '1' === $field['required'];
    $dom_id   = $uid . '-' . $id;
    $name     = 'amw_f[' . $id . ']';
    $err_id   = $dom_id . '-err';
    $ph       = '' !== $field['placeholder'] ? $field['placeholder'] : $label;
    $show_lbl = '1' === $opts['labels_visible'];

    $auto = '';
    if ( 'email' === $type ) {
        $auto = 'email';
    } elseif ( 'tel' === $type ) {
        $auto = 'tel';
    } elseif ( 'url' === $type ) {
        $auto = 'url';
    } elseif ( amw_form_is_name_field( $field ) ) {
        $auto = 'name';
    }

    $common = ' id="' . esc_attr( $dom_id ) . '" name="' . esc_attr( $name ) . '" class="amw-form__control"'
        . ( $required ? ' required' : '' )
        . ' aria-describedby="' . esc_attr( $err_id ) . '"'
        . ( $auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : '' );
    ?>
    <div class="amw-form__field amw-form__field--<?php echo esc_attr( $type ); ?>">
        <?php if ( 'radio' === $type ) : ?>
            <fieldset class="amw-form__group" aria-describedby="<?php echo esc_attr( $err_id ); ?>">
                <legend class="amw-form__label"><?php echo esc_html( $label ); ?><?php echo ( $required && $show_lbl ) ? ' <span aria-hidden="true">*</span>' : ''; ?></legend>
                <?php foreach ( amw_form_field_choices( $field ) as $n => $choice ) : ?>
                    <label class="amw-form__check" for="<?php echo esc_attr( $dom_id . '-' . $n ); ?>">
                        <input type="radio" id="<?php echo esc_attr( $dom_id . '-' . $n ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $choice ); ?>"<?php echo $required ? ' required' : ''; ?>>
                        <span><?php echo esc_html( $choice ); ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        <?php elseif ( 'checkbox' === $type ) : ?>
            <label class="amw-form__check" for="<?php echo esc_attr( $dom_id ); ?>">
                <input type="checkbox" value="1" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
                <span><?php echo esc_html( $label ); ?></span>
            </label>
        <?php else : ?>
            <label class="amw-form__label<?php echo $show_lbl ? '' : ' amw-sr-only'; ?>" for="<?php echo esc_attr( $dom_id ); ?>">
                <?php echo esc_html( $label ); ?><?php echo ( $required && $show_lbl ) ? ' <span aria-hidden="true">*</span>' : ''; ?>
            </label>
            <?php if ( 'textarea' === $type ) : ?>
                <textarea rows="5" maxlength="<?php echo (int) amw_form_max_length( $field ); ?>" placeholder="<?php echo esc_attr( $ph ); ?>" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></textarea>
                <span class="amw-form__count" aria-hidden="true" data-amw-count></span>
            <?php elseif ( 'select' === $type ) : ?>
                <select <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                    <option value=""><?php echo esc_html( $ph ); ?></option>
                    <?php foreach ( amw_form_field_choices( $field ) as $choice ) : ?>
                        <option value="<?php echo esc_attr( $choice ); ?>"><?php echo esc_html( $choice ); ?></option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ( 'tel' === $type ) : ?>
                <div class="amw-form__phone">
                    <select name="<?php echo esc_attr( 'amw_cc[' . $id . ']' ); ?>" id="<?php echo esc_attr( $dom_id . '-cc' ); ?>" class="amw-form__control amw-form__cc" aria-label="<?php esc_attr_e( 'Country prefix', 'amw-form' ); ?>" autocomplete="tel-country-code">
                        <?php foreach ( amw_form_phone_codes() as $iso => $dial ) : ?>
                            <option value="<?php echo esc_attr( $iso ); ?>"<?php selected( $iso, apply_filters( 'amw_form_default_country', 'ES' ) ); ?>><?php echo esc_html( $iso . ' +' . $dial ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="tel" inputmode="tel" maxlength="<?php echo (int) amw_form_max_length( $field ); ?>" pattern="[0-9 .\-]{6,15}" placeholder="<?php echo esc_attr( $ph ); ?>" <?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                </div>
            <?php else : ?>
                <input type="<?php echo esc_attr( $type ); ?>" maxlength="<?php echo (int) amw_form_max_length( $field ); ?>" placeholder="<?php echo esc_attr( 'date' === $type ? '' : $ph ); ?>" <?php echo ( 'number' === $type ) ? 'inputmode="decimal" min="0" step="any" ' : ''; ?><?php echo 'email' === $type ? 'pattern="[^@\s]+@[^@\s]+\.[^@\s]{2,}" title="name@example.com" ' : ''; ?><?php echo $common; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <?php endif; ?>
        <?php endif; ?>
        <span class="amw-form__error" id="<?php echo esc_attr( $err_id ); ?>" data-amw-error="<?php echo esc_attr( $id ); ?>"></span>
    </div>
    <?php
}

/**
 * Choices of a dropdown field as a clean array.
 */
function amw_form_field_choices( $field ) {
    return array_map( 'strval', array_keys( amw_form_field_routes( $field ) ) ); // Numeric labels become integer keys.
}

/**
 * Choices of a dropdown field: label => recipients ('' when the choice has none).
 * The recipients stay on the server: the public form only ever prints the labels.
 */
function amw_form_field_routes( $field ) {
    $routes = [];
    if ( empty( $field['options'] ) ) {
        return $routes;
    }
    foreach ( preg_split( '/\r\n|\r|\n/', $field['options'] ) as $line ) {
        $choice = amw_form_parse_choice( $line );
        if ( '' !== $choice['label'] && ! isset( $routes[ $choice['label'] ] ) ) {
            $routes[ $choice['label'] ] = $choice['to'];
        }
    }
    return $routes;
}

/**
 * Recipients of the message: the first dropdown whose chosen option has its own address wins,
 * otherwise the address set in the settings (or the site admin email).
 */
function amw_form_recipient( $opts, $values ) {
    $to = '' !== trim( $opts['to_email'] ) ? $opts['to_email'] : get_option( 'admin_email' );

    foreach ( $opts['fields'] as $field ) {
        if ( ! amw_form_is_choice_type( $field['type'] ) || empty( $values[ $field['id'] ] ) ) {
            continue;
        }
        $routes = amw_form_field_routes( $field );
        $chosen = (string) $values[ $field['id'] ];
        if ( isset( $routes[ $chosen ] ) && '' !== $routes[ $chosen ] ) {
            $to = $routes[ $chosen ];
            break;
        }
    }

    /**
     * Filters the recipients of the notification email.
     *
     * @param string $to     Comma separated addresses.
     * @param array  $values Sanitised values keyed by field id.
     * @param array  $opts   Plugin options.
     */
    return (string) apply_filters( 'amw_form_recipient', $to, $values, $opts );
}

/**
 * Lines about where the visitor came from. The browser sends them (see form.js) and nothing is
 * stored: they only go into the email. Everything is validated here, because it is visitor input.
 *
 * @param array $post Unslashed POST data.
 * @return string[]
 */
function amw_form_origin_lines( $post ) {
    $raw = ( isset( $post['amw_o'] ) && is_array( $post['amw_o'] ) ) ? $post['amw_o'] : [];
    $cut = function ( $text, $max ) {
        return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
    };

    $lines = [];

    $campaign = [];
    foreach ( [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ] as $key ) {
        $value = $cut( sanitize_text_field( amw_form_str( $raw, $key ) ), 100 );
        if ( '' !== $value ) {
            $campaign[] = $value;
        }
    }
    if ( $campaign ) {
        $lines[] = __( 'Campaign:', 'amw-form' ) . ' ' . implode( ' / ', $campaign );
    }

    // Entry page: only an address of this site.
    $landing = esc_url_raw( $cut( trim( amw_form_str( $raw, 'landing' ) ), 300 ), [ 'http', 'https' ] );
    $site    = wp_parse_url( home_url(), PHP_URL_HOST );
    if ( '' !== $landing && wp_parse_url( $landing, PHP_URL_HOST ) === $site ) {
        $lines[] = __( 'Entry page:', 'amw-form' ) . ' ' . $landing;
    }

    // Referrer: the host name only, never the full address.
    $ref = strtolower( trim( amw_form_str( $raw, 'ref' ) ) );
    if ( preg_match( '/^[a-z0-9]([a-z0-9.\-]{0,98}[a-z0-9])?$/', $ref ) && $ref !== $site ) {
        $lines[] = __( 'Referrer:', 'amw-form' ) . ' ' . $ref;
    }

    return $lines;
}

/**
 * Simple sum challenge, stateless: the expected answer is bound to a signed, expiring token,
 * so it works on cached pages and nothing is stored in the database.
 *
 * @return array { label: string, token: string }
 */
function amw_form_math_challenge() {
    $a   = wp_rand( 2, 9 );
    $b   = wp_rand( 2, 9 );
    $ts  = time();
    return [
        /* translators: 1: first number, 2: second number */
        'label' => sprintf( __( 'What is %1$d + %2$d?', 'amw-form' ), $a, $b ),
        'token' => $ts . '.' . hash_hmac( 'sha256', $ts . '|' . ( $a + $b ), wp_salt( 'auth' ) ),
    ];
}

/**
 * Checks the posted answer. Returns '' when correct, or an error message.
 */
function amw_form_math_check( $post ) {
    $answer = trim( amw_form_str( $post, 'amw_math' ) );
    $token  = amw_form_str( $post, 'amw_math_token' );
    if ( '' === $answer || ! preg_match( '/^\d{1,3}$/', $answer ) ) {
        return __( 'Please solve the sum.', 'amw-form' );
    }
    if ( ! preg_match( '/^(\d{9,12})\.([a-f0-9]{64})$/', $token, $m ) ) {
        return __( 'The check expired. Please try again.', 'amw-form' );
    }
    $ttl = (int) apply_filters( 'amw_form_math_ttl', 12 * HOUR_IN_SECONDS );
    $age = time() - (int) $m[1];
    if ( $age < 0 || $age > $ttl ) {
        return __( 'The check expired. Please try again.', 'amw-form' );
    }
    // A solved sum works once: the token is remembered (as a hash) after a successful send.
    if ( get_transient( amw_form_math_used_key( $token ) ) ) {
        return __( 'The check expired. Please try again.', 'amw-form' );
    }
    $expected = hash_hmac( 'sha256', $m[1] . '|' . (int) $answer, wp_salt( 'auth' ) );
    return hash_equals( $expected, $m[2] ) ? '' : __( 'Wrong answer. Please try again.', 'amw-form' );
}

/**
 * Transient key that marks a sum token as already used (only a salted hash of it is stored).
 */
function amw_form_math_used_key( $token ) {
    return 'amw_form_mu_' . md5( wp_salt() . $token );
}

function amw_form_turnstile_active( $opts ) {
    return '1' === $opts['turnstile_on'] && '' !== $opts['turnstile_site_key'] && '' !== $opts['turnstile_secret'];
}

// ─────────────────────────────────────────────────────────────
// 3. SUBMISSION
// ─────────────────────────────────────────────────────────────

/**
 * AJAX endpoint (normal path).
 */
function amw_form_ajax() {
    $result = amw_form_process( wp_unslash( $_POST ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public form: protected by honeypot, timing, rate limit and optional Turnstile (a nonce would break on cached pages).
    wp_send_json( $result );
}

/**
 * admin-post endpoint (fallback when JavaScript is off). Redirects back to the page.
 */
function amw_form_post() {
    $result = amw_form_process( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

    if ( $result['ok'] ) {
        $flag = 'sent';
    } elseif ( ! empty( $result['errors'] ) ) {
        $flag = 'invalid';
    } else {
        $flag = 'error';
    }

    // Thank-you page configured by the admin (only reached after a successful send).
    if ( $result['ok'] && '' !== $result['redirect'] ) {
        wp_redirect( $result['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL set by an administrator.
        exit;
    }

    $back = wp_get_referer();
    $back = $back ? $back : home_url( '/' );
    $form = isset( $result['form'] ) ? (string) $result['form'] : '';
    $back = remove_query_arg( [ 'amw_form', 'amw_form_id' ], $back );
    $back = add_query_arg( array_filter( [ 'amw_form' => $flag, 'amw_form_id' => $form ] ), $back );

    wp_safe_redirect( $back . '#amw-form-at-' . ( '' === $form ? 'main' : $form ) );
    exit;
}

/**
 * Thank-you page URL (absolute) or an empty string.
 */
function amw_form_redirect_url( $opts ) {
    $url = isset( $opts['redirect_url'] ) ? (string) $opts['redirect_url'] : '';
    if ( '' === $url ) {
        return '';
    }
    if ( 0 === strpos( $url, '/' ) ) {
        $url = home_url( $url );
    }
    return preg_match( '#^https?://#i', $url ) ? $url : '';
}

/**
 * Validates and sends. Receives the unslashed POST data.
 * With $require_time the browser fill time must be present (the AJAX path always sends it; the
 * no-JavaScript fallback cannot).
 *
 * @return array { ok: bool, message: string, errors: array<string,string> }
 */
function amw_form_process( $post, $require_time = false ) {
    // Which form was sent: none = the main form. An unknown id is refused.
    $form = sanitize_key( amw_form_str( $post, 'amw_form_id' ) );
    if ( '' !== $form && ! isset( amw_form_forms_list()[ $form ] ) ) {
        return [ 'ok' => false, 'message' => __( 'Sorry, your message could not be sent. Please try again later.', 'amw-form' ), 'errors' => [], 'form' => '' ];
    }

    $opts   = amw_form_get_options( $form );
    $fail   = function ( $message, $errors = [] ) use ( $form ) {
        return [ 'ok' => false, 'message' => $message, 'errors' => $errors, 'form' => $form ];
    };
    $ok_msg = [ 'ok' => true, 'message' => $opts['success_message'], 'errors' => [], 'redirect' => amw_form_redirect_url( $opts ), 'form' => $form ];

    // 1. Honeypot: pretend success so bots learn nothing.
    if ( '1' === $opts['honeypot'] && ! empty( $post['amw_website'] ) ) {
        return $ok_msg;
    }

    // 2. Cheap flood guard on ALL attempts (valid or not), so bots cannot hammer the endpoint
    //    or force endless Turnstile verification requests. Generous: real visitors never hit it.
    if ( ! amw_form_allow( 'at', (int) apply_filters( 'amw_form_attempt_limit', 30 ) ) ) {
        return $fail( __( 'Too many messages in a short time. Please try again later.', 'amw-form' ) );
    }

    // 2b. Minimum fill time (measured in the browser; absent without JavaScript).
    $elapsed = ( isset( $post['amw_t'] ) && is_scalar( $post['amw_t'] ) ) ? (string) $post['amw_t'] : '';
    if ( '' === $elapsed && $require_time ) {
        return $fail( __( 'Please wait a moment and send the form again.', 'amw-form' ) );
    }
    if ( '' !== $elapsed ) {
        $min = (int) apply_filters( 'amw_form_min_time_ms', 3000 );
        if ( (int) $elapsed < $min ) {
            return $fail( __( 'Please wait a moment and send the form again.', 'amw-form' ) );
        }
    }

    // 3. Cloudflare Turnstile (optional).
    if ( amw_form_turnstile_active( $opts ) ) {
        $token = sanitize_text_field( amw_form_str( $post, 'cf-turnstile-response' ) );
        if ( '' === $token ) {
            return $fail( __( 'Please complete the anti-spam check.', 'amw-form' ) );
        }
        $resp = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'timeout' => 10,
            'body'    => [
                'secret'   => $opts['turnstile_secret'],
                'response' => $token,
                'remoteip' => amw_form_client_ip(),
            ],
        ] );
        $body = is_wp_error( $resp ) ? null : json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( empty( $body['success'] ) ) {
            return $fail( __( 'The anti-spam check failed. Please try again.', 'amw-form' ) );
        }
    }

    // 3b. Simple sum (alternative to Turnstile). On failure a fresh challenge is returned.
    if ( 'math' === $opts['captcha'] ) {
        $math_error = amw_form_math_check( $post );
        if ( '' !== $math_error ) {
            $res              = $fail( $math_error, [ 'math' => $math_error ] );
            $res['challenge'] = amw_form_math_challenge();
            return $res;
        }
    }

    // 4. Field validation.
    $input  = isset( $post['amw_f'] ) && is_array( $post['amw_f'] ) ? $post['amw_f'] : [];
    $values = [];
    $errors = [];

    foreach ( $opts['fields'] as $field ) {
        $id       = $field['id'];
        $type     = $field['type'];
        $required = '1' === $field['required'];
        $raw      = isset( $input[ $id ] ) && is_scalar( $input[ $id ] ) ? (string) $input[ $id ] : '';

        $value = 'textarea' === $type ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
        $maxlen = amw_form_max_length( $field );
        $value  = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $maxlen ) : substr( $value, 0, $maxlen );

        if ( 'checkbox' === $type ) {
            $value = '1' === $raw ? '1' : '';
        }

        if ( '' === $value ) {
            if ( $required ) {
                $errors[ $id ] = __( 'This field is required.', 'amw-form' );
            }
            $values[ $id ] = '';
            continue;
        }

        switch ( $type ) {
            case 'email':
                if ( ! is_email( $value ) || ! preg_match( '/^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/', $value ) ) {
                    $errors[ $id ] = __( 'Enter a valid email address.', 'amw-form' );
                }
                break;
            case 'tel':
                $digits = preg_replace( '/\D/', '', $value );
                $codes  = amw_form_phone_codes();
                $iso    = ( isset( $post['amw_cc'] ) && is_array( $post['amw_cc'] ) ) ? amw_form_str( $post['amw_cc'], $id ) : '';
                if ( ! preg_match( '/^[0-9 .\-]+$/', $value ) || strlen( $digits ) < 6 || strlen( $digits ) > 15 || ! isset( $codes[ $iso ] ) ) {
                    $errors[ $id ] = __( 'Enter a valid phone number.', 'amw-form' );
                } else {
                    $value = '+' . $codes[ $iso ] . ' ' . $digits;
                }
                break;
            case 'number':
                // Plain non-negative number, with an optional decimal part (no signs, exponents or spaces).
                if ( ! preg_match( '/^\d{1,15}([.,]\d{1,10})?$/', $value ) ) {
                    $errors[ $id ] = __( 'Enter a valid number.', 'amw-form' );
                }
                break;
            case 'url':
                // Accepts "example.com" too: a missing scheme is completed with https.
                $url = preg_match( '#^https?://#i', $value ) ? $value : 'https://' . $value;
                if ( false === filter_var( $url, FILTER_VALIDATE_URL ) || ! preg_match( '#^https?://[^\s/]+\.[^\s/]{2,}#i', $url ) ) {
                    $errors[ $id ] = __( 'Enter a valid web address.', 'amw-form' );
                } else {
                    $value = esc_url_raw( $url, [ 'http', 'https' ] );
                }
                break;
            case 'date':
                $parts = explode( '-', $value );
                if ( 3 !== count( $parts ) || ! ctype_digit( implode( '', $parts ) ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
                    $errors[ $id ] = __( 'Enter a valid date.', 'amw-form' );
                }
                break;
            case 'select':
            case 'radio':
                if ( ! in_array( $value, amw_form_field_choices( $field ), true ) ) {
                    $errors[ $id ] = __( 'Choose one of the options.', 'amw-form' );
                }
                break;
        }
        $values[ $id ] = $value;
    }

    // Privacy consent is always required.
    if ( '1' !== amw_form_str( $post, 'amw_consent' ) ) {
        $errors['consent'] = __( 'You must accept the privacy policy.', 'amw-form' );
    }

    if ( $errors ) {
        return $fail( __( 'Please check the highlighted fields.', 'amw-form' ), $errors );
    }

    // 5. Rate limit on messages actually sent (per hashed IP, short lived).
    if ( ! amw_form_allow( 'send', (int) apply_filters( 'amw_form_rate_limit', 5 ) ) ) {
        return $fail( __( 'Too many messages in a short time. Please try again later.', 'amw-form' ) );
    }

    // 6. Send.
    if ( ! amw_form_send_mail( $opts, $values, $post ) ) {
        return $fail( $opts['error_message'] );
    }
    amw_form_send_autoreply( $opts, $values );
    if ( 'math' === $opts['captcha'] ) {
        set_transient( amw_form_math_used_key( amw_form_str( $post, 'amw_math_token' ) ), 1, (int) apply_filters( 'amw_form_math_ttl', 12 * HOUR_IN_SECONDS ) );
    }

    return $ok_msg;
}

/**
 * Automatic reply to the visitor, sent after the notification went out. It only contains the texts
 * written in the settings (never what the visitor typed, except a cleaned first name), and it is
 * limited to one per address and hour, so the form cannot be used to mail-bomb somebody.
 */
function amw_form_send_autoreply( $opts, $values ) {
    if ( '1' !== $opts['autoreply'] ) {
        return;
    }
    $to   = '';
    $name = '';
    foreach ( $opts['fields'] as $field ) {
        $value = isset( $values[ $field['id'] ] ) ? (string) $values[ $field['id'] ] : '';
        if ( '' === $to && 'email' === $field['type'] && is_email( $value ) ) {
            $to = $value;
        }
        if ( '' === $name && amw_form_is_name_field( $field ) ) {
            // Letters, spaces, apostrophes and hyphens only: no links or symbols.
            $name = trim( (string) preg_replace( '/[^\p{L}\p{M}\s\'-]+/u', '', $value ) );
            $name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 40 ) : substr( $name, 0, 40 );
        }
    }
    if ( '' === $to ) {
        return;
    }

    $key = 'amw_form_ar_' . md5( wp_salt() . strtolower( $to ) );
    if ( get_transient( $key ) ) {
        return;
    }
    set_transient( $key, 1, max( 60, (int) apply_filters( 'amw_form_autoreply_interval', HOUR_IN_SECONDS ) ) );

    $site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    $search  = [ '{site_name}', '{name}' ];
    $replace = [ $site, $name ];
    $subject = trim( preg_replace( '/\s+/', ' ', str_replace( $search, $replace, $opts['autoreply_subject'] ) ) );
    $subject = function_exists( 'mb_substr' ) ? mb_substr( $subject, 0, 200 ) : substr( $subject, 0, 200 );
    $message = str_replace( $search, $replace, $opts['autoreply_message'] );
    $message = preg_replace( '/[ \t]+([,.!;:])/', '$1', $message ); // "Hello ," when there is no name.
    $message = preg_replace( '/[ \t]{2,}/', ' ', $message );

    $headers = [ 'Content-Type: text/plain; charset=UTF-8' ];
    $first   = trim( explode( ',', amw_form_recipient( $opts, $values ) )[0] );
    if ( is_email( $first ) ) {
        $headers[] = 'Reply-To: ' . $first; // Replies reach the person who answers the form.
    }
    wp_mail( $to, $subject, $message, $headers );
}

/**
 * Simple fixed-window counter per visitor. Returns false when the limit is reached.
 * Stores only a salted hash of the IP, in a transient that expires after 10 minutes.
 * A limit of 0 (or an unknown IP) disables the check.
 */
function amw_form_allow( $bucket, $limit ) {
    $ip = amw_form_client_ip();
    if ( $limit <= 0 || '' === $ip ) {
        return true;
    }
    $key   = 'amw_form_rl_' . $bucket . '_' . md5( wp_salt() . $ip );
    $count = (int) get_transient( $key );
    if ( $count >= $limit ) {
        return false;
    }
    set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
    return true;
}

/**
 * Client IP. Uses REMOTE_ADDR only; behind a proxy use the amw_form_client_ip filter.
 */
function amw_form_client_ip() {
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

    // Behind Cloudflare or another proxy every visitor would share the proxy IP, so the admin
    // can choose which header carries the real one. Only a valid IP is accepted from it.
    $header = amw_form_get_options()['ip_header'];
    $source = [ 'cf' => 'HTTP_CF_CONNECTING_IP', 'xff' => 'HTTP_X_FORWARDED_FOR' ];
    if ( isset( $source[ $header ] ) && ! empty( $_SERVER[ $source[ $header ] ] ) ) {
        $raw   = sanitize_text_field( wp_unslash( $_SERVER[ $source[ $header ] ] ) );
        $parts = array_map( 'trim', explode( ',', $raw ) );
        $cand  = 'xff' === $header ? $parts[0] : $raw; // First address of the chain = the visitor.
        if ( false !== filter_var( $cand, FILTER_VALIDATE_IP ) ) {
            $ip = $cand;
        }
    }

    return (string) apply_filters( 'amw_form_client_ip', $ip );
}

/**
 * Builds and sends the notification email.
 */
function amw_form_send_mail( $opts, $values, $post = [] ) {
    $to = amw_form_recipient( $opts, $values );

    $site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    $subject = str_replace( '{site_name}', $site, $opts['subject'] );

    // Optional field marked as "Use as email subject": replaces {subject}, or is appended.
    $topic = '';
    foreach ( $opts['fields'] as $field ) {
        if ( ! empty( $field['subject'] ) && '1' === $field['subject'] && ! empty( $values[ $field['id'] ] ) ) {
            $topic = (string) $values[ $field['id'] ];
            break;
        }
    }
    if ( false !== strpos( $subject, '{subject}' ) ) {
        $subject = str_replace( '{subject}', $topic, $subject );
    } elseif ( '' !== $topic ) {
        $subject .= ': ' . $topic;
    }
    $subject = trim( preg_replace( '/\s+/', ' ', $subject ) );
    $subject = function_exists( 'mb_substr' ) ? mb_substr( $subject, 0, 200 ) : substr( $subject, 0, 200 );

    $lines = [];
    foreach ( $opts['fields'] as $field ) {
        $id    = $field['id'];
        $value = isset( $values[ $id ] ) ? $values[ $id ] : '';
        if ( 'checkbox' === $field['type'] ) {
            $value = '1' === $value ? __( 'Yes', 'amw-form' ) : __( 'No', 'amw-form' );
        }
        if ( '' === $value ) {
            $value = '-';
        }
        $lines[] = 'textarea' === $field['type']
            ? $field['label'] . ":\n" . $value
            : $field['label'] . ': ' . $value;
    }

    $page   = wp_get_referer();
    $origin = '1' === $opts['include_origin'] ? amw_form_origin_lines( $post ) : [];
    $body   = implode( "\n\n", $lines )
        . "\n\n--\n"
        . __( 'Privacy policy accepted: yes', 'amw-form' ) . "\n"
        . ( '' !== $opts['form_name'] ? __( 'Form:', 'amw-form' ) . ' ' . $opts['form_name'] . "\n" : '' )
        . ( $page ? __( 'Sent from:', 'amw-form' ) . ' ' . esc_url_raw( $page ) . "\n" : '' )
        . ( $origin ? implode( "\n", $origin ) . "\n" : '' );

    // Reply-To: first valid email field (and the "name" field, if any).
    $headers = [ 'Content-Type: text/plain; charset=UTF-8' ];
    foreach ( $opts['fields'] as $field ) {
        if ( 'email' === $field['type'] && ! empty( $values[ $field['id'] ] ) && is_email( $values[ $field['id'] ] ) ) {
            $reply = $values[ $field['id'] ];
            $who   = '';
            foreach ( $opts['fields'] as $named ) {
                if ( amw_form_is_name_field( $named ) && ! empty( $values[ $named['id'] ] ) ) {
                    $who = trim( preg_replace( '/[<>",;:@\r\n]+/', ' ', $values[ $named['id'] ] ) );
                    break;
                }
            }
            $headers[] = 'Reply-To: ' . ( $who ? $who . ' <' . $reply . '>' : $reply );
            break;
        }
    }

    // Remember why a send failed (only for this mail), so the admin can see it in the panel.
    $capture = function ( $error ) {
        update_option( AMW_FORM_LAST_ERROR, [
            'time'    => time(),
            'message' => mb_substr( sanitize_text_field( $error->get_error_message() ), 0, 300 ),
        ], false );
    };
    add_action( 'wp_mail_failed', $capture );
    $sent = wp_mail( $to, $subject, $body, $headers );
    remove_action( 'wp_mail_failed', $capture );

    if ( ! $sent && false === get_option( AMW_FORM_LAST_ERROR, false ) ) {
        // wp_mail() returned false without raising an error (some mailers do that).
        update_option( AMW_FORM_LAST_ERROR, [ 'time' => time(), 'message' => '' ], false );
    }

    if ( $sent ) {
        delete_option( AMW_FORM_LAST_ERROR );
        /**
         * Fires after the message was handed to wp_mail() successfully.
         *
         * @param array $values Sanitised values keyed by field id.
         * @param array $opts   Plugin options.
         */
        do_action( 'amw_form_sent', $values, $opts );
    }
    return $sent;
}
