<?php

namespace CommonsBooking\Tests\Model;

use CommonsBooking\Exception\OverlappingException;
use CommonsBooking\Model\Timeframe;
use Eris\Generator;
use Eris\Generators;
use Eris\TestTrait;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Property-based tests for the interval algebra of timeframes.
 *
 * Instead of hand-picked examples, Eris generates random timeframe pairs and checks them against a
 * trivially correct reference model. On failure, Eris shrinks the input to a minimal counterexample.
 * Reproduce a failing run with the seed Eris prints: ERIS_SEED=<seed> vendor/bin/phpunit --filter <test>.
 *
 * Reference semantics, as fixed by the example tests in TimeframeTest:
 *  - Dates are closed intervals of whole days: two timeframes sharing one day overlap.
 *    A missing end date means the timeframe never ends.
 *  - Times are half-open intervals [start, end): 08:00-10:00 and 10:00-12:00 do not overlap.
 *    A missing end time means the slot lasts until the end of the day.
 *
 * Uses InMemoryTimeframe, so no posts are written to the database.
 *
 * @group property
 */
class TimeframePropertyTest extends TestCase {
	use TestTrait;

	private const BASE_DATE = '2026-03-02';

	/** End of an open interval in the reference model. */
	private const OPEN = PHP_INT_MAX;

	/** Number of half-hour slots per day. */
	private const SLOTS_PER_DAY = 48;

	/**
	 * @eris-repeat 1000
	 */
	public function testDateOverlapMatchesReferenceModel() {
		$this->forAll( $this->dateRange(), $this->dateRange() )
			->then(
				function ( array $a, array $b ) {
					$expected = $this->datesOverlap( $a, $b );
					$actual   = $this->timeframe( $a )->hasTimeframeDateOverlap( $this->timeframe( $b ) );
					$this->assertSame(
						$expected,
						$actual,
						sprintf( 'Date ranges %s and %s', $this->describeDates( $a ), $this->describeDates( $b ) )
					);
				}
			);
	}

	/**
	 * @eris-repeat 1000
	 */
	public function testTimeOverlapMatchesReferenceModel() {
		$this->forAll( $this->timeRange(), $this->timeRange() )
			->then(
				function ( array $a, array $b ) {
					$expected = $this->timesOverlap( $a, $b );
					$actual   = $this->timeframe( [], $a )->hasTimeframeTimeOverlap( $this->timeframe( [], $b ) );
					$this->assertSame(
						$expected,
						$actual,
						sprintf( 'Time ranges %s and %s', $this->describeTimes( $a ), $this->describeTimes( $b ) )
					);
				}
			);
	}

	/**
	 * Validating a new timeframe against an existing one must not depend on which of the two was saved first.
	 *
	 * @eris-repeat 500
	 */
	public function testOverlapsIsSymmetric() {
		$this->forAll( $this->fullTimeframe(), $this->fullTimeframe() )
			->then(
				function ( array $a, array $b ) {
					$tfA = $this->timeframe( $a['dates'], $a['times'], $a['repetition'] );
					$tfB = $this->timeframe( $b['dates'], $b['times'], $b['repetition'] );
					$this->assertSame(
						$this->overlapOutcome( $tfA, $tfB ),
						$this->overlapOutcome( $tfB, $tfA ),
						sprintf( "Timeframes\n%s\n%s", $this->describe( $a ), $this->describe( $b ) )
					);
				}
			);
	}

	/**
	 * Timeframes whose date ranges are disjoint can never conflict, whatever their grid, times or repetition.
	 *
	 * @eris-repeat 500
	 */
	public function testDisjointDateRangesNeverConflict() {
		$this->forAll( $this->fullTimeframe(), $this->fullTimeframe() )
			->then(
				function ( array $a, array $b ) {
					if ( $this->datesOverlap( $this->effectiveDates( $a ), $this->effectiveDates( $b ) ) ) {
						return;
					}
					$tfA = $this->timeframe( $a['dates'], $a['times'], $a['repetition'] );
					$tfB = $this->timeframe( $b['dates'], $b['times'], $b['repetition'] );
					$this->assertSame(
						'none',
						$this->overlapOutcome( $tfA, $tfB ),
						sprintf( "Timeframes\n%s\n%s", $this->describe( $a ), $this->describe( $b ) )
					);
				}
			);
	}

	/**
	 * Day offsets from BASE_DATE. 'end' null means open-ended.
	 */
	private function dateRange(): Generator {
		return Generators::map(
			fn( array $r ) => [
				'start' => $r['start'],
				'end'   => $r['length'] === null ? null : $r['start'] + $r['length'],
			],
			Generators::associative(
				[
					'start'  => Generators::choose( 0, 30 ),
					'length' => Generators::oneOf( Generators::constant( null ), Generators::choose( 0, 10 ) ),
				]
			)
		);
	}

	/**
	 * Half-hour slots of a day, 'end' exclusive. 'end' null means no end time is set.
	 * Both storage formats seen in the wild are generated: '13:30' and '01:30 PM'.
	 */
	private function timeRange(): Generator {
		return Generators::map(
			fn( array $r ) => [
				'start'  => $r['start'],
				'end'    => $r['duration'] === null ? null : min( self::SLOTS_PER_DAY, $r['start'] + $r['duration'] ),
				'format' => $r['format'],
			],
			Generators::associative(
				[
					'start'    => Generators::choose( 0, self::SLOTS_PER_DAY - 1 ),
					'duration' => Generators::oneOf( Generators::constant( null ), Generators::choose( 1, self::SLOTS_PER_DAY ) ),
					'format'   => Generators::elements( 'H:i', 'h:i A' ),
				]
			)
		);
	}

	private function fullTimeframe(): Generator {
		return Generators::associative(
			[
				'dates'      => $this->dateRange(),
				'times'      => $this->timeRange(),
				'repetition' => Generators::associative(
					[
						'type'     => Generators::elements( 'd', 'w', 'manual', 'norep' ),
						'grid'     => Generators::elements( '0', '1' ),
						'weekdays' => Generators::subset( [ '1', '2', '3', '4', '5', '6', '7' ] ),
						// day offsets relative to the timeframe start, used for manual repetition
						'manual'   => Generators::subset( range( 0, 10 ) ),
					]
				),
			]
		);
	}

	/**
	 * Builds the system under test from generated values, stored the way the backend stores them.
	 *
	 * @param array $dates      see dateRange()
	 * @param array $times      see timeRange()
	 * @param array $repetition see fullTimeframe()
	 *
	 * @return Timeframe
	 */
	private function timeframe( array $dates, array $times = [], array $repetition = [] ): Timeframe {
		$meta = [];

		if ( $dates ) {
			if ( ( $repetition['type'] ?? null ) === 'manual' ) {
				// The backend derives start and end of manual timeframes from the selected dates,
				// see Timeframe::updatePostMetaStartAndEndDate().
				$days  = $this->manualDays( $dates, $repetition );
				$dates = [
					'start' => min( $days ),
					'end'   => max( $days ),
				];

				$meta[ Timeframe::META_MANUAL_SELECTION ] = implode(
					',',
					array_map( fn( int $day ) => gmdate( 'Y-m-d', $this->dayStart( $day ) ), $days )
				);
			}
			$meta[ Timeframe::REPETITION_START ] = $this->dayStart( $dates['start'] );
			// The backend stores the end date as the last second of the day.
			$meta[ Timeframe::REPETITION_END ] = $dates['end'] === null ? '' : $this->dayStart( $dates['end'] + 1 ) - 1;
		}

		if ( $times ) {
			$meta['start-time'] = $this->formatSlot( $times['start'], $times['format'] );
			$meta['end-time']   = $times['end'] === null ? '' : $this->formatSlot( $times['end'], $times['format'] );
		}

		if ( $repetition ) {
			$meta[ Timeframe::META_REPETITION ] = $repetition['type'];
			$meta['grid']                       = $repetition['grid'];
			$meta['weekdays']                   = $repetition['weekdays'];
		}

		return new InMemoryTimeframe( $meta );
	}

	private function overlapOutcome( Timeframe $a, Timeframe $b ): string {
		try {
			$a->overlaps( $b );
			return 'none';
		} catch ( OverlappingException $e ) {
			return $e->getMessage();
		}
	}

	/**
	 * Reference model: closed day intervals, null end = open-ended.
	 *
	 * @param array $a see dateRange()
	 * @param array $b see dateRange()
	 *
	 * @return bool
	 */
	private function datesOverlap( array $a, array $b ): bool {
		return $a['start'] <= ( $b['end'] ?? self::OPEN )
			&& $b['start'] <= ( $a['end'] ?? self::OPEN );
	}

	/**
	 * Reference model: half-open slot intervals, null end = until end of day.
	 *
	 * @param array $a see timeRange()
	 * @param array $b see timeRange()
	 *
	 * @return bool
	 */
	private function timesOverlap( array $a, array $b ): bool {
		return $a['start'] < ( $b['end'] ?? self::OPEN )
			&& $b['start'] < ( $a['end'] ?? self::OPEN );
	}

	/**
	 * Date range the timeframe actually covers: manual timeframes span their selected dates.
	 *
	 * @param array $tf generated timeframe, see fullTimeframe()
	 *
	 * @return array{start: int, end: int|null}
	 */
	private function effectiveDates( array $tf ): array {
		if ( $tf['repetition']['type'] !== 'manual' ) {
			return $tf['dates'];
		}
		$days = $this->manualDays( $tf['dates'], $tf['repetition'] );
		return [
			'start' => min( $days ),
			'end'   => max( $days ),
		];
	}

	private function manualDays( array $dates, array $repetition ): array {
		$offsets = empty( $repetition['manual'] ) ? [ 0 ] : $repetition['manual'];
		return array_map( fn( int $offset ) => $dates['start'] + $offset, $offsets );
	}

	private function dayStart( int $day ): int {
		return strtotime( self::BASE_DATE . ' +' . $day . ' days' );
	}

	/**
	 * The end of the last slot is stored as 23:59, as the backend does.
	 *
	 * @param int    $slot   half-hour slot of the day, 0 to SLOTS_PER_DAY
	 * @param string $format date format for the stored time string
	 *
	 * @return string
	 */
	private function formatSlot( int $slot, string $format ): string {
		$minutes = $slot >= self::SLOTS_PER_DAY ? 24 * 60 - 1 : $slot * 30;
		return gmdate( $format, $minutes * 60 );
	}

	private function describeDates( array $dates ): string {
		return sprintf( '[day %d, %s]', $dates['start'], $dates['end'] === null ? 'open' : 'day ' . $dates['end'] );
	}

	private function describeTimes( array $times ): string {
		return sprintf(
			'[%s, %s)',
			$this->formatSlot( $times['start'], $times['format'] ),
			$times['end'] === null ? 'open' : $this->formatSlot( $times['end'], $times['format'] )
		);
	}

	private function describe( array $tf ): string {
		return sprintf(
			'%s %s repetition=%s grid=%s weekdays=%s manual=%s',
			$this->describeDates( $this->effectiveDates( $tf ) ),
			$this->describeTimes( $tf['times'] ),
			$tf['repetition']['type'],
			$tf['repetition']['grid'],
			implode( ',', $tf['repetition']['weekdays'] ),
			implode( ',', $tf['repetition']['manual'] )
		);
	}
}
