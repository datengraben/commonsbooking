<?php

namespace CommonsBooking\API;

use RuntimeException;

/**
 * Optional JSON schema validation of API responses.
 *
 * Uses opis/json-schema (v2) when it is loaded. The library is a dev dependency
 * and is not part of the distributed plugin. Developers who want runtime
 * validation have to make the unprefixed Opis classes available themselves
 * (see TECHNICAL.md). Unit tests use the dev dependency directly.
 */
class SchemaValidator {

	/**
	 * Prefix of $id used in commons-api schemas (currently the URL of the GitHub repo).
	 */
	const SCHEMA_URL = 'https://github.com/wielebenwir/commons-api/blob/master/';

	/**
	 * Returns true if a compatible opis/json-schema (v2) is loaded.
	 *
	 * @return bool
	 */
	public static function isAvailable(): bool {
		return class_exists( '\Opis\JsonSchema\Validator' )
			&& class_exists( '\Opis\JsonSchema\Errors\ErrorFormatter' );
	}

	/**
	 * Validates data against the schema file at $schemaPath.
	 *
	 * @param mixed  $data       Decoded json data (stdClass, arrays, scalars) to validate.
	 * @param string $schemaPath Local path of the .schema.json file.
	 *
	 * @throws RuntimeException If opis/json-schema is not available or the schema file is unreadable.
	 * @return array|null Formatted errors ('basic' output format), null if data is valid.
	 */
	public static function validate( $data, string $schemaPath ): ?array {
		if ( ! self::isAvailable() ) {
			throw new RuntimeException( 'opis/json-schema (v2) is not available.' );
		}

		$schema = file_get_contents( $schemaPath ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( $schema === false ) {
			throw new RuntimeException( 'Could not read schema json from ' . esc_html( $schemaPath ) );
		}

		$validator = new \Opis\JsonSchema\Validator();

		// Opis does not fetch remote $ref targets. Map schema URLs to local filesystem paths.
		$validator->resolver()->registerPrefix( self::SCHEMA_URL, BaseRoute::SCHEMA_PATH );

		$result = $validator->validate( $data, $schema );
		if ( ! $result->hasError() ) {
			return null;
		}

		return ( new \Opis\JsonSchema\Errors\ErrorFormatter() )->formatOutput( $result->error(), 'basic' );
	}
}
