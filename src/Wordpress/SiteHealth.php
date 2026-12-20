<?php

namespace CommonsBooking\Wordpress;

use CommonsBooking\Settings\Settings;
use CommonsBooking\Wordpress\CustomPostType\Booking;
use CommonsBooking\Wordpress\CustomPostType\Item;
use CommonsBooking\Wordpress\CustomPostType\Location;
use CommonsBooking\Wordpress\CustomPostType\Map;
use CommonsBooking\Wordpress\CustomPostType\Restriction;
use CommonsBooking\Wordpress\CustomPostType\Timeframe;

/**
 * Adds a CommonsBooking section to Tools -> Site Health -> Info.
 *
 * The section contains only non-personal configuration data (feature flags, counts, versions),
 * so admins can copy it via "Copy site info to clipboard" for support requests or surveys.
 * Never add free-text option values here (API keys, mail templates, URLs, names, email addresses).
 */
class SiteHealth {

	const SECTION = 'commonsbooking';

	/**
	 * Option keys as stored in wp_options.
	 */
	const OPT_GENERAL      = COMMONSBOOKING_PLUGIN_SLUG . '_options_general';
	const OPT_BOOKINGCODES = COMMONSBOOKING_PLUGIN_SLUG . '_options_bookingcodes';
	const OPT_TEMPLATES    = COMMONSBOOKING_PLUGIN_SLUG . '_options_templates';
	const OPT_RESTRICTIONS = COMMONSBOOKING_PLUGIN_SLUG . '_options_restrictions';
	const OPT_REMINDER     = COMMONSBOOKING_PLUGIN_SLUG . '_options_reminder';
	const OPT_MIGRATION    = COMMONSBOOKING_PLUGIN_SLUG . '_options_migration';
	const OPT_EXPORT       = COMMONSBOOKING_PLUGIN_SLUG . '_options_export';
	const OPT_API          = COMMONSBOOKING_PLUGIN_SLUG . '_options_api';
	const OPT_ADVANCED     = COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options';

	/**
	 * Registers the filter.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'debug_information', array( self::class, 'addDebugInformation' ) );
	}

	/**
	 * Callback for the debug_information filter.
	 *
	 * @param array $info Site Health info sections.
	 *
	 * @return array
	 */
	public static function addDebugInformation( $info ): array {
		if ( ! is_array( $info ) ) {
			$info = array();
		}

		$info[ self::SECTION ] = array(
			'label'       => 'CommonsBooking',
			'description' => esc_html__( 'Plugin configuration without personal data. Copy it via "Copy site info to clipboard" when asking for support.', 'commonsbooking' ),
			'fields'      => self::getFields(),
		);

		return $info;
	}

	/**
	 * Collects all fields of the CommonsBooking section.
	 *
	 * @return array
	 */
	public static function getFields(): array {
		return array_merge(
			self::getVersionFields(),
			self::getCountFields(),
			self::getFeatureFields()
		);
	}

	/**
	 * @return array
	 */
	private static function getVersionFields(): array {
		$lastVersion = (string) get_option( \CommonsBooking\Service\Upgrade::VERSION_OPTION, '' );

		return array(
			'version'           => array(
				'label' => esc_html__( 'Version', 'commonsbooking' ),
				'value' => COMMONSBOOKING_VERSION . COMMONSBOOKING_VERSION_COMMENT,
			),
			'db_plugin_version' => array(
				'label' => esc_html__( 'Last upgraded from version', 'commonsbooking' ),
				'value' => '' !== $lastVersion ? $lastVersion : 'none',
			),
		);
	}

	/**
	 * Post counts per custom post type. Counts are not personal data.
	 *
	 * @return array
	 */
	private static function getCountFields(): array {
		$fields = array(
			'count_items'        => array(
				'label' => esc_html__( 'Items', 'commonsbooking' ),
				'value' => (string) self::countPublished( Item::$postType ),
			),
			'count_locations'    => array(
				'label' => esc_html__( 'Locations', 'commonsbooking' ),
				'value' => (string) self::countPublished( Location::$postType ),
			),
			'count_maps'         => array(
				'label' => esc_html__( 'Maps', 'commonsbooking' ),
				'value' => (string) self::countPublished( Map::$postType ),
			),
			'count_restrictions' => array(
				'label' => esc_html__( 'Restrictions', 'commonsbooking' ),
				'value' => (string) self::countPublished( Restriction::$postType ),
			),
			'count_timeframes'   => array(
				'label' => esc_html__( 'Timeframes', 'commonsbooking' ),
				'value' => self::formatCounts( self::countTimeframesByType() ),
			),
			'count_bookings'     => array(
				'label' => esc_html__( 'Bookings', 'commonsbooking' ),
				'value' => self::formatCounts( self::countByStatus( Booking::$postType ) ),
			),
		);

		return $fields;
	}

	/**
	 * Feature flags and non-sensitive select values.
	 *
	 * @return array
	 */
	private static function getFeatureFields(): array {
		$apiShares = Settings::getOption( self::OPT_API, 'api_share_group', false );
		$rules     = Settings::getOption( self::OPT_RESTRICTIONS, 'rules_group', false );
		$metadata  = Settings::getOption( self::OPT_ADVANCED, 'metadata', false );

		return array(
			'booking_comment'               => self::flagField( esc_html__( 'Booking comment', 'commonsbooking' ), self::OPT_GENERAL, 'booking-comment-active' ),
			'bookings_page_set'             => self::boolField( esc_html__( 'Bookings page set', 'commonsbooking' ), (bool) Settings::getOption( self::OPT_GENERAL, 'bookings_page', false ) ),
			'bookingcodes_ical_attachment'  => self::flagField( esc_html__( 'Booking codes mail: iCal attachment', 'commonsbooking' ), self::OPT_BOOKINGCODES, 'mail-booking-codes-attach-ical' ),
			'booking_mail_ics_attachment'   => self::flagField( esc_html__( 'Booking mail: iCal attachment', 'commonsbooking' ), self::OPT_TEMPLATES, 'emailtemplates_mail-booking_ics_attach' ),
			'contactinfo_unconfirmed'       => self::flagField( esc_html__( 'Show contact info for unconfirmed bookings', 'commonsbooking' ), self::OPT_TEMPLATES, 'show_contactinfo_unconfirmed' ),
			'image_listing_crop'            => self::flagField( esc_html__( 'Crop listing images', 'commonsbooking' ), self::OPT_TEMPLATES, 'image_listing_crop' ),
			'restrictions_no_cancel'        => self::flagField( esc_html__( 'Restrictions: no cancel on total breakdown', 'commonsbooking' ), self::OPT_RESTRICTIONS, 'restrictions-no-cancel-on-total-breakdown' ),
			'bookingrules_count_cancelled'  => self::flagField( esc_html__( 'Booking rules: count cancelled bookings', 'commonsbooking' ), self::OPT_RESTRICTIONS, 'bookingrules-count-cancelled' ),
			'bookingrules'                  => array(
				'label' => esc_html__( 'Booking rules', 'commonsbooking' ),
				'value' => self::formatCounts( self::countBookingRuleTypes( $rules ) ),
			),
			'reminder_pre_booking'          => self::flagField( esc_html__( 'Reminder: before booking', 'commonsbooking' ), self::OPT_REMINDER, 'pre-booking-reminder-activate' ),
			'reminder_post_booking'         => self::flagField( esc_html__( 'Reminder: after booking', 'commonsbooking' ), self::OPT_REMINDER, 'post-booking-notice-activate' ),
			'reminder_location_start'       => self::flagField( esc_html__( 'Location reminder: booking start', 'commonsbooking' ), self::OPT_REMINDER, 'booking-start-location-reminder-activate' ),
			'reminder_location_end'         => self::flagField( esc_html__( 'Location reminder: booking end', 'commonsbooking' ), self::OPT_REMINDER, 'booking-end-location-reminder-activate' ),
			'cb1_user_fields'               => self::flagField( esc_html__( 'CB1 user fields', 'commonsbooking' ), self::OPT_MIGRATION, 'enable-cb1-user-fields' ),
			'export_cron'                   => self::flagField( esc_html__( 'Timeframe export cron', 'commonsbooking' ), self::OPT_EXPORT, 'export-cron' ),
			'api_activated'                 => self::flagField( esc_html__( 'API activated', 'commonsbooking' ), self::OPT_API, 'api-activated' ),
			'api_key_not_required'          => self::flagField( esc_html__( 'API key not required', 'commonsbooking' ), self::OPT_API, 'apikey_not_required' ),
			'api_shares'                    => array(
				'label' => esc_html__( 'API shares (enabled / total)', 'commonsbooking' ),
				'value' => self::countEnabledApiShares( $apiShares ),
			),
			'custom_metadata_fields'        => array(
				'label' => esc_html__( 'Custom metadata fields', 'commonsbooking' ),
				'value' => (string) self::countMetadataLines( $metadata ),
			),
			'ical_feed'                     => self::flagField( esc_html__( 'iCalendar feed', 'commonsbooking' ), self::OPT_ADVANCED, 'feed_enabled' ),
			'cache_adapter'                 => array(
				'label' => esc_html__( 'Cache adapter', 'commonsbooking' ),
				'value' => self::sanitizeKey( Settings::getOption( self::OPT_ADVANCED, 'cache_adapter', false ), 'filesystem' ),
			),
			'cache_warmup_cron'             => array(
				'label' => esc_html__( 'Cache warmup cron', 'commonsbooking' ),
				'value' => self::sanitizeKey( Settings::getOption( self::OPT_ADVANCED, 'warmup_cron', false ), 'none' ),
			),
		);
	}

	/**
	 * Field for a CMB2 checkbox option ('on' when checked).
	 *
	 * @param string $label     Field label.
	 * @param string $optionKey Option name in wp_options.
	 * @param string $fieldId   Field id within the option array.
	 *
	 * @return array
	 */
	private static function flagField( string $label, string $optionKey, string $fieldId ): array {
		return self::boolField( $label, Settings::getOption( $optionKey, $fieldId, false ) === 'on' );
	}

	/**
	 * @param string $label   Field label.
	 * @param bool   $enabled Flag state.
	 *
	 * @return array
	 */
	private static function boolField( string $label, bool $enabled ): array {
		return array(
			'label' => $label,
			'value' => $enabled ? __( 'Yes', 'commonsbooking' ) : __( 'No', 'commonsbooking' ),
			'debug' => $enabled ? 'true' : 'false',
		);
	}

	/**
	 * Only allows short machine keys (select values), never free text.
	 *
	 * @param mixed  $value    Raw option value.
	 * @param string $fallback Returned for empty or non-string values.
	 *
	 * @return string
	 */
	private static function sanitizeKey( $value, string $fallback ): string {
		if ( ! is_string( $value ) || $value === '' ) {
			return $fallback;
		}

		return sanitize_key( $value );
	}

	/**
	 * @param string $postType Post type slug.
	 *
	 * @return int
	 */
	private static function countPublished( string $postType ): int {
		$counts = wp_count_posts( $postType );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * Counts posts per status, omitting empty statuses and auto-drafts.
	 *
	 * @param string $postType Post type slug.
	 *
	 * @return array status => count
	 */
	public static function countByStatus( string $postType ): array {
		$result = array();
		foreach ( (array) wp_count_posts( $postType ) as $status => $count ) {
			if ( $status === 'auto-draft' || (int) $count === 0 ) {
				continue;
			}
			$result[ $status ] = (int) $count;
		}
		ksort( $result );

		return $result;
	}

	/**
	 * Counts non-trashed timeframes per type (meta key 'type').
	 *
	 * @return array type label => count
	 */
	public static function countTimeframesByType(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off aggregate for the Site Health screen.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS type, COUNT(*) AS cnt
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'type'
				WHERE p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft')
				GROUP BY pm.meta_value",
				Timeframe::$postType
			)
		);

		$names = array(
			Timeframe::OPENING_HOURS_ID    => 'opening_hours',
			Timeframe::BOOKABLE_ID         => 'bookable',
			Timeframe::HOLIDAYS_ID         => 'holidays',
			Timeframe::OFF_HOLIDAYS_ID     => 'official_holidays',
			Timeframe::REPAIR_ID           => 'repair',
			Timeframe::BOOKING_ID          => 'booking',
			Timeframe::BOOKING_CANCELED_ID => 'booking_canceled',
		);

		$result = array();
		foreach ( (array) $rows as $row ) {
			$typeId         = (int) $row->type;
			$key            = $names[ $typeId ] ?? 'type_' . $typeId;
			$result[ $key ] = ( $result[ $key ] ?? 0 ) + (int) $row->cnt;
		}
		ksort( $result );

		return $result;
	}

	/**
	 * @param mixed $rules Value of the rules_group option.
	 *
	 * @return array rule type => count
	 */
	public static function countBookingRuleTypes( $rules ): array {
		$result = array();
		if ( ! is_array( $rules ) ) {
			return $result;
		}
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['rule-type'] ) || $rule['rule-type'] === 'none' ) {
				continue;
			}
			$type            = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $rule['rule-type'] );
			$result[ $type ] = ( $result[ $type ] ?? 0 ) + 1;
		}
		ksort( $result );

		return $result;
	}

	/**
	 * @param mixed $shares Value of the api_share_group option.
	 *
	 * @return string "enabled / total"
	 */
	public static function countEnabledApiShares( $shares ): string {
		$total   = 0;
		$enabled = 0;
		if ( is_array( $shares ) ) {
			foreach ( $shares as $share ) {
				if ( ! is_array( $share ) ) {
					continue;
				}
				++$total;
				if ( ( $share['api_enabled'] ?? '' ) === 'on' ) {
					++$enabled;
				}
			}
		}

		return $enabled . ' / ' . $total;
	}

	/**
	 * Counts non-empty lines of the custom metadata definition.
	 *
	 * @param mixed $metadata Value of the metadata option.
	 *
	 * @return int
	 */
	public static function countMetadataLines( $metadata ): int {
		if ( ! is_string( $metadata ) || trim( $metadata ) === '' ) {
			return 0;
		}

		return count( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $metadata ) ) ) );
	}

	/**
	 * Formats ['a' => 1, 'b' => 2] as "a: 1, b: 2" (total first).
	 *
	 * @param array $counts Key => count.
	 *
	 * @return string
	 */
	public static function formatCounts( array $counts ): string {
		$total = array_sum( $counts );
		if ( $total === 0 ) {
			return '0';
		}
		$parts = array();
		foreach ( $counts as $key => $count ) {
			$parts[] = $key . ': ' . $count;
		}

		return $total . ' (' . implode( ', ', $parts ) . ')';
	}
}
