<?php
/**
 * Isolated regression test for the assisted Meta token exchange.
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'KB_IN_BYTES', 1024 );
define( 'KO_DIVI_INSTA_GRAPH_APP_ID', '123456789' );
define( 'KO_DIVI_INSTA_GRAPH_APP_SECRET', 'test-app-secret' );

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

$GLOBALS['ko_divi_insta_graph_exchange_options'] = array(
	'ko_divi_insta_graph_settings' => array(
		'ig_user_id'  => '2002',
		'access_token' => 'existing-page-token',
		'cache_ttl'    => 1800,
	),
);
$GLOBALS['ko_divi_insta_graph_exchange_requests'] = array();
$GLOBALS['ko_divi_insta_graph_exchange_match_id'] = '2002';
$GLOBALS['ko_divi_insta_graph_exchange_paginate'] = false;

function __( $text ) {
	return $text;
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ko_divi_insta_graph_exchange_options'] )
		? $GLOBALS['ko_divi_insta_graph_exchange_options'][ $key ]
		: $default;
}

function add_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_exchange_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value ) {
	$GLOBALS['ko_divi_insta_graph_exchange_options'][ $key ] = $value;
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
	$GLOBALS['ko_divi_insta_graph_exchange_requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);

	if ( false !== strpos( $url, '/oauth/access_token?' ) ) {
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

		if ( '123456789' !== ( $query['client_id'] ?? '' )
			|| 'test-app-secret' !== ( $query['client_secret'] ?? '' )
			|| 'short-user-token' !== ( $query['fb_exchange_token'] ?? '' )
		) {
			return new WP_Error( 'unexpected_exchange_request', 'Unexpected exchange request.' );
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'access_token' => 'long-user-token',
					'expires_in'   => 5183944,
				)
			),
		);
	}

	if ( false !== strpos( $url, '/me/accounts?' ) ) {
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

		if ( 'Bearer long-user-token' !== ( $args['headers']['Authorization'] ?? '' ) ) {
			return new WP_Error( 'missing_user_authorization', 'Missing User authorization.' );
		}

		if ( $GLOBALS['ko_divi_insta_graph_exchange_paginate'] && ! isset( $query['after'] ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array(
						'data'   => array(
							array(
								'id'                         => '3001',
								'name'                       => 'Unrelated Page',
								'access_token'               => 'unrelated-page-token',
								'instagram_business_account' => array(
									'id'       => '9999',
									'username' => 'unrelated',
								),
							),
						),
						'paging' => array(
							'cursors' => array(
								'after' => 'second-page-cursor',
							),
						),
					)
				),
			);
		}

		if ( $GLOBALS['ko_divi_insta_graph_exchange_paginate']
			&& 'second-page-cursor' !== ( $query['after'] ?? '' )
		) {
			return new WP_Error( 'unexpected_page_cursor', 'Unexpected Page cursor.' );
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'data' => array(
						array(
							'id'                         => '3003',
							'name'                       => 'Example Page',
							'access_token'               => 'durable-page-token',
							'instagram_business_account' => array(
								'id'       => $GLOBALS['ko_divi_insta_graph_exchange_match_id'],
								'username' => 'example',
							),
						),
					),
				)
			),
		);
	}

	if ( false !== strpos( $url, '/2002/media?' ) ) {
		if ( 'Bearer durable-page-token' !== ( $args['headers']['Authorization'] ?? '' ) ) {
			return new WP_Error( 'missing_page_authorization', 'Missing Page authorization.' );
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'data' => array() ) ),
		);
	}

	return new WP_Error( 'unexpected_url', 'Unexpected URL.' );
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-api.php';

$class = \KO\DiviInstaModuleForGraphAPI\Instagram_API::class;

if ( ! $class::has_exchange_credentials()
	|| ! $class::uses_app_id_constant()
	|| ! $class::uses_app_secret_constant()
) {
	throw new RuntimeException( 'Secure exchange constants were not detected.' );
}

$page_token = $class::create_durable_page_token( 'short-user-token' );

if ( is_wp_error( $page_token ) || 'durable-page-token' !== $page_token ) {
	throw new RuntimeException( 'A valid User token did not produce the expected Page token.' );
}

$saved_settings = get_option( $class::OPTION_KEY, array() );
$saved_payload  = wp_json_encode( $GLOBALS['ko_divi_insta_graph_exchange_options'] );

if ( 'existing-page-token' !== ( $saved_settings['access_token'] ?? '' )
	|| false !== strpos( $saved_payload, 'short-user-token' )
	|| false !== strpos( $saved_payload, 'long-user-token' )
	|| false !== strpos( $saved_payload, 'durable-page-token' )
) {
	throw new RuntimeException( 'The API exchange method persisted a submitted or generated token.' );
}

if ( 3 !== count( $GLOBALS['ko_divi_insta_graph_exchange_requests'] ) ) {
	throw new RuntimeException( 'The assisted exchange made an unexpected number of Meta requests.' );
}

foreach ( array_slice( $GLOBALS['ko_divi_insta_graph_exchange_requests'], 1 ) as $request ) {
	if ( false !== strpos( $request['url'], 'long-user-token' )
		|| false !== strpos( $request['url'], 'durable-page-token' )
	) {
		throw new RuntimeException( 'A bearer token leaked into a Page lookup or validation URL.' );
	}
}

$GLOBALS['ko_divi_insta_graph_exchange_requests'] = array();
$GLOBALS['ko_divi_insta_graph_exchange_paginate'] = true;
$paginated_page_token = $class::create_durable_page_token( 'short-user-token' );

if ( is_wp_error( $paginated_page_token ) || 'durable-page-token' !== $paginated_page_token ) {
	throw new RuntimeException( 'A matching Page on the second result page was not found.' );
}

$page_lookup_requests = array_values(
	array_filter(
		$GLOBALS['ko_divi_insta_graph_exchange_requests'],
		static function ( $request ) {
			return false !== strpos( $request['url'], '/me/accounts?' );
		}
	)
);

if ( 2 !== count( $page_lookup_requests )
	|| false === strpos( $page_lookup_requests[1]['url'], 'after=second-page-cursor' )
	|| false !== strpos( $page_lookup_requests[1]['url'], 'long-user-token' )
) {
	throw new RuntimeException( 'The bounded Page lookup did not follow the safe cursor path.' );
}

$GLOBALS['ko_divi_insta_graph_exchange_paginate'] = false;
$GLOBALS['ko_divi_insta_graph_exchange_match_id'] = '9999';
$mismatch = $class::create_durable_page_token( 'short-user-token' );

if ( ! is_wp_error( $mismatch ) ) {
	throw new RuntimeException( 'An unrelated Instagram account produced a Page token.' );
}

$safe_error = wp_json_encode( $mismatch );

foreach ( array( 'short-user-token', 'long-user-token', 'durable-page-token', 'test-app-secret' ) as $secret ) {
	if ( false !== strpos( $safe_error, $secret ) ) {
		throw new RuntimeException( 'A secret leaked into an assisted exchange error.' );
	}
}

echo "Assisted token exchange passed.\n";
