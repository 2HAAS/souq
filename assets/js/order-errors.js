/**
 * Opens the Order Error page when an order could not be placed.
 *
 * WooCommerce reports field mistakes and placement failures through the same
 * event. Souq\Order_Pages adds a hidden marker to the latter only.
 */
( function ( $ ) {
	'use strict';

	var config = window.souqOrderErrors;

	if ( ! config || ! config.url ) {
		return;
	}

	$( document.body ).on( 'checkout_error', function ( event, message ) {
		if ( 'string' === typeof message && -1 !== message.indexOf( config.marker ) ) {
			window.location.assign( config.url );
		}
	} );
} )( window.jQuery );
