<?php
/**
 * Bounded, per-site aggregate counters.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

// Only plugin-owned tables are queried directly. Counters need atomic updates,
// and caching a snapshot would hide the latest decisions from administrators.
function install( $network_wide ) {
	global $wpdb;
	if ( $network_wide ) {
		wp_die( esc_html__( 'Activate Lightheart AI Bot Control individually on each site.', 'lightheart-ai-bot-control' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = $wpdb->prefix . 'aibc_minutes';
	dbDelta(
		"CREATE TABLE $table (
			minute bigint(20) unsigned NOT NULL,
			bot varchar(40) NOT NULL,
			area varchar(24) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			limited bigint(20) unsigned NOT NULL DEFAULT 0,
			denied bigint(20) unsigned NOT NULL DEFAULT 0,
			verified bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (minute,bot,area)
		) " . $wpdb->get_charset_collate() . ';'
	);
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
		wp_die( esc_html__( 'Could not create the traffic table. Check database permissions.', 'lightheart-ai-bot-control' ) );
	}
	update_option( 'aibc_since', time(), false );
	if ( ! wp_next_scheduled( 'aibc_hourly' ) ) {
		wp_schedule_event( time(), 'hourly', 'aibc_hourly' );
	}
	if ( ! empty( get_option( 'aibc_state', array() )['google'] ) && ! wp_next_scheduled( 'aibc_refresh' ) ) {
		wp_schedule_event( time(), 'daily', 'aibc_refresh' );
	}
}

function deactivate() {
	wp_clear_scheduled_hook( 'aibc_hourly' );
	wp_clear_scheduled_hook( 'aibc_refresh' );
	$state = get_option( 'aibc_state', array() );
	unset( $state['trial'] );
	$state['paused'] = true;
	update_option( 'aibc_state', $state, false );
}

function prune() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE minute < %d', $wpdb->prefix . 'aibc_minutes', intdiv( time(), 60 ) - 1440 ) );
}

function history( $minute ) {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM %i WHERE minute BETWEEN %d AND %d AND area IN ('pages','filters','search') ORDER BY minute DESC",
			$wpdb->prefix . 'aibc_minutes', $minute - 1440, $minute
		),
		ARRAY_A
	);
}

/** Keep the increment and read under one SQLite write lock, respecting an existing transaction. */
function sqlite_position( callable $increment ) {
	global $wpdb;
	$driver = is_callable( array( $wpdb, 'get_driver' ) ) ? $wpdb->get_driver() : null;
	if ( $driver && is_callable( array( $driver, 'inTransaction' ) ) && $driver->inTransaction() ) {
		return $increment();
	}
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return 0;
	}
	$committed = false;
	try {
		$hits = $increment();
		$committed = $hits > 0 && false !== $wpdb->query( 'COMMIT' );
		return $committed ? $hits : 0;
	} finally {
		if ( ! $committed ) {
			$wpdb->query( 'ROLLBACK' );
		}
	}
}

/** MySQL returns this connection's position via LAST_INSERT_ID(expr). */
function position( $minute, $bot, $scope ) {
	global $wpdb;
	if ( $wpdb instanceof \WP_SQLite_DB ) {
		return sqlite_position( static function () use ( $wpdb, $minute, $bot, $scope ) {
			$table = $wpdb->prefix . 'aibc_minutes';
			$area  = 'cap_' . $scope;
			$result = $wpdb->query( $wpdb->prepare(
				'INSERT INTO %i (minute,bot,area,hits) VALUES (%d,%s,%s,1) ON DUPLICATE KEY UPDATE hits=hits+1',
				$table, $minute, $bot, $area
			) );
			return false === $result ? 0 : (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT hits FROM %i WHERE minute=%d AND bot=%s AND area=%s',
				$table, $minute, $bot, $area
			) );
		} );
	}
	$result = $wpdb->query(
		$wpdb->prepare(
			'INSERT INTO %i (minute,bot,area,hits) VALUES (%d,%s,%s,LAST_INSERT_ID(1))
			ON DUPLICATE KEY UPDATE hits=LAST_INSERT_ID(hits+1)',
			$wpdb->prefix . 'aibc_minutes', $minute, $bot, 'cap_' . $scope
		)
	);
	return false === $result ? 0 : (int) $wpdb->insert_id;
}

function record( $minute, $bot, $area, $status, $verified ) {
	global $wpdb;
	$limited = (int) ( 429 === $status );
	$denied  = (int) ( 403 === $status );
	return false !== $wpdb->query(
		$wpdb->prepare(
			'INSERT INTO %i (minute,bot,area,hits,limited,denied,verified) VALUES (%d,%s,%s,1,%d,%d,%d)
			ON DUPLICATE KEY UPDATE hits=hits+1,limited=limited+%d,denied=denied+%d,verified=verified+%d',
			$wpdb->prefix . 'aibc_minutes', $minute, $bot, $area, $limited, $denied, $verified, $limited, $denied, $verified
		)
	);
}
