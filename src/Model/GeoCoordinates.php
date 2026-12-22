<?php

namespace CommonsBooking\Model;

/**
 * Geo coordinates in decimal degrees.
 */
class GeoCoordinates {

	/**
	 * Latitude in decimal degrees
	 *
	 * @var float
	 */
	private float $latitude;

	/**
	 * Longitude in decimal degrees
	 *
	 * @var float
	 */
	private float $longitude;

	/**
	 * @param float $latitude Latitude in decimal degrees
	 * @param float $longitude Longitude in decimal degrees
	 */
	public function __construct( float $latitude, float $longitude ) {
		$this->latitude  = $latitude;
		$this->longitude = $longitude;
	}

	/**
	 * @return float Latitude in decimal degrees
	 */
	public function getLatitude(): float {
		return $this->latitude;
	}

	/**
	 * @return float Longitude in decimal degrees
	 */
	public function getLongitude(): float {
		return $this->longitude;
	}
}
