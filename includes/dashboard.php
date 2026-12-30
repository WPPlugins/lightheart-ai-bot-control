<?php
/**
 * AI Bot Control admin page.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

function dashboard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$now    = time();
	$minute = intdiv( $now, 60 );
	$state  = get_option( 'aibc_state', array() );
	$paused = ! empty( $state['paused'] );
	$trial  = ( $state['trial']['until'] ?? 0 ) > $now ? $state['trial'] : null;
	$rules  = active_rules( $state, $now );
	$start  = max( $minute - 1440, intdiv( (int) get_option( 'aibc_since', $now ), 60 ) + 1 );
	$rows   = history( $minute );
	global $wpdb;
	$storage_error = ! empty( $wpdb->last_error );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only dashboard filters.
	$hour = filter_var( wp_unslash( $_GET['aibc_hour'] ?? '' ), FILTER_VALIDATE_INT );
	$hour = false !== $hour && $hour >= 0 && $hour < 24 ? $hour : null;
	list( $hours, $groups ) = activity_summary( (array) $rows, $minute, $hour );
	$requested = isset( $_GET['mode'], $_GET['bot'], $_GET['scope'] );
	$saved   = isset( $_GET['saved'] );
	// Read-only preview parameters. All writes require a separate nonce-protected POST.
	$targets = array_filter( array_merge( array_keys( AGENTS ), BOT_GROUPS ), __NAMESPACE__ . '\configurable' );
	$ids     = array_change_key_case( array_combine( $targets, $targets ) );
	$bot     = $ids[ strtolower( sanitize_text_field( wp_unslash( $_GET['bot'] ?? 'GPTBot' ) ) ) ] ?? '';
	$scope   = sanitize_text_field( wp_unslash( $_GET['scope'] ?? 'all' ) );
	$mode    = sanitize_text_field( wp_unslash( $_GET['mode'] ?? 'limit' ) );
	$limit   = filter_var( wp_unslash( $_GET['limit'] ?? 120 ), FILTER_VALIDATE_INT );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$modes = array( 'block' => __( 'Block', 'lightheart-ai-bot-control' ), 'limit' => __( 'Rate limit', 'lightheart-ai-bot-control' ), 'allow' => __( 'Allow', 'lightheart-ai-bot-control' ) );
	$valid_limit = $limit >= 1 && $limit <= 100000;
	$preview = $requested && $bot && isset( areas()[ $scope ], $modes[ $mode ] ) && ( 'limit' !== $mode || $valid_limit );
	$limit = $valid_limit ? $limit : 120;
	$mode  = isset( $modes[ $mode ] ) ? $mode : 'limit';
	$key   = $bot . ':' . $scope;
	$cap   = array( 'block' => 0, 'limit' => $limit, 'allow' => -1 )[ $mode ];
	$totals = array(
	__( 'Requests observed', 'lightheart-ai-bot-control' ) => array_sum( array_column( $hours, 'hits' ) ),
	__( 'Rate limited · 429', 'lightheart-ai-bot-control' ) => array_sum( array_column( $hours, 'limited' ) ),
	__( 'Blocked · 403', 'lightheart-ai-bot-control' ) => array_sum( array_column( $hours, 'denied' ) ),
);
?>
<div class="wrap aibc">
	<header class="aibc-header">
		<h1>
			<img src="<?php echo esc_url( plugins_url( 'images/header.webp', PLUGIN_FILE ) ); ?>" width="1544" height="500" alt="AI Bot Control">
			<span class="screen-reader-text">by Lightheart Technology</span>
		</h1>
		<div class="aibc-bar">
			<strong><?php echo esc_html( $paused ? __( 'Rules paused', 'lightheart-ai-bot-control' ) : ( $rules ? __( 'Rules active', 'lightheart-ai-bot-control' ) : __( 'Monitoring only', 'lightheart-ai-bot-control' ) ) ); ?></strong>
			<span><?php esc_html_e( 'Last 24 hours · Only requests reaching WordPress', 'lightheart-ai-bot-control' ); ?></span>
			<?php if ( $paused || $rules ) : ?>
				<?php form_start( $paused ? 'resume' : 'pause' ); ?>
					<button class="button"><?php echo esc_html( $paused ? __( 'Resume rules', 'lightheart-ai-bot-control' ) : __( 'Pause all rules', 'lightheart-ai-bot-control' ) ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</header>
	<?php if ( ! $storage_error && ! $paused && ! $trial && ! $requested && $rows && (int) get_option( 'aibc_since', $now ) <= $now - WEEK_IN_SECONDS ) : ?>
		<?php aibc_review_invite(); ?>
	<?php endif; ?>
	<hr class="wp-header-end">
	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Controls updated.', 'lightheart-ai-bot-control' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $storage_error ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Traffic storage unavailable. Reactivate the plugin to restore the table.', 'lightheart-ai-bot-control' ); ?></p></div>
	<?php endif; ?>
	<div class="aibc-stats">
		<?php foreach ( $totals as $label => $count ) : ?>
			<div><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong></div>
		<?php endforeach; ?>
	</div>
	<?php if ( max( array_column( $hours, 'hits' ) ) ) : ?>
		<section><?php activity_chart( $hours, $minute, $hour ); ?></section>
	<?php endif; ?>
	<section id="aibc-activity">
		<div class="aibc-title">
			<h2><?php esc_html_e( 'Crawler activity', 'lightheart-ai-bot-control' ); ?></h2>
			<?php if ( null !== $hour ) : ?>
				<strong><?php echo esc_html( activity_range( $minute, $hour ) ); ?></strong>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-bot-control#aibc-activity' ) ); ?>"><?php esc_html_e( 'Show all 24 hours', 'lightheart-ai-bot-control' ); ?></a>
			<?php endif; ?>
		</div>
		<p><?php esc_html_e( 'Names come from user-agent headers and can be imitated. The Google range column counts address matches only when verification is enabled. Refresh for new totals.', 'lightheart-ai-bot-control' ); ?></p>
		<?php if ( ! $groups && null !== $hour ) : ?>
			<p class="aibc-empty"><?php esc_html_e( 'No traffic recorded in this hour.', 'lightheart-ai-bot-control' ); ?></p>
		<?php elseif ( ! $groups ) : ?>
			<p class="aibc-empty"><?php esc_html_e( 'Waiting for the first matching request. You can already preview a rule below.', 'lightheart-ai-bot-control' ); ?></p>
		<?php else : ?>
			<div class="aibc-scroll">
			<table class="widefat striped">
				<thead><tr>
				<?php foreach ( array( __( 'Reported name', 'lightheart-ai-bot-control' ), __( 'Page type', 'lightheart-ai-bot-control' ), __( 'Requests', 'lightheart-ai-bot-control' ), __( 'Peak/min', 'lightheart-ai-bot-control' ), __( 'Passed', 'lightheart-ai-bot-control' ), __( 'Limited', 'lightheart-ai-bot-control' ), __( 'Blocked', 'lightheart-ai-bot-control' ), __( 'Google range', 'lightheart-ai-bot-control' ), __( 'Rule', 'lightheart-ai-bot-control' ) ) as $label ) : ?>
					<th scope="col"><?php echo esc_html( $label ); ?></th>
				<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $groups as $id => $group ) : ?>
					<?php list( $name, $area ) = explode( ':', $id ); ?>
					<tr><th scope="row"><?php bot_label( $name ); ?></th>
					<td><?php echo esc_html( areas()[ $area ] ); ?></td>
					<?php foreach ( array( $group['hits'], $group['peak'], $group['hits'] - $group['limited'] - $group['denied'], $group['limited'], $group['denied'] ) as $count ) : ?>
						<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
					<?php endforeach; ?>
					<td><?php echo esc_html( 'Googlebot' === $name ? number_format_i18n( $group['verified'] ) : '—' ); ?></td>
					<td>
						<?php if ( configurable( $name ) ) : ?>
							<a href="<?php echo esc_url( preview_link( $name, $area, $rules ) ); ?>"><?php esc_html_e( 'Preview', 'lightheart-ai-bot-control' ); ?><span class="screen-reader-text"> <?php echo esc_html( bot_name( $name ) . ' · ' . areas()[ $area ] ); ?></span></a>
						<?php else : ?>
							<?php esc_html_e( 'View only', 'lightheart-ai-bot-control' ); ?>
						<?php endif; ?>
					</td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>
	<?php if ( $rules ) : ?>
		<section>
			<h2><?php esc_html_e( 'Current rules', 'lightheart-ai-bot-control' ); ?></h2>
			<?php foreach ( $rules as $id => $rule ) : ?>
				<?php list( $name, $area ) = explode( ':', $id ); ?>
				<div class="aibc-rule">
					<strong><?php bot_label( $name, areas()[ $area ] . ' · ' . cap_label( $rule['cap'] ) ); ?></strong>
					<?php if ( $trial && $trial['key'] === $id ) : ?>
						<span><?php esc_html_e( 'Trial ends at', 'lightheart-ai-bot-control' ); ?> <?php echo esc_html( wp_date( 'H:i:s T', $trial['until'] ) ); ?></span>
						<?php form_start( 'promote' ); ?>
							<input type="hidden" name="trial_id" value="<?php echo esc_attr( $trial['id'] ?? '' ); ?>">
							<button class="button"><?php esc_html_e( 'Keep trial rule', 'lightheart-ai-bot-control' ); ?></button>
						</form>
						<?php form_start( 'cancel' ); ?><input type="hidden" name="trial_id" value="<?php echo esc_attr( $trial['id'] ?? '' ); ?>"><button class="button"><?php esc_html_e( 'End trial', 'lightheart-ai-bot-control' ); ?></button></form>
					<?php else : ?>
						<a href="<?php echo esc_url( preview_link( $name, $area, $rules ) ); ?>"><?php esc_html_e( 'Edit rule', 'lightheart-ai-bot-control' ); ?></a>
						<?php form_start( 'remove' ); ?>
							<input type="hidden" name="bot" value="<?php echo esc_attr( $name ); ?>">
							<input type="hidden" name="scope" value="<?php echo esc_attr( $area ); ?>">
							<button class="button"><?php esc_html_e( 'Remove rule', 'lightheart-ai-bot-control' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
	<section id="aibc-preview">
		<h2><?php esc_html_e( 'Preview a rule', 'lightheart-ai-bot-control' ); ?></h2>
		<p><?php esc_html_e( 'Choose a named crawler or a group. Page-specific rules override broader rules.', 'lightheart-ai-bot-control' ); ?></p>
		<p><?php esc_html_e( 'Unidentified bots report a name ending in bot, crawler or spider. Names with an AI, GPT or LLM marker go into the AI group. These are estimates. Unclassified traffic, including ordinary browser visits, stays outside both groups.', 'lightheart-ai-bot-control' ); ?></p>
		<?php if ( $requested && ! $preview ) : ?>
			<p role="alert"><?php esc_html_e( 'This preview link has an unsupported crawler, page type, action or limit. Choose a valid rule below.', 'lightheart-ai-bot-control' ); ?></p>
		<?php endif; ?>
		<?php form_start( 'preview' ); ?>
			<div class="aibc-fields">
				<label><?php esc_html_e( 'Crawler', 'lightheart-ai-bot-control' ); ?>
					<select name="bot">
						<?php if ( ! $bot ) : ?><option value="" selected disabled><?php esc_html_e( 'Choose a crawler', 'lightheart-ai-bot-control' ); ?></option><?php endif; ?>
						<?php foreach ( $targets as $name ) : ?>
							<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $bot, $name ); ?>><?php echo esc_html( bot_name( $name ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php foreach ( array( 'scope' => areas(), 'mode' => $modes ) as $field => $choices ) : ?>
					<label><?php echo esc_html( 'mode' === $field ? __( 'Action', 'lightheart-ai-bot-control' ) : __( 'Page type', 'lightheart-ai-bot-control' ) ); ?>
						<select name="<?php echo esc_attr( $field ); ?>">
							<?php foreach ( $choices as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( 'mode' === $field ? $mode : $scope, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php endforeach; ?>
				<label><?php esc_html_e( 'Limit/min if enabled', 'lightheart-ai-bot-control' ); ?>
					<input type="number" name="limit" min="1" max="100000" required value="<?php echo esc_attr( $limit ); ?>">
				</label>
				<button class="button button-primary"><?php esc_html_e( 'Preview impact', 'lightheart-ai-bot-control' ); ?></button>
			</div>
		</form>
		<?php if ( $preview ) : ?>
			<?php
			$proposed = $state['rules'] ?? array();
			$options  = array_unique( array( -1, $cap, $cap > 0 ? min( 100000, (int) ceil( $cap * 1.5 ) ) : 120 ) );
			?>
			<h3><?php bot_label( $bot, areas()[ $scope ] . ' · ' . cap_label( $cap ) ); ?></h3>
			<?php if ( in_array( $bot, BOT_GROUPS, true ) ) : ?>
				<p><strong><?php esc_html_e( 'This rule applies to the whole group. Different crawlers share one limit. A block can also stop legitimate services. Try a rate limit first.', 'lightheart-ai-bot-control' ); ?></strong></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'The preview uses up to 24 hours of complete minutes since activation or the last filter change. Gaps and cached requests are excluded. Limits are shared across addresses and reset each clock minute.', 'lightheart-ai-bot-control' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Action', 'lightheart-ai-bot-control' ); ?></th><th><?php esc_html_e( 'Would pass', 'lightheart-ai-bot-control' ); ?></th><th><?php esc_html_e( 'Would refuse', 'lightheart-ai-bot-control' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $options as $option ) : ?>
					<?php
					$proposed[ $key ] = array( 'cap' => $option );
					list( $total, $passed, $refused ) = simulate( (array) $rows, $proposed, $key, $start, $minute );
					?>
					<tr class="<?php echo $cap === $option ? 'aibc-selected' : ''; ?>"><th><?php echo esc_html( cap_label( $option ) ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $passed ) ); ?></td><td><?php echo esc_html( number_format_i18n( $refused ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( ! $total ) : ?><p><?php esc_html_e( 'No complete minutes with matching traffic yet. This rule can still affect future requests.', 'lightheart-ai-bot-control' ); ?></p><?php endif; ?>
			<?php if ( ! $paused && ! $storage_error ) : ?>
				<p><?php esc_html_e( 'Saving replaces the rule for this crawler and scope. Starting a trial temporarily overrides a saved rule. Either action ends any current trial. Blocking AI search bots can reduce search visibility.', 'lightheart-ai-bot-control' ); ?></p>
				<?php form_start(); ?>
					<?php foreach ( compact( 'bot', 'scope', 'mode', 'limit' ) as $field => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>">
					<?php endforeach; ?>
					<div class="aibc-fields">
						<strong><?php bot_label( $bot, areas()[ $scope ] . ' · ' . cap_label( $cap ) ); ?></strong>
						<button class="button button-primary" name="command" value="trial"><?php esc_html_e( 'Try for 15 minutes', 'lightheart-ai-bot-control' ); ?></button>
						<button class="button" name="command" value="keep"><?php esc_html_e( 'Save permanent rule', 'lightheart-ai-bot-control' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<section>
		<details><summary><?php esc_html_e( 'Monitoring settings and robots.txt', 'lightheart-ai-bot-control' ); ?></summary>
			<?php form_start( 'settings' ); ?>
				<p><label><input type="checkbox" name="unknown" <?php checked( ! empty( $state['unknown'] ) ); ?>> <?php esc_html_e( 'Count unclassified requests, including human visits. Adds a database write per eligible visit.', 'lightheart-ai-bot-control' ); ?></label></p>
				<p><label><input type="checkbox" name="google" <?php checked( ! empty( $state['google'] ) ); ?>> <?php esc_html_e( 'Fetch Google crawler ranges daily from developers.google.com to check Googlebot addresses locally. No visitor information is sent. Requires a reliable server client address.', 'lightheart-ai-bot-control' ); ?></label></p>
				<?php if ( ! empty( $state['google'] ) ) : ?>
					<?php $last = get_option( 'aibc_google', array() )['time'] ?? 0; ?>
					<p><?php echo esc_html( $last > $now - 2 * DAY_IN_SECONDS ? __( 'Last range update', 'lightheart-ai-bot-control' ) . ' ' . wp_date( 'Y-m-d H:i T', $last ) : __( 'Waiting for a fresh range list from WP-Cron.', 'lightheart-ai-bot-control' ) ); ?></p>
				<?php endif; ?>
				<p><label><?php esc_html_e( 'Additional shop filter keys (up to 20, comma separated)', 'lightheart-ai-bot-control' ); ?><br>
					<input class="regular-text" type="text" name="extras" value="<?php echo esc_attr( implode( ', ', $state['extras'] ?? array() ) ); ?>" placeholder="sf_paged, product_color">
				</label></p>
				<button class="button"><?php esc_html_e( 'Save monitoring settings', 'lightheart-ai-bot-control' ); ?></button>
			</form>
			<h3><?php esc_html_e( 'Optional robots.txt suggestion', 'lightheart-ai-bot-control' ); ?></h3>
			<p><?php esc_html_e( 'To ask GPTBot to stay away, review existing directives before adding these lines. This plugin leaves your robots.txt unchanged.', 'lightheart-ai-bot-control' ); ?></p>
			<pre>User-agent: GPTBot
Disallow: /</pre>
		</details>
	</section>
</div>
<?php
}
