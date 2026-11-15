<?php

namespace CommonsBooking\Tests\API\GBFS;

use CommonsBooking\Tests\API\CB_REST_Route_UnitTestCase;

class StationInformationRouteTest extends CB_REST_Route_UnitTestCase {

	protected $ENDPOINT = '/commonsbooking/v1/station_information.json';

	protected $SCHEMA = self::GBFS_SCHEMA_DIR . 'station_information.json';
}
