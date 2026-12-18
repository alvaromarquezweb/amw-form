<?php
/**
 * Uninstall AMW Form.
 * Deletes the plugin option (and the short-lived rate-limit transients) ONLY when
 * the "Delete all plugin settings when the plugin is deleted" checkbox is enabled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Removes the plugin data of the current site, if the user asked for it.
 */
function amw_form_uninstall_site() {
    $opts = get_option( 'amw_form_options' );

    if ( ! is_array( $opts ) || empty( $opts['delete_on_uninstall'] ) || '1' !== (string) $opts['delete_on_uninstall'] ) {
        return;
    }

    delete_option( 'amw_form_options' );

    global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_amw_form_rl_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_amw_form_rl_' ) . '%'
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery
}

if ( is_multisite() ) {
    $sites = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );
    foreach ( $sites as $site_id ) {
        switch_to_blog( $site_id );
        amw_form_uninstall_site();
        restore_current_blog();
    }
} else {
    amw_form_uninstall_site();
}
