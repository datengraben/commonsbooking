<?php
/**
 * Benchmark tooling: run, import, http, analyze. See tests/benchmark/README.md.
 *
 * Usage: php bin/bench.php help
 *
 * @package CommonsBooking
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

require dirname( __DIR__ ) . '/vendor/autoload.php';

exit( \CommonsBooking\Tests\Benchmark\Tooling\Cli::main( $argv ) );
