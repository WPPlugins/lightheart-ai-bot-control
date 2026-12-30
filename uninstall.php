<?php
/**
 * Remove this site's settings and counters.
 *
 * @package AIBotControl
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
wp_clear_scheduled_hook( 'aibc_hourly' );
wp_clear_scheduled_hook( 'aibc_refresh' );
delete_option( 'aibc_state' );
delete_option( 'aibc_since' );
delete_option( 'aibc_google' );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aibc_minutes' ) );
delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'aibc_review_invite', '', true );
