<?php

/**
 * Template: calendar-key
 *
 * This template part is used by timeframe-calendar and the item table
 */

?>
<?php // Color squares are decorative; the text labels carry the meaning (WCAG 1.4.1). ?>
<div id="cb-colorkey-legend">
	<strong><?php echo commonsbooking_sanitizeHTML( __( 'Color legend', 'commonsbooking' ) ); ?>:</strong><br>
	<div class="colorkey-square colorkey-accept" aria-hidden="true"></div> <?php echo commonsbooking_sanitizeHTML( __( 'bookable', 'commonsbooking' ) ); ?> <span aria-hidden="true">|</span>
	<div class="colorkey-square colorkey-cancel" aria-hidden="true"></div> <?php echo commonsbooking_sanitizeHTML( __( 'booked/blocked', 'commonsbooking' ) ); ?> <span aria-hidden="true">|</span>
	<div class="colorkey-square colorkey-holiday" aria-hidden="true"></div> <?php echo commonsbooking_sanitizeHTML( __( 'station closed', 'commonsbooking' ) ); ?> <span aria-hidden="true">|</span>
	<div class="colorkey-square colorkey-greyedout" aria-hidden="true"></div> <?php echo commonsbooking_sanitizeHTML( __( 'not bookable', 'commonsbooking' ) ); ?> <br>
</div>