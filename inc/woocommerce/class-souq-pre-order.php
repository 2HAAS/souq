<?php
/**
 * Souq's standalone pre-order engine and product/order metadata:
 * `_souq_pre_order_enabled`, `_souq_pre_order_label`, `_souq_pre_order_availability_label`,
 * `_souq_pre_order_no_date_label`, `_souq_pre_order_start_mode`, `_souq_pre_order_start_date`,
 * `_souq_pre_order_availability_mode`, `_souq_pre_order_release_date`,
 * `_souq_pre_order_dynamic_availability_days`, `_souq_pre_order_price_mode`, `_souq_pre_order_price`,
 * `_souq_pre_order_discount_percentage`, `_souq_pre_order_discount_fixed`,
 * `_souq_pre_order_increase_percentage`, `_souq_pre_order_increase_fixed`,
 * `_souq_pre_order_max_quantity_enabled`, `_souq_pre_order_max_quantity`.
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
 * Handles Souq pre-order pricing, display, order metadata, and notifications.
 */
class Pre_Order {

	private static $instance = null;
	private $product_from_availability = null;

	/**
	 * Fallback button text when no Customizer default is set.
	 */
	const DEFAULT_LABEL = 'Pre-order now';

	/**
	 * Fallback availability label.
	 */
	const DEFAULT_AVAILABILITY_LABEL = 'Available on: {availability_date} at {availability_time}';

	/**
	 * Fallback no-date label.
	 */
	const DEFAULT_NO_DATE_LABEL = 'Pre-order now, ships when ready.';

	/**
	 * WP-Cron hook that ends elapsed date-based pre-orders.
	 */
	const EXPIRY_HOOK = 'souq_pre_order_expire';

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

		add_filter( 'woocommerce_product_get_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_variation_prices_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_variation_prices_sale_price', array( $this, 'filter_variation_sale_price' ), 20, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'add_pre_order_price_hash' ), 20, 3 );
		add_filter( 'woocommerce_product_is_on_sale', array( $this, 'filter_is_on_sale' ), 20, 2 );
		add_filter( 'woocommerce_show_variation_price', array( $this, 'show_variation_price' ), 20, 2 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'format_order_item_meta' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_internal_order_item_meta' ) );

		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'add_to_cart_text' ), 15, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'add_to_cart_text' ), 15, 2 );
		add_filter( 'woocommerce_get_availability', array( $this, 'remember_product_from_availability' ), 10, 2 );
		add_filter( 'woocommerce_get_stock_html', array( $this, 'print_single_availability' ), 99, 2 );
		add_filter( 'woocommerce_post_class', array( $this, 'add_product_classes' ), 10, 2 );
		add_filter( 'woocommerce_available_variation', array( $this, 'add_variation_pre_order_data' ), 10, 3 );
		add_action( 'woocommerce_after_cart_item_name', array( $this, 'print_cart_pre_order_label' ), 80 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_store_api_cart_pre_order_data' ), 80, 2 );
		add_action( 'woocommerce_shop_loop_item_title', array( $this, 'print_loop_availability' ), 11 );
		add_action( 'woocommerce_new_order_item', array( $this, 'add_order_item_meta' ), 10, 3 );
		add_filter( 'woocommerce_email_classes', array( $this, 'register_email_classes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_script' ), 20 );
		add_action( self::EXPIRY_HOOK, array( $this, 'expire_due_pre_orders' ) );
		add_action( 'init', array( $this, 'schedule_expiry_job' ) );
		add_action( 'switch_theme', array( __CLASS__, 'unschedule_expiry_job' ) );

		$notification_hooks = array(
			'woocommerce_order_status_pending_to_on-hold_notification',
			'woocommerce_order_status_failed_to_on-hold_notification',
			'woocommerce_order_status_cancelled_to_on-hold_notification',
			'woocommerce_order_status_pending_to_processing_notification',
			'woocommerce_order_status_failed_to_processing_notification',
			'woocommerce_order_status_cancelled_to_processing_notification',
			'woocommerce_order_status_on-hold_to_processing_notification',
			'woocommerce_order_status_completed_notification',
		);
		foreach ( $notification_hooks as $hook ) {
			add_action( $hook, array( $this, 'send_pre_order_emails' ), 10, 2 );
		}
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

		if ( 'yes' !== get_option( 'souq_pre_order_enabled', 'yes' ) ) {
			return false;
		}

		if ( ! in_array( $product->get_type(), array( 'simple', 'variation' ), true ) ) {
			return false;
		}

		if ( 'yes' !== $product->get_meta( '_souq_pre_order_enabled' ) || 'outofstock' === $product->get_stock_status( 'edit' ) ) {
			return false;
		}

		// Read-only: an elapsed pre-order simply stops being one. The stored
		// flag is cleared later by the scheduled expire_due_pre_orders() job,
		// never during a shopper's page view.
		if ( self::should_expire_pre_order( $product ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get the label used by Souq's pre-order button components.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	public static function get_label( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return self::DEFAULT_LABEL;
		}

		$override = $product->get_meta( '_souq_pre_order_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$global_label = get_option( 'souq_pre_order_add_to_cart_label', '' );
		if ( ! empty( $global_label ) ) {
			return $global_label;
		}

		return self::DEFAULT_LABEL;
	}

	/**
	 * Get the global or per-product availability label.
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string
	 */
	public static function get_availability_label( $product ) {
		$product = wc_get_product( $product );
		if ( ! $product instanceof \WC_Product ) {
			return self::DEFAULT_AVAILABILITY_LABEL;
		}

		$override = $product->get_meta( '_souq_pre_order_availability_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$global_label = get_option( 'souq_pre_order_availability_label', '' );
		if ( ! empty( $global_label ) ) {
			return $global_label;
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

		$override = $product->get_meta( '_souq_pre_order_no_date_label' );
		if ( ! empty( $override ) ) {
			return $override;
		}

		$global_label = get_option( 'souq_pre_order_no_date_label', '' );
		if ( ! empty( $global_label ) ) {
			return $global_label;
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

		$mode = $product->get_meta( '_souq_pre_order_price_mode' );
		if ( $mode ) {
			return $mode;
		}


		return 'default';
	}

	/**
	 * Calculate a Souq pre-order price from its configured mode.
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
			$fixed = $product->get_meta( '_souq_pre_order_price' );
			return $fixed ? $fixed : $price;
		}

		if ( 'discount_percentage' === $mode && $product->get_meta( '_souq_pre_order_discount_percentage' ) ) {
			$price = (float) $price - ( ( (float) $price * (float) $product->get_meta( '_souq_pre_order_discount_percentage' ) ) / 100 );
		}

		if ( 'discount_fixed' === $mode && $product->get_meta( '_souq_pre_order_discount_fixed' ) ) {
			$price = (float) $price - (float) $product->get_meta( '_souq_pre_order_discount_fixed' );
			if ( 0 > $price ) {
				$price = '0';
			}
		}

		if ( 'increase_percentage' === $mode && $product->get_meta( '_souq_pre_order_increase_percentage' ) ) {
			$price = (float) $price + ( ( (float) $price * (float) $product->get_meta( '_souq_pre_order_increase_percentage' ) ) / 100 );
		}

		if ( 'increase_fixed' === $mode && $product->get_meta( '_souq_pre_order_increase_fixed' ) ) {
			$price = (float) $price + (float) $product->get_meta( '_souq_pre_order_increase_fixed' );
		}

		return round( max( 0, (float) $price ), apply_filters( 'souq_pre_order_price_decimals', wc_get_price_decimals(), $price, $product ) );
	}

	/**
	 * Apply the Souq pre-order price to WooCommerce price reads.
	 *
	 * @param string|float $price   Current price.
	 * @param WC_Product   $product Product object.
	 * @return string|float
	 */
	public function filter_product_price( $price, $product ) {
		return self::is_pre_order( $product ) ? self::get_price( $price, $product ) : $price;
	}

	/**
	 * Show the regular price crossed out when the configured pre-order price is lower.
	 *
	 * @param bool       $on_sale Whether WooCommerce considers the product on sale.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function filter_is_on_sale( $on_sale, $product ) {
		if ( ! $product instanceof \WC_Product || 'yes' !== get_option( 'souq_pre_order_show_regular_price', 'yes' ) ) {
			return $on_sale;
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation instanceof \WC_Product_Variation || ! self::is_pre_order( $variation ) ) {
					continue;
				}
				$regular_price = $variation->get_regular_price( 'edit' );
				$base_price    = $variation->get_price( 'edit' );
				if ( '' !== $regular_price && '' !== $base_price && (float) self::get_price( $base_price, $variation ) < (float) $regular_price ) {
					return true;
				}
			}
			return $on_sale;
		}
		if ( ! self::is_pre_order( $product ) ) {
			return $on_sale;
		}

		$regular_price = $product->get_regular_price( 'edit' );
		$base_price    = $product->get_price( 'edit' );
		if ( '' === $regular_price || '' === $base_price ) {
			return $on_sale;
		}

		$pre_order_price = (float) self::get_price( $base_price, $product );
		return $on_sale || $pre_order_price < (float) $regular_price;
	}

	/**
	 * Keep adjusted variation prices eligible for WooCommerce sale formatting.
	 *
	 * @param string|float $sale_price Existing variation sale price.
	 * @param WC_Product   $variation  Variation object.
	 * @return string|float
	 */
	public function filter_variation_sale_price( $sale_price, $variation ) {
		if ( self::is_pre_order( $variation ) && 'yes' === get_option( 'souq_pre_order_show_regular_price', 'yes' ) ) {
			return self::get_price( $variation->get_price( 'edit' ), $variation );
		}
		return $sale_price;
	}

	/**
	 * Vary cached variable prices when global pre-order settings change.
	 *
	 * @param array       $price_hash Variation price cache hash.
	 * @param WC_Product  $product    Variable product.
	 * @param bool        $for_display Whether the prices are for display.
	 * @return array
	 */
	public function add_pre_order_price_hash( $price_hash, $product, $for_display ) {
		$price_hash[] = get_option( 'souq_pre_order_enabled', 'yes' );
		$price_hash[] = get_option( 'souq_pre_order_show_regular_price', 'yes' );

		// Which variations are pre-orders *right now*. Without this, a cached
		// price keeps the pre-order price after a variation's date passes (or
		// misses one that just started) until something else clears the cache.
		$active = array();
		if ( $product instanceof \WC_Product_Variable ) {
			foreach ( $product->get_children() as $variation_id ) {
				if ( self::is_pre_order( $variation_id ) ) {
					$active[] = $variation_id;
				}
			}
		}
		$price_hash[] = implode( ',', $active );

		return $price_hash;
	}

	/**
	 * Keep variable-product prices visible when a variation is a pre-order.
	 *
	 * @param bool                $show_price Whether the variable price should show.
	 * @param WC_Product_Variable $product    Variable product.
	 * @return bool
	 */
	public function show_variation_price( $show_price, $product ) {
		if ( ! $product instanceof \WC_Product_Variable ) {
			return $show_price;
		}

		foreach ( $product->get_children() as $variation_id ) {
			if ( self::is_pre_order( $variation_id ) ) {
				return true;
			}
		}

		return $show_price;
	}

	/**
	 * Calculate a price using migrated adjustment metadata.
	 *
	 * @param string|float $price   Base price.
	 * @param WC_Product   $product Product object.
	 * @return string|float
	 */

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
	 * Remember the current product for themes that pass only stock HTML.
	 *
	 * @param array      $availability Availability array from WC.
	 * @param WC_Product $product      Product object.
	 * @return array
	 */
	public function remember_product_from_availability( $availability, $product ) {
		$this->product_from_availability = $product;
		return $availability;
	}

	/**
	 * Append release information to the single-product stock markup.
	 *
	 * @param string     $stock_html Existing stock HTML.
	 * @param WC_Product $product    Product object.
	 * @return string
	 */
	public function print_single_availability( $stock_html, $product = false ) {
		if ( ! is_product() ) {
			return $stock_html;
		}
		if ( ! $product instanceof \WC_Product ) {
			$product = $this->product_from_availability;
		}
		if ( ! $product instanceof \WC_Product || ! self::is_pre_order( $product ) ) {
			return $stock_html;
		}

		return $stock_html . self::get_availability_html( $product );
	}

	/**
	 * Add pre-order CSS classes to product cards and single-product wrappers.
	 *
	 * @param array      $classes Existing classes.
	 * @param WC_Product $product Product object.
	 * @return array
	 */
	public function add_product_classes( $classes, $product ) {
		if ( ! self::is_pre_order( $product ) ) {
			return $classes;
		}

		$classes[] = 'souq-pre-order-product';
		$mode      = self::get_availability_mode( $product );
		$timestamp = self::calculate_availability_date_timestamp( $product );
		if ( 'date' === $mode && $timestamp && $timestamp > time() ) {
			$classes[] = 'souq-pre-order-product-not-available';
		}
		return $classes;
	}

	/**
	 * Add the label consumed by WooCommerce's variation form.
	 *
	 * @param array                $data            Variation data.
	 * @param WC_Product_Variable  $variable_product Parent variable product.
	 * @param WC_Product_Variation $variation       Variation object.
	 * @return array
	 */
	public function add_variation_pre_order_data( $data, $variable_product, $variation ) {
		if ( self::is_pre_order( $variation ) ) {
			$data['is_pre_order']    = 'yes';
			$data['pre_order_label'] = self::get_label( $variation );
		}
		return $data;
	}

	/**
	 * Print the pre-order label below the item name on the classic cart page.
	 *
	 * @param array $cart_item Cart item.
	 */
	public function print_cart_pre_order_label( $cart_item ) {
		if ( ! is_cart() || empty( $cart_item['data'] ) || ! self::is_pre_order( $cart_item['data'] ) ) {
			return;
		}

		echo '<div class="souq-pre-order-cart-label">' . esc_html__( 'Pre-order product', 'souq' ) . '</div>';
	}

	/**
	 * Include pre-order details in the Store API response used by Cart blocks.
	 *
	 * @param array $item_data Existing cart item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function add_store_api_cart_pre_order_data( $item_data, $cart_item ) {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || empty( $cart_item['data'] ) || ! self::is_pre_order( $cart_item['data'] ) ) {
			return $item_data;
		}

		$product = $cart_item['data'];
		$label   = self::get_label( $product );
		$item_data[] = array(
			'key'     => __( 'Pre-order', 'souq' ),
			'value'   => $label,
			'display' => $label,
			'raw_key' => '_souq_pre_order',
		);

		$mode = self::get_availability_mode( $product );
		if ( 'no_date' === $mode ) {
			$availability = trim( wp_strip_all_tags( self::get_no_date_label( $product ) ) );
		} else {
			$timestamp = self::calculate_availability_date_timestamp( $product );
			$availability = $timestamp
				? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp )
				: '';
		}

		if ( '' !== $availability ) {
			$item_data[] = array(
				'key'     => __( 'Availability', 'souq' ),
				'value'   => $availability,
				'display' => $availability,
				'raw_key' => '_souq_pre_order_availability',
			);
		}

		return $item_data;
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

		$mode = self::get_availability_mode( $product );
		if ( 'no_date' === $mode ) {
			$label = self::get_no_date_label( $product );
			return $label ? '<p class="souq-pre-order__availability">' . esc_html( $label ) . '</p>' : '';
		}

		$timestamp = self::calculate_availability_date_timestamp( $product );
		if ( ! $timestamp ) {
			return '';
		}

		$label = self::get_availability_label( $product );
		$date = wp_date( get_option( 'date_format' ), $timestamp );
		$time = wp_date( get_option( 'time_format' ), $timestamp );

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

		$mode              = self::get_availability_mode( $product );
		$days              = (int) $product->get_meta( '_souq_pre_order_dynamic_availability_days' );
		$for_sale_timestamp = (int) $product->get_meta( '_souq_pre_order_release_date' );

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
	 * Get the availability mode, inferring the legacy mode from a saved date.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	private static function get_availability_mode( $product ) {
		$mode = $product->get_meta( '_souq_pre_order_availability_mode' );
		if ( empty( $mode ) && $product->get_meta( '_souq_pre_order_release_date' ) ) {
			return 'date';
		}
		return in_array( $mode, array( 'no_date', 'date', 'dynamic' ), true ) ? $mode : 'no_date';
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
		if ( 'yes' === $item->get_meta( '_souq_pre_order_item' ) ) {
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

		if ( 'yes' !== $order->get_meta( '_souq_order_has_pre_order' ) ) {
			$order->update_meta_data( '_souq_order_has_pre_order', 'yes' );
			$order->update_meta_data( '_souq_pre_order_status', 'waiting' );
		}

		$item->update_meta_data( '_souq_pre_order_item', 'yes' );
		$item->update_meta_data( '_souq_pre_order_item_status', 'waiting' );
		$availability_timestamp = self::calculate_availability_date_timestamp( $product );
		$item->update_meta_data( '_souq_pre_order_item_release_date', $availability_timestamp ? $availability_timestamp : '' );
		$item->save();

		$pre_order_items = $order->get_meta( '_souq_pre_order_items' );
		if ( ! is_array( $pre_order_items ) ) {
			$pre_order_items = array();
		}
		$pre_order_items[ $item_id ] = 'waiting';
		$order->update_meta_data( '_souq_pre_order_items', $pre_order_items );

		$order->add_order_note(
			sprintf(
				/* translators: %s: item name. */
				__( 'Item %s was pre-ordered', 'souq' ),
				$product->get_formatted_name()
			)
		);
		$order->save();
	}

	/**
	 * Print release information in product loops when enabled in store settings.
	 */
	public function print_loop_availability() {
		global $product;

		if ( 'yes' !== get_option( 'souq_pre_order_show_availability_in_shop', 'yes' ) || ! $product instanceof \WC_Product || ! self::is_pre_order( $product ) ) {
			return;
		}

		$html = self::get_availability_html( $product );
		if ( $html ) {
			echo wp_kses_post( $html );
		}
	}

	/**
	 * Format order item metadata for WooCommerce's order editor.
	 *
	 * @param array                 $formatted_meta Formatted item metadata.
	 * @param WC_Order_Item_Product $item           Order item.
	 * @return array
	 */
	public function format_order_item_meta( $formatted_meta, $item ) {
		foreach ( $formatted_meta as $meta ) {
			if ( '_souq_pre_order_item' === $meta->key ) {
				$meta->display_key   = __( 'Pre-order item', 'souq' );
				$meta->display_value = __( 'Yes', 'souq' );
			} elseif ( '_souq_pre_order_item_release_date' === $meta->key && $meta->value ) {
				$meta->display_key   = __( 'Availability date', 'souq' );
				$meta->display_value = '<p>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $meta->value ) ) . '</p>';
			}
		}
		return $formatted_meta;
	}

	/**
	 * Keep internal email and order-status metadata out of order item details.
	 *
	 * @param array $hidden_meta Hidden metadata keys.
	 * @return array
	 */
	public function hide_internal_order_item_meta( $hidden_meta ) {
		$hidden_meta[] = '_souq_pre_order_email_sent';
		$hidden_meta[] = '_souq_pre_order_item_status';
		return $hidden_meta;
	}

	/**
	 * Change the selected variation's add-to-cart text on product pages.
	 */
	public function enqueue_frontend_script() {
		if ( ! is_product() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof \WC_Product || ! $product->is_type( 'variable' ) ) {
			return;
		}

		wp_enqueue_script( 'wc-add-to-cart-variation' );
		$script = "jQuery(function($){var button=$('.single_add_to_cart_button');if(!button.length){return;}var defaultHtml=button.html();$('form.variations_form').on('show_variation.souqPreOrder',function(event,variation){if('yes'===variation.is_pre_order){button.text(variation.pre_order_label); }else{button.html(defaultHtml);}}).on('hide_variation.souqPreOrder reset_data.souqPreOrder',function(){button.html(defaultHtml);});});";
		wp_add_inline_script( 'wc-add-to-cart-variation', $script, 'after' );
	}

	/**
	 * Register Souq's WooCommerce pre-order email notifications.
	 *
	 * @param array $email_classes Existing WooCommerce email classes.
	 * @return array
	 */
	public function register_email_classes( $email_classes ) {
		require_once __DIR__ . '/emails/class-souq-pre-order-emails.php';
		if ( ! class_exists( 'Souq_Pre_Order_Confirmed_Email' ) ) {
			return $email_classes;
		}
		$email_classes['Souq_Pre_Order_Confirmed_Email'] = new \Souq_Pre_Order_Confirmed_Email();
		$email_classes['Souq_Pre_Order_New_Email']       = new \Souq_Pre_Order_New_Email();
		return $email_classes;
	}

	/**
	 * Trigger order emails for pre-order items when WooCommerce sends status notifications.
	 *
	 * @param int|string $order_id Order ID.
	 * @param WC_Order   $order    Order object.
	 */
	public function send_pre_order_emails( $order_id, $order ) {
		if ( ! $order instanceof \WC_Order || 'yes' !== $order->get_meta( '_souq_order_has_pre_order' ) ) {
			return;
		}

		$items = $order->get_items();
		if ( empty( $items ) ) {
			return;
		}

		$mailer = \WC()->mailer();
		$has_confirmed_email = false;
		$has_new_email       = false;
		foreach ( $mailer->get_emails() as $email ) {
			if ( 'souq_pre_order_confirmed_email' === $email->id ) {
				$has_confirmed_email = true;
			} elseif ( 'souq_pre_order_new_email' === $email->id ) {
				$has_new_email = true;
			}
		}
		if ( ! $has_confirmed_email || ! $has_new_email ) {
			require_once __DIR__ . '/emails/class-souq-pre-order-emails.php';
			if ( ! class_exists( 'Souq_Pre_Order_Confirmed_Email' ) ) {
				return;
			}
			if ( ! $has_confirmed_email ) {
				new \Souq_Pre_Order_Confirmed_Email();
			}
			if ( ! $has_new_email ) {
				new \Souq_Pre_Order_New_Email();
			}
		}

		foreach ( $items as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product || 'yes' !== $item->get_meta( '_souq_pre_order_item' ) ) {
				continue;
			}
			if ( 'waiting' !== $item->get_meta( '_souq_pre_order_item_status' ) || 'yes' === $item->get_meta( '_souq_pre_order_email_sent' ) ) {
				continue;
			}

			$product = $item->get_product();
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			do_action( 'souq_pre_order_confirmed_email', $order, $product, $item->get_id() );
			do_action( 'souq_pre_order_new_email', $order, $product, $item->get_id() );
		}
	}

	/**
	 * Determine whether a date-based pre-order should end automatically.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	private static function should_expire_pre_order( $product ) {
		if ( 'yes' !== get_option( 'souq_pre_order_auto_end', 'yes' ) ) {
			return false;
		}

		$mode = self::get_availability_mode( $product );
		$date = (int) $product->get_meta( '_souq_pre_order_release_date' );
		if ( empty( $mode ) && $date ) {
			$mode = 'date';
		}

		return 'date' === $mode && $date > 0 && time() > $date;
	}

	/**
	 * End pre-order mode on a product whose availability date has passed.
	 *
	 * Only the enabled flag is switched off; the merchant's date and price
	 * settings are kept so the configuration is visible and reusable. Saving
	 * through CRUD also clears WooCommerce's cached variation prices.
	 *
	 * @param WC_Product $product Product object.
	 */
	private static function end_pre_order( $product ) {
		$product->update_meta_data( '_souq_pre_order_enabled', 'no' );
		$product->save();

		if ( $product instanceof \WC_Product_Variation && $product->get_parent_id() ) {
			wc_delete_product_transients( $product->get_parent_id() );
		}
	}

	/**
	 * Cron callback: end every date-based pre-order whose date has passed.
	 *
	 * Runs hourly from WP-Cron so expiry never happens inside a storefront
	 * request. Processes in batches to stay within request time limits.
	 */
	public function expire_due_pre_orders() {
		if ( 'yes' !== get_option( 'souq_pre_order_auto_end', 'yes' ) ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_souq_pre_order_enabled',
						'value' => 'yes',
					),
					array(
						'key'     => '_souq_pre_order_release_date',
						'value'   => time(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && self::should_expire_pre_order( $product ) ) {
				self::end_pre_order( $product );
			}
		}
	}

	/**
	 * Ensure the hourly expiry job is scheduled.
	 */
	public function schedule_expiry_job() {
		if ( ! wp_next_scheduled( self::EXPIRY_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::EXPIRY_HOOK );
		}
	}

	/**
	 * Remove the expiry job when the theme is switched away.
	 */
	public static function unschedule_expiry_job() {
		wp_clear_scheduled_hook( self::EXPIRY_HOOK );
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

