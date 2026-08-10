<?php
/**
 * Responsive navigation-arrow setting regression test.
 *
 * Run with: php tests/test-responsive-arrows.php
 */

namespace {
	$root       = dirname( __DIR__ );
	$metadata   = json_decode(
		file_get_contents( $root . '/src/components/instagram-feed/module.json' ),
		true
	);
	$module_php = file_get_contents( $root . '/includes/class-ko-divi-insta-graph-module.php' );
	$builder    = file_get_contents( $root . '/src/index.jsx' );
	$frontend   = file_get_contents( $root . '/src/frontend.js' );
	$css        = file_get_contents( $root . '/assets/css/ko-divi-insta-module-for-graph-api.css' );
	$defaults   = $metadata['attributes']['feedOptions']['default']['advanced']['showArrows'] ?? array();
	$setting    = $metadata['attributes']['feedOptions']['settings']['advanced']['showArrows']['item'] ?? array();

	if ( array( 'desktop' ) !== array_keys( $defaults )
		|| 'on' !== ( $defaults['desktop']['value'] ?? '' )
	) {
		fwrite( STDERR, "Arrow defaults must inherit from one enabled desktop value.\n" );
		exit( 1 );
	}

	if ( true !== ( $setting['features']['responsive'] ?? false )
		|| false === strpos( $module_php, '--ko-divi-insta-graph-show-arrows' )
		|| false === strpos( $builder, '--ko-divi-insta-graph-show-arrows' )
		|| false === strpos( $frontend, '--ko-divi-insta-graph-show-arrows' )
		|| false === strpos( $css, '--ko-divi-insta-graph-show-arrows: on' )
		|| false !== strpos( $module_php, 'data-ko-arrows-desktop' )
		|| false !== strpos( $builder, 'data-ko-arrows-desktop' )
		|| false !== strpos( $css, '[data-ko-arrows-desktop="off"]' )
	) {
		fwrite( STDERR, "Divi-native responsive arrow handling is incomplete.\n" );
		exit( 1 );
	}

	echo "Divi-native responsive navigation-arrow regression test passed.\n";
}
