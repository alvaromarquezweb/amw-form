<?php
/**
 * Uninstall AMW Form: removes the plugin settings, the last send error and the short-lived
 * rate-limit counters and used-check marks. The form does not store messages, so there is nothing else.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Removes the plugin data of the current site.
 */
function amw_form_uninstall_site() {
    delete_option( 'amw_form_options' );
    delete_option( 'amw_form_last_error' );

    global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_amw_form_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_amw_form_' ) . '%'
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
