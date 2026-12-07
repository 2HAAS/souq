<?php
/**
 * Souq override of WooCommerce's simple-product add-to-cart template.
 *
 * Mirrors the variable-product buy box (see variation-add-to-cart-button.php):
 * quantity, a primary "Add to bag" button (or the pre-order label while the
 * product is an active pre-order), and a "Buy it now" express-checkout button
 * that skips the cart page.
 *
 * Simple products previously had no "Buy it now" button at all, so a pre-order
 * product never showed one — not even after its availability date had passed
 * and it reverted to a normal purchasable product.
 *
 * @package Souq
 *
 * @version 10.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;

$is_pre_order = class_exists( '\Souq\Pre_Order' ) && \Souq\Pre_Order::is_pre_order( $product );

do_action( 'woocommerce_before_add_to_cart_form' );
?>
<form class="cart souq-buybox" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data">
	<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>

	<div class="souq-buybox__row">
		<?php
		do_action( 'woocommerce_before_add_to_cart_quantity' );

		woocommerce_quantity_input(
			array(
				'min_value'   => $product->get_min_purchase_quantity(),
				'max_value'   => $product->get_max_purchase_quantity(),
				'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : $product->get_min_purchase_quantity(), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			)
		);

		do_action( 'woocommerce_after_add_to_cart_quantity' );
		?>

		<button type="submit" class="single_add_to_cart_button button alt souq-btn souq-btn--primary"<?php echo $is_pre_order ? ' data-souq-pre-order="yes"' : ''; ?>>
			<?php echo souq_icon( 'cart' ); ?>
			<span><?php echo esc_html( $product->single_add_to_cart_text() ); ?></span>
		</button>
	</div>

	<button
		type="submit"
		name="souq_buy_now"
		value="1"
		class="souq-btn souq-btn--secondary souq-btn--full souq-buybox__now"
	>
		<?php esc_html_e( 'Buy it now', 'souq' ); ?>
	</button>

	<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>

	<input type="hidden" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>" />
	<input type="hidden" name="product_id" value="<?php echo absint( $product->get_id() ); ?>" />
</form>
<?php
do_action( 'woocommerce_after_add_to_cart_form' );
