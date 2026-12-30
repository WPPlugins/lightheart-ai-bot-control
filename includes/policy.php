<?php
/**
 * Request classification and policy, independent of storage.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

const AGENTS = array(
	'GPTBot'          => 'training',
	'ClaudeBot'       => 'training',
	'CCBot'           => 'crawler',
	'Bytespider'      => 'crawler',
	'meta-externalagent' => 'crawler',
	'Amazonbot'       => 'crawler',
	'AhrefsBot'       => 'crawler',
	'SemrushBot'      => 'crawler',
	'OAI-SearchBot'   => 'search',
	'Claude-SearchBot'=> 'search',
	'PerplexityBot'   => 'search',
	'ChatGPT-User'    => 'user',
	'Claude-User'     => 'user',
	'Perplexity-User' => 'user',
	'Googlebot'       => 'index',
	'bingbot'         => 'index',
	'facebookexternalhit' => 'preview',
	'Twitterbot'      => 'preview',
);

// These are aggregate keys, never literal user-agent products.
const BOT_GROUPS = array( 'unidentified-ai', 'unidentified-bots' );

/** Leave additional search, preview, retrieval and monitoring clients outside group rules. */
const GROUP_EXCLUSIONS = array(
	'googlebot-image', 'googlebot-video', 'googlebot-news', 'googleother', 'bingpreview',
	'duckduckbot', 'applebot', 'yandexbot', 'baiduspider', 'slurp', 'petalbot',
	'linkedinbot', 'slackbot', 'slackbot-linkexpanding', 'discordbot', 'telegrambot',
	'claude-agent', 'meta-externalfetcher', 'uptimerobot',
);

/** Named products take precedence. Keep the named-only mode for Pro custom rules. */
function identify( $agent, bool $include_groups = false ) {
	if ( strlen( $agent ) > 2048 ) {
		return 'unknown';
	}
	static $names = null;
	if ( null === $names ) {
		$names = array_change_key_case( array_combine( array_keys( AGENTS ), array_keys( AGENTS ) ) );
	}
	// Complete products only. A link to a crawler's documentation is not a claim.
	preg_match_all( '~(?:^|[\s;(])([a-z0-9_.-]+)(?=$|[\s;/),])~i', $agent, $matches );
	$products = array_unique( array_map( 'strtolower', $matches[1] ) );
	$known    = array_intersect_key( $names, array_flip( $products ) );
	if ( $known ) {
		return 1 === count( $known ) ? reset( $known ) : 'unknown';
	}
	if ( ! $include_groups || array_intersect( $products, GROUP_EXCLUSIONS ) ) {
		return 'unknown';
	}
	$crawlers = preg_grep( '/(?:bot|crawler|spider)$/', $products );
	if ( 1 !== count( $crawlers ) ) {
		return 'unknown';
	}
	// Infer AI only from an explicit marker in that same product, never a URL or comment.
	$stem = preg_replace( '/[._-]?(?:bot|crawler|spider)$/', '', reset( $crawlers ) );
	return preg_match( '/(?:^|[._-])(?:ai|llm|gpt)[._-]|(?:ai|llm|gpt)$/', $stem )
		? 'unidentified-ai' : 'unidentified-bots';
}

function configurable( $bot ) {
	return in_array( $bot, BOT_GROUPS, true )
		|| ( isset( AGENTS[ $bot ] ) && in_array( AGENTS[ $bot ], array( 'crawler', 'training', 'search' ), true ) );
}

function areas() {
	return array(
		'all'     => __( 'All eligible pages', 'lightheart-ai-bot-control' ),
		'search'  => __( 'Site searches', 'lightheart-ai-bot-control' ),
		'filters' => __( 'Shop filters', 'lightheart-ai-bot-control' ),
		'pages'   => __( 'Other public pages', 'lightheart-ai-bot-control' ),
	);
}

/** Keep the small text response for generic clients and explicit plain-text preferences. */
function accepts_html( string $accept ): bool {
	$quality = array( 'text/html' => 0.0, 'text/plain' => 0.0 );
	foreach ( explode( ',', strtolower( $accept ) ) as $range ) {
		$parts = explode( ';', $range );
		$type  = trim( array_shift( $parts ) );
		if ( ! isset( $quality[ $type ] ) ) {
			continue;
		}
		$quality[ $type ] = 1.0;
		foreach ( $parts as $part ) {
			if ( preg_match( '/^\s*q\s*=\s*(.*)$/', $part, $match ) ) {
				$quality[ $type ] = (float) $match[1];
				break;
			}
		}
	}
	return $quality['text/html'] > 0 && $quality['text/html'] >= $quality['text/plain'];
}

function safe_request( $method, $keys ) {
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		return false;
	}
	foreach ( $keys as $key ) {
		if ( preg_match( '/^(?:add-to-cart|action|preview|customize_changeset_uuid|rest_route|wc[-_]|woocommerce|remove_item|undo_item|apply_coupon|order-pay|key$|_wpnonce|download_file|webhook|feed$|xmlrpc|sitemap|doing_wp_cron)/i', $key ) ) {
			return false;
		}
	}
	return true;
}

function classify( $catalogue, $search, $keys, $extras ) {
	if ( $catalogue ) {
		foreach ( $keys as $key ) {
			if ( preg_match( '/^(?:filter_|query_type_|min_price$|max_price$|rating_filter$)/', $key ) || in_array( $key, $extras, true ) ) {
				return 'filters';
			}
		}
	}
	return $search ? 'search' : 'pages';
}

function current_trial( $state, $id, $now ) {
	return empty( $state['paused'] ) && ( $state['trial']['until'] ?? 0 ) > $now
		&& ( $state['trial']['id'] ?? '' ) === $id;
}

function active_rules( $state, $now ) {
	$rules = $state['rules'] ?? array();
	if ( ( $state['trial']['until'] ?? 0 ) > $now ) {
		$rules[ $state['trial']['key'] ] = $state['trial']['rule'];
	}
	return $rules;
}

function match_rule( $rules, $bot, $area ) {
	if ( ! configurable( $bot ) ) {
		return '';
	}
	$specific = $bot . ':' . $area;
	$general  = $bot . ':all';
	return isset( $rules[ $specific ] ) ? $specific : ( isset( $rules[ $general ] ) ? $general : '' );
}

/** Replay complete minutes, combining every matching page type before applying the cap. */
function simulate( $rows, $rules, $key, $start, $end ) {
	$minutes = array();
	foreach ( $rows as $row ) {
		$m = (int) $row['minute'];
		if ( $m >= $start && $m < $end && $key === match_rule( $rules, $row['bot'], $row['area'] ) ) {
			$minutes[ $m ] = ( $minutes[ $m ] ?? 0 ) + (int) $row['hits'];
		}
	}
	$total = array_sum( $minutes );
	$cap   = $rules[ $key ]['cap'];
	$pass  = 0;
	foreach ( $minutes as $hits ) {
		$pass += $cap < 0 ? $hits : min( $hits, $cap );
	}
	return array( $total, $pass, $total - $pass );
}
