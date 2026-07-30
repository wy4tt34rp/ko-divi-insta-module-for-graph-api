<?php
/**
 * Isolated regression test for Page-token expiration inspection.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'KB_IN_BYTES', 1024 );
define( 'KO_DIVI_INSTA_GRAPH_APP_ID', '123456789012345678' );
define( 'KO_DIVI_INSTA_GRAPH_APP_SECRET', 'test-expiration-app-secret' );

class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Error message.
	 *
	 * @var string
	 */
	public $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
	}
}

$GLOBALS['ko_divi_insta_graph_expiration_options'] = array(
	'ko_divi_insta_graph_settings' => array(
		'ig_user_id'  => '2002',
		'access_token' => 'page-token-for-expiration-test',
		'cache_ttl'    => 1800,
	),
);
$GLOBALS['ko_divi_insta_graph_expiration_requests'] = array();
$GLOBALS['ko_divi_insta_graph_expiration_fixture']  = array();

function __( $text ) {
	return $text;
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ko_divi_insta_graph_expiration_options'] )
		? $GLOBALS['ko_divi_insta_graph_expiration_options'][ $key ]
		: $default;
}

function add_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_expiration_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_expiration_options'][ $key ] = $value;
	return true;
}

function absint( $value ) {
	return abs( (int) $value );
}

function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function wp_remote_get( $url, $args ) {
	$GLOBALS['ko_divi_insta_graph_expiration_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	$fixture = $GLOBALS['ko_divi_insta_graph_expiration_fixture'];

	if ( isset( $fixture['transport_error'] ) && $fixture['transport_error'] ) {
		return new WP_Error( 'transport_error', 'A deliberately sensitive transport error.' );
	}

	return array(
		'response' => array(
			'code' => isset( $fixture['status'] ) ? (int) $fixture['status'] : 200,
		),
		'body'     => isset( $fixture['body'] )
			? (string) $fixture['body']
			: json_encode( $fixture['payload'] ?? array() ),
	);
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function wp_salt( $scheme = 'auth' ) {
	return 'ko-divi-insta-expiration-test-salt-' . $scheme;
}

/**
 * Set a successful debug-token fixture.
 *
 * @param array<string, mixed> $data Response data.
 */
function ko_divi_insta_set_expiration_data( array $data ): void {
	$GLOBALS['ko_divi_insta_graph_expiration_fixture'] = array(
		'payload' => array(
			'data' => $data,
		),
	);
}

/**
 * Throw a useful test failure.
 */
function ko_divi_insta_expiration_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-api.php';

$class = \KO\DiviInstaModuleForGraphAPI\Instagram_API::class;

ko_divi_insta_set_expiration_data(
	array(
		'app_id'                 => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'                   => 'PAGE',
		'application'            => 'Sensitive application label',
		'is_valid'               => true,
		'expires_at'             => 0,
		'data_access_expires_at' => '0000',
		'page_id'                => 'sensitive-page-identifier',
		'user_id'                => 'sensitive-user-identifier',
		'scopes'                 => array( 'sensitive_scope_name' ),
		'granular_scopes'        => array(
			array(
				'scope'      => 'sensitive_granular_scope',
				'target_ids' => array( 'sensitive-target-identifier' ),
			),
		),
	)
);

$no_expiration = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert( ! is_wp_error( $no_expiration ), 'A valid Page token could not be inspected.' );
ko_divi_insta_expiration_assert(
	'valid' === ( $no_expiration['expiration_status'] ?? '' )
	&& 'page' === ( $no_expiration['token_type_status'] ?? '' )
	&& ! empty( $no_expiration['app_id_matches'] ),
	'The valid Page-token identity was not normalized.'
);
ko_divi_insta_expiration_assert(
	'none' === ( $no_expiration['expires_state'] ?? '' )
	&& 0 === ( $no_expiration['expires_at'] ?? -1 )
	&& 'none' === ( $no_expiration['data_access_expires_state'] ?? '' )
	&& 0 === ( $no_expiration['data_access_expires_at'] ?? -1 ),
	'An explicit zero was not normalized as no scheduled expiration.'
);

$first_request = $GLOBALS['ko_divi_insta_graph_expiration_requests'][0] ?? array();
$request_url   = isset( $first_request['url'] ) ? (string) $first_request['url'] : '';
$request_args  = isset( $first_request['args'] ) && is_array( $first_request['args'] )
	? $first_request['args']
	: array();
$url_parts     = parse_url( $request_url );
$request_query = array();
parse_str( isset( $url_parts['query'] ) ? (string) $url_parts['query'] : '', $request_query );

ko_divi_insta_expiration_assert(
	'https' === ( $url_parts['scheme'] ?? '' )
	&& 'graph.facebook.com' === ( $url_parts['host'] ?? '' )
	&& '/v26.0/debug_token' === ( $url_parts['path'] ?? '' ),
	'Token inspection did not use the fixed HTTPS Meta endpoint.'
);
ko_divi_insta_expiration_assert(
	array( 'input_token' => 'page-token-for-expiration-test' ) === $request_query,
	'The inspection query did not contain only the Page token input.'
);
ko_divi_insta_expiration_assert(
	'Bearer ' . KO_DIVI_INSTA_GRAPH_APP_ID . '|' . KO_DIVI_INSTA_GRAPH_APP_SECRET
		=== ( $request_args['headers']['Authorization'] ?? '' ),
	'The App access token was not sent in the Authorization header.'
);
ko_divi_insta_expiration_assert(
	false === strpos( $request_url, KO_DIVI_INSTA_GRAPH_APP_SECRET )
	&& false === strpos( $request_url, KO_DIVI_INSTA_GRAPH_APP_ID ),
	'App credentials leaked into the inspection URL.'
);
ko_divi_insta_expiration_assert(
	0 === ( $request_args['redirection'] ?? -1 )
	&& ! empty( $request_args['reject_unsafe_urls'] )
	&& 20 === ( $request_args['timeout'] ?? 0 )
	&& 512 * KB_IN_BYTES === ( $request_args['limit_response_size'] ?? 0 ),
	'Token inspection bypassed the existing bounded request policy.'
);

$health_payload = json_encode( get_option( $class::HEALTH_OPTION_KEY, array() ) );
$public_payload = json_encode( $no_expiration );

foreach (
	array(
		'page-token-for-expiration-test',
		KO_DIVI_INSTA_GRAPH_APP_SECRET,
		KO_DIVI_INSTA_GRAPH_APP_ID,
		'Sensitive application label',
		'sensitive-page-identifier',
		'sensitive-user-identifier',
		'sensitive_scope_name',
		'sensitive_granular_scope',
		'sensitive-target-identifier',
	) as $sensitive_value
) {
	ko_divi_insta_expiration_assert(
		false === strpos( $health_payload, $sensitive_value )
		&& false === strpos( $public_payload, $sensitive_value ),
		'Raw token inspection data was retained or returned.'
	);
}

$future_expiration     = time() + ( 40 * DAY_IN_SECONDS );
$future_data_expiry    = time() + ( 50 * DAY_IN_SECONDS );

ko_divi_insta_set_expiration_data(
	array(
		'app_id'                 => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'                   => 'PAGE',
		'is_valid'               => true,
		'expires_at'             => $future_expiration,
		'data_access_expires_at' => (string) $future_data_expiry,
	)
);

$scheduled = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'scheduled' === ( $scheduled['expires_state'] ?? '' )
	&& $future_expiration === ( $scheduled['expires_at'] ?? 0 )
	&& 'scheduled' === ( $scheduled['data_access_expires_state'] ?? '' )
	&& $future_data_expiry === ( $scheduled['data_access_expires_at'] ?? 0 )
	&& empty( $scheduled['needs_refresh'] ),
	'Scheduled token and data-access expirations were not stored separately.'
);

ko_divi_insta_set_expiration_data(
	array(
		'app_id'   => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'     => 'PAGE',
		'is_valid' => true,
	)
);

$missing = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'unknown' === ( $missing['expires_state'] ?? '' )
	&& 0 === ( $missing['expires_at'] ?? -1 )
	&& 'unknown' === ( $missing['data_access_expires_state'] ?? '' )
	&& 0 === ( $missing['data_access_expires_at'] ?? -1 ),
	'A missing expiration field was incorrectly treated as no expiration.'
);

$health                  = get_option( $class::HEALTH_OPTION_KEY, array() );
$health['needs_refresh'] = false;
$GLOBALS['ko_divi_insta_graph_expiration_options'][ $class::HEALTH_OPTION_KEY ] = $health;

ko_divi_insta_set_expiration_data(
	array(
		'app_id'     => '987654321098765432',
		'type'       => 'PAGE',
		'is_valid'   => true,
		'expires_at' => 0,
	)
);

$app_mismatch = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'app_mismatch' === ( $app_mismatch['expiration_status'] ?? '' )
	&& empty( $app_mismatch['app_id_matches'] )
	&& empty( $app_mismatch['needs_refresh'] ),
	'An App mismatch was not isolated from feed token health.'
);

ko_divi_insta_set_expiration_data(
	array(
		'app_id'     => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'       => 'USER',
		'is_valid'   => true,
		'expires_at' => 0,
	)
);

$type_mismatch = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'type_mismatch' === ( $type_mismatch['expiration_status'] ?? '' )
	&& 'other' === ( $type_mismatch['token_type_status'] ?? '' )
	&& empty( $type_mismatch['needs_refresh'] ),
	'A non-Page token type was not isolated from feed token health.'
);

ko_divi_insta_set_expiration_data(
	array(
		'is_valid' => false,
	)
);

$invalid = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'invalid' === ( $invalid['expiration_status'] ?? '' )
	&& ! empty( $invalid['needs_refresh'] ),
	'A confirmed invalid token did not require replacement.'
);

$health                  = get_option( $class::HEALTH_OPTION_KEY, array() );
$health['needs_refresh'] = false;
$GLOBALS['ko_divi_insta_graph_expiration_options'][ $class::HEALTH_OPTION_KEY ] = $health;
$past_expiration = time() - 60;

ko_divi_insta_set_expiration_data(
	array(
		'app_id'                 => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'                   => 'PAGE',
		'is_valid'               => true,
		'expires_at'             => $past_expiration,
		'data_access_expires_at' => time() + DAY_IN_SECONDS,
	)
);

$past = $class::inspect_token_expiration();

ko_divi_insta_expiration_assert(
	'valid' === ( $past['expiration_status'] ?? '' )
	&& 'scheduled' === ( $past['expires_state'] ?? '' )
	&& $past_expiration === ( $past['expires_at'] ?? 0 )
	&& ! empty( $past['needs_refresh'] ),
	'An elapsed token deadline did not require replacement.'
);

$health                  = get_option( $class::HEALTH_OPTION_KEY, array() );
$health['needs_refresh'] = false;
$GLOBALS['ko_divi_insta_graph_expiration_options'][ $class::HEALTH_OPTION_KEY ] = $health;
$preserved_expiration = time() + ( 20 * DAY_IN_SECONDS );

ko_divi_insta_set_expiration_data(
	array(
		'app_id'                 => KO_DIVI_INSTA_GRAPH_APP_ID,
		'type'                   => 'PAGE',
		'is_valid'               => true,
		'expires_at'             => $preserved_expiration,
		'data_access_expires_at' => 0,
	)
);

$before_failure = $class::inspect_token_expiration();
$GLOBALS['ko_divi_insta_graph_expiration_fixture'] = array(
	'transport_error' => true,
);
$failure = $class::inspect_token_expiration();
$after_failure = $class::get_health_status();

ko_divi_insta_expiration_assert(
	is_wp_error( $failure ),
	'A transport failure did not return a sanitized error.'
);
ko_divi_insta_expiration_assert(
	$preserved_expiration === ( $after_failure['expires_at'] ?? 0 )
	&& 'scheduled' === ( $after_failure['expires_state'] ?? '' )
	&& ( $before_failure['expiration_success_at'] ?? 0 ) === ( $after_failure['expiration_success_at'] ?? -1 )
	&& 1 === ( $after_failure['expiration_failure_count'] ?? 0 )
	&& ! empty( $after_failure['expiration_failure_at'] )
	&& empty( $after_failure['needs_refresh'] ),
	'A transient failure erased successful metadata or blamed the Page token.'
);

$failure_payload = json_encode( $failure );

foreach (
	array(
		'page-token-for-expiration-test',
		KO_DIVI_INSTA_GRAPH_APP_SECRET,
		KO_DIVI_INSTA_GRAPH_APP_ID,
	) as $sensitive_value
) {
	ko_divi_insta_expiration_assert(
		false === strpos( $failure_payload, $sensitive_value ),
		'A credential leaked into a token-inspection error.'
	);
}

$stored                         = get_option( $class::HEALTH_OPTION_KEY, array() );
$stored['needs_refresh']        = false;
$stored['expiration_status']    = 'valid';
$stored['expires_state']        = 'scheduled';
$stored['expires_at']           = time() - 1;
$GLOBALS['ko_divi_insta_graph_expiration_options'][ $class::HEALTH_OPTION_KEY ] = $stored;
$request_count_before_evaluation = count( $GLOBALS['ko_divi_insta_graph_expiration_requests'] );
$evaluated                       = $class::evaluate_stored_expiration();

ko_divi_insta_expiration_assert(
	! empty( $evaluated['needs_refresh'] )
	&& $request_count_before_evaluation === count( $GLOBALS['ko_divi_insta_graph_expiration_requests'] ),
	'Local deadline evaluation made a request or missed an elapsed deadline.'
);

$stored                            = get_option( $class::HEALTH_OPTION_KEY, array() );
$stored['needs_refresh']           = false;
$stored['last_success_at']         = 777;
$stored['expiration_status']       = 'valid';
$stored['expiration_success_at']   = 888;
$stored['expires_state']           = 'scheduled';
$stored['expires_at']              = time() + DAY_IN_SECONDS;
$stored['expiration_fingerprint']  = str_repeat( '0', 64 );
$GLOBALS['ko_divi_insta_graph_expiration_options'][ $class::HEALTH_OPTION_KEY ] = $stored;
$fingerprint_reset = $class::get_health_status();

ko_divi_insta_expiration_assert(
	'unknown' === ( $fingerprint_reset['expiration_status'] ?? '' )
	&& 0 === ( $fingerprint_reset['expiration_success_at'] ?? -1 )
	&& 'unknown' === ( $fingerprint_reset['expires_state'] ?? '' )
	&& 0 === ( $fingerprint_reset['expires_at'] ?? -1 )
	&& 777 === ( $fingerprint_reset['last_success_at'] ?? 0 )
	&& 64 === strlen( (string) ( $fingerprint_reset['expiration_fingerprint'] ?? '' ) ),
	'App or token fingerprint rotation did not reset only expiration metadata.'
);

echo "Token expiration inspection passed.\n";
