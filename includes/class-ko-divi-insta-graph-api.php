<?php
/**
 * Server-side Instagram Graph API service.
 *
 * @package KODiviInstaModuleForGraphAPI
 */

namespace KO\DiviInstaModuleForGraphAPI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches and normalizes Instagram media without exposing credentials.
 */
final class Instagram_API {
	/**
	 * WordPress option containing the fallback connection settings.
	 */
	public const OPTION_KEY = 'ko_divi_insta_graph_settings';

	/**
	 * Non-sensitive token health state used by the admin notice.
	 */
	public const HEALTH_OPTION_KEY = 'ko_divi_insta_graph_health';

	/**
	 * Meta Graph API version used by this plugin.
	 */
	private const GRAPH_VERSION = 'v26.0';

	/**
	 * Default fresh-cache lifetime.
	 */
	private const DEFAULT_CACHE_TTL = 1800;

	/**
	 * Long fallback cache used when Meta is temporarily unavailable.
	 */
	private const STALE_CACHE_TTL = 604800;

	/**
	 * Maximum number of media records requested from Meta.
	 */
	private const API_LIMIT = 25;

	/**
	 * Maximum number of Page-list pages inspected during assisted exchange.
	 */
	private const PAGE_LOOKUP_PAGE_LIMIT = 5;

	/**
	 * Return a normalized Instagram feed.
	 *
	 * A fresh cache is used for normal requests. When Meta cannot be reached,
	 * the most recent successful response can be returned from the longer-lived
	 * fallback cache with `stale` set to true.
	 *
	 * @param int  $limit         Number of items to return.
	 * @param bool $force_refresh Whether to bypass the fresh cache.
	 * @return array{items: array<int, array<string, mixed>>, stale: bool}|\WP_Error
	 */
	public static function get_feed( int $limit = 3, bool $force_refresh = false ) {
		$limit      = max( 1, min( self::API_LIMIT, $limit ) );
		$cache_keys = self::get_cache_keys();

		if ( ! $force_refresh ) {
			$fresh = get_transient( $cache_keys['fresh'] );

			if ( self::is_cache_payload( $fresh ) ) {
				return array(
					'items' => array_slice( $fresh['items'], 0, $limit ),
					'stale' => false,
				);
			}
		}

		$stale  = get_transient( $cache_keys['stale'] );
		$result = self::request_media();

		if ( is_wp_error( $result ) ) {
			if ( self::is_cache_payload( $stale ) ) {
				return array(
					'items' => array_slice( $stale['items'], 0, $limit ),
					'stale' => true,
				);
			}

			return $result;
		}

		$payload = array(
			'items' => $result,
		);

		set_transient( $cache_keys['fresh'], $payload, self::get_cache_ttl() );
		set_transient( $cache_keys['stale'], $payload, self::STALE_CACHE_TTL );

		return array(
			'items' => array_slice( $result, 0, $limit ),
			'stale' => false,
		);
	}

	/**
	 * Delete both feed caches for the currently effective Instagram account.
	 */
	public static function clear_cache(): void {
		$cache_keys = self::get_cache_keys();

		delete_transient( $cache_keys['fresh'] );
		delete_transient( $cache_keys['stale'] );
	}

	/**
	 * Ensure the settings option is created without autoloading it.
	 */
	public static function ensure_option_exists(): void {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, array(), '', false );
		}

		if ( false === get_option( self::HEALTH_OPTION_KEY, false ) ) {
			add_option( self::HEALTH_OPTION_KEY, array(), '', false );
		}
	}

	/**
	 * Save fallback settings while preserving an existing token when blank.
	 *
	 * Constants always remain authoritative. Values submitted for settings
	 * controlled by constants are ignored.
	 *
	 * @param string $ig_user_id        Instagram Business Account ID.
	 * @param string $new_token         Replacement token, or an empty string to keep it.
	 * @param int    $cache_ttl         Fresh-cache lifetime in seconds.
	 * @param bool   $remove_saved_token Whether to remove the option-stored fallback token.
	 */
	public static function save_settings( string $ig_user_id, string $new_token, int $cache_ttl, bool $remove_saved_token = false ): void {
		$previous_user_id = self::get_user_id();
		$previous_token   = self::get_access_token();
		$settings         = self::get_saved_settings();

		if ( ! self::uses_user_id_constant() ) {
			$settings['ig_user_id'] = self::sanitize_user_id( $ig_user_id );
		}

		if ( $remove_saved_token ) {
			$settings['access_token'] = '';
		} elseif ( ! self::uses_access_token_constant() && '' !== $new_token ) {
			$settings['access_token'] = self::sanitize_token( $new_token );
		}

		$settings['cache_ttl'] = max( 60, min( DAY_IN_SECONDS, $cache_ttl ) );

		self::ensure_option_exists();
		update_option( self::OPTION_KEY, $settings, false );

		$current_user_id = self::get_user_id();
		$current_token   = self::get_access_token();

		if ( $previous_user_id !== $current_user_id || ! hash_equals( $previous_token, $current_token ) ) {
			self::mark_credentials_changed();
		}
	}

	/**
	 * Get the effective Instagram Business Account ID.
	 */
	public static function get_user_id(): string {
		if ( self::uses_user_id_constant() ) {
			$user_id = self::sanitize_user_id( (string) constant( 'KO_DIVI_INSTA_GRAPH_USER_ID' ) );

			if ( '' !== $user_id ) {
				return $user_id;
			}
		}

		$settings = self::get_saved_settings();
		$user_id  = self::sanitize_user_id( (string) $settings['ig_user_id'] );

		return $user_id;
	}

	/**
	 * Get the configured fresh-cache lifetime.
	 */
	public static function get_cache_ttl(): int {
		$settings = self::get_saved_settings();

		return max( 60, min( DAY_IN_SECONDS, absint( $settings['cache_ttl'] ) ) );
	}

	/**
	 * Whether wp-config.php supplies the access token.
	 */
	public static function uses_access_token_constant(): bool {
		return defined( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN' )
			&& '' !== self::sanitize_token( (string) constant( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN' ) );
	}

	/**
	 * Whether wp-config.php supplies the Instagram account ID.
	 */
	public static function uses_user_id_constant(): bool {
		return defined( 'KO_DIVI_INSTA_GRAPH_USER_ID' )
			&& '' !== self::sanitize_user_id( (string) constant( 'KO_DIVI_INSTA_GRAPH_USER_ID' ) );
	}

	/**
	 * Whether an option-based token exists.
	 */
	public static function has_saved_access_token(): bool {
		$settings = self::get_saved_settings();

		return '' !== self::sanitize_token( (string) $settings['access_token'] );
	}

	/**
	 * Whether wp-config.php supplies a Meta App ID.
	 */
	public static function uses_app_id_constant(): bool {
		return defined( 'KO_DIVI_INSTA_GRAPH_APP_ID' )
			&& '' !== self::sanitize_app_id( (string) constant( 'KO_DIVI_INSTA_GRAPH_APP_ID' ) );
	}

	/**
	 * Whether wp-config.php supplies a Meta App Secret.
	 */
	public static function uses_app_secret_constant(): bool {
		return defined( 'KO_DIVI_INSTA_GRAPH_APP_SECRET' )
			&& '' !== self::sanitize_app_secret( (string) constant( 'KO_DIVI_INSTA_GRAPH_APP_SECRET' ) );
	}

	/**
	 * Whether the server has both credentials needed for an assisted exchange.
	 */
	public static function has_exchange_credentials(): bool {
		return self::uses_app_id_constant() && self::uses_app_secret_constant();
	}

	/**
	 * Exchange a current User token and derive a verified durable Page token.
	 *
	 * The submitted User token and intermediate long-lived User token remain in
	 * memory only. This method does not save either value.
	 *
	 * @param string $user_token A current short-lived Meta User token.
	 * @return string|\WP_Error Verified Page token or a sanitized error.
	 */
	public static function create_durable_page_token( string $user_token ) {
		$user_token = self::sanitize_token( $user_token );
		$user_id    = self::get_user_id();

		if ( ! self::has_exchange_credentials() ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_not_configured',
				__( 'The secure Meta app credentials are not configured.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		if ( '' === $user_id ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_missing_account',
				__( 'The Instagram Business Account ID is not configured.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		if ( '' === $user_token ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_missing_user_token',
				__( 'A current Meta User token is required.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$long_lived_user_token = self::exchange_user_token( $user_token );

		if ( is_wp_error( $long_lived_user_token ) ) {
			return $long_lived_user_token;
		}

		$page_token = self::find_page_token_for_instagram_account(
			$long_lived_user_token,
			$user_id
		);

		if ( is_wp_error( $page_token ) ) {
			return $page_token;
		}

		if ( ! self::validate_page_token( $page_token, $user_id ) ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_validation_failed',
				__( 'Meta did not validate the generated Page token.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		return $page_token;
	}

	/**
	 * Inspect the effective Page token through Meta's debug-token endpoint.
	 *
	 * Meta requires the Page token in the request query and an App access token
	 * for authorization. Only normalized, non-sensitive metadata is returned or
	 * stored. A request or schema failure preserves the last successful metadata.
	 *
	 * @return array<string, bool|int|string>|\WP_Error Normalized expiration metadata or a sanitized error.
	 */
	public static function inspect_token_expiration() {
		$page_token = self::get_access_token();
		$app_id     = self::get_app_id();
		$app_secret = self::get_app_secret();

		if ( '' === $page_token || '' === $app_id || '' === $app_secret ) {
			return new \WP_Error(
				'ko_divi_insta_graph_expiration_not_configured',
				__( 'The secure credentials required for token inspection are not configured.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$url = add_query_arg(
			array(
				'input_token' => $page_token,
			),
			sprintf(
				'https://graph.facebook.com/%s/debug_token',
				self::GRAPH_VERSION
			)
		);
		$app_access_token = $app_id . '|' . $app_secret;
		$decoded          = self::request_private_graph_json( $url, $app_access_token );

		unset( $app_access_token, $app_secret, $page_token, $url );

		if ( is_wp_error( $decoded ) ) {
			self::record_expiration_inspection_failure();

			return new \WP_Error(
				'ko_divi_insta_graph_expiration_request_failed',
				__( 'Meta could not complete the token expiration inspection.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$metadata = self::normalize_expiration_response( $decoded, $app_id );
		unset( $decoded );

		if ( is_wp_error( $metadata ) ) {
			self::record_expiration_inspection_failure();

			return $metadata;
		}

		$checked_at                                  = time();
		$health                                      = self::get_health_status();
		$health['expiration_status']                 = $metadata['expiration_status'];
		$health['expiration_checked_at']             = $checked_at;
		$health['expiration_success_at']             = $checked_at;
		$health['expiration_failure_at']             = 0;
		$health['expiration_failure_count']          = 0;
		$health['token_type_status']                 = $metadata['token_type_status'];
		$health['app_id_matches']                    = $metadata['app_id_matches'];
		$health['expires_state']                     = $metadata['expires_state'];
		$health['expires_at']                        = $metadata['expires_at'];
		$health['data_access_expires_state']         = $metadata['data_access_expires_state'];
		$health['data_access_expires_at']            = $metadata['data_access_expires_at'];

		self::save_health_status( $health );

		return self::evaluate_stored_expiration();
	}

	/**
	 * Apply locally stored invalidity and expiration deadlines without a request.
	 *
	 * This method is safe for a daily health task because it performs no network
	 * introspection. Feed success remains authoritative for all conditions except
	 * a confirmed invalid token or a stored token deadline that has elapsed.
	 *
	 * @return array<string, bool|int|string> Normalized stored expiration metadata.
	 */
	public static function evaluate_stored_expiration(): array {
		$health        = self::get_health_status();
		$needs_refresh = 'invalid' === $health['expiration_status']
			|| (
				'scheduled' === $health['expires_state']
				&& $health['expires_at'] > 0
				&& $health['expires_at'] <= time()
			);

		if ( $needs_refresh && empty( $health['needs_refresh'] ) ) {
			$health['needs_refresh'] = true;
			self::save_health_status( $health );
		}

		return self::get_public_expiration_metadata( $health );
	}

	/**
	 * Return non-sensitive connection health information.
	 *
	 * @return array<string, bool|int|string>
	 */
	public static function get_health_status(): array {
		$saved = get_option( self::HEALTH_OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$health = array(
			'needs_refresh'             => ! empty( $saved['needs_refresh'] ),
			'token_saved_at'            => isset( $saved['token_saved_at'] ) ? absint( $saved['token_saved_at'] ) : 0,
			'last_checked_at'           => isset( $saved['last_checked_at'] ) ? absint( $saved['last_checked_at'] ) : 0,
			'last_success_at'           => isset( $saved['last_success_at'] ) ? absint( $saved['last_success_at'] ) : 0,
			'last_failure_at'           => isset( $saved['last_failure_at'] ) ? absint( $saved['last_failure_at'] ) : 0,
			'configuration_fingerprint' => isset( $saved['configuration_fingerprint'] )
				? substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $saved['configuration_fingerprint'] ) ), 0, 64 )
				: '',
			'expiration_status'         => self::sanitize_expiration_status( $saved['expiration_status'] ?? '' ),
			'expiration_checked_at'     => isset( $saved['expiration_checked_at'] ) ? absint( $saved['expiration_checked_at'] ) : 0,
			'expiration_success_at'     => isset( $saved['expiration_success_at'] ) ? absint( $saved['expiration_success_at'] ) : 0,
			'expiration_failure_at'     => isset( $saved['expiration_failure_at'] ) ? absint( $saved['expiration_failure_at'] ) : 0,
			'expiration_failure_count'  => isset( $saved['expiration_failure_count'] ) ? min( 1000, absint( $saved['expiration_failure_count'] ) ) : 0,
			'token_type_status'         => self::sanitize_token_type_status( $saved['token_type_status'] ?? '' ),
			'app_id_matches'            => ! empty( $saved['app_id_matches'] ),
			'expires_state'             => self::sanitize_expiration_state( $saved['expires_state'] ?? '' ),
			'expires_at'                => isset( $saved['expires_at'] ) ? absint( $saved['expires_at'] ) : 0,
			'data_access_expires_state' => self::sanitize_expiration_state( $saved['data_access_expires_state'] ?? '' ),
			'data_access_expires_at'    => isset( $saved['data_access_expires_at'] ) ? absint( $saved['data_access_expires_at'] ) : 0,
			'expiration_fingerprint'    => isset( $saved['expiration_fingerprint'] )
				? substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $saved['expiration_fingerprint'] ) ), 0, 64 )
				: '',
		);

		$current_fingerprint            = self::get_configuration_fingerprint();
		$current_expiration_fingerprint = self::get_expiration_fingerprint();
		$health_changed                 = false;

		if ( ! hash_equals( $health['configuration_fingerprint'], $current_fingerprint ) ) {
			$health['needs_refresh']            = false;
			$health['token_saved_at']           = 0;
			$health['last_checked_at']          = 0;
			$health['last_success_at']          = 0;
			$health['last_failure_at']          = 0;
			$health['configuration_fingerprint'] = $current_fingerprint;
			$health_changed                      = true;
		}

		if ( ! hash_equals( $health['expiration_fingerprint'], $current_expiration_fingerprint ) ) {
			$health                           = self::reset_expiration_metadata( $health );
			$health['expiration_fingerprint'] = $current_expiration_fingerprint;
			$health_changed                   = true;
		}

		if ( $health_changed ) {
			self::save_health_status( $health );
		}

		return $health;
	}

	/**
	 * Get settings with safe defaults.
	 *
	 * @return array{ig_user_id: string, access_token: string, cache_ttl: int}
	 */
	private static function get_saved_settings(): array {
		$saved = get_option( self::OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'ig_user_id'  => isset( $saved['ig_user_id'] ) ? (string) $saved['ig_user_id'] : '',
			'access_token' => isset( $saved['access_token'] ) ? (string) $saved['access_token'] : '',
			'cache_ttl'    => isset( $saved['cache_ttl'] ) ? absint( $saved['cache_ttl'] ) : self::DEFAULT_CACHE_TTL,
		);
	}

	/**
	 * Get the effective access token.
	 */
	private static function get_access_token(): string {
		if ( self::uses_access_token_constant() ) {
			return self::sanitize_token( (string) constant( 'KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN' ) );
		}

		$settings = self::get_saved_settings();

		return self::sanitize_token( (string) $settings['access_token'] );
	}

	/**
	 * Get the Meta App ID from secure site configuration.
	 */
	private static function get_app_id(): string {
		if ( ! self::uses_app_id_constant() ) {
			return '';
		}

		return self::sanitize_app_id( (string) constant( 'KO_DIVI_INSTA_GRAPH_APP_ID' ) );
	}

	/**
	 * Get the Meta App Secret from secure site configuration.
	 */
	private static function get_app_secret(): string {
		if ( ! self::uses_app_secret_constant() ) {
			return '';
		}

		return self::sanitize_app_secret( (string) constant( 'KO_DIVI_INSTA_GRAPH_APP_SECRET' ) );
	}

	/**
	 * Exchange a valid short-lived User token for a long-lived User token.
	 *
	 * Meta documents this as a server-side GET request. The fixed HTTPS request
	 * URL is not returned, rendered, redirected, or deliberately logged by this
	 * plugin. WordPress HTTP debugging integrations can still inspect it.
	 *
	 * @param string $user_token Current short-lived User token.
	 * @return string|\WP_Error
	 */
	private static function exchange_user_token( string $user_token ) {
		$url = add_query_arg(
			array(
				'grant_type'        => 'fb_exchange_token',
				'client_id'         => self::get_app_id(),
				'client_secret'     => self::get_app_secret(),
				'fb_exchange_token' => $user_token,
			),
			sprintf(
				'https://graph.facebook.com/%s/oauth/access_token',
				self::GRAPH_VERSION
			)
		);

		$decoded = self::request_private_graph_json( $url );

		if ( is_wp_error( $decoded ) ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_failed',
				__( 'Meta could not exchange the supplied User token.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$long_lived_token = isset( $decoded['access_token'] )
			? self::sanitize_token( (string) $decoded['access_token'] )
			: '';

		if ( '' === $long_lived_token ) {
			return new \WP_Error(
				'ko_divi_insta_graph_exchange_invalid_response',
				__( 'Meta did not return a long-lived User token.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		return $long_lived_token;
	}

	/**
	 * Find the Page token connected to the configured Instagram account.
	 *
	 * @param string $long_lived_user_token Current long-lived User token.
	 * @param string $instagram_user_id      Configured Instagram Business Account ID.
	 * @return string|\WP_Error
	 */
	private static function find_page_token_for_instagram_account( string $long_lived_user_token, string $instagram_user_id ) {
		$after        = '';
		$seen_cursors = array();

		for ( $page_number = 0; $page_number < self::PAGE_LOOKUP_PAGE_LIMIT; $page_number++ ) {
			$query = array(
				'fields' => 'id,name,access_token,instagram_business_account{id,username}',
				'limit'  => 100,
			);

			if ( '' !== $after ) {
				$query['after'] = $after;
			}

			$url = add_query_arg(
				$query,
				sprintf(
					'https://graph.facebook.com/%s/me/accounts',
					self::GRAPH_VERSION
				)
			);

			$decoded = self::request_private_graph_json( $url, $long_lived_user_token );

			if ( is_wp_error( $decoded ) || ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
				return new \WP_Error(
					'ko_divi_insta_graph_page_lookup_failed',
					__( 'Meta did not return the connected Page records.', 'ko-divi-insta-module-for-graph-api' )
				);
			}

			foreach ( $decoded['data'] as $page ) {
				if ( ! is_array( $page ) ) {
					continue;
				}

				$connected_instagram_id = isset( $page['instagram_business_account']['id'] )
					? self::sanitize_user_id( (string) $page['instagram_business_account']['id'] )
					: '';
				$page_token             = isset( $page['access_token'] )
					? self::sanitize_token( (string) $page['access_token'] )
					: '';

				if ( hash_equals( $instagram_user_id, $connected_instagram_id ) && '' !== $page_token ) {
					return $page_token;
				}
			}

			$next_cursor = '';

			if ( isset( $decoded['paging']['cursors']['after'] )
				&& is_scalar( $decoded['paging']['cursors']['after'] )
			) {
				$next_cursor = substr(
					self::sanitize_token( (string) $decoded['paging']['cursors']['after'] ),
					0,
					512
				);
			}

			if ( '' === $next_cursor ) {
				return new \WP_Error(
					'ko_divi_insta_graph_page_not_found',
					__( 'No returned Page matched the configured Instagram Business Account ID.', 'ko-divi-insta-module-for-graph-api' )
				);
			}

			if ( isset( $seen_cursors[ $next_cursor ] ) ) {
				return new \WP_Error(
					'ko_divi_insta_graph_page_lookup_failed',
					__( 'Meta returned an invalid Page-list cursor.', 'ko-divi-insta-module-for-graph-api' )
				);
			}

			$seen_cursors[ $next_cursor ] = true;
			$after                        = $next_cursor;
		}

		return new \WP_Error(
			'ko_divi_insta_graph_page_lookup_limit',
			__( 'The matching Page was not found within the bounded Page-list search.', 'ko-divi-insta-module-for-graph-api' )
		);
	}

	/**
	 * Verify that a candidate Page token can read the configured feed.
	 *
	 * @param string $page_token       Candidate durable Page token.
	 * @param string $instagram_user_id Configured Instagram Business Account ID.
	 */
	private static function validate_page_token( string $page_token, string $instagram_user_id ): bool {
		$url = add_query_arg(
			array(
				'fields' => 'id',
				'limit'  => 1,
			),
			sprintf(
				'https://graph.facebook.com/%1$s/%2$s/media',
				self::GRAPH_VERSION,
				rawurlencode( $instagram_user_id )
			)
		);

		$decoded = self::request_private_graph_json( $url, $page_token );

		return ! is_wp_error( $decoded )
			&& isset( $decoded['data'] )
			&& is_array( $decoded['data'] );
	}

	/**
	 * Make a bounded server-side Graph request without exposing credentials.
	 *
	 * @param string $url          Fixed Meta Graph API URL.
	 * @param string $bearer_token Optional token sent in the Authorization header.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function request_private_graph_json( string $url, string $bearer_token = '' ) {
		$headers = array(
			'Accept' => 'application/json',
		);

		if ( '' !== $bearer_token ) {
			$headers['Authorization'] = 'Bearer ' . self::sanitize_token( $bearer_token );
		}

		$response = wp_remote_get(
			$url,
			array(
				'headers'             => $headers,
				'timeout'             => 20,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 512 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error(
				'ko_divi_insta_graph_private_request_failed',
				__( 'Meta could not complete the secure token request.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'ko_divi_insta_graph_private_response_invalid',
				__( 'Meta returned an invalid token response.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		return $decoded;
	}

	/**
	 * Normalize a debug-token response without retaining Meta identifiers.
	 *
	 * @param array<string, mixed> $decoded         Decoded Meta response.
	 * @param string               $expected_app_id Configured numeric App ID.
	 * @return array<string, bool|int|string>|\WP_Error
	 */
	private static function normalize_expiration_response( array $decoded, string $expected_app_id ) {
		if ( ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
			return self::expiration_response_error();
		}

		$data = $decoded['data'];

		if ( ! array_key_exists( 'is_valid', $data ) || ! is_bool( $data['is_valid'] ) ) {
			return self::expiration_response_error();
		}

		$is_valid         = $data['is_valid'];
		$reported_app_id  = '';
		$reported_type    = '';
		$app_id_matches   = false;
		$token_type_state = 'unknown';

		if ( isset( $data['app_id'] ) && is_scalar( $data['app_id'] ) ) {
			$app_id_value = trim( (string) $data['app_id'] );

			if ( preg_match( '/^\d+$/', $app_id_value ) ) {
				$reported_app_id = self::sanitize_app_id( $app_id_value );
			}
		}

		if ( isset( $data['type'] ) && is_scalar( $data['type'] ) ) {
			$reported_type = strtoupper(
				substr(
					preg_replace( '/[^A-Za-z_]/', '', (string) $data['type'] ),
					0,
					32
				)
			);
		}

		if ( $is_valid && ( '' === $reported_app_id || '' === $reported_type ) ) {
			return self::expiration_response_error();
		}

		if ( '' !== $reported_app_id ) {
			$app_id_matches = hash_equals( $expected_app_id, $reported_app_id );
		}

		if ( 'PAGE' === $reported_type ) {
			$token_type_state = 'page';
		} elseif ( '' !== $reported_type ) {
			$token_type_state = 'other';
		}

		$expiration             = self::normalize_meta_expiration_field( $data, 'expires_at' );
		$data_access_expiration = self::normalize_meta_expiration_field( $data, 'data_access_expires_at' );
		$status                 = 'invalid';

		if ( $is_valid ) {
			if ( ! $app_id_matches ) {
				$status = 'app_mismatch';
			} elseif ( 'page' !== $token_type_state ) {
				$status = 'type_mismatch';
			} else {
				$status = 'valid';
			}
		}

		return array(
			'expiration_status'         => $status,
			'token_type_status'         => $token_type_state,
			'app_id_matches'            => $app_id_matches,
			'expires_state'             => $expiration['state'],
			'expires_at'                => $expiration['timestamp'],
			'data_access_expires_state' => $data_access_expiration['state'],
			'data_access_expires_at'    => $data_access_expiration['timestamp'],
		);
	}

	/**
	 * Normalize one optional Meta expiration timestamp.
	 *
	 * A returned zero explicitly means that Meta reports no scheduled
	 * expiration. A missing, negative, overflowing, or malformed value remains
	 * unknown rather than being interpreted as "never".
	 *
	 * @param array<string, mixed> $data Meta debug-token data.
	 * @param string               $key  Response field name.
	 * @return array{state: string, timestamp: int}
	 */
	private static function normalize_meta_expiration_field( array $data, string $key ): array {
		if ( ! array_key_exists( $key, $data ) || ! is_scalar( $data[ $key ] ) || is_bool( $data[ $key ] ) ) {
			return array(
				'state'     => 'unknown',
				'timestamp' => 0,
			);
		}

		$value = trim( (string) $data[ $key ] );

		if ( ! preg_match( '/^\d+$/', $value ) ) {
			return array(
				'state'     => 'unknown',
				'timestamp' => 0,
			);
		}

		$normalized_value = ltrim( $value, '0' );

		if ( '' === $normalized_value ) {
			return array(
				'state'     => 'none',
				'timestamp' => 0,
			);
		}

		$maximum = (string) PHP_INT_MAX;

		if ( strlen( $normalized_value ) > strlen( $maximum )
			|| (
				strlen( $normalized_value ) === strlen( $maximum )
				&& strcmp( $normalized_value, $maximum ) > 0
			)
		) {
			return array(
				'state'     => 'unknown',
				'timestamp' => 0,
			);
		}

		return array(
			'state'     => 'scheduled',
			'timestamp' => (int) $normalized_value,
		);
	}

	/**
	 * Return a fixed error for malformed debug-token data.
	 */
	private static function expiration_response_error(): \WP_Error {
		return new \WP_Error(
			'ko_divi_insta_graph_expiration_response_invalid',
			__( 'Meta returned an invalid token inspection response.', 'ko-divi-insta-module-for-graph-api' )
		);
	}

	/**
	 * Request media from the connected Instagram Business Account.
	 *
	 * The token is sent only in the Authorization header. It is never placed in
	 * the URL, an error object, a log message, HTML, or a REST response.
	 *
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private static function request_media() {
		$token   = self::get_access_token();
		$user_id = self::get_user_id();

		if ( '' === $token || '' === $user_id ) {
			return new \WP_Error(
				'ko_divi_insta_graph_not_configured',
				__( 'The Instagram feed is not configured.', 'ko-divi-insta-module-for-graph-api' )
			);
		}

		$url = add_query_arg(
			array(
				'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,children{id,media_type,media_url,thumbnail_url}',
				'limit'  => self::API_LIMIT,
			),
			sprintf(
				'https://graph.facebook.com/%1$s/%2$s/media',
				self::GRAPH_VERSION,
				rawurlencode( $user_id )
			)
		);

		$response = wp_remote_get(
			$url,
			array(
				'headers'             => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				'timeout'             => 15,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 2 * MB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::mark_check_failure();
			return self::public_request_error();
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );

		if ( 200 !== $status ) {
			$error_payload = json_decode( $body, true );

			if ( self::is_token_error( $status, $error_payload ) ) {
				self::mark_token_refresh_required();
			} else {
				self::mark_check_failure();
			}

			return self::public_request_error();
		}

		$decoded = json_decode( $body, true );

		if ( ! is_array( $decoded ) || ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
			self::mark_check_failure();
			return self::public_request_error();
		}

		self::mark_connection_success();

		$items = array();

		foreach ( array_slice( $decoded['data'], 0, self::API_LIMIT ) as $raw_item ) {
			if ( ! is_array( $raw_item ) ) {
				continue;
			}

			$item = self::normalize_media_item( $raw_item );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Normalize one Graph media item to the fields used by the module.
	 *
	 * @param array<string, mixed> $item Raw Graph media data.
	 * @return array<string, mixed>|null
	 */
	private static function normalize_media_item( array $item ): ?array {
		$id         = isset( $item['id'] ) ? preg_replace( '/[^0-9_]/', '', (string) $item['id'] ) : '';
		$media_type = isset( $item['media_type'] ) ? strtoupper( sanitize_key( (string) $item['media_type'] ) ) : '';

		if ( '' === $id || ! in_array( $media_type, array( 'IMAGE', 'VIDEO', 'CAROUSEL_ALBUM' ), true ) ) {
			return null;
		}

		$children = array();

		if ( isset( $item['children']['data'] ) && is_array( $item['children']['data'] ) ) {
			foreach ( $item['children']['data'] as $raw_child ) {
				if ( ! is_array( $raw_child ) ) {
					continue;
				}

				$child = self::normalize_child( $raw_child );

				if ( null !== $child ) {
					$children[] = $child;
				}
			}
		}

		$media_url     = self::sanitize_https_url( $item['media_url'] ?? '' );
		$thumbnail_url = self::sanitize_https_url( $item['thumbnail_url'] ?? '' );
		$image_url     = 'VIDEO' === $media_type && '' !== $thumbnail_url ? $thumbnail_url : $media_url;

		return array(
			'id'            => $id,
			'caption'       => isset( $item['caption'] ) ? sanitize_textarea_field( (string) $item['caption'] ) : '',
			'media_type'    => $media_type,
			'image_url'     => $image_url,
			'media_url'     => $media_url,
			'thumbnail_url' => $thumbnail_url,
			'permalink'     => self::sanitize_https_url( $item['permalink'] ?? '' ),
			'timestamp'     => isset( $item['timestamp'] ) ? sanitize_text_field( (string) $item['timestamp'] ) : '',
			'children'      => $children,
		);
	}

	/**
	 * Normalize one carousel child.
	 *
	 * @param array<string, mixed> $item Raw child media data.
	 * @return array<string, string>|null
	 */
	private static function normalize_child( array $item ): ?array {
		$id         = isset( $item['id'] ) ? preg_replace( '/[^0-9_]/', '', (string) $item['id'] ) : '';
		$media_type = isset( $item['media_type'] ) ? strtoupper( sanitize_key( (string) $item['media_type'] ) ) : '';

		if ( '' === $id || ! in_array( $media_type, array( 'IMAGE', 'VIDEO' ), true ) ) {
			return null;
		}

		return array(
			'id'            => $id,
			'media_type'    => $media_type,
			'media_url'     => self::sanitize_https_url( $item['media_url'] ?? '' ),
			'thumbnail_url' => self::sanitize_https_url( $item['thumbnail_url'] ?? '' ),
		);
	}

	/**
	 * Return a deliberately generic public error.
	 */
	private static function public_request_error(): \WP_Error {
		return new \WP_Error(
			'ko_divi_insta_graph_unavailable',
			__( 'Instagram posts are temporarily unavailable.', 'ko-divi-insta-module-for-graph-api' )
		);
	}

	/**
	 * Detect Meta responses that require a replacement access token.
	 *
	 * Meta commonly uses OAuthException code 190 when a token is expired,
	 * invalid, revoked, or otherwise no longer usable.
	 *
	 * @param int   $status  HTTP status code.
	 * @param mixed $payload Decoded Graph error response.
	 */
	private static function is_token_error( int $status, $payload ): bool {
		if ( 401 === $status ) {
			return true;
		}

		if ( ! is_array( $payload ) || ! isset( $payload['error'] ) || ! is_array( $payload['error'] ) ) {
			return false;
		}

		$code = isset( $payload['error']['code'] ) ? absint( $payload['error']['code'] ) : 0;

		return in_array( $code, array( 102, 190 ), true );
	}

	/**
	 * Record that changed credentials are awaiting verification.
	 */
	private static function mark_credentials_changed(): void {
		$health                    = self::get_health_status();
		$health['needs_refresh']   = false;
		$health['token_saved_at']  = time();
		$health['last_checked_at'] = 0;
		$health['last_success_at'] = 0;
		$health['last_failure_at'] = 0;

		self::save_health_status( $health );
	}

	/**
	 * Record a successful Meta request and clear the refresh notice.
	 */
	private static function mark_connection_success(): void {
		$health                     = self::get_health_status();
		$health['needs_refresh']    = false;
		$health['last_checked_at']  = time();
		$health['last_success_at']  = time();
		$health['last_failure_at']  = 0;

		self::save_health_status( $health );
	}

	/**
	 * Record that Meta rejected the current token.
	 */
	private static function mark_token_refresh_required(): void {
		$health                    = self::get_health_status();
		$health['needs_refresh']   = true;
		$health['last_checked_at'] = time();
		$health['last_failure_at'] = time();

		self::save_health_status( $health );
	}

	/**
	 * Record a non-authentication request failure without blaming the token.
	 */
	private static function mark_check_failure(): void {
		$health                    = self::get_health_status();
		$health['last_checked_at'] = time();

		self::save_health_status( $health );
	}

	/**
	 * Record an unavailable introspection attempt without erasing prior metadata.
	 */
	private static function record_expiration_inspection_failure(): void {
		$checked_at                              = time();
		$health                                  = self::get_health_status();
		$health['expiration_checked_at']         = $checked_at;
		$health['expiration_failure_at']         = $checked_at;
		$health['expiration_failure_count']      = min(
			1000,
			absint( $health['expiration_failure_count'] ) + 1
		);

		self::save_health_status( $health );
	}

	/**
	 * Reset only metadata tied to the token and App inspection credentials.
	 *
	 * @param array<string, mixed> $health Existing normalized health state.
	 * @return array<string, mixed>
	 */
	private static function reset_expiration_metadata( array $health ): array {
		$health['expiration_status']             = 'unknown';
		$health['expiration_checked_at']         = 0;
		$health['expiration_success_at']         = 0;
		$health['expiration_failure_at']         = 0;
		$health['expiration_failure_count']      = 0;
		$health['token_type_status']             = 'unknown';
		$health['app_id_matches']                = false;
		$health['expires_state']                 = 'unknown';
		$health['expires_at']                    = 0;
		$health['data_access_expires_state']     = 'unknown';
		$health['data_access_expires_at']        = 0;

		return $health;
	}

	/**
	 * Select the non-sensitive expiration fields exposed by public methods.
	 *
	 * @param array<string, mixed> $health Normalized health state.
	 * @return array<string, bool|int|string>
	 */
	private static function get_public_expiration_metadata( array $health ): array {
		return array(
			'needs_refresh'                 => ! empty( $health['needs_refresh'] ),
			'expiration_status'             => self::sanitize_expiration_status( $health['expiration_status'] ?? '' ),
			'expiration_checked_at'         => isset( $health['expiration_checked_at'] ) ? absint( $health['expiration_checked_at'] ) : 0,
			'expiration_success_at'         => isset( $health['expiration_success_at'] ) ? absint( $health['expiration_success_at'] ) : 0,
			'expiration_failure_at'         => isset( $health['expiration_failure_at'] ) ? absint( $health['expiration_failure_at'] ) : 0,
			'expiration_failure_count'      => isset( $health['expiration_failure_count'] ) ? min( 1000, absint( $health['expiration_failure_count'] ) ) : 0,
			'token_type_status'             => self::sanitize_token_type_status( $health['token_type_status'] ?? '' ),
			'app_id_matches'                => ! empty( $health['app_id_matches'] ),
			'expires_state'                 => self::sanitize_expiration_state( $health['expires_state'] ?? '' ),
			'expires_at'                    => isset( $health['expires_at'] ) ? absint( $health['expires_at'] ) : 0,
			'data_access_expires_state'     => self::sanitize_expiration_state( $health['data_access_expires_state'] ?? '' ),
			'data_access_expires_at'        => isset( $health['data_access_expires_at'] ) ? absint( $health['data_access_expires_at'] ) : 0,
		);
	}

	/**
	 * Save only the allowlisted non-sensitive health fields.
	 *
	 * @param array<string, mixed> $health Health values.
	 */
	private static function save_health_status( array $health ): void {
		$safe = array(
			'needs_refresh'             => ! empty( $health['needs_refresh'] ),
			'token_saved_at'            => isset( $health['token_saved_at'] ) ? absint( $health['token_saved_at'] ) : 0,
			'last_checked_at'           => isset( $health['last_checked_at'] ) ? absint( $health['last_checked_at'] ) : 0,
			'last_success_at'           => isset( $health['last_success_at'] ) ? absint( $health['last_success_at'] ) : 0,
			'last_failure_at'           => isset( $health['last_failure_at'] ) ? absint( $health['last_failure_at'] ) : 0,
			'configuration_fingerprint' => self::get_configuration_fingerprint(),
			'expiration_status'         => self::sanitize_expiration_status( $health['expiration_status'] ?? '' ),
			'expiration_checked_at'     => isset( $health['expiration_checked_at'] ) ? absint( $health['expiration_checked_at'] ) : 0,
			'expiration_success_at'     => isset( $health['expiration_success_at'] ) ? absint( $health['expiration_success_at'] ) : 0,
			'expiration_failure_at'     => isset( $health['expiration_failure_at'] ) ? absint( $health['expiration_failure_at'] ) : 0,
			'expiration_failure_count'  => isset( $health['expiration_failure_count'] ) ? min( 1000, absint( $health['expiration_failure_count'] ) ) : 0,
			'token_type_status'         => self::sanitize_token_type_status( $health['token_type_status'] ?? '' ),
			'app_id_matches'            => ! empty( $health['app_id_matches'] ),
			'expires_state'             => self::sanitize_expiration_state( $health['expires_state'] ?? '' ),
			'expires_at'                => isset( $health['expires_at'] ) ? absint( $health['expires_at'] ) : 0,
			'data_access_expires_state' => self::sanitize_expiration_state( $health['data_access_expires_state'] ?? '' ),
			'data_access_expires_at'    => isset( $health['data_access_expires_at'] ) ? absint( $health['data_access_expires_at'] ) : 0,
			'expiration_fingerprint'    => self::get_expiration_fingerprint(),
		);

		self::ensure_option_exists();
		update_option( self::HEALTH_OPTION_KEY, $safe, false );
	}

	/**
	 * Build a non-reversible signature for the effective account and token.
	 *
	 * The HMAC lets the plugin invalidate stale health after wp-config.php
	 * constants are rotated without storing either credential in health data.
	 */
	private static function get_configuration_fingerprint(): string {
		$configuration = self::get_user_id() . '|' . self::get_access_token();

		return hash_hmac( 'sha256', $configuration, wp_salt( 'auth' ) );
	}

	/**
	 * Build a non-reversible signature for introspection credentials.
	 *
	 * This is separate from feed health so App credential rotation invalidates
	 * only expiration metadata. No credential or Meta identifier is stored.
	 */
	private static function get_expiration_fingerprint(): string {
		$configuration = '';

		foreach (
			array(
				self::GRAPH_VERSION,
				self::get_user_id(),
				self::get_access_token(),
				self::get_app_id(),
				self::get_app_secret(),
			) as $value
		) {
			$configuration .= strlen( $value ) . ':' . $value . ';';
		}

		return hash_hmac( 'sha256', $configuration, wp_salt( 'auth' ) );
	}

	/**
	 * Build account-specific transient names.
	 *
	 * @return array{fresh: string, stale: string}
	 */
	private static function get_cache_keys(): array {
		$suffix = substr( md5( self::GRAPH_VERSION . '|' . self::get_user_id() ), 0, 20 );

		return array(
			'fresh' => 'ko_divi_insta_graph_f_' . $suffix,
			'stale' => 'ko_divi_insta_graph_s_' . $suffix,
		);
	}

	/**
	 * Validate a cache payload before using it.
	 *
	 * @param mixed $payload Cached value.
	 */
	private static function is_cache_payload( $payload ): bool {
		return is_array( $payload )
			&& isset( $payload['items'] )
			&& is_array( $payload['items'] );
	}

	/**
	 * Sanitize the normalized inspection outcome.
	 *
	 * @param mixed $status Candidate state.
	 */
	private static function sanitize_expiration_status( $status ): string {
		$status = strtolower( preg_replace( '/[^a-z_]/i', '', (string) $status ) );

		return in_array(
			$status,
			array( 'valid', 'invalid', 'app_mismatch', 'type_mismatch' ),
			true
		) ? $status : 'unknown';
	}

	/**
	 * Sanitize whether the inspected token is a Page token.
	 *
	 * @param mixed $status Candidate state.
	 */
	private static function sanitize_token_type_status( $status ): string {
		$status = strtolower( preg_replace( '/[^a-z]/i', '', (string) $status ) );

		return in_array( $status, array( 'page', 'other' ), true ) ? $status : 'unknown';
	}

	/**
	 * Sanitize a reported expiration state.
	 *
	 * @param mixed $state Candidate state.
	 */
	private static function sanitize_expiration_state( $state ): string {
		$state = strtolower( preg_replace( '/[^a-z]/i', '', (string) $state ) );

		return in_array( $state, array( 'none', 'scheduled' ), true ) ? $state : 'unknown';
	}

	/**
	 * Restrict a Graph URL to HTTPS.
	 *
	 * @param mixed $url Candidate URL.
	 */
	private static function sanitize_https_url( $url ): string {
		return esc_url_raw( (string) $url, array( 'https' ) );
	}

	/**
	 * Sanitize an Instagram account ID.
	 */
	private static function sanitize_user_id( string $user_id ): string {
		return substr( preg_replace( '/\D+/', '', $user_id ), 0, 32 );
	}

	/**
	 * Sanitize a numeric Meta App ID.
	 */
	private static function sanitize_app_id( string $app_id ): string {
		return substr( preg_replace( '/\D+/', '', $app_id ), 0, 32 );
	}

	/**
	 * Remove whitespace and control bytes from a Meta App Secret.
	 */
	private static function sanitize_app_secret( string $app_secret ): string {
		$app_secret = preg_replace( '/[\x00-\x20\x7F]+/', '', trim( $app_secret ) );

		return substr( (string) $app_secret, 0, 512 );
	}

	/**
	 * Remove whitespace and control bytes without transforming token characters.
	 */
	private static function sanitize_token( string $token ): string {
		$token = preg_replace( '/[\x00-\x20\x7F]+/', '', trim( $token ) );

		return substr( (string) $token, 0, 4096 );
	}
}
