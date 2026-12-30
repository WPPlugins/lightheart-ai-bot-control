<?php
/**
 * Lightweight HTML response for clients that explicitly accept HTML.
 *
 * @package AIBotControl
 */

namespace Lightheart\AIBotControl;

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php esc_html_e( 'Too many requests', 'lightheart-ai-bot-control' ); ?> · AI Bot Control</title>
	<style>
		* { box-sizing: border-box }
		body {
			margin: 0; min-height: 100vh; min-height: 100svh; display: grid; place-items: center;
			background: radial-gradient(ellipse at 50% 34%, #0c2244, transparent 56%), #040c1b;
			color: #f6faff; font: 1rem/1.5 system-ui, sans-serif; text-align: center;
		}
		main { width: min(100%, 40rem); padding: 3rem 1.25rem; overflow-wrap: anywhere }
		.logo { display: grid; place-items: center; position: relative; margin-bottom: 1.75rem }
		.logo::before, .logo::after {
			content: ""; position: absolute; width: min(100%, 19rem); height: 48%;
			border: 1px solid #3884fc42; border-radius: 50%; transform: rotate(-13deg);
		}
		.logo::after { width: min(84%, 16rem); transform: rotate(14deg); border-color: #3ceaff26 }
		img {
			position: relative; z-index: 1; border-radius: 30%; box-shadow: 0 0 0 1px #529cff55,
			0 16px 40px #01081799, 0 0 65px #147bff55;
		}
		.code { color: #43e6f9; font: 600 .85rem/1.4 ui-monospace, monospace; letter-spacing: .14em }
		h1 { margin: .55rem 0 .85rem; font-size: clamp(2rem, 6vw, 3rem); line-height: 1.12; letter-spacing: -.045em; text-wrap: balance }
		p { margin: 0; font-size: 1.1rem; color: #c1d0e7; text-wrap: balance }
		.brand { display: inline-block; margin-top: 2.25rem; padding: 1.25rem 1rem 0; border-top: 1px solid #97c4ff36; font-weight: 700; letter-spacing: -.03em }
		.brand span { color: #23d9ef }
	</style>
</head>
<body>
	<main>
		<div class="logo"><img src="<?php echo esc_url( plugins_url( 'images/robot.png', PLUGIN_FILE ) ); ?>" width="112" height="112" alt=""></div>
		<div class="code" dir="ltr">HTTP 429</div>
		<h1><?php esc_html_e( 'Too many requests', 'lightheart-ai-bot-control' ); ?></h1>
		<p>
			<?php
			/* translators: %s: seconds until the limit resets. */
			echo esc_html( sprintf( _n( 'Please wait %s second before trying again.', 'Please wait %s seconds before trying again.', $retry, 'lightheart-ai-bot-control' ), number_format_i18n( $retry ) ) );
			?>
		</p>
		<div class="brand" dir="ltr">AI Bot <span>Control</span></div>
	</main>
</body>
</html>
