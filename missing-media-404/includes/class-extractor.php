<?php
/** Inspect stored references only. Never render content, execute shortcodes or fetch URLs. */
namespace Missing_Media_404;
defined( 'ABSPATH' ) || exit;

final class Extractor {
	const TEXT_LIMIT = 2097152;
	const BYTE_LIMIT = 6291456;
	const REFERENCES = 1000;
	private $uploads;
	private $home;
	private $prefix;
	private $root;
	private $base;
	private $rows = array();
	private $seen = array();
	private $blocks = array();
	private $bytes = 0;
	private $nodes = 0;
	private $files = array();
	private $attachments = array();

	public function __construct() {
		$this->uploads = wp_get_upload_dir(); $this->home = home_url( '/' );
		$url = $this->uploads['baseurl'] ?? '';
		$this->prefix = Response::decode_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$this->root = @realpath( $this->uploads['basedir'] ?? '' );
	}
	public function available() {
		return empty( $this->uploads['error'] ) && self::same_origin( $this->uploads['baseurl'] ?? '', $this->home )
			&& $this->prefix && '/' !== $this->prefix && $this->root && ! @is_link( rtrim( $this->uploads['basedir'], '/\\' ) )
			&& @is_dir( $this->root ) && @is_readable( $this->root ) && ( DIRECTORY_SEPARATOR === '\\' || @is_executable( $this->root ) );
	}
	public static function same_origin( $a, $b ) {
		$a = wp_parse_url( $a ); $b = wp_parse_url( $b );
		if ( ! is_array( $a ) || ! is_array( $b ) || empty( $a['host'] ) || empty( $b['host'] ) || empty( $a['scheme'] ) || empty( $b['scheme'] ) ) { return false; }
		return in_array( strtolower( $a['scheme'] ), array( 'http', 'https' ), true ) && strtolower( $a['scheme'] ) === strtolower( $b['scheme'] )
			&& strtolower( $a['host'] ) === strtolower( $b['host'] ) && ( $a['port'] ?? ( strtolower( $a['scheme'] ) === 'https' ? 443 : 80 ) ) === ( $b['port'] ?? ( strtolower( $b['scheme'] ) === 'https' ? 443 : 80 ) );
	}
	private function warning( $detail, $location, $path = '' ) { $this->add( 'warning', $path, $location, $detail ); }
	private function add( $kind, $path, $location, $detail ) {
		$key = $kind . '|' . $path . '|' . $detail;
		if ( ! isset( $this->rows[ $key ] ) ) { $this->rows[ $key ] = array( 'kind' => $kind, 'path' => $path, 'locations' => array(), 'detail' => $detail ); }
		$this->rows[ $key ]['locations'][ $location ] = $location;
	}
	/** Resolve a URL reference relative to its stored content page, not to the request Host. */
	private function absolute( $value ) {
		$value = html_entity_decode( trim( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( '' === $value || strlen( $value ) > 4096 || preg_match( '/[\x00-\x1f<>"\'\\\\]/', $value ) || $value[0] === '#' ) { return false; }
		if ( preg_match( '~^https?://~i', $value ) ) { return $value; }
		if ( substr( $value, 0, 2 ) === '//' ) { return wp_parse_url( $this->home, PHP_URL_SCHEME ) . ':' . $value; }
		if ( preg_match( '/^[a-z][a-z0-9+.-]*:/i', $value ) ) { return false; }
		$base = wp_parse_url( $this->base );
		$ref = wp_parse_url( $value );
		if ( ! is_array( $base ) || ! is_array( $ref ) || empty( $ref['path'] ) ) { return false; }
		$path = $ref['path'];
		if ( '/' !== $path[0] ) { $path = preg_replace( '~[^/]*$~', '', $base['path'] ?? '/' ) . $path; }
		$parts = array();
		foreach ( explode( '/', $path ) as $part ) {
			if ( '.' === $part ) { continue; }
			if ( '..' === $part ) { if ( count( $parts ) > 1 ) { array_pop( $parts ); } continue; }
			$parts[] = $part;
		}
		return $base['scheme'] . '://' . $base['host'] . ( isset( $base['port'] ) ? ':' . $base['port'] : '' ) . implode( '/', $parts )
			. ( isset( $ref['query'] ) ? '?' . $ref['query'] : '' );
	}
	private function candidate( $value, $location ) {
		if ( ! is_string( $value ) ) { return; }
		$url = $this->absolute( $value );
		if ( ! $url || ! self::same_origin( $url, $this->home ) ) { return; }
		$parts = wp_parse_url( $url );
		$raw = $parts['path'] ?? '';
		if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?)$/iD', $raw ) ) { return; }
		$path = Response::decode_path( $raw );
		$prefix = rtrim( (string) $this->prefix, '/' ) . '/';
		if ( false === $path ) {
			if ( strpos( $raw, $prefix ) === 0 ) { $this->warning( 'ambiguous_path', $location, $raw ); }
			return;
		}
		if ( strpos( $path, $prefix ) !== 0 ) { return; }
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) { $this->warning( 'unsafe_url', $location, $path ); return; }
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
			if ( array_diff( array_keys( $query ), array( 'ver', 'v' ) ) ) { $this->warning( 'dynamic_query', $location, $path ); return; }
		}
		if ( ! isset( $this->seen[ $path ] ) && count( $this->seen ) >= self::REFERENCES ) { $this->warning( 'reference_limit', $location ); return; }
		$this->seen[ $path ] = true;
		if ( ! isset( $this->files[ $path ] ) ) {
			$relative = @Response::missing_image( $path, $this->uploads, $this->home );
			if ( false !== $relative ) {
				$this->files[ $path ] = true === apply_filters( 'missing_media_404_should_handle', true, $relative ) ? 'missing' : 'opted_out';
			} else {
				$relative = substr( $path, strlen( $prefix ) );
				$status = 'path_unavailable'; $cursor = $this->root;
				if ( is_multisite() && preg_match( '~^sites/[0-9]+(?:/|$)~', $relative ) ) { $this->files[ $path ] = 'other_site'; return; }
				$segments = explode( '/', $relative );
				foreach ( $segments as $index => $segment ) {
					if ( '' === $segment || preg_match( '/[\\\\:\x00-\x1f]|[. ]$/', $segment ) ) { break; }
					$cursor .= DIRECTORY_SEPARATOR . $segment;
					if ( @is_link( $cursor ) ) { break; }
					if ( $index === count( $segments ) - 1 ) { $status = @is_file( $cursor ) && @is_readable( $cursor ) ? 'exists' : 'path_unavailable'; }
					elseif ( ! @is_dir( $cursor ) || ! @is_readable( $cursor ) || ( DIRECTORY_SEPARATOR === '/' && ! @is_executable( $cursor ) ) ) { break; }
				}
				$this->files[ $path ] = $status;
			}
		}
		$status = $this->files[ $path ];
		if ( 'missing' === $status ) { $this->add( 'missing', $path, $location, 'missing_file' ); }
		elseif ( ! in_array( $status, array( 'exists', 'other_site' ), true ) ) { $this->warning( $status, $location, $path ); }
	}
	private function text( $value, $location, $depth = 0, $count_bytes = true ) {
		if ( ++$this->nodes > 20000 || $depth > 32 ) { $this->warning( 'structure_limit', $location ); return; }
		if ( is_array( $value ) ) { foreach ( $value as $item ) { $this->text( $item, $location, $depth + 1, false ); if ( $this->nodes > 20000 ) { break; } } return; }
		if ( ! is_string( $value ) || '' === $value ) { return; }
		if ( $count_bytes ) { $this->bytes += strlen( $value ); }
		if ( strlen( $value ) > self::TEXT_LIMIT || $this->bytes > self::BYTE_LIMIT ) { $this->warning( 'content_limit', $location ); return; }
		$json = json_decode( $value, true, 64 );
		if ( is_array( $json ) || ( is_string( $json ) && $json !== $value ) ) { $this->text( $json, $location, $depth + 1, false ); return; }
		if ( is_serialized( $value ) ) {
			$decoded = @unserialize( $value, array( 'allowed_classes' => false ) );
			if ( is_array( $decoded ) || is_string( $decoded ) ) { $this->text( $decoded, $location, $depth + 1, false ); return; }
		}
		$value = str_replace( '\\/', '/', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$this->candidate( $value, $location );
		preg_match_all( '~(?:src|href|srcset|data-src|data-srcset|data-lazy-src|data-original)\s*=\s*(["\'])(.*?)\1~is', $value, $attributes, PREG_SET_ORDER );
		foreach ( $attributes as $attribute ) {
			if ( stripos( $attribute[0], 'srcset' ) !== false ) {
				foreach ( explode( ',', $attribute[2] ) as $item ) { $this->candidate( preg_replace( '/\s+[0-9.]+[wx]\s*$/', '', trim( $item ) ), $location ); }
			} else { $this->candidate( $attribute[2], $location ); }
		}
		preg_match_all( '~url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)]*))\s*\)~i', $value, $css, PREG_SET_ORDER );
		foreach ( $css as $item ) { $this->candidate( $item[1] ?: ( $item[2] ?: ( $item[3] ?? '' ) ), $location ); }
		preg_match_all( '~(?:https?://|//|/)[^\s<>"\'\\\\(),{}\[\]]+\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?)(?![a-z0-9._\x7e%/-])(?:\?[^\s<>"\'\\\\(),{}\[\]]*)?(?:\#[^\s<>"\'\\\\(),{}\[\]]*)?~i', $value, $urls );
		foreach ( $urls[0] as $url ) { $this->candidate( $url, $location ); }
	}
	private function attachment( $id, $location ) {
		if ( ! is_scalar( $id ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', (string) $id ) ) { return; }
		$id = (int) $id;
		if ( ! array_key_exists( $id, $this->attachments ) ) { $this->attachments[ $id ] = wp_get_attachment_url( $id ); }
		if ( ! $this->attachments[ $id ] ) { $this->warning( 'attachment_unavailable', $location, '#' . $id ); }
		else { $this->candidate( $this->attachments[ $id ], $location ); }
	}
	private function block_content( $content, $location, $depth = 0 ) {
		if ( $depth > 16 || strlen( $content ) > self::TEXT_LIMIT ) { $this->warning( 'structure_limit', $location ); return; }
		$this->block_tree( parse_blocks( $content ), $location, $depth );
		preg_match_all( '/\[gallery\b([^\]]*)\]/i', $content, $galleries );
		foreach ( $galleries[1] as $gallery ) {
			$attrs = shortcode_parse_atts( $gallery );
			$ids = $attrs['ids'] ?? ( $attrs['include'] ?? '' );
			if ( is_string( $ids ) && '' !== $ids ) {
				$ids = explode( ',', $ids );
				if ( count( $ids ) > self::REFERENCES ) { $this->warning( 'reference_limit', $location . ':gallery' ); }
				foreach ( array_slice( $ids, 0, self::REFERENCES ) as $id ) { $this->attachment( trim( $id ), $location . ':gallery' ); }
			} else { $this->warning( 'dynamic_gallery', $location . ':gallery' ); }
		}
	}
	private function block_tree( $blocks, $location, $depth ) {
		if ( $depth > 32 ) { $this->warning( 'structure_limit', $location ); return; }
		foreach ( $blocks as $block ) {
			if ( ++$this->nodes > 20000 ) { $this->warning( 'structure_limit', $location ); return; }
			$name = $block['blockName'] ?? ''; $attrs = $block['attrs'] ?? array();
			if ( in_array( $name, array( 'core/image', 'core/cover' ), true ) && empty( $attrs['url'] ) && '' === trim( $block['innerHTML'] ?? '' ) ) { $this->attachment( $attrs['id'] ?? 0, $location . ':' . $name ); }
			if ( 'core/gallery' === $name && ! empty( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
				if ( count( $attrs['ids'] ) > self::REFERENCES ) { $this->warning( 'reference_limit', $location . ':gallery' ); }
				foreach ( array_slice( $attrs['ids'], 0, self::REFERENCES ) as $id ) { $this->attachment( $id, $location . ':gallery' ); }
			}
			if ( 'core/block' === $name && ! empty( $attrs['ref'] ) && ! isset( $this->blocks[ (int) $attrs['ref'] ] ) ) {
				global $wpdb;
				$id = (int) $attrs['ref']; $this->blocks[ $id ] = true;
				$reference = $wpdb->get_row( $wpdb->prepare( "SELECT post_type,IF(OCTET_LENGTH(post_content)<=%d,post_content,NULL) AS post_content FROM $wpdb->posts WHERE ID=%d", self::TEXT_LIMIT, $id ) );
				if ( $wpdb->last_error ) { throw new \RuntimeException( 'Block unavailable.' ); }
				if ( $reference && 'wp_block' === $reference->post_type && null === $reference->post_content ) { $this->warning( 'content_limit', 'reusable:' . $id ); }
				elseif ( $reference && 'wp_block' === $reference->post_type ) { $this->text( $reference->post_content, 'reusable:' . $id ); if ( $this->bytes <= self::BYTE_LIMIT ) { $this->block_content( $reference->post_content, 'reusable:' . $id, $depth + 1 ); } }
				else { $this->warning( 'block_unavailable', $location, '#' . $id ); }
			}
			if ( ! empty( $block['innerBlocks'] ) ) { $this->block_tree( $block['innerBlocks'], $location, $depth + 1 ); }
		}
	}
	public function post( $post ) {
		global $wpdb;
		$this->rows = array(); $this->seen = array(); $this->blocks = array(); $this->bytes = 0; $this->nodes = 0;
		$this->base = get_permalink( $post instanceof \WP_Post ? $post : new \WP_Post( $post ) ) ?: $this->home;
		if ( null === $post->post_content ) { $this->warning( 'content_limit', 'content' ); }
		else { $this->text( $post->post_content, 'content' ); $this->block_content( $post->post_content, 'content' ); }
		$thumbnail = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key='_thumbnail_id' ORDER BY meta_id LIMIT 1", $post->ID ) );
		if ( $wpdb->last_error ) { throw new \RuntimeException( 'Metadata unavailable.' ); }
		$this->attachment( $thumbnail, 'featured' );
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_key,OCTET_LENGTH(meta_value) AS bytes FROM $wpdb->postmeta WHERE post_id=%d ORDER BY meta_id LIMIT 2001", $post->ID ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $meta ) ) { throw new \RuntimeException( 'Metadata unavailable.' ); }
		if ( count( $meta ) > 2000 ) { $this->warning( 'metadata_limit', 'metadata' ); }
		$ids = array(); $budget = max( 0, self::BYTE_LIMIT - $this->bytes );
		foreach ( array_slice( $meta, 0, 2000 ) as $field ) {
			if ( (int) $field['bytes'] > self::TEXT_LIMIT || (int) $field['bytes'] > $budget ) { $this->warning( 'content_limit', 'meta:' . $field['meta_key'] ); }
			else { $ids[] = (int) $field['meta_id']; $budget -= (int) $field['bytes']; }
		}
		if ( $ids ) {
			$values = $wpdb->get_results( 'SELECT meta_key,meta_value FROM ' . $wpdb->postmeta . ' WHERE meta_id IN (' . implode( ',', $ids ) . ') ORDER BY meta_id', ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $values ) ) { throw new \RuntimeException( 'Metadata unavailable.' ); }
			foreach ( $values as $field ) { $this->text( $field['meta_value'], 'meta:' . $field['meta_key'] ); }
		}
		return array_values( $this->rows );
	}
}
