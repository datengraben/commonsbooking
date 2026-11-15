<?php

namespace CommonsBooking\Tests\API;

class ProjectsRouteTest extends CB_REST_Route_UnitTestCase {

	protected $ENDPOINT = '/commonsbooking/v1/projects';

	protected $SCHEMA = self::COMMONS_API_SCHEMA_DIR . 'commons-api.projects.schema.json';
}
