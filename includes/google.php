<?php
/**
 * Optional Google crawler address verification.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

function in_range( $address, $cidr ) {
	$pair = explode( '/', $cidr );
	if ( 2 !== count( $pair ) || ! ctype_digit( $pair[1] ) || ! filter_var( $pair[0], FILTER_VALIDATE_IP ) || ! filter_var( $address, FILTER_VALIDATE_IP ) ) {
		return false;
	}
	$ip     = inet_pton( $address );
	$base   = inet_pton( $pair[0] );
	$bits   = (int) $pair[1];
	$length = strlen( $base );
	if ( $length !== strlen( $ip ) || $bits < 1 || $bits > $length * 8 ) {
		return false;
	}
	$bytes = intdiv( $bits, 8 );
	$shift = 8 - $bits % 8;
	return substr( $ip, 0, $bytes ) === substr( $base, 0, $bytes )
		&& ( 8 === $shift || ( ord( $ip[ $bytes ] ) >> $shift ) === ( ord( $base[ $bytes ] ) >> $shift ) );
}

function refresh_google() {
	if ( empty( get_option( 'aibc_state', array() )['google'] ) ) {
		return;
	}
	$response = wp_safe_remote_get(
		'https://developers.google.com/static/crawling/ipranges/common-crawlers.json',
		array( 'timeout' => 10, 'limit_response_size' => 524288, 'redirection' => 0 )
	);
	if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $data['prefixes'] ) || ! is_array( $data['prefixes'] ) || count( $data['prefixes'] ) > 5000 ) {
		return;
	}
	$ranges = array();
	foreach ( $data['prefixes'] as $entry ) {
		$range = $entry['ipv4Prefix'] ?? $entry['ipv6Prefix'] ?? '';
		if ( ! is_string( $range ) || ! in_range( explode( '/', $range )[0], $range ) ) {
			return;
		}
		$ranges[] = $range;
	}
	update_option( 'aibc_google', array( 'time' => time(), 'ranges' => $ranges ), false );
}

function google_match( $ip, $data, $now ) {
	if ( ( $data['time'] ?? 0 ) <= $now - 2 * DAY_IN_SECONDS ) {
		return false;
	}
	foreach ( $data['ranges'] ?? array() as $range ) {
		if ( in_range( $ip, $range ) ) {
			return true;
		}
	}
	return false;
}
