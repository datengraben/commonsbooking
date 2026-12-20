<?php

namespace CommonsBooking\Tests\Benchmark\Tooling;

/**
 * Converts a phpbench XML dump (phpbench run --dump-file=..., or a stored run) into result rows.
 */
final class PhpbenchImporter {

	/**
	 * @param string     $xmlFile
	 * @param string     $label
	 * @param array|null $context local context (git, env) to use instead of the one recorded in the dump
	 *
	 * @return array[] rows
	 */
	public static function import( string $xmlFile, string $label, ?array $context = null ): array {
		$dom = new \DOMDocument();
		if ( ! @$dom->load( $xmlFile ) ) {
			throw new \RuntimeException( "Cannot read phpbench XML dump $xmlFile" );
		}
		$xpath = new \DOMXPath( $dom );
		$rows  = [];

		foreach ( $xpath->query( '//suite' ) as $suite ) {
			$env  = self::readEnv( $xpath, $suite );
			$base = $context ?? self::contextFromEnv( $env, $label, $suite->getAttribute( 'date' ) );

			// phpbench uuids start with a timestamp and share prefixes, use an own random id
			$base['run_id']         = ResultStore::newRunId();
			$base['source']         = 'phpbench';
			$base['label']          = $label;
			$base['env']['sampler'] = $env['sampler'] ?? [];

			foreach ( $xpath->query( 'benchmark/subject/variant', $suite ) as $variant ) {
				$subject   = $variant->parentNode;
				$benchmark = $subject->parentNode;
				$name      = self::shortClass( $benchmark->getAttribute( 'class' ) ) . '::' . $subject->getAttribute( 'name' );

				if ( $xpath->query( 'errors/error', $variant )->length > 0 ) {
					fwrite( STDERR, "Skipping $name: variant has errors\n" );
					continue;
				}

				$samples = [];
				foreach ( $xpath->query( 'iteration', $variant ) as $iteration ) {
					$revs      = max( 1, (int) $iteration->getAttribute( 'time-revs' ) );
					$samples[] = (float) $iteration->getAttribute( 'time-net' ) / $revs;
				}
				if ( ! $samples ) {
					continue;
				}

				$parameterSet = $xpath->query( 'parameter-set', $variant )->item( 0 );
				$rows[]       = $base + [
					'subject' => $name,
					'params'  => $parameterSet ? self::readParameters( $xpath, $parameterSet ) : [],
					'revs'    => (int) $variant->getAttribute( 'revs' ),
					'unit'    => 'us',
					'samples' => $samples,
					'stats'   => Stats::describe( $samples ),
					'extra'   => [ 'phpbench_run' => $suite->getAttribute( 'uuid' ) ],
				];
			}
		}

		return $rows;
	}

	private static function readEnv( \DOMXPath $xpath, \DOMElement $suite ): array {
		$env = [];
		foreach ( $xpath->query( 'env/*/value', $suite ) as $value ) {
			$env[ $value->parentNode->nodeName ][ $value->getAttribute( 'name' ) ] = $value->textContent;
		}

		return $env;
	}

	private static function contextFromEnv( array $env, string $label, string $date ): array {
		$vcs = $env['vcs'] ?? $env['git'] ?? [];

		return [
			'schema'      => ResultStore::SCHEMA,
			'recorded_at' => $date ? gmdate( 'c', strtotime( $date ) ) : gmdate( 'c' ),
			'label'       => $label,
			'git'         => [
				'branch' => $vcs['branch'] ?? '',
				'sha'    => $vcs['version'] ?? '',
				'dirty'  => null,
			],
			'env'         => [
				'php'     => $env['php']['version'] ?? '',
				'os'      => $env['uname']['os'] ?? '',
				'machine' => ResultStore::machineId( $env['uname']['host'] ?? '', $env['uname']['machine'] ?? '', $env['uname']['os'] ?? '' ),
				'opcache' => ( $env['opcache']['enabled'] ?? '' ) === '1',
				'xdebug'  => ( $env['php']['xdebug'] ?? '' ) === '1',
			],
		];
	}

	private static function readParameters( \DOMXPath $xpath, \DOMElement $parent ): array {
		$params = [];
		foreach ( $xpath->query( 'parameter', $parent ) as $parameter ) {
			$name = $parameter->getAttribute( 'name' );
			$type = $parameter->getAttribute( 'type' );
			if ( $type === 'collection' ) {
				$params[ $name ] = self::readParameters( $xpath, $parameter );
				continue;
			}
			$value = $parameter->getAttribute( 'value' );
			settype( $value, in_array( $type, [ 'integer', 'double', 'boolean' ], true ) ? $type : 'string' );
			$params[ $name ] = $value;
		}
		ksort( $params );

		return $params;
	}

	private static function shortClass( string $class ): string {
		$parts = explode( '\\', trim( $class, '\\' ) );

		return end( $parts );
	}
}
