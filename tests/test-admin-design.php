<?php
/**
 * Isolated regression test for the branded administrator screen.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define(
	'KO_DIVI_INSTA_GRAPH_URL',
	'cli' === PHP_SAPI
		? 'https://example.com/wp-content/plugins/ko-divi-insta-module-for-graph-api/'
		: '../'
);

$GLOBALS['ko_divi_insta_graph_admin_options'] = array(
	'ko_divi_insta_graph_settings' => array(
		'ig_user_id'  => '2002',
		'access_token' => 'stored-page-token',
		'cache_ttl'    => 1800,
	),
	'ko_divi_insta_graph_health'   => array(),
);

function __( $text ) {
	return $text;
}

function esc_html_e( $text ) {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr_e( $text ) {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_url( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL );
}

function current_user_can() {
	return true;
}

function get_option( $key, $default = false ) {
	if ( 'date_format' === $key ) {
		return 'Y-m-d';
	}

	if ( 'time_format' === $key ) {
		return 'H:i';
	}

	return array_key_exists( $key, $GLOBALS['ko_divi_insta_graph_admin_options'] )
		? $GLOBALS['ko_divi_insta_graph_admin_options'][ $key ]
		: $default;
}

function add_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_admin_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_admin_options'][ $key ] = $value;
	return true;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_salt( $scheme = 'auth' ) {
	return 'ko-divi-insta-admin-design-' . $scheme;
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

function submit_button( $text, $type = 'primary', $name = 'submit', $wrap = true ) {
	$button = '<button class="button button-' . htmlspecialchars( $type, ENT_QUOTES, 'UTF-8' ) . '">' . htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) . '</button>';
	echo $wrap ? '<p class="submit">' . $button . '</p>' : $button;
}

function disabled( $disabled ) {
	if ( $disabled ) {
		echo 'disabled="disabled"';
	}
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-api.php';
require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-admin.php';

ob_start();
\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::render_page();
$page = (string) ob_get_clean();

if ( 'cli' !== PHP_SAPI && isset( $_GET['render'] ) ) {
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
	echo '<link rel="stylesheet" href="../assets/css/ko-divi-insta-module-for-graph-api-admin.css">';
	echo '<style>body{margin:0;padding:20px;background:#f0f0f1;color:#1d2327;font:13px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.wrap{margin:0}a{color:#2271b1}.button{display:inline-block;box-sizing:border-box;min-height:30px;padding:0 10px;border:1px solid #2271b1;border-radius:3px;background:#f6f7f7;color:#2271b1;line-height:28px;text-decoration:none}.button-primary{color:#fff}.form-table{width:100%;border-collapse:collapse}.form-table th,.form-table td{padding:15px 10px 15px 0;text-align:left;vertical-align:top}.regular-text{min-height:30px}.description{color:#646970}.submit{margin-bottom:0}</style>';
	echo '</head><body>' . $page . '</body></html>';
	exit;
}

foreach (
	array(
		'ko-diig-wrap',
		'ko-diig-hero',
		'assets/images/vela-logo-white.svg',
		'https://velaagency.com',
		'Instagram Graph API',
		'Connection status',
		'Connection tools',
		'Meta tools',
		'Connection settings',
		'Create or replace a durable Page token',
		'<ol class="ko-diig-guide-steps">',
		'What wp-config.php enables',
		'Assisted server exchange',
		'Check Token Expiration',
		'ko-diig-disclosure',
		'aria-describedby="ko-divi-insta-graph-access-token-description"',
	) as $required
) {
	if ( false === strpos( $page, $required ) ) {
		throw new RuntimeException( 'Missing branded administrator element: ' . $required );
	}
}

if ( false !== strpos( $page, 'stored-page-token' ) ) {
	throw new RuntimeException( 'The stored Page token leaked into the administrator screen.' );
}

if ( false === strpos( $page, 'Stored token: ••••••••••••' ) ) {
	throw new RuntimeException( 'The administrator screen does not mask the stored Page token.' );
}

echo "Branded administrator design passed.\n";
