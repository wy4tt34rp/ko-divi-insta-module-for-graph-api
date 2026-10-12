<?php
/**
 * Native Divi 5 Instagram feed module.
 *
 * @package KODiviInstaModuleForGraphAPI
 */

namespace KO\DiviInstaModuleForGraphAPI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ET\Builder\Framework\DependencyManagement\Interfaces\DependencyInterface;
use ET\Builder\FrontEnd\BlockParser\BlockParserStore;
use ET\Builder\FrontEnd\Module\Style;
use ET\Builder\Packages\Module\Module;
use ET\Builder\Packages\Module\Options\Element\ElementClassnames;
use ET\Builder\Packages\Module\Options\Element\ElementComponents;
use ET\Builder\Packages\ModuleLibrary\ModuleRegistration;

/**
 * Registers and renders the KO: Divi Insta Module for Graph API module.
 */
class Instagram_Feed_Module implements DependencyInterface {
	/**
	 * Native responsive defaults used when upgrading a module saved before
	 * breakpoint-aware card controls were introduced.
	 */
	private const DEFAULT_FULL_CARDS = array(
		'desktop'    => array( 'value' => '2' ),
		'widescreen' => array( 'value' => '3' ),
		'ultraWide'  => array( 'value' => '3' ),
		'tabletWide' => array( 'value' => '2' ),
		'tablet'     => array( 'value' => '2' ),
		'phoneWide'  => array( 'value' => '1' ),
		'phone'      => array( 'value' => '1' ),
	);

	/**
	 * Responsive next-card-preview defaults for upgraded modules.
	 */
	private const DEFAULT_CARD_PEEK = array(
		'desktop'    => array( 'value' => '0.28' ),
		'widescreen' => array( 'value' => '0' ),
		'ultraWide'  => array( 'value' => '0' ),
		'tabletWide' => array( 'value' => '0.28' ),
		'tablet'     => array( 'value' => '0.28' ),
		'phoneWide'  => array( 'value' => '0.28' ),
		'phone'      => array( 'value' => '0.28' ),
	);

	/**
	 * Keep the established compact preview geometry for upgraded modules.
	 */
	private const DEFAULT_FILL_PREVIEW_WIDTH = array(
		'desktop' => array( 'value' => 'off' ),
	);

	/**
	 * Arrow visibility inherits from one enabled desktop default.
	 */
	private const DEFAULT_SHOW_ARROWS = array(
		'desktop' => array( 'value' => 'on' ),
	);

	/**
	 * Load the module after WordPress initializes.
	 *
	 * @return void
	 */
	public function load() {
		add_action( 'init', array( self::class, 'register_module' ) );
	}

	/**
	 * Register the generated Divi module metadata.
	 *
	 * @return void
	 */
	public static function register_module() {
		ModuleRegistration::register_module(
			KO_DIVI_INSTA_GRAPH_MODULE_JSON_PATH . 'instagram-feed/',
			array(
				'render_callback' => array( self::class, 'render_callback' ),
			)
		);
	}

	/**
	 * Add Divi's standard module decoration classes.
	 *
	 * @param array $args Callback arguments.
	 * @return void
	 */
	public static function module_classnames( $args ) {
		$args['classnamesInstance']->add(
			ElementClassnames::classnames(
				array(
					'attrs' => $args['attrs']['module']['decoration'] ?? array(),
				)
			)
		);
	}

	/**
	 * Add Divi interaction and transition script data.
	 *
	 * @param array $args Callback arguments.
	 * @return void
	 */
	public static function module_script_data( $args ) {
		$args['elements']->script_data(
			array(
				'attrName' => 'module',
			)
		);
	}

	/**
	 * Render standard Divi styles and the feed's responsive CSS variables.
	 *
	 * @param array $args Callback arguments.
	 * @return void
	 */
	public static function module_styles( $args ) {
		$attrs    = $args['attrs'] ?? array();
		$elements = $args['elements'];

		$custom_properties = array(
			array(
				'attr'     => 'fullCards',
				'property' => '--ko-divi-insta-graph-columns',
				'fallback' => self::DEFAULT_FULL_CARDS,
			),
			array(
				'attr'     => 'cardPeek',
				'property' => '--ko-divi-insta-graph-card-peek',
				'fallback' => self::DEFAULT_CARD_PEEK,
			),
			array(
				'attr'     => 'fillPreviewWidth',
				'property' => '--ko-divi-insta-graph-fill-preview-width',
				'fallback' => self::DEFAULT_FILL_PREVIEW_WIDTH,
			),
			array( 'attr' => 'horizontalGap', 'property' => '--ko-divi-insta-graph-horizontal-gap' ),
			array( 'attr' => 'verticalGap', 'property' => '--ko-divi-insta-graph-vertical-gap' ),
			array( 'attr' => 'cardRadius', 'property' => '--ko-divi-insta-graph-card-radius' ),
		);

		$advanced_styles = array_map(
			static function( $definition ) use ( $attrs ) {
				return array(
					'componentName' => 'divi/common',
					'props'         => array(
						'attr'     => $attrs['layoutOptions']['advanced'][ $definition['attr'] ]
							?? ( $definition['fallback'] ?? array() ),
						'property' => $definition['property'],
					),
				);
			},
			$custom_properties
		);
		$feed_advanced_styles = array(
			array(
				'componentName' => 'divi/common',
				'props'         => array(
					'attr'     => $attrs['feedOptions']['advanced']['showArrows']
						?? self::DEFAULT_SHOW_ARROWS,
					'property' => '--ko-divi-insta-graph-show-arrows',
				),
			),
		);

		Style::add(
			array(
				'id'            => $args['id'],
				'name'          => $args['name'],
				'orderIndex'    => $args['orderIndex'],
				'storeInstance' => $args['storeInstance'],
				'styles'        => array(
					$elements->style(
						array(
							'attrName'   => 'module',
							'styleProps' => array(
								'disabledOn' => array(
									'disabledModuleVisibility' => $args['settings']['disabledModuleVisibility'] ?? null,
								),
							),
						)
					),
					$elements->style(
						array(
							'attrName'   => 'layoutOptions',
							'styleProps' => array(
								'advancedStyles' => $advanced_styles,
							),
						)
					),
					$elements->style(
						array(
							'attrName'   => 'feedOptions',
							'styleProps' => array(
								'advancedStyles' => $feed_advanced_styles,
							),
						)
					),
					$elements->style( array( 'attrName' => 'caption' ) ),
				),
			)
		);
	}

	/**
	 * Read a desktop setting without errors when builder data is partial.
	 *
	 * @param array  $attrs   Module attributes.
	 * @param array  $path    Attribute path.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private static function desktop_value( $attrs, $path, $default = '' ) {
		$value = $attrs;

		foreach ( $path as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $default;
			}
			$value = $value[ $key ];
		}

		if ( is_array( $value ) && isset( $value['desktop']['value'] ) ) {
			$value = $value['desktop']['value'];
		}

		return is_scalar( $value ) ? $value : $default;
	}

	/**
	 * Read an on/off module setting.
	 *
	 * @param array $attrs   Module attributes.
	 * @param array $path    Attribute path.
	 * @param bool  $default Default value.
	 * @return bool
	 */
	private static function toggle_value( $attrs, $path, $default = false ) {
		$value = self::desktop_value( $attrs, $path, $default ? 'on' : 'off' );
		return 'on' === $value;
	}

	/**
	 * Return parent module context required by Divi.
	 *
	 * @param \WP_Block $block Current parsed block.
	 * @return array
	 */
	private static function parent_context( $block ) {
		$parent = BlockParserStore::get_parent(
			$block->parsed_block['id'],
			$block->parsed_block['storeInstance']
		);

		if ( ! is_object( $parent ) ) {
			return array(
				'attrs' => array(),
				'id'    => '',
				'name'  => '',
			);
		}

		return array(
			'attrs' => $parent->attrs ?? array(),
			'id'    => $parent->id ?? '',
			'name'  => $parent->blockName ?? '',
		);
	}

	/**
	 * Build a concise accessible link label.
	 *
	 * @param array $item Normalized Instagram item.
	 * @return string
	 */
	private static function post_label( $item ) {
		$timestamp = isset( $item['timestamp'] ) ? strtotime( (string) $item['timestamp'] ) : false;

		if ( $timestamp ) {
			return sprintf(
				/* translators: %s is the Instagram post date. */
				__( 'View Instagram post from %s', 'ko-divi-insta-module-for-graph-api' ),
				wp_date( get_option( 'date_format' ), $timestamp )
			);
		}

		return __( 'View Instagram post', 'ko-divi-insta-module-for-graph-api' );
	}

	/**
	 * Render one linked Instagram card.
	 *
	 * @param array $item          Normalized Instagram item.
	 * @param bool  $show_captions Whether captions are visible.
	 * @param bool  $new_tab       Whether links open a new tab.
	 * @param int   $position      One-based position in the feed.
	 * @param int   $total         Total number of rendered posts.
	 * @return string
	 */
	private static function render_card( $item, $show_captions, $new_tab, $position, $total ) {
		$image_url = isset( $item['image_url'] ) ? esc_url( $item['image_url'] ) : '';
		$permalink = isset( $item['permalink'] ) ? esc_url( $item['permalink'] ) : '';
		$caption   = isset( $item['caption'] ) ? (string) $item['caption'] : '';

		if ( '' === $image_url || '' === $permalink ) {
			return '';
		}

		$target = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
		$label  = self::post_label( $item );
		$media  = sprintf(
			'<span class="ko_divi_insta_graph__media"><img src="%s" alt="" loading="lazy" decoding="async"></span>',
			$image_url
		);

		$caption_html = '';
		if ( $show_captions && '' !== trim( $caption ) ) {
			$caption_html = sprintf(
				'<span class="ko_divi_insta_graph__caption">%s</span>',
				esc_html( wp_html_excerpt( trim( wp_strip_all_tags( $caption ) ), 220, '...' ) )
			);
		}

		return sprintf(
			'<a class="ko_divi_insta_graph__card" role="listitem" aria-posinset="%1$d" aria-setsize="%2$d" href="%3$s"%4$s aria-label="%5$s">%6$s%7$s</a>',
			absint( $position ),
			absint( $total ),
			$permalink,
			$target,
			esc_attr( $label ),
			$media,
			$caption_html
		);
	}

	/**
	 * Render the live feed markup or a safe status message.
	 *
	 * @param array $attrs Module attributes.
	 * @return string
	 */
	private static function render_feed( $attrs ) {
		$post_count = absint(
			self::desktop_value(
				$attrs,
				array( 'feedOptions', 'advanced', 'postCount' ),
				'6'
			)
		);
		$post_count = max( 1, min( 12, $post_count ) );

		$show_captions = self::toggle_value(
			$attrs,
			array( 'feedOptions', 'advanced', 'showCaptions' ),
			false
		);
		$new_tab       = self::toggle_value(
			$attrs,
			array( 'feedOptions', 'advanced', 'openNewTab' ),
			true
		);
		$aria_label    = self::desktop_value(
			$attrs,
			array( 'feedOptions', 'advanced', 'ariaLabel' ),
			__( 'Latest Instagram posts', 'ko-divi-insta-module-for-graph-api' )
		);
		$aspect_ratio  = self::desktop_value(
			$attrs,
			array( 'layoutOptions', 'advanced', 'aspectRatio' ),
			'portrait'
		);
		$ratios        = array( 'portrait', 'four-five', 'square', 'landscape', 'natural' );
		$aspect_ratio  = in_array( $aspect_ratio, $ratios, true ) ? $aspect_ratio : 'portrait';
		$image_fit     = self::desktop_value(
			$attrs,
			array( 'layoutOptions', 'advanced', 'imageFit' ),
			'cover'
		);
		$image_fits    = array( 'cover', 'contain' );
		$image_fit     = in_array( $image_fit, $image_fits, true ) ? $image_fit : 'cover';

		$result = Instagram_API::get_feed( $post_count );
		$items  = ! is_wp_error( $result ) && isset( $result['items'] ) && is_array( $result['items'] )
			? array_slice( $result['items'], 0, $post_count )
			: array();
		$items  = array_values(
			array_filter(
				$items,
				static function( $item ) {
					return is_array( $item )
						&& ! empty( $item['image_url'] )
						&& ! empty( $item['permalink'] );
				}
			)
		);

		if ( empty( $items ) ) {
			$message = current_user_can( 'manage_options' )
				? __( 'No Instagram media is available. Check Settings > KO: Divi Insta Module for Graph API.', 'ko-divi-insta-module-for-graph-api' )
				: __( 'Instagram posts are temporarily unavailable.', 'ko-divi-insta-module-for-graph-api' );

			return sprintf(
				'<div class="ko_divi_insta_graph__state" role="status">%s</div>',
				esc_html( $message )
			);
		}

		$cards = array();
		$total = count( $items );
		foreach ( $items as $index => $item ) {
			$card = self::render_card(
				$item,
				$show_captions,
				$new_tab,
				$index + 1,
				$total
			);

			if ( '' !== $card ) {
				$cards[] = $card;
			}
		}
		$cards    = implode( '', $cards );
		$feed_id  = wp_unique_id( 'ko-divi-insta-graph-feed-' );
		$controls = sprintf(
			'<div class="ko_divi_insta_graph__controls" hidden><button type="button" class="ko_divi_insta_graph__arrow ko_divi_insta_graph__arrow--prev" aria-label="%1$s" aria-controls="%3$s"><span class="et-pb-icon" aria-hidden="true">4</span></button><button type="button" class="ko_divi_insta_graph__arrow ko_divi_insta_graph__arrow--next" aria-label="%2$s" aria-controls="%3$s"><span class="et-pb-icon" aria-hidden="true">5</span></button></div>',
			esc_attr__( 'Previous Instagram post', 'ko-divi-insta-module-for-graph-api' ),
			esc_attr__( 'Next Instagram post', 'ko-divi-insta-module-for-graph-api' ),
			esc_attr( $feed_id )
		);

		return sprintf(
			'<div class="ko_divi_insta_graph__carousel" data-ko-divi-insta-carousel role="region" aria-roledescription="carousel" aria-label="%1$s"><div id="%2$s" class="ko_divi_insta_graph__feed ko_divi_insta_graph__feed--%3$s ko_divi_insta_graph__feed--fit-%4$s" role="list" tabindex="0">%5$s</div>%6$s<p class="ko_divi_insta_graph__status" aria-live="polite" aria-atomic="true"></p></div>',
			esc_attr( $aria_label ),
			esc_attr( $feed_id ),
			esc_attr( $aspect_ratio ),
			esc_attr( $image_fit ),
			$cards,
			$controls
		);
	}

	/**
	 * Divi front-end render callback.
	 *
	 * @param array     $attrs    Module attributes.
	 * @param string    $content  Existing child content.
	 * @param \WP_Block $block    Parsed Divi block.
	 * @param object    $elements Divi element renderer.
	 * @return string
	 */
	public static function render_callback( $attrs, $content, $block, $elements ) {
		$parent = self::parent_context( $block );

		return Module::render(
			array(
				'orderIndex'          => $block->parsed_block['orderIndex'],
				'storeInstance'       => $block->parsed_block['storeInstance'],
				'id'                  => $block->parsed_block['id'],
				'name'                => $block->block_type->name,
				'moduleCategory'      => $block->block_type->category,
				'moduleClassName'     => 'ko_divi_insta_graph',
				'attrs'               => $attrs,
				'elements'            => $elements,
				'classnamesFunction'  => array( self::class, 'module_classnames' ),
				'scriptDataComponent' => array( self::class, 'module_script_data' ),
				'stylesComponent'     => array( self::class, 'module_styles' ),
				'parentAttrs'         => $parent['attrs'],
				'parentId'            => $parent['id'],
				'parentName'          => $parent['name'],
				'children'            => ElementComponents::component(
					array(
						'attrs'         => $attrs['module']['decoration'] ?? array(),
						'id'            => $block->parsed_block['id'],
						'orderIndex'    => $block->parsed_block['orderIndex'],
						'storeInstance' => $block->parsed_block['storeInstance'],
					)
				) . self::render_feed( $attrs ),
			)
		);
	}
}
