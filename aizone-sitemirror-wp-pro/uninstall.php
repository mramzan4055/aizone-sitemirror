<?php
/**
 * Runs when the plugin is deleted under Plugins. Removes the plugin's own data
 * only where the owner asked for it (All tools, Advanced tools).
 * Products, orders, customers, pages, pictures and what is written on them stay.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function smwp_uninstall_site() {
    global $wpdb;
    wp_clear_scheduled_hook( 'smwp_export_cleanup' );
    if ( ! get_option( 'smwp_erase' ) ) {
        return;
    }
    foreach ( $GLOBALS['wpdb']->get_col( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'ais_form_entry'" ) as $id ) {
        wp_delete_post( $id, true );
    }
    // Saved exports.
    $key = get_option( 'smwp_export_key' );
    if ( is_string( $key ) && preg_match( '/^[a-f0-9]{40}$/D', $key ) ) {
        $dir = WP_CONTENT_DIR . '/sitemirror-exports-' . $key;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( is_dir( $dir ) && ! is_link( $dir ) && WP_Filesystem() ) {
            $GLOBALS['wp_filesystem']->delete( $dir, true );
        }
    }
    // Download addresses that are still open.
    $up = wp_get_upload_dir();
    foreach ( glob( $up['basedir'] . '/smwp-zip-*', GLOB_ONLYDIR ) ?: array() as $dir ) {
        if ( preg_match( '~/smwp-zip-[a-f0-9]{40}$~D', $dir ) && ! is_link( $dir ) ) {
            foreach ( array_merge( glob( $dir . '/*' ) ?: array(), array( $dir . '/.htaccess' ) ) as $file ) {
                @unlink( $file ); // phpcs:ignore
            }
            @rmdir( $dir ); // phpcs:ignore
        }
    }
    // Fonts the owner added for these designs.
    foreach ( glob( $up['basedir'] . '/smwp-fonts/*' ) ?: array() as $file ) {
        if ( preg_match( '~/[a-z0-9-]+\.(?:woff2|woff|ttf|otf)$~D', $file ) && ! is_link( $file ) ) {
            @unlink( $file ); // phpcs:ignore
        }
    }
    @rmdir( $up['basedir'] . '/smwp-fonts' ); // phpcs:ignore
    // phpcs:disable WordPress.DB.DirectDatabaseQuery
    foreach ( array( 'smwp_', 'ai_site_importer_', 'aizone_sitemirror_' ) as $ours ) {
        foreach ( array( '', '_transient_', '_transient_timeout_' ) as $kind ) {
            foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $ours ) . '%' ) ) as $name ) {
                delete_option( $name );
            }
        }
        $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE %s", $wpdb->esc_like( $ours ) . '%' ) );
    }
    // phpcs:enable
    wp_cache_flush();
}

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $smwp_site ) {
        switch_to_blog( $smwp_site );
        smwp_uninstall_site();
        restore_current_blog();
    }
} else {
    smwp_uninstall_site();
}
