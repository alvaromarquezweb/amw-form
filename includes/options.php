<?php
/**
 * AMW Form - options, sanitisation and shared data helpers.
 *
 * @package AMW_Form
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const AMW_FORM_OPTION     = 'amw_form_options';
const AMW_FORM_MAX_FIELDS = 30;

/**
 * Returns $arr[$key] only when it is a string (inputs can arrive as arrays when tampered with).
 */
function amw_form_str( $arr, $key ) {
    return ( is_array( $arr ) && isset( $arr[ $key ] ) && is_string( $arr[ $key ] ) ) ? $arr[ $key ] : '';
}

/**
 * Available field types (key => label).
 */
function amw_form_field_types() {
    return [
        'text'     => __( 'Text', 'amw-form' ),
        'email'    => __( 'Email', 'amw-form' ),
        'tel'      => __( 'Phone', 'amw-form' ),
        'number'   => __( 'Number', 'amw-form' ),
        'date'     => __( 'Date', 'amw-form' ),
        'select'   => __( 'Dropdown', 'amw-form' ),
        'textarea' => __( 'Textarea', 'amw-form' ),
        'checkbox' => __( 'Checkbox', 'amw-form' ),
    ];
}

/**
 * Style presets (slug => label). The CSS for each lives in assets/css/form.css.
 */
function amw_form_style_presets() {
    return [
        'inherit' => __( 'Inherit from theme', 'amw-form' ),
        'minimal' => __( 'Minimal', 'amw-form' ),
        'dark'    => __( 'Dark', 'amw-form' ),
        'retro'   => __( 'Retro Space', 'amw-form' ),
    ];
}

/**
 * Builds one field definition.
 */
function amw_form_field( $id, $type, $label, $required = false, $placeholder = '', $options = '' ) {
    return [
        'id'          => $id,
        'type'        => $type,
        'label'       => $label,
        'placeholder' => $placeholder,
        'required'    => $required ? '1' : '0',
        'options'     => $options,
        'subject'     => '0',
    ];
}

/**
 * Starter field presets: slug => [ label, fields ].
 * Applied client-side from the Fields tab (nothing is saved until the user saves).
 */
function amw_form_field_presets() {
    return [
        'basic' => [
            'label'  => __( 'Basic contact', 'amw-form' ),
            'fields' => [
                amw_form_field( 'name', 'text', __( 'Name', 'amw-form' ), true ),
                amw_form_field( 'email', 'email', __( 'Email', 'amw-form' ), true ),
                amw_form_field( 'message', 'textarea', __( 'Message', 'amw-form' ), true ),
            ],
        ],
        'full' => [
            'label'  => __( 'Full contact', 'amw-form' ),
            'fields' => [
                amw_form_field( 'name', 'text', __( 'Name', 'amw-form' ), true ),
                amw_form_field( 'email', 'email', __( 'Email', 'amw-form' ), true ),
                amw_form_field( 'phone', 'tel', __( 'Phone', 'amw-form' ), false, __( 'Phone (optional)', 'amw-form' ) ),
                amw_form_field(
                    'service',
                    'select',
                    __( 'Service', 'amw-form' ),
                    true,
                    __( 'Choose a service', 'amw-form' ),
                    implode( "\n", [
                        __( 'General enquiry', 'amw-form' ),
                        __( 'Quote request', 'amw-form' ),
                        __( 'Support', 'amw-form' ),
                        __( 'Other / Not sure yet', 'amw-form' ),
                    ] )
                ),
                amw_form_field( 'message', 'textarea', __( 'Message', 'amw-form' ), true ),
            ],
        ],
        'quote' => [
            'label'  => __( 'Quote request', 'amw-form' ),
            'fields' => [
                amw_form_field( 'name', 'text', __( 'Name', 'amw-form' ), true ),
                amw_form_field( 'email', 'email', __( 'Email', 'amw-form' ), true ),
                amw_form_field( 'phone', 'tel', __( 'Phone', 'amw-form' ), false, __( 'Phone (optional)', 'amw-form' ) ),
                amw_form_field(
                    'project',
                    'select',
                    __( 'Project type', 'amw-form' ),
                    true,
                    __( 'Project type', 'amw-form' ),
                    implode( "\n", [
                        __( 'Website', 'amw-form' ),
                        __( 'Online shop', 'amw-form' ),
                        __( 'Branding / logo', 'amw-form' ),
                        __( 'Other', 'amw-form' ),
                    ] )
                ),
                amw_form_field( 'deadline', 'text', __( 'Desired deadline', 'amw-form' ), false, __( 'Desired deadline (optional)', 'amw-form' ) ),
                amw_form_field( 'message', 'textarea', __( 'Project details', 'amw-form' ), true ),
            ],
        ],
        'review' => [
            'label'  => __( 'Review', 'amw-form' ),
            'fields' => [
                amw_form_field( 'name', 'text', __( 'Name', 'amw-form' ), true ),
                amw_form_field( 'email', 'email', __( 'Email', 'amw-form' ), false, __( 'Email (optional)', 'amw-form' ) ),
                amw_form_field(
                    'rating',
                    'select',
                    __( 'Rating', 'amw-form' ),
                    true,
                    __( 'Choose a rating', 'amw-form' ),
                    implode( "\n", [
                        __( '5 - Excellent', 'amw-form' ),
                        __( '4 - Very good', 'amw-form' ),
                        __( '3 - Good', 'amw-form' ),
                        __( '2 - Fair', 'amw-form' ),
                        __( '1 - Poor', 'amw-form' ),
                    ] )
                ),
                amw_form_field( 'review', 'textarea', __( 'Your review', 'amw-form' ), true ),
                amw_form_field( 'publish', 'checkbox', __( 'I agree that my review may be published', 'amw-form' ), true ),
            ],
        ],
    ];
}

/**
 * Keys that are NOT exported/imported (site specific or secret).
 */
function amw_form_local_only_keys() {
    return [ 'to_email', 'redirect_url', 'turnstile_site_key', 'turnstile_secret', 'delete_on_uninstall' ];
}

/**
 * Text options that fall back to their default when left empty.
 */
function amw_form_fallback_keys() {
    return [ 'subject', 'button_text', 'success_message', 'error_message', 'consent_label', 'privacy_link_text' ];
}

function amw_form_defaults() {
    $presets = amw_form_field_presets();

    return [
        'fields'              => $presets['full']['fields'],
        // Email.
        'to_email'            => '', // empty = site admin email
        'subject'             => __( 'New message from {site_name}', 'amw-form' ),
        'button_text'         => __( 'Send message', 'amw-form' ),
        'success_message'     => __( 'Thank you! Your message has been sent.', 'amw-form' ),
        'error_message'       => __( 'Sorry, your message could not be sent. Please try again later.', 'amw-form' ),
        'redirect_url'        => '', // empty = show the success message in place
        // Privacy consent (always shown and required).
        'consent_label'       => __( 'I have read and accept the', 'amw-form' ),
        'privacy_link_text'   => __( 'privacy policy', 'amw-form' ),
        'privacy_url'         => '', // empty = WordPress privacy page, if set
        // Look.
        'labels_visible'      => '0', // 0 = labels are screen-reader only, placeholders show
        'style_preset'        => 'minimal',
        'color_accent'        => '', // empty = preset default
        'color_accent_fg'     => '',
        'radius'              => '',
        'custom_css'          => '',
        // Anti-spam.
        'captcha'             => 'none', // none | math | turnstile
        'turnstile_on'        => '0',
        'turnstile_site_key'  => '',
        'turnstile_secret'    => '',
        // Uninstall.
        'delete_on_uninstall' => '0',
    ];
}

/**
 * Returns the saved options merged over the defaults.
 */
function amw_form_get_options() {
    $defaults = amw_form_defaults();
    $saved    = get_option( AMW_FORM_OPTION, [] );
    $opts     = wp_parse_args( is_array( $saved ) ? $saved : [], $defaults );

    foreach ( amw_form_fallback_keys() as $key ) {
        if ( '' === trim( (string) $opts[ $key ] ) ) {
            $opts[ $key ] = $defaults[ $key ];
        }
    }
    if ( empty( $opts['fields'] ) || ! is_array( $opts['fields'] ) ) {
        $opts['fields'] = $defaults['fields'];
    }
    return $opts;
}

/**
 * Sanitises the field list posted from the settings page (or imported).
 */
function amw_form_sanitize_fields( $raw ) {
    $types = array_keys( amw_form_field_types() );
    $out   = [];
    $used  = [];

    if ( ! is_array( $raw ) ) {
        return $out;
    }

    $has_subject = false;
    foreach ( $raw as $row ) {
        if ( ! is_array( $row ) || count( $out ) >= AMW_FORM_MAX_FIELDS ) {
            continue;
        }
        $label = sanitize_text_field( amw_form_str( $row, 'label' ) );
        if ( '' === $label ) {
            continue; // A field without label is a blank row: drop it.
        }

        $type = in_array( amw_form_str( $row, 'type' ), $types, true ) ? $row['type'] : 'text';

        // Stable id: keep the posted one, or build it from the label.
        $id = sanitize_key( amw_form_str( $row, 'id' ) );
        if ( '' === $id ) {
            $id = sanitize_key( sanitize_title( $label ) );
        }
        if ( '' === $id ) {
            $id = 'field';
        }
        $base = $id;
        $n    = 2;
        while ( isset( $used[ $id ] ) ) {
            $id = $base . '-' . $n++;
        }
        $used[ $id ] = true;

        $options = '';
        if ( 'select' === $type ) {
            $lines = preg_split( '/\r\n|\r|\n/', amw_form_str( $row, 'options' ) );
            $lines = array_filter( array_map( 'sanitize_text_field', $lines ), 'strlen' );
            $options = implode( "\n", $lines );
        }

        $out[] = [
            'id'          => $id,
            'type'        => $type,
            'label'       => $label,
            'placeholder' => sanitize_text_field( amw_form_str( $row, 'placeholder' ) ),
            'required'    => '1' === amw_form_str( $row, 'required' ) ? '1' : '0',
            'options'     => $options,
            'subject'     => ( '1' === amw_form_str( $row, 'subject' ) && in_array( $type, [ 'text', 'select' ], true ) && ! $has_subject ) ? '1' : '0',
        ];
        if ( '1' === $out[ count( $out ) - 1 ]['subject'] ) {
            $has_subject = true; // Only one field can feed the email subject.
        }
    }
    return $out;
}

/**
 * Sanitise callback for register_setting().
 * Receives already-unslashed data (options.php and the import handler unslash it).
 */
function amw_form_sanitize_options( $input ) {
    $defaults = amw_form_defaults();
    $input    = is_array( $input ) ? $input : [];
    $clean    = [];

    $clean['fields'] = amw_form_sanitize_fields( isset( $input['fields'] ) ? $input['fields'] : [] );
    if ( empty( $clean['fields'] ) ) {
        $clean['fields'] = $defaults['fields'];
    }

    // Email.
    $to = sanitize_text_field( amw_form_str( $input, 'to_email' ) );
    // Allow several recipients separated by commas; keep only valid addresses.
    $addresses = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $to ) ) ), 'is_email' );
    $clean['to_email'] = implode( ', ', $addresses );

    foreach ( [ 'subject', 'button_text', 'success_message', 'error_message', 'consent_label', 'privacy_link_text' ] as $key ) {
        $clean[ $key ] = sanitize_text_field( amw_form_str( $input, $key ) );
    }
    $clean['privacy_url'] = esc_url_raw( trim( amw_form_str( $input, 'privacy_url' ) ) );

    // Thank-you page: an http(s) URL or a path of this site ("/thanks/"). Protocol-relative URLs are refused.
    $redirect = trim( amw_form_str( $input, 'redirect_url' ) );
    if ( '' !== $redirect && ! preg_match( '#^//#', $redirect ) ) {
        $redirect = esc_url_raw( $redirect, [ 'http', 'https' ] );
    } else {
        $redirect = '';
    }
    $clean['redirect_url'] = $redirect;

    // Look.
    $clean['labels_visible'] = ! empty( $input['labels_visible'] ) ? '1' : '0';
    $style                   = amw_form_str( $input, 'style_preset' );
    $clean['style_preset']   = isset( amw_form_style_presets()[ $style ] ) ? $style : $defaults['style_preset'];
    foreach ( [ 'color_accent', 'color_accent_fg' ] as $key ) {
        $hex           = sanitize_hex_color( trim( amw_form_str( $input, $key ) ) );
        $clean[ $key ] = $hex ? $hex : '';
    }
    $radius = trim( amw_form_str( $input, 'radius' ) );
    if ( '' !== $radius ) {
        $clean['radius'] = (string) max( 0, min( 24, (int) $radius ) );
    } else {
        $clean['radius'] = '';
    }
    $clean['custom_css'] = wp_strip_all_tags( amw_form_str( $input, 'custom_css' ) );

    // Anti-spam.
    // Extra check: none (default), simple sum, or Turnstile. Older settings only had "turnstile_on".
    $mode = amw_form_str( $input, 'captcha' );
    if ( ! in_array( $mode, [ 'none', 'math', 'turnstile' ], true ) ) {
        $mode = ! empty( $input['turnstile_on'] ) ? 'turnstile' : 'none';
    }
    $clean['captcha']            = $mode;
    $clean['turnstile_on']       = 'turnstile' === $mode ? '1' : '0';
    $clean['turnstile_site_key'] = sanitize_text_field( amw_form_str( $input, 'turnstile_site_key' ) );

    // The secret key is never printed back in the settings page: an empty field keeps the saved
    // value, and the "remove" checkbox clears it.
    $posted_secret = trim( amw_form_str( $input, 'turnstile_secret' ) );
    $saved         = get_option( AMW_FORM_OPTION, [] );
    $saved_secret  = ( is_array( $saved ) && isset( $saved['turnstile_secret'] ) && is_string( $saved['turnstile_secret'] ) ) ? $saved['turnstile_secret'] : '';
    if ( ! empty( $input['turnstile_secret_clear'] ) ) {
        $clean['turnstile_secret'] = '';
    } elseif ( '' !== $posted_secret ) {
        $clean['turnstile_secret'] = sanitize_text_field( $posted_secret );
    } else {
        $clean['turnstile_secret'] = $saved_secret;
    }
    // Turnstile needs both keys; otherwise keep it off so the form never gets stuck.
    if ( '' === $clean['turnstile_site_key'] || '' === $clean['turnstile_secret'] ) {
        $clean['turnstile_on'] = '0';
        if ( 'turnstile' === $clean['captcha'] ) {
            $clean['captcha'] = 'none';
        }
    }

    // Uninstall.
    $clean['delete_on_uninstall'] = ! empty( $input['delete_on_uninstall'] ) ? '1' : '0';

    return $clean;
}

/**
 * Settings that can be exported/imported (everything but site-specific values and secrets).
 */
function amw_form_export_data() {
    $opts = amw_form_get_options();
    foreach ( amw_form_local_only_keys() as $key ) {
        unset( $opts[ $key ] );
    }
    return $opts;
}

/**
 * Phone prefixes: ISO code => dial code. Spain first, then the most common ones.
 */
function amw_form_phone_codes() {
    return [
        'ES' => '34', 'PT' => '351', 'FR' => '33', 'IT' => '39', 'DE' => '49', 'GB' => '44', 'IE' => '353',
        'NL' => '31', 'BE' => '32', 'CH' => '41', 'AT' => '43', 'AD' => '376', 'GI' => '350', 'MA' => '212',
        'US' => '1', 'CA' => '1', 'MX' => '52', 'AR' => '54', 'CL' => '56', 'CO' => '57', 'PE' => '51',
        'VE' => '58', 'EC' => '593', 'UY' => '598', 'BR' => '55', 'DO' => '1', 'CU' => '53', 'RO' => '40',
        'PL' => '48', 'SE' => '46', 'NO' => '47', 'DK' => '45', 'FI' => '358', 'GR' => '30', 'UA' => '380',
        'RU' => '7', 'TR' => '90', 'CN' => '86', 'IN' => '91', 'AU' => '61',
    ];
}

/**
 * Maximum length of a field value (characters typed). Filterable.
 */
function amw_form_max_length( $field ) {
    switch ( $field['type'] ) {
        case 'textarea':
            $max = 5000;
            break;
        case 'email':
            $max = 100;
            break;
        case 'tel':
            $max = 15;
            break;
        case 'number':
            $max = 15;
            break;
        default:
            $max = ( 'name' === $field['id'] ) ? 60 : 100;
    }
    return (int) apply_filters( 'amw_form_max_length', $max, $field );
}
