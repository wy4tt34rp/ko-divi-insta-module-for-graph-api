<?php
/**
 * Responsive navigation-arrow setting regression test.
 *
 * Run with: php tests/test-responsive-arrows.php
 */

namespace ET\Builder\Framework\DependencyManagement\Interfaces {
	interface DependencyInterface {
	}
}

namespace {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );

	require_once dirname( __DIR__ ) . '/includes/class-ko-divi-insta-graph-module.php';

	$reflection = new \ReflectionClass( \KO\DiviInstaModuleForGraphAPI\Instagram_Feed_Module::class );
	$method     = $reflection->getMethod( 'responsive_toggle_values' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	$cases = array(
		'missing setting defaults on' => array(
			'attrs'    => array(),
			'expected' => array(
				'desktop' => 'on',
				'tablet'  => 'on',
				'phone'   => 'on',
			),
		),
		'desktop value cascades'      => array(
			'attrs'    => array(
				'feedOptions' => array(
					'advanced' => array(
						'showArrows' => array(
							'desktop' => array( 'value' => 'off' ),
						),
					),
				),
			),
			'expected' => array(
				'desktop' => 'off',
				'tablet'  => 'off',
				'phone'   => 'off',
			),
		),
		'phone inherits tablet'       => array(
			'attrs'    => array(
				'feedOptions' => array(
					'advanced' => array(
						'showArrows' => array(
							'desktop' => array( 'value' => 'on' ),
							'tablet'  => array( 'value' => 'off' ),
						),
					),
				),
			),
			'expected' => array(
				'desktop' => 'on',
				'tablet'  => 'off',
				'phone'   => 'off',
			),
		),
		'explicit device values remain' => array(
			'attrs'    => array(
				'feedOptions' => array(
					'advanced' => array(
						'showArrows' => array(
							'desktop' => array( 'value' => 'on' ),
							'tablet'  => array( 'value' => 'off' ),
							'phone'   => array( 'value' => 'on' ),
						),
					),
				),
			),
			'expected' => array(
				'desktop' => 'on',
				'tablet'  => 'off',
				'phone'   => 'on',
			),
		),
	);

	foreach ( $cases as $label => $case ) {
		$actual = $method->invoke(
			null,
			$case['attrs'],
			array( 'feedOptions', 'advanced', 'showArrows' ),
			true
		);

		if ( $actual !== $case['expected'] ) {
			fwrite(
				STDERR,
				sprintf(
					"%s failed.\nExpected: %s\nActual: %s\n",
					$label,
					var_export( $case['expected'], true ),
					var_export( $actual, true )
				)
			);
			exit( 1 );
		}
	}

	echo "Responsive navigation-arrow setting regression test passed.\n";
}
