<?php
/**
 * Natural-height Instagram media regression test.
 *
 * Run with: php tests/test-natural-media.php
 */

namespace {
	$root       = dirname( __DIR__ );
	$source     = json_decode(
		file_get_contents( $root . '/src/components/instagram-feed/module.json' ),
		true
	);
	$built      = json_decode(
		file_get_contents( $root . '/modules-json/instagram-feed/module.json' ),
		true
	);
	$module_php = file_get_contents( $root . '/includes/class-ko-divi-insta-graph-module.php' );
	$builder    = file_get_contents( $root . '/src/index.jsx' );
	$bundle     = file_get_contents( $root . '/assets/js/ko-divi-insta-module-for-graph-api-builder.js' );
	$css        = file_get_contents( $root . '/assets/css/ko-divi-insta-module-for-graph-api.css' );
	$layout     = $source['attributes']['layoutOptions'] ?? array();
	$default    = $layout['default']['advanced']['aspectRatio']['desktop']['value'] ?? '';
	$options    = $layout['settings']['advanced']['aspectRatio']['item']['component']['props']['options'] ?? array();

	if ( 'portrait' !== $default
		|| 'Natural / Fit Width' !== ( $options['natural']['label'] ?? '' )
		|| array_keys( $options ) !== array( 'portrait', 'four-five', 'square', 'landscape', 'natural' )
		|| $source !== $built
	) {
		fwrite( STDERR, "Natural media metadata or backward-compatible defaults are incomplete.\n" );
		exit( 1 );
	}

	foreach ( array( $module_php, $builder, $bundle ) as $implementation ) {
		if ( false === strpos( $implementation, 'natural' ) ) {
			fwrite( STDERR, "Natural media mode is missing from a render path.\n" );
			exit( 1 );
		}
	}

	$natural_media_rule = '/\\.ko_divi_insta_graph__feed--natural \\.ko_divi_insta_graph__media\\s*\\{[^}]*aspect-ratio:\\s*auto;/s';
	$natural_image_rule = '/\\.ko_divi_insta_graph__feed--natural \\.ko_divi_insta_graph__media img\\s*\\{[^}]*width:\\s*100%;[^}]*height:\\s*auto;[^}]*object-fit:\\s*contain;/s';
	$natural_zoom_rule  = '/\\.ko_divi_insta_graph__feed--natural[^}]*\\.ko_divi_insta_graph__media img\\s*\\{[^}]*transform:\\s*none;/s';

	if ( ! preg_match( $natural_media_rule, $css )
		|| ! preg_match( $natural_image_rule, $css )
		|| ! preg_match( $natural_zoom_rule, $css )
	) {
		fwrite( STDERR, "Natural media CSS must fit card width without fixed-ratio clipping or zoom cropping.\n" );
		exit( 1 );
	}

	echo "Natural-height Instagram media regression test passed.\n";
}
