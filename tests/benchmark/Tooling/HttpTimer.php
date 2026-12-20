<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Measures page response times of a running WordPress site (local wp-env, staging or production).
 *
 * Needs only PHP with ext-curl, no test environment. Requests are sequential over a reused connection,
 * so the samples describe server time, not TLS handshakes. Primary metric: time to first byte.
 */
final class HttpTimer {

	/**
	 * @param string[] $urls
	 * @param array    $options requests, warmup, headers[], keep_host, bust, label
	 *
	 * @return array[] rows
	 */
	public static function measure( array $urls, array $options ): array {
		$context           = ResultStore::localContext( $options['label'] );
		$context['run_id'] = ResultStore::newRunId();
		$context['source'] = 'http';

		$curl = curl_init();
		curl_setopt_array(
			$curl,
			[
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_TIMEOUT        => 120,
				CURLOPT_HTTPHEADER     => $options['headers'],
				CURLOPT_USERAGENT      => 'commonsbooking-bench/1',
			]
		);

		$rows = [];
		foreach ( $urls as $url ) {
			$ttfb   = [];
			$total  = [];
			$status = [];
			for ( $i = 0; $i < $options['warmup'] + $options['requests']; $i++ ) {
				curl_setopt( $curl, CURLOPT_URL, $options['bust'] ? self::bust( $url ) : $url );
				if ( curl_exec( $curl ) === false ) {
					throw new \RuntimeException( "Request to $url failed: " . curl_error( $curl ) );
				}
				if ( $i < $options['warmup'] ) {
					continue;
				}
				$ttfb[]   = (float) curl_getinfo( $curl, CURLINFO_STARTTRANSFER_TIME_T );
				$total[]  = (float) curl_getinfo( $curl, CURLINFO_TOTAL_TIME_T );
				$status[] = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
			}

			$parts  = parse_url( $url );
			$host   = $parts['host'] ?? '';
			$non200 = array_filter( $status, fn( $code ) => $code !== 200 );
			$rows[] = $context + [
				'subject' => ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ),
				'params'  => [
					'host' => $options['keep_host'] ? $host : substr( sha1( $host ), 0, 10 ),
				],
				'revs'    => 1,
				'unit'    => 'us',
				'samples' => $ttfb,
				'stats'   => Stats::describe( $ttfb ),
				'extra'   => [
					'metric'      => 'ttfb',
					'total_stats' => Stats::describe( $total ),
					'status'      => array_count_values( $status ),
				],
			];
			if ( $non200 ) {
				fwrite( STDERR, sprintf( "Warning: %d of %d responses for %s were not HTTP 200\n", count( $non200 ), count( $status ), $url ) );
			}
		}
		curl_close( $curl );

		return $rows;
	}

	/**
	 * Adds a random query argument so that page caches / CDNs are bypassed. The plugin's own cache keys
	 * are built from function arguments and known query vars, so the plugin cache is still used.
	 */
	private static function bust( string $url ): string {
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'cb_bench=' . bin2hex( random_bytes( 4 ) );
	}
}
