<?php

namespace CommonsBooking\Tests\API;

use CommonsBooking\API\SchemaValidator;
use CommonsBooking\Tests\CPTCreationTrait;

/**
 * Abstract test case which implicitly tests REST Routes
 * and provides helpers to create the post types used by all route endpoints.
 *
 * Each route test validates the route response against the json schema in $SCHEMA.
 */
class CB_REST_Route_UnitTestCase extends CB_REST_UnitTestCase {

	use CPTCreationTrait;

	const CURRENT_DATE = '2021-05-21';

	const COMMONS_API_SCHEMA_DIR = COMMONSBOOKING_PLUGIN_DIR . 'includes/commons-api-json-schema/';

	const GBFS_SCHEMA_DIR = COMMONSBOOKING_PLUGIN_DIR . 'includes/gbfs-json-schema/';

	protected $ENDPOINT;

	/**
	 * Local path of the json schema the response of $ENDPOINT has to match.
	 *
	 * @var string
	 */
	protected $SCHEMA;

	public function setUp(): void {
		parent::setUp();

		// Schema errors are reported by assertMatchesJsonSchema, the runtime validation would end the test run.
		add_filter( 'commonsbooking_api_runtime_validation', '__return_false' );
	}

	public function testRoute() {
		$this->assertNotNull( $this->ENDPOINT );
		$routes = $this->server->get_routes();
		$this->assertArrayHasKey( $this->ENDPOINT, $routes );
	}

	public function testResponseMatchesSchema() {
		$response = rest_do_request( new \WP_REST_Request( 'GET', $this->ENDPOINT ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertMatchesJsonSchema( $response->get_data(), $this->SCHEMA );
	}

	/**
	 * Asserts that $data is valid against the json schema file at $schemaPath.
	 *
	 * @param mixed  $data       Response data.
	 * @param string $schemaPath Local path of the schema file.
	 */
	protected function assertMatchesJsonSchema( $data, string $schemaPath ): void {
		$this->assertNotNull( $schemaPath, 'No schema defined for ' . static::class );
		$this->assertTrue( SchemaValidator::isAvailable(), 'opis/json-schema (v2) is not loaded, run composer install with dev dependencies.' );

		$errors = SchemaValidator::validate( $data, $schemaPath );

		$this->assertNull(
			$errors,
			'Response does not match schema ' . basename( $schemaPath ) . ': ' . wp_json_encode( $errors, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);
	}

	protected function tearDown(): void {
		remove_filter( 'commonsbooking_api_runtime_validation', '__return_false' );
		$this->tearDownAllPosts();
		parent::tearDown();
	}
}
