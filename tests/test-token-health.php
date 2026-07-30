<?php
/**
 * Minimal isolated regression test for token-health state transitions.
 */

define( 'ABSPATH', __DIR__ );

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

echo "Token health transitions passed.\n";
