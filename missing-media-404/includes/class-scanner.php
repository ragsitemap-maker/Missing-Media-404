<?php
/** Finite, explicitly started content scans. No cron, frontend or network worker. */
namespace Missing_Media_404;
defined( 'ABSPATH' ) || exit;

final class Scanner {
	const BATCH = 5;
	private static function eligible() { return "post_type IN ('post','page') AND post_status='publish'"; }
	public static function start() {
		$extractor = new Extractor();
		if ( ! $extractor->available() ) { return new \WP_Error( 'uploads_unavailable' ); }
		return Scan_Store::atomic( static function () {
			global $wpdb;
			$old = Scan_Store::state();
			if ( is_wp_error( $old ) ) { return $old; }
			if ( 'running' === $old['status'] ) { return new \WP_Error( 'already_running' ); }
			$snapshot = $wpdb->get_row( "SELECT COUNT(*) AS total, COALESCE(MAX(ID),0) AS ceiling FROM $wpdb->posts WHERE " . self::eligible(), ARRAY_A );
			if ( ! $snapshot || $wpdb->last_error ) { throw new \RuntimeException( 'Snapshot unavailable.' ); }
			$state = array( 'job' => bin2hex( random_bytes( 16 ) ), 'status' => (int) $snapshot['total'] ? 'running' : 'complete', 'total' => (int) $snapshot['total'], 'ceiling' => (int) $snapshot['ceiling'], 'cursor' => 0,
				'scanned' => 0, 'missing_pages' => 0, 'missing_references' => 0, 'warning_pages' => 0, 'started' => time(), 'ended' => (int) $snapshot['total'] ? 0 : time() );
			Scan_Store::query( 'DELETE FROM ' . Scan_Store::table( 'results' ) );
			Scan_Store::save( $state );
			return $state;
		} );
	}
	public static function step( $job ) {
		if ( ! is_string( $job ) || ! preg_match( '/^[a-f0-9]{32}$/D', $job ) ) { return new \WP_Error( 'invalid_job' ); }
		return Scan_Store::atomic( static function () use ( $job ) {
			global $wpdb;
			$state = Scan_Store::state();
			if ( is_wp_error( $state ) ) { return $state; }
			if ( empty( $state['job'] ) || ! hash_equals( $state['job'], $job ) ) { return new \WP_Error( 'stale_job' ); }
			if ( 'running' !== $state['status'] ) { return $state; }
			$extractor = new Extractor();
			if ( ! $extractor->available() ) { return new \WP_Error( 'uploads_unavailable' ); }
			$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID,post_type,post_title,post_status,post_name,post_date,post_parent,IF(OCTET_LENGTH(post_content)<=%d,post_content,NULL) AS post_content FROM $wpdb->posts WHERE " . self::eligible() . ' AND ID>%d AND ID<=%d ORDER BY ID LIMIT %d', Extractor::TEXT_LIMIT, $state['cursor'], $state['ceiling'], self::BATCH ) );
			if ( $wpdb->last_error || ! is_array( $posts ) ) { throw new \RuntimeException( 'Contents unavailable.' ); }
			foreach ( $posts as $post ) {
				$rows = $extractor->post( $post );
				Scan_Store::rows( $post->ID, $rows );
				$missing = count( array_filter( $rows, static function ( $r ) { return 'missing' === $r['kind']; } ) );
				$state['missing_pages'] += $missing ? 1 : 0;
				$state['missing_references'] += $missing;
				$state['warning_pages'] += count( $rows ) > $missing ? 1 : 0;
				++$state['scanned']; $state['cursor'] = (int) $post->ID;
			}
			$remaining = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE " . self::eligible() . ' AND ID>%d AND ID<=%d ORDER BY ID LIMIT 1', $state['cursor'], $state['ceiling'] ) );
			if ( $wpdb->last_error ) { throw new \RuntimeException( 'Remaining contents unavailable.' ); }
			if ( null === $remaining ) { $state['status'] = 'complete'; $state['ended'] = time(); }
			Scan_Store::save( $state );
			return $state;
		} );
	}
	public static function cancel( $job ) {
		return Scan_Store::atomic( static function () use ( $job ) {
			$state = Scan_Store::state();
			if ( is_wp_error( $state ) ) { return $state; }
			if ( ! is_string( $job ) || empty( $state['job'] ) || ! hash_equals( $state['job'], $job ) ) { return new \WP_Error( 'stale_job' ); }
			if ( 'running' === $state['status'] ) { $state['status'] = 'cancelled'; $state['ended'] = time(); Scan_Store::save( $state ); }
			return $state;
		} );
	}
}
