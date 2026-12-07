/**
 * Shipping-first checkout (see inc/woocommerce/class-souq-checkout-address.php).
 *
 * While "Bill to a different address?" is unticked, the hidden billing fields
 * that have a shipping twin mirror it, so WooCommerce's order review refresh
 * (taxes, payment methods) uses the right billing address. The server copies
 * the values again on submit, so the order never depends on this script.
 */
( function ( $ ) {
	'use strict';

	var TOGGLE = '#souq-bill-to-different-address-checkbox';
	var SECTION = '#souq-billing-address';

	function billsSeparately() {
		return $( TOGGLE ).is( ':checked' );
	}

	/** Billing → shipping field names, as rendered by form-billing.php. */
	function twins() {
		var map = $( SECTION ).data( 'souqTwins' );
		return map && 'object' === typeof map ? map : {};
	}

	function mirror() {
		if ( ! $( TOGGLE ).length || billsSeparately() ) {
			return;
		}
		var map = twins();

		// Country first: "refresh" makes WooCommerce rebuild the billing state
		// field for that country without starting a totals update of its own.
		if ( map.billing_country ) {
			var $billingCountry = $( '#billing_country' );
			var $shippingCountry = $( '#' + map.billing_country );
			if ( $billingCountry.length && $shippingCountry.length && $billingCountry.val() !== $shippingCountry.val() ) {
				$billingCountry.val( $shippingCountry.val() ).trigger( 'refresh' );
			}
		}

		Object.keys( map ).forEach( function ( billingName ) {
			if ( 'billing_country' === billingName ) {
				return;
			}
			// Looked up by name each time: WooCommerce replaces the state
			// field when the country changes.
			var $target = $( SECTION ).find( '[name="' + billingName + '"]' );
			var $source = $( 'form.checkout' ).find( '[name="' + map[ billingName ] + '"]' );
			if ( $target.length && $source.length && $target.val() !== $source.val() ) {
				$target.val( $source.val() );
			}
		} );
	}

	function applyToggle() {
		var $section = $( SECTION );

		// The hidden attribute is the source of truth. jQuery's slide leaves
		// an inline display style behind, which would override it, so it is
		// cleared once each animation ends.
		$section.stop( true, true );
		if ( billsSeparately() ) {
			$section.prop( 'hidden', false ).hide().slideDown( 200, function () {
				$section.css( 'display', '' );
			} );
		} else {
			$section.slideUp( 200, function () {
				$section.prop( 'hidden', true ).css( 'display', '' );
			} );
			mirror();
		}

		// The billing address can change taxes and available payment methods.
		$( document.body ).trigger( 'update_checkout' );
	}

	/**
	 * Put back the builder's labels and required markers.
	 *
	 * WooCommerce's address-i18n.js rewrites them from a locale shared by
	 * billing and shipping each time the country loads or changes, so a
	 * field the builder made required could show "(optional)". The server's
	 * values are rendered as data-souq-fields on each field wrapper.
	 */
	function restoreFieldStates() {
		$( '[data-souq-fields]' ).each( function () {
			var $wrapper = $( this );
			var states = $wrapper.data( 'souqFields' ) || {};

			Object.keys( states ).forEach( function ( key ) {
				var $row = $wrapper.find( '#' + key + '_field' );
				// A row the locale hides (no postcode in that country, say)
				// stays hidden and optional, as on the server.
				if ( ! $row.length || 'none' === $row.css( 'display' ) ) {
					return;
				}
				var $label = $row.find( 'label' ).first();
				var $input = $row.find( ':input' ).not( '[type="hidden"]' );

				$label.text( states[ key ].label );
				if ( states[ key ].required ) {
					$row.addClass( 'validate-required' );
					$label.append( '&nbsp;<span class="required" aria-hidden="true">*</span>' );
					$input.attr( 'aria-required', 'true' );
				} else {
					$row.removeClass( 'validate-required woocommerce-invalid woocommerce-invalid-required-field' );
					$label.append( '&nbsp;<span class="optional">(' + ( window.wc_address_i18n_params ? window.wc_address_i18n_params.i18n_optional_text : 'optional' ) + ')</span>' );
					$input.removeAttr( 'aria-required' );
				}
			} );
		} );
	}

	// Bound on document ready, after WooCommerce's own address-i18n handler
	// (also bound on ready, earlier), so this runs second.
	$( function () {
		$( document.body ).on( 'country_to_state_changing', function () {
			window.setTimeout( restoreFieldStates, 0 );
		} );
		restoreFieldStates();
	} );

	// WooCommerce waits a few milliseconds before refreshing totals, so a
	// handler on the body still runs before the refresh reads the fields.
	$( document.body ).on( 'input change', '.woocommerce-shipping-fields :input', mirror );
	$( document.body ).on( 'change', TOGGLE, applyToggle );

	// Fresh state fields arrive after a country change; copy into them too.
	$( document.body ).on( 'country_to_state_changed', function () {
		window.setTimeout( mirror, 0 );
	} );

	$( mirror );
} )( jQuery );
