<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Descriptive statistics over a list of samples (microseconds).
 */
final class Stats {

	/**
	 * @param float[] $samples
	 *
	 * @return array{n: int, min: float, max: float, mean: float, median: float, p90: float, stdev: float, rstdev: float}
	 */
	public static function describe( array $samples ): array {
		$samples = array_values( array_map( 'floatval', $samples ) );
		sort( $samples );
		$n = count( $samples );
		if ( $n === 0 ) {
			return [
				'n'      => 0,
				'min'    => 0.0,
				'max'    => 0.0,
				'mean'   => 0.0,
				'median' => 0.0,
				'p90'    => 0.0,
				'stdev'  => 0.0,
				'rstdev' => 0.0,
			];
		}
		$mean     = array_sum( $samples ) / $n;
		$variance = $n > 1 ? array_sum( array_map( fn( $s ) => ( $s - $mean ) ** 2, $samples ) ) / ( $n - 1 ) : 0.0;
		$stdev    = sqrt( $variance );

		return [
			'n'      => $n,
			'min'    => $samples[0],
			'max'    => $samples[ $n - 1 ],
			'mean'   => $mean,
			'median' => self::percentile( $samples, 50 ),
			'p90'    => self::percentile( $samples, 90 ),
			'stdev'  => $stdev,
			'rstdev' => $mean > 0 ? $stdev / $mean * 100 : 0.0,
		];
	}

	/**
	 * Linear interpolation between closest ranks, $sorted must be sorted ascending.
	 */
	public static function percentile( array $sorted, float $percent ): float {
		$n = count( $sorted );
		if ( $n === 1 ) {
			return (float) $sorted[0];
		}
		$rank  = ( $percent / 100 ) * ( $n - 1 );
		$lower = (int) floor( $rank );
		$upper = (int) ceil( $rank );

		return $sorted[ $lower ] + ( $sorted[ $upper ] - $sorted[ $lower ] ) * ( $rank - $lower );
	}
}
