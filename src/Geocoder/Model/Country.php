<?php

namespace CommonsBooking\Geocoder\Model;

class Country {

	private ?string $name;
	private ?string $code;

	public function __construct( ?string $name, ?string $code = null ) {
		$this->name = $name;
		$this->code = $code;
	}

	public function getName(): ?string {
		return $this->name;
	}

	public function getCode(): ?string {
		return $this->code;
	}

	public function __toString(): string {
		return $this->name ?? '';
	}
}
