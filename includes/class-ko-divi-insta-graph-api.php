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
	 * Return non-sensitive connection health information.
	 *
	 * @return array{needs_refresh: bool, token_saved_at: int, last_checked_at: int, last_success_at: int, last_failure_at: int, configuration_fingerprint: string}
	 */
	public static function get_health_status(): array {
		$saved = get_option( self::HEALTH_OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$health = array(
			'needs_refresh'            => ! empty( $saved['needs_refresh'] ),
			'token_saved_at'           => isset( $saved['token_saved_at'] ) ? absint( $saved['token_saved_at'] ) : 0,
			'last_checked_at'          => isset( $saved['last_checked_at'] ) ? absint( $saved['last_checked_at'] ) : 0,
			'last_success_at'          => isset( $saved['last_success_at'] ) ? absint( $saved['last_success_at'] ) : 0,
			'last_failure_at'          => isset( $saved['last_failure_at'] ) ? absint( $saved['last_failure_at'] ) : 0,
			'configuration_fingerprint' => isset( $saved['configuration_fingerprint'] )
				? substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $saved['configuration_fingerprint'] ) ), 0, 64 )
				: '',
		);

		$current_fingerprint = self::get_configuration_fingerprint();

		if ( ! hash_equals( $health['configuration_fingerprint'], $current_fingerprint ) ) {
			$health['needs_refresh']            = false;
			$health['token_saved_at']           = 0;
			$health['last_checked_at']          = 0;
			$health['last_success_at']          = 0;
			$health['last_failure_at']          = 0;
			$health['configuration_fingerprint'] = $current_fingerprint;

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
	 * Save only the allowlisted non-sensitive health fields.
	 *
	 * @param array<string, mixed> $health Health values.
	 */
	private static function save_health_status( array $health ): void {
		$safe = array(
			'needs_refresh'            => ! empty( $health['needs_refresh'] ),
			'token_saved_at'           => isset( $health['token_saved_at'] ) ? absint( $health['token_saved_at'] ) : 0,
			'last_checked_at'          => isset( $health['last_checked_at'] ) ? absint( $health['last_checked_at'] ) : 0,
			'last_success_at'          => isset( $health['last_success_at'] ) ? absint( $health['last_success_at'] ) : 0,
			'last_failure_at'          => isset( $health['last_failure_at'] ) ? absint( $health['last_failure_at'] ) : 0,
			'configuration_fingerprint' => self::get_configuration_fingerprint(),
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
