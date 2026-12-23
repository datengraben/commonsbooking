<?php

namespace CommonsBooking\Tests\Repository;

use CommonsBooking\Model\Item;
use CommonsBooking\Model\Location;
use CommonsBooking\Model\Timeframe;
use CommonsBooking\Repository\Timeframe as TimeframeRepository;
use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;
use SlopeIt\ClockMock\ClockMock;

class BookablePostTest extends CustomPostTypeTest {

	protected int $timeframeId;
	protected Location $locationModel;
	protected Item $itemModel;
	protected Timeframe $timeframeModel;

	public function testIsBookable() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		// test basic getting with just one bookable timeframe for a location
		$this->assertTrue( TimeframeRepository::isBookablePost( $this->locationModel ) );

		// now the same for an item
		$this->assertTrue( TimeframeRepository::isBookablePost( $this->itemModel ) );
	}

	public function testGetBookableTimeframes() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		// test basic getting with just one bookable timeframe for a location
		$bookableTimeframes = TimeframeRepository::getBookableTimeframes( $this->locationModel, true );
		$this->assertEquals( 1, count( $bookableTimeframes ) );
		$this->assertEquals( $this->timeframeModel, $bookableTimeframes[0] );

		// now the same for an item
		$bookableTimeframes = TimeframeRepository::getBookableTimeframes( $this->itemModel, true );
		$this->assertEquals( 1, count( $bookableTimeframes ) );
		$this->assertEquals( $this->timeframeModel, $bookableTimeframes[0] );

		// now we create more than one item + timeframe for the first location and check if we get both
		$item2      = new Item( $this->createItem( 'Item2', 'publish' ) );
		$timeframe2 = new Timeframe( $this->createBookableTimeFrameIncludingCurrentDay( $this->locationId, $item2->ID ) );

		$bookableTimeframes = TimeframeRepository::getBookableTimeframes( $this->locationModel, true );
		$this->assertEquals( 2, count( $bookableTimeframes ) );
		$this->assertEquals( $this->timeframeModel, $bookableTimeframes[0] );
		$this->assertEquals( $timeframe2, $bookableTimeframes[1] );

		// and now let's test if we can get the specific timeframe for just one item for the location
		$bookableTimeframes = TimeframeRepository::getBookableTimeframes( $this->locationModel, true, [], [ $item2->ID ] );
		$this->assertEquals( 1, count( $bookableTimeframes ) );
		$this->assertEquals( $timeframe2, $bookableTimeframes[0] );
	}

	public function testGetBookableTimeframesByLocation() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		$bookableTimeframes = TimeframeRepository::getBookableTimeframesByLocation( $this->itemModel, $this->locationId, true );
		$this->assertEquals( [ $this->timeframeModel ], $bookableTimeframes );
	}

	public function testGetBookableTimeframesByItem() {
		ClockMock::freeze( new \DateTime( self::CURRENT_DATE ) );
		$bookableTimeframes = TimeframeRepository::getBookableTimeframesByItem( $this->locationModel, $this->itemId, true );
		$this->assertEquals( [ $this->timeframeModel ], $bookableTimeframes );
	}

	protected function setUp(): void {
		parent::setUp();

		$this->timeframeId    = $this->createBookableTimeFrameIncludingCurrentDay();
		$this->locationModel  = new Location( $this->locationId );
		$this->itemModel      = new Item( $this->itemId );
		$this->timeframeModel = new Timeframe( $this->timeframeId );
	}

	protected function tearDown(): void {
		parent::tearDown();
	}
}
