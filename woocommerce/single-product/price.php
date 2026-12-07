<?php
/**
 * Souq override of WooCommerce's single-product/price.php: selling price,
 * struck-through regular price and a "Save X" badge on one line.
 *
 * @package Souq
 *
 * @version 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;
?>
<p class="<?php echo esc_attr( apply_filters( 'woocommerce_product_price_class', 'price' ) ); ?>" data-souq-price aria-live="polite">
	<?php
	echo $product->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core price markup, as in WooCommerce's own template.
	echo wp_kses_post( \Souq\WooCommerce::get_savings_badge( $product ) );
	?>
</p>
