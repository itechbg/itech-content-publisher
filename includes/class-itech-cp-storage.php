<?php
/** Durable bounded activity, quotas and advisory locks for plugin writers. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Storage {
	const VERSION = 1;
	public static function table( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'itech_cp_' . $suffix;
	}
	public static function install() {
		if ( self::VERSION === (int) get_option( 'itech_cp_storage_version' ) ) { return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$rate = self::table( 'rate' );
		$activity = self::table( 'audit' );
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$rate} (
user_id bigint unsigned NOT NULL,
bucket bigint unsigned NOT NULL,
hits int unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (user_id,bucket),
KEY bucket (bucket)
) {$charset};" );
		dbDelta( "CREATE TABLE {$activity} (
id bigint unsigned NOT NULL AUTO_INCREMENT,
created bigint unsigned NOT NULL,
user_id bigint unsigned NOT NULL,
tool varchar(64) NOT NULL,
result varchar(24) NOT NULL,
post_id bigint unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY created (created),
KEY user_id (user_id)
) {$charset};" );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned tables; no user-controlled identifiers.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $rate ) ) ) === $rate && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $activity ) ) ) === $activity ) {
			update_option( 'itech_cp_storage_version', self::VERSION, false );
		}
		// phpcs:enable
		if ( ! wp_next_scheduled( 'itech_cp_cleanup' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'itech_cp_cleanup' ); }
	}
	public static function quota( $user, $limit ) {
		self::install();
		if ( self::VERSION !== (int) get_option( 'itech_cp_storage_version' ) ) { return null; }
		global $wpdb;
		$table = self::table( 'rate' );
		$bucket = (int) floor( time() / 60 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic SQL for a plugin-owned table.
		if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (user_id,bucket,hits) VALUES (%d,%d,0)", $user, $bucket ) ) ) { return null; }
		$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits=hits+1 WHERE user_id=%d AND bucket=%d AND hits < %d", $user, $bucket, $limit ) );
		// phpcs:enable
		return false === $result ? null : 1 === $result;
	}
	public static function lock( $callback ) {
		global $wpdb;
		// One lock per site prevents competing managed draft changes and duplicate slug writes.
		$key = 'icp:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix ), 0, 40 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $key ) ) ) {
			return ITech_CP_Studio::error( __( 'A managed write is busy; retry after reading the draft again.', 'itech-content-publisher' ), 409 );
		}
		try { return call_user_func( $callback ); } finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
		// phpcs:enable
	}
	public static function audit( $event ) {
		self::install();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Logging only fixed metadata, never input or credentials.
		return false !== $wpdb->insert( self::table( 'audit' ), array( 'created' => time(), 'user_id' => absint( $event['user'] ?? 0 ), 'tool' => substr( sanitize_key( $event['tool'] ?? '' ), 0, 64 ), 'result' => substr( sanitize_key( $event['status'] ?? '' ), 0, 24 ), 'post_id' => absint( $event['post'] ?? 0 ) ), array( '%d', '%d', '%s', '%s', '%d' ) );
	}
	public static function events( $agent = 0, $limit = 200 ) {
		global $wpdb;
		$table = self::table( 'audit' );
		$limit = min( 1000, max( 1, (int) $limit ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read only bounded plugin log.
		$rows = $agent ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT %d", $agent, $limit ), ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		// phpcs:enable
		return array_map( static function ( $row ) { return array( 'time' => gmdate( 'c', (int) $row['created'] ), 'user' => (int) $row['user_id'], 'tool' => $row['tool'], 'status' => $row['result'], 'post' => (int) $row['post_id'] ); }, (array) $rows );
	}
	public static function cleanup() {
		global $wpdb;
		$rate = self::table( 'rate' );
		$audit = self::table( 'audit' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded retention for plugin-owned tables.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$rate} WHERE bucket < %d", (int) floor( time() / 60 ) - 5 ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$audit} WHERE created < %d", time() - 30 * DAY_IN_SECONDS ) );
		// phpcs:enable
	}
	public static function deactivate() { wp_clear_scheduled_hook( 'itech_cp_cleanup' ); delete_option( 'itech_cp_storage_version' ); }
}
