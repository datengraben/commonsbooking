<?php

namespace CommonsBooking\Tests\API\GBFS;

use CommonsBooking\Tests\API\CB_REST_Route_UnitTestCase;

class StationStatusRouteTest extends CB_REST_Route_UnitTestCase {

	protected $ENDPOINT = '/commonsbooking/v1/station_status.json';

	protected $SCHEMA = self::GBFS_SCHEMA_DIR . 'station_status.json';
}
