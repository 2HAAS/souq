<?php
/**
 * "You may also like": recommended products as cards beneath the product.
 * Renders nothing when switched off (Souq → Settings → Product page sections)
 * or when there is nothing to show — no curated picks and either no
 * same-category fallback available or the merchant has turned it off in the
 * Customizer's Recommendations section.
 *
 * @package Souq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! \Souq\Product_Page_Settings::enabled( 'recommendations' ) ) {
	return;
}

global $product;

if ( ! $product instanceof WC_Product ) {
	return;
}

$count      = max( 1, (int) get_theme_mod( 'souq_recommendations_count', 4 ) );
$allow_fill = (bool) get_theme_mod( 'souq_recommendations_fallback', true );
$heading    = get_theme_mod( 'souq_recommendations_heading', __( 'You may also like', 'souq' ) );

$recommended = class_exists( '\Souq\Recommended_Products' )
	? \Souq\Recommended_Products::get_for_display( $product->get_id(), $count, $allow_fill )
	: array();

if ( empty( $recommended ) ) {
	return;
}

// Columns on desktop: a full row for the usual counts, an even split for the
// larger ones so the last row is never a lone orphan.
$columns_by_count = array( 1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 3, 8 => 4 );
$shown            = count( $recommended );
$columns          = isset( $columns_by_count[ $shown ] ) ? $columns_by_count[ $shown ] : min( 4, $shown );
?>
<section class="souq-recommend souq-container" aria-labelledby="souq-recommend-heading">
	<h2 id="souq-recommend-heading" class="souq-section-heading"><?php echo esc_html( $heading ); ?></h2>

	<ul class="souq-recommend__grid" style="--souq-rec-columns:<?php echo (int) $columns; ?>">
		<?php foreach ( $recommended as $rec ) : ?>
			<?php
			$rec_id   = $rec->get_id();
			$link     = get_permalink( $rec_id );
			$image_id = $rec->get_image_id();
			$image    = $image_id
				? wp_get_attachment_image( $image_id, 'souq-product-card', false, array( 'class' => 'souq-rec-card__image', 'alt' => '', 'loading' => 'lazy' ) )
				: '<span class="souq-rec-card__image souq-rec-card__image--empty"></span>';
			?>
			<li class="souq-recommend__item souq-rec-card" data-souq-product-id="<?php echo esc_attr( $rec_id ); ?>">
				<div class="souq-rec-card__media">
					<?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

					<?php if ( $rec->is_on_sale() ) : ?>
						<span class="souq-badge souq-badge--sale souq-rec-card__badge"><?php esc_html_e( 'Sale', 'souq' ); ?></span>
					<?php elseif ( ! $rec->is_in_stock() ) : ?>
						<span class="souq-badge souq-badge--out souq-rec-card__badge"><?php esc_html_e( 'Sold out', 'souq' ); ?></span>
					<?php endif; ?>
				</div>

				<div class="souq-rec-card__body">
					<h3 class="souq-rec-card__title">
						<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $rec->get_name() ); ?></a>
					</h3>
					<div class="souq-rec-card__foot">
						<span class="souq-rec-card__price"><?php echo wp_kses_post( $rec->get_price_html() ); ?></span>
						<span class="souq-rec-card__go" aria-hidden="true"><?php echo souq_icon( 'chevron-right' ); ?></span>
					</div>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
