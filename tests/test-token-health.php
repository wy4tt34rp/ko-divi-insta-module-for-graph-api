<?php
/**
 * Minimal isolated regression test for token-health state transitions.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['ko_divi_insta_graph_test_options'] = array();

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ko_divi_insta_graph_test_options'] )
		? $GLOBALS['ko_divi_insta_graph_test_options'][ $key ]
		: $default;
}

function add_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_test_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_test_options'][ $key ] = $value;
	return true;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_salt( $scheme = 'auth' ) {
	return 'ko-divi-insta-module-test-salt-' . $scheme;
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-api.php';

$class = \KO\DiviInstaModuleForGraphAPI\Instagram_API::class;

$is_token_error = new ReflectionMethod( $class, 'is_token_error' );
$mark_failure   = new ReflectionMethod( $class, 'mark_token_refresh_required' );
$mark_success   = new ReflectionMethod( $class, 'mark_connection_success' );

if ( ! $is_token_error->invoke( null, 400, array( 'error' => array( 'code' => 190 ) ) ) ) {
	throw new RuntimeException( 'Meta OAuth code 190 was not classified as a token error.' );
}

if ( $is_token_error->invoke( null, 500, array( 'error' => array( 'code' => 2 ) ) ) ) {
	throw new RuntimeException( 'A non-authentication Graph error was misclassified.' );
}

$mark_failure->invoke( null );
$failed = $class::get_health_status();

if ( empty( $failed['needs_refresh'] ) || empty( $failed['last_failure_at'] ) ) {
	throw new RuntimeException( 'Token failure did not enable the administrator notice.' );
}

$mark_success->invoke( null );
$recovered = $class::get_health_status();

if ( ! empty( $recovered['needs_refresh'] ) || empty( $recovered['last_success_at'] ) ) {
	throw new RuntimeException( 'A successful check did not clear the administrator notice.' );
}

$GLOBALS['ko_divi_insta_graph_test_options'][ $class::OPTION_KEY ] = array(
	'ig_user_id'  => '1001',
	'access_token' => 'first-token',
	'cache_ttl'    => 1800,
);
$GLOBALS['ko_divi_insta_graph_test_options'][ $class::HEALTH_OPTION_KEY ] = array(
	'needs_refresh'  => false,
	'token_saved_at' => 10,
	'last_checked_at' => 20,
	'last_success_at' => 30,
	'last_failure_at' => 0,
);

$class::save_settings( '2002', '', 1800 );
$account_changed = $class::get_health_status();

if ( ! empty( $account_changed['last_success_at'] ) || ! empty( $account_changed['last_checked_at'] ) ) {
	throw new RuntimeException( 'Changing the Instagram account preserved stale verification health.' );
}

$mark_success->invoke( null );
$class::save_settings( '2002', 'second-token', 1800 );
$token_changed = $class::get_health_status();

if ( ! empty( $token_changed['last_success_at'] ) || ! empty( $token_changed['last_checked_at'] ) ) {
	throw new RuntimeException( 'Changing the access token preserved stale verification health.' );
}

$class::save_settings( '2002', '', 1800, true );

if ( $class::has_saved_access_token() ) {
	throw new RuntimeException( 'The stored fallback token could not be removed.' );
}

echo "Token health transitions passed.\n";
