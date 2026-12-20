<?php

namespace CommonsBooking\Tests\Benchmark\View;

use CommonsBooking\Tests\Benchmark\BenchFixture;
use CommonsBooking\View\Booking;

/**
 * Booking list ([cb_bookings] shortcode / frontend booking list) as administrator, who sees all bookings.
 *
 * @ParamProviders({"provideCacheModes"})
 */
class BookingListBench {

	public function provideCacheModes(): array {
		return BenchFixture::cacheModeParams();
	}

	/**
	 * @BeforeMethods({"setUpBookingList"})
	 */
	public function benchBookingList( array $params ): void {
		Booking::getBookingListData( 10, get_user_by( 'id', BenchFixture::get()['user'] ) );
	}

	public function setUpBookingList( array $params ): void {
		BenchFixture::prepare( $params, fn() => $this->benchBookingList( $params ) );
	}
}
