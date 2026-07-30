<?php
/**
 * Isolated regression test for the administrator token guide.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

function __( $text ) {
	return $text;
}

function esc_html_e( $text ) {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_url( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

function wp_kses_post( $html ) {
	return $html;
}

function absint( $value ) {
	return abs( (int) $value );
}

function get_option( $name ) {
	return 'date_format' === $name ? 'Y-m-d' : 'H:i';
}

function wp_date( $format, $timestamp ) {
	return 'time:' . $timestamp;
}

function admin_url( $path = '' ) {
	return 'https://example.com/wp-admin/' . ltrim( $path, '/' );
}

function wp_nonce_field( $action ) {
	echo '<input type="hidden" value="' . htmlspecialchars( $action, ENT_QUOTES, 'UTF-8' ) . '">';
}

function submit_button( $text ) {
	echo '<button>' . htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) . '</button>';
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-admin.php';

$method = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'render_token_refresh_guide'
);

ob_start();
$method->invoke( null, false, false );
$manual_mode = (string) ob_get_clean();

foreach (
	array(
		'https://developers.facebook.com/apps/',
		'https://developers.facebook.com/tools/explorer/',
		'https://developers.facebook.com/tools/debug/accesstoken/',
		'https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived/',
		'me/accounts?fields=id,name,access_token,instagram_business_account',
		'Create or replace a durable Page token',
		'What wp-config.php enables',
		'cannot create User authorization',
		'KO_DIVI_INSTA_GRAPH_APP_ID',
		'KO_DIVI_INSTA_GRAPH_APP_SECRET',
	) as $required
) {
	if ( false === strpos( $manual_mode, $required ) ) {
		throw new RuntimeException( 'Missing administrator token guidance: ' . $required );
	}
}

ob_start();
$method->invoke( null, false, true );
$assisted_guide = (string) ob_get_clean();

if ( false === strpos( $assisted_guide, 'Use assisted exchange' ) ) {
	throw new RuntimeException( 'The guide does not link to the assisted exchange.' );
}

$exchange_method = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'render_exchange_tool'
);

ob_start();
$exchange_method->invoke( null, false, false, true );
$manual_exchange = (string) ob_get_clean();

if ( false === strpos( $manual_exchange, 'manual Page token field in Connection settings' )
	|| false === strpos( $manual_exchange, 'KO_DIVI_INSTA_GRAPH_APP_ID' )
	|| false === strpos( $manual_exchange, 'KO_DIVI_INSTA_GRAPH_APP_SECRET' )
) {
	throw new RuntimeException( 'Manual replacement instructions are missing.' );
}

ob_start();
$exchange_method->invoke( null, false, true, true );
$assisted_mode = (string) ob_get_clean();

foreach (
	array(
		'Assisted server exchange',
		'One-Time Meta User Token',
		'Generate and Save Durable Page Token',
		'used only for this request',
		'<details class="ko-diig-disclosure" open>',
	) as $required
) {
	if ( false === strpos( $assisted_mode, $required ) ) {
		throw new RuntimeException( 'Missing assisted exchange guidance: ' . $required );
	}
}

ob_start();
$exchange_method->invoke( null, true, true, false );
$constant_mode = (string) ob_get_clean();

if ( false === strpos( $constant_mode, 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN' )
	|| false === strpos( $constant_mode, 'cannot replace a wp-config.php constant' )
) {
	throw new RuntimeException( 'Constant-backed replacement instructions are missing.' );
}

if ( preg_match( '/EA[A-Za-z0-9]{20,}/', $manual_mode . $manual_exchange . $assisted_guide . $assisted_mode . $constant_mode ) ) {
	throw new RuntimeException( 'An access token leaked into the administrator guide.' );
}

$details_method = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'render_connection_details'
);

$health = array(
	'needs_refresh'   => false,
	'token_saved_at'  => 0,
	'last_success_at' => 0,
	'last_failure_at' => 0,
);

ob_start();
$details_method->invoke( null, false, false, false, $health );
$unconfigured_details = (string) ob_get_clean();

if ( false === strpos( $unconfigured_details, 'Not configured' )
	|| false === strpos( $unconfigured_details, 'Current rejection' )
	|| false === strpos( $unconfigured_details, 'None' )
) {
	throw new RuntimeException( 'Unconfigured connection details are misleading.' );
}

ob_start();
$details_method->invoke( null, false, true, true, $health );
$stored_details = (string) ob_get_clean();

if ( false === strpos( $stored_details, 'WordPress option' )
	|| false === strpos( $stored_details, 'Configured in wp-config.php' )
) {
	throw new RuntimeException( 'Stored credential sources are missing.' );
}

ob_start();
$details_method->invoke( null, true, false, false, $health );
$constant_details = (string) ob_get_clean();

if ( false === strpos( $constant_details, 'Secure site configuration' ) ) {
	throw new RuntimeException( 'Constant-backed credential source is missing.' );
}

$health['needs_refresh']   = true;
$health['last_failure_at'] = 123;

ob_start();
$details_method->invoke( null, false, true, true, $health );
$rejected_details = (string) ob_get_clean();

if ( false === strpos( $rejected_details, 'time:123' ) ) {
	throw new RuntimeException( 'Current token rejection time is missing.' );
}

$format_expiration = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'format_expiration'
);

if ( 'No scheduled expiration' !== $format_expiration->invoke( null, 'none', 0 )
	|| 'Unknown' !== $format_expiration->invoke( null, 'unknown', 0 )
) {
	throw new RuntimeException( 'The expiration labels confuse no scheduled expiration with unknown metadata.' );
}

$expiration_notice = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'get_expiration_notice'
);
$warning = $expiration_notice->invoke(
	null,
	array(
		'expiration_status'         => 'valid',
		'expires_state'             => 'scheduled',
		'expires_at'                => time() + ( 20 * DAY_IN_SECONDS ),
		'data_access_expires_state' => 'unknown',
		'data_access_expires_at'    => 0,
	)
);
$urgent = $expiration_notice->invoke(
	null,
	array(
		'expiration_status'         => 'valid',
		'expires_state'             => 'scheduled',
		'expires_at'                => time() + ( 6 * DAY_IN_SECONDS ),
		'data_access_expires_state' => 'unknown',
		'data_access_expires_at'    => 0,
	)
);
$data_expired = $expiration_notice->invoke(
	null,
	array(
		'expiration_status'         => 'valid',
		'expires_state'             => 'none',
		'expires_at'                => 0,
		'data_access_expires_state' => 'scheduled',
		'data_access_expires_at'    => time() - 1,
	)
);

if ( 'warning' !== ( $warning['type'] ?? '' )
	|| 'error' !== ( $urgent['type'] ?? '' )
	|| 'error' !== ( $data_expired['type'] ?? '' )
	|| false === strpos( $data_expired['heading'] ?? '', 'reauthorization' )
) {
	throw new RuntimeException( 'Administrator expiration warning thresholds are incorrect.' );
}

echo "Administrator token guide passed.\n";
