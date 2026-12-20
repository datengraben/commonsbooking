<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Entry point of bin/bench.php, see tests/benchmark/README.md.
 */
final class Cli {

	const USAGE = <<<'TXT'
Usage: php bin/bench.php <command> [options]

  run       Run the phpbench suite, store and import the results, print the analysis
            --label=NAME        name of this run (default: current git branch)
            --size=small|medium|large   fixture size (default: small, or CB_BENCH_SIZE)
            --filter=PATTERN    only subjects matching PATTERN (phpbench --filter)
            --iterations=N      iterations per variant (default: 5, see phpbench.json)
            -- ARGS             further arguments are passed to phpbench

  import    Import phpbench XML dumps (e.g. from CI) into the results file
            FILE...  --label=NAME

  http      Measure response times (time to first byte) of pages of a running site
            --url=URL (repeatable)  --requests=10  --warmup=1  --label=NAME
            --header="Name: value" (repeatable)  --bust (random query arg against page caches)
            --keep-host (store the host name instead of a hash)

  analyze   Summarize results: runs, latest results, cache modes, comparison with the previous run
            --run=SEL  --baseline=SEL  --candidate=SEL  (run id prefix, label, git sha or branch)
            --format=md|csv|json  --limit=10  --any-machine

Common options:
  --results=FILE   results file to write / read (default: build/benchmark/results.jsonl, or CB_BENCH_RESULTS);
                   analyze also reads all *.jsonl in tests/benchmark/results/

TXT;

	public static function main( array $argv ): int {
		[ $command, $options, $positional, $passthrough ] = self::parse( array_slice( $argv, 1 ) );
		$results = $options['results'] ?? ResultStore::defaultPath();

		try {
			switch ( $command ) {
				case 'run':
					return self::run( $options, $passthrough, $results );
				case 'import':
					$label = $options['label'] ?? 'import';
					foreach ( $positional as $file ) {
						$rows = PhpbenchImporter::import( $file, $label );
						ResultStore::append( $results, $rows );
						self::out( sprintf( "Imported %d series from %s into %s\n", count( $rows ), $file, $results ) );
					}
					return 0;
				case 'http':
					return self::http( $options, $results );
				case 'analyze':
					$paths = isset( $options['results'] ) ? (array) $options['results'] : [ $results, ResultStore::sharedDir() ];
					self::out( self::analyze( $paths, $options ) );
					return 0;
				default:
					self::out( self::USAGE );
					return $command === 'help' || $command === null ? 0 : 1;
			}
		} catch ( \Throwable $e ) {
			fwrite( STDERR, 'Error: ' . $e->getMessage() . "\n" );
			return 1;
		}
	}

	private static function run( array $options, array $passthrough, string $results ): int {
		$root  = ResultStore::repoRoot();
		$label = $options['label'] ?? ResultStore::localContext( '' )['git']['branch'] ?: 'local';
		$size  = $options['size'] ?? ( getenv( 'CB_BENCH_SIZE' ) ?: 'small' );
		$dump  = "$root/build/benchmark/last-run.xml";
		if ( ! is_dir( dirname( $dump ) ) ) {
			mkdir( dirname( $dump ), 0777, true );
		}
		@unlink( $dump );

		putenv( "CB_BENCH_SIZE=$size" );
		$command = [
			PHP_BINARY,
			"$root/vendor/bin/phpbench",
			'run',
			'--config=' . "$root/phpbench.json",
			'--report=cb',
			'--dump-file=' . $dump,
			'--tag=' . preg_replace( '/[^\w.]+/', '_', $label ),
		];
		foreach ( [ 'filter', 'iterations' ] as $option ) {
			if ( isset( $options[ $option ] ) ) {
				$command[] = "--$option=" . $options[ $option ];
			}
		}
		$command = array_merge( $command, $passthrough );

		self::out( "Running benchmarks (label: $label, size: $size)\n" );
		passthru( implode( ' ', array_map( 'escapeshellarg', $command ) ), $exitCode );
		if ( ! is_file( $dump ) ) {
			fwrite( STDERR, "phpbench did not write $dump (exit code $exitCode)\n" );
			return $exitCode ?: 1;
		}

		$context = ResultStore::localContext( $label );
		$rows    = PhpbenchImporter::import( $dump, $label, $context );
		ResultStore::append( $results, $rows );
		self::out( sprintf( "\nStored %d series in %s\n\n", count( $rows ), $results ) );
		self::out( self::analyze( [ $results ], [ 'run' => $rows[0]['run_id'] ?? null ] ) );

		return $exitCode;
	}

	private static function http( array $options, string $results ): int {
		$urls = (array) ( $options['url'] ?? [] );
		if ( ! $urls ) {
			throw new \InvalidArgumentException( 'At least one --url is required' );
		}
		$rows = HttpTimer::measure(
			$urls,
			[
				'label'     => $options['label'] ?? 'http',
				'requests'  => max( 1, (int) ( $options['requests'] ?? 10 ) ),
				'warmup'    => max( 0, (int) ( $options['warmup'] ?? 1 ) ),
				'headers'   => (array) ( $options['header'] ?? [] ),
				'keep_host' => isset( $options['keep-host'] ),
				'bust'      => isset( $options['bust'] ),
			]
		);
		ResultStore::append( $results, $rows );
		self::out( sprintf( "Stored %d series in %s\n\n", count( $rows ), $results ) );
		self::out( self::analyze( [ $results ], [ 'run' => $rows[0]['run_id'] ] ) );

		return 0;
	}

	private static function analyze( array $paths, array $options ): string {
		$analysis = ( new Analyzer( ResultStore::read( $paths ) ) )->analyze(
			array_filter(
				[
					'run'         => $options['run'] ?? null,
					'baseline'    => $options['baseline'] ?? null,
					'candidate'   => $options['candidate'] ?? null,
					'limit'       => isset( $options['limit'] ) ? (int) $options['limit'] : null,
					'any_machine' => isset( $options['any-machine'] ),
				],
				fn( $value ) => $value !== null && $value !== false
			)
		);

		return Analyzer::render( $analysis, $options['format'] ?? 'md' );
	}

	/**
	 * Minimal argument parser: --key=value, --flag, repeated keys become arrays, "--" ends parsing.
	 *
	 * @return array{0: ?string, 1: array, 2: string[], 3: string[]}
	 */
	private static function parse( array $args ): array {
		$command     = null;
		$options     = [];
		$positional  = [];
		$passthrough = [];
		while ( $args ) {
			$arg = array_shift( $args );
			if ( $arg === '--' ) {
				$passthrough = $args;
				break;
			}
			if ( str_starts_with( $arg, '--' ) ) {
				[ $key, $value ] = array_pad( explode( '=', substr( $arg, 2 ), 2 ), 2, true );
				$options[ $key ] = isset( $options[ $key ] ) ? array_merge( (array) $options[ $key ], [ $value ] ) : $value;
			} elseif ( $command === null ) {
				$command = $arg;
			} else {
				$positional[] = $arg;
			}
		}

		return [ $command, $options, $positional, $passthrough ];
	}

	private static function out( string $text ): void {
		fwrite( STDOUT, $text );
	}
}
