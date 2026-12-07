<?php
/**
 * WooCommerce email notifications for Souq pre-orders.
 *
 * @package Souq
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Never exit() here: that would end the whole request (a blank page) if this
// file is included before WooCommerce's mailer is loaded. Callers check that
// the classes exist afterwards.
if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Shared email behavior for pre-order notifications.
 */
abstract class Souq_Pre_Order_Email_Base extends WC_Email {

	/**
	 * Email body template.
	 *
	 * @var string
	 */
	public $email_body = '';

	/**
	 * Order, product and item being emailed.
	 *
	 * @var array
	 */
	protected $data = array();

	/**
	 * Prepare order and product placeholders.
	 *
	 * @param WC_Order   $order   Order object.
	 * @param WC_Product $product Product object.
	 * @param int        $item_id Order item ID.
	 * @param bool       $for_admin Whether the recipient is an administrator.
	 * @return bool
	 */
	protected function prepare( $order, $product, $item_id, $for_admin ) {
		if ( ! $order instanceof WC_Order || ! $product instanceof WC_Product || 'cancelled' === $order->get_status() ) {
			return false;
		}

		$item = $order->get_item( $item_id );
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return false;
		}

		$product_url = $for_admin
			? admin_url( 'post.php?post=' . $product->get_id() . '&action=edit' )
			: $product->get_permalink();
		$order_url = $for_admin ? $order->get_edit_order_url() : $order->get_view_order_url();
		$timestamp = (int) $item->get_meta( '_souq_pre_order_item_release_date' );
		$release   = $timestamp
			? wp_date( get_option( 'date_format' ), $timestamp )
			: __( 'at a future date', 'souq' );
		$datetime  = $timestamp
			? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp )
			: __( 'at a future date', 'souq' );
		$customer_name = $order->get_formatted_billing_full_name();
		$order_link = sprintf(
			'<a href="%1$s">#%2$s</a>',
			esc_url( $order_url ),
			esc_html( $order->get_order_number() )
		);
		$product_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $product_url ),
			esc_html( $product->get_name() )
		);

		$this->object = $order;
		$this->data   = array(
			'order'   => $order,
			'product' => $product,
			'item_id' => $item_id,
		);
		$this->placeholders['{customer_name}']    = $customer_name ? esc_html( $customer_name ) : esc_html__( 'Customer', 'souq' );
		$this->placeholders['{product_title}']    = esc_html( $product->get_name() );
		$this->placeholders['{product_link}']     = $product_link;
		$this->placeholders['{product_url}']      = esc_url( $product_url );
		$this->placeholders['{order_number}']     = esc_html( $order->get_order_number() );
		$this->placeholders['{order_link}']       = $order_link;
		$this->placeholders['{release_date}']     = $release;
		$this->placeholders['{release_datetime}'] = $datetime;
		$this->placeholders['{offset}']           = self::get_timezone_offset();
		$this->placeholders['{product_table}']    = self::get_product_table( $order, $product, $item );

		return true;
	}

	/**
	 * Send the configured email and persist the legacy sent marker.
	 *
	 * @param WC_Order          $order   Order object.
	 * @param WC_Product        $product Product object.
	 * @param WC_Order_Item_Product $item Order item.
	 * @return bool
	 */
	protected function send_pre_order_email( $order, $product, $item ) {
		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return false;
		}

		$sent = $this->send(
			$this->get_recipient(),
			$this->get_subject(),
			$this->get_content(),
			$this->get_headers(),
			$this->get_attachments()
		);

		if ( $sent ) {
			$item->update_meta_data( '_souq_pre_order_email_sent', 'yes' );
			$item->save();
		}

		return $sent;
	}

	/**
	 * Render the configured body within WooCommerce's standard email wrapper.
	 *
	 * @return string
	 */
	public function get_content_html() {
		$body = $this->format_string( $this->get_option( 'email_body', $this->email_body ) );
		ob_start();
		do_action( 'woocommerce_email_header', $this->get_heading(), $this );
		echo wpautop( wp_kses_post( $body ) );
		do_action( 'woocommerce_email_footer', $this );
		return ob_get_clean();
	}

	/**
	 * Shared editable settings for the transactional email.
	 *
	 * @param bool $include_recipient Whether to include a recipient field.
	 */
	protected function set_form_fields( $include_recipient = false ) {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'souq' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable this email notification', 'souq' ),
				'default' => 'yes',
			),
		);

		if ( $include_recipient ) {
			$this->form_fields['recipient'] = array(
				'title'       => __( 'Recipient(s)', 'souq' ),
				'type'        => 'text',
				'description' => sprintf(
					/* translators: %s: site administrator email address. */
					__( 'Comma-separated recipients. Defaults to %s.', 'souq' ),
					'<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>'
				),
				'default'     => '',
			);
		}

		$this->form_fields['subject'] = array(
			'title'       => __( 'Subject', 'souq' ),
			'type'        => 'text',
			'description' => __( 'Available placeholders include {customer_name}, {product_title}, {order_number}, {release_date}, and {site_title}.', 'souq' ),
			'default'     => $this->subject,
		);
		$this->form_fields['heading'] = array(
			'title'   => __( 'Email heading', 'souq' ),
			'type'    => 'text',
			'default' => $this->heading,
		);
		$this->form_fields['email_body'] = array(
			'title'       => __( 'Email body', 'souq' ),
			'type'        => 'textarea',
			'description' => __( 'Supports the placeholders listed above, plus {product_link}, {product_url}, {order_link}, {release_datetime}, {offset}, and {product_table}.', 'souq' ),
			'default'     => $this->email_body,
		);
	}

	/**
	 * Render a concise line-item table for the email.
	 *
	 * @param WC_Order             $order   Order object.
	 * @param WC_Product           $product Product object.
	 * @param WC_Order_Item_Product $item   Order item.
	 * @return string
	 */
	private static function get_product_table( $order, $product, $item ) {
		return sprintf(
			'<table cellspacing="0" cellpadding="6" style="width:100%%;border:1px solid #e5e5e5"><tbody><tr><td>%1$s × %2$d</td><td style="text-align:right">%3$s</td></tr></tbody></table>',
			esc_html( $product->get_name() ),
			absint( $item->get_quantity() ),
			wp_kses_post( wc_price( $item->get_total(), array( 'currency' => $order->get_currency() ) ) )
		);
	}

	/**
	 * Format the site's timezone offset for email placeholders.
	 *
	 * @return string
	 */
	private static function get_timezone_offset() {
		$offset = (float) get_option( 'gmt_offset' );
		$minutes = (int) round( abs( $offset ) * 60 );
		return sprintf( 'UTC%s%02d:%02d', $offset < 0 ? '-' : '+', (int) floor( $minutes / 60 ), $minutes % 60 );
	}
}

/**
 * Customer notification confirming a pre-order.
 */
class Souq_Pre_Order_Confirmed_Email extends Souq_Pre_Order_Email_Base {

	public function __construct() {
		$this->id             = 'souq_pre_order_confirmed_email';
		$this->customer_email = true;
		$this->title          = __( 'Souq Pre-Order: Pre-order confirmed', 'souq' );
		$this->description    = __( 'Notifies the customer that their pre-order was received.', 'souq' );
		$this->heading        = __( 'Your pre-order is confirmed', 'souq' );
		$this->subject        = __( 'Your pre-order placed on {site_title} is confirmed', 'souq' );
		$this->email_body     = __( "Hi {customer_name},\n\nYour pre-order has been received and is being processed:\n{order_link}\n{product_table}\n\nExpected availability: {release_date}\n\nRegards,\n{site_title}", 'souq' );
		add_action( 'souq_pre_order_confirmed_email', array( $this, 'trigger' ), 10, 3 );
		parent::__construct();
		$this->email_type = 'html';
	}

	/**
	 * Send the customer notification.
	 *
	 * @param WC_Order   $order   Order object.
	 * @param WC_Product $product Product object.
	 * @param int        $item_id Order item ID.
	 */
	public function trigger( $order, $product, $item_id ) {
		if ( ! $this->prepare( $order, $product, $item_id, false ) ) {
			return;
		}
		$this->recipient = $order->get_billing_email();
		$this->send_pre_order_email( $order, $product, $order->get_item( $item_id ) );
	}

	public function init_form_fields() {
		$this->set_form_fields();
	}
}

/**
 * Administrator notification when a pre-order is received.
 */
class Souq_Pre_Order_New_Email extends Souq_Pre_Order_Email_Base {

	public function __construct() {
		$this->id          = 'souq_pre_order_new_email';
		$this->title       = __( 'Souq Pre-Order: New pre-order', 'souq' );
		$this->description = __( 'Notifies the chosen recipients when a new pre-order is received.', 'souq' );
		$this->heading     = __( 'New pre-order', 'souq' );
		$this->subject     = __( 'New pre-order received', 'souq' );
		$this->email_body  = __( "A new pre-order was received from {customer_name}.\n{order_link}\n{product_table}\n\nExpected availability: {release_date}\n\n{site_title}", 'souq' );
		add_action( 'souq_pre_order_new_email', array( $this, 'trigger' ), 10, 3 );
		parent::__construct();
		$this->email_type = 'html';
		$this->recipient  = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Send the administrator notification.
	 *
	 * @param WC_Order   $order   Order object.
	 * @param WC_Product $product Product object.
	 * @param int        $item_id Order item ID.
	 */
	public function trigger( $order, $product, $item_id ) {
		if ( ! $this->prepare( $order, $product, $item_id, true ) ) {
			return;
		}
		$this->send_pre_order_email( $order, $product, $order->get_item( $item_id ) );
	}

	public function init_form_fields() {
		$this->set_form_fields( true );
	}
}
