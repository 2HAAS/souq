<?php
/**
 * Checkout order summary.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 11.2.2
 */

defined( 'ABSPATH' ) || exit;
?>
<?php
wc_get_template( 'checkout/review-order-items.php' );
woocommerce_checkout_coupon_form();
wc_get_template( 'checkout/review-order-totals.php' );
