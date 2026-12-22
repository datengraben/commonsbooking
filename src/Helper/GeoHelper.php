<?php

namespace CommonsBooking\Helper;

use CommonsBooking\Model\GeoCoordinates;

/**
 * Geocodes addresses via the public Nominatim service (https://nominatim.org).
 * We only need the coordinates of the resolved addresses.
 *
 * Results, including failures, are cached and uncached requests are throttled,
 * because the Nominatim usage policy allows a maximum of 1 request per second.
 */
class GeoHelper {

	const CACHE_KEY_PREFIX   = 'commonsbooking_geocode_';
	const CACHE_KEY_THROTTLE = 'commonsbooking_geocode_last_request';

	const CACHE_TTL_SUCCESS = 2592000; // 30 days
	const CACHE_TTL_FAILURE = 43200; // 12 hours
	const THROTTLE_INTERVAL = 1; // seconds

	/**
	 * Resolves an address string to geo coordinates.
	 * Returns null if the address could not be geocoded.
	 * Results, including failures, are cached.
	 *
	 * @param string $addressString Address to geocode, e.g. 'Karl-Marx-Straße 1, 12043 Berlin'
	 *
	 * @return GeoCoordinates|null
	 */
	public static function getCoordinates( $addressString ): ?GeoCoordinates {

		$cacheKey = self::CACHE_KEY_PREFIX . md5( mb_strtolower( trim( $addressString ) ) );
		$cached   = get_transient( $cacheKey );

		if ( false !== $cached ) {
			if ( is_array( $cached ) && isset( $cached['latitude'], $cached['longitude'] ) ) {
				return new GeoCoordinates( (float) $cached['latitude'], (float) $cached['longitude'] );
			}

			return null;
		}

		self::throttle();

		$response = wp_remote_get(
			'https://nominatim.openstreetmap.org/search?' . http_build_query(
				[
					'format' => 'jsonv2',
					'q'      => $addressString,
					'limit'  => 1,
				],
				'',
				'&',
				PHP_QUERY_RFC3986
			),
			[
				'headers' => [
					'User-Agent' => 'CommonsBooking v.' . COMMONSBOOKING_VERSION . ' Contact: mail@commonsbooking.org',
					'Referer'    => get_site_url(),
					'Accept'     => 'application/json',
				],
			]
		);

		$coordinates = null;

		if ( is_wp_error( $response ) ) {
			error_log( $response->get_error_message() );
		} else {
			$results = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( is_array( $results ) && isset( $results[0]['lat'], $results[0]['lon'] ) ) {
				$coordinates = new GeoCoordinates( (float) $results[0]['lat'], (float) $results[0]['lon'] );
			}
		}

		if ( $coordinates ) {
			set_transient(
				$cacheKey,
				[
					'latitude'  => $coordinates->getLatitude(),
					'longitude' => $coordinates->getLongitude(),
				],
				(int) apply_filters( 'commonsbooking_geocode_success_ttl', self::CACHE_TTL_SUCCESS )
			);
		} else {
			set_transient(
				$cacheKey,
				[ 'failed' => true ],
				(int) apply_filters( 'commonsbooking_geocode_failure_ttl', self::CACHE_TTL_FAILURE )
			);
		}

		return $coordinates;
	}

	/**
	 * Ensures that uncached requests to the Nominatim service respect its limit of 1 request per second.
	 *
	 * @return void
	 */
	private static function throttle(): void {
		$interval = (int) apply_filters( 'commonsbooking_geocode_throttle_interval', self::THROTTLE_INTERVAL );

		if ( $interval <= 0 ) {
			return;
		}

		$lastRequest = (int) get_transient( self::CACHE_KEY_THROTTLE );
		$elapsed     = time() - $lastRequest;

		if ( $lastRequest && $elapsed < $interval ) {
			sleep( $interval - $elapsed );
		}

		set_transient( self::CACHE_KEY_THROTTLE, (string) time(), HOUR_IN_SECONDS );
	}
}
