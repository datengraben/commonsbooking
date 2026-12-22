<?php

namespace CommonsBooking\Geocoder;

use CommonsBooking\Geocoder\Model\Coordinates;
use CommonsBooking\Geocoder\Model\Country;

/**
 * A geocoded address.
 *
 * Keeps the class name and getters of the formerly bundled geocoder-php library, so that existing callers continue to work.
 */
class Location {

	private const DEFAULTS = [
		'providedBy'    => 'n/a',
		'latitude'      => null,
		'longitude'     => null,
		'bounds'        => null,
		'streetNumber'  => null,
		'streetName'    => null,
		'postalCode'    => null,
		'locality'      => null,
		'subLocality'   => null,
		'adminLevels'   => [],
		'country'       => null,
		'countryCode'   => null,
		'timezone'      => null,
		// Nominatim specific
		'attribution'   => null,
		'displayName'   => null,
		'category'      => null,
		'type'          => null,
		'osmId'         => null,
		'osmType'       => null,
		'quarter'       => null,
		'neighbourhood' => null,
		'details'       => null,
		'tags'          => null,
	];

	private array $data;

	/**
	 * @param array $data Address attributes, see {@see Location::DEFAULTS} for the available keys
	 */
	public function __construct( array $data ) {
		$this->data = array_merge( self::DEFAULTS, $data );
	}

	public function getCoordinates(): ?Coordinates {
		if ( $this->data['latitude'] === null || $this->data['longitude'] === null ) {
			return null;
		}

		return new Coordinates( (float) $this->data['latitude'], (float) $this->data['longitude'] );
	}

	/**
	 * @return array|null with the keys south, west, north and east
	 */
	public function getBounds(): ?array {
		return $this->data['bounds'];
	}

	public function getStreetNumber(): ?string {
		return $this->data['streetNumber'];
	}

	public function getStreetName(): ?string {
		return $this->data['streetName'];
	}

	public function getPostalCode(): ?string {
		return $this->data['postalCode'];
	}

	public function getLocality(): ?string {
		return $this->data['locality'];
	}

	public function getSubLocality(): ?string {
		return $this->data['subLocality'];
	}

	/**
	 * @return array[] keyed by level, each with the keys name, code and level
	 */
	public function getAdminLevels(): array {
		return $this->data['adminLevels'];
	}

	public function getCountry(): ?Country {
		if ( $this->data['country'] === null && $this->data['countryCode'] === null ) {
			return null;
		}

		return new Country( $this->data['country'], $this->data['countryCode'] );
	}

	public function getTimezone(): ?string {
		return $this->data['timezone'];
	}

	public function getProvidedBy(): string {
		return $this->data['providedBy'];
	}

	public function getAttribution(): ?string {
		return $this->data['attribution'];
	}

	public function getDisplayName(): ?string {
		return $this->data['displayName'];
	}

	public function getCategory(): ?string {
		return $this->data['category'];
	}

	public function getType(): ?string {
		return $this->data['type'];
	}

	public function getOSMId(): ?int {
		return $this->data['osmId'];
	}

	public function getOSMType(): ?string {
		return $this->data['osmType'];
	}

	public function getQuarter(): ?string {
		return $this->data['quarter'];
	}

	public function getNeighbourhood(): ?string {
		return $this->data['neighbourhood'];
	}

	public function getDetails(): ?array {
		return $this->data['details'];
	}

	public function getTags(): ?array {
		return $this->data['tags'];
	}

	public function toArray(): array {
		return $this->data;
	}
}
