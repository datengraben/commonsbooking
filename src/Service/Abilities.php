<?php

namespace CommonsBooking\Service;

use CommonsBooking\Model\Calendar;
use CommonsBooking\Model\Day;
use CommonsBooking\Repository\Booking;
use CommonsBooking\Repository\Item;
use CommonsBooking\Repository\Location;
use Exception;
use WP_Error;

/**
 * Registers CommonsBooking abilities with the WordPress Abilities API (WP >= 6.9).
 *
 * Abilities flagged with meta.mcp.public are exposed as MCP tools by the
 * WordPress MCP Adapter (https://github.com/WordPress/mcp-adapter).
 *
 * MVP: read-only abilities only. Write operations (create / cancel booking)
 * are intentionally not exposed yet.
 *
 * Can be disabled with the filter `commonsbooking_abilities_enabled`.
 */
class Abilities {

	const CATEGORY = 'commonsbooking';

	const DEFAULT_AVAILABILITY_DAYS = 14;

	const MAX_AVAILABILITY_DAYS = 31;

	/**
	 * Hooks into the Abilities API, if available.
	 */
	public static function init(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( self::class, 'registerCategory' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'registerAbilities' ) );
	}

	/**
	 * Whether abilities should be registered at all.
	 */
	public static function isEnabled(): bool {
		/**
		 * Filters whether CommonsBooking registers its abilities (and thereby MCP tools).
		 *
		 * @since 2.11.0
		 *
		 * @param bool $enabled default true
		 */
		return (bool) apply_filters( 'commonsbooking_abilities_enabled', true );
	}

	public static function registerCategory(): void {
		if ( ! self::isEnabled() || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'CommonsBooking', 'commonsbooking' ),
				'description' => __( 'Items, locations, availability and bookings of CommonsBooking.', 'commonsbooking' ),
			)
		);
	}

	/**
	 * Returns ability definitions keyed by ability name.
	 * Separated from registration so it can be tested without the Abilities API.
	 *
	 * @return array<string, array>
	 */
	public static function getDefinitions(): array {
		$readonlyMeta = array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			'mcp'          => array(
				'public' => true,
			),
		);

		$bookableOnlyInput = array(
			'type'                 => 'object',
			'properties'           => array(
				'bookable_only' => array(
					'type'        => 'boolean',
					'description' => 'Only return entries that currently have a bookable timeframe.',
					'default'     => true,
				),
			),
			'additionalProperties' => false,
			// Allows calling without input.
			'default'              => array(),
		);

		return array(
			'commonsbooking/list-items'        => array(
				'label'               => __( 'List items', 'commonsbooking' ),
				'description'         => __( 'Lists published CommonsBooking items (things that can be booked), with id, name, url, description and categories.', 'commonsbooking' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $bookableOnlyInput,
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'          => array( 'type' => 'integer' ),
							'name'        => array( 'type' => 'string' ),
							'url'         => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
							'categories'  => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
				),
				'execute_callback'    => array( self::class, 'listItems' ),
				'permission_callback' => '__return_true',
				'meta'                => $readonlyMeta,
			),
			'commonsbooking/list-locations'    => array(
				'label'               => __( 'List locations', 'commonsbooking' ),
				'description'         => __( 'Lists published CommonsBooking locations (pickup stations), with address, pickup instructions and coordinates if known.', 'commonsbooking' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $bookableOnlyInput,
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'                  => array( 'type' => 'integer' ),
							'name'                => array( 'type' => 'string' ),
							'url'                 => array( 'type' => 'string' ),
							'address'             => array( 'type' => 'string' ),
							'pickup_instructions' => array( 'type' => 'string' ),
							'latitude'            => array( 'type' => array( 'number', 'null' ) ),
							'longitude'           => array( 'type' => array( 'number', 'null' ) ),
						),
					),
				),
				'execute_callback'    => array( self::class, 'listLocations' ),
				'permission_callback' => '__return_true',
				'meta'                => $readonlyMeta,
			),
			'commonsbooking/get-availability'  => array(
				'label'               => __( 'Get availability', 'commonsbooking' ),
				'description'         => __( 'Returns bookable availability slots (start/end in ISO 8601) per item and location, starting today.', 'commonsbooking' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'item_id' => array(
							'type'        => 'integer',
							'description' => 'Restrict to one item. Omit for all bookable items.',
							'minimum'     => 1,
						),
						'days'    => array(
							'type'        => 'integer',
							'description' => 'Number of days to look ahead, starting today.',
							'minimum'     => 1,
							'maximum'     => self::MAX_AVAILABILITY_DAYS,
							'default'     => self::DEFAULT_AVAILABILITY_DAYS,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'item_id'     => array( 'type' => 'integer' ),
							'location_id' => array( 'type' => 'integer' ),
							'start'       => array( 'type' => 'string' ),
							'end'         => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback'    => array( self::class, 'getAvailability' ),
				'permission_callback' => '__return_true',
				'meta'                => $readonlyMeta,
			),
			'commonsbooking/list-my-bookings'  => array(
				'label'               => __( 'List my bookings', 'commonsbooking' ),
				'description'         => __( 'Lists bookings of the current user. Requires an authenticated user.', 'commonsbooking' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'include_past' => array(
							'type'        => 'boolean',
							'description' => 'Include bookings that already ended.',
							'default'     => false,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'            => array( 'type' => 'integer' ),
							'status'        => array( 'type' => 'string' ),
							'item_id'       => array( 'type' => array( 'integer', 'null' ) ),
							'item_name'     => array( 'type' => 'string' ),
							'location_id'   => array( 'type' => array( 'integer', 'null' ) ),
							'location_name' => array( 'type' => 'string' ),
							'start'         => array( 'type' => 'string' ),
							'end'           => array( 'type' => 'string' ),
							'url'           => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback'    => array( self::class, 'listMyBookings' ),
				'permission_callback' => 'is_user_logged_in',
				'meta'                => $readonlyMeta,
			),
		);
	}

	public static function registerAbilities(): void {
		if ( ! self::isEnabled() ) {
			return;
		}

		foreach ( self::getDefinitions() as $name => $args ) {
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * @param array|null $input
	 *
	 * @return array
	 */
	public static function listItems( $input = null ): array {
		$bookableOnly = self::boolInput( $input, 'bookable_only', true );
		$result       = array();

		foreach ( Item::get( array( 'post_status' => 'publish' ), $bookableOnly ) as $item ) {
			$terms    = get_the_terms( $item->ID, \CommonsBooking\Wordpress\CustomPostType\Item::getTaxonomyName() );
			$result[] = array(
				'id'          => (int) $item->ID,
				'name'        => (string) $item->post_title,
				'url'         => (string) get_permalink( $item->ID ),
				'description' => wp_strip_all_tags( (string) $item->post_content ),
				'categories'  => is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array(),
			);
		}

		return $result;
	}

	/**
	 * @param array|null $input
	 *
	 * @return array
	 */
	public static function listLocations( $input = null ): array {
		$bookableOnly = self::boolInput( $input, 'bookable_only', true );
		$result       = array();

		foreach ( Location::get( array( 'post_status' => 'publish' ), $bookableOnly ) as $location ) {
			// Stored coordinates only: no live geocoding from an MCP call.
			$latitude  = get_post_meta( $location->ID, 'geo_latitude', true );
			$longitude = get_post_meta( $location->ID, 'geo_longitude', true );

			$result[] = array(
				'id'                  => (int) $location->ID,
				'name'                => (string) $location->post_title,
				'url'                 => (string) get_permalink( $location->ID ),
				'address'             => (string) $location->formattedAddressOneLine(),
				'pickup_instructions' => wp_strip_all_tags( (string) $location->formattedPickupInstructionsOneLine() ),
				'latitude'            => $latitude !== '' ? (float) $latitude : null,
				'longitude'           => $longitude !== '' ? (float) $longitude : null,
			);
		}

		return $result;
	}

	/**
	 * @param array|null $input
	 *
	 * @return array|WP_Error
	 */
	public static function getAvailability( $input = null ) {
		$itemId = is_array( $input ) && ! empty( $input['item_id'] ) ? (int) $input['item_id'] : 0;
		$days   = is_array( $input ) && ! empty( $input['days'] ) ? (int) $input['days'] : self::DEFAULT_AVAILABILITY_DAYS;
		$days   = max( 1, min( self::MAX_AVAILABILITY_DAYS, $days ) );

		if ( $itemId ) {
			$post = get_post( $itemId );
			if ( ! $post || $post->post_type !== \CommonsBooking\Wordpress\CustomPostType\Item::$postType || $post->post_status !== 'publish' ) {
				return new WP_Error( 'commonsbooking_item_not_found', __( 'Item not found.', 'commonsbooking' ) );
			}
			$itemIds = array( $itemId );
		} else {
			$itemIds = array_map(
				function ( $item ) {
					return (int) $item->ID;
				},
				Item::get( array( 'post_status' => 'publish' ), true )
			);
		}

		$start = date( 'Y-m-d', current_time( 'timestamp' ) );
		$end   = date( 'Y-m-d', strtotime( '+' . ( $days - 1 ) . ' days', strtotime( $start ) ) );

		$result = array();
		try {
			foreach ( $itemIds as $id ) {
				$calendar = new Calendar( new Day( $start ), new Day( $end ), array(), array( $id ) );
				foreach ( $calendar->getAvailabilitySlots() as $slot ) {
					$result[] = array(
						'item_id'     => (int) $slot->itemId,
						'location_id' => (int) $slot->locationId,
						'start'       => (string) $slot->start,
						'end'         => (string) $slot->end,
					);
				}
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'commonsbooking_availability_error', $e->getMessage() );
		}

		return $result;
	}

	/**
	 * @param array|null $input
	 *
	 * @return array|WP_Error
	 */
	public static function listMyBookings( $input = null ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'commonsbooking_not_logged_in', __( 'Authentication required.', 'commonsbooking' ) );
		}

		$includePast = self::boolInput( $input, 'include_past', false );
		$now         = current_time( 'timestamp' );

		try {
			// Past bookings are filtered below: getForUser() caches per user, ignoring $minTimestamp.
			$bookings = Booking::getForCurrentUser( true );
		} catch ( Exception $e ) {
			return new WP_Error( 'commonsbooking_bookings_error', $e->getMessage() );
		}

		$userId = get_current_user_id();
		$result = array();
		foreach ( $bookings as $booking ) {
			// getForCurrentUser also returns bookings the user may *manage*; only list own ones.
			if ( (int) $booking->post_author !== $userId ) {
				continue;
			}
			if ( ! $includePast && $booking->getEndDate() < $now ) {
				continue;
			}

			$item     = $booking->getItem();
			$location = $booking->getLocation();

			$result[] = array(
				'id'            => (int) $booking->ID,
				'status'        => (string) $booking->post_status,
				'item_id'       => $item ? (int) $item->ID : null,
				'item_name'     => $item ? (string) $item->post_title : '',
				'location_id'   => $location ? (int) $location->ID : null,
				'location_name' => $location ? (string) $location->post_title : '',
				'start'         => wp_date( 'c', $booking->getStartDate(), new \DateTimeZone( 'UTC' ) ),
				'end'           => wp_date( 'c', $booking->getEndDate(), new \DateTimeZone( 'UTC' ) ),
				'url'           => (string) $booking->bookingLinkUrl(),
			);
		}

		return $result;
	}

	/**
	 * @param mixed  $input
	 * @param string $key
	 * @param bool   $default
	 */
	private static function boolInput( $input, string $key, bool $default ): bool {
		if ( ! is_array( $input ) || ! array_key_exists( $key, $input ) ) {
			return $default;
		}

		return (bool) $input[ $key ];
	}
}
