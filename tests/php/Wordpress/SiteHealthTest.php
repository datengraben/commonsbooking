<?php

namespace CommonsBooking\Tests\Wordpress;

use CommonsBooking\Settings\Settings;
use CommonsBooking\Wordpress\SiteHealth;

class SiteHealthTest extends CustomPostTypeTest {

	public function testSectionIsRegistered() {
		$info = apply_filters( 'debug_information', [] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		$this->assertArrayHasKey( SiteHealth::SECTION, $info );
		$section = $info[ SiteHealth::SECTION ];
		$this->assertEquals( 'CommonsBooking', $section['label'] );
		$this->assertEquals( COMMONSBOOKING_VERSION . COMMONSBOOKING_VERSION_COMMENT, $section['fields']['version']['value'] );
		foreach ( $section['fields'] as $key => $field ) {
			$this->assertArrayHasKey( 'label', $field, $key );
			$this->assertArrayHasKey( 'value', $field, $key );
			$this->assertIsScalar( $field['value'], $key );
		}
	}

	public function testCounts() {
		$this->createBookableTimeFrameIncludingCurrentDay();
		$this->createConfirmedBookingStartingToday();

		$fields = SiteHealth::getFields();

		$this->assertEquals( 1, $fields['count_items']['value'] );
		$this->assertEquals( 1, $fields['count_locations']['value'] );
		$this->assertEquals( '1 (bookable: 1)', $fields['count_timeframes']['value'] );
		$this->assertEquals( '1 (confirmed: 1)', $fields['count_bookings']['value'] );
	}

	public function testFeatureFlags() {
		$fields = SiteHealth::getFields();
		$this->assertEquals( 'false', $fields['api_activated']['debug'] );

		Settings::updateOption( SiteHealth::OPT_API, 'api-activated', 'on' );
		$fields = SiteHealth::getFields();
		$this->assertEquals( 'true', $fields['api_activated']['debug'] );
	}

	public function testDoesNotLeakSecrets() {
		Settings::updateOption(
			SiteHealth::OPT_API,
			'api_share_group',
			[
				[
					'api_name'    => 'secret-share-name',
					'api_enabled' => 'on',
					'push_url'    => 'https://secret.example.org',
					'api_key'     => 'supersecretapikey1234567890',
				],
				[
					'api_name'    => 'disabled',
					'api_enabled' => 'off',
				],
			]
		);
		Settings::updateOption( SiteHealth::OPT_ADVANCED, 'cache_location', 'redis://user:password@host' );

		$fields = SiteHealth::getFields();
		$this->assertEquals( '1 / 2', $fields['api_shares']['value'] );

		$dump = wp_json_encode( $fields );
		foreach ( [ 'secret-share-name', 'secret.example.org', 'supersecretapikey', 'password' ] as $secret ) {
			$this->assertStringNotContainsString( $secret, $dump );
		}
	}

	public function testCountBookingRuleTypes() {
		$this->assertEquals( [], SiteHealth::countBookingRuleTypes( false ) );
		$this->assertEquals(
			[
				'maxBookingDays'        => 2,
				'noSimultaneousBooking' => 1,
			],
			SiteHealth::countBookingRuleTypes(
				[
					[ 'rule-type' => 'noSimultaneousBooking' ],
					[ 'rule-type' => 'maxBookingDays' ],
					[ 'rule-type' => 'maxBookingDays' ],
					[ 'rule-type' => 'none' ],
					'garbage',
				]
			)
		);
	}

	public function testCountMetadataLines() {
		$this->assertEquals( 0, SiteHealth::countMetadataLines( false ) );
		$this->assertEquals( 0, SiteHealth::countMetadataLines( "  \n " ) );
		$this->assertEquals( 2, SiteHealth::countMetadataLines( "item;a;A;checkbox;\"x\"\r\n\nlocation;b;B;text;\"y\"\n" ) );
	}

	public function testFormatCounts() {
		$this->assertEquals( '0', SiteHealth::formatCounts( [] ) );
		$this->assertEquals(
			'3 (a: 1, b: 2)',
			SiteHealth::formatCounts(
				[
					'a' => 1,
					'b' => 2,
				]
			)
		);
	}
}
