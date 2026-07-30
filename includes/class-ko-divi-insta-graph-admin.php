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
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( self::class, 'render_token_refresh_notice' ) );
		add_action( 'admin_post_ko_divi_insta_graph_save_settings', array( self::class, 'handle_save_settings' ) );
		add_action( 'admin_post_ko_divi_insta_graph_test_connection', array( self::class, 'handle_test_connection' ) );
		add_action( 'admin_post_ko_divi_insta_graph_clear_cache', array( self::class, 'handle_clear_cache' ) );
		add_action( 'admin_post_ko_divi_insta_graph_generate_page_token', array( self::class, 'handle_generate_page_token' ) );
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
	 * Load the branded presentation only on this plugin's Settings page.
	 *
	 * @param string $hook_suffix Current WordPress admin page hook.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ko-divi-insta-module-for-graph-api-admin',
			KO_DIVI_INSTA_GRAPH_URL . 'assets/css/ko-divi-insta-module-for-graph-api-admin.css',
			array(),
			KO_DIVI_INSTA_GRAPH_VERSION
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

		$token_from_constant   = Instagram_API::uses_access_token_constant();
		$id_from_constant      = Instagram_API::uses_user_id_constant();
		$has_saved_token       = Instagram_API::has_saved_access_token();
		$has_token             = $token_from_constant || $has_saved_token;
		$is_configured         = $has_token && '' !== Instagram_API::get_user_id();
		$app_credentials_ready = Instagram_API::has_exchange_credentials();
		$health                = Instagram_API::get_health_status();
		?>
		<div class="wrap ko-diig-wrap">
			<header class="ko-diig-hero">
				<a class="ko-diig-hero__brand" href="https://velaagency.com" target="_blank" rel="noopener noreferrer">
					<img
						src="<?php echo esc_url( KO_DIVI_INSTA_GRAPH_URL . 'assets/images/vela-logo-white.svg' ); ?>"
						alt="<?php esc_attr_e( 'Vela', 'ko-divi-insta-module-for-graph-api' ); ?>"
					/>
				</a>
				<div class="ko-diig-hero__content">
					<h1><?php esc_html_e( 'Instagram Graph API', 'ko-divi-insta-module-for-graph-api' ); ?></h1>
					<p><?php esc_html_e( 'Connect, verify, and maintain the Instagram feed used by the native Divi module.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
				</div>
			</header>

			<?php self::render_notice(); ?>

			<div class="ko-diig-grid">
				<?php
				self::render_connection_status_panel(
					$is_configured,
					$has_token,
					$token_from_constant,
					$has_saved_token,
					$app_credentials_ready,
					$health
				);
				self::render_connection_tools_panel();
				self::render_meta_tools_panel();
				?>
			</div>

			<?php
			self::render_settings_panel(
				$token_from_constant,
				$id_from_constant,
				$has_saved_token
			);
			self::render_token_refresh_guide(
				$token_from_constant,
				$app_credentials_ready
			);
			?>
		</div>
		<?php
	}

	/**
	 * Render the current connection state in the overview grid.
	 *
	 * @param bool                $is_configured        Whether both effective feed credentials exist.
	 * @param bool                $has_token            Whether an effective Page token exists.
	 * @param bool                $token_from_constant  Whether secure configuration supplies the Page token.
	 * @param bool                $has_saved_token      Whether WordPress stores a Page token.
	 * @param bool                $app_credentials_ready Whether secure app exchange credentials exist.
	 * @param array<string,mixed> $health               Current health state.
	 */
	private static function render_connection_status_panel(
		bool $is_configured,
		bool $has_token,
		bool $token_from_constant,
		bool $has_saved_token,
		bool $app_credentials_ready,
		array $health
	): void {
		$status_class = 'ko-diig-status';
		$status_text  = __( 'Not connected', 'ko-divi-insta-module-for-graph-api' );

		if ( $is_configured && ! empty( $health['needs_refresh'] ) ) {
			$status_class .= ' ko-diig-status--attention';
			$status_text   = __( 'Meta rejected the current token', 'ko-divi-insta-module-for-graph-api' );
		} elseif ( $is_configured && ! empty( $health['last_success_at'] ) ) {
			$status_class .= ' ko-diig-status--connected';
			$status_text   = __( 'Connected and verified', 'ko-divi-insta-module-for-graph-api' );
		} elseif ( $has_token ) {
			$status_text = __( 'Saved, awaiting verification', 'ko-divi-insta-module-for-graph-api' );
		}
		?>
		<section class="ko-diig-panel ko-diig-panel--status">
			<h2><?php esc_html_e( 'Connection status', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p class="<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></p>
			<?php
			if ( ! empty( $health['needs_refresh'] ) ) {
				echo '<p>' . esc_html__( 'Replacement or reauthorization is required to keep the feed current.', 'ko-divi-insta-module-for-graph-api' ) . '</p>';
			} elseif ( ! $is_configured ) {
				echo '<p>' . esc_html__( 'Add the numeric Instagram Business Account ID and a durable Page token to connect the feed.', 'ko-divi-insta-module-for-graph-api' ) . '</p>';
			}

			self::render_connection_details(
				$token_from_constant,
				$has_saved_token,
				$app_credentials_ready,
				$health
			);
			?>
		</section>
		<?php
	}

	/**
	 * Render connection test and cache actions.
	 */
	private static function render_connection_tools_panel(): void {
		?>
		<section class="ko-diig-panel">
			<h2><?php esc_html_e( 'Connection tools', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p><?php esc_html_e( 'Testing bypasses the fresh cache. If Meta is unavailable, the public feed can continue using the last successful cached response.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
			<div class="ko-diig-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ko_divi_insta_graph_test_connection" />
					<?php wp_nonce_field( 'ko_divi_insta_graph_test_connection' ); ?>
					<?php submit_button( __( 'Test Connection', 'ko-divi-insta-module-for-graph-api' ), 'primary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ko_divi_insta_graph_clear_cache" />
					<?php wp_nonce_field( 'ko_divi_insta_graph_clear_cache' ); ?>
					<?php submit_button( __( 'Clear Feed Cache', 'ko-divi-insta-module-for-graph-api' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</section>
		<?php
	}

	/**
	 * Render direct links to the relevant Meta tools.
	 */
	private static function render_meta_tools_panel(): void {
		?>
		<section class="ko-diig-panel">
			<h2><?php esc_html_e( 'Meta tools', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p><?php esc_html_e( 'Use the same Meta app and Facebook account throughout the token workflow.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
			<div class="ko-diig-actions">
				<a class="button" href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Meta Apps', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				<a class="button" href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Graph API Explorer', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				<a class="button" href="https://developers.facebook.com/tools/debug/accesstoken/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Access Token Debugger', 'ko-divi-insta-module-for-graph-api' ); ?></a>
			</div>
		</section>
		<?php
	}

	/**
	 * Render the persistent account, token, and cache settings.
	 *
	 * @param bool $token_from_constant Whether secure configuration supplies the Page token.
	 * @param bool $id_from_constant    Whether secure configuration supplies the account ID.
	 * @param bool $has_saved_token     Whether WordPress stores a Page token.
	 */
	private static function render_settings_panel( bool $token_from_constant, bool $id_from_constant, bool $has_saved_token ): void {
		?>
		<section class="ko-diig-panel ko-diig-settings">
			<h2><?php esc_html_e( 'Connection settings', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p><?php esc_html_e( 'The published feed uses these values only in server-side Meta Graph API requests.', 'ko-divi-insta-module-for-graph-api' ); ?></p>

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
									<p class="description"><?php esc_html_e( 'Defined by KO_DIVI_INSTA_GRAPH_USER_ID in secure site configuration.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
								<?php endif; ?>
								<p id="ko-divi-insta-graph-user-id-description" class="description">
									<?php esc_html_e( 'Enter the numeric ID from Meta, not @accountname or an Instagram profile URL.', 'ko-divi-insta-module-for-graph-api' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="ko-divi-insta-graph-access-token"><?php esc_html_e( 'Durable Page Access Token', 'ko-divi-insta-module-for-graph-api' ); ?></label>
							</th>
							<td>
								<input
									id="ko-divi-insta-graph-access-token"
									name="access_token"
									type="password"
									class="regular-text code"
									value=""
									aria-describedby="ko-divi-insta-graph-access-token-description"
									autocomplete="new-password"
									spellcheck="false"
									<?php disabled( $token_from_constant ); ?>
								/>
								<p id="ko-divi-insta-graph-access-token-description" class="description">
									<?php
									if ( $token_from_constant ) {
										esc_html_e( 'Defined by KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN in secure site configuration.', 'ko-divi-insta-module-for-graph-api' );
									} elseif ( $has_saved_token ) {
										esc_html_e( 'Stored token: ••••••••••••. Leave this field blank to keep it.', 'ko-divi-insta-module-for-graph-api' );
									} else {
										esc_html_e( 'No token is stored. Paste a verified durable Page token or use the assisted exchange below.', 'ko-divi-insta-module-for-graph-api' );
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
								<p><a href="#ko-divi-insta-graph-token-guide"><?php esc_html_e( 'View durable Page-token instructions', 'ko-divi-insta-module-for-graph-api' ); ?></a></p>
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
		</section>
		<?php
	}

	/**
	 * Render non-sensitive credential and connection timestamps.
	 *
	 * @param bool                $token_from_constant Whether secure configuration supplies the token.
	 * @param bool                $has_saved_token     Whether a token is saved in the WordPress option.
	 * @param bool                $app_credentials_ready Whether secure exchange credentials exist.
	 * @param array<string,mixed> $health              Current health state.
	 */
	private static function render_connection_details(
		bool $token_from_constant,
		bool $has_saved_token,
		bool $app_credentials_ready,
		array $health
	): void {
		$token_saved_at    = isset( $health['token_saved_at'] ) ? absint( $health['token_saved_at'] ) : 0;
		$last_success_at   = isset( $health['last_success_at'] ) ? absint( $health['last_success_at'] ) : 0;
		$last_failure_at   = isset( $health['last_failure_at'] ) ? absint( $health['last_failure_at'] ) : 0;
		$credential_source = __( 'Not configured', 'ko-divi-insta-module-for-graph-api' );

		if ( $token_from_constant ) {
			$credential_source = __( 'Secure site configuration', 'ko-divi-insta-module-for-graph-api' );
		} elseif ( $has_saved_token ) {
			$credential_source = __( 'WordPress option', 'ko-divi-insta-module-for-graph-api' );
		}
		?>
		<dl class="ko-diig-stat-list">
			<div>
				<dt><?php esc_html_e( 'Page token source', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd><?php echo esc_html( $credential_source ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'App exchange credentials', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd><?php echo esc_html( $app_credentials_ready ? __( 'Configured in wp-config.php', 'ko-divi-insta-module-for-graph-api' ) : __( 'Not configured', 'ko-divi-insta-module-for-graph-api' ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Token saved', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd><?php echo esc_html( self::format_health_time( $token_saved_at, __( 'Not recorded', 'ko-divi-insta-module-for-graph-api' ) ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Last verified', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd><?php echo esc_html( self::format_health_time( $last_success_at, __( 'Not yet verified', 'ko-divi-insta-module-for-graph-api' ) ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Current rejection', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd>
					<?php
					echo esc_html(
						! empty( $health['needs_refresh'] )
							? self::format_health_time( $last_failure_at, __( 'Time not recorded', 'ko-divi-insta-module-for-graph-api' ) )
							: __( 'None', 'ko-divi-insta-module-for-graph-api' )
					);
					?>
				</dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Token expiration check', 'ko-divi-insta-module-for-graph-api' ); ?></dt>
				<dd><?php esc_html_e( 'Not checked by this plugin. Verify with Meta Access Token Debugger; a durable Page token should show Never.', 'ko-divi-insta-module-for-graph-api' ); ?></dd>
			</div>
		</dl>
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
	 * @param bool $token_from_constant  Whether secure configuration supplies the Page token.
	 * @param bool $app_credentials_ready Whether secure exchange credentials exist.
	 */
	private static function render_token_refresh_guide( bool $token_from_constant, bool $app_credentials_ready ): void {
		$apps_url       = 'https://developers.facebook.com/apps/';
		$explorer_url   = 'https://developers.facebook.com/tools/explorer/';
		$debugger_url   = 'https://developers.facebook.com/tools/debug/accesstoken/';
		$long_lived_url = 'https://developers.facebook.com/documentation/facebook-login/guides/access-tokens/get-long-lived/';
		$accounts_query = 'me/accounts?fields=id,name,access_token,instagram_business_account';
		?>
		<section id="ko-divi-insta-graph-token-guide" class="ko-diig-panel ko-diig-guide">
			<h2><?php esc_html_e( 'Create or replace a durable Page token', 'ko-divi-insta-module-for-graph-api' ); ?></h2>
			<p><?php esc_html_e( 'A Page token created from a long-lived User token has no scheduled expiration. Meta can still invalidate it after authorization, account, role, permission, or security changes.', 'ko-divi-insta-module-for-graph-api' ); ?></p>

			<ol class="ko-diig-guide-steps">
				<li>
					<span class="ko-diig-step-number" aria-hidden="true">1</span>
					<h3><?php esc_html_e( 'Confirm the Meta app', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
					<p><?php esc_html_e( 'Open Meta Apps and confirm the app that owns the Facebook Login permissions for this connection.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
					<a href="<?php echo esc_url( $apps_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Meta Apps', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				</li>
				<li>
					<span class="ko-diig-step-number" aria-hidden="true">2</span>
					<h3><?php esc_html_e( 'Generate a User token', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
					<p><?php esc_html_e( 'In Graph API Explorer, select the same app and generate a User token with pages_show_list, instagram_basic, and pages_read_engagement.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
					<a href="<?php echo esc_url( $explorer_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Graph API Explorer', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				</li>
				<li>
					<span class="ko-diig-step-number" aria-hidden="true">3</span>
					<h3><?php esc_html_e( 'Create the Page token', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
					<?php if ( $app_credentials_ready && ! $token_from_constant ) : ?>
						<p><?php esc_html_e( 'Paste the current User token into the assisted exchange below. The plugin exchanges it, finds the matching Page, validates the feed, and saves only the Page token.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
						<a href="#ko-diig-assisted-exchange"><?php esc_html_e( 'Use assisted exchange', 'ko-divi-insta-module-for-graph-api' ); ?></a>
					<?php else : ?>
						<p><?php esc_html_e( 'Extend the User token in Access Token Debugger, then use the long-lived User token in Graph API Explorer to request the connected Page records.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
						<code><?php echo esc_html( $accounts_query ); ?></code>
					<?php endif; ?>
				</li>
				<li>
					<span class="ko-diig-step-number" aria-hidden="true">4</span>
					<h3><?php esc_html_e( 'Verify and monitor', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
					<p><?php esc_html_e( 'Confirm Type is Page, Valid is True, and Expires is Never. Save the token, test the connection, and keep the daily health warning enabled.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
					<a href="<?php echo esc_url( $debugger_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Access Token Debugger', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				</li>
			</ol>

			<div class="ko-diig-reference">
				<h3><?php esc_html_e( 'What wp-config.php enables', 'ko-divi-insta-module-for-graph-api' ); ?></h3>
				<p><?php esc_html_e( 'App credentials may be stored securely in wp-config.php. They allow the plugin to exchange a currently valid User token and create a durable Page token. They cannot create User authorization or recover from an expired or revoked login without a person reconnecting through Meta.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
				<code class="ko-diig-code">define( 'KO_DIVI_INSTA_GRAPH_APP_ID', 'your-meta-app-id' );<br />define( 'KO_DIVI_INSTA_GRAPH_APP_SECRET', 'your-meta-app-secret' );</code>
				<p>
					<a href="<?php echo esc_url( $long_lived_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read Meta\'s official long-lived token documentation', 'ko-divi-insta-module-for-graph-api' ); ?></a>
				</p>
			</div>

			<?php self::render_exchange_tool( $token_from_constant, $app_credentials_ready ); ?>
		</section>
		<?php
	}

	/**
	 * Render the one-time server-side User-token exchange.
	 *
	 * @param bool $token_from_constant  Whether secure configuration supplies the Page token.
	 * @param bool $app_credentials_ready Whether secure exchange credentials exist.
	 */
	private static function render_exchange_tool( bool $token_from_constant, bool $app_credentials_ready ): void {
		?>
		<div id="ko-diig-assisted-exchange" class="ko-diig-exchange">
			<h3><?php esc_html_e( 'Assisted server exchange', 'ko-divi-insta-module-for-graph-api' ); ?></h3>

			<?php if ( $token_from_constant ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'This site reads KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN from secure configuration. The plugin cannot replace a wp-config.php constant. Generate the Page token manually, update the constant, reload this page, and test the connection.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
				</div>
			<?php elseif ( ! $app_credentials_ready ) : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'Add KO_DIVI_INSTA_GRAPH_APP_ID and KO_DIVI_INSTA_GRAPH_APP_SECRET to wp-config.php to enable the assisted exchange. Until then, use the manual workflow above.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
				</div>
			<?php else : ?>
				<p><?php esc_html_e( 'Paste a current User token generated for the configured app. The submitted and intermediate User tokens are used only for this request and are not saved to WordPress.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ko_divi_insta_graph_generate_page_token" />
					<?php wp_nonce_field( 'ko_divi_insta_graph_generate_page_token' ); ?>
					<p>
						<label for="ko-divi-insta-graph-user-token"><?php esc_html_e( 'Current Meta User Token', 'ko-divi-insta-module-for-graph-api' ); ?></label>
						<input
							id="ko-divi-insta-graph-user-token"
							name="user_token"
							type="password"
							value=""
							aria-describedby="ko-divi-insta-graph-user-token-description"
							autocomplete="new-password"
							spellcheck="false"
							required
						/>
					</p>
					<p id="ko-divi-insta-graph-user-token-description" class="description"><?php esc_html_e( 'The plugin does not save this value to WordPress or deliberately write it to a plugin log. Meta requires the App Secret and this User token in the server-side exchange URL, so temporarily disable HTTP request debugging or logging before submitting it.', 'ko-divi-insta-module-for-graph-api' ); ?></p>
					<?php submit_button( __( 'Generate and Save Durable Page Token', 'ko-divi-insta-module-for-graph-api' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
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
	 * Exchange a one-time User token and save only the verified Page token.
	 */
	public static function handle_generate_page_token(): void {
		self::require_capability();
		check_admin_referer( 'ko_divi_insta_graph_generate_page_token' );

		if ( Instagram_API::uses_access_token_constant() ) {
			self::redirect_with_notice( 'exchange-constant-token' );
		}

		if ( ! Instagram_API::has_exchange_credentials() ) {
			self::redirect_with_notice( 'exchange-not-configured' );
		}

		if ( '' === Instagram_API::get_user_id() ) {
			self::redirect_with_notice( 'exchange-missing-account' );
		}

		$user_token = isset( $_POST['user_token'] ) && is_scalar( $_POST['user_token'] )
			? (string) wp_unslash( $_POST['user_token'] )
			: '';
		unset( $_POST['user_token'] );
		$user_token = preg_replace( '/[\x00-\x20\x7F]+/', '', trim( $user_token ) );
		$user_token = substr( (string) $user_token, 0, 4096 );

		if ( '' === $user_token ) {
			self::redirect_with_notice( 'exchange-missing-user-token' );
		}

		$lock_key = 'ko_divi_insta_graph_exchange_' . get_current_user_id();

		if ( get_transient( $lock_key ) ) {
			self::redirect_with_notice( 'exchange-busy' );
		}

		set_transient( $lock_key, 1, MINUTE_IN_SECONDS );
		$page_token = Instagram_API::create_durable_page_token( $user_token );
		unset( $user_token );
		delete_transient( $lock_key );

		if ( is_wp_error( $page_token ) ) {
			$error_notice_map = array(
				'ko_divi_insta_graph_exchange_failed'          => 'exchange-user-failed',
				'ko_divi_insta_graph_exchange_invalid_response' => 'exchange-user-response',
				'ko_divi_insta_graph_page_lookup_failed'        => 'exchange-page-lookup',
				'ko_divi_insta_graph_page_not_found'            => 'exchange-page-not-found',
				'ko_divi_insta_graph_page_lookup_limit'         => 'exchange-page-lookup-limit',
				'ko_divi_insta_graph_exchange_validation_failed' => 'exchange-validation-failed',
			);
			$error_code       = $page_token->get_error_code();
			$notice           = isset( $error_notice_map[ $error_code ] )
				? $error_notice_map[ $error_code ]
				: 'exchange-failed';
			unset( $page_token );

			self::redirect_with_notice( $notice );
		}

		Instagram_API::clear_cache();
		Instagram_API::save_settings(
			Instagram_API::get_user_id(),
			$page_token,
			Instagram_API::get_cache_ttl()
		);
		unset( $page_token );
		Instagram_API::clear_cache();

		$result = Instagram_API::get_feed( 1, true );
		$failed = is_wp_error( $result )
			|| ! is_array( $result )
			|| ! empty( $result['stale'] );

		self::redirect_with_notice( $failed ? 'exchange-saved-test-failed' : 'exchange-passed' );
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
			'saved'                      => array( 'success', __( 'Instagram settings saved. The feed cache was cleared.', 'ko-divi-insta-module-for-graph-api' ) ),
			'invalid-id'                 => array( 'error', __( 'Enter the numeric Instagram Business Account ID from Meta, not @accountname or a profile URL.', 'ko-divi-insta-module-for-graph-api' ) ),
			'test-passed'                => array( 'success', __( 'The Instagram connection succeeded.', 'ko-divi-insta-module-for-graph-api' ) ),
			'test-failed'                => array( 'error', __( 'The Instagram connection could not be verified. Check the account ID and token.', 'ko-divi-insta-module-for-graph-api' ) ),
			'cache-cleared'              => array( 'success', __( 'The Instagram feed cache was cleared.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-passed'            => array( 'success', __( 'A durable Page token was generated, saved, and verified. The submitted User token was not stored.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-saved-test-failed' => array( 'warning', __( 'A durable Page token was generated and saved, but the final feed test did not succeed. Use Test Connection before relying on it.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-failed'            => array( 'error', __( 'Meta could not generate a durable Page token. Confirm the app credentials, User token, permissions, Page role, and connected Instagram account.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-user-failed'       => array( 'error', __( 'Meta could not extend the User token. Confirm that the token is current and belongs to the configured App ID and App Secret, then try again.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-user-response'     => array( 'error', __( 'Meta did not return the expected extended User token. Verify the app and User token, then try again.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-page-lookup'       => array( 'error', __( 'Meta did not return the Facebook Page list. Confirm pages_show_list permission and Page access, then try again.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-page-not-found'    => array( 'error', __( 'No returned Facebook Page is connected to the configured Instagram Business Account ID. Confirm the Page connection and numeric ID.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-page-lookup-limit' => array( 'error', __( 'The matching Facebook Page was not found within the bounded Page search. Generate the Page token manually or reduce the Pages managed by this login.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-validation-failed' => array( 'error', __( 'The generated Page token could not read the configured Instagram media. Confirm instagram_basic, pages_read_engagement, the Page connection, and the numeric ID.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-constant-token'    => array( 'error', __( 'The Page token is controlled by KO_DIVI_INSTA_GRAPH_ACCESS_TOKEN. Update that secure configuration value manually.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-not-configured'    => array( 'error', __( 'Add the Meta App ID and App Secret constants to secure site configuration before using assisted exchange.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-missing-account'   => array( 'error', __( 'Save the numeric Instagram Business Account ID before using assisted exchange.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-missing-user-token' => array( 'error', __( 'Enter a current Meta User token before starting the assisted exchange.', 'ko-divi-insta-module-for-graph-api' ) ),
			'exchange-busy'              => array( 'warning', __( 'A token exchange is already running for this administrator. Wait a moment and try again.', 'ko-divi-insta-module-for-graph-api' ) ),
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
