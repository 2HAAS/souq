<?php
/**
 * Shipping-first checkout.
 *
 * When the cart needs a shipping address, the checkout asks for the shipping
 * details first and bills to them by default. A "Bill to a different
 * address?" box reveals the billing fields. It always starts unticked: the
 * "Shipping destination" option under WooCommerce > Settings > Shipping >
 * Options does not pre-tick it.
 *
 * Main section: every shipping field (including phone, email and the
 * merchant's shipping custom fields) plus billing fields added by other
 * plugins (e.g. a VAT number), which have no shipping counterpart.
 * Billing section: the billing fields managed by the Checkout Form Builder.
 *
 * WooCommerce itself still sees the usual data: its ship_to_different_address
 * flag is posted as always on (hidden). While billing is not separate:
 *  * billing fields that have a shipping twin (name, address, phone, email…)
 *    are copied from shipping, in the browser (so totals and taxes refresh
 *    correctly) and on the server (so the order is right without JavaScript);
 *  * billing-only fields (billing custom fields) are hidden, so they are not
 *    required.
 * Orders always get a billing email and phone: WooCommerce sends its order
 * emails to the billing email, so the shipping one is used when billing has
 * none.
 *
 * Carts that need no shipping address keep WooCommerce's normal billing form.
 *
 * Templates: woocommerce/checkout/form-checkout.php, form-shipping.php and
 * form-billing.php. Script: assets/js/checkout-address.js.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Checkout_Address {

	/** Name of the "Bill to a different address?" checkbox. */
	const BILL_SEPARATELY = 'souq_bill_to_different_address';

	/** Hidden marker posted only by Souq's shipping-first checkout form. */
	const LAYOUT_MARKER = 'souq_shipping_first';

	/** Address keys that exist for both billing and shipping. */
	const TWIN_SUFFIXES = array( 'first_name', 'last_name', 'company', 'country', 'state', 'address_1', 'address_2', 'city', 'postcode', 'phone', 'email' );

	/** Billing keys WooCommerce relies on after checkout (emails, order screens). */
	const CONTACT_SUFFIXES = array( 'email', 'phone' );

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		if ( ! class_exists( '\WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_checkout_fields', array( $this, 'relax_hidden_billing_fields' ), 1000 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'fill_billing_from_shipping' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * Whether this checkout uses the shipping-first layout.
	 *
	 * @return bool
	 */
	public static function is_shipping_first() {
		return function_exists( 'WC' ) && WC()->cart && WC()->cart->needs_shipping_address();
	}

	/**
	 * Whether the "Bill to a different address?" box starts ticked.
	 *
	 * Unticked unless the customer ticked it in the submission being
	 * re-displayed. WooCommerce's shipping destination option is deliberately
	 * not consulted.
	 *
	 * @return bool
	 */
	public static function bills_separately() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only re-displays the customer's own choice.
		$posted = ! empty( $_POST[ self::BILL_SEPARATELY ] );

		/**
		 * Filter whether "Bill to a different address?" starts ticked.
		 *
		 * @param bool $checked Default false.
		 */
		return (bool) apply_filters( 'souq_bill_to_different_address_checked', $posted );
	}

	/**
	 * Split the checkout's billing fields between the two sections.
	 *
	 * 'address': billing fields managed by the Checkout Form Builder (built-in
	 * and custom). They live in the optional billing section.
	 * 'contact': other billing fields (added by plugins). They have no
	 * shipping counterpart, so they are shown in the main section.
	 *
	 * @param \WC_Checkout $checkout Checkout object.
	 * @return array{address: array, contact: array}
	 */
	public static function split_billing_fields( $checkout ) {
		$split = array(
			'address' => array(),
			'contact' => array(),
		);

		foreach ( (array) $checkout->get_checkout_fields( 'billing' ) as $key => $field ) {
			$bucket                   = Checkout_Customizer::is_managed_field( $key, 'billing' ) ? 'address' : 'contact';
			$split[ $bucket ][ $key ] = $field;
		}

		return $split;
	}

	/**
	 * The fields shown in the main (shipping) section, in priority order.
	 *
	 * @param \WC_Checkout $checkout Checkout object.
	 * @return array
	 */
	public static function primary_fields( $checkout ) {
		$fields = array_merge(
			(array) $checkout->get_checkout_fields( 'shipping' ),
			self::split_billing_fields( $checkout )['contact']
		);

		// uasort is stable (PHP 8+), so equal priorities keep their order.
		uasort(
			$fields,
			static function ( $a, $b ) {
				return ( isset( $a['priority'] ) ? (int) $a['priority'] : 999 ) <=> ( isset( $b['priority'] ) ? (int) $b['priority'] : 999 );
			}
		);

		return $fields;
	}

	/**
	 * Label and required state of the builder-managed fields in a list, as
	 * rendered by the server.
	 *
	 * WooCommerce's address-i18n.js rewrites labels and required markers
	 * from a locale shared by billing and shipping whenever the country
	 * loads; checkout-address.js puts these back afterwards. Country and
	 * district are left to WooCommerce (a country may have no districts).
	 *
	 * @param array $fields Checkout fields keyed by field key.
	 * @return array<string, array{label: string, required: bool}>
	 */
	public static function field_states( $fields ) {
		$states = array();
		foreach ( $fields as $key => $field ) {
			$group = 0 === strpos( $key, 'shipping_' ) ? 'shipping' : 'billing';
			if ( ! Checkout_Customizer::is_managed_field( $key, $group ) || Checkout_Customizer::is_locked_field( $key ) ) {
				continue;
			}
			$states[ $key ] = array(
				'label'    => isset( $field['label'] ) ? wp_strip_all_tags( (string) $field['label'] ) : '',
				'required' => ! empty( $field['required'] ),
			);
		}
		return $states;
	}

	/**
	 * Billing → shipping key pairs the checkout copies while billing is not
	 * separate: only twins whose shipping field is on the form.
	 *
	 * @param \WC_Checkout $checkout Checkout object.
	 * @return array<string, string>
	 */
	public static function twin_map( $checkout ) {
		$shipping = (array) $checkout->get_checkout_fields( 'shipping' );
		$map      = array();
		foreach ( self::TWIN_SUFFIXES as $suffix ) {
			if ( isset( $shipping[ 'shipping_' . $suffix ] ) ) {
				$map[ 'billing_' . $suffix ] = 'shipping_' . $suffix;
			}
		}

		// Custom fields are twins only while the builder keeps billing the
		// same as shipping: otherwise billing souq_custom_1 and shipping
		// souq_custom_1 are unrelated fields.
		if ( Checkout_Customizer::billing_same_as_shipping() ) {
			$billing = (array) $checkout->get_checkout_fields( 'billing' );
			foreach ( array_keys( $shipping ) as $key ) {
				$suffix = substr( $key, strlen( 'shipping_' ) );
				if ( 0 === strpos( $key, 'shipping_' ) && Checkout_Customizer::is_custom_id( $suffix ) && isset( $billing[ 'billing_' . $suffix ] ) ) {
					$map[ 'billing_' . $suffix ] = $key;
				}
			}
		}

		return $map;
	}

	/**
	 * Whether the current request is a shipping-first checkout submission in
	 * which billing is not separate.
	 *
	 * @return bool
	 */
	private static function is_billing_same_submission() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce before using the data.
		return ! empty( $_POST[ self::LAYOUT_MARKER ] ) && empty( $_POST[ self::BILL_SEPARATELY ] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * While the billing section is hidden, its fields are not required:
	 * twins are filled from shipping and billing-only fields are not asked.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	public function relax_hidden_billing_fields( $fields ) {
		if ( ! self::is_billing_same_submission() || ! self::is_shipping_first() || empty( $fields['billing'] ) ) {
			return $fields;
		}
		foreach ( $fields['billing'] as $key => $field ) {
			if ( Checkout_Customizer::is_managed_field( $key, 'billing' ) ) {
				$fields['billing'][ $key ]['required'] = false;
			}
		}
		return $fields;
	}

	/**
	 * Fill billing data from shipping before WooCommerce validates and saves
	 * the order.
	 *
	 * @param array $data Posted checkout data.
	 * @return array
	 */
	public function fill_billing_from_shipping( $data ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		if ( empty( $_POST[ self::LAYOUT_MARKER ] ) || ! self::is_shipping_first() || empty( $data['ship_to_different_address'] ) ) {
			return $data;
		}

		$map = self::twin_map( WC()->checkout() );

		if ( self::is_billing_same_submission() ) {
			foreach ( $map as $billing_key => $shipping_key ) {
				if ( array_key_exists( $shipping_key, $data ) ) {
					$data[ $billing_key ] = $data[ $shipping_key ];
				}
			}
			// Billing-only fields were hidden: don't keep stale values.
			foreach ( array_keys( $data ) as $key ) {
				if ( ! isset( $map[ $key ] ) && Checkout_Customizer::is_managed_field( $key, 'billing' ) ) {
					$data[ $key ] = '';
				}
			}
		}

		// The order needs a billing email and phone even when the billing
		// form has none (removed in the builder, or left blank).
		foreach ( self::CONTACT_SUFFIXES as $suffix ) {
			$billing_key  = 'billing_' . $suffix;
			$shipping_key = 'shipping_' . $suffix;
			if ( ( ! isset( $data[ $billing_key ] ) || '' === $data[ $billing_key ] ) && ! empty( $data[ $shipping_key ] ) ) {
				$data[ $billing_key ] = $data[ $shipping_key ];
			}
		}

		return $data;
	}

	/**
	 * Load the checkbox and address-copy script on the checkout page.
	 */
	public function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		$path = SOUQ_DIR . '/assets/js/checkout-address.js';
		wp_enqueue_script(
			'souq-checkout-address',
			SOUQ_URI . '/assets/js/checkout-address.js',
			array( 'jquery', 'wc-checkout' ),
			file_exists( $path ) ? (string) filemtime( $path ) : SOUQ_VERSION,
			true
		);
	}
}
