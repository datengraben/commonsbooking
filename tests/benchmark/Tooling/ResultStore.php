<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Append-only JSON Lines store: one line per measured variant (subject + parameters) of one run.
 *
 * Row schema (version 1):
 *  schema, run_id, recorded_at, source (phpbench|http), label, git{branch, sha, dirty},
 *  env{php, os, machine, opcache, xdebug, ...}, subject, params{}, revs, unit ("us"),
 *  samples[] (time per revolution / request), stats{n, min, max, mean, median, p90, stdev, rstdev}, extra{}
 */
final class ResultStore {

	const SCHEMA = 1;

	public static function repoRoot(): string {
		return dirname( __DIR__, 3 );
	}

	public static function defaultPath(): string {
		return getenv( 'CB_BENCH_RESULTS' ) ?: self::repoRoot() . '/build/benchmark/results.jsonl';
	}

	/**
	 * Results committed by contributors, read by "analyze" in addition to the local file.
	 */
	public static function sharedDir(): string {
		return self::repoRoot() . '/tests/benchmark/results';
	}

	public static function append( string $path, array $rows ): void {
		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0777, true );
		}
		$lines = '';
		foreach ( $rows as $row ) {
			$lines .= json_encode( $row, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n";
		}
		file_put_contents( $path, $lines, FILE_APPEND | LOCK_EX );
	}

	/**
	 * @param string[] $paths files or directories (all *.jsonl inside)
	 *
	 * @return array[] rows, invalid lines are skipped with a warning on STDERR
	 */
	public static function read( array $paths ): array {
		$files = [];
		foreach ( $paths as $path ) {
			if ( is_dir( $path ) ) {
				$files = array_merge( $files, glob( rtrim( $path, '/' ) . '/*.jsonl' ) ?: [] );
			} elseif ( is_file( $path ) ) {
				$files[] = $path;
			}
		}

		$rows = [];
		foreach ( array_unique( $files ) as $file ) {
			foreach ( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $number => $line ) {
				$row = json_decode( $line, true );
				if ( ! is_array( $row ) || ! isset( $row['run_id'], $row['subject'], $row['samples'] ) ) {
					fwrite( STDERR, sprintf( "Skipping invalid line %d in %s\n", $number + 1, $file ) );
					continue;
				}
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * Context shared by all rows recorded on this machine right now.
	 */
	public static function localContext( string $label ): array {
		$git = fn( string $args ) => trim( (string) shell_exec( 'git -C ' . escapeshellarg( self::repoRoot() ) . " $args 2>/dev/null" ) );

		return [
			'schema'      => self::SCHEMA,
			'recorded_at' => gmdate( 'c' ),
			'label'       => $label,
			'git'         => [
				'branch' => $git( 'rev-parse --abbrev-ref HEAD' ),
				'sha'    => $git( 'rev-parse HEAD' ),
				'dirty'  => $git( 'status --porcelain --untracked-files=no' ) !== '',
			],
			'env'         => [
				'php'     => PHP_VERSION,
				'os'      => PHP_OS_FAMILY,
				'machine' => self::machineId( php_uname( 'n' ), php_uname( 'm' ), php_uname( 's' ) ),
				'opcache' => function_exists( 'opcache_get_status' ) && (bool) ini_get( 'opcache.enable_cli' ),
				'xdebug'  => extension_loaded( 'xdebug' ),
			],
		];
	}

	/**
	 * Anonymous, stable machine identifier (results are meant to be shared, host names are not).
	 */
	public static function machineId( string $host, string $arch, string $os ): string {
		return substr( sha1( "$host|$arch|$os" ), 0, 10 );
	}

	public static function newRunId(): string {
		return bin2hex( random_bytes( 8 ) );
	}
}
