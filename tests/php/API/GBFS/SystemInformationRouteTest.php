<?php

namespace CommonsBooking\Tests\API\GBFS;

use CommonsBooking\Tests\API\CB_REST_Route_UnitTestCase;

class SystemInformationRouteTest extends CB_REST_Route_UnitTestCase {

	protected $ENDPOINT = '/commonsbooking/v1/system_information.json';

	protected $SCHEMA = self::GBFS_SCHEMA_DIR . 'system_information.json';
}
