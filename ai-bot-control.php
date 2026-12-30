<?php
/**
 * Plugin Name: Lightheart AI Bot Control
 * Description: Monitor crawlers, preview traffic limits and control AI bot access to public pages, searches and shop filters.
 * Version: 1.2.2
 * Author: Lightheart Tech
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lightheart-ai-bot-control
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

const PLUGIN_FILE = __FILE__;

require_once __DIR__ . '/includes/policy.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/google.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\install' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\deactivate' );
add_action( 'aibc_hourly', __NAMESPACE__ . '\prune' );
add_action( 'aibc_refresh', __NAMESPACE__ . '\refresh_google' );
add_action( 'template_redirect', __NAMESPACE__ . '\inspect', 0 );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/review-invite.php';
	require_once __DIR__ . '/includes/admin.php';
}

function eligible() {
	if ( is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request()
		|| defined( 'REST_REQUEST' ) || defined( 'XMLRPC_REQUEST' ) || is_feed() || is_trackback()
		|| is_preview() || is_customize_preview() || is_robots() || is_favicon() || is_embed() || is_404()
		|| get_query_var( 'sitemap' ) || get_query_var( 'sitemap-stylesheet' )
		|| ( is_singular() && ( ! is_post_publicly_viewable( get_queried_object() ) || post_password_required() ) ) ) {
		return false;
	}
	foreach ( array( 'is_cart', 'is_checkout', 'is_account_page', 'is_wc_endpoint_url' ) as $check ) {
		if ( function_exists( $check ) && $check() ) {
			return false;
		}
	}
	return is_search() || is_home() || is_front_page() || is_singular() || is_archive();
}

function inspect() {
	// Read-only request classification. Never persist query values or raw client metadata.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public request classification only.
	$keys = array_map( 'sanitize_key', array_keys( $_GET ) );
	if ( headers_sent() || ! safe_request( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ), $keys ) || ! eligible() ) {
		return;
	}
	$state = get_option( 'aibc_state', array() );
	$bot   = identify( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), true );
	if ( 'unknown' === $bot && empty( $state['unknown'] ) ) {
		return;
	}

	$catalogue = ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() );
	$area      = classify( $catalogue, is_search(), $keys, $state['extras'] ?? array() );
	$now       = time();
	$minute    = intdiv( $now, 60 );
	$rules     = empty( $state['paused'] ) ? active_rules( $state, $now ) : array();
	$key       = match_rule( $rules, $bot, $area );
	$cap       = $rules[ $key ]['cap'] ?? -1;
	$status    = 0;
	if ( 0 === $cap ) {
		$status = 403;
	} elseif ( $cap > 0 && position( $minute, $bot, explode( ':', $key )[1] ) > $cap ) {
		$status = 429;
	}
	$verified = 'Googlebot' === $bot && ! empty( $state['google'] )
		&& google_match( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ), get_option( 'aibc_google', array() ), $now );
	if ( ! record( $minute, $bot, $area, $status, $verified ) || ! $status || headers_sent() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache integration flag.
		define( 'DONOTCACHEPAGE', true );
	}
	status_header( $status );
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	if ( 429 === $status ) {
		rate_limit_response( 60 - $now % 60 );
	} else {
		header( 'Content-Type: text/plain; charset=UTF-8' );
		esc_html_e( 'Crawler access denied.', 'lightheart-ai-bot-control' );
	}
	exit;
}

/** Free and Pro set the status and cache headers before rendering a 429. */
function rate_limit_response( int $retry, string $plain = '' ) {
	$html = accepts_html( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) ) );
	header( 'Vary: Accept', false );
	header( 'Retry-After: ' . $retry );
	header( $html ? 'Content-Type: text/html; charset=UTF-8' : 'Content-Type: text/plain; charset=UTF-8' );
	if ( 'HEAD' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		return;
	}
	if ( $html ) {
		require __DIR__ . '/includes/rate-limit.php';
	} else {
		echo esc_html( $plain ?: __( 'Too many requests. Please retry next minute.', 'lightheart-ai-bot-control' ) );
	}
}
