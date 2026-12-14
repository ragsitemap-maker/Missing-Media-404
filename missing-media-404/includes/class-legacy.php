<?php
/** Retire pre-0.4 observation jobs without mixing their data into scan results. */
namespace Missing_Media_404;
defined( 'ABSPATH' ) || exit;

final class Legacy {
	public static function each_site( $callback, $network ) {
		if ( ! is_multisite() || ! $network ) { $callback(); return; }
		$offset = 0;
		do {
			$ids = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC' ) );
			foreach ( $ids as $id ) {
				switch_to_blog( $id );
				try { $callback(); } finally { restore_current_blog(); }
			}
			$offset += 100;
		} while ( count( $ids ) === 100 );
	}

	/** Only the known private, current-site buffer can be touched. */
	public static function buffer() {
		$base = defined( 'WP_TEMP_DIR' ) ? WP_TEMP_DIR : sys_get_temp_dir();
		if ( ! is_string( $base ) || strpos( $base, '://' ) !== false ) { return false; }
		$base = @realpath( $base );
		if ( ! $base ) { return false; }
		foreach ( array( ABSPATH, WP_CONTENT_DIR, $_SERVER['DOCUMENT_ROOT'] ?? '' ) as $root ) {
			$root = $root ? @realpath( $root ) : false;
			if ( $root && ( strcasecmp( $root, $base ) === 0 || stripos( $base . DIRECTORY_SEPARATOR, rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR ) === 0 ) ) { return false; }
		}
		$dir = $base . DIRECTORY_SEPARATOR . 'missing-media-404-' . substr( hash( 'sha256', ABSPATH . '|' . DB_NAME . '|' . get_current_blog_id() ), 0, 24 );
		$stat = @stat( $dir );
		if ( @is_link( $dir ) || ! $stat || ( DIRECTORY_SEPARATOR === '/' && ( $stat['mode'] & 0077 ) )
			|| ( function_exists( 'posix_geteuid' ) && $stat['uid'] !== posix_geteuid() ) ) { return false; }
		$file = $dir . DIRECTORY_SEPARATOR . 'session';
		return ! @is_link( $file ) && @is_file( $file ) ? $file : false;
	}

	public static function retire( $remove = false ) {
		wp_clear_scheduled_hook( 'missing_media_404_cleanup' );
		wp_clear_scheduled_hook( 'missing_media_404_flush' );
		$file = self::buffer();
		if ( ! $file ) { return; }
		$handle = @fopen( $file, 'r+b' );
		if ( ! $handle ) { return; }
		try {
			if ( ! @flock( $handle, LOCK_EX ) ) { return; }
			$header = json_decode( (string) @fread( $handle, 512 ), true );
			if ( is_array( $header ) && isset( $header['session'], $header['until'] ) ) {
				$header['until'] = 0;
				$json = json_encode( $header );
				if ( is_string( $json ) && strlen( $json ) < 512 ) {
					@rewind( $handle ); @fwrite( $handle, str_pad( $json, 511 ) . "\n" );
				}
			}
		} finally { @flock( $handle, LOCK_UN ); @fclose( $handle ); }
		if ( $remove ) { @unlink( $file ); @rmdir( dirname( $file ) ); }
	}
}
