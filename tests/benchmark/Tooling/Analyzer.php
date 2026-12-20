<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Crunches result rows into tables: recorded runs, results of one run, cache-mode matrix, comparison.
 *
 * Selectors (--run, --baseline, --candidate) match a run id prefix, label, git sha prefix or branch.
 * When a selector matches several runs, their samples are pooled per series.
 * A series is: source + subject + parameters + machine. Comparisons only use series of the same machine.
 */
final class Analyzer {

	/**
	 * Changes below this percentage are reported as noise, regardless of the measured variance.
	 */
	const MIN_SIGNIFICANT_CHANGE = 5.0;

	private array $rows;

	public function __construct( array $rows ) {
		usort( $rows, fn( $a, $b ) => strcmp( $a['recorded_at'], $b['recorded_at'] ) );
		$this->rows = $rows;
	}

	/**
	 * @return array{runs: array, results: array, cache: array, comparison: array, baseline: ?string, candidate: ?string}
	 */
	public function analyze( array $options ): array {
		$runs = $this->runs();
		if ( ! $runs ) {
			return [
				'runs'       => [],
				'results'    => [],
				'cache'      => [],
				'comparison' => [],
				'baseline'   => null,
				'candidate'  => null,
			];
		}

		$candidate = $options['candidate'] ?? $options['run'] ?? end( $runs )['run_id'];
		$current   = $this->select( $candidate );
		if ( ! $current ) {
			throw new \InvalidArgumentException( "No results match '$candidate'" );
		}
		$results = $this->summarize( $current );

		$baseline = $options['baseline'] ?? $this->previousRun( $current );
		$previous = $baseline !== null ? $this->select( $baseline ) : [];

		return [
			'runs'       => array_slice( $runs, - ( $options['limit'] ?? 10 ) ),
			'results'    => $results,
			'cache'      => $this->cacheMatrix( $results ),
			'comparison' => $previous ? $this->compare( $this->summarize( $previous ), $results, ! empty( $options['any_machine'] ) ) : [],
			'baseline'   => $baseline,
			'candidate'  => $candidate,
		];
	}

	public function runs(): array {
		$runs = [];
		foreach ( $this->rows as $row ) {
			$id = $row['run_id'];
			if ( ! isset( $runs[ $id ] ) ) {
				$runs[ $id ] = [
					'run_id'      => $id,
					'recorded_at' => $row['recorded_at'],
					'label'       => $row['label'] ?? '',
					'source'      => $row['source'] ?? '',
					'git'         => $row['git'] ?? [],
					'machine'     => $row['env']['machine'] ?? '',
					'php'         => $row['env']['php'] ?? '',
					'series'      => 0,
				];
			}
			++$runs[ $id ]['series'];
		}

		return array_values( $runs );
	}

	private function select( string $selector ): array {
		return array_values(
			array_filter(
				$this->rows,
				fn( $row ) => str_starts_with( $row['run_id'], $selector )
					|| ( $row['label'] ?? '' ) === $selector
					|| ( $row['git']['branch'] ?? '' ) === $selector
					|| ( strlen( $selector ) >= 7 && str_starts_with( $row['git']['sha'] ?? '', $selector ) )
			)
		);
	}

	/**
	 * The latest run recorded before the selected rows that measured at least one of the same series
	 * (same source, subject, parameters and machine).
	 */
	private function previousRun( array $current ): ?string {
		$first   = $current[0];
		$exclude = array_column( $current, 'run_id' );
		$keys    = array_flip( array_map( [ self::class, 'seriesKey' ], $current ) );
		$found   = null;
		foreach ( $this->rows as $row ) {
			if ( $row['recorded_at'] <= $first['recorded_at']
				&& ! in_array( $row['run_id'], $exclude, true )
				&& isset( $keys[ self::seriesKey( $row ) ] ) ) {
				$found = $row['run_id'];
			}
		}

		return $found;
	}

	private static function seriesKey( array $row ): string {
		$params = $row['params'] ?? [];
		ksort( $params );

		return implode( '|', [ $row['source'] ?? '', $row['subject'], json_encode( $params ), $row['env']['machine'] ?? '' ] );
	}

	/**
	 * Pools samples per series.
	 */
	private function summarize( array $rows ): array {
		$series = [];
		foreach ( $rows as $row ) {
			$params = $row['params'] ?? [];
			ksort( $params );
			$key = self::seriesKey( $row );
			if ( ! isset( $series[ $key ] ) ) {
				$series[ $key ] = [
					'key'     => $key,
					'source'  => $row['source'] ?? '',
					'subject' => $row['subject'],
					'params'  => $params,
					'machine' => $row['env']['machine'] ?? '',
					'runs'    => [],
					'samples' => [],
				];
			}
			$series[ $key ]['runs'][ $row['run_id'] ] = true;
			array_push( $series[ $key ]['samples'], ...$row['samples'] );
		}

		foreach ( $series as &$entry ) {
			$entry['runs']  = count( $entry['runs'] );
			$entry['stats'] = Stats::describe( $entry['samples'] );
			unset( $entry['samples'] );
		}

		return array_values( $series );
	}

	/**
	 * One line per subject (and size), one column per cache mode.
	 */
	private function cacheMatrix( array $results ): array {
		$matrix = [];
		foreach ( $results as $result ) {
			if ( ! isset( $result['params']['cache'] ) ) {
				continue;
			}
			$params = $result['params'];
			$mode   = $params['cache'];
			unset( $params['cache'] );
			$key = $result['subject'] . json_encode( $params ) . $result['machine'];

			$matrix[ $key ]['subject']        = $result['subject'];
			$matrix[ $key ]['params']         = $params;
			$matrix[ $key ]['modes'][ $mode ] = $result['stats']['median'];
		}

		return array_values( $matrix );
	}

	private function compare( array $baseline, array $candidate, bool $anyMachine ): array {
		$index = [];
		foreach ( $baseline as $result ) {
			$key           = $anyMachine ? $result['source'] . $result['subject'] . json_encode( $result['params'] ) : $result['key'];
			$index[ $key ] = $result;
		}

		$comparison = [];
		foreach ( $candidate as $result ) {
			$key = $anyMachine ? $result['source'] . $result['subject'] . json_encode( $result['params'] ) : $result['key'];
			if ( ! isset( $index[ $key ] ) ) {
				continue;
			}
			$before = $index[ $key ]['stats'];
			$after  = $result['stats'];
			$change = $before['median'] > 0 ? ( $after['median'] - $before['median'] ) / $before['median'] * 100 : 0.0;
			// medians of few samples are noisy: require the change to exceed the observed spread
			$threshold    = max( self::MIN_SIGNIFICANT_CHANGE, 2 * max( $before['rstdev'], $after['rstdev'] ) );
			$comparison[] = [
				'subject'   => $result['subject'],
				'params'    => $result['params'],
				'baseline'  => $before['median'],
				'candidate' => $after['median'],
				'change'    => $change,
				'threshold' => $threshold,
				'verdict'   => abs( $change ) < $threshold ? 'noise' : ( $change < 0 ? 'faster' : 'slower' ),
			];
		}

		return $comparison;
	}

	public static function render( array $analysis, string $format ): string {
		return match ( $format ) {
			'json' => json_encode( $analysis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n",
			'csv' => self::renderCsv( $analysis ),
			default => self::renderMarkdown( $analysis ),
		};
	}

	private static function renderMarkdown( array $analysis ): string {
		if ( ! $analysis['runs'] ) {
			return "No results recorded yet. Run: composer bench\n";
		}

		$out  = "## Recorded runs\n\n";
		$out .= self::table(
			[ 'run', 'recorded (UTC)', 'label', 'source', 'git', 'machine', 'php', 'series' ],
			array_map(
				fn( $run ) => [
					substr( $run['run_id'], 0, 8 ),
					substr( str_replace( 'T', ' ', $run['recorded_at'] ), 0, 16 ),
					$run['label'],
					$run['source'],
					( $run['git']['branch'] ?? '' ) . '@' . substr( $run['git']['sha'] ?? '', 0, 7 ) . ( ! empty( $run['git']['dirty'] ) ? '+dirty' : '' ),
					$run['machine'],
					$run['php'],
					$run['series'],
				],
				$analysis['runs']
			)
		);

		$out .= "\n## Results: " . self::selector( $analysis['candidate'] ) . "\n\n";
		$out .= self::table(
			[ 'subject', 'params', 'median', 'p90', 'min', 'max', 'rstdev', 'n' ],
			array_map(
				fn( $result ) => [
					$result['subject'],
					self::params( $result['params'] ),
					self::ms( $result['stats']['median'] ),
					self::ms( $result['stats']['p90'] ),
					self::ms( $result['stats']['min'] ),
					self::ms( $result['stats']['max'] ),
					sprintf( '%.1f%%', $result['stats']['rstdev'] ),
					$result['stats']['n'],
				],
				$analysis['results']
			)
		);

		if ( $analysis['cache'] ) {
			$out .= "\n## Cache modes (median)\n\n";
			$out .= self::table(
				[ 'subject', 'params', 'disabled', 'cold', 'warm', 'warm vs disabled', 'cold vs disabled' ],
				array_map(
					fn( $line ) => [
						$line['subject'],
						self::params( $line['params'] ),
						self::ms( $line['modes']['disabled'] ?? null ),
						self::ms( $line['modes']['cold'] ?? null ),
						self::ms( $line['modes']['warm'] ?? null ),
						self::ratio( $line['modes']['disabled'] ?? null, $line['modes']['warm'] ?? null ),
						self::ratio( $line['modes']['disabled'] ?? null, $line['modes']['cold'] ?? null ),
					],
					$analysis['cache']
				)
			);
		}

		if ( $analysis['comparison'] ) {
			$out .= "\n## Comparison: " . self::selector( $analysis['baseline'] ) . ' -> ' . self::selector( $analysis['candidate'] ) . "\n\n";
			$out .= self::table(
				[ 'subject', 'params', 'baseline', 'candidate', 'change', 'noise threshold', 'verdict' ],
				array_map(
					fn( $line ) => [
						$line['subject'],
						self::params( $line['params'] ),
						self::ms( $line['baseline'] ),
						self::ms( $line['candidate'] ),
						sprintf( '%+.1f%%', $line['change'] ),
						sprintf( '±%.1f%%', $line['threshold'] ),
						$line['verdict'],
					],
					$analysis['comparison']
				)
			);
		}

		return $out;
	}

	private static function renderCsv( array $analysis ): string {
		$handle = fopen( 'php://temp', 'r+' );
		fputcsv( $handle, [ 'run', 'source', 'subject', 'params', 'machine', 'runs', 'n', 'median_us', 'p90_us', 'min_us', 'max_us', 'mean_us', 'rstdev_pct' ] );
		foreach ( $analysis['results'] as $result ) {
			$stats = $result['stats'];
			fputcsv( $handle, [ $analysis['candidate'], $result['source'], $result['subject'], self::params( $result['params'] ), $result['machine'], $result['runs'], $stats['n'], round( $stats['median'] ), round( $stats['p90'] ), round( $stats['min'] ), round( $stats['max'] ), round( $stats['mean'] ), round( $stats['rstdev'], 2 ) ] );
		}
		rewind( $handle );

		return stream_get_contents( $handle );
	}

	/**
	 * Run ids are long hashes, show them like git does.
	 */
	private static function selector( string $selector ): string {
		return preg_match( '/^[0-9a-f]{16,}$/', $selector ) ? substr( $selector, 0, 8 ) : $selector;
	}

	private static function table( array $header, array $rows ): string {
		$line = fn( array $cells ) => '| ' . implode( ' | ', array_map( 'strval', $cells ) ) . " |\n";

		return $line( $header ) . $line( array_fill( 0, count( $header ), '---' ) ) . implode( '', array_map( $line, $rows ) );
	}

	private static function params( array $params ): string {
		$format = fn( $value ) => is_bool( $value ) ? var_export( $value, true ) : ( is_scalar( $value ) ? (string) $value : json_encode( $value ) );

		return implode( ', ', array_map( fn( $key, $value ) => "$key=" . $format( $value ), array_keys( $params ), $params ) );
	}

	private static function ms( ?float $microseconds ): string {
		if ( $microseconds === null ) {
			return '-';
		}
		$ms = $microseconds / 1000;

		return $ms >= 100 ? sprintf( '%.0f ms', $ms ) : sprintf( '%.2f ms', $ms );
	}

	/**
	 * How much faster (or slower) $variant is than $reference.
	 */
	private static function ratio( ?float $reference, ?float $variant ): string {
		if ( ! $reference || ! $variant ) {
			return '-';
		}

		return $variant <= $reference
			? sprintf( '%.1fx faster', $reference / $variant )
			: sprintf( '%.1fx slower', $variant / $reference );
	}
}
