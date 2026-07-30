<?php
/**
 * Capability-gated Instagram connection settings.
 *
 * @package KODiviInstaModuleForGraphAPI
 */

namespace KO\DiviInstaModuleForGraphAPI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides the Settings screen and protected admin actions.
 */
final class Instagram_Admin {
	/**
	 * Settings page slug.
	 */
	private const PAGE_SLUG = 'ko-divi-insta-module-for-graph-api';

	/**
	 * Required capability.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * Prevent duplicate hook registration.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Register the admin hooks.
	 */
	public static function init(): void {
		if ( self::$initialized ) {
			return;
		}

		self::$initialized = true;

		add_action( 'admin_init', array( self::class, 'ensure_option' ) );
		add_action( 'admin_menu', array( self::class, 'add_tools_page' ) );
		add_action( 'admin_notices', array( self::class, 'render_token_refresh_notice' ) );
		add_action( 'admin_post_ko_divi_insta_graph_save_settings', array( self::class, 'handle_save_settings' ) );
		add_action( 'admin_post_ko_divi_insta_graph_test_connection', array( self::class, 'handle_test_connection' ) );
		add_action( 'admin_post_ko_divi_insta_graph_clear_cache', array( self::class, 'handle_clear_cache' ) );
	}

	/**
	 * Create the settings option with autoload disabled.
	 */
	public static function ensure_option(): void {
		Instagram_API::ensure_option_exists();
	}

	/**
	 * Register a page under Settings.
	 */
	public static function add_tools_page(): void {
		add_options_page(
			__( 'KO: Divi Insta Module for Graph API', 'ko-divi-insta-module-for-graph-api' ),
			__( 'KO: Divi Insta Module for Graph API', 'ko-divi-insta-module-for-graph-api' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Warn administrators when Meta has rejected the configured token.
	 */
	public static function render_token_refresh_notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$health = Instagram_API::get_health_status();

		if ( empty( $health['needs_refresh'] ) ) {
			return;
		}

		$url = add_query_arg(
			array( 'page' => self::PAGE_SLUG ),
			admin_url( 'options-general.php' )
		);
		$url .= '#ko-divi-insta-graph-token-guide';

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'The Instagram access token needs attention.', 'ko-divi-insta-module-for-graph-api' ),
			esc_html__( 'Meta rejected the current access token. Use the guided replacement steps to keep the Instagram feed current.', 'ko-divi-insta-module-for-graph-api' ),
			esc_url( $url ),
			esc_html__( 'Review the token steps', 'ko-divi-insta-module-for-graph-api' )
		);
	}

	/**
	 * Render the settings and connection tools.
	 */
	public static function render_page(): void {
		self::require_capability();

		$token_from_constant = Instagram_API::uses_access_token_constant();
		$id_from_constant    = Instagram_API::uses_user_id_constant();
		$has_saved_token     = Instagram_API::has_saved_access_token();
		$has_token           = $token_from_constant || $has_saved_token;
		$is_configured       = $has_token && '' !== Instagram_API::get_user_id();
		$health              = Instagram_API::get_health_status();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'KO: Divi Insta Module for Graph API', 'ko-divi-insta-module-for-graph-api' ); ?></h1>
			<p>
				<?php esc_html_e( 'Connect the Divi module to an Instagram Business Account. Credentials are used only for server-side Graph API requests.', 'ko-divi-insta-module-for-graph-api' ); ?>
			</p>

			<?php self::render_notice(); ?>

			<p>
				<strong><?php esc_html_e( 'Connection status:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php
				if ( ! $is_configured ) {
					esc_html_e( 'Not connected.', 'ko-divi-insta-module-for-graph-api' );
				} elseif ( ! empty( $health['needs_refresh'] ) ) {
					esc_html_e( 'Meta rejected the current token. Replacement or reauthorization is required.', 'ko-divi-insta-module-for-graph-api' );
				} elseif ( ! empty( $health['last_success_at'] ) ) {
					printf(
						/* translators: %s is the localized date and time of the last successful check. */
						esc_html__( 'Last verified %s.', 'ko-divi-insta-module-for-graph-api' ),
						esc_html(
							wp_date(
								get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
								$health['last_success_at']
							)
						)
					);
				} elseif ( $has_token ) {
					esc_html_e( 'Token saved but not yet verified.', 'ko-divi-insta-module-for-graph-api' );
				}
				?>
			</p>

			<?php self::render_connection_details( $token_from_constant, $has_saved_token, $health ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ko_divi_insta_graph_save_settings" />
				<?php wp_nonce_field( 'ko_divi_insta_graph_save_settings' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="ko-divi-insta-graph-user-id"><?php esc_html_e( 'Numeric Instagram Business Account ID', 'ko-divi-insta-module-for-graph-api' ); ?></label>
							</th>
							<td>
								<input
									id="ko-divi-insta-graph-user-id"
									name="ig_user_id"
									type="text"
									inputmode="numeric"
									pattern="[0-9]+"
									title="<?php esc_attr_e( 'Enter the numeric ID from Meta, not @accountname or an Instagram profile URL.', 'ko-divi-insta-module-for-graph-api' ); ?>"
									aria-describedby="ko-divi-insta-graph-user-id-description"
									class="regular-text code"
									value="<?php echo esc_attr( Instagram_API::get_user_id() ); ?>"
									<?php disabled( $id_from_constant ); ?>
								/>
								<?php if ( $id_from_constant ) : ?>
									<p class="description"><?php esc_html_e( 'Defined by KO_DIVI_INSTA_GRAPH_USER_ID in the secure site configuration.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
								<?php endif; ?>
								<p id="ko-divi-insta-graph-user-id-description" class="description">
									<?php esc_html_e( 'Enter the numeric ID from Meta, not @accountname or an Instagram profile URL.', 'ko-divi-insta-module-for-graph-api' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="ko-divi-insta-graph-access-token"><?php esc_html_e( 'Access Token', 'ko-divi-insta-module-for-graph-api' ); ?></label>
							</th>
							<td>
								<input
									id="ko-divi-insta-graph-access-token"
									name="access_token"
									type="password"
									class="regular-text code"
									value=""
									autocomplete="new-password"
									spellcheck="false"
									<?php disabled( $token_from_constant ); ?>
								/>
								<p class="description">
									<?php
									if ( $token_from_constant ) {
										esc_html_e( 'Defined by KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN in the secure site configuration.', 'ko-divi-insta-module-for-graph-api' );
									} elseif ( $has_saved_token ) {
										esc_html_e( 'Stored token: ••••••••••••. Leave this field blank to keep it.', 'ko-divi-insta-module-for-graph-api' );
									} else {
										esc_html_e( 'No token is stored. Paste the approved long-lived token.', 'ko-divi-insta-module-for-graph-api' );
									}
									?>
								</p>
								<?php if ( $has_saved_token ) : ?>
									<p>
										<label>
											<input type="checkbox" name="remove_access_token" value="1" />
											<?php esc_html_e( 'Remove the stored fallback token when settings are saved.', 'ko-divi-insta-module-for-graph-api' ); ?>
										</label>
									</p>
									<p class="description">
										<?php esc_html_e( 'Removal takes precedence over the token field. A token defined in secure site configuration remains active.', 'ko-divi-insta-module-for-graph-api' ); ?>
									</p>
								<?php endif; ?>
								<p>
									<a href="#ko-divi-insta-graph-token-guide">
										<?php esc_html_e( 'View token replacement and durable Page-token instructions', 'ko-divi-insta-module-for-graph-api' ); ?>
									</a>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="ko-divi-insta-graph-cache-ttl"><?php esc_html_e( 'Cache Lifetime', 'ko-divi-insta-module-for-graph-api' ); ?></label>
							</th>
							<td>
								<input
									id="ko-divi-insta-graph-cache-ttl"
									name="cache_ttl"
									type="number"
									min="60"
									max="<?php echo esc_attr( (string) DAY_IN_SECONDS ); ?>"
									step="60"
									value="<?php echo esc_attr( (string) Instagram_API::get_cache_ttl() ); ?>"
									class="small-text"
								/>
								<span><?php esc_html_e( 'seconds', 'ko-divi-insta-module-for-graph-api' ); ?></span>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save Settings', 'ko-divi-insta-module-for-graph-api' ) ); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Connection Tools', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p><?php esc_html_e( 'Testing bypasses the fresh cache. If Meta is unavailable, the public feed can continue using the last successful cached response.', 'ko-divi-insta-module-for-graph-api' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
				<input type="hidden" name="action" value="ko_divi_insta_graph_test_connection" />
				<?php wp_nonce_field( 'ko_divi_insta_graph_test_connection' ); ?>
				<?php submit_button( __( 'Test Connection', 'ko-divi-insta-module-for-graph-api' ), 'secondary', 'submit', false ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
				<input type="hidden" name="action" value="ko_divi_insta_graph_clear_cache" />
				<?php wp_nonce_field( 'ko_divi_insta_graph_clear_cache' ); ?>
				<?php submit_button( __( 'Clear Feed Cache', 'ko-divi-insta-module-for-graph-api' ), 'secondary', 'submit', false ); ?>
			</form>

			<?php self::render_token_refresh_guide( $token_from_constant ); ?>
		</div>
		<?php
	}

	/**
	 * Render non-sensitive credential and connection timestamps.
	 *
	 * @param bool                $token_from_constant Whether secure configuration supplies the token.
	 * @param bool                $has_saved_token     Whether a token is saved in the WordPress option.
	 * @param array<string,mixed> $health              Current health state.
	 */
	private static function render_connection_details( bool $token_from_constant, bool $has_saved_token, array $health ): void {
		$token_saved_at   = isset( $health['token_saved_at'] ) ? absint( $health['token_saved_at'] ) : 0;
		$last_success_at  = isset( $health['last_success_at'] ) ? absint( $health['last_success_at'] ) : 0;
		$last_failure_at  = isset( $health['last_failure_at'] ) ? absint( $health['last_failure_at'] ) : 0;
		$credential_source = __( 'Not configured', 'ko-divi-insta-module-for-graph-api' );

		if ( $token_from_constant ) {
			$credential_source = __( 'Secure site configuration', 'ko-divi-insta-module-for-graph-api' );
		} elseif ( $has_saved_token ) {
			$credential_source = __( 'WordPress option', 'ko-divi-insta-module-for-graph-api' );
		}
		?>
		<ul class="ul-disc">
			<li>
				<strong><?php esc_html_e( 'Credential source:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php echo esc_html( $credential_source ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Token saved:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php echo esc_html( self::format_health_time( $token_saved_at, __( 'Not recorded', 'ko-divi-insta-module-for-graph-api' ) ) ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Last verified:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php echo esc_html( self::format_health_time( $last_success_at, __( 'Not yet verified', 'ko-divi-insta-module-for-graph-api' ) ) ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Current rejection detected:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php
				echo esc_html(
					! empty( $health['needs_refresh'] )
						? self::format_health_time( $last_failure_at, __( 'Time not recorded', 'ko-divi-insta-module-for-graph-api' ) )
						: __( 'None', 'ko-divi-insta-module-for-graph-api' )
				);
				?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Scheduled expiration:', 'ko-divi-insta-module-for-graph-api' ); ?></strong>
				<?php esc_html_e( 'Unknown to this plugin. Verify it with Meta Access Token Debugger.', 'ko-divi-insta-module-for-graph-api' ); ?>
			</li>
		</ul>
		<?php
	}

	/**
	 * Format a stored health timestamp using site-local date settings.
	 */
	private static function format_health_time( int $timestamp, string $fallback ): string {
		if ( $timestamp < 1 ) {
			return $fallback;
		}

		return wp_date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
			$timestamp
		);
	}

	/**
	 * Explain Meta's supported durable Page-token workflow.
	 *
	 * @param bool $token_from_constant Whether secure configuration supplies the token.
	 */
	private static function render_token_refresh_guide( bool $token_from_constant ): void {
		$apps_url       = 'https://developers.facebook.com/apps/';
		$explorer_url   = 'https://developers.facebook.com/tools/explorer/';
		$debugger_url   = 'https://developers.facebook.com/tools/debug/accesstoken/';
		$long_lived_url = 'https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived/';
		$accounts_query = 'me/accounts?fields=id,name,access_token,instagram_business_account';
		?>
		<hr />

		<div id="ko-divi-insta-graph-token-guide">
			<h2><?php esc_html_e( 'Replace a Token and Create a Durable Page Token', 'ko-divi-insta-module-for-graph-api' ); ?></h2>

			<?php if ( $token_from_constant ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php
						esc_html_e(
							'This site reads the active token from KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN. Replace that value in wp-config.php or the hosting secret manager, reload this page, and then test the connection. This screen cannot change a constant-backed token.',
							'ko-divi-insta-module-for-graph-api'
						);
						?>
					</p>
				</div>
			<?php else : ?>
				<p>
					<?php esc_html_e( 'After generating the replacement Page token below, paste it into the Access Token field above, save settings, and test the connection.', 'ko-divi-insta-module-for-graph-api' ); ?>
				</p>
			<?php endif; ?>

			<p>
				<?php
				esc_html_e(
					'Meta controls access-token lifetimes. The lifetime of a token copied directly from Graph API Explorer depends on how that token was generated. For a Page token with no scheduled expiration, follow Meta\'s documented workflow to generate it from a long-lived User token.',
					'ko-divi-insta-module-for-graph-api'
				);
				?>
			</p>

			<ol>
				<li>
					<?php
					printf(
						/* translators: %s is the Meta Apps dashboard link. */
						wp_kses_post( __( 'Confirm the correct app in <a href="%s" target="_blank" rel="noopener noreferrer">Meta Apps</a>.', 'ko-divi-insta-module-for-graph-api' ) ),
						esc_url( $apps_url )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s is the Graph API Explorer link. */
						wp_kses_post( __( 'Open <a href="%s" target="_blank" rel="noopener noreferrer">Graph API Explorer</a>. Select the same app and generate a <strong>User Token</strong> with <code>pages_show_list</code>, <code>instagram_basic</code>, and <code>pages_read_engagement</code>.', 'ko-divi-insta-module-for-graph-api' ) ),
						esc_url( $explorer_url )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s is the Access Token Debugger link. */
						wp_kses_post( __( 'Open the <a href="%s" target="_blank" rel="noopener noreferrer">Access Token Debugger</a>, debug the User token, and select <strong>Extend Access Token</strong>. Copy the new long-lived User token.', 'ko-divi-insta-module-for-graph-api' ) ),
						esc_url( $debugger_url )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						wp_kses_post( __( 'Return to Graph API Explorer and paste the long-lived User token into the Access Token field. Do not select a Page token from the dropdown yet. Submit this query: <code>%s</code>', 'ko-divi-insta-module-for-graph-api' ) ),
						esc_html( $accounts_query )
					);
					?>
				</li>
				<li>
					<?php esc_html_e( 'In the response, find the Facebook Page connected to the intended Instagram professional account and copy that Page record\'s access_token value.', 'ko-divi-insta-module-for-graph-api' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Debug the new Page token. Confirm Type is Page, Valid is True, and Expires is Never. Paste that Page token above, save settings, and test the connection.', 'ko-divi-insta-module-for-graph-api' ); ?>
				</li>
			</ol>

			<p>
				<?php
				printf(
					/* translators: %s is Meta's official long-lived token documentation link. */
					wp_kses_post( __( '<a href="%s" target="_blank" rel="noopener noreferrer">Read Meta\'s official long-lived token instructions</a>.', 'ko-divi-insta-module-for-graph-api' ) ),
					esc_url( $long_lived_url )
				);
				?>
			</p>

			<h3><?php esc_html_e( 'Why this plugin does not silently auto-renew', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
			<p>
				<?php
				esc_html_e(
					'Meta requires a valid User token, App ID, and App Secret for the server-side token exchange. An expired or revoked token requires an interactive Meta login again. Storing those additional credentials in WordPress would expand the security risk and still could not recover from revocation without a person. The supported durable solution is the Page token workflow above. The plugin continues checking the connection daily and warns administrators if Meta invalidates that token.',
					'ko-divi-insta-module-for-graph-api'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save settings and preserve a stored token when its field is blank.
	 */
	public static function handle_save_settings(): void {
		self::require_capability();
		check_admin_referer( 'ko_divi_insta_graph_save_settings' );

		$user_id = Instagram_API::get_user_id();

		if ( ! Instagram_API::uses_user_id_constant() ) {
			$submitted_id = isset( $_POST['ig_user_id'] ) && is_scalar( $_POST['ig_user_id'] )
				? preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['ig_user_id'] ) )
				: '';

			if ( '' === $submitted_id || strlen( $submitted_id ) > 32 ) {
				self::redirect_with_notice( 'invalid-id' );
			}

			$user_id = $submitted_id;
		}

		$new_token = '';

		if ( ! Instagram_API::uses_access_token_constant() && isset( $_POST['access_token'] ) && is_scalar( $_POST['access_token'] ) ) {
			$new_token = (string) wp_unslash( $_POST['access_token'] );
			$new_token = preg_replace( '/[\x00-\x20\x7F]+/', '', trim( $new_token ) );
			$new_token = substr( (string) $new_token, 0, 4096 );
		}

		$cache_ttl = isset( $_POST['cache_ttl'] ) && is_scalar( $_POST['cache_ttl'] )
			? absint( wp_unslash( $_POST['cache_ttl'] ) )
			: Instagram_API::get_cache_ttl();
		$remove_saved_token = isset( $_POST['remove_access_token'] )
			&& is_scalar( $_POST['remove_access_token'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['remove_access_token'] ) );

		Instagram_API::clear_cache();
		Instagram_API::save_settings( $user_id, $new_token, $cache_ttl, $remove_saved_token );
		Instagram_API::clear_cache();

		self::redirect_with_notice( 'saved' );
	}

	/**
	 * Test a fresh Graph request.
	 */
	public static function handle_test_connection(): void {
		self::require_capability();
		check_admin_referer( 'ko_divi_insta_graph_test_connection' );

		$result = Instagram_API::get_feed( 1, true );
		$failed = is_wp_error( $result )
			|| ! is_array( $result )
			|| ! empty( $result['stale'] );

		self::redirect_with_notice( $failed ? 'test-failed' : 'test-passed' );
	}

	/**
	 * Clear the fresh and fallback caches.
	 */
	public static function handle_clear_cache(): void {
		self::require_capability();
		check_admin_referer( 'ko_divi_insta_graph_clear_cache' );

		Instagram_API::clear_cache();
		self::redirect_with_notice( 'cache-cleared' );
	}

	/**
	 * Render a notice selected from a fixed allowlist.
	 */
	private static function render_notice(): void {
		$notice = isset( $_GET['ko_divi_insta_graph_notice'] ) && is_scalar( $_GET['ko_divi_insta_graph_notice'] )
			? sanitize_key( wp_unslash( $_GET['ko_divi_insta_graph_notice'] ) )
			: '';

		$notices = array(
			'saved'         => array( 'success', __( 'Instagram settings saved. The feed cache was cleared.', 'ko-divi-insta-module-for-graph-api' ) ),
			'invalid-id'    => array( 'error', __( 'Enter the numeric Instagram Business Account ID from Meta, not @accountname or a profile URL.', 'ko-divi-insta-module-for-graph-api' ) ),
			'test-passed'   => array( 'success', __( 'The Instagram connection succeeded.', 'ko-divi-insta-module-for-graph-api' ) ),
			'test-failed'   => array( 'error', __( 'The Instagram connection could not be verified. Check the account ID and token.', 'ko-divi-insta-module-for-graph-api' ) ),
			'cache-cleared' => array( 'success', __( 'The Instagram feed cache was cleared.', 'ko-divi-insta-module-for-graph-api' ) ),
		);

		if ( ! isset( $notices[ $notice ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notices[ $notice ][0] ),
			esc_html( $notices[ $notice ][1] )
		);
	}

	/**
	 * Stop requests from users without permission.
	 */
	private static function require_capability(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You are not allowed to manage the Instagram feed.', 'ko-divi-insta-module-for-graph-api' ),
				esc_html__( 'Forbidden', 'ko-divi-insta-module-for-graph-api' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Redirect back to Settings using only a fixed notice identifier.
	 */
	private static function redirect_with_notice( string $notice ): void {
		$url = add_query_arg(
			array(
				'page'             => self::PAGE_SLUG,
				'ko_divi_insta_graph_notice' => sanitize_key( $notice ),
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}
}
