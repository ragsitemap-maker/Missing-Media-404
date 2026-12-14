<?php
/**
 * A terminal response for confirmed missing local upload images.
 *
 * @package Missing_Media_404
 */

namespace Missing_Media_404;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Response {
	const OPTION = 'missing_media_404_enabled';
	/** One WordPress-cached option; missing settings retain the default-on behavior. */
	public static function enabled() {
		return '0' !== get_option( self::OPTION, '1' );
	}
	public static function initialize() {
		add_option( self::OPTION, '1', '', 'yes' );
	}
	/**
	 * Runs after WordPress has queried the URL and earlier recovery handlers ran.
	 * It deliberately does not replace WordPress bootstrapping or its main query.
	 */
	public static function maybe_respond() {
		if ( headers_sent() || ! self::eligible_context() || ! self::enabled() ) {
			return;
		}

		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$path = self::decode_path( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		if ( false === $path ) {
			return;
		}

		// This API does not create upload directories.
		$uploads = wp_get_upload_dir();
		$home = home_url( '/' );
		$relative = self::missing_image( $path, $uploads, $home );
		if ( false === $relative ) {
			return;
		}

		/**
		 * Opt out for origin-preserving offload or custom media recovery.
		 *
		 * Only strict true permits the response. This is an opt-out, not a way to
		 * widen admission. The relative path is decoded and already validated.
		 *
		 * @param bool   $handle        Whether to emit the lightweight 404.
		 * @param string $relative_path Image path relative to current-blog uploads.
		 */
		if ( true !== apply_filters( 'missing_media_404_should_handle', true, $relative ) ) {
			return;
		}

		status_header( 404 );
		nocache_headers();
		// Older WordPress releases do not include no-store for anonymous requests.
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			echo "Not Found\n";
		}
		exit;
	}

	/** @return bool */
	public static function eligible_context() {
		return isset( $_SERVER['REQUEST_METHOD'] )
			&& in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true )
			&& ! is_admin()
			&& ! wp_doing_ajax()
			&& ! wp_doing_cron()
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! is_preview()
			&& is_404()
			&& 404 === http_response_code();
	}

	/**
	 * Decode an origin-form path once, without reinterpreting ambiguous input.
	 * Query strings are intentionally outside the contract (image transformers).
	 *
	 * @param mixed $uri Slashes already removed by wp_unslash at the WP boundary.
	 * @return string|false
	 */
	public static function decode_path( $uri ) {
		if ( ! is_string( $uri ) || '' === $uri || strlen( $uri ) > 4096
			|| '/' !== $uri[0] || false !== strpos( $uri, '?' )
			|| preg_match( '/%(?![0-9a-f]{2})/i', $uri )
			|| preg_match( '/%(?:2f|5c)/i', $uri ) ) {
			return false;
		}

		$path = rawurldecode( $uri );
		if ( preg_match( '/[\x00-\x1f\x7f\\\\#?%]/', $path )
			|| false !== strpos( $path, '//' ) ) {
			return false;
		}

		$segments = explode( '/', substr( $path, 1 ) );
		if ( count( $segments ) > 64 ) {
			return false;
		}
		foreach ( $segments as $segment ) {
			if ( '.' === $segment || '..' === $segment || strlen( $segment ) > 255
				|| false !== strpos( $segment, ':' ) ) {
				return false;
			}
		}
		return $path;
	}

	/**
	 * Admit only a clearly missing image below the local current-blog root.
	 * No file contents or remote endpoints are read.
	 *
	 * @param string $path    Decoded, admitted request path.
	 * @param array  $uploads One current-blog upload snapshot.
	 * @param string $home    Configured home URL, never the request Host header.
	 * @return string|false Relative image path, or no admission.
	 */
	public static function missing_image( $path, $uploads, $home ) {
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] )
			|| empty( $uploads['baseurl'] ) || ! is_string( $uploads['baseurl'] )
			|| empty( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) ) {
			return false;
		}
		$url = wp_parse_url( $uploads['baseurl'] );
		$site = wp_parse_url( $home );
		if ( ! self::same_origin( $url, $site ) || isset( $url['query'] )
			|| isset( $url['fragment'] ) || isset( $url['user'] ) || isset( $url['pass'] ) ) {
			return false;
		}
		$base_path = self::decode_path( isset( $url['path'] ) ? $url['path'] : '/' );
		// Never treat the entire URL namespace as an uploads directory.
		if ( false === $base_path || '/' === $base_path ) {
			return false;
		}
		$prefix = rtrim( $base_path, '/' ) . '/';
		if ( 0 !== strpos( $path, $prefix ) ) {
			return false;
		}
		$relative = substr( $path, strlen( $prefix ) );
		// On a network the main uploads directory contains other blogs' storage.
		// Do not treat those nested namespaces as media owned by this blog.
		if ( is_multisite() && preg_match( '#^sites/[0-9]+(?:/|$)#D', $relative ) ) {
			return false;
		}
		if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?)$/iD', $relative ) ) {
			return false;
		}

		$basedir = $uploads['basedir'];
		if ( false !== strpos( $basedir, '://' ) || false !== strpos( $basedir, "\0" )
			|| ! ( '/' === $basedir[0] || preg_match( '/^[a-z]:[\\\\\/]/i', $basedir ) )
			|| is_link( rtrim( $basedir, '/\\' ) ) ) {
			return false;
		}
		$root = realpath( $basedir );
		if ( false === $root || ! self::accessible_directory( $root ) ) {
			return false;
		}
		$parts = explode( '/', $relative );
		$cursor = $root;
		foreach ( $parts as $index => $part ) {
			// Defense in depth for callers: this method accepts no path segments
			// that can change directory identity, including Windows normalization.
			if ( '' === $part || '.' === $part || '..' === $part
				|| preg_match( '/[\\\\:\x00-\x1f]/', $part )
				|| preg_match( '/[. ]$/', $part ) ) {
				return false;
			}
		}
		foreach ( $parts as $index => $part ) {
			$cursor .= DIRECTORY_SEPARATOR . $part;
			if ( is_link( $cursor ) ) {
				return false;
			}
			if ( ! file_exists( $cursor ) ) {
				// Every existing ancestor was traversable and not a symlink.
				return $relative;
			}
			if ( count( $parts ) - 1 === $index || ! self::accessible_directory( $cursor ) ) {
				return false;
			}
		}
		return false;
	}

	/** @return bool */
	private static function accessible_directory( $path ) {
		return is_dir( $path ) && is_readable( $path )
			&& ( '\\' === DIRECTORY_SEPARATOR || is_executable( $path ) );
	}

	/** @return bool */
	private static function same_origin( $left, $right ) {
		if ( ! is_array( $left ) || ! is_array( $right ) ) {
			return false;
		}
		foreach ( array( $left, $right ) as $url ) {
			if ( empty( $url['host'] ) || empty( $url['scheme'] )
				|| ! in_array( strtolower( $url['scheme'] ), array( 'http', 'https' ), true ) ) {
				return false;
			}
		}
		$scheme = strtolower( $left['scheme'] );
		$port = 'https' === $scheme ? 443 : 80;
		return $scheme === strtolower( $right['scheme'] )
			&& strtolower( $left['host'] ) === strtolower( $right['host'] )
			&& ( isset( $left['port'] ) ? $left['port'] : $port ) === ( isset( $right['port'] ) ? $right['port'] : $port );
	}
}
