<?php
/**
 * Dashboard and privileged actions.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\menu' );
add_action( 'admin_post_aibc_save', __NAMESPACE__ . '\save' );

function menu() {
	$hook = add_menu_page( 'Lightheart AI Bot Control', 'AI Bot Control', 'manage_options', 'ai-bot-control', __NAMESPACE__ . '\dashboard', plugins_url( 'images/logo.webp', PLUGIN_FILE ) );
	add_action( 'load-' . $hook, __NAMESPACE__ . '\assets' );
}

function assets() {
	wp_enqueue_style( 'ai-bot-control', plugins_url( 'dashboard.css', __FILE__ ), array(), '1.2.2' );
}

function form_start( $command = '' ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="aibc_save">
		<?php wp_nonce_field( 'aibc_save' ); ?>
		<?php if ( $command ) : ?>
			<input type="hidden" name="command" value="<?php echo esc_attr( $command ); ?>">
		<?php endif; ?>
	<?php
}

function save() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		wp_die( esc_html__( 'Access denied.', 'lightheart-ai-bot-control' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'aibc_save' );
	$action = sanitize_key( wp_unslash( $_POST['command'] ?? '' ) );
	$state  = get_option( 'aibc_state', array() );
	$now    = time();
	$bot    = sanitize_text_field( wp_unslash( $_POST['bot'] ?? '' ) );
	$scope  = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
	$key    = $bot . ':' . $scope;
	$url    = admin_url( 'admin.php?page=ai-bot-control' );
	if ( in_array( $action, array( 'trial', 'keep', 'remove', 'preview' ), true ) ) {
		if ( ! configurable( $bot ) || ! isset( areas()[ $scope ] ) ) {
			wp_die( esc_html__( 'Invalid crawler or scope.', 'lightheart-ai-bot-control' ) );
		}
		$mode  = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
		$limit = filter_var( sanitize_text_field( wp_unslash( $_POST['limit'] ?? '' ) ), FILTER_VALIDATE_INT );
		if ( 'remove' === $action ) {
			unset( $state['rules'][ $key ] );
			if ( ( $state['trial']['key'] ?? '' ) === $key ) {
				unset( $state['trial'] );
			}
		} else {
			if ( ! in_array( $mode, array( 'allow', 'block', 'limit' ), true ) || ( 'limit' === $mode && ( $limit < 1 || $limit > 100000 ) ) ) {
				wp_die( esc_html__( 'Select a valid action and a limit between 1 and 100000.', 'lightheart-ai-bot-control' ) );
			}
			$rule = array( 'cap' => array( 'allow' => -1, 'block' => 0, 'limit' => $limit )[ $mode ] );
			if ( 'preview' === $action ) {
				wp_safe_redirect( add_query_arg( compact( 'bot', 'scope', 'mode', 'limit' ), $url ) . '#aibc-preview' );
				exit;
			}
			if ( ! empty( $state['paused'] ) ) {
				wp_die( esc_html__( 'Resume controls before applying a rule.', 'lightheart-ai-bot-control' ) );
			}
			if ( 'trial' === $action ) {
				$state['trial'] = array( 'key' => $key, 'rule' => $rule, 'until' => $now + 900, 'id' => wp_generate_uuid4() );
			} else {
				$state['rules'][ $key ] = $rule;
				unset( $state['trial'] );
			}
		}
	} elseif ( in_array( $action, array( 'promote', 'cancel' ), true ) ) {
		$id = sanitize_text_field( wp_unslash( $_POST['trial_id'] ?? '' ) );
		if ( ! current_trial( $state, $id, $now ) ) {
			wp_die( esc_html__( 'This trial ended or changed. Reload Lightheart AI Bot Control to review the current rules.', 'lightheart-ai-bot-control' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		if ( 'promote' === $action ) {
			$state['rules'][ $state['trial']['key'] ] = $state['trial']['rule'];
		}
		unset( $state['trial'] );
	} elseif ( in_array( $action, array( 'pause', 'resume' ), true ) ) {
		unset( $state['trial'] );
		$state['paused'] = 'pause' === $action;
	} elseif ( 'settings' === $action ) {
		$extras = explode( ',', sanitize_text_field( wp_unslash( $_POST['extras'] ?? '' ) ) );
		$extras = array_slice( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'trim', $extras ) ) ) ), 0, 20 );
		if ( $extras !== ( $state['extras'] ?? array() ) ) {
			update_option( 'aibc_since', time(), false );
		}
		$state['extras']  = $extras;
		$state['unknown'] = isset( $_POST['unknown'] );
		$state['google']  = isset( $_POST['google'] );
		if ( ! $state['google'] ) {
			wp_clear_scheduled_hook( 'aibc_refresh' );
			delete_option( 'aibc_google' );
		} elseif ( ! wp_next_scheduled( 'aibc_refresh' ) ) {
			wp_schedule_event( time(), 'daily', 'aibc_refresh' );
		}
	} else {
		wp_die( esc_html__( 'Unknown command.', 'lightheart-ai-bot-control' ) );
	}
	update_option( 'aibc_state', $state, false );
	wp_safe_redirect( add_query_arg( 'saved', 1, $url ) );
	exit;
}

function cap_label( $cap ) {
	if ( -1 === $cap ) {
		return __( 'Allow', 'lightheart-ai-bot-control' );
	}
	if ( 0 === $cap ) {
		return __( 'Block', 'lightheart-ai-bot-control' );
	}
	/* translators: %s: requests per minute. */
	return sprintf( __( '%s per minute', 'lightheart-ai-bot-control' ), number_format_i18n( $cap ) );
}

require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/dashboard.php';
