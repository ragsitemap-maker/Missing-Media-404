<?php
/** Per-site scan state and results. Loaded for administration/lifecycle only. */
namespace Missing_Media_404;
defined( 'ABSPATH' ) || exit;

final class Scan_Store {
	const VERSION = 'missing_media_404_scan_schema';
	const SCHEMA = '2';
	public static function table( $kind ) {
		global $wpdb;
		return $wpdb->prefix . ( 'ignored' === $kind ? 'missing_media_404_scan_ignored' : ( 'state' === $kind ? 'missing_media_404_scan_state' : 'missing_media_404_scan_results' ) );
	}
	public static function ready() { return self::SCHEMA === get_option( self::VERSION ); }
	public static function install() {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$state = self::table( 'state' ); $results = self::table( 'results' ); $collate = $wpdb->get_charset_collate();
			dbDelta( "CREATE TABLE $state (
				id tinyint unsigned NOT NULL,
				data longtext NOT NULL,
				PRIMARY KEY  (id)
			) ENGINE=InnoDB $collate;" );
			dbDelta( "CREATE TABLE $results (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				path_hash char(64) NOT NULL,
				kind varchar(12) NOT NULL,
				path text NOT NULL,
				locations longtext NOT NULL,
				detail varchar(64) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY page_path (post_id, path_hash, kind),
				KEY kind (kind)
			) ENGINE=InnoDB $collate;" );
			$ignored = self::table( 'ignored' );
			dbDelta( "CREATE TABLE $ignored (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				path_hash char(64) NOT NULL,
				kind varchar(12) NOT NULL,
				path text NOT NULL,
				locations longtext NOT NULL,
				detail varchar(64) NOT NULL,
				post_title text NOT NULL,
				ignored_at bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY page_path (post_id, path_hash, kind),
				KEY kind (kind)
			) ENGINE=InnoDB $collate;" );
			foreach ( array( $state, $results, $ignored ) as $table ) {
				$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
				if ( ! $engine || ( 'innodb' !== strtolower( $engine ) && false === $wpdb->query( "ALTER TABLE $table ENGINE=InnoDB" ) ) ) { return false; }
			}
			if ( false === $wpdb->query( "SELECT data FROM $state LIMIT 0" ) || false === $wpdb->query( "SELECT post_id,path_hash,kind,path,locations,detail FROM $results LIMIT 0" ) || false === $wpdb->query( "SELECT post_id,path_hash,kind,path,locations,detail,post_title,ignored_at FROM $ignored LIMIT 0" ) ) { return false; }
			update_option( self::VERSION, self::SCHEMA, false );
			Legacy::retire();
			return self::ready();
		} catch ( \Throwable $error ) { return false; }
		finally { $wpdb->suppress_errors( $previous ); }
	}

	/** Serialize jobs without waiting; SQL failures roll back both progress and rows. */
	public static function atomic( $callback ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true ); $locked = false;
		$key = 'mm404_scan_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
		try {
			$locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) );
			if ( ! $locked ) { return new \WP_Error( 'busy' ); }
			self::query( 'START TRANSACTION' );
			$result = $callback();
			if ( is_wp_error( $result ) ) { return $result; }
			self::query( 'COMMIT' );
			return $result;
		} catch ( \Throwable $error ) { return new \WP_Error( 'database' ); }
		finally {
			if ( $locked ) {
				$wpdb->query( 'ROLLBACK' );
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
			}
			$wpdb->suppress_errors( $previous );
		}
	}
	public static function query( $sql ) {
		global $wpdb;
		$result = $wpdb->query( $sql );
		if ( false === $result ) { throw new \RuntimeException( 'Scan database operation failed.' ); }
		return $result;
	}
	public static function state() {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$json = $wpdb->get_var( 'SELECT data FROM ' . self::table( 'state' ) . ' WHERE id = 1' );
			if ( $wpdb->last_error ) { return new \WP_Error( 'database' ); }
			if ( null === $json ) { return array( 'status' => 'idle' ); }
			$data = json_decode( $json, true );
			return is_array( $data ) && isset( $data['status'], $data['job'], $data['cursor'], $data['ceiling'] ) ? $data : new \WP_Error( 'database' );
		} finally { $wpdb->suppress_errors( $previous ); }
	}
	public static function save( $state ) {
		global $wpdb;
		$json = wp_json_encode( $state );
		if ( false === $json ) { throw new \RuntimeException( 'Invalid scan state.' ); }
		$table = self::table( 'state' );
		self::query( $wpdb->prepare( "INSERT INTO $table (id,data) VALUES (1,%s) ON DUPLICATE KEY UPDATE data=VALUES(data)", $json ) );
	}
	public static function rows( $post_id, $rows ) {
		global $wpdb;
		$table = self::table( 'results' );
		foreach ( array_chunk( $rows, 50 ) as $chunk ) {
			$placeholders = array(); $values = array();
			foreach ( $chunk as $row ) {
				$placeholders[] = '(%d,%s,%s,%s,%s,%s)';
				$values = array_merge( $values, array( $post_id, hash( 'sha256', $row['path'] . '|' . $row['detail'] ), $row['kind'], $row['path'], wp_json_encode( array_values( array_unique( $row['locations'] ) ) ), $row['detail'] ) );
			}
			self::query( $wpdb->prepare( "INSERT INTO $table (post_id,path_hash,kind,path,locations,detail) VALUES " . implode( ',', $placeholders ) . ' ON DUPLICATE KEY UPDATE locations=VALUES(locations)', $values ) );
		}
	}
	public static function clear() {
		return self::atomic( static function () {
			self::query( 'DELETE FROM ' . self::table( 'results' ) );
			self::query( 'DELETE FROM ' . self::table( 'state' ) );
			return true;
		} );
	}
	/** Durable decisions are separate from replaceable scan results. No frontend caller. */
	public static function change_ignored( $ids, $scope, $restore = false, $job = '' ) {
		if ( ! is_array( $ids ) || ! $ids || ! in_array( $scope, array( 'pages', 'items' ), true ) || count( $ids ) > ( 'pages' === $scope ? 25 : 1000 ) ) { return new \WP_Error( 'invalid_selection' ); }
		foreach ( $ids as $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) || (float) $id > PHP_INT_MAX ) { return new \WP_Error( 'invalid_selection' ); }
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $restore && ( ! is_string( $job ) || ! preg_match( '/^[a-f0-9]{32}$/D', $job ) ) ) { return new \WP_Error( 'stale_job' ); }
		return self::atomic( static function () use ( $ids, $scope, $restore, $job ) {
			global $wpdb;
			if ( ! $restore ) {
				$state = self::state();
				if ( is_wp_error( $state ) ) { return $state; }
				if ( empty( $state['job'] ) || ! hash_equals( $state['job'], $job ) ) { return new \WP_Error( 'stale_job' ); }
			}
			$table = self::table( $restore ? 'ignored' : 'results' ); $ignored = self::table( 'ignored' );
			$field = 'pages' === $scope ? 'post_id' : 'id';
			$filter = $wpdb->prepare( "r.$field IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
			$count = $wpdb->get_var( "SELECT COUNT(DISTINCT r.$field) FROM $table r WHERE $filter" );
			if ( $wpdb->last_error ) { throw new \RuntimeException( 'Selection unavailable.' ); }
			if ( (int) $count !== count( $ids ) ) { return new \WP_Error( 'stale_selection' ); }
			if ( $restore ) { return self::query( "DELETE r FROM $table r WHERE $filter" ); }
			return self::query( $wpdb->prepare( "INSERT INTO $ignored (post_id,path_hash,kind,path,locations,detail,post_title,ignored_at)
				SELECT r.post_id,r.path_hash,r.kind,r.path,r.locations,r.detail,COALESCE(p.post_title,''),%d
				FROM $table r LEFT JOIN $wpdb->posts p ON p.ID=r.post_id WHERE $filter AND " . self::not_ignored(), time() ) );
		} );
	}
	private static function not_ignored() {
		return 'NOT EXISTS (SELECT 1 FROM ' . self::table( 'ignored' ) . ' i WHERE i.post_id=r.post_id AND i.path_hash=r.path_hash AND i.kind=r.kind)';
	}
	public static function report( $kind = 'missing', $page = 1, $search = '', $image = '', $ignored = false ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$kind = $ignored && 'all' === $kind ? 'all' : ( 'warning' === $kind ? 'warning' : 'missing' );
			$table = self::table( $ignored ? 'ignored' : 'results' );
			$filter = 'all' === $kind ? '1=1' : $wpdb->prepare( 'r.kind=%s', $kind );
			if ( ! $ignored ) { $filter .= ' AND ' . self::not_ignored(); }
			if ( preg_match( '/^[a-f0-9]{64}$/D', $image ) ) { $filter .= $wpdb->prepare( ' AND r.path_hash=%s', $image ); }
			if ( '' !== $search ) { $like = '%' . $wpdb->esc_like( $search ) . '%'; $title = $ignored ? 'COALESCE(p.post_title,r.post_title)' : 'p.post_title'; $filter .= $wpdb->prepare( " AND ($title LIKE %s OR r.path LIKE %s)", $like, $like ); }
			$total = $wpdb->get_var( "SELECT COUNT(DISTINCT r.post_id) FROM $table r LEFT JOIN $wpdb->posts p ON p.ID=r.post_id WHERE $filter" );
			if ( $wpdb->last_error ) { return false; }
			$pages = max( 1, (int) ceil( (int) $total / 25 ) ); $page = min( max( 1, (int) $page ), $pages );
			$title = $ignored ? 'COALESCE(p.post_title,MAX(r.post_title))' : 'p.post_title';
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.post_id,$title AS post_title,p.post_status,COUNT(*) AS items FROM $table r LEFT JOIN $wpdb->posts p ON p.ID=r.post_id WHERE $filter GROUP BY r.post_id,p.post_title,p.post_status ORDER BY r.post_id ASC LIMIT 25 OFFSET %d", ( $page - 1 ) * 25 ), ARRAY_A );
			if ( $wpdb->last_error ) { return false; }
			$references = array();
			if ( $rows ) {
				$ids = array_column( $rows, 'post_id' );
				$selection = $wpdb->prepare( 'r.post_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
				$items = $wpdb->get_results( "SELECT r.post_id,r.path,r.detail FROM $table r LEFT JOIN $wpdb->posts p ON p.ID=r.post_id WHERE $filter AND $selection ORDER BY r.post_id,r.kind,r.path,r.id", ARRAY_A );
				if ( $wpdb->last_error ) { return false; }
				foreach ( $items as $item ) { $references[ $item['post_id'] ][] = $item; }
			}
			foreach ( $rows as &$row ) { $row['references'] = $references[ $row['post_id'] ] ?? array(); }
			unset( $row );
			return array( 'rows' => $rows, 'total' => (int) $total, 'page' => $page, 'pages' => $pages );
		} finally { $wpdb->suppress_errors( $previous ); }
	}
	public static function details( $post_id, $ignored = false ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$fields = $ignored ? ',post_title,ignored_at' : '';
			$filter = $ignored ? '' : ' AND ' . self::not_ignored();
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,kind,path,locations,detail' . $fields . ' FROM ' . self::table( $ignored ? 'ignored' : 'results' ) . " r WHERE post_id=%d$filter ORDER BY kind,path", $post_id ), ARRAY_A );
			return $wpdb->last_error ? false : $rows;
		} finally { $wpdb->suppress_errors( $previous ); }
	}
	public static function deactivate( $network = false ) {
		Legacy::each_site( static function () {
			if ( self::ready() ) {
				self::atomic( static function () {
					$state = self::state();
					if ( ! is_wp_error( $state ) && 'running' === $state['status'] ) { $state['status'] = 'cancelled'; $state['ended'] = time(); self::save( $state ); }
					return true;
				} );
			}
			Legacy::retire();
		}, $network );
	}
}
