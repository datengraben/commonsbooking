<?php

namespace CommonsBooking\Helper;

use CommonsBooking\Model\GeoCoordinates;

/**
 * Geocodes addresses via the public Nominatim service (https://nominatim.org).
 * We only need the coordinates of the resolved addresses.
 */
class GeoHelper {

	/**
	 * Resolves an address string to geo coordinates.
	 * Returns null if the address could not be geocoded.
	 *
	 * @param string $addressString Address to geocode, e.g. 'Karl-Marx-Straße 1, 12043 Berlin'
	 *
	 * @return GeoCoordinates|null
	 */
	public static function getCoordinates( $addressString ): ?GeoCoordinates {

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

		if ( is_wp_error( $response ) ) {
			error_log( $response->get_error_message() );

			return null;
		}

		$results = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $results ) || ! isset( $results[0]['lat'], $results[0]['lon'] ) ) {
			return null;
		}

		return new GeoCoordinates( (float) $results[0]['lat'], (float) $results[0]['lon'] );
	}
}
