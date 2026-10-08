<?php
/**
 * Administrator notice scope regression test.
 */

define( 'ABSPATH', __DIR__ );

$GLOBALS['ko_divi_insta_graph_test_screen'] = null;

function get_current_screen() {
	return $GLOBALS['ko_divi_insta_graph_test_screen'];
}

require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-admin.php';

$class         = \KO\DiviInstaModuleForGraphAPI\Instagram_Admin::class;
$screen_method = new ReflectionMethod( $class, 'is_settings_page' );
$scope_method  = new ReflectionMethod( $class, 'should_render_global_notice' );

if ( PHP_VERSION_ID < 80100 ) {
	$screen_method->setAccessible( true );
	$scope_method->setAccessible( true );
}

$GLOBALS['ko_divi_insta_graph_test_screen'] = (object) array(
	'id' => 'settings_page_ko-divi-insta-module-for-graph-api',
);

if ( true !== $screen_method->invoke( null ) ) {
	throw new RuntimeException( 'The plugin Settings page was not detected.' );
}

$GLOBALS['ko_divi_insta_graph_test_screen'] = (object) array( 'id' => 'plugins' );

if ( false !== $screen_method->invoke( null ) ) {
	throw new RuntimeException( 'An ordinary administrator screen was mistaken for the plugin Settings page.' );
}

$healthy = array( 'needs_refresh' => false );
$failed  = array( 'needs_refresh' => true );
$warning = array( 'type' => 'warning' );
$urgent  = array( 'type' => 'error' );

if ( true === $scope_method->invoke( null, $healthy, $warning, false )
	|| true !== $scope_method->invoke( null, $healthy, $urgent, false )
	|| true !== $scope_method->invoke( null, $failed, array(), false )
	|| true === $scope_method->invoke( null, $failed, $urgent, true )
	|| true === $scope_method->invoke( null, $healthy, array(), false )
) {
	throw new RuntimeException( 'Administrator notice visibility does not match the intended warning scope.' );
}

echo "Administrator notice scope passed.\n";
