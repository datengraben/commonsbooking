<?php

namespace CommonsBooking\Geocoder\Model;

class Coordinates {

	private float $latitude;
	private float $longitude;

	public function __construct( float $latitude, float $longitude ) {
		$this->latitude  = $latitude;
		$this->longitude = $longitude;
	}

	public function getLatitude(): float {
		return $this->latitude;
	}

	public function getLongitude(): float {
		return $this->longitude;
	}

	/**
	 * @return float[] Tuple in GeoJSON order: longitude, latitude
	 */
	public function toArray(): array {
		return [ $this->longitude, $this->latitude ];
	}
}
