<?php

namespace CommonsBooking\Tests\Model;

use CommonsBooking\Model\Timeframe;
use WP_Post;

/**
 * Timeframe whose meta fields live in memory instead of the database.
 *
 * Every Timeframe getter reads its data through CustomPost::getMeta(), so overriding that single method
 * detaches the model's pure logic (overlap checks, date / time arithmetic) from the database.
 * Use it for property-based tests that need thousands of timeframes per test run.
 *
 * Only logic that reads through getMeta() is covered. Methods that query repositories
 * (e.g. getBookable, isValid) still need real posts.
 */
class InMemoryTimeframe extends Timeframe {

	/**
	 * @var array<string, mixed>
	 */
	private array $meta;

	/**
	 * @param array<string, mixed> $meta post meta, keyed like the real post meta fields
	 * @param int                  $id   fake post id, never written to the database
	 */
	public function __construct( array $meta, int $id = 0 ) {
		parent::__construct(
			new WP_Post(
				(object) [
					'ID'          => $id,
					'post_type'   => \CommonsBooking\Wordpress\CustomPostType\Timeframe::getPostType(),
					'post_status' => 'publish',
				]
			)
		);
		$this->meta = $meta;
	}

	/**
	 * Mirrors get_post_meta( $id, $field, true ): an empty string for missing fields.
	 *
	 * @param string $field
	 *
	 * @return mixed
	 */
	public function getMeta( $field ) {
		return $this->meta[ $field ] ?? '';
	}
}
