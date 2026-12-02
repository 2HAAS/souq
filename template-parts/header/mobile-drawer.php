<?php
/**
 * Full-screen mobile nav drawer (DESIGN.md Navigation: "not an off-canvas
 * sliver"). Triggered by the header hamburger button.
 *
 * @package Souq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cart_count = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
?>
<div class="souq-drawer" id="souq-mobile-drawer" hidden>
	<div class="souq-drawer__head souq-container">
		<?php souq_render_wordmark(); ?>
		<button type="button" class="souq-drawer__close" id="souq-drawer-close">
			<?php echo souq_icon( 'close', array( 'size' => '1.5rem' ) ); ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close menu', 'souq' ); ?></span>
		</button>
	</div>

	<div class="souq-drawer__actions souq-container">
		<button type="button" class="souq-drawer__action" id="souq-drawer-search" aria-expanded="false" aria-controls="souq-search-panel">
			<?php echo souq_icon( 'search', array( 'size' => '1.125rem' ) ); ?>
			<span><?php esc_html_e( 'Search', 'souq' ); ?></span>
		</button>
		<a href="<?php echo esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) ); ?>" class="souq-drawer__action souq-drawer__action--cart">
			<?php echo souq_icon( 'cart', array( 'size' => '1.125rem' ) ); ?>
			<span aria-hidden="true"><?php esc_html_e( 'Cart', 'souq' ); ?></span>
			<span class="souq-drawer__cart-count<?php echo $cart_count > 0 ? '' : ' souq-drawer__cart-count--empty'; ?>" aria-hidden="true"><?php echo esc_html( $cart_count ); ?></span>
			<span class="screen-reader-text">
				<?php
				printf(
					/* translators: %d: number of items in the cart */
					esc_html( _n( 'Cart, %d item', 'Cart, %d items', (int) $cart_count, 'souq' ) ),
					(int) $cart_count
				);
				?>
			</span>
		</a>
	</div>

	<nav class="souq-drawer__nav souq-container" aria-label="<?php esc_attr_e( 'Primary', 'souq' ); ?>">
		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'primary',
				'container'      => false,
				'menu_class'     => 'souq-drawer-nav',
				'fallback_cb'    => 'souq_default_primary_menu',
			)
		);
		?>
	</nav>

	<div class="souq-drawer__foot souq-container">
		<a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '#' ); ?>" class="souq-drawer__account-link">
			<?php echo souq_icon( 'user', array( 'size' => '1.125rem' ) ); ?>
			<?php esc_html_e( 'Account', 'souq' ); ?>
		</a>
	</div>
</div>
