<?php
/**
 * AMW Form - admin settings page (AMW menu → AMW Form), built on AMW Core.
 *
 * @package AMW_Form
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( is_admin() ) {
    add_action( 'amw_core_register', 'amw_form_register_with_core' );
    add_action( 'admin_init', 'amw_form_register_settings' );
    add_action( 'admin_enqueue_scripts', 'amw_form_admin_scripts' );
    add_action( 'admin_init', 'amw_form_register_transfer' );
    add_action( 'admin_post_amw_form_test_mail', 'amw_form_handle_test_mail' );
    add_action( 'admin_post_amw_form_create', 'amw_form_handle_create' );
    add_action( 'admin_post_amw_form_delete', 'amw_form_handle_delete' );
    add_action( 'admin_notices', 'amw_form_test_notice' );
    add_action( 'admin_notices', 'amw_form_last_error_notice' );
    add_filter( 'plugin_action_links_' . AMW_FORM_BASENAME, 'amw_form_action_links' );
}

/**
 * Adds a "Settings" link on the plugins list row.
 */
function amw_form_action_links( $links ) {
    $url  = amw_core_get_panel_url( 'amw-form' );
    $link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'amw-form' ) . '</a>';
    array_unshift( $links, $link );
    return $links;
}

/**
 * Registers the panel with AMW Core (menu entry, dashboard card and the redirect from the old Settings URL).
 */
function amw_form_register_with_core() {
    amw_core_register_plugin(
        'amw-form',
        [
            'name'            => __( 'AMW Form', 'amw-form' ),
            'version'         => AMW_FORM_VERSION,
            'description'     => __( 'Lightweight contact form with starter presets and an optional anti-spam check.', 'amw-form' ),
            'icon'            => 'dashicons-email-alt',
            'render_callback' => 'amw_form_settings_page',
            'legacy_url'      => 'options-general.php?page=amw-form',
        ]
    );
}

/**
 * Whether the screen being rendered is the AMW Form panel. Used where no hook suffix is passed in (admin notices).
 */
function amw_form_is_panel_screen() {
    global $hook_suffix;

    return ! empty( $hook_suffix ) && amw_core_is_plugin_screen( 'amw-form', $hook_suffix );
}

function amw_form_register_settings() {
    register_setting( 'amw_form_group', AMW_FORM_OPTION, [
        'sanitize_callback' => 'amw_form_sanitize_options',
        'default'           => amw_form_defaults(),
    ] );
}

function amw_form_admin_scripts( $hook ) {
    if ( ! amw_core_is_plugin_screen( 'amw-form', $hook ) ) {
        return;
    }
    wp_enqueue_style( 'wp-color-picker' );

    $css = AMW_FORM_DIR . 'assets/css/admin-settings.css';
    wp_enqueue_style(
        'amw-form-admin',
        AMW_FORM_URL . 'assets/css/admin-settings.css',
        [ 'amw-core-admin' ],
        file_exists( $css ) ? filemtime( $css ) : AMW_FORM_VERSION
    );

    $js = AMW_FORM_DIR . 'assets/js/admin-settings.js';
    wp_enqueue_script(
        'amw-form-admin',
        AMW_FORM_URL . 'assets/js/admin-settings.js',
        [ 'amw-core-admin', 'jquery', 'wp-color-picker' ],
        file_exists( $js ) ? filemtime( $js ) : AMW_FORM_VERSION,
        true
    );

    // Field presets: the script applies them to the editor (nothing is saved until the user saves).
    $presets = [];
    foreach ( amw_form_field_presets() as $slug => $preset ) {
        $presets[ $slug ] = $preset['fields'];
    }

    wp_localize_script( 'amw-form-admin', 'amwFormAdmin', [
        'presets'       => $presets,
        'confirmPreset' => __( 'Click the same preset again to replace the current fields. You still need to save afterwards.', 'amw-form' ),
        'maxFields'     => AMW_FORM_MAX_FIELDS,
        'maxReached'    => __( 'You have reached the maximum number of fields.', 'amw-form' ),
    ] );
}

/**
 * Offer export and import of the settings through AMW Core.
 */
function amw_form_register_transfer() {
    amw_core_register_transfer(
        'amw-form',
        [
            'version'     => AMW_FORM_VERSION,
            'export'      => 'amw_form_export_data',
            'import'      => 'amw_form_import_settings',
            'export_note' => __( 'The recipient email, the recipients of dropdown options, the Turnstile keys and the IP setting are never exported or overwritten. Extra forms are not exported.', 'amw-form' ),
        ]
    );
}

/**
 * Save imported settings.
 *
 * @param array $settings Decoded settings.
 * @return bool False when there are no fields.
 */
function amw_form_import_settings( $settings ) {
    if ( empty( $settings['fields'] ) || ! is_array( $settings['fields'] ) ) {
        return false;
    }

    // Never import site-specific values or secrets: keep the ones of this site.
    foreach ( amw_form_local_only_keys() as $key ) {
        unset( $settings[ $key ] ); // Also drops "forms": extra forms are not imported or exported.
    }

    // Dropdown recipients are site specific: keep the ones this site already has for the same field and option.
    $local = [];
    foreach ( amw_form_get_options()['fields'] as $field ) {
        if ( amw_form_is_choice_type( $field['type'] ) ) {
            $local[ $field['id'] ] = amw_form_field_routes( $field );
        }
    }
    foreach ( $settings['fields'] as $i => $field ) {
        if ( ! is_array( $field ) || ! isset( $field['id'], $field['options'] ) || ! is_string( $field['id'] ) || ! is_string( $field['options'] ) || empty( $local[ $field['id'] ] ) ) {
            continue;
        }
        $lines = [];
        foreach ( preg_split( '/\r\n|\r|\n/', $field['options'] ) as $line ) {
            $choice  = amw_form_parse_choice( $line );
            $to      = $local[ $field['id'] ][ $choice['label'] ] ?? '';
            $lines[] = '' !== $to ? $choice['label'] . ' | ' . $to : $choice['label'];
        }
        $settings['fields'][ $i ]['options'] = implode( "\n", $lines );
    }
    update_option( AMW_FORM_OPTION, amw_form_sanitize_options( array_merge( amw_form_get_options(), $settings ) ) );

    return true;
}


/**
 * Sends a test email to the configured recipient (Tools tab).
 */
/**
 * Creates an extra form (copy of the main one) and opens it for editing.
 */
function amw_form_handle_create() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to do this.', 'amw-form' ) );
    }
    check_admin_referer( 'amw_form_create' );

    $name = isset( $_POST['form_name'] ) ? sanitize_text_field( wp_unslash( $_POST['form_name'] ) ) : '';
    $slug = amw_form_create_form( $name );
    $url  = amw_core_get_panel_url( 'amw-form' );

    wp_safe_redirect( '' !== $slug ? add_query_arg( 'form', $slug, $url ) : $url );
    exit;
}

/**
 * Deletes an extra form and goes back to the main one.
 */
function amw_form_handle_delete() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to do this.', 'amw-form' ) );
    }
    check_admin_referer( 'amw_form_delete' );

    $slug = isset( $_POST['form'] ) ? sanitize_key( wp_unslash( $_POST['form'] ) ) : '';
    amw_form_delete_form( $slug );

    wp_safe_redirect( amw_core_get_panel_url( 'amw-form' ) );
    exit;
}

function amw_form_handle_test_mail() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to do this.', 'amw-form' ) );
    }
    check_admin_referer( 'amw_form_test_mail' );

    $opts  = amw_form_get_options();
    $to    = '' !== trim( $opts['to_email'] ) ? $opts['to_email'] : get_option( 'admin_email' );
    $site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    $error = '';
    $catch = function ( $err ) use ( &$error ) {
        $error = $err instanceof WP_Error ? $err->get_error_message() : '';
    };
    add_action( 'wp_mail_failed', $catch );

    $sent = wp_mail(
        $to,
        /* translators: %s: site name */
        sprintf( __( 'AMW Form test email from %s', 'amw-form' ), $site ),
        __( 'This is a test email sent from the AMW Form settings. If you can read it, messages from the form will reach this address.', 'amw-form' ),
        [ 'Content-Type: text/plain; charset=UTF-8' ]
    );
    remove_action( 'wp_mail_failed', $catch );

    set_transient( 'amw_form_test_' . get_current_user_id(), [ 'ok' => (bool) $sent, 'to' => $to, 'error' => $error ], 60 );

    wp_safe_redirect( add_query_arg( 'amw_test', '1', amw_core_get_panel_url( 'amw-form' ) ) );
    exit;
}

/**
 * Result of the test email sent from the Tools tab.
 */
function amw_form_test_notice() {
    if ( ! amw_form_is_panel_screen() ) {
        return;
    }
    if ( empty( $_GET['amw_test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }
    $key    = 'amw_form_test_' . get_current_user_id();
    $result = get_transient( $key );
    delete_transient( $key );
    if ( is_array( $result ) ) {
        if ( ! empty( $result['ok'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>'
                /* translators: %s: recipient email address(es) */
                . esc_html( sprintf( __( 'Test email handed to WordPress for %s. Check the inbox (and your SMTP plugin log) to confirm it arrived.', 'amw-form' ), $result['to'] ) )
                . '</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>'
                . esc_html__( 'The test email could not be sent.', 'amw-form' )
                . ( $result['error'] ? ' ' . esc_html( $result['error'] ) : '' )
                . '</p></div>';
        }
    }
}

/**
 * Whether the site has something that takes care of sending mail: a known SMTP plugin, a plugin
 * that replaces wp_mail(), or one that hooks into the mailer. Filterable for any other setup.
 */
function amw_form_has_mailer() {
    if ( ! function_exists( 'is_plugin_active' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $known = [
        'fluent-smtp/fluent-smtp.php',
        'wp-mail-smtp/wp_mail_smtp.php',
        'wp-mail-smtp-pro/wp_mail_smtp.php',
        'post-smtp/postman-smtp.php',
        'easy-wp-smtp/easy-wp-smtp.php',
        'smtp-mailer/main.php',
    ];
    $found = false;
    foreach ( $known as $basename ) {
        if ( is_plugin_active( $basename ) ) {
            $found = true;
            break;
        }
    }

    if ( ! $found ) {
        $found = has_filter( 'pre_wp_mail' ) || has_action( 'phpmailer_init' );
    }
    if ( ! $found && function_exists( 'wp_mail' ) ) {
        // wp_mail() redefined by a plugin instead of the core one.
        $file  = ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
        $found = wp_normalize_path( (string) $file ) !== wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' );
    }

    /**
     * Filters whether a mail plugin was detected.
     *
     * @param bool $found True when the site has an SMTP plugin or similar.
     */
    return (bool) apply_filters( 'amw_form_has_mailer', $found );
}

/**
 * Shows the last failed send (cleared by the next successful one), so a broken mailer does not go unnoticed.
 */
function amw_form_last_error_notice() {
    if ( ! amw_form_is_panel_screen() ) {
        return;
    }
    $error = get_option( AMW_FORM_LAST_ERROR, false );
    if ( ! is_array( $error ) || empty( $error['time'] ) ) {
        return;
    }
    $when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $error['time'] );
    echo '<div class="notice notice-error"><p><strong>'
        /* translators: %s: date and time of the failed send */
        . esc_html( sprintf( __( 'The last message from the form could not be sent (%s).', 'amw-form' ), $when ) ) . '</strong> '
        . esc_html__( 'The visitor saw an error and the message was not delivered. Check your SMTP plugin settings and send a test email. This notice disappears after the next successful send.', 'amw-form' )
        . ( ! empty( $error['message'] ) ? ' <code>' . esc_html( $error['message'] ) . '</code>' : '' )
        . '</p></div>';
}

/**
 * Renders one row of the field editor. Also used (with index "__i__") for the JS template.
 */
function amw_form_field_row( $i, $f, $base = AMW_FORM_OPTION ) {
    $types = amw_form_field_types();
    $n     = $base . '[fields][' . $i . ']';
    ?>
    <div class="amw-field-row" data-type="<?php echo esc_attr( $f['type'] ); ?>">
        <input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $f['id'] ); ?>" class="amw-f-id">
        <div class="amw-field-row__main">
            <label>
                <span><?php esc_html_e( 'Label', 'amw-form' ); ?></span>
                <input type="text" class="amw-f-label" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $f['label'] ); ?>">
            </label>
            <label>
                <span><?php esc_html_e( 'Type', 'amw-form' ); ?></span>
                <select class="amw-f-type" name="<?php echo esc_attr( $n ); ?>[type]">
                    <?php foreach ( $types as $val => $text ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $f['type'], $val ); ?>><?php echo esc_html( $text ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e( 'Placeholder', 'amw-form' ); ?></span>
                <input type="text" class="amw-f-placeholder" name="<?php echo esc_attr( $n ); ?>[placeholder]" value="<?php echo esc_attr( $f['placeholder'] ); ?>" placeholder="<?php esc_attr_e( 'Same as label', 'amw-form' ); ?>">
            </label>
            <label class="amw-field-row__req">
                <input type="checkbox" class="amw-f-required" name="<?php echo esc_attr( $n ); ?>[required]" value="1" <?php checked( $f['required'], '1' ); ?>>
                <span><?php esc_html_e( 'Required', 'amw-form' ); ?></span>
            </label>
        </div>
        <div class="amw-field-row__options">
            <label>
                <span><?php esc_html_e( 'Options (one per line). In a dropdown, the placeholder is shown as the first, empty choice.', 'amw-form' ); ?></span>
                <textarea class="amw-f-options" rows="4" name="<?php echo esc_attr( $n ); ?>[options]" placeholder="Sales | sales@example.com&#10;Support | help@example.com&#10;Other"><?php echo esc_textarea( $f['options'] ); ?></textarea>
            </label>
            <p class="amw-field-row__hint">
                <strong><?php esc_html_e( 'Send each option to a different email:', 'amw-form' ); ?></strong>
                <?php esc_html_e( 'write the option, a bar and the address. The visitor only sees the option text. If the chosen option has no address, the message goes to the notification email.', 'amw-form' ); ?>
                <code>Sales | sales@example.com</code>
            </p>
        </div>
        <div class="amw-field-row__subject">
            <label>
                <input type="checkbox" class="amw-f-subject" name="<?php echo esc_attr( $n ); ?>[subject]" value="1" <?php checked( ! empty( $f['subject'] ) ? $f['subject'] : '0', '1' ); ?>>
                <span><?php esc_html_e( 'Use as email subject', 'amw-form' ); ?></span>
            </label>
        </div>
        <div class="amw-field-row__actions">
            <button type="button" class="button amw-f-up" aria-label="<?php esc_attr_e( 'Move up', 'amw-form' ); ?>">&uarr;</button>
            <button type="button" class="button amw-f-down" aria-label="<?php esc_attr_e( 'Move down', 'amw-form' ); ?>">&darr;</button>
            <button type="button" class="button amw-f-remove"><?php esc_html_e( 'Remove', 'amw-form' ); ?></button>
        </div>
    </div>
    <?php
}

function amw_form_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Which form is being edited: none = the main form (and the settings shared by all forms).
    $forms   = amw_form_forms_list();
    $edit    = isset( $_GET['form'] ) ? sanitize_key( wp_unslash( $_GET['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $edit    = isset( $forms[ $edit ] ) ? $edit : '';
    $opts    = amw_form_get_options( $edit );
    $presets = amw_form_field_presets();
    $styles  = amw_form_style_presets();
    $name    = AMW_FORM_OPTION;
    $fname   = '' === $edit ? $name : $name . '[forms][' . $edit . ']'; // Input name base of the per-form settings.
    $blank   = amw_form_field( '', 'text', '', false );
    $panel   = amw_core_get_panel_url( 'amw-form' );
    amw_core_page_open(
        [
            'title'          => __( 'AMW Form', 'amw-form' ),
            'version'        => AMW_FORM_VERSION,
            'right_callback' => 'amw_form_header_actions',
        ]
    );
    ?>
        <div class="amw-core-layout">
        <nav class="nav-tab-wrapper amw-core-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Settings sections', 'amw-form' ); ?>">
            <a href="#" class="nav-tab nav-tab-active" data-amw-tab="fields" id="amw-tab-fields" role="tab" aria-controls="amw-panel-fields" aria-selected="true" tabindex="0"><?php esc_html_e( 'Fields', 'amw-form' ); ?></a>
            <a href="#" class="nav-tab" data-amw-tab="email" id="amw-tab-email" role="tab" aria-controls="amw-panel-email" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Email & texts', 'amw-form' ); ?></a>
            <?php if ( '' === $edit ) : ?>
            <a href="#" class="nav-tab" data-amw-tab="style" id="amw-tab-style" role="tab" aria-controls="amw-panel-style" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Style', 'amw-form' ); ?></a>
            <?php endif; ?>
            <?php if ( '' === $edit ) : ?>
            <a href="#" class="nav-tab" data-amw-tab="antispam" id="amw-tab-antispam" role="tab" aria-controls="amw-panel-antispam" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Anti-spam', 'amw-form' ); ?></a>
            <?php endif; ?>
        </nav>

        <div class="amw-core-content">

        <form method="post" action="options.php">
            <?php settings_fields( 'amw_form_group' ); ?>
            <?php if ( '' !== $edit ) : ?>
                <input type="hidden" name="<?php echo esc_attr( $name ); ?>[edit_form]" value="<?php echo esc_attr( $edit ); ?>">
            <?php endif; ?>

            <?php // ── FIELDS ───────────────────────────────────────── ?>
            <div class="amw-core-panel amw-core-active" data-amw-panel="fields" id="amw-panel-fields" role="tabpanel" aria-labelledby="amw-tab-fields" tabindex="0">
            <?php if ( '' !== $edit ) : ?>
                <p class="amw-forms__note"><?php echo esc_html( sprintf( /* translators: %s: form name */ __( 'Editing form: %s.', 'amw-form' ), $forms[ $edit ] ) ); ?> <?php esc_html_e( 'Style, privacy, anti-spam and the other shared settings are edited in the main form.', 'amw-form' ); ?></p>
            <?php endif; ?>
            <h2><?php esc_html_e( 'Starter presets', 'amw-form' ); ?></h2>
            <p>
                <?php foreach ( $presets as $slug => $preset ) : ?>
                    <button type="button" class="button amw-field-preset" data-preset="<?php echo esc_attr( $slug ); ?>" data-fields="<?php echo esc_attr( wp_json_encode( $preset['fields'] ) ); ?>">
                        <?php echo esc_html( $preset['label'] ); ?>
                    </button>
                <?php endforeach; ?>
                <span class="description amw-preset-note" style="margin-left:8px;" data-default="<?php echo esc_attr__( 'Replaces the field list below. Remember to save.', 'amw-form' ); ?>"><?php esc_html_e( 'Replaces the field list below. Remember to save.', 'amw-form' ); ?></span>
            </p>

            <h2><?php esc_html_e( 'Form fields', 'amw-form' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'The privacy consent checkbox is always added, and so is the hidden anti-spam honeypot field unless you turn it off in Anti-spam. A row without a label is ignored when saving.', 'amw-form' ); ?>
            </p>

            <div id="amw-fields-list">
                <?php foreach ( $opts['fields'] as $i => $field ) : ?>
                    <?php amw_form_field_row( $i, $field, $fname ); ?>
                <?php endforeach; ?>
            </div>
            <p><button type="button" class="button button-secondary" id="amw-field-add">+ <?php esc_html_e( 'Add field', 'amw-form' ); ?></button></p>

            <template id="amw-field-template">
                <?php amw_form_field_row( '__i__', $blank, $fname ); ?>
            </template>
            </div>

            <?php // ── EMAIL & TEXTS ───────────────────────────────── ?>
            <div class="amw-core-panel" data-amw-panel="email" id="amw-panel-email" role="tabpanel" aria-labelledby="amw-tab-email" tabindex="0">
            <?php if ( '' !== $edit ) : ?>
                <p class="amw-forms__note"><?php echo esc_html( sprintf( /* translators: %s: form name */ __( 'Editing form: %s.', 'amw-form' ), $forms[ $edit ] ) ); ?> <?php esc_html_e( 'Style, privacy, anti-spam and the other shared settings are edited in the main form.', 'amw-form' ); ?></p>
            <?php endif; ?>
            <h2><?php esc_html_e( 'Notification email', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_to_email"><?php esc_html_e( 'Send messages to', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="text" id="amw_to_email" name="<?php echo esc_attr( $fname ); ?>[to_email]" value="<?php echo esc_attr( $opts['to_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" style="width:360px;">
                        <p class="description"><?php esc_html_e( 'Leave empty to use the site admin email. Separate several addresses with commas. Delivery quality depends on your SMTP plugin (for example FluentSMTP with logging enabled).', 'amw-form' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_subject"><?php esc_html_e( 'Email subject', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="text" id="amw_subject" name="<?php echo esc_attr( $fname ); ?>[subject]" value="<?php echo esc_attr( $opts['subject'] ); ?>" class="regular-text" style="width:360px;">
                        <p class="description"><?php esc_html_e( 'You can use {site_name}. If a field is marked "Use as email subject", its value is added after this text (or replaces {subject}). The visitor email, if the form has one, is set as Reply-To.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <?php if ( '' === $edit ) : ?>
            <h2><?php esc_html_e( 'Message origin', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Origin', 'amw-form' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr( $name ); ?>[include_origin]" value="1" <?php checked( $opts['include_origin'], '1' ); ?>>
                            <?php esc_html_e( 'Add the campaign, the entry page and the referring site to the email', 'amw-form' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Uses the UTM parameters of the visit, the first page the visitor opened and the website they came from (only its domain). The browser keeps them until the tab is closed, with no cookies, and nothing is stored on the server: they only go into the email.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <?php endif; ?>

            <h2><?php esc_html_e( 'Auto-reply to the visitor', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Auto-reply', 'amw-form' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr( $fname ); ?>[autoreply]" value="1" <?php checked( $opts['autoreply'], '1' ); ?>>
                            <?php esc_html_e( 'Send an automatic confirmation to the email the visitor entered', 'amw-form' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'The form needs an Email field. Replies to this email reach the notification address. The email only contains the text below, never what the visitor wrote, and each address receives at most one per hour.', 'amw-form' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_autoreply_subject"><?php esc_html_e( 'Auto-reply subject', 'amw-form' ); ?></label></th>
                    <td><input type="text" id="amw_autoreply_subject" name="<?php echo esc_attr( $fname ); ?>[autoreply_subject]" value="<?php echo esc_attr( $opts['autoreply_subject'] ); ?>" class="regular-text" style="width:100%; max-width:480px;"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_autoreply_message"><?php esc_html_e( 'Auto-reply message', 'amw-form' ); ?></label></th>
                    <td>
                        <textarea id="amw_autoreply_message" name="<?php echo esc_attr( $fname ); ?>[autoreply_message]" rows="6" class="large-text" style="max-width:480px;"><?php echo esc_textarea( $opts['autoreply_message'] ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'You can use {site_name} and {name} (the visitor name, if the form has a name field). Empty fields use the default text.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Form texts', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_button_text"><?php esc_html_e( 'Button text', 'amw-form' ); ?></label></th>
                    <td><input type="text" id="amw_button_text" name="<?php echo esc_attr( $fname ); ?>[button_text]" value="<?php echo esc_attr( $opts['button_text'] ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_success_message"><?php esc_html_e( 'Success message', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="text" id="amw_success_message" name="<?php echo esc_attr( $fname ); ?>[success_message]" value="<?php echo esc_attr( $opts['success_message'] ); ?>" class="regular-text" style="width:100%; max-width:480px;">
                        <p class="description"><?php esc_html_e( 'Shown in place of the form after a successful submission.', 'amw-form' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_redirect_url"><?php esc_html_e( 'Thank-you page', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="text" id="amw_redirect_url" name="<?php echo esc_attr( $fname ); ?>[redirect_url]" value="<?php echo esc_attr( $opts['redirect_url'] ); ?>" class="regular-text" placeholder="/thank-you/" style="width:100%; max-width:480px;">
                        <p class="description"><?php esc_html_e( 'Optional. After a successful send the visitor goes to this page (a full URL or a path of this site). Empty keeps the success message in place. Useful to measure conversions. The form also fires an amw_form_sent event and a dataLayer push. This value is not exported.', 'amw-form' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_error_message"><?php esc_html_e( 'Error message', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="text" id="amw_error_message" name="<?php echo esc_attr( $fname ); ?>[error_message]" value="<?php echo esc_attr( $opts['error_message'] ); ?>" class="regular-text" style="width:100%; max-width:480px;">
                        <p class="description"><?php esc_html_e( 'Shown when the email could not be sent.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <?php if ( '' === $edit ) : ?>
            <h2><?php esc_html_e( 'Privacy consent', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_consent_label"><?php esc_html_e( 'Checkbox text', 'amw-form' ); ?></label></th>
                    <td><input type="text" id="amw_consent_label" name="<?php echo esc_attr( $name ); ?>[consent_label]" value="<?php echo esc_attr( $opts['consent_label'] ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Link text · Page URL', 'amw-form' ); ?></th>
                    <td>
                        <input type="text" name="<?php echo esc_attr( $name ); ?>[privacy_link_text]" value="<?php echo esc_attr( $opts['privacy_link_text'] ); ?>" class="regular-text" style="width:180px;">
                        <input type="url" name="<?php echo esc_attr( $name ); ?>[privacy_url]" value="<?php echo esc_attr( $opts['privacy_url'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_privacy_policy_url() ); ?>" style="width:320px; margin-left:8px;">
                        <p class="description"><?php esc_html_e( 'Leave the URL empty to use the WordPress privacy page (Settings → Privacy), if one is set.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>
            <?php endif; ?>
            </div>

            <?php if ( '' === $edit ) : ?>
            <?php // ── STYLE ───────────────────────────────────────── ?>
            <div class="amw-core-panel" data-amw-panel="style" id="amw-panel-style" role="tabpanel" aria-labelledby="amw-tab-style" tabindex="0">
            <h2><?php esc_html_e( 'Style preset', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Preset', 'amw-form' ); ?></th>
                    <td>
                        <?php foreach ( $styles as $val => $label ) : ?>
                            <label style="display:inline-block; margin-right:16px;">
                                <input type="radio" name="<?php echo esc_attr( $name ); ?>[style_preset]" value="<?php echo esc_attr( $val ); ?>" <?php checked( $opts['style_preset'], $val ); ?>>
                                <?php echo esc_html( $label ); ?>
                            </label>
                        <?php endforeach; ?>
                        <p class="description"><?php esc_html_e( '"Inherit from theme" adds no look of its own: your theme or builder styles the fields and the button.', 'amw-form' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Labels', 'amw-form' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr( $name ); ?>[labels_visible]" value="1" <?php checked( $opts['labels_visible'], '1' ); ?>>
                            <?php esc_html_e( 'Show labels above the fields', 'amw-form' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'When unchecked, only placeholders are visible (labels stay available to screen readers).', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Overrides', 'amw-form' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Optional. Leave empty to use the preset values.', 'amw-form' ); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_color_accent"><?php esc_html_e( 'Button / accent color', 'amw-form' ); ?></label></th>
                    <td><input type="text" class="amw-color-field" id="amw_color_accent" name="<?php echo esc_attr( $name ); ?>[color_accent]" value="<?php echo esc_attr( $opts['color_accent'] ); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_color_accent_fg"><?php esc_html_e( 'Button text color', 'amw-form' ); ?></label></th>
                    <td><input type="text" class="amw-color-field" id="amw_color_accent_fg" name="<?php echo esc_attr( $name ); ?>[color_accent_fg]" value="<?php echo esc_attr( $opts['color_accent_fg'] ); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_radius"><?php esc_html_e( 'Corner radius', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="number" id="amw_radius" name="<?php echo esc_attr( $name ); ?>[radius]" value="<?php echo esc_attr( $opts['radius'] ); ?>" min="0" max="24" step="1" style="width:80px;"> px
                        <p class="description"><?php esc_html_e( 'From 0 (square corners) to 24. Empty = preset default.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Extra CSS', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_custom_css"><?php esc_html_e( 'Custom CSS for the form', 'amw-form' ); ?></label></th>
                    <td>
                        <textarea id="amw_custom_css" name="<?php echo esc_attr( $name ); ?>[custom_css]" rows="8" class="large-text code" placeholder=".amw-form__control { ... }"><?php echo esc_textarea( $opts['custom_css'] ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'Loaded only on pages with the form, after the plugin styles. Useful classes: .amw-form, .amw-form__field, .amw-form__label, .amw-form__control, .amw-form__submit, .amw-form__status, .amw-form__error.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>
            </div>

            <?php // ── ANTI-SPAM ───────────────────────────────────── ?>
            <div class="amw-core-panel" data-amw-panel="antispam" id="amw-panel-antispam" role="tabpanel" aria-labelledby="amw-tab-antispam" tabindex="0">
            <h2><?php esc_html_e( 'Built-in protection', 'amw-form' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Always active: a minimum fill time measured in the browser, and limits on attempts and messages per visitor (stored as short-lived salted hashes, never the IP itself). This is lightweight protection, not a security plugin.', 'amw-form' ); ?>
            </p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Honeypot', 'amw-form' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr( $name ); ?>[honeypot]" value="1" <?php checked( $opts['honeypot'], '1' ); ?>>
                            <?php esc_html_e( 'Add a hidden bait field that bots fill in', 'amw-form' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Humans never see it and a filled-in field is discarded silently. Turn it off if a password manager or autofill extension fills it in by mistake and blocks real messages.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Extra check (optional)', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Check type', 'amw-form' ); ?></th>
                    <td>
                        <fieldset>
                            <label style="display:block; margin-bottom:4px;">
                                <input type="radio" name="<?php echo esc_attr( $name ); ?>[captcha]" value="none" <?php checked( $opts['captcha'], 'none' ); ?>>
                                <?php esc_html_e( 'None (built-in protection only)', 'amw-form' ); ?>
                            </label>
                            <label style="display:block; margin-bottom:4px;">
                                <input type="radio" name="<?php echo esc_attr( $name ); ?>[captcha]" value="math" <?php checked( $opts['captcha'], 'math' ); ?>>
                                <?php esc_html_e( 'Simple sum (no third party, no cookies)', 'amw-form' ); ?>
                            </label>
                            <label style="display:block;">
                                <input type="radio" name="<?php echo esc_attr( $name ); ?>[captcha]" value="turnstile" <?php checked( $opts['captcha'], 'turnstile' ); ?>>
                                <?php esc_html_e( 'Cloudflare Turnstile (needs the keys below)', 'amw-form' ); ?>
                            </label>
                        </fieldset>
                        <p class="description"><?php esc_html_e( 'The sum stops basic bots and avoids sending data to Cloudflare, but a targeted bot can solve it. Turnstile is the stronger option. It stays off if a key is missing. The Cloudflare script loads only on pages with the form.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Cloudflare Turnstile keys', 'amw-form' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Create a free widget in the Cloudflare dashboard (Turnstile) and paste its keys here.', 'amw-form' ); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_turnstile_site_key"><?php esc_html_e( 'Site key', 'amw-form' ); ?></label></th>
                    <td><input type="text" id="amw_turnstile_site_key" name="<?php echo esc_attr( $name ); ?>[turnstile_site_key]" value="<?php echo esc_attr( $opts['turnstile_site_key'] ); ?>" class="regular-text" autocomplete="off"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="amw_turnstile_secret"><?php esc_html_e( 'Secret key', 'amw-form' ); ?></label></th>
                    <td>
                        <input type="password" id="amw_turnstile_secret" name="<?php echo esc_attr( $name ); ?>[turnstile_secret]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== $opts['turnstile_secret'] ? esc_attr__( 'Saved. Leave empty to keep it.', 'amw-form' ) : ''; ?>">
                        <?php if ( '' !== $opts['turnstile_secret'] ) : ?>
                            <label style="display:block; margin-top:6px;">
                                <input type="checkbox" name="<?php echo esc_attr( $name ); ?>[turnstile_secret_clear]" value="1">
                                <?php esc_html_e( 'Remove the saved secret key', 'amw-form' ); ?>
                            </label>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e( 'The secret key is never shown again after saving.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Visitor IP', 'amw-form' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="amw_ip_header"><?php esc_html_e( 'Read the IP from', 'amw-form' ); ?></label></th>
                    <td>
                        <select id="amw_ip_header" name="<?php echo esc_attr( $name ); ?>[ip_header]">
                            <option value="" <?php selected( $opts['ip_header'], '' ); ?>><?php esc_html_e( 'The server (default)', 'amw-form' ); ?></option>
                            <option value="cf" <?php selected( $opts['ip_header'], 'cf' ); ?>><?php esc_html_e( 'Cloudflare (CF-Connecting-IP)', 'amw-form' ); ?></option>
                            <option value="xff" <?php selected( $opts['ip_header'], 'xff' ); ?>><?php esc_html_e( 'Proxy or CDN (X-Forwarded-For)', 'amw-form' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Only used for the limit of messages per visitor. If the site is behind Cloudflare or a CDN and you leave the default, all visitors share one IP and the limit blocks everyone after a few messages. Choose a header only if your proxy always sets it.', 'amw-form' ); ?></p>
                    </td>
                </tr>
            </table>
            </div>

            <?php endif; ?>

            <div class="amw-core-submit">
                <?php submit_button(); ?>
                <?php $code = '' === $edit ? '[amw_form]' : '[amw_form id="' . $edit . '"]'; ?>
                <div class="amw-formbar">
                    <label for="amw-form-switch"><?php esc_html_e( 'Form', 'amw-form' ); ?></label>
                    <select id="amw-form-switch" class="amw-formbar__select">
                        <option value="<?php echo esc_url( $panel ); ?>"<?php selected( '', $edit ); ?>><?php esc_html_e( 'Main form', 'amw-form' ); ?></option>
                        <?php foreach ( $forms as $slug => $form_name ) : ?>
                            <option value="<?php echo esc_url( add_query_arg( 'form', $slug, $panel ) ); ?>"<?php selected( (string) $slug, $edit ); ?>><?php echo esc_html( $form_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <code class="amw-formbar__code"><?php echo esc_html( $code ); ?></code>
                    <button type="button" class="button-link amw-copy" data-copy="<?php echo esc_attr( $code ); ?>" data-done="<?php esc_attr_e( 'Copied', 'amw-form' ); ?>"><?php esc_html_e( 'Copy', 'amw-form' ); ?></button>
                    <?php if ( '' !== $edit ) : ?>
                        <button type="submit" form="amw-form-delete" class="button-link button-link-delete" onclick="return window.confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this form? Pages that use its shortcode will stop showing it.', 'amw-form' ) ) ); ?>);"><?php esc_html_e( 'Delete', 'amw-form' ); ?></button>
                    <?php endif; ?>
                    <button type="button" class="button amw-formbar__toggle" aria-expanded="false" title="<?php esc_attr_e( 'It starts as a copy of the main form.', 'amw-form' ); ?>">+ <?php esc_html_e( 'New form', 'amw-form' ); ?></button>
                    <span class="amw-formbar__create" hidden>
                        <input type="text" form="amw-form-create" name="form_name" required maxlength="60" aria-label="<?php esc_attr_e( 'Form name, e.g. Quote', 'amw-form' ); ?>" placeholder="<?php esc_attr_e( 'Form name, e.g. Quote', 'amw-form' ); ?>">
                        <button type="submit" form="amw-form-create" class="button button-primary"><?php esc_html_e( 'Create', 'amw-form' ); ?></button>
                    </span>
                </div>
            </div>
        </form>

        <?php // Small forms of their own, kept outside the settings form; the save bar buttons point to them with the form attribute. ?>
        <form id="amw-form-create" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="amw_form_create">
            <?php wp_nonce_field( 'amw_form_create' ); ?>
        </form>
        <?php if ( '' !== $edit ) : ?>
            <form id="amw-form-delete" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="amw_form_delete">
                <input type="hidden" name="form" value="<?php echo esc_attr( $edit ); ?>">
                <?php wp_nonce_field( 'amw_form_delete' ); ?>
            </form>
        <?php endif; ?>


        </div>
        </div>
    <?php
    amw_core_page_close();
}

/**
 * Prints the right side of the panel header: the SMTP warning (if any) and the test email button.
 */
function amw_form_header_actions() {
    $help = __( 'Sends a short email to the recipient set in "Email & texts" (or the site admin email) to check that your mail setup works, without filling in the form. Save your settings first if you changed the recipient.', 'amw-form' );
    // No SMTP plugin: a compact warning on the same line, with the full explanation as a tooltip.
    if ( ! amw_form_has_mailer() ) :
        ?>
        <span class="amw-form-mailer-warning" title="<?php echo esc_attr__( 'No SMTP plugin detected. Without one, WordPress sends mail with PHP, and messages from the form often end up in spam or never arrive. Install an SMTP plugin with a log, for example FluentSMTP.', 'amw-form' ); ?>">
            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
            <?php esc_html_e( 'No SMTP plugin detected', 'amw-form' ); ?>
        </span>
        <?php
    endif;
    ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="amw_form_test_mail">
        <?php wp_nonce_field( 'amw_form_test_mail' ); ?>
        <button type="submit" class="button" title="<?php echo esc_attr( $help ); ?>">
            <span class="dashicons dashicons-email" aria-hidden="true"></span>
            <?php esc_html_e( 'Send test email', 'amw-form' ); ?>
        </button>
    </form>
    <?php
}
