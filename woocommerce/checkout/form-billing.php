<?php
/**
 * Checkout billing information form.
 *
 * With a shipping address (see inc/woocommerce/class-souq-checkout-address.php),
 * billing defaults to the shipping address: only a "Bill to a different
 * address?" box shows, unticked whatever WooCommerce's shipping destination
 * option says, and ticking it reveals the billing fields managed by the
 * Checkout Form Builder. Billing fields added by other plugins are rendered
 * with the shipping fields in form-shipping.php. Without a shipping address
 * this is WooCommerce's normal billing form.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.6.0
 * @global WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;

$souq_shipping_first = \Souq\Checkout_Address::is_shipping_first();
?>
<div class="woocommerce-billing-fields">
	<?php if ( $souq_shipping_first ) : ?>
		<?php $souq_bill_separately = \Souq\Checkout_Address::bills_separately(); ?>

		<h3 id="souq-bill-to-different-address">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
				<input id="souq-bill-to-different-address-checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" <?php checked( $souq_bill_separately ); ?> type="checkbox" name="<?php echo esc_attr( \Souq\Checkout_Address::BILL_SEPARATELY ); ?>" value="1" aria-controls="souq-billing-address" />
				<span><?php esc_html_e( 'Bill to a different address?', 'souq' ); ?></span>
			</label>
		</h3>

		<div id="souq-billing-address" class="souq-billing-address" data-souq-twins="<?php echo esc_attr( wp_json_encode( \Souq\Checkout_Address::twin_map( $checkout ) ) ); ?>"<?php echo $souq_bill_separately ? '' : ' hidden'; ?>>
			<h3><?php esc_html_e( 'Billing details', 'woocommerce' ); ?></h3>
			<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

			<?php $fields = \Souq\Checkout_Address::split_billing_fields( $checkout )['address']; ?>
			<div class="woocommerce-billing-fields__field-wrapper" data-souq-fields="<?php echo esc_attr( wp_json_encode( \Souq\Checkout_Address::field_states( $fields ) ) ); ?>">
				<?php

				foreach ( $fields as $key => $field ) {
					woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
				}
				?>
			</div>

			<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
		</div>

	<?php else : ?>

		<?php if ( wc_ship_to_billing_address_only() && WC()->cart->needs_shipping() ) : ?>
			<h3><?php esc_html_e( 'Billing &amp; Shipping', 'woocommerce' ); ?></h3>
		<?php else : ?>
			<h3><?php esc_html_e( 'Billing details', 'woocommerce' ); ?></h3>
		<?php endif; ?>

		<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

		<?php $fields = $checkout->get_checkout_fields( 'billing' ); ?>
		<div class="woocommerce-billing-fields__field-wrapper" data-souq-fields="<?php echo esc_attr( wp_json_encode( \Souq\Checkout_Address::field_states( $fields ) ) ); ?>">
			<?php

			foreach ( $fields as $key => $field ) {
				woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
			}
			?>
		</div>

		<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>

	<?php endif; ?>
</div>

<?php if ( ! is_user_logged_in() && $checkout->is_registration_enabled() ) : ?>
	<div class="woocommerce-account-fields">
		<?php if ( ! $checkout->is_registration_required() ) : ?>

			<p class="form-row form-row-wide create-account">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="createaccount" <?php checked( ( true === $checkout->get_value( 'createaccount' ) || ( true === apply_filters( 'woocommerce_create_account_default_checked', false ) ) ), true ); ?> type="checkbox" name="createaccount" value="1" /> <span><?php esc_html_e( 'Create an account?', 'woocommerce' ); ?></span>
				</label>
			</p>

		<?php endif; ?>

		<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); ?>

		<?php if ( $checkout->get_checkout_fields( 'account' ) ) : ?>

			<div class="create-account">
				<?php foreach ( $checkout->get_checkout_fields( 'account' ) as $key => $field ) : ?>
					<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
				<?php endforeach; ?>
				<div class="clear"></div>
			</div>

		<?php endif; ?>

		<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); ?>
	</div>
<?php endif; ?>
