<?php
/**
 * Plugin Name: AMW Form
 * Plugin URI:  https://alvaromarquezweb.com
 * Description: Lightweight, configurable contact form with several forms, starter presets, optional auto-reply, JSON import/export and optional anti-spam check (simple sum or Cloudflare Turnstile). Configurable from the AMW menu → AMW Form.
 * Version:     1.0.1
 * Update URI:  https://github.com/alvaromarquezweb/amw-form
 * Author:      Álvaro Márquez Díaz
 * Author URI:  https://alvaromarquezweb.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: amw-form
 * Domain Path: /languages
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Requires Plugins: amw-core
 */

// Stop on direct access before anything runs (WordPress functions are not loaded yet).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Single source of truth: read the version from the plugin header above, so the
// constant can never drift from it. To release, bump ONLY the header line.
define( 'AMW_FORM_VERSION', get_file_data( __FILE__, [ 'Version' => 'Version' ] )['Version'] ?: '0.0.0' );
define( 'AMW_FORM_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMW_FORM_URL', plugin_dir_url( __FILE__ ) );
define( 'AMW_FORM_BASENAME', plugin_basename( __FILE__ ) );


// ─────────────────────────────────────────────────────────────
// 0. TEXT DOMAIN
// ─────────────────────────────────────────────────────────────

add_action( 'init', 'amw_form_load_textdomain' );

function amw_form_load_textdomain() {
    load_plugin_textdomain(
        'amw-form',
        false,
        dirname( AMW_FORM_BASENAME ) . '/languages'
    );
}

// ─────────────────────────────────────────────────────────────
// 1. AMW CORE GUARD
// The plugin needs AMW Core. "Requires Plugins" blocks activation on WordPress 6.5+;
// this guard covers older versions and a Core removed by FTP.
// ─────────────────────────────────────────────────────────────

register_activation_hook( __FILE__, 'amw_form_activate' );
add_action( 'plugins_loaded', 'amw_form_boot' );

function amw_form_has_core() {
    return function_exists( 'amw_core_is_active' ) && amw_core_is_active( '1.0.0' );
}

function amw_form_missing_core_message() {
    return __( 'AMW Form needs AMW Core 1.0.0 or later, installed and active.', 'amw-form' );
}

function amw_form_activate() {
    if ( ! amw_form_has_core() ) {
        wp_die( esc_html( amw_form_missing_core_message() ), '', [ 'back_link' => true ] );
    }
}

function amw_form_boot() {
    if ( ! amw_form_has_core() ) {
        add_action( 'admin_notices', 'amw_form_missing_core_notice' );
        return;
    }

    // ── Modules ─────────────────────────────────────────────────────
    require_once AMW_FORM_DIR . 'includes/options.php';
    require_once AMW_FORM_DIR . 'includes/form.php';
    require_once AMW_FORM_DIR . 'includes/settings-page.php';
}

function amw_form_missing_core_notice() {
    if ( current_user_can( 'activate_plugins' ) ) {
        echo '<div class="notice notice-error"><p>' . esc_html( amw_form_missing_core_message() ) . '</p></div>';
    }
}
