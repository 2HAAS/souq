<?php
/**
 * Checkout shipping information form.
 *
 * Souq checkout is shipping-first (see inc/woocommerce/class-souq-checkout-address.php):
 * this section is the main form: every shipping field (including phone and
 * email) plus billing fields added by other plugins, which have no shipping
 * counterpart. WooCommerce's "Ship to a different address?" flag is posted as
 * always on so it reads the shipping fields below; the customer's visible
 * choice is "Bill to a different address?" in form-billing.php.
 *
 * The order notes field is rendered beside payment controls in payment.php.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 11.2.0
 * @global WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="woocommerce-shipping-fields">
	<?php if ( true === WC()->cart->needs_shipping_address() ) : ?>
		<div id="ship-to-different-address" hidden>
			<input id="ship-to-different-address-checkbox" type="checkbox" name="ship_to_different_address" value="1" checked tabindex="-1" aria-hidden="true" />
		</div>
		<input type="hidden" name="<?php echo esc_attr( \Souq\Checkout_Address::LAYOUT_MARKER ); ?>" value="1" />

		<div class="shipping_address">
			<h3><?php esc_html_e( 'Shipping details', 'woocommerce' ); ?></h3>
			<?php do_action( 'woocommerce_before_checkout_shipping_form', $checkout ); ?>

			<?php $fields = \Souq\Checkout_Address::primary_fields( $checkout ); ?>
			<div class="woocommerce-shipping-fields__field-wrapper" data-souq-fields="<?php echo esc_attr( wp_json_encode( \Souq\Checkout_Address::field_states( $fields ) ) ); ?>">
				<?php

				foreach ( $fields as $key => $field ) {
					woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
				}
				?>
			</div>

			<?php do_action( 'woocommerce_after_checkout_shipping_form', $checkout ); ?>
		</div>
	<?php endif; ?>
</div>
