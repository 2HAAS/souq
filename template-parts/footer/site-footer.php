<?php
/**
 * Site footer. Light on the page ground rather than a dark slab, so the
 * page ends quietly and the product photography stays the loudest thing
 * on screen.
 *
 * The footer navigation uses the classic Footer Navigation menu location.
 * The lower row can be replaced with widgets from the Footer Bottom area.
 *
 * @package Souq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_columns = array();
for ( $i = 1; $i <= SOUQ_FOOTER_MAX_COLUMNS; $i++ ) {
	$sidebar_id = 'souq-footer-column-' . $i;
	if ( is_active_sidebar( $sidebar_id ) ) {
		$active_columns[] = $sidebar_id;
	}
}

$show_legacy_nav = empty( $active_columns ) && has_nav_menu( 'footer' );

?>
<footer class="souq-footer">
	<div class="souq-container">

		<div class="souq-footer__main">
			<!-- <div class="souq-footer__brand">
				<?php souq_render_wordmark( array( 'class' => 'souq-wordmark--footer' ) ); ?>
				<?php if ( get_bloginfo( 'description' ) ) : ?>
					<p class="souq-footer__tagline"><?php echo esc_html( get_bloginfo( 'description' ) ); ?></p>
				<?php endif; ?>
			</div> -->

			<?php if ( $show_legacy_nav ) : ?>
				<nav class="souq-footer__col" aria-label="<?php esc_attr_e( 'Footer', 'souq' ); ?>">
					<h2 class="souq-footer__heading"><?php esc_html_e( 'Shop', 'souq' ); ?></h2>
					<?php
					wp_nav_menu(
						array(
							'theme_location' => 'footer',
							'container'      => false,
							'menu_class'     => 'souq-footer-nav',
							'depth'          => 1,
						)
					);
					?>
				</nav>
			<?php endif; ?>

			<?php foreach ( $active_columns as $sidebar_id ) : ?>
				<div class="souq-footer__col"><?php dynamic_sidebar( $sidebar_id ); ?></div>
			<?php endforeach; ?>
		</div>

		<div class="souq-footer__bottom">
			<?php if ( is_active_sidebar( 'souq-footer-bottom' ) ) : ?>
				<?php dynamic_sidebar( 'souq-footer-bottom' ); ?>
			<?php else : ?>
				<p class="souq-footer__copy">
					&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?>
				</p>
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'account',
						'container'      => false,
						'menu_class'     => 'souq-footer-legal',
						'depth'          => 1,
						'fallback_cb'    => '__return_empty_string',
					)
				);
				?>
			<?php endif; ?>
		</div>

	</div>
</footer>
