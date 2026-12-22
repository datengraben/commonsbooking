<?php

namespace CommonsBooking\Helper;

use CommonsBooking\Geocoder\Location;

/**
 * Implementation of geocoding web service calls.
 * Helps to properly mock/unit-test 3rd-party components.
 */
class NominatimGeoCodeService implements GeoCodeService {

	private const SEARCH_URL = 'https://nominatim.openstreetmap.org/search';

	/**
	 * Set when the service could not be reached or refused the request.
	 * Prevents that every location of a batch has to wait for the timeout.
	 *
	 * @var bool
	 */
	private bool $unavailable = false;

	/**
	 * NOTE: This uses the english locale since we only use the coordinates of the returned address objects
	 *
	 * @param $addressString
	 *
	 * @return ?Location null, if the address was not found or the request failed
	 */
	public function getAddressData( $addressString ): ?Location {
		if ( $this->unavailable ) {
			return null;
		}

		$query = http_build_query(
			[
				'format'          => 'jsonv2',
				'q'               => $addressString,
				'addressdetails'  => 1,
				'extratags'       => 1,
				'limit'           => 1,
				'accept-language' => 'en',
			],
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		$response = wp_remote_get(
			self::SEARCH_URL . '?' . $query,
			[
				'user-agent' => 'CommonsBooking v.' . COMMONSBOOKING_VERSION . ' Contact: mail@commonsbooking.org',
				'headers'    => [ 'Referer' => get_site_url() ],
			]
		);

		if ( is_wp_error( $response ) ) {
			$this->unavailable = true;
			error_log( 'Geocoding failed: ' . $response->get_error_message() );
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status !== 200 ) {
			$this->unavailable = in_array( $status, [ 403, 429 ], true ) || $status >= 500;
			error_log( 'Geocoding failed: HTTP status ' . $status );
			return null;
		}

		$places = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $places ) ) {
			error_log( 'Geocoding failed: Invalid response' );
			return null;
		}

		if ( ! isset( $places[0]['lat'], $places[0]['lon'] ) ) {
			return null;
		}

		return self::createLocation( $places[0] );
	}

	/**
	 * Maps a single search result to a location.
	 *
	 * @param array $place
	 *
	 * @return Location
	 */
	private static function createLocation( array $place ): Location {
		$address = $place['address'] ?? [];

		$adminLevels = [];
		foreach ( [ 'state', 'county' ] as $i => $key ) {
			if ( isset( $address[ $key ] ) ) {
				$adminLevels[ $i + 1 ] = [
					'name'  => $address[ $key ],
					'code'  => '',
					'level' => $i + 1,
				];
			}
		}

		$bounds = null;
		if ( isset( $place['boundingbox'] ) ) {
			[ $south, $north, $west, $east ] = array_map( 'floatval', $place['boundingbox'] );
			$bounds                          = compact( 'south', 'west', 'north', 'east' );
		}

		$mappedKeys = [ 'city', 'town', 'village', 'state', 'county', 'hamlet', 'postcode', 'road', 'pedestrian', 'house_number', 'suburb', 'country', 'country_code', 'quarter' ];

		return new Location(
			[
				'providedBy'    => 'nominatim',
				'latitude'      => (float) $place['lat'],
				'longitude'     => (float) $place['lon'],
				'bounds'        => $bounds,
				'streetNumber'  => $address['house_number'] ?? null,
				'streetName'    => $address['road'] ?? $address['pedestrian'] ?? null,
				// get the first postal code when there are many
				'postalCode'    => isset( $address['postcode'] ) ? explode( ';', $address['postcode'] )[0] : null,
				'locality'      => $address['city'] ?? $address['town'] ?? $address['village'] ?? $address['hamlet'] ?? null,
				'subLocality'   => $address['suburb'] ?? null,
				'adminLevels'   => $adminLevels,
				'country'       => $address['country'] ?? null,
				'countryCode'   => isset( $address['country_code'] ) ? strtoupper( $address['country_code'] ) : null,
				'attribution'   => $place['licence'] ?? null,
				'displayName'   => $place['display_name'] ?? null,
				'category'      => $place['category'] ?? null,
				'type'          => $place['type'] ?? null,
				'osmId'         => $place['osm_id'] ?? null,
				'osmType'       => $place['osm_type'] ?? null,
				'quarter'       => $address['quarter'] ?? null,
				'neighbourhood' => $address['neighbourhood'] ?? null,
				'details'       => array_diff_key( $address, array_flip( $mappedKeys ) ),
				'tags'          => $place['extratags'] ?? null,
			]
		);
	}
}
