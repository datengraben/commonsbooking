<?php

namespace CommonsBooking\Tests\Helper;

use CommonsBooking\Helper\GeoHelper;
use CommonsBooking\Model\GeoCoordinates;
use CommonsBooking\Tests\BaseTestCase;

/**
 * Tests the nominatim geo coding and provides mocking code to prevent real service calls
 */
class GeoHelperTest extends BaseTestCase {

	private static $mockFilter = null;

	/**
	 * A mocked Nominatim response for 'Karl-Marx-Straße 1, 12043 Berlin'
	 *
	 * @return array
	 */
	public static function mockedNominatimResponse(): array {
		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					[
						'lat' => '52.4863573',
						'lon' => '13.4247667',
					],
				]
			),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Short-circuits requests to the Nominatim service via the pre_http_request filter
	 *
	 * @return void
	 */
	public static function setUpGeoHelperMock(): void {
		if ( self::$mockFilter !== null ) {
			return;
		}
		self::$mockFilter = function ( $preempt, $args, $url ) {
			if ( str_contains( $url, 'nominatim.openstreetmap.org' ) ) {
				return self::mockedNominatimResponse();
			}

			return $preempt;
		};
		add_filter( 'pre_http_request', self::$mockFilter, 10, 3 );
	}

	/**
	 * Removes the mock, e.g. to test against the real service
	 *
	 * @return void
	 */
	public static function removeGeoHelperMock(): void {
		if ( self::$mockFilter !== null ) {
			remove_filter( 'pre_http_request', self::$mockFilter );
			self::$mockFilter = null;
		}
	}

	public function testThatGeoCoding_worksOffline() {
		$coordinates = GeoHelper::getCoordinates( 'Karl-Marx-Straße 1, 12043 Berlin' );
		$this->assertThatKarlMarxLocationIsProperlyGeoCoded( $coordinates );
	}

	public function testThatGeoCoding_worksOnline() {
		self::removeGeoHelperMock();

		$coordinates = GeoHelper::getCoordinates( 'Karl-Marx-Straße 1, 12043 Berlin' );
		$this->assertThatKarlMarxLocationIsProperlyGeoCoded( $coordinates );
	}

	private function assertThatKarlMarxLocationIsProperlyGeoCoded( ?GeoCoordinates $coordinates ): void {
		$this->assertNotNull( $coordinates );
		// This won't check exact coords on purpose, because sometimes there are different results
		$this->assertStringStartsWith( '52.4863', (string) $coordinates->getLatitude() );
		$this->assertStringStartsWith( '13.424', (string) $coordinates->getLongitude() );
	}
}
