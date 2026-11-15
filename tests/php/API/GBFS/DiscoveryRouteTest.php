<?php

namespace CommonsBooking\Tests\API\GBFS;

use CommonsBooking\Tests\API\CB_REST_Route_UnitTestCase;

class DiscoveryRouteTest extends CB_REST_Route_UnitTestCase {

	protected $ENDPOINT = '/commonsbooking/v1/gbfs.json';

	protected $SCHEMA = self::GBFS_SCHEMA_DIR . 'gbfs.json';
}
