<?php
/**
 * Isolated regression test for the administrator token guide.
 */

define( 'ABSPATH', __DIR__ );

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

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-admin.php';

$method = new ReflectionMethod(
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class,
	'render_token_refresh_guide'
);

ob_start();
$method->invoke( null, false );
$stored_mode = (string) ob_get_clean();

foreach (
	array(
		'https://developers.facebook.com/apps/',
		'https://developers.facebook.com/tools/explorer/',
		'https://developers.facebook.com/tools/debug/accesstoken/',
		'https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived/',
		'me/accounts?fields=id,name,access_token,instagram_business_account',
		'Expires is Never',
		'Replace a Token and Create a Durable Page Token',
		'Why this plugin does not silently auto-renew',
	) as $required
) {
	if ( false === strpos( $stored_mode, $required ) ) {
		throw new RuntimeException( 'Missing administrator token guidance: ' . $required );
	}
}

if ( false === strpos( $stored_mode, 'paste it into the Access Token field above' ) ) {
	throw new RuntimeException( 'Stored-token replacement instructions are missing.' );
}

ob_start();
$method->invoke( null, true );
$constant_mode = (string) ob_get_clean();

if ( false === strpos( $constant_mode, 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN' )
	|| false === strpos( $constant_mode, 'This screen cannot change a constant-backed token.' )
) {
	throw new RuntimeException( 'Constant-backed replacement instructions are missing.' );
}

if ( preg_match( '/EA[A-Za-z0-9]{20,}/', $stored_mode . $constant_mode ) ) {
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
$details_method->invoke( null, false, false, $health );
$unconfigured_details = (string) ob_get_clean();

if ( false === strpos( $unconfigured_details, 'Not configured' )
	|| false === strpos( $unconfigured_details, 'Current rejection detected:' )
	|| false === strpos( $unconfigured_details, 'None' )
) {
	throw new RuntimeException( 'Unconfigured connection details are misleading.' );
}

ob_start();
$details_method->invoke( null, false, true, $health );
$stored_details = (string) ob_get_clean();

if ( false === strpos( $stored_details, 'WordPress option' ) ) {
	throw new RuntimeException( 'Stored-token credential source is missing.' );
}

ob_start();
$details_method->invoke( null, true, false, $health );
$constant_details = (string) ob_get_clean();

if ( false === strpos( $constant_details, 'Secure site configuration' ) ) {
	throw new RuntimeException( 'Constant-backed credential source is missing.' );
}

$health['needs_refresh']   = true;
$health['last_failure_at'] = 123;

ob_start();
$details_method->invoke( null, false, true, $health );
$rejected_details = (string) ob_get_clean();

if ( false === strpos( $rejected_details, 'time:123' ) ) {
	throw new RuntimeException( 'Current token rejection time is missing.' );
}

echo "Administrator token guide passed.\n";
