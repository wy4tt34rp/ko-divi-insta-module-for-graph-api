<?php
/**
 * Fixed-ratio Instagram image-fit regression test.
 *
 * Run with: php tests/test-media-fit.php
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
	$default    = $layout['default']['advanced']['imageFit']['desktop']['value'] ?? '';
	$setting    = $layout['settings']['advanced']['imageFit']['item'] ?? array();
	$options    = $setting['component']['props']['options'] ?? array();

	if ( 'cover' !== $default
		|| 'Image Fit' !== ( $setting['label'] ?? '' )
		|| 'Crop to Fill' !== ( $options['cover']['label'] ?? '' )
		|| 'Fit Entire Image' !== ( $options['contain']['label'] ?? '' )
		|| array_keys( $options ) !== array( 'cover', 'contain' )
		|| 'cover' !== ( $setting['component']['props']['defaultValue'] ?? '' )
		|| $source !== $built
	) {
		fwrite( STDERR, "Image-fit metadata or upgrade-safe defaults are incomplete.\n" );
		exit( 1 );
	}

	if ( false === strpos( $module_php, "array( 'cover', 'contain' )" )
		|| false === strpos( $module_php, "? \$image_fit : 'cover'" )
		|| false === strpos( $module_php, 'ko_divi_insta_graph__feed--fit-%4$s' )
		|| false === strpos( $builder, "const validImageFits = ['cover', 'contain'];" )
		|| false === strpos( $builder, "? requestedImageFit : 'cover'" )
		|| false === strpos( $builder, 'ko_divi_insta_graph__feed--fit-${imageFit}' )
		|| false === strpos( $bundle, 'ko_divi_insta_graph__feed--fit-' )
	) {
		fwrite( STDERR, "Image-fit validation or render classes are missing from a render path.\n" );
		exit( 1 );
	}

	$contain_rule = '/\.ko_divi_insta_graph__feed--fit-contain:not\(\.ko_divi_insta_graph__feed--natural\) \.ko_divi_insta_graph__media img\s*\{[^}]*object-fit:\s*contain;/s';
	$zoom_rule    = '/\.ko_divi_insta_graph__feed--fit-contain[^}]*\.ko_divi_insta_graph__media img,\s*\.ko_divi_insta_graph__feed--fit-contain[^}]*\.ko_divi_insta_graph__media img\s*\{[^}]*transform:\s*none;/s';
	$natural_rule = '/\.ko_divi_insta_graph__feed--natural \.ko_divi_insta_graph__media\s*\{[^}]*aspect-ratio:\s*auto;/s';

	if ( ! preg_match( $contain_rule, $css )
		|| ! preg_match( $zoom_rule, $css )
		|| ! preg_match( $natural_rule, $css )
	) {
		fwrite( STDERR, "Fit Entire Image must preserve fixed card ratios, disable zoom cropping, and leave Natural mode intact.\n" );
		exit( 1 );
	}

	echo "Fixed-ratio Instagram image-fit regression test passed.\n";
}
