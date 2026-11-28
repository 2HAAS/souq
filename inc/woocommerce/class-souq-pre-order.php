<?php
/**
 * YITH Pre-Order compatible pre-order support, built directly into Souq.
 *
 * Mirrors the post-meta keys used by YITH Pre-Order for WooCommerce so the
 * theme works standalone AND stays compatible when that plugin is active:
 * `_ywpo_preorder`, `_ywpo_preorder_label`, `_ywpo_preorder_availability_date_label`,
 * `_ywpo_preorder_no_date_label`, `_ywpo_start_mode`, `_ywpo_start_date`,
 * `_ywpo_availability_date_mode`, `_ywpo_for_sale_date`,
 * `_ywpo_dynamic_availability_date`, `_ywpo_price_mode`, `_ywpo_preorder_price`,
 * `_ywpo_preorder_discount_percentage`, `_ywpo_preorder_discount_fixed`,
 * `_ywpo_preorder_increase_percentage`, `_ywpo_preorder_increase_fixed`,
 * `_ywpo_max_qty_enabled`, `_ywpo_max_qty`.
 *
 * Everything is read-only on product meta — the theme never writes pre-order
 * flags itself (those come from the YITH plugin's admin UI, or a future
 * Souq admin panel). On the frontend we only read, compute display text and
 * flag order items at checkout.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Pre_Order
 *
 * Integrates pre-order purchasing into the Souq product page: custom
 * "Pre-order now" button text, availability date messaging, price-mode
 * adjustments, and order-item flagging at checkout.
 */
class Pre_Order {

	private static $instance = null;

	/**
	 * Fallback button text when no Customizer default is set.
	 */
	const DEFAULT_LABEL = 'Pre-order now';

	/**
	 * Fallback availability label.
	 */
	const DEFAULT_AVAILABILITY_LABEL = 'Available on: {date} at {time}';

	/**
	 * Fallback no-date label.
	 */
	const DEFAULT_NO_DATE_LABEL = 'Pre-order now, ships when ready.';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		if ( ! class_exists( '\WooCommerce' ) ) {
			return;
		}

		// Button text on single product and loop.
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'add_to_cart_text' ), 15, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'add_to_cart_text' ), 15, 2 );

		// Availability/stock messaging on single product page.
		add_filter( 'woocommerce_get_availability', array( $this, 'get_availability' ), 20, 2 );

		// Flag order items and the order as containing a pre-order.
		add_action( 'woocommerce_new_order_item', array( $this, 'add_order_item_meta' ), 10, 3 );
	}

	/**
	 * Is the given product flagged as a pre-order?
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return bool
	 */
	public static function is_pre_order( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}
		if ( ! in_array( $product->get_type(), array( 'simple', 'variation' ), true ) ) {
			return false;
		}
		return 'yes' === $product->get_meta( '_ywpo_preorder' );
	}

	/**
	 * Custom "Pre-order now" label, honouring per-product override first.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	public static function get_label( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return self::DEFAULT_LABEL;
		}

		$override = $product->get_meta( '_ywpo_preorder_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$customizer = get_theme_mod( 'souq_pre_order_label', '' );
		if ( ! empty( $customizer ) ) {
			return $customizer;
		}

		return self::DEFAULT_LABEL;
	}

	/**
	 * Get the per-product availability label (or Customizer default).
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	public static function get_availability_label( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return self::DEFAULT_AVAILABILITY_LABEL;
		}

		$override = $product->get_meta( '_ywpo_preorder_availability_date_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$customizer = get_theme_mod( 'souq_pre_order_availability_label', '' );
		if ( ! empty( $customizer ) ) {
			return $customizer;
		}

		return self::DEFAULT_AVAILABILITY_LABEL;
	}

	/**
	 * Get the label used when no release date is configured.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	public static function get_no_date_label( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return self::DEFAULT_NO_DATE_LABEL;
		}

		$override = $product->get_meta( '_ywpo_preorder_no_date_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$customizer = get_theme_mod( 'souq_pre_order_no_date_label', '' );
		if ( ! empty( $customizer ) ) {
			return $customizer;
		}

		return self::DEFAULT_NO_DATE_LABEL;
	}

	/**
	 * Get the pre-order price mode for a product.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string One of: default, fixed, discount_percentage, discount_fixed, increase_percentage, increase_fixed.
	 */
	public static function get_price_mode( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return 'default';
		}
		return $product->get_meta( '_ywpo_price_mode' ) ?: 'default';
	}

	/**
	 * Apply a pre-order price adjustment to a base price.
	 *
	 * @param string|float $price   Base price.
	 * @param WC_Product|int $product Product object or ID.
	 * @return string Adjusted price.
	 */
	public static function get_price( $price, $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return $price;
		}

		$mode = self::get_price_mode( $product );
		if ( 'default' === $mode ) {
			return $price;
		}

		if ( 'fixed' === $mode ) {
			$fixed = $product->get_meta( '_ywpo_preorder_price' );
			return $fixed ? $fixed : $price;
		}

		if ( 'discount_percentage' === $mode && $product->get_meta( '_ywpo_preorder_discount_percentage' ) ) {
			$price = (float) $price - ( ( (float) $price * (float) $product->get_meta( '_ywpo_preorder_discount_percentage' ) ) / 100 );
		}

		if ( 'discount_fixed' === $mode && $product->get_meta( '_ywpo_preorder_discount_fixed' ) ) {
			$price = (float) $price - (float) $product->get_meta( '_ywpo_preorder_discount_fixed' );
			if ( 0 > $price ) {
				$price = '0';
			}
		}

		if ( 'increase_percentage' === $mode && $product->get_meta( '_ywpo_preorder_increase_percentage' ) ) {
			$price = (float) $price + ( ( (float) $price * (float) $product->get_meta( '_ywpo_preorder_increase_percentage' ) ) / 100 );
		}

		if ( 'increase_fixed' === $mode && $product->get_meta( '_ywpo_preorder_increase_fixed' ) ) {
			$price = (float) $price + (float) $product->get_meta( '_ywpo_preorder_increase_fixed' );
		}

		return round( (float) $price, apply_filters( 'ywpo_price_decimals', wc_get_price_decimals(), $price, $product ) );
	}

	/**
	 * Replaces the Add to cart button text with the pre-order label when active.
	 *
	 * @param string     $text    Original button text.
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public function add_to_cart_text( $text, $product ) {
		if ( self::is_pre_order( $product ) ) {
			return self::get_label( $product );
		}
		return $text;
	}

	/**
	 * Appends pre-order availability info to the stock/availability text on
	 * single product pages.
	 *
	 * @param array      $availability Availability array from WC.
	 * @param WC_Product $product      Product object.
	 * @return array
	 */
	public function get_availability( $availability, $product ) {
		if ( ! is_product() || ! self::is_pre_order( $product ) ) {
			return $availability;
		}

		$html = self::get_availability_html( $product );
		if ( $html ) {
			$availability['availability'] = ( isset( $availability['availability'] ) ? $availability['availability'] . ' ' : '' ) . $html;
			$availability['class']        = isset( $availability['class'] )
				? $availability['class'] . ' souq-pre-order'
				: 'souq-pre-order';
		}

		return $availability;
	}

	/**
	 * Render the availability/release date HTML for a pre-order product.
	 *
	 * @param WC_Product $product Product object.
	 * @return string HTML, empty when there is nothing to show.
	 */
	public static function get_availability_html( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product || ! self::is_pre_order( $product ) ) {
			return '';
		}

		$mode = $product->get_meta( '_ywpo_availability_date_mode' );
		if ( empty( $mode ) || 'no_date' === $mode ) {
			$label = self::get_no_date_label( $product );
			return $label ? '<p class="souq-pre-order__availability">' . esc_html( $label ) . '</p>' : '';
		}

		$timestamp = self::calculate_availability_date_timestamp( $product );
		if ( ! $timestamp ) {
			return '';
		}

		$label = self::get_availability_label( $product );
		if ( function_exists( 'ywpo_print_date' ) ) {
			$date  = ywpo_print_date( $timestamp );
			$time  = ywpo_print_time( $timestamp );
		} else {
			$date  = date( get_option( 'date_format' ), $timestamp );
			$time  = date( get_option( 'time_format' ), $timestamp );
		}

		$label = str_replace( '{availability_date}', '<span class="availability_date">' . esc_html( $date ) . '</span>', $label );
		$label = str_replace( '{availability_time}', '<span class="availability_time">' . esc_html( $time ) . '</span>', $label );

		return '<div class="souq-pre-order__availability">' . wp_kses_post( $label ) . '</div>';
	}

	/**
	 * Calculates the availability date timestamp for a product.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return int|false Timestamp or false when no date can be computed.
	 */
	public static function calculate_availability_date_timestamp( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		$mode              = $product->get_meta( '_ywpo_availability_date_mode' );
		$days              = (int) $product->get_meta( '_ywpo_dynamic_availability_date' );
		$for_sale_timestamp = (int) $product->get_meta( '_ywpo_for_sale_date' );

		if ( $for_sale_timestamp && empty( $mode ) ) {
			return $for_sale_timestamp;
		}

		if ( 'dynamic' === $mode ) {
			return time() + ( $days * DAY_IN_SECONDS );
		}

		if ( 'date' === $mode ) {
			return $for_sale_timestamp ? $for_sale_timestamp : false;
		}

		return false;
	}

	/**
	 * Flag the order item and the order as containing a pre-order product.
	 *
	 * @param int                   $item_id  Order item ID.
	 * @param WC_Order_Item_Product $item     Order item object.
	 * @param int                   $order_id Order ID.
	 */
	public function add_order_item_meta( $item_id, $item, $order_id ) {
		if ( 'line_item' !== $item->get_type() ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$product = $item->get_product();
		if ( ! self::is_pre_order( $product ) ) {
			return;
		}

		$order_has_preorder = function_exists( 'ywpo_order_has_pre_order' )
			? ywpo_order_has_pre_order( $order )
			: 'yes' === $order->get_meta( '_order_has_preorder' );

		if ( ! $order_has_preorder ) {
			$order->update_meta_data( '_order_has_preorder', 'yes' );
			$order->update_meta_data( '_ywpo_status', 'waiting' );
		}

		$item->update_meta_data( '_ywpo_item_preorder', 'yes' );
		$item->update_meta_data( '_ywpo_item_status', 'waiting' );
		$item->update_meta_data(
			'_ywpo_item_for_sale_date',
			self::calculate_availability_date_timestamp( $product )
		);
		$item->save();

		$pre_order_items = $order->get_meta( '_ywpo_pre_order_items' );
		if ( ! $pre_order_items ) {
			$pre_order_items = array();
		}
		$pre_order_items[ $item_id ] = 'waiting';
		$order->update_meta_data( '_ywpo_pre_order_items', $pre_order_items );

		$order->add_order_note(
			sprintf(
				/* translators: %s: item name. */
				__( 'Item %s was pre-ordered', 'souq' ),
				$product->get_formatted_name()
			)
		);
		$order->save();
	}
}

/**
 * Unique access to instance of Souq\Pre_Order class.
 *
 * @return \Souq\Pre_Order
 */
function souq_pre_order() {
	return \Souq\Pre_Order::instance();
}

/**
 * Compatibility shim functions mirroring YITH Pre-Order Utils, defined only
 * when YITH hasn't already declared them.
 */
if ( ! function_exists( 'yith_pre_order_is_active' ) ) {
	/**
	 * Check if a product can be displayed as pre-order in the shop.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return bool
	 */
	function yith_pre_order_is_active( $product ) {
		return \Souq\Pre_Order::is_pre_order( $product );
	}
}

if ( ! function_exists( 'yith_pre_order_get_label' ) ) {
	/**
	 * Get the pre-order button label for a product.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	function yith_pre_order_get_label( $product ) {
		return \Souq\Pre_Order::get_label( $product );
	}
}

if ( ! function_exists( 'yith_pre_order_get_availability_html' ) ) {
	/**
	 * Render the availability date HTML for a pre-order product.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	function yith_pre_order_get_availability_html( $product ) {
		return \Souq\Pre_Order::get_availability_html( $product );
	}
}
