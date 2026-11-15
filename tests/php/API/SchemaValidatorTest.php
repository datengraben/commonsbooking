<?php

namespace CommonsBooking\Tests\API;

use CommonsBooking\API\BaseRoute;
use CommonsBooking\API\SchemaValidator;

class SchemaValidatorTest extends \WP_UnitTestCase {

	const PROJECTS_SCHEMA = BaseRoute::SCHEMA_PATH . 'commons-api.projects.schema.json';

	const ITEMS_SCHEMA = BaseRoute::SCHEMA_PATH . 'commons-api.items.schema.json';

	public function testIsAvailable() {
		// opis/json-schema is a dev dependency, therefore always present in the test environment.
		$this->assertTrue( SchemaValidator::isAvailable() );
	}

	public function testValidData() {
		$data = (object) [
			'projects' => [
				(object) [
					'id'   => '1',
					'name' => 'Project',
					'url'  => 'https://example.org',
				],
			],
		];

		$this->assertNull( SchemaValidator::validate( $data, self::PROJECTS_SCHEMA ) );
	}

	public function testInvalidData() {
		$data = (object) [
			'projects' => [
				(object) [
					'id'  => 1, // must be a string
					'url' => 'https://example.org',
				],
			],
		];

		$errors = SchemaValidator::validate( $data, self::PROJECTS_SCHEMA );

		$this->assertIsArray( $errors );
		$this->assertFalse( $errors['valid'] );
		$this->assertNotEmpty( $errors['errors'] );
	}

	/**
	 * Items schema references other schemas by their remote $id, which have to be resolved locally.
	 */
	public function testResolvesRemoteRefsLocally() {
		$data = (object) [
			'items'        => [],
			'locations'    => (object) [
				'type'     => 'FeatureCollection',
				'features' => [],
			],
			'availability' => [],
			'owners'       => [],
			'projects'     => [
				(object) [
					'id'   => '1',
					'name' => 'Project',
					'url'  => 'https://example.org',
				],
			],
		];

		$this->assertNull( SchemaValidator::validate( $data, self::ITEMS_SCHEMA ) );

		// must be a string, only detected via $ref to the projects schema
		$data->projects[0]->id = 1;

		$errors = SchemaValidator::validate( $data, self::ITEMS_SCHEMA );

		$this->assertIsArray( $errors );
		$this->assertFalse( $errors['valid'] );
	}

	public function testMissingSchemaFile() {
		$this->expectException( \RuntimeException::class );
		@SchemaValidator::validate( new \stdClass(), BaseRoute::SCHEMA_PATH . 'does-not-exist.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
