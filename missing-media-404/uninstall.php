<?php
/** Remove only this plugin's current and retired per-site data. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
require_once __DIR__ . '/includes/class-legacy.php';
\Missing_Media_404\Legacy::each_site( static function () {
    global $wpdb;
    \Missing_Media_404\Legacy::retire( true );
    foreach ( array( 'scan_ignored', 'scan_results', 'scan_state', 'logs_sources', 'logs_state', 'logs' ) as $suffix ) {
        $wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'missing_media_404_' . $suffix );
    }
    foreach ( array( 'missing_media_404_enabled', 'missing_media_404_scan_schema', 'missing_media_404_schema', 'missing_media_404_settings' ) as $option ) { delete_option( $option ); }
}, true );
