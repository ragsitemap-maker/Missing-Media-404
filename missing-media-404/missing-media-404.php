<?php
/**
 * Plugin Name: Missing Media 404
 * Description: Return a lightweight 404 for confirmed missing local upload images without rendering a full theme error page.
 * Version: 0.5.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Site Development Team
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: false
 * Text Domain: missing-media-404
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/includes/class-response.php';
// Scanner/storage code is never loaded by ordinary frontend requests.
function missing_media_404_load_tools() {
    foreach ( array( 'legacy', 'scan-store', 'extractor', 'scanner', 'admin' ) as $module ) {
        require_once __DIR__ . '/includes/class-' . $module . '.php';
    }
}
register_activation_hook( __FILE__, static function ( $network = false ) {
    missing_media_404_load_tools();
    Missing_Media_404\Legacy::each_site( static function () {
        Missing_Media_404\Response::initialize();
        Missing_Media_404\Scan_Store::install();
    }, $network );
} );
register_deactivation_hook( __FILE__, static function ( $network = false ) {
    missing_media_404_load_tools();
    Missing_Media_404\Scan_Store::deactivate( $network );
} );
add_action( 'init', static function () {
    load_plugin_textdomain( 'missing-media-404', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

if ( is_admin() ) {
    missing_media_404_load_tools();
    Missing_Media_404\Admin::register( __FILE__ );
}

// Let redirects and media recovery handlers finish before choosing a 404 response.
add_action( 'template_redirect', array( 'Missing_Media_404\\Response', 'maybe_respond' ), PHP_INT_MAX );
