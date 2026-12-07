<?php
/**
 * Checkout Form
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 9.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_before_checkout_form', $checkout );

if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) );
	return;
}
?>
<div class="souq-checkout-layout">
	<div class="souq-checkout-main">
		<form name="checkout" method="post" class="checkout woocommerce-checkout" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" role="form" aria-label="<?php echo esc_attr__( 'Checkout', 'woocommerce' ); ?>">
			<?php if ( $checkout->get_checkout_fields() ) : ?>
				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="col2-set" id="customer_details">
					<?php if ( \Souq\Checkout_Address::is_shipping_first() ) : ?>
						<?php // Shipping-first: the shipping address is the main form; billing follows as an option. ?>
						<div class="col-1">
							<?php do_action( 'woocommerce_checkout_shipping' ); ?>
						</div>

						<div class="col-2">
							<?php do_action( 'woocommerce_checkout_billing' ); ?>
						</div>
					<?php else : ?>
						<div class="col-1">
							<?php do_action( 'woocommerce_checkout_billing' ); ?>
						</div>

						<div class="col-2">
							<?php do_action( 'woocommerce_checkout_shipping' ); ?>
						</div>
					<?php endif; ?>
				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
			<?php endif; ?>
		</form>
	</div>

	<div class="souq-checkout-sidebar">
		<aside class="souq-checkout-summary" aria-labelledby="order_review_heading">
			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
			<h3 id="order_review_heading"><?php esc_html_e( 'Order summary', 'souq' ); ?></h3>

			<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
			<div id="order_review" class="woocommerce-checkout-review-order">
				<?php do_action( 'woocommerce_checkout_order_review' ); ?>
			</div>
			<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
		</aside>
	</div>
</div>
<?php
do_action( 'woocommerce_after_checkout_form', $checkout );
