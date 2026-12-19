<?php

namespace CommonsBooking\Tests\Service;

use CommonsBooking\Service\Abilities;
use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;
use SlopeIt\ClockMock\ClockMock;

class AbilitiesTest extends CustomPostTypeTest {

	public function testDefinitionsAreReadonlyAndMcpPublic() {
		$definitions = Abilities::getDefinitions();

		$this->assertSame(
			array(
				'commonsbooking/list-items',
				'commonsbooking/list-locations',
				'commonsbooking/get-availability',
				'commonsbooking/list-my-bookings',
			),
			array_keys( $definitions )
		);

		foreach ( $definitions as $name => $definition ) {
			$this->assertTrue( $definition['meta']['annotations']['readonly'], $name );
			$this->assertTrue( $definition['meta']['mcp']['public'], $name );
			$this->assertTrue( is_callable( $definition['execute_callback'] ), $name );
			$this->assertTrue( is_callable( $definition['permission_callback'] ), $name );
		}
	}

	public function testListItemsAndLocations() {
		$this->createBookableTimeFrameIncludingCurrentDay();

		$items = Abilities::listItems( array( 'bookable_only' => false ) );
		$this->assertContains( $this->itemId, wp_list_pluck( $items, 'id' ) );

		$locations = Abilities::listLocations( array( 'bookable_only' => false ) );
		$this->assertContains( $this->locationId, wp_list_pluck( $locations, 'id' ) );
	}

	public function testGetAvailability() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		$this->createBookableTimeFrameIncludingCurrentDay();

		$slots = Abilities::getAvailability( array( 'item_id' => $this->itemId ) );

		$this->assertIsArray( $slots );
		$this->assertNotEmpty( $slots );
		$this->assertSame( $this->itemId, $slots[0]['item_id'] );
		$this->assertSame( $this->locationId, $slots[0]['location_id'] );
		$this->assertSame( $this->dateFormatted . 'T00:00:00+00:00', $slots[0]['start'] );
	}

	public function testGetAvailabilityUnknownItem() {
		$this->assertWPError( Abilities::getAvailability( array( 'item_id' => $this->locationId ) ) );
	}

	public function testListMyBookingsRequiresLogin() {
		wp_set_current_user( 0 );
		$this->assertWPError( Abilities::listMyBookings() );
	}

	public function testListMyBookings() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		$this->createBookableTimeFrameIncludingCurrentDay();
		$bookingId = $this->createConfirmedBookingStartingToday();

		wp_set_current_user( self::USER_ID );
		$bookings = Abilities::listMyBookings();

		$this->assertIsArray( $bookings );
		$this->assertContains( $bookingId, wp_list_pluck( $bookings, 'id' ) );
		$this->assertSame( 'confirmed', $bookings[0]['status'] );
		$this->assertSame( $this->itemId, $bookings[0]['item_id'] );
	}

	public function testRegistersWithAbilitiesApi() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API requires WordPress 6.9+' );
		}

		$this->assertNotNull( wp_get_ability( 'commonsbooking/list-items' ) );
	}
}
