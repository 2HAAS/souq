/**
 * Souq Checkout: force shipping-method & order-total refresh when the
 * shopper changes the shipping/billing country or state (district).
 *
 * WooCommerce's own checkout.js should do this automatically, but if its
 * change listener isn't picking up the custom checkout fields, shipping
 * rates never recalculate. This script listens directly on the address
 * fields and triggers WooCommerce's `update_checkout` event so the queue
 * drains the AJAX request and re-renders shipping options + totals.
 *
 * @package Souq
 */

(function( $ ) {
	'use strict';

	$( function() {
		var $form = $( 'form.checkout' );
		if ( ! $form.length ) {
			return;
		}

		var $fields = $form.find(
			'select[name="billing_country"], select[name="shipping_country"], ' +
			'select[name="billing_state"], select[name="shipping_state"], ' +
			'input[name="billing_country"], input[name="shipping_country"], ' +
			'input[name="billing_state"], input[name="shipping_state"]'
		);
		if ( ! $fields.length ) {
			return;
		}

		var timer = null;

		function triggerUpdate() {
			// WooCommerce's checkout.js listens for this event and issues the
			// update_order_review AJAX request that refreshes shipping methods
			// and the order-total table based on the new address.
			$( document.body ).trigger( 'update_checkout' );
		}

		// Listen on both change and blur: some browsers only fire `change`
		// when a select loses focus, so covering both ensures we catch it.
		$fields.on( 'change blur', function() {
			if ( timer ) {
				clearTimeout( timer );
			}
			timer = setTimeout( triggerUpdate, 200 );
		} );
	} );
} )( jQuery );
