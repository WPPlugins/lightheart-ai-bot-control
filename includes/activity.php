<?php
/**
 * Dashboard summaries from the existing per-minute observations.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

/** Only fixed symbol IDs may be used in the local sprite URL. */
function bot_symbol( string $bot ): string {
	return match ( $bot ) {
		'GPTBot', 'OAI-SearchBot', 'ChatGPT-User' => 'openai',
		'ClaudeBot', 'Claude-SearchBot', 'Claude-User' => 'claude',
		'PerplexityBot', 'Perplexity-User' => 'perplexity',
		'Bytespider' => 'bytedance',
		'meta-externalagent' => 'meta',
		'Googlebot' => 'google',
		'bingbot' => 'bing',
		'facebookexternalhit' => 'facebook',
		'Twitterbot' => 'x',
		'SemrushBot' => 'semrush',
		'AhrefsBot', 'Amazonbot' => 'crawler',
		'CCBot' => 'web',
		default => 'robot',
	};
}

function bot_name( string $bot ): string {
	return match ( $bot ) {
		'unknown'           => __( 'Unclassified', 'lightheart-ai-bot-control' ),
		'unidentified-ai'   => __( 'Unidentified AI bots', 'lightheart-ai-bot-control' ),
		'unidentified-bots' => __( 'Other unidentified bots', 'lightheart-ai-bot-control' ),
		default             => $bot,
	};
}

function bot_label( string $bot, string $detail = '' ) {
	$name = bot_name( $bot );
	$icon = plugins_url( 'images/bot-icons.svg', PLUGIN_FILE ) . '#' . bot_symbol( $bot );
	?>
	<span class="aibc-bot">
		<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( $icon ); ?>" width="24" height="24"></use></svg>
		<span><?php echo esc_html( $name . ( '' === $detail ? '' : ' · ' . $detail ) ); ?></span>
	</span>
	<?php
}

/** Hour zero is the current minute and the 59 minutes before it. */
function activity_summary( $rows, $minute, $selected ) {
	$hours  = array_fill( 0, 24, array( 'hits' => 0, 'limited' => 0, 'denied' => 0 ) );
	$groups = array();
	foreach ( $rows as $row ) {
		$age = $minute - (int) $row['minute'];
		if ( $age < 0 || $age >= 1440 || ! in_array( $row['area'], array( 'search', 'filters', 'pages' ), true ) ) {
			continue;
		}
		$hour = intdiv( $age, 60 );
		foreach ( array( 'hits', 'limited', 'denied' ) as $field ) {
			$hours[ $hour ][ $field ] += (int) $row[ $field ];
		}
		if ( null !== $selected && $selected !== $hour ) {
			continue;
		}
		$id = $row['bot'] . ':' . $row['area'];
		foreach ( array( 'hits', 'limited', 'denied', 'verified' ) as $field ) {
			$groups[ $id ][ $field ] = ( $groups[ $id ][ $field ] ?? 0 ) + (int) $row[ $field ];
		}
		$groups[ $id ]['peak'] = max( $groups[ $id ]['peak'] ?? 0, (int) $row['hits'] );
	}
	uasort( $groups, static fn( $a, $b ) => $b['hits'] <=> $a['hits'] );
	return array( $hours, $groups );
}

function activity_range( $minute, $hour ) {
	$end = ( $minute - 60 * $hour ) * 60;
	return wp_date( 'H:i T', $end - 59 * 60 ) . ' – ' . wp_date( 'H:i T', $end );
}

/** Use the exact scope when opening a row. A broad rule can affect other pages. */
function preview_link( $bot, $scope, $rules ) {
	$cap = $rules[ match_rule( $rules, $bot, $scope ) ]['cap'] ?? 120;
	return add_query_arg(
		array(
			'bot'   => $bot,
			'scope' => $scope,
			'mode'  => 0 === $cap ? 'block' : ( $cap < 0 ? 'allow' : 'limit' ),
			'limit' => $cap > 0 ? $cap : 120,
		),
		admin_url( 'admin.php?page=ai-bot-control' )
	) . '#aibc-preview';
}

function activity_chart( $hours, $minute, $selected ) {
	$max  = max( array_column( $hours, 'hits' ) );
	$url  = admin_url( 'admin.php?page=ai-bot-control' );
	?>
	<div class="aibc-title">
		<h2><?php esc_html_e( 'Traffic by hour', 'lightheart-ai-bot-control' ); ?></h2>
		<div class="aibc-legend">
			<span class="aibc-pass"><?php esc_html_e( 'Passed', 'lightheart-ai-bot-control' ); ?></span>
			<span class="aibc-limit"><?php esc_html_e( 'Limited', 'lightheart-ai-bot-control' ); ?></span>
			<span class="aibc-block"><?php esc_html_e( 'Blocked', 'lightheart-ai-bot-control' ); ?></span>
		</div>
	</div>
	<p><?php esc_html_e( 'Select an hour to see which crawlers were active. The last bar includes the current minute.', 'lightheart-ai-bot-control' ); ?></p>
	<div class="aibc-chart">
		<?php foreach ( array_reverse( $hours, true ) as $index => $hour ) : ?>
			<?php
			$passed = $hour['hits'] - $hour['limited'] - $hour['denied'];
			$label  = sprintf(
				/* translators: 1: hour range, 2: requests, 3: passed, 4: limited, 5: blocked. */
				__( '%1$s · %2$s requests · %3$s passed · %4$s limited · %5$s blocked', 'lightheart-ai-bot-control' ),
				activity_range( $minute, $index ), number_format_i18n( $hour['hits'] ),
				number_format_i18n( $passed ), number_format_i18n( $hour['limited'] ), number_format_i18n( $hour['denied'] )
			);
			?>
			<a href="<?php echo esc_url( add_query_arg( 'aibc_hour', $index, $url ) . '#aibc-activity' ); ?>" aria-current="<?php echo $selected === $index ? 'true' : 'false'; ?>">
				<span class="aibc-tip"><?php echo esc_html( $label ); ?></span>
				<?php foreach ( array( 'pass' => $passed, 'limit' => $hour['limited'], 'block' => $hour['denied'] ) as $kind => $number ) : ?>
					<?php if ( $number > 0 ) : ?>
						<i class="aibc-<?php echo esc_attr( $kind ); ?>" style="height:<?php echo esc_attr( round( 100 * $number / $max, 3 ) ); ?>%"></i>
					<?php endif; ?>
				<?php endforeach; ?>
			</a>
		<?php endforeach; ?>
	</div>
	<div class="aibc-axis" aria-hidden="true">
		<?php foreach ( array( 24, 18, 12, 6 ) as $offset ) : ?>
			<span><?php echo esc_html( wp_date( 'H:i', ( $minute + 1 - $offset * 60 ) * 60 ) ); ?></span>
		<?php endforeach; ?>
		<span><?php esc_html_e( 'Now', 'lightheart-ai-bot-control' ); ?></span>
	</div>
	<?php
}
