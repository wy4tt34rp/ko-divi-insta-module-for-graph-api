<?php
/**
 * Plugin Name:       KO: Divi Insta Module for Graph API
 * Description:       Adds a native Divi 5 Instagram feed module with secure server-side Meta Graph API access.
 * Version:           1.6.0
 * Author:            KO
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ko-divi-insta-module-for-graph-api
 * Domain Path:       /languages
 * Requires at least: 6.8
 * Requires PHP:      7.4
 *
 * @package KODiviInstaModuleForGraphAPI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KO_DIVI_INSTA_GRAPH_VERSION', '1.6.0' );
define( 'KO_DIVI_INSTA_GRAPH_FILE', __FILE__ );
define( 'KO_DIVI_INSTA_GRAPH_DIR', plugin_dir_path( __FILE__ ) );
define( 'KO_DIVI_INSTA_GRAPH_PATH', KO_DIVI_INSTA_GRAPH_DIR );
define( 'KO_DIVI_INSTA_GRAPH_URL', plugin_dir_url( __FILE__ ) );
define( 'KO_DIVI_INSTA_GRAPH_MODULE_JSON_PATH', KO_DIVI_INSTA_GRAPH_DIR . 'modules-json/' );

require_once KO_DIVI_INSTA_GRAPH_DIR . 'includes/class-ko-divi-insta-graph-api.php';

if ( is_admin() ) {
	require_once KO_DIVI_INSTA_GRAPH_DIR . 'includes/class-ko-divi-insta-graph-admin.php';
	\KO\DiviInstaModuleForGraphAPI\Instagram_Admin::init();
}

/**
 * Add the module to Divi 5's dependency tree.
 *
 * @param object $dependency_tree Divi dependency tree.
 * @return void
 */
function ko_divi_insta_graph_register_dependencies( $dependency_tree ) {
	require_once KO_DIVI_INSTA_GRAPH_DIR . 'includes/class-ko-divi-insta-graph-module.php';

	$dependency_tree->add_dependency(
		new \KO\DiviInstaModuleForGraphAPI\Instagram_Feed_Module()
	);
}
add_action( 'divi_module_library_modules_dependency_tree', 'ko_divi_insta_graph_register_dependencies' );

/**
 * Enqueue the feed styles on Divi 5 front-end requests.
 *
 * @return void
 */
function ko_divi_insta_graph_enqueue_frontend_assets() {
	if ( ! function_exists( 'et_builder_d5_enabled' ) || ! et_builder_d5_enabled() ) {
		return;
	}

	wp_enqueue_style(
		'ko-divi-insta-module-for-graph-api',
		KO_DIVI_INSTA_GRAPH_URL . 'assets/css/ko-divi-insta-module-for-graph-api.css',
		array(),
		KO_DIVI_INSTA_GRAPH_VERSION
	);

	if ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
		return;
	}

	wp_enqueue_script(
		'ko-divi-insta-module-for-graph-api-frontend',
		KO_DIVI_INSTA_GRAPH_URL . 'assets/js/ko-divi-insta-module-for-graph-api-frontend.js',
		array(),
		KO_DIVI_INSTA_GRAPH_VERSION,
		true
	);
	wp_script_add_data(
		'ko-divi-insta-module-for-graph-api-frontend',
		'strategy',
		'defer'
	);
}
add_action( 'wp_enqueue_scripts', 'ko_divi_insta_graph_enqueue_frontend_assets' );

/**
 * Register Visual Builder JavaScript and shared styles in the builder app.
 *
 * @return void
 */
function ko_divi_insta_graph_enqueue_builder_assets() {
	if ( ! function_exists( 'et_builder_d5_enabled' ) || ! et_builder_d5_enabled() ) {
		return;
	}

	if ( ! function_exists( 'et_core_is_fb_enabled' ) || ! et_core_is_fb_enabled() ) {
		return;
	}

	\ET\Builder\VisualBuilder\Assets\PackageBuildManager::register_package_build(
		array(
			'name'    => 'ko-divi-insta-module-for-graph-api-builder',
			'version' => KO_DIVI_INSTA_GRAPH_VERSION,
			'script'  => array(
				'src'                => KO_DIVI_INSTA_GRAPH_URL . 'assets/js/ko-divi-insta-module-for-graph-api-builder.js',
				'deps'               => array(
					'react',
					'divi-module-library',
					'divi-vendor-wp-hooks',
				),
				'enqueue_top_window' => false,
				'enqueue_app_window' => true,
			),
		)
	);

	\ET\Builder\VisualBuilder\Assets\PackageBuildManager::register_package_build(
		array(
			'name'    => 'ko-divi-insta-module-for-graph-api-builder-style',
			'version' => KO_DIVI_INSTA_GRAPH_VERSION,
			'style'   => array(
				'src'                => KO_DIVI_INSTA_GRAPH_URL . 'assets/css/ko-divi-insta-module-for-graph-api.css',
				'deps'               => array(),
				'enqueue_top_window' => false,
				'enqueue_app_window' => true,
			),
		)
	);
}
add_action( 'divi_visual_builder_assets_before_enqueue_scripts', 'ko_divi_insta_graph_enqueue_builder_assets' );

/**
 * Register the authenticated Visual Builder preview endpoint.
 *
 * @return void
 */
function ko_divi_insta_graph_register_rest_route() {
	register_rest_route(
		'ko-divi-insta-graph/v1',
		'/feed',
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => 'ko_divi_insta_graph_rest_feed',
			'permission_callback' => static function() {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'limit' => array(
					'default'           => 3,
					'sanitize_callback' => 'absint',
					'validate_callback' => static function( $value ) {
						$value = absint( $value );
						return $value >= 1 && $value <= 12;
					},
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'ko_divi_insta_graph_register_rest_route' );

/**
 * Return normalized public feed data to authenticated editors.
 *
 * @param \WP_REST_Request $request REST request.
 * @return \WP_REST_Response
 */
function ko_divi_insta_graph_rest_feed( \WP_REST_Request $request ) {
	$limit  = max( 1, min( 12, absint( $request->get_param( 'limit' ) ) ) );
	$result = \KO\DiviInstaModuleForGraphAPI\Instagram_API::get_feed( $limit );

	if ( is_wp_error( $result ) ) {
		return new \WP_REST_Response(
			array(
				'items'   => array(),
				'message' => __( 'The Instagram preview is not available. Check the connection under Settings > KO: Divi Insta Module for Graph API.', 'ko-divi-insta-module-for-graph-api' ),
			),
			200
		);
	}

	$items = array_map(
		static function( $item ) {
			return array(
				'id'         => isset( $item['id'] ) ? (string) $item['id'] : '',
				'caption'    => isset( $item['caption'] ) ? (string) $item['caption'] : '',
				'media_type' => isset( $item['media_type'] ) ? (string) $item['media_type'] : '',
				'image_url'  => isset( $item['image_url'] ) ? (string) $item['image_url'] : '',
				'permalink'  => isset( $item['permalink'] ) ? (string) $item['permalink'] : '',
				'timestamp'  => isset( $item['timestamp'] ) ? (string) $item['timestamp'] : '',
			);
		},
		$result['items'] ?? array()
	);

	return new \WP_REST_Response(
		array(
			'items' => $items,
			'stale' => ! empty( $result['stale'] ),
		),
		200
	);
}

/**
 * Create the non-autoloaded settings option on activation.
 *
 * @return void
 */
function ko_divi_insta_graph_activate() {
	\KO\DiviInstaModuleForGraphAPI\Instagram_API::ensure_option_exists();
	ko_divi_insta_graph_schedule_health_check();
}
register_activation_hook( __FILE__, 'ko_divi_insta_graph_activate' );

/**
 * Ensure WordPress checks the token once per day.
 *
 * @return void
 */
function ko_divi_insta_graph_schedule_health_check() {
	if ( ! wp_next_scheduled( 'ko_divi_insta_graph_daily_health_check' ) ) {
		wp_schedule_event(
			time() + HOUR_IN_SECONDS,
			'daily',
			'ko_divi_insta_graph_daily_health_check'
		);
	}
}
add_action( 'init', 'ko_divi_insta_graph_schedule_health_check' );

/**
 * Run a fresh server-side Graph request for token health.
 *
 * @return void
 */
function ko_divi_insta_graph_run_health_check() {
	\KO\DiviInstaModuleForGraphAPI\Instagram_API::get_feed( 1, true );
	\KO\DiviInstaModuleForGraphAPI\Instagram_API::evaluate_stored_expiration();
}
add_action( 'ko_divi_insta_graph_daily_health_check', 'ko_divi_insta_graph_run_health_check' );

/**
 * Remove the health-check event when the plugin is deactivated.
 *
 * @return void
 */
function ko_divi_insta_graph_deactivate() {
	wp_clear_scheduled_hook( 'ko_divi_insta_graph_daily_health_check' );
}
register_deactivation_hook( __FILE__, 'ko_divi_insta_graph_deactivate' );

/**
 * Load translations.
 *
 * @return void
 */
function ko_divi_insta_graph_load_textdomain() {
	load_plugin_textdomain(
		'ko-divi-insta-module-for-graph-api',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);
}
add_action( 'init', 'ko_divi_insta_graph_load_textdomain' );

/**
 * Explain the missing Divi dependency without breaking WordPress.
 *
 * @return void
 */
function ko_divi_insta_graph_divi_notice() {
	if ( ! current_user_can( 'activate_plugins' ) || function_exists( 'et_builder_d5_enabled' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html__( 'KO: Divi Insta Module for Graph API is active, but its module requires Divi 5.', 'ko-divi-insta-module-for-graph-api' )
	);
}
add_action( 'admin_notices', 'ko_divi_insta_graph_divi_notice' );
