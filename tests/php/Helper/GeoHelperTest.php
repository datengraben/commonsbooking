<?php

namespace CommonsBooking\Tests\Helper;

use CommonsBooking\Helper\GeoHelper;
use CommonsBooking\Model\GeoCoordinates;
use CommonsBooking\Tests\BaseTestCase;

/**
 * Tests the nominatim geo coding and provides mocking code to prevent real service calls
 */
class GeoHelperTest extends BaseTestCase {

	const TEST_ADDRESS     = 'Karl-Marx-Straße 1, 12043 Berlin';
	const TEST_ADDRESS_ALT = 'Alternative Street 1, 10115 Berlin';

	private static $mockFilter = null;

	protected function setUp(): void {
		parent::setUp();
		$this->resetGeocodeCache();
	}

	protected function tearDown(): void {
		$this->resetGeocodeCache();
		parent::tearDown();
	}

	private function resetGeocodeCache(): void {
		foreach ( [ self::TEST_ADDRESS, self::TEST_ADDRESS_ALT ] as $address ) {
			delete_transient( GeoHelper::CACHE_KEY_PREFIX . md5( mb_strtolower( trim( $address ) ) ) );
		}
		delete_transient( GeoHelper::CACHE_KEY_THROTTLE );
	}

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
		$coordinates = GeoHelper::getCoordinates( self::TEST_ADDRESS );
		$this->assertThatKarlMarxLocationIsProperlyGeoCoded( $coordinates );
	}

	public function testThatGeoCoding_worksOnline() {
		self::removeGeoHelperMock();

		$coordinates = GeoHelper::getCoordinates( self::TEST_ADDRESS );
		$this->assertThatKarlMarxLocationIsProperlyGeoCoded( $coordinates );
	}

	public function testThatGeoCoding_resultsAreCached() {
		$requestCount = 0;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$requestCount ) {
				if ( str_contains( $url, 'nominatim.openstreetmap.org' ) ) {
					$requestCount++;
				}

				return $preempt;
			},
			10,
			3
		);

		GeoHelper::getCoordinates( self::TEST_ADDRESS );
		GeoHelper::getCoordinates( self::TEST_ADDRESS );

		$this->assertEquals( 1, $requestCount );
	}

	public function testThatGeoCoding_failuresAreCached() {
		self::removeGeoHelperMock();

		$requestCount = 0;
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$requestCount ) {
				if ( str_contains( $url, 'nominatim.openstreetmap.org' ) ) {
					$requestCount++;

					return [
						'headers'  => [],
						'body'     => '[]',
						'response' => [
							'code'    => 200,
							'message' => 'OK',
						],
						'cookies'  => [],
						'filename' => null,
					];
				}

				return $preempt;
			},
			10,
			3
		);

		$this->assertNull( GeoHelper::getCoordinates( self::TEST_ADDRESS ) );
		$this->assertNull( GeoHelper::getCoordinates( self::TEST_ADDRESS ) );
		$this->assertEquals( 1, $requestCount );
	}

	public function testThatGeoCoding_throttlesUncachedRequests() {
		$start = microtime( true );

		GeoHelper::getCoordinates( self::TEST_ADDRESS );
		GeoHelper::getCoordinates( self::TEST_ADDRESS_ALT );

		$this->assertGreaterThanOrEqual( 1, microtime( true ) - $start );
	}

	private function assertThatKarlMarxLocationIsProperlyGeoCoded( ?GeoCoordinates $coordinates ): void {
		$this->assertNotNull( $coordinates );
		// This won't check exact coords on purpose, because sometimes there are different results
		$this->assertStringStartsWith( '52.4863', (string) $coordinates->getLatitude() );
		$this->assertStringStartsWith( '13.424', (string) $coordinates->getLongitude() );
	}
}
