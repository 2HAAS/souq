<?php
/**
 * Customer reviews: average rating, the reviews themselves and the form.
 * Switched on and off in Souq → Settings → Product page sections. Not a
 * comments_template() call — WooCommerce's own template depends on its
 * (disabled) stylesheet and star font — but the same data and the same
 * form handler (WC_Comments), so moderation, verified-owner badges and
 * the "rating required" rule all keep working.
 *
 * @package Souq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;

if ( ! $product instanceof WC_Product || ! \Souq\Product_Page_Settings::enabled( 'reviews' ) ) {
	return;
}

$product_id = $product->get_id();
$reviews    = get_comments(
	array(
		'post_id' => $product_id,
		'status'  => 'approve',
		'type'    => 'review',
		'number'  => 50,
		'order'   => 'DESC',
	)
);
$total      = (int) $product->get_review_count();
$average    = (float) $product->get_average_rating();
$allowed    = $product->get_reviews_allowed();

// With no reviews and posting closed there is nothing worth a section.
if ( empty( $reviews ) && ! $allowed ) {
	return;
}

$ratings_on = function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled();
$counts     = $ratings_on ? $product->get_rating_counts() : array();
?>
<section id="souq-reviews" class="souq-reviews souq-container" aria-labelledby="souq-reviews-heading">
	<h2 id="souq-reviews-heading" class="souq-section-heading"><?php esc_html_e( 'Customer reviews', 'souq' ); ?></h2>

	<div class="souq-reviews__layout">
		<aside class="souq-reviews__summary">
			<?php if ( $total && $ratings_on ) : ?>
				<p class="souq-reviews__score"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></p>
				<?php souq_render_stars( $average ); ?>
				<p class="souq-reviews__count">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of reviews */
							_n( 'Based on %s review', 'Based on %s reviews', $total, 'souq' ),
							number_format_i18n( $total )
						)
					);
					?>
				</p>

				<ul class="souq-reviews__bars">
					<?php for ( $star = 5; $star >= 1; $star-- ) : ?>
						<?php
						$n = isset( $counts[ $star ] ) ? (int) $counts[ $star ] : 0;
						$w = $total ? round( $n / $total * 100 ) : 0;
						?>
						<li>
							<span class="souq-reviews__bar-label"><?php echo (int) $star; ?>★</span>
							<span class="souq-reviews__bar"><span style="width:<?php echo (int) $w; ?>%"></span></span>
							<span class="souq-reviews__bar-n"><?php echo (int) $n; ?></span>
						</li>
					<?php endfor; ?>
				</ul>
			<?php elseif ( $total ) : ?>
				<p class="souq-reviews__count">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of reviews */
							_n( '%s review', '%s reviews', $total, 'souq' ),
							number_format_i18n( $total )
						)
					);
					?>
				</p>
			<?php else : ?>
				<p class="souq-reviews__count"><?php esc_html_e( 'No reviews yet.', 'souq' ); ?></p>
			<?php endif; ?>
		</aside>

		<div class="souq-reviews__main">
			<?php if ( $reviews ) : ?>
				<ol class="souq-reviews__list">
					<?php foreach ( $reviews as $review ) : ?>
						<?php
						$rating   = $ratings_on ? (int) get_comment_meta( $review->comment_ID, 'rating', true ) : 0;
						$verified = function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $review->comment_ID );
						?>
						<li id="review-<?php echo (int) $review->comment_ID; ?>" class="souq-review">
							<header class="souq-review__head">
								<?php echo get_avatar( $review, 40, '', '', array( 'class' => 'souq-review__avatar' ) ); ?>
								<div>
									<p class="souq-review__author"><?php echo esc_html( get_comment_author( $review ) ); ?>
										<?php if ( $verified && 'yes' === get_option( 'woocommerce_review_rating_verification_label', 'yes' ) ) : ?>
											<span class="souq-review__verified"><?php esc_html_e( 'Verified purchase', 'souq' ); ?></span>
										<?php endif; ?>
									</p>
									<p class="souq-review__date">
										<time datetime="<?php echo esc_attr( get_comment_date( 'c', $review ) ); ?>"><?php echo esc_html( get_comment_date( '', $review ) ); ?></time>
									</p>
								</div>
								<?php
								if ( $rating ) {
									souq_render_stars( $rating );
								}
								?>
							</header>
							<div class="souq-review__text"><?php echo wp_kses_post( wpautop( get_comment_text( $review ) ) ); ?></div>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>

			<?php if ( $allowed ) : ?>
				<?php
				$can_review = 'no' === get_option( 'woocommerce_review_rating_verification_required' ) || wc_customer_bought_product( '', get_current_user_id(), $product_id );

				if ( $can_review ) :
					$rating_field = '';
					if ( $ratings_on ) {
						$rating_field  = '<fieldset class="souq-rate"><legend>' . esc_html__( 'Your rating', 'souq' ) . ( 'yes' === get_option( 'woocommerce_review_rating_required' ) ? ' <span class="required">*</span>' : '' ) . '</legend><div class="souq-rate__stars">';
						for ( $i = 5; $i >= 1; $i-- ) {
							/* translators: %d: stars */
							$rating_field .= sprintf(
								'<input type="radio" id="souq-rate-%1$d" name="rating" value="%1$d"><label for="souq-rate-%1$d"><span class="screen-reader-text">%2$s</span></label>',
								$i,
								esc_html( sprintf( _n( '%d star', '%d stars', $i, 'souq' ), $i ) )
							);
						}
						$rating_field .= '</div></fieldset>';
					}

					comment_form(
						array(
							'title_reply'         => $total ? __( 'Write a review', 'souq' ) : __( 'Be the first to review', 'souq' ),
							'title_reply_before'  => '<h3 id="reply-title" class="souq-reviews__form-title comment-reply-title">',
							'title_reply_after'   => '</h3>',
							'label_submit'        => __( 'Submit review', 'souq' ),
							'class_submit'        => 'souq-btn souq-btn--primary',
							'submit_field'        => '<p class="form-submit">%1$s %2$s</p>',
							'logged_in_as'        => '',
							'comment_notes_before' => '',
							'comment_field'       => $rating_field . '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'Your review', 'souq' ) . ' <span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="5" required></textarea></p>',
							'fields'              => array(
								'author' => '<p class="comment-form-author"><label for="author">' . esc_html__( 'Name', 'souq' ) . ' <span class="required">*</span></label><input id="author" name="author" type="text" autocomplete="name" required></p>',
								'email'  => '<p class="comment-form-email"><label for="email">' . esc_html__( 'Email', 'souq' ) . ' <span class="required">*</span></label><input id="email" name="email" type="email" autocomplete="email" required></p>',
							),
						),
						$product_id
					);
				else :
					?>
					<p class="souq-reviews__notice"><?php esc_html_e( 'Only customers who have purchased this product can leave a review.', 'souq' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
</section>
