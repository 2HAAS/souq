<?php
/**
 * Order-received screen drawn from the page assigned under Souq > Order Pages.
 *
 * Not a WooCommerce template: Souq\Order_Pages swaps it in for
 * checkout/thankyou.php when the order's outcome has a page.
 *
 * @package Souq
 *
 * @var WC_Order|false $order
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="woocommerce-order souq-order souq-order--page">
	<?php \Souq\Order_Pages::instance()->render_order( $order ); ?>
</div>
