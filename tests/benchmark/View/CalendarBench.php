<?php

namespace CommonsBooking\Tests\Benchmark\View;

use CommonsBooking\Tests\Benchmark\BenchFixture;
use CommonsBooking\View\Calendar;

/**
 * Calendar rendering, each subject measured with the plugin cache disabled, cold and warm.
 *
 * @ParamProviders({"provideCacheModes"})
 */
class CalendarBench {

	public function provideCacheModes(): array {
		return BenchFixture::cacheModeParams();
	}

	/**
	 * Shortcode [cb_items_table]: all items x locations x days.
	 *
	 * @BeforeMethods({"setUpRenderTable"})
	 */
	public function benchRenderTable( array $params ): void {
		Calendar::renderTable( [] );
	}

	public function setUpRenderTable( array $params ): void {
		BenchFixture::prepare( $params, fn() => $this->benchRenderTable( $params ) );
	}

	/**
	 * Calendar data of a single item page (what the litepicker calendar on the item page loads).
	 *
	 * @BeforeMethods({"setUpItemCalendar"})
	 */
	public function benchItemCalendar( array $params ): void {
		$fixture = BenchFixture::get();
		Calendar::getCalendarDataArray(
			$fixture['item'],
			$fixture['location'],
			gmdate( 'Y-m-d' ),
			gmdate( 'Y-m-d', strtotime( '+60 days' ) )
		);
	}

	public function setUpItemCalendar( array $params ): void {
		BenchFixture::prepare( $params, fn() => $this->benchItemCalendar( $params ) );
	}
}
