<?php
/** Optional, site-specific WordPress.org review invitation for Lightheart AI Bot Control. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_aibc_dismiss_review', 'aibc_dismiss_review' );

function aibc_dismiss_review() {
	if ( ! current_user_can( 'manage_options' ) || 'aibc_dismiss_review' !== filter_input( INPUT_POST, 'action' ) ) {
		wp_die( esc_html__( 'You cannot dismiss this invitation.', 'lightheart-ai-bot-control' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'aibc_dismiss_review' );
	if ( ! update_user_option( get_current_user_id(), 'aibc_review_invite', 'dismissed' ) && 'dismissed' !== get_user_option( 'aibc_review_invite' ) ) {
		wp_die( esc_html__( 'Could not dismiss. Please try again.', 'lightheart-ai-bot-control' ), '', array( 'response' => 500 ) );
	}
	if ( '1' === filter_input( INPUT_POST, 'async' ) ) {
		wp_send_json_success();
	}
	wp_safe_redirect( admin_url( 'admin.php?page=ai-bot-control' ) );
	exit;
}

function aibc_review_invite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$state = get_user_option( 'aibc_review_invite' );
	if ( 'dismissed' === $state ) {
		return;
	}
	// Do not link to an unpublished listing. Only use WordPress's existing update cache.
	$updates = get_site_transient( 'update_plugins' );
	$file    = plugin_basename( \Lightheart\AIBotControl\PLUGIN_FILE );
	$listing = $updates->response[ $file ] ?? $updates->no_update[ $file ] ?? null;
	if ( 'w.org/plugins/lightheart-ai-bot-control' !== ( $listing->id ?? '' ) || 'lightheart-ai-bot-control' !== ( $listing->slug ?? '' ) ) {
		return;
	}
	wp_enqueue_script( 'aibc-review-invite', plugins_url( 'review-invite.js', __FILE__ ), array(), '1.0.0', true );
	?>
	<form class="lh-review-invite" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'aibc_dismiss_review', '_wpnonce', false ); ?>
		<input type="hidden" name="action" value="aibc_dismiss_review">
		<span class="lh-review-question"><?php esc_html_e( 'How’s Lightheart AI Bot Control working for you?', 'lightheart-ai-bot-control' ); ?></span>
		<a href="https://wordpress.org/support/plugin/lightheart-ai-bot-control/reviews/" target="_blank" rel="noopener noreferrer"><span class="lh-review-full"><?php esc_html_e( 'Leave a review on WordPress.org', 'lightheart-ai-bot-control' ); ?></span><span class="lh-review-short"><?php esc_html_e( 'Leave a review', 'lightheart-ai-bot-control' ); ?></span> <span aria-hidden="true">↗</span></a>
		<button class="button-link" type="submit" title="<?php esc_attr_e( 'Dismiss review invitation', 'lightheart-ai-bot-control' ); ?>" aria-label="<?php esc_attr_e( 'Dismiss review invitation', 'lightheart-ai-bot-control' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
		<span role="status" hidden><?php esc_html_e( 'Could not dismiss. Please try again.', 'lightheart-ai-bot-control' ); ?></span>
	</form>
	<?php
}
