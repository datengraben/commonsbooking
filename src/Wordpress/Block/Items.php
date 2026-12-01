<?php

namespace CommonsBooking\Wordpress\Block;

use CommonsBooking\View\Item;

/**
 * Dynamic block "commonsbooking/items".
 *
 * Block equivalent of the [cb_items] shortcode. Rendering is delegated to the
 * shortcode implementation so both produce identical markup.
 */
class Items {

	const NAME = 'commonsbooking/items';

	/**
	 * Registers the block from its block.json.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_block_type(
			COMMONSBOOKING_PLUGIN_DIR . 'blocks/items',
			array(
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * Maps block attributes to shortcode attributes.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return array Shortcode attributes as understood by Item::shortcode().
	 */
	public static function toShortcodeAtts( array $attributes ): array {
		$atts = array();

		if ( ! empty( $attributes['locationId'] ) ) {
			$atts['location-id'] = absint( $attributes['locationId'] );
		}
		if ( ! empty( $attributes['itemId'] ) ) {
			$atts['p'] = absint( $attributes['itemId'] );
		}
		if ( ! empty( $attributes['categorySlug'] ) ) {
			$atts['category_slug'] = sanitize_title( $attributes['categorySlug'] );
		}

		return $atts;
	}

	/**
	 * Server-side render callback.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return string
	 */
	public static function render( $attributes ): string {
		$html = Item::shortcode( self::toShortcodeAtts( (array) $attributes ) );

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}
}
