<?php
/**
 * Regression test for constant-backed credential rotation and fallback removal.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'KO_DIVI_INSTA_GRAPH_USER_ID', '2002' );
define( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN', 'current-constant-token' );

$GLOBALS['ko_divi_insta_graph_constant_test_options'] = array(
	'ko_divi_insta_graph_settings' => array(
		'ig_user_id'  => '1001',
		'access_token' => 'stored-fallback-token',
		'cache_ttl'    => 1800,
	),
	'ko_divi_insta_graph_health'   => array(
		'needs_refresh'            => false,
		'token_saved_at'           => 10,
		'last_checked_at'          => 20,
		'last_success_at'          => 30,
		'last_failure_at'          => 0,
		'configuration_fingerprint' => hash_hmac(
			'sha256',
			'1001|previous-constant-token',
			'ko-divi-insta-module-test-salt-auth'
		),
	),
);

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ko_divi_insta_graph_constant_test_options'] )
		? $GLOBALS['ko_divi_insta_graph_constant_test_options'][ $key ]
		: $default;
}

function add_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_constant_test_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_constant_test_options'][ $key ] = $value;
	return true;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_salt( $scheme = 'auth' ) {
	return 'ko-divi-insta-module-test-salt-' . $scheme;
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-api.php';

$class  = \KO\DiviInstaModuleForGraphAPI\Instagram_API::class;
$health = $class::get_health_status();

if ( ! empty( $health['last_success_at'] ) || ! empty( $health['last_checked_at'] ) ) {
	throw new RuntimeException( 'Rotating constant-backed credentials preserved stale verification health.' );
}

if ( strlen( $health['configuration_fingerprint'] ) !== 64 ) {
	throw new RuntimeException( 'The effective credential fingerprint was not stored safely.' );
}

$class::save_settings( '9999', '', 1800, true );
$saved = get_option( $class::OPTION_KEY, array() );

if ( ! empty( $saved['access_token'] ) ) {
	throw new RuntimeException( 'The stored fallback token remained while a token constant was active.' );
}

if ( $class::get_user_id() !== '2002' || ! $class::uses_access_token_constant() ) {
	throw new RuntimeException( 'Removing the fallback changed the active constant-backed connection.' );
}

echo "Constant-backed credential health transitions passed.\n";
