<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

require_once __DIR__ . '/includes/class-autoloader.php';

$cleanup = (bool) get_option( 'cache_party_cleanup', false );

if ( is_multisite() ) {
    $sites = get_sites( [ 'fields' => 'ids' ] );
    foreach ( $sites as $site_id ) {
        switch_to_blog( (int) $site_id );
        cache_party_uninstall_site( $cleanup );
        restore_current_blog();
    }
} else {
    cache_party_uninstall_site( $cleanup );
}

function cache_party_uninstall_site( $delete_webp ) {
    global $wpdb;

    if ( $delete_webp ) {
        \CacheParty\Images\WebP_Converter::delete_all_webp_files();
    }

    $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_cache_party_webp'" );

    delete_option( 'cache_party_modules' );
    delete_option( 'cache_party_images' );
    delete_option( 'cache_party_assets' );
    delete_option( 'cache_party_cloudflare' );
    delete_option( 'cache_party_cleanup' );
    delete_option( 'cache_party_migrated_webp_meta' );
    delete_option( 'cache_party_installed_version' );
    delete_transient( 'cache_party_cf_zone_id' );

    // Retired in 1.5.0 (Railway service removed). Still cleaned here in
    // case the 1.5.0 upgrade step never ran on this site.
    delete_option( 'cache_party_api_key' );
    delete_option( 'cache_party_warmer' );
    delete_option( 'cache_party_last_warm' );
    delete_option( 'cache_party_critical_dimensions' );

    // Clean per-page meta.
    $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_cache_party_page'" );
}
