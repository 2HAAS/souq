<?php
/**
 * Predictive product search: REST route consumed by assets/js/ajax-search.js.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ajax_Search {

	private static $instance = null;
	const MAX_RESULTS = 6;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	public function register_route() {
		register_rest_route(
			'souq/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'query' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public function handle( \WP_REST_Request $request ) {
		$query = trim( (string) $request->get_param( 'query' ) );

		// Mirror the front-end's 2-character minimum and cap length so the
		// public endpoint can't be used for very short/long LIKE scans.
		if ( mb_strlen( $query ) < 2 || ! class_exists( 'WooCommerce' ) ) {
			return rest_ensure_response( array( 'products' => array() ) );
		}
		$query = mb_substr( $query, 0, 100 );

		// Repeated and common searches are answered from a short-lived cache
		// so anonymous traffic can't turn every keystroke into a database scan.
		$cache_key = 'souq_search_' . md5( strtolower( $query ) . '|' . get_option( 'woocommerce_hide_out_of_stock_items' ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return rest_ensure_response( array( 'products' => $cached ) );
		}

		// Respect the same visibility rules as WooCommerce's own search:
		// catalog visibility "Hidden"/"Shop only", password-protected
		// products, and the "Hide out of stock items" setting.
		$exclude_terms = array( 'exclude-from-search' );
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$exclude_terms[] = 'outofstock';
		}

		$wp_query = new \WP_Query(
			array(
				's'                   => $query,
				'post_type'           => 'product',
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => self::MAX_RESULTS,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => $exclude_terms,
						'operator' => 'NOT IN',
					),
				),
			)
		);

		$products = array();

		foreach ( $wp_query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}

			$terms    = get_the_terms( $post->ID, 'product_cat' );
			$category = ( is_array( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : '';

			$products[] = array(
				'id'          => $product->get_id(),
				'name'        => $product->get_name(),
				'url'         => get_permalink( $product->get_id() ),
				'thumbnail'   => self::get_thumbnail( $product ),
				// Plain text (entities decoded): the client escapes it before display.
				'price_html'  => html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'category'    => $category,
			);
		}

		wp_reset_postdata();

		set_transient( $cache_key, $products, (int) apply_filters( 'souq_search_cache_seconds', MINUTE_IN_SECONDS ) );

		return rest_ensure_response( array( 'products' => $products ) );
	}

	private static function get_thumbnail( $product ) {
		$image_id = $product->get_image_id();
		if ( $image_id ) {
			$src = wp_get_attachment_image_url( $image_id, 'souq-search-thumb' );
			if ( $src ) {
				return $src;
			}
		}
		return wc_placeholder_img_src( 'souq-search-thumb' );
	}
}
