<?php
/**
 * Editable order pages.
 *
 * Everything a shopper can see after pressing "Place order" is an ordinary
 * WordPress page, edited in the block editor like the homepage. Souq > Order
 * Pages says which page is used for which outcome.
 *
 * Two kinds of page:
 *  * Order pages (confirmed, thank you, payment failed, not found) are drawn
 *    in place of WooCommerce's order-received template. The address stays
 *    /checkout/order-received/…, so WooCommerce's own access checks, payment
 *    gateways and tracking plugins keep working exactly as before.
 *  * Standalone pages (order error, order cancelled) are opened at their own
 *    address, because there is no order-received screen in those cases.
 *
 * An outcome with no page assigned keeps the theme's built-in design.
 *
 * Page text may contain placeholders such as {first_name}; live order data
 * comes from the souq/order-* blocks, also available as shortcodes for the
 * classic editor and page builders. Both only ever show the order WooCommerce
 * has already cleared the visitor to see, never one named in the page.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Order_Pages {

	private static $instance = null;

	const OPTION_KEY    = 'souq_order_pages';
	const PAGE_SLUG     = 'souq-order-pages';
	const SAVE_ACTION   = 'souq_save_order_pages';
	const CREATE_ACTION = 'souq_create_order_pages';
	const SESSION_KEY   = 'souq_order_error';

	/** Class on the hidden marker that tells checkout.js an order failed. */
	const ERROR_MARKER = 'souq-order-error';

	/** Seconds an order error stays available to the error page. */
	const ERROR_TTL = 1800;

	/** @var \WC_Order|null Order the current page is about. */
	private $order = null;

	/** Show sample data: the editor, or a merchant previewing the page. */
	private $preview = false;

	/** Whether the gateway / thank-you hooks have run for this order. */
	private $hooks_fired = false;

	/** Set once checkout passes validation and starts creating the order. */
	private $placing_order = false;

	/** Set when an error is raised after that point. */
	private $placement_failed = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );

		// A filter rather than an edit to thankyou.php, so assigned pages also
		// work under a child theme that ships its own copy of that template.
		add_filter( 'wc_get_template', array( $this, 'use_order_page_template' ), 20, 3 );

		add_action( 'template_redirect', array( $this, 'prepare_direct_view' ) );
		add_filter( 'the_content', array( $this, 'wrap_direct_view' ), 99 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'exclude_from_sitemap' ), 10, 2 );
		add_filter( 'wp_list_pages_excludes', array( $this, 'exclude_from_page_lists' ) );

		// Failed order placement.
		add_action( 'woocommerce_checkout_process', array( $this, 'forget_error' ) );
		add_filter( 'woocommerce_create_order', array( $this, 'start_placing_order' ), 1 );
		add_filter( 'woocommerce_add_error', array( $this, 'capture_placement_error' ), 99 );
		add_action( 'template_redirect', array( $this, 'redirect_failed_placement' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_script' ) );

		add_action( 'woocommerce_cancelled_order', array( $this, 'redirect_cancelled_order' ), 999 );

		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::CREATE_ACTION, array( $this, 'handle_create' ) );
		add_filter( 'display_post_states', array( $this, 'post_states' ), 10, 2 );
	}

	/* ---------------------------------------------------------------------
	   Page types and settings
	   --------------------------------------------------------------------- */

	/**
	 * Every outcome that can have its own page.
	 *
	 * needs_order: the page is about one order, so it has nothing to show a
	 * shopper who opens its address directly.
	 *
	 * @return array<string, array{title:string, slug:string, when:string, needs_order:bool}>
	 */
	public static function types() {
		return array(
			'confirmed' => array(
				'title'       => __( 'Order Confirmed', 'souq' ),
				'slug'        => 'order-confirmed',
				'when'        => __( 'The order is accepted: it is paid, or uses cash on delivery (Processing or Completed).', 'souq' ),
				'needs_order' => true,
			),
			'received'  => array(
				'title'       => __( 'Thank You', 'souq' ),
				'slug'        => 'thank-you',
				'when'        => __( 'The order is placed but payment has not arrived yet, for example a bank transfer (On hold or Pending payment).', 'souq' ),
				'needs_order' => true,
			),
			'failed'    => array(
				'title'       => __( 'Payment Failed', 'souq' ),
				'slug'        => 'payment-failed',
				'when'        => __( 'The order exists but its payment was declined (Failed).', 'souq' ),
				'needs_order' => true,
			),
			'error'     => array(
				'title'       => __( 'Order Error', 'souq' ),
				'slug'        => 'order-error',
				'when'        => __( 'The checkout form was filled in correctly, but the order or its payment could not be processed.', 'souq' ),
				'needs_order' => false,
			),
			'cancelled' => array(
				'title'       => __( 'Order Cancelled', 'souq' ),
				'slug'        => 'order-cancelled',
				'when'        => __( 'The shopper cancelled on the payment provider’s page and came back.', 'souq' ),
				'needs_order' => false,
			),
			'not_found' => array(
				'title'       => __( 'Order Not Found', 'souq' ),
				'slug'        => 'order-not-found',
				'when'        => __( 'An order link is incomplete, wrong or no longer valid.', 'souq' ),
				'needs_order' => true,
			),
		);
	}

	/**
	 * @return array{pages: array<string, int>, redirect_errors: bool}
	 */
	private static function settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'pages'           => isset( $saved['pages'] ) && is_array( $saved['pages'] ) ? array_map( 'absint', $saved['pages'] ) : array(),
			'redirect_errors' => ! isset( $saved['redirect_errors'] ) || (bool) $saved['redirect_errors'],
		);
	}

	/**
	 * Published page assigned to an outcome, or 0 for the built-in design.
	 */
	public static function page_id( $type ) {
		$pages = self::settings()['pages'];
		$id    = isset( $pages[ $type ] ) ? $pages[ $type ] : 0;

		if ( $id ) {
			// WPML and Polylang: use the shopper's language where translated.
			$id = (int) apply_filters( 'wpml_object_id', $id, 'page', true );
		}

		return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Outcome the page being viewed at its own address is assigned to.
	 *
	 * @return string Type key, or '' when this is not an order page.
	 */
	public static function current_type() {
		if ( ! is_page() ) {
			return '';
		}
		$current = (int) get_queried_object_id();
		foreach ( self::settings()['pages'] as $type => $id ) {
			if ( $id && ( $id === $current || self::page_id( $type ) === $current ) ) {
				return (string) $type;
			}
		}
		return '';
	}

	/**
	 * Outcome an order belongs to on the order-received screen.
	 *
	 * @param \WC_Order|false $order Order, or false when the link is invalid.
	 */
	private static function type_for_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			$type = 'not_found';
		} elseif ( $order->has_status( 'failed' ) ) {
			$type = 'failed';
		} elseif ( $order->has_status( 'cancelled' ) ) {
			$type = 'cancelled';
		} elseif ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$type = 'received';
		} else {
			$type = 'confirmed';
		}

		/**
		 * Filters which order page is shown, e.g. to map a custom order status.
		 *
		 * @param string          $type  Key from Order_Pages::types().
		 * @param \WC_Order|false $order Order being shown.
		 */
		return (string) apply_filters( 'souq_order_page_type', $type, $order );
	}

	/* ---------------------------------------------------------------------
	   Order-received screen
	   --------------------------------------------------------------------- */

	public function use_order_page_template( $template, $template_name, $args ) {
		if ( 'checkout/thankyou.php' !== $template_name ) {
			return $template;
		}
		$order = isset( $args['order'] ) ? $args['order'] : false;

		return self::page_id( self::type_for_order( $order ) )
			? SOUQ_DIR . '/woocommerce/checkout/order-page.php'
			: $template;
	}

	/**
	 * Prints the assigned page for an order. Called by order-page.php.
	 *
	 * @param \WC_Order|false $order Order WooCommerce verified for this visitor.
	 */
	public function render_order( $order ) {
		$order   = $order instanceof \WC_Order ? $order : null;
		$page_id = self::page_id( self::type_for_order( $order ? $order : false ) );

		$this->order       = $order;
		$this->preview     = false;
		$this->hooks_fired = false;

		if ( $order ) {
			$this->forget_error();
			do_action( 'woocommerce_before_thankyou', $order->get_id() );
		}

		echo $this->replace_placeholders( $this->page_content( $page_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page content, filtered by WordPress on save.

		// Gateways print their instructions, and analytics their purchase
		// event, on these hooks. They must run even if the merchant removed
		// the Order Details block; only WooCommerce's own table is left out.
		if ( $order && ! $this->hooks_fired ) {
			$priority = has_action( 'woocommerce_thankyou', 'woocommerce_order_details_table' );
			if ( false !== $priority ) {
				remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', $priority );
			}
			$this->fire_order_hooks();
			if ( false !== $priority ) {
				add_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', $priority );
			}
		}

		$this->order = null;
	}

	private function fire_order_hooks() {
		$this->hooks_fired = true;
		do_action( 'woocommerce_thankyou_' . $this->order->get_payment_method(), $this->order->get_id() );
		do_action( 'woocommerce_thankyou', $this->order->get_id() );
	}

	/**
	 * Renders a page's content outside the loop.
	 *
	 * `the_content` is not applied: this runs inside the checkout page's own
	 * `the_content`, and plugins that append to it would print twice.
	 */
	private function page_content( $page_id ) {
		if ( 'builder' === get_post_meta( $page_id, '_elementor_edit_mode', true ) && class_exists( '\Elementor\Plugin' ) ) {
			return (string) \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $page_id, true );
		}

		$content = (string) get_post_field( 'post_content', $page_id );

		if ( has_blocks( $content ) ) {
			$content = wptexturize( do_blocks( $content ) );
		} else {
			$content = shortcode_unautop( wpautop( wptexturize( $content ) ) );
		}

		return wp_filter_content_tags( do_shortcode( $content ) );
	}

	/* ---------------------------------------------------------------------
	   Pages opened at their own address
	   --------------------------------------------------------------------- */

	public function prepare_direct_view() {
		$type = self::current_type();
		if ( '' === $type || ! function_exists( 'WC' ) ) {
			return;
		}

		$types         = self::types();
		$this->preview = current_user_can( 'edit_page', get_queried_object_id() );

		// The error page is built from the visitor's session.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();

		if ( empty( $types[ $type ]['needs_order'] ) ) {
			// A real error wins over sample data, so a merchant testing
			// checkout sees what a shopper would.
			$error = $this->session_error();
			if ( $error ) {
				$this->preview = false;
				$order         = $error['order_id'] ? wc_get_order( $error['order_id'] ) : false;
				$this->order   = $order instanceof \WC_Order ? $order : null;
			}
			return;
		}

		if ( ! $this->preview ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}
	}

	public function wrap_direct_view( $content ) {
		if ( ! in_the_loop() || ! is_main_query() || '' === self::current_type() ) {
			return $content;
		}
		return '<div class="souq-order souq-order--page">' . $this->replace_placeholders( $content ) . '</div>';
	}

	public function robots( $robots ) {
		if ( '' !== self::current_type() ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	public function exclude_from_sitemap( $args, $post_type ) {
		if ( 'page' === $post_type ) {
			$exclude              = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = $this->exclude_from_page_lists( $exclude );
		}
		return $args;
	}

	public function exclude_from_page_lists( $ids ) {
		return array_merge( (array) $ids, array_values( array_filter( self::settings()['pages'] ) ) );
	}

	/* ---------------------------------------------------------------------
	   Order placement errors and cancellations
	   --------------------------------------------------------------------- */

	private static function redirects_errors() {
		return self::settings()['redirect_errors'] && self::page_id( 'error' );
	}

	/**
	 * WooCommerce only reaches order creation once every field is valid, so
	 * errors before this point (a missing phone number) stay on the form and
	 * errors after it are genuine placement failures.
	 */
	public function start_placing_order( $order_id ) {
		$this->placing_order = self::redirects_errors();
		return $order_id;
	}

	/**
	 * Remembers a placement error for the error page and marks the notice so
	 * order-errors.js can tell it apart from a field error.
	 */
	public function capture_placement_error( $message ) {
		if ( ! $this->placing_order || ! is_string( $message ) || '' === trim( $message ) || ! WC()->session ) {
			return $message;
		}

		$this->placement_failed = true;

		$error                = $this->session_error();
		$messages             = $error ? $error['messages'] : array();
		$messages[]           = $message;
		$awaiting             = absint( WC()->session->get( 'order_awaiting_payment' ) );
		$this->remember_error( array_values( array_unique( $messages ) ), $awaiting );

		return $message . '<span class="' . self::ERROR_MARKER . '" hidden></span>';
	}

	private function remember_error( $messages, $order_id ) {
		WC()->session->set(
			self::SESSION_KEY,
			array(
				'messages' => $messages,
				'order_id' => $order_id,
				'time'     => time(),
			)
		);
	}

	private function session_error() {
		$error = function_exists( 'WC' ) && WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;

		return is_array( $error ) && isset( $error['messages'], $error['order_id'], $error['time'] ) && time() - $error['time'] < self::ERROR_TTL
			? $error
			: null;
	}

	public function forget_error() {
		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( self::SESSION_KEY ) ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
	}

	/** Checkout submitted without JavaScript: redirect from PHP instead. */
	public function redirect_failed_placement() {
		if ( $this->placement_failed && ! wp_doing_ajax() ) {
			wc_clear_notices();
			wp_safe_redirect( get_permalink( self::page_id( 'error' ) ) );
			exit;
		}
	}

	public function enqueue_checkout_script() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! self::redirects_errors() ) {
			return;
		}
		$path = SOUQ_DIR . '/assets/js/order-errors.js';
		wp_enqueue_script(
			'souq-order-errors',
			SOUQ_URI . '/assets/js/order-errors.js',
			array( 'jquery' ),
			file_exists( $path ) ? (string) filemtime( $path ) : SOUQ_VERSION,
			true
		);
		wp_localize_script(
			'souq-order-errors',
			'souqOrderErrors',
			array(
				'url'    => get_permalink( self::page_id( 'error' ) ),
				'marker' => self::ERROR_MARKER,
			)
		);
	}

	/**
	 * Payment providers send a shopper who backs out to WooCommerce's cancel
	 * link. The same link is used by "Cancel" under My account, which names
	 * where to return to; that case is left alone.
	 */
	public function redirect_cancelled_order( $order_id ) {
		$page_id = self::page_id( 'cancelled' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce verified the cancel link.
		if ( ! $page_id || ! isset( $_GET['cancel_order'] ) || ! empty( $_GET['redirect'] ) || headers_sent() ) {
			return;
		}
		if ( WC()->session ) {
			$this->remember_error( array(), absint( $order_id ) );
		}
		wc_clear_notices();
		wp_safe_redirect( get_permalink( $page_id ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	   Placeholders, blocks and shortcodes
	   --------------------------------------------------------------------- */

	/** @return array<string, string> Placeholder => what it prints. */
	public static function placeholders() {
		return array(
			'{first_name}'     => __( 'Customer first name', 'souq' ),
			'{order_number}'   => __( 'Order number', 'souq' ),
			'{order_date}'     => __( 'Order date', 'souq' ),
			'{order_total}'    => __( 'Order total', 'souq' ),
			'{payment_method}' => __( 'Payment method', 'souq' ),
			'{email}'          => __( 'Customer email', 'souq' ),
			'{site_name}'      => __( 'Store name', 'souq' ),
		);
	}

	/** Plain-text values, unescaped. */
	private function placeholder_values() {
		$values = array_fill_keys( array_keys( self::placeholders() ), '' );

		if ( $this->order ) {
			$date   = $this->order->get_date_created();
			$values = array(
				'{first_name}'     => $this->order->get_billing_first_name() ? $this->order->get_billing_first_name() : $this->order->get_shipping_first_name(),
				'{order_number}'   => $this->order->get_order_number(),
				'{order_date}'     => $date ? wc_format_datetime( $date ) : '',
				'{order_total}'    => self::plain( $this->order->get_formatted_order_total() ),
				'{payment_method}' => self::plain( $this->order->get_payment_method_title() ),
				'{email}'          => $this->order->get_billing_email(),
			);
		} elseif ( $this->preview ) {
			$values = array(
				'{first_name}'     => __( 'Sara', 'souq' ),
				'{order_number}'   => '1042',
				'{order_date}'     => wp_date( wc_date_format() ),
				'{order_total}'    => self::plain( wc_price( 120 ) ),
				'{payment_method}' => __( 'Cash on delivery', 'souq' ),
				'{email}'          => 'customer@example.com',
			);
		}

		$values['{site_name}'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		return $values;
	}

	private static function plain( $html ) {
		return html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
	}

	private function replace_placeholders( $html ) {
		$values = $this->placeholder_values();

		// "Thank you, {first_name}" must not end in a stray comma when the
		// store does not collect names.
		if ( '' === (string) $values['{first_name}'] ) {
			$html = preg_replace( '/,?\s*\{first_name\}/u', '', $html );
		}

		return strtr( $html, array_map( 'esc_html', $values ) );
	}

	/** Actions the Order Button block can perform. */
	private static function button_actions() {
		return array(
			'shop'     => __( 'Continue shopping', 'souq' ),
			'checkout' => __( 'Return to checkout', 'souq' ),
			'cart'     => __( 'View cart', 'souq' ),
			'pay'      => __( 'Try payment again', 'souq' ),
			'account'  => __( 'My account', 'souq' ),
		);
	}

	public function register_blocks() {
		$blocks = array(
			'summary' => array(
				'title'       => __( 'Order Summary', 'souq' ),
				'description' => __( 'Order number, date, total and payment method.', 'souq' ),
				'icon'        => 'list-view',
			),
			'details' => array(
				'title'       => __( 'Order Details', 'souq' ),
				'description' => __( 'Items, addresses and any instructions from the payment method.', 'souq' ),
				'icon'        => 'clipboard',
			),
			'message' => array(
				'title'       => __( 'Order Error Message', 'souq' ),
				'description' => __( 'The reason the order could not be placed. Hidden when there is none.', 'souq' ),
				'icon'        => 'warning',
			),
			'button'  => array(
				'title'       => __( 'Order Button', 'souq' ),
				'description' => __( 'A button that leads to the shop, checkout, cart, account or a new payment attempt.', 'souq' ),
				'icon'        => 'button',
				'attributes'  => array(
					'action' => array(
						'type'    => 'string',
						'default' => 'shop',
					),
					'label'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'look'   => array(
						'type'    => 'string',
						'default' => 'primary',
					),
				),
			),
		);

		foreach ( $blocks as $name => $block ) {
			$render = array( $this, 'render_' . $name );

			register_block_type(
				'souq/order-' . $name,
				array_merge(
					array(
						'api_version'     => 3,
						'category'        => 'woocommerce',
						'supports'        => array( 'html' => false ),
						'render_callback' => $render,
					),
					$block
				)
			);
			add_shortcode( 'souq_order_' . $name, $render );
		}
	}

	/**
	 * Sample data is for people who can edit pages: in the block editor's
	 * server-side preview, or on a page opened directly.
	 */
	private function is_preview() {
		return ! $this->order && ( $this->preview || ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_pages' ) ) );
	}

	public function render_summary() {
		$preview = $this->is_preview();
		if ( ! $this->order && ! $preview ) {
			return '';
		}

		$was_preview   = $this->preview;
		$this->preview = $preview;
		$values        = $this->placeholder_values();
		$this->preview = $was_preview;

		$facts = array(
			'order'  => array( __( 'Order number', 'souq' ), $values['{order_number}'] ),
			'date'   => array( __( 'Date', 'souq' ), $values['{order_date}'] ),
			'email'  => array( __( 'Email', 'souq' ), $values['{email}'] ),
			'total'  => array( __( 'Total', 'souq' ), $values['{order_total}'] ),
			'method' => array( __( 'Payment', 'souq' ), $values['{payment_method}'] ),
		);

		// As in WooCommerce: only the signed-in owner sees the email address.
		if ( $this->order && ( ! is_user_logged_in() || $this->order->get_user_id() !== get_current_user_id() ) ) {
			unset( $facts['email'] );
		}

		$html = '';
		foreach ( $facts as $key => $fact ) {
			if ( '' === (string) $fact[1] ) {
				continue;
			}
			$html .= sprintf(
				'<li class="woocommerce-order-overview__%1$s %1$s"><span class="souq-order__fact-label">%2$s</span><strong>%3$s</strong></li>',
				esc_attr( $key ),
				esc_html( $fact[0] ),
				esc_html( $fact[1] )
			);
		}

		return '<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details souq-order__facts">' . $html . '</ul>';
	}

	public function render_details() {
		if ( $this->order ) {
			// Only once per order, or purchase tracking would count twice; and
			// never on the standalone pages, where nothing was purchased.
			if ( $this->hooks_fired || '' !== self::current_type() ) {
				return '';
			}
			ob_start();
			$this->fire_order_hooks();
			return '<div class="souq-order__details">' . ob_get_clean() . '</div>';
		}

		if ( ! $this->is_preview() ) {
			return '';
		}

		$price = wc_price( 120 );

		return '<div class="souq-order__details"><h2 class="woocommerce-order-details__title">' . esc_html__( 'Order details', 'souq' ) . '</h2>'
			. '<table class="woocommerce-table shop_table order_details"><tbody>'
			. '<tr><td>' . esc_html__( 'Sample product × 1', 'souq' ) . '</td><td>' . $price . '</td></tr>'
			. '<tr><th scope="row">' . esc_html__( 'Total', 'souq' ) . '</th><td>' . $price . '</td></tr>'
			. '</tbody></table>'
			. '<p class="souq-order__preview-note">' . esc_html__( 'Sample data. Shoppers see their own items, addresses and payment instructions here.', 'souq' ) . '</p></div>';
	}

	public function render_message() {
		$error    = $this->session_error();
		$messages = $error ? $error['messages'] : array();

		if ( ! $messages && $this->is_preview() ) {
			$messages = array( __( 'Sample message: the reason given by the store or payment provider appears here.', 'souq' ) );
		}
		if ( ! $messages ) {
			return '';
		}

		return '<div class="souq-order__message" role="alert"><p>' . implode( '</p><p>', array_map( 'wp_kses_post', $messages ) ) . '</p></div>';
	}

	public function render_button( $attrs ) {
		$actions = self::button_actions();
		$attrs   = wp_parse_args(
			is_array( $attrs ) ? $attrs : array(),
			array(
				'action' => 'shop',
				'label'  => '',
				'look'   => 'primary',
			)
		);
		$action  = isset( $actions[ $attrs['action'] ] ) ? $attrs['action'] : 'shop';
		$url     = '';

		switch ( $action ) {
			case 'pay':
				$url = $this->order && $this->order->needs_payment() ? $this->order->get_checkout_payment_url() : '';
				break;
			case 'account':
				$url = is_user_logged_in() ? wc_get_page_permalink( 'myaccount' ) : '';
				break;
			case 'checkout':
				$url = wc_get_checkout_url();
				break;
			case 'cart':
				$url = wc_get_cart_url();
				break;
			default:
				$url = wc_get_page_permalink( 'shop' );
		}

		if ( ! $url ) {
			if ( ! $this->is_preview() ) {
				return '';
			}
			$url = '#';
		}

		return sprintf(
			'<a class="souq-btn souq-btn--%1$s" href="%2$s">%3$s</a>',
			'outline' === $attrs['look'] ? 'outline' : 'primary',
			esc_url( $url ),
			esc_html( '' !== trim( (string) $attrs['label'] ) ? $attrs['label'] : $actions[ $action ] )
		);
	}

	public function enqueue_editor_assets() {
		$path = SOUQ_DIR . '/assets/js/blocks/order-blocks.js';
		wp_enqueue_script(
			'souq-order-blocks',
			SOUQ_URI . '/assets/js/blocks/order-blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			file_exists( $path ) ? (string) filemtime( $path ) : SOUQ_VERSION,
			true
		);

		$actions = array();
		foreach ( self::button_actions() as $value => $label ) {
			$actions[] = array(
				'value' => $value,
				'label' => $label,
			);
		}
		wp_localize_script( 'souq-order-blocks', 'souqOrderBlocks', array( 'actions' => $actions ) );
	}

	/* ---------------------------------------------------------------------
	   Default page content
	   --------------------------------------------------------------------- */

	/**
	 * Creates a page for every outcome that has none. Existing assignments,
	 * including unpublished drafts, are never replaced.
	 *
	 * @return int Number of pages created.
	 */
	public function create_missing_pages() {
		$saved   = get_option( self::OPTION_KEY, array() );
		$saved   = is_array( $saved ) ? $saved : array();
		$pages   = self::settings()['pages'];
		$created = 0;

		foreach ( self::types() as $type => $config ) {
			$status = ! empty( $pages[ $type ] ) ? get_post_status( $pages[ $type ] ) : false;
			if ( $status && 'trash' !== $status ) {
				continue;
			}

			$page_id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_title'     => $config['title'],
					'post_name'      => $config['slug'],
					'post_status'    => 'publish',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'post_content'   => wp_slash( $this->default_content( $type ) ),
				)
			);

			if ( $page_id && ! is_wp_error( $page_id ) ) {
				$pages[ $type ] = $page_id;
				++$created;
			}
		}

		$saved['pages'] = $pages;
		update_option( self::OPTION_KEY, $saved );

		return $created;
	}

	private function default_content( $type ) {
		$summary = '<!-- wp:souq/order-summary /-->';
		$details = '<!-- wp:souq/order-details /-->';
		$message = '<!-- wp:souq/order-message /-->';

		switch ( $type ) {
			case 'confirmed':
				$parts = array(
					$this->intro( __( 'Order confirmed', 'souq' ), __( 'Thank you, {first_name}', 'souq' ), __( 'Your order is confirmed and we are getting it ready.', 'souq' ) ),
					$summary,
					$this->steps(
						array(
							array( __( 'Confirmation', 'souq' ), __( 'Keep your order number handy in case you need to contact us.', 'souq' ) ),
							array( __( 'Packing', 'souq' ), __( 'Your pieces are checked and pressed before they are packed.', 'souq' ) ),
							array( __( 'On its way', 'souq' ), __( 'We will be in touch as soon as your parcel leaves us.', 'souq' ) ),
						)
					),
					$details,
					$this->buttons( array( array( 'shop', 'outline' ) ) ),
				);
				break;

			case 'received':
				$parts = array(
					$this->intro( __( 'Order received', 'souq' ), __( 'Thank you, {first_name}', 'souq' ), __( 'We have your order. We will start on it as soon as your payment arrives.', 'souq' ) ),
					$summary,
					$this->steps(
						array(
							array( __( 'Payment', 'souq' ), __( 'Complete your payment if you have not already. Any instructions are shown below.', 'souq' ) ),
							array( __( 'Confirmation', 'souq' ), __( 'We confirm your order once the payment reaches us.', 'souq' ) ),
							array( __( 'On its way', 'souq' ), __( 'We will be in touch as soon as your parcel leaves us.', 'souq' ) ),
						)
					),
					$details,
					$this->buttons( array( array( 'shop', 'outline' ) ) ),
				);
				break;

			case 'failed':
				$parts = array(
					$this->intro( __( 'Payment unsuccessful', 'souq' ), __( 'That payment didn’t go through', 'souq' ), __( 'Your order is saved, but the payment was not completed. You can try paying again below.', 'souq' ) ),
					$this->buttons( array( array( 'pay', 'primary' ), array( 'account', 'outline' ) ) ),
					$summary,
					$details,
				);
				break;

			case 'error':
				$parts = array(
					$this->intro( __( 'Order not placed', 'souq' ), __( 'We couldn’t place your order', 'souq' ), __( 'Something went wrong while we were processing your order. Your cart is saved, so you can go back and try again.', 'souq' ) ),
					$message,
					$this->buttons( array( array( 'checkout', 'primary' ), array( 'cart', 'outline' ) ) ),
				);
				break;

			case 'cancelled':
				$parts = array(
					$this->intro( __( 'Order cancelled', 'souq' ), __( 'Your order was cancelled', 'souq' ), __( 'This order will not be sent. If you changed your mind, you are welcome to order again.', 'souq' ) ),
					$this->buttons( array( array( 'shop', 'primary' ), array( 'cart', 'outline' ) ) ),
				);
				break;

			default:
				$parts = array(
					$this->intro( __( 'Order not found', 'souq' ), __( 'We can’t show this order', 'souq' ), __( 'The link may be incomplete or out of date. If you have just placed an order, check your email or contact us before ordering again.', 'souq' ) ),
					$this->buttons( array( array( 'shop', 'primary' ), array( 'account', 'outline' ) ) ),
				);
		}

		return implode( "\n\n", $parts );
	}

	private function intro( $eyebrow, $title, $lede ) {
		return '<!-- wp:paragraph {"className":"souq-eyebrow"} -->
<p class="souq-eyebrow">' . esc_html( $eyebrow ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"souq-order__title"} -->
<h1 class="wp-block-heading souq-order__title">' . esc_html( $title ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"souq-order__lede"} -->
<p class="souq-order__lede">' . esc_html( $lede ) . '</p>
<!-- /wp:paragraph -->';
	}

	private function steps( $steps ) {
		$columns = '';
		foreach ( $steps as $step ) {
			$columns .= '<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":3,"className":"souq-order__step-title"} -->
<h3 class="wp-block-heading souq-order__step-title">' . esc_html( $step[0] ) . '</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"souq-order__step-body"} -->
<p class="souq-order__step-body">' . esc_html( $step[1] ) . '</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->';
		}

		return '<!-- wp:heading {"className":"souq-order__section-title"} -->
<h2 class="wp-block-heading souq-order__section-title">' . esc_html__( 'What happens next', 'souq' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:columns {"className":"souq-order__next"} -->
<div class="wp-block-columns souq-order__next">' . $columns . '</div>
<!-- /wp:columns -->';
	}

	/** @param array<int, array{0:string, 1:string}> $buttons Action and look. */
	private function buttons( $buttons ) {
		$labels = self::button_actions();
		$inner  = array();
		foreach ( $buttons as $button ) {
			$inner[] = '<!-- wp:souq/order-button ' . wp_json_encode(
				array(
					'action' => $button[0],
					'label'  => $labels[ $button[0] ],
					'look'   => $button[1],
				)
			) . ' /-->';
		}

		return '<!-- wp:group {"className":"souq-order__actions","layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group souq-order__actions">' . implode( "\n\n", $inner ) . '</div>
<!-- /wp:group -->';
	}

	/* ---------------------------------------------------------------------
	   Admin: Souq > Order Pages
	   --------------------------------------------------------------------- */

	private function check_request( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit the order pages.', 'souq' ), 403 );
		}
		check_admin_referer( $action );
	}

	private function return_to_panel( $args ) {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) );
		exit;
	}

	public function handle_save() {
		$this->check_request( self::SAVE_ACTION );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in check_request().
		$posted = isset( $_POST['souq_order_pages'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['souq_order_pages'] ) ) : array();
		$pages  = array();
		foreach ( array_keys( self::types() ) as $type ) {
			$id = isset( $posted[ $type ] ) ? $posted[ $type ] : 0;
			// One page per outcome, and never a page WooCommerce itself runs on.
			$reserved = array_map( 'wc_get_page_id', array( 'shop', 'cart', 'checkout', 'myaccount' ) );
			if ( $id && 'page' === get_post_type( $id ) && ! in_array( $id, $reserved, true ) && ! in_array( $id, $pages, true ) ) {
				$pages[ $type ] = $id;
			}
		}

		update_option(
			self::OPTION_KEY,
			array(
				'pages'           => $pages,
				'redirect_errors' => ! empty( $_POST['souq_redirect_errors'] ),
			)
		);
		// phpcs:enable

		$skipped = count( array_filter( $posted ) ) - count( $pages );
		$this->return_to_panel( $skipped > 0 ? array( 'souq-skipped' => $skipped ) : array( 'souq-saved' => 1 ) );
	}

	public function handle_create() {
		$this->check_request( self::CREATE_ACTION );
		$this->return_to_panel( array( 'souq-created' => $this->create_missing_pages() ) );
	}

	public function post_states( $states, $post ) {
		$type = array_search( (int) $post->ID, self::settings()['pages'], true );
		if ( false !== $type && isset( self::types()[ $type ] ) ) {
			/* translators: %s: order page name, e.g. "Payment Failed". */
			$states['souq_order_page'] = sprintf( __( 'Souq order page: %s', 'souq' ), self::types()[ $type ]['title'] );
		}
		return $states;
	}

	private function render_admin_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$class = 'notice-success';
		if ( isset( $_GET['souq-created'] ) ) {
			$count = absint( $_GET['souq-created'] );
			/* translators: %d: number of pages. */
			$text = $count ? sprintf( _n( '%d page created.', '%d pages created.', $count, 'souq' ), $count ) : __( 'Every order page already exists.', 'souq' );
		} elseif ( isset( $_GET['souq-skipped'] ) ) {
			$class = 'notice-warning';
			$text  = __( 'Saved, but some choices were skipped: each page can be used once, and the Shop, Cart, Checkout and My account pages cannot be used.', 'souq' );
		} elseif ( isset( $_GET['souq-saved'] ) ) {
			$text = __( 'Order pages saved.', 'souq' );
		} else {
			return;
		}
		// phpcs:enable
		printf( '<div class="notice %s is-dismissible"><p>%s</p></div>', esc_attr( $class ), esc_html( $text ) );
	}

	public function render_panel() {
		$settings = self::settings();
		$missing  = false;
		?>
		<div class="wrap souq-admin-order-pages">
			<h1><?php esc_html_e( 'Order Pages', 'souq' ); ?></h1>
			<?php $this->render_admin_notice(); ?>
			<p><?php esc_html_e( 'Choose what shoppers see after they place an order. Each page is edited like any other WordPress page. Where no page is chosen, Souq’s built-in design is used.', 'souq' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>

				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', 'souq' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Shown when', 'souq' ); ?></th>
							<th scope="col"><?php esc_html_e( 'WordPress page', 'souq' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'souq' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( self::types() as $type => $config ) : ?>
							<?php
							$id      = isset( $settings['pages'][ $type ] ) ? $settings['pages'][ $type ] : 0;
							$status  = $id ? get_post_status( $id ) : false;
							$exists  = $status && 'trash' !== $status;
							$missing = $missing || ! $exists;
							?>
							<tr>
								<th scope="row"><label for="souq-order-page-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $config['title'] ); ?></label></th>
								<td><?php echo esc_html( $config['when'] ); ?></td>
								<td>
									<?php
									wp_dropdown_pages(
										array(
											'name'              => 'souq_order_pages[' . esc_attr( $type ) . ']',
											'id'                => 'souq-order-page-' . esc_attr( $type ),
											'selected'          => (int) $id,
											'show_option_none'  => esc_html__( 'Built-in design', 'souq' ),
											'option_none_value' => '0',
											'post_status'       => array( 'publish', 'draft', 'private' ),
										)
									);
									if ( $exists && 'publish' !== $status ) {
										echo '<p class="description">' . esc_html__( 'Not published, so the built-in design is shown.', 'souq' ) . '</p>';
									}
									?>
								</td>
								<td>
									<?php if ( $exists ) : ?>
										<a class="button" href="<?php echo esc_url( get_edit_post_link( $id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit', 'souq' ); ?></a>
										<a class="button" href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php esc_html_e( 'Preview', 'souq' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p>
					<label>
						<input type="checkbox" name="souq_redirect_errors" value="1" <?php checked( $settings['redirect_errors'] ); ?>>
						<?php esc_html_e( 'Open the Order Error page when an order can’t be placed', 'souq' ); ?>
					</label>
				</p>
				<p class="description"><?php esc_html_e( 'When off, the error appears at the top of the checkout form instead. Mistakes in the form itself, such as a missing phone number, always stay on the form.', 'souq' ); ?></p>

				<?php submit_button( __( 'Save order pages', 'souq' ) ); ?>
			</form>

			<?php if ( $missing ) : ?>
				<h2><?php esc_html_e( 'Create missing pages', 'souq' ); ?></h2>
				<p><?php esc_html_e( 'Adds a ready-made, editable page for every row that has none. Pages you already chose are not changed.', 'souq' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE_ACTION ); ?>">
					<?php wp_nonce_field( self::CREATE_ACTION ); ?>
					<?php submit_button( __( 'Create missing pages', 'souq' ), 'secondary' ); ?>
				</form>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Order information in your text', 'souq' ); ?></h2>
			<p><?php esc_html_e( 'Type any of these into a page and shoppers see their own order’s value:', 'souq' ); ?></p>
			<ul>
				<?php foreach ( self::placeholders() as $tag => $label ) : ?>
					<li><code><?php echo esc_html( $tag ); ?></code> <?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'In the block editor, add the Order Summary, Order Details, Order Error Message and Order Button blocks. In the classic editor or a page builder, use these shortcodes:', 'souq' ); ?></p>
			<p><code>[souq_order_summary]</code> <code>[souq_order_details]</code> <code>[souq_order_message]</code> <code>[souq_order_button action="shop" label="Continue shopping"]</code></p>
			<p class="description"><?php esc_html_e( 'Button actions: shop, checkout, cart, pay, account. Add look="outline" for the lighter style.', 'souq' ); ?></p>
		</div>
		<?php
	}
}
