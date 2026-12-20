<?php

namespace CommonsBooking\Tests\Benchmark;

use CommonsBooking\Geocoder\Location as GeocoderLocation;
use CommonsBooking\Helper\GeoCodeService;
use CommonsBooking\Helper\GeoHelper;
use CommonsBooking\Helper\Helper;
use CommonsBooking\Plugin;
use CommonsBooking\Tests\CPTCreationTrait;
use CommonsBooking\Tests\Helper\GeoHelperTest;

/**
 * Shared fixture and cache-mode control for all benchmarks.
 *
 * The fixture is built once per phpbench process (local executor) and reused by every subject,
 * variant and iteration. Its size is selected with the CB_BENCH_SIZE environment variable.
 *
 * Cache modes (phpbench parameter "cache"):
 *  - disabled: plugin cache off, every call computes everything
 *  - cold:     plugin cache on, but empty (first request after a cache clear, e.g. after any booking)
 *  - warm:     plugin cache on and populated by one call of the subject beforehand
 *
 * In every mode the WordPress runtime object cache is flushed right before the measured call,
 * so that each measurement behaves like a fresh request.
 */
final class BenchFixture {

	use CPTCreationTrait;

	const CACHE_MODES = [ 'disabled', 'cold', 'warm' ];

	const SIZES = [
		// items with timeframe, booked days before / after today, items & locations without timeframe
		'small'  => [
			'items'        => 10,
			'days_before'  => 14,
			'days_after'   => 14,
			'disconnected' => 5,
		],
		'medium' => [
			'items'        => 30,
			'days_before'  => 30,
			'days_after'   => 30,
			'disconnected' => 10,
		],
		// the fixture CalendarBench used before (100 items, 110 bookings each, see #2084)
		'large'  => [
			'items'        => 100,
			'days_before'  => 77,
			'days_after'   => 33,
			'disconnected' => 20,
		],
	];

	const OPTION_KEY = 'cb_bench_fixture';

	private static string $cacheMode = 'disabled';

	private static ?array $fixture = null;

	private static ?string $warmVariant = null;

	/**
	 * Parameter sets for @ParamProviders: one variant per cache mode, the size is recorded as parameter.
	 */
	public static function cacheModeParams(): array {
		$params = [];
		foreach ( self::CACHE_MODES as $mode ) {
			$params[ $mode ] = [
				'cache' => $mode,
				'size'  => self::size(),
			];
		}

		return $params;
	}

	public static function size(): string {
		$size = getenv( 'CB_BENCH_SIZE' ) ?: 'small';
		if ( ! array_key_exists( $size, self::SIZES ) ) {
			throw new \InvalidArgumentException( 'CB_BENCH_SIZE must be one of: ' . implode( ', ', array_keys( self::SIZES ) ) );
		}

		return $size;
	}

	/**
	 * Call from @BeforeMethods. Builds the fixture if needed and puts the cache into the requested mode.
	 *
	 * @param array    $params  phpbench parameter set
	 * @param callable $subject the measured method as [ $this, 'benchName' ], called once to fill the cache in "warm" mode
	 */
	public static function prepare( array $params, callable $subject ): void {
		$mode = $params['cache'] ?? 'disabled';
		if ( ! in_array( $mode, self::CACHE_MODES, true ) ) {
			throw new \InvalidArgumentException( "Unknown cache mode $mode" );
		}
		self::ensure();

		// warm: the cache filled before the previous iteration of the same variant is still complete
		$variant = ( is_array( $subject ) ? get_class( $subject[0] ) . '::' . $subject[1] : '' ) . wp_json_encode( $params );
		if ( $mode === 'warm' && self::$warmVariant === $variant ) {
			wp_cache_flush();

			return;
		}
		self::$warmVariant = null;

		// cold and warm start empty; disabled neither reads nor writes the cache
		if ( $mode !== 'disabled' ) {
			self::$cacheMode = 'cold';
			Plugin::clearCache();
		}
		self::$cacheMode = $mode;
		wp_cache_flush();

		if ( $mode === 'warm' ) {
			$subject( $params );
			self::$warmVariant = $variant;
			wp_cache_flush();
		}
	}

	public static function isCacheDisabled(): bool {
		return self::$cacheMode === 'disabled';
	}

	/**
	 * @return array{item: int, location: int, user: int}
	 */
	public static function get(): array {
		self::ensure();

		return self::$fixture;
	}

	private static function ensure(): void {
		if ( self::$fixture !== null ) {
			return;
		}

		add_filter( 'commonsbooking_disableCache', [ self::class, 'isCacheDisabled' ], PHP_INT_MAX );
		self::configureCacheAdapter();
		self::mockGeocoder();
		wp_set_current_user( 1 );

		$signature = self::size() . '@' . gmdate( 'Y-m-d' );
		$stored    = get_option( self::OPTION_KEY );
		if ( is_array( $stored ) && ( $stored['signature'] ?? '' ) === $signature && get_post( $stored['item'] ) ) {
			self::$fixture = $stored;

			return;
		}

		self::$cacheMode = 'disabled'; // makes the cache clearing on every inserted post a no-op
		self::$fixture   = ( new self() )->build( self::SIZES[ self::size() ] ) + [ 'signature' => $signature ];
		update_option( self::OPTION_KEY, self::$fixture, false );
	}

	/**
	 * Use a filesystem cache inside build/ so that runs do not interfere with other caches on the machine.
	 */
	private static function configureCacheAdapter(): void {
		$location = dirname( __DIR__, 2 ) . '/build/benchmark/cache';
		if ( ! is_dir( $location ) ) {
			mkdir( $location, 0777, true );
		}
		update_option(
			COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options',
			[
				'cache_adapter'  => 'filesystem',
				'cache_location' => $location,
			]
		);
	}

	private static function mockGeocoder(): void {
		GeoHelper::setGeoCodeServiceInstance(
			new class() implements GeoCodeService {
				public function getAddressData( string $addressString ): ?GeocoderLocation {
					return GeoHelperTest::mockedLocation();
				}
			}
		);
	}

	private function build( array $size ): array {
		global $wpdb;
		error_reporting( E_ALL & ~E_DEPRECATED ); // deprecations make benchmarks fail
		$wpdb->query( 'SET autocommit=0' );
		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );
		$randomSlug = fn() => Helper::generateRandomString();
		add_filter( 'pre_wp_unique_post_slug', $randomSlug );

		// one booking per day and item, relative to the real current date (benchmarks run without clock mock)
		$start = new \DateTime( 'today' );
		$start->modify( '-' . $size['days_before'] . ' days' );
		$end = new \DateTime( 'today' );
		$end->modify( '+' . $size['days_after'] . ' days' );
		$days = [];
		foreach ( new \DatePeriod( $start, new \DateInterval( 'P1D' ), $end ) as $day ) {
			$days[] = [ $day->getTimestamp(), $day->modify( '23:59:59' )->getTimestamp() ];
		}

		$first = null;
		for ( $i = 0; $i < $size['items']; $i++ ) {
			$item     = $this->createItem( "Benchmark Item $i" );
			$location = $this->createLocation( "Benchmark Location $i" );
			$this->createTimeframe( $location, $item, $start->getTimestamp(), null );
			foreach ( $days as [ $dayStart, $dayEnd ] ) {
				$this->createBooking( $location, $item, $dayStart, $dayEnd );
			}
			$first = $first ?? [
				'item'     => $item,
				'location' => $location,
			];
		}

		for ( $i = 0; $i < $size['disconnected']; $i++ ) {
			$this->createItem( "Benchmark Disconnected Item $i" );
			$this->createLocation( "Benchmark Disconnected Location $i" );
		}

		remove_filter( 'pre_wp_unique_post_slug', $randomSlug );
		wp_defer_term_counting( false );
		wp_defer_comment_counting( false );
		$wpdb->query( 'COMMIT' );
		$wpdb->query( 'SET autocommit=1' );

		return $first + [ 'user' => 1 ];
	}
}
