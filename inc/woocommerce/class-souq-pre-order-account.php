<?php
/**
 * Customer account and downloadable-product behavior for Souq pre-orders.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides the My Pre-Orders endpoint and protects unreleased downloads.
 */
class Pre_Order_Account {

	private static $instance = null;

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

		add_action( 'init', array( $this, 'register_endpoint' ), 20 );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_account_menu_item' ) );
		add_action( 'woocommerce_account_my-pre-orders_endpoint', array( $this, 'render_endpoint' ) );
		add_action( 'woocommerce_order_item_meta_start', array( $this, 'print_order_item_release_date' ), 10, 3 );
		add_action( 'woocommerce_my_account_my_orders_column_order-status', array( $this, 'print_order_pre_order_status' ) );
		add_filter( 'the_title', array( $this, 'filter_endpoint_title' ) );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( $this, 'add_legacy_order_meta_query' ), 10, 2 );
		add_filter( 'woocommerce_get_item_downloads', array( $this, 'hide_unreleased_order_downloads' ), 10, 2 );
		add_filter( 'woocommerce_customer_get_downloadable_products', array( $this, 'hide_unreleased_downloads' ) );
		add_filter( 'woocommerce_download_product_filepath', array( $this, 'block_unreleased_download' ), 10, 4 );
	}

	/**
	 * Register the My Pre-Orders endpoint and refresh rewrite rules once.
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( 'my-pre-orders', EP_ROOT | EP_PAGES );

		if ( '1' !== get_option( 'souq_pre_order_rewrite_version' ) ) {
			update_option( 'souq_pre_order_rewrite_version', '1' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Get a customer's active orders containing pre-order items.
	 *
	 * @param int $customer_id Customer ID.
	 * @return WC_Order[]
	 */
	private function get_customer_orders( $customer_id, $limit = -1 ) {
		$statuses = array_keys( wc_get_order_statuses() );
		$statuses = array_values( array_diff( $statuses, array( 'wc-refunded', 'wc-failed' ) ) );

		$args = array(
			'status'      => $statuses,
			'customer_id' => absint( $customer_id ),
			'return'      => 1 === (int) $limit ? 'ids' : 'objects',
			'limit'       => (int) $limit,
			'orderby'     => 'date',
			'order'       => 'DESC',
		);

		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$args['meta_query'] = array(
				array(
					'key'   => '_souq_order_has_pre_order',
					'value' => 'yes',
				),
			);
		} else {
			$args['order_has_preorder'] = 'yes';
		}

		return wc_get_orders( $args );
	}

	/**
	 * Map the legacy order query variable to post meta for the CPT order store.
	 *
	 * @param array $query      WP_Query arguments.
	 * @param array $query_vars WooCommerce order query variables.
	 * @return array
	 */
	public function add_legacy_order_meta_query( $query, $query_vars ) {
		if ( ! empty( $query_vars['order_has_preorder'] ) ) {
			$query['meta_query'][] = array(
				'key'   => '_souq_order_has_pre_order',
				'value' => sanitize_text_field( $query_vars['order_has_preorder'] ),
			);
		}
		return $query;
	}

	/**
	 * Add the account endpoint only when the customer has matching orders.
	 *
	 * @param array $items Account menu items.
	 * @return array
	 */
	public function add_account_menu_item( $items ) {
		// Existence check only: one matching order is enough to show the menu
		// item, so don't load every order on every My Account page view.
		if ( ! is_user_logged_in() || empty( $this->get_customer_orders( get_current_user_id(), 1 ) ) ) {
			return $items;
		}

		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items['my-pre-orders'] = __( 'My pre-orders', 'souq' );
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	/**
	 * Render the customer's pre-order items.
	 */
	public function render_endpoint() {
		$orders = $this->get_customer_orders( get_current_user_id() );
		if ( empty( $orders ) ) {
			echo '<p>' . esc_html__( 'No pre-orders found.', 'souq' ) . '</p>';
			return;
		}

		$columns = array(
			'image' => __( 'Image', 'souq' ),
			'title' => __( 'Product', 'souq' ),
			'order' => __( 'Order', 'souq' ),
			'price' => __( 'Price', 'souq' ),
			'date'  => __( 'Availability date', 'souq' ),
		);
		?>
		<table class="shop_table shop_table_responsive my_account_orders my_account_my_pre_orders">
			<thead>
				<tr>
					<?php foreach ( $columns as $column_id => $column_label ) : ?>
						<th id="souq-pre-order-column-<?php echo esc_attr( $column_id ); ?>" class="my_pre_orders-<?php echo esc_attr( $column_id ); ?>"><?php echo esc_html( $column_label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $orders as $order ) : ?>
					<?php foreach ( $order->get_items( 'line_item' ) as $item ) : ?>
						<?php
						if ( 'yes' !== $item->get_meta( '_souq_pre_order_item' ) ) {
							continue;
						}
						$product = $item->get_product();
						if ( ! $product instanceof \WC_Product ) {
							continue;
						}
						$product_url = $product->is_visible() ? $product->get_permalink() : '';
						$timestamp   = (int) $item->get_meta( '_souq_pre_order_item_release_date' );
						?>
						<tr>
							<td data-title="<?php esc_attr_e( 'Image', 'souq' ); ?>"><?php echo wp_kses_post( $product->get_image( array( 120, 120 ) ) ); ?></td>
							<td data-title="<?php esc_attr_e( 'Product', 'souq' ); ?>">
								<?php if ( $product_url ) : ?>
									<a href="<?php echo esc_url( $product_url ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $product->get_name() ); ?>
								<?php endif; ?>
								<?php wc_display_item_meta( $item ); ?>
								<?php wc_display_item_downloads( $item ); ?>
							</td>
							<td data-title="<?php esc_attr_e( 'Order', 'souq' ); ?>">
								<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php echo esc_html( '#' . $order->get_order_number() ); ?></a>
							</td>
							<td data-title="<?php esc_attr_e( 'Price', 'souq' ); ?>"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></td>
							<td data-title="<?php esc_attr_e( 'Availability date', 'souq' ); ?>">
								<?php if ( $timestamp ) : ?>
									<div class="preorder-my-account" data-time="<?php echo esc_attr( $timestamp ); ?>">
										<span class="preorder-date"><?php echo esc_html( wp_date( get_option( 'date_format' ), $timestamp ) ); ?></span>
										<span>&nbsp;&mdash;&nbsp;</span>
										<span class="preorder-time"><?php echo esc_html( wp_date( get_option( 'time_format' ), $timestamp ) ); ?></span>
									</div>
								<?php else : ?>
									<?php esc_html_e( 'N/A', 'souq' ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Show pre-order status on the standard My Orders table.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function print_order_pre_order_status( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		echo wp_kses_post( wc_get_order_status_name( $order->get_status() ) );
		if ( 'yes' === $order->get_meta( '_souq_order_has_pre_order' ) ) {
			echo '<br><mark class="souq-pre-order-order-status">' . esc_html__( 'Includes pre-order item(s)', 'souq' ) . '</mark>';
		}
	}

	/**
	 * Add release information to the single order view.
	 *
	 * @param int              $item_id Order item ID.
	 * @param WC_Order_Item    $item    Order item.
	 * @param WC_Order         $order   Order object.
	 */
	public function print_order_item_release_date( $item_id, $item, $order ) {
		if ( ! $item instanceof \WC_Order_Item_Product || 'yes' !== $item->get_meta( '_souq_pre_order_item' ) ) {
			return;
		}

		$timestamp = (int) $item->get_meta( '_souq_pre_order_item_release_date' );
		echo '<div class="souq-pre-order-order-item">';
		echo '<strong>' . esc_html__( 'Pre-order', 'souq' ) . '</strong><br>';
		echo '<span>' . esc_html__( 'Availability date:', 'souq' ) . ' ';
		echo $timestamp
			? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) )
			: esc_html__( 'N/A', 'souq' );
		echo '</span></div>';
	}

	/**
	 * Set the page title for the endpoint.
	 *
	 * @param string $title Current title.
	 * @return string
	 */
	public function filter_endpoint_title( $title ) {
		global $wp_query;

		if ( ! is_admin() && is_main_query() && in_the_loop() && is_account_page() && isset( $wp_query->query_vars['my-pre-orders'] ) ) {
			remove_filter( 'the_title', array( $this, 'filter_endpoint_title' ) );
			return esc_html__( 'My pre-orders', 'souq' );
		}

		return $title;
	}

	/**
	 * Hide order downloads until a pre-ordered downloadable product is released.
	 *
	 * @param array              $downloads Download list.
	 * @param WC_Order_Item_Product $item   Order item.
	 * @return array
	 */
	public function hide_unreleased_order_downloads( $downloads, $item ) {
		if ( $item instanceof \WC_Order_Item_Product && $this->is_unreleased( $item ) ) {
			return array();
		}
		return $downloads;
	}

	/**
	 * Hide unreleased pre-order items from the customer's downloads page.
	 *
	 * @param array $downloads Downloadable products.
	 * @return array
	 */
	public function hide_unreleased_downloads( $downloads ) {
		foreach ( $downloads as $key => $download ) {
			if ( empty( $download['order_id'] ) || empty( $download['product_id'] ) ) {
				continue;
			}

			$order = wc_get_order( $download['order_id'] );
			if ( ! $order instanceof \WC_Order || 'yes' !== $order->get_meta( '_souq_order_has_pre_order' ) ) {
				continue;
			}

			foreach ( $order->get_items( 'line_item' ) as $item ) {
				$product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				if ( (int) $product_id === (int) $download['product_id'] && $this->is_unreleased( $item ) ) {
					unset( $downloads[ $key ] );
					break;
				}
			}
		}

		return $downloads;
	}

	/**
	 * Check whether a line item's release date is still in the future.
	 *
	 * @param WC_Order_Item_Product $item Order item.
	 * @return bool
	 */
	private function is_unreleased( $item ) {
		if ( 'yes' !== $item->get_meta( '_souq_pre_order_item' ) ) {
			return false;
		}

		$timestamp = (int) $item->get_meta( '_souq_pre_order_item_release_date' );
		if ( $timestamp ) {
			return $timestamp > time();
		}

		// No release date: the item stays unreleased until the merchant ends
		// pre-order mode on the product.
		return $item instanceof \WC_Order_Item_Product && Pre_Order::is_pre_order( $item->get_product() );
	}

	/**
	 * Refuse the actual file request for an unreleased pre-order.
	 *
	 * Hiding the links (above) is only cosmetic: WooCommerce still grants
	 * download permissions on payment, and a link that was emailed or guessed
	 * would otherwise keep working. This runs inside WooCommerce's download
	 * handler, after it has validated the link, right before the file is sent.
	 *
	 * @param string                $file_path     File path.
	 * @param string                $email_address Customer email.
	 * @param \WC_Order|false       $order         Order, if any.
	 * @param \WC_Product           $product       Downloaded product.
	 * @return string
	 */
	public function block_unreleased_download( $file_path, $email_address, $order, $product ) {
		unset( $email_address );

		if ( ! $order instanceof \WC_Order || ! $product instanceof \WC_Product
			|| 'yes' !== $order->get_meta( '_souq_order_has_pre_order' ) ) {
			return $file_path;
		}

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$item_product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			if ( (int) $item_product_id === (int) $product->get_id() && $this->is_unreleased( $item ) ) {
				wp_die(
					esc_html__( 'This download is not available yet. It will unlock when the pre-order is released.', 'souq' ),
					esc_html__( 'Download unavailable', 'souq' ),
					array( 'response' => 403, 'back_link' => true )
				);
			}
		}

		return $file_path;
	}
}
