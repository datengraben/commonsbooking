<?php

namespace CommonsBooking\View;

/**
 * The dashboard that can be seen in the WordPress Backend under CommonsBooking
 */
class Dashboard extends View {

	public static function index() {
		ob_start();
		commonsbooking_sanitizeHTML( commonsbooking_get_template_part( 'dashboard', 'index' ) );
		echo ob_get_clean();
	}

	/**
	 * Registers the widget on the WordPress admin dashboard.
	 * Hooked to wp_dashboard_setup.
	 *
	 * @return void
	 */
	public static function registerDashboardWidget() {
		if ( ! current_user_can( 'manage_' . COMMONSBOOKING_PLUGIN_SLUG ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'commonsbooking_today',
			esc_html__( 'CommonsBooking: Today', 'commonsbooking' ),
			array( self::class, 'renderDashboardWidget' )
		);
	}

	/**
	 * Renders today's pickups and returns inside the WordPress dashboard widget.
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function renderDashboardWidget() {
		echo '<h3>' . esc_html__( "Today's pickups", 'commonsbooking' ) . '</h3>';
		$pickups = self::renderBeginningBookings();
		echo $pickups ? commonsbooking_sanitizeHTML( $pickups ) : '<p>' . esc_html__( 'No pickups today', 'commonsbooking' ) . '</p>';

		echo '<h3>' . esc_html__( "Today's returns", 'commonsbooking' ) . '</h3>';
		$returns = self::renderEndingBookings();
		echo $returns ? commonsbooking_sanitizeHTML( $returns ) : '<p>' . esc_html__( 'No returns today', 'commonsbooking' ) . '</p>';
	}

	/**
	 * Renders list of bookings, which are starting today.
	 *
	 * @return string|false
	 * @throws \Exception
	 */
	public static function renderBeginningBookings() {
		$beginningBookings = \CommonsBooking\Repository\Booking::getBeginningBookingsByDate( time() );

		// filter bookings to show only allowed bookings for current user role
		if ( $beginningBookings ) {
			$beginningBookings = array_filter(
				$beginningBookings,
				function ( $beginningBooking ) {
					return commonsbooking_isCurrentUserAllowedToEdit( $beginningBooking );
				}
			);
		}

		if ( count( $beginningBookings ) > 0 ) {
			usort(
				$beginningBookings,
				function ( $a, $b ) {
					return strtotime( $a->getStartTime() ) <=> strtotime( $b->getStartTime() );
				}
			);
			$html  = '<div style="padding:5px 20px 5px 20px">';
			$html .= '<ul>';
			/** @var \CommonsBooking\Model\Booking $booking */
			foreach ( $beginningBookings as $booking ) {
				$html .= '<li>';
				$html .= '<strong>' . $booking->pickupDatetime() . ' </strong> => ' . $booking->returnDatetime() . '<br>';
				$html .= '<a href="' . $booking->bookingLinkUrl() . '" target="_blank">' . $booking->getItem()->title() . ' ' . __( 'at', 'commonsbooking' ) . ' ' . $booking->getLocation()->title() . '</a>';
				$html .= '</li>';
				$html .= '<hr style="border-top: 1px solid #bbb; border-radius: 0px; border-color:#67b32a;">';
			}
			$html .= '</ul>';
			$html .= '</div>';
			return $html;
		} else {
			return false;
		}
	}


	/**
	 * Renders list of bookings, which are ending today.
	 *
	 * @return string|false
	 * @throws \Exception
	 */
	public static function renderEndingBookings() {
		$endingBookings = \CommonsBooking\Repository\Booking::getEndingBookingsByDate( time() );

		// filter bookings to show only allowed bookings for current user role
		if ( $endingBookings ) {
			$endingBookings = array_filter(
				$endingBookings,
				function ( $endingBooking ) {
					return commonsbooking_isCurrentUserAllowedToEdit( $endingBooking );
				}
			);
		}

		if ( count( $endingBookings ) ) {
			usort(
				$endingBookings,
				function ( $a, $b ) {
					return strtotime( $a->getEndTime() ) <=> strtotime( $b->getEndTime() );
				}
			);
			// return self::renderBookingsTable( $endingBookings, false);
			$html  = '<div style="padding:5px 20px 5px 20px">';
			$html .= '<ul>';
			/** @var \CommonsBooking\Model\Booking $booking */
			foreach ( $endingBookings as $booking ) {
				$html .= '<li>';
				$html .= '<strong>' . $booking->returnDatetime() . '</strong><br>';
				$html .= '<a href="' . $booking->bookingLinkUrl() . '" target="_blank">' . $booking->getItem()->title() . ' ' . __( 'at', 'commonsbooking' ) . ' ' . $booking->getLocation()->title() . '</a>';
				$html .= '</li>';
				$html .= '<hr style="border-top: 1px solid #bbb; border-radius: 0px; border-color:#67b32a;">';
			}
			$html .= '</ul>';
			$html .= '</div>';

			return $html;
		} else {
			return false;
		}
	}
}
