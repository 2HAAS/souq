<?php
/**
 * Checkout order summary totals.
 *
 * @package WooCommerce\Templates
 */

defined( 'ABSPATH' ) || exit;
?>
<table class="shop_table souq-checkout-review-order-totals">
	<tfoot>
		<tr class="cart-subtotal">
			<th><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_subtotal_html(); ?></td>
		</tr>

		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th><?php wc_cart_totals_coupon_label( $coupon ); ?></th>
				<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>
			<?php
			$packages      = WC()->shipping()->get_packages();
			$souq_has_rate = false;
			foreach ( $packages as $index => $package ) :
				$chosen_method = wc_get_chosen_shipping_method_for_package( $index, $package );
				if ( ! $chosen_method || empty( $package['rates'][ $chosen_method ] ) ) {
					continue;
				}
				$souq_has_rate = true;

				$method          = $package['rates'][ $chosen_method ];
				$method_label    = $method->get_label();
				$shipping_label  = 'local_pickup' === $method->get_method_id()
					? __( 'Pickup', 'souq' )
					: __( 'Delivery', 'souq' );
				$shipping_cost   = WC()->cart->display_prices_including_tax()
					? $method->cost + $method->get_shipping_tax()
					: $method->cost;
				$hide_cost       = 0 >= $method->cost && in_array( $method->get_method_id(), array( 'free_shipping', 'local_pickup' ), true );
				?>
				<tr class="woocommerce-shipping-totals shipping">
					<th>
						<span class="souq-checkout-shipping-label"><?php echo esc_html( $shipping_label ); ?></span>
						<span class="souq-checkout-shipping-method"><?php echo esc_html( $method_label ); ?></span>
					</th>
					<td class="<?php echo esc_attr( $hide_cost ? 'souq-checkout-shipping-free' : '' ); ?>" data-title="<?php echo esc_attr( $shipping_label ); ?>">
						<?php
						if ( $hide_cost ) {
							esc_html_e( 'Free', 'woocommerce' );
						} else {
							echo wp_kses_post( wc_price( $shipping_cost ) );
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $souq_has_rate ) : ?>
				<?php // No rate yet: usually no district chosen. The charge appears once it is. ?>
				<tr class="woocommerce-shipping-totals shipping souq-checkout-shipping-pending">
					<th><span class="souq-checkout-shipping-label"><?php esc_html_e( 'Delivery', 'souq' ); ?></span></th>
					<td data-title="<?php esc_attr_e( 'Delivery', 'souq' ); ?>"><?php esc_html_e( 'Select district', 'souq' ); ?></td>
				</tr>
			<?php endif; ?>
			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>
		<?php endif; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th><?php echo esc_html( $fee->name ); ?></th>
				<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) : ?>
			<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
				<?php foreach ( WC()->cart->get_tax_totals() as $code => $tax ) : ?>
					<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
						<th><?php echo esc_html( $tax->label ); ?></th>
						<td><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr class="tax-total">
					<th><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
					<td><?php wc_cart_totals_taxes_total_html(); ?></td>
				</tr>
			<?php endif; ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>
		<tr class="order-total">
			<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>
		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</tfoot>
</table>
