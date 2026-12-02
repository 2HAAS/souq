( function ( $ ) {
	'use strict';

	$( function () {
		var $checkoutForm = $( 'form.checkout' );

		if ( ! $checkoutForm.length ) {
			return;
		}

		$checkoutForm.on(
			'change.souqDistrict',
			'select#billing_state, select#shipping_state',
			function () {
				$( document.body ).trigger( 'update_checkout' );
			}
		);
	} );
} )( jQuery );
