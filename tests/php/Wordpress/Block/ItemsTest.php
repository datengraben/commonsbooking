<?php

namespace CommonsBooking\Tests\Wordpress\Block;

use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;
use CommonsBooking\Wordpress\Block\Items;

class ItemsTest extends CustomPostTypeTest {

	public function testBlockIsRegistered() {
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( Items::NAME ) );
	}

	public function testToShortcodeAttsMapsAndSanitizes() {
		$this->assertSame( array(), Items::toShortcodeAtts( array() ) );
		$this->assertSame(
			array(
				'location-id'   => 12,
				'p'             => 34,
				'category_slug' => 'lastenrad',
			),
			Items::toShortcodeAtts(
				array(
					'locationId'   => 12,
					'itemId'       => 34,
					'categorySlug' => 'Lastenrad',
				)
			)
		);
	}

	public function testRenderMatchesShortcode() {
		$html = render_block(
			array(
				'blockName'    => Items::NAME,
				'attrs'        => array( 'itemId' => $this->itemId ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);

		$this->assertStringContainsString( 'wp-block-commonsbooking-items', $html );
		$this->assertStringContainsString(
			\CommonsBooking\View\Item::shortcode( array( 'p' => $this->itemId ) ),
			$html
		);
	}
}
