<?php
/**
 * Product and variation controls for Souq pre-orders.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds product-edit controls for Souq pre-orders.
 */
class Pre_Order_Admin {

	private static $instance = null;

	/**
	 * Supported product-level price modes.
	 *
	 * @var array<string, string>
	 */
	private $price_modes = array();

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

		add_action( 'init', array( $this, 'load_price_modes' ) );
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_data' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_data' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_script' ) );
	}

	/**
	 * Load translated price-mode labels after WordPress has initialized translations.
	 */
	public function load_price_modes() {
		$this->price_modes = array(
			'default'             => __( 'Use the selling price', 'souq' ),
			'fixed'               => __( 'Set a fixed pre-order price', 'souq' ),
			'discount_percentage' => __( 'Discount a percentage of the selling price', 'souq' ),
			'discount_fixed'      => __( 'Discount a fixed amount', 'souq' ),
			'increase_percentage' => __( 'Increase the selling price by a percentage', 'souq' ),
			'increase_fixed'      => __( 'Increase the selling price by a fixed amount', 'souq' ),
		);
	}

	/**
	 * Add a Product Data tab for simple products.
	 *
	 * @param array $tabs Existing product data tabs.
	 * @return array
	 */
	public function add_product_data_tab( $tabs ) {
		$tabs['souq_pre_order'] = array(
			'label'    => __( 'Pre-Order', 'souq' ),
			'target'   => 'souq_pre_order_product_data',
			'class'    => array( 'show_if_simple' ),
			'priority' => 66,
		);
		return $tabs;
	}

	/**
	 * Render the simple-product settings panel.
	 */
	public function render_product_data_panel() {
		global $post;

		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		$product = wc_get_product( $post->ID );
		if ( ! $product instanceof \WC_Product || ! $product->is_type( 'simple' ) ) {
			return;
		}

		echo '<div id="souq_pre_order_product_data" class="panel woocommerce_options_panel hidden">';
		echo '<div class="options_group">';
		echo '<p class="form-field"><strong>' . esc_html__( 'Pre-order options', 'souq' ) . '</strong></p>';
		$this->render_product_fields( $product );
		echo '</div></div>';
	}

	/**
	 * Render controls for an individual variation.
	 *
	 * @param int     $loop           Variation loop index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post object.
	 */
	public function render_variation_fields( $loop, $variation_data, $variation ) {
		if ( ! $variation instanceof \WP_Post ) {
			return;
		}

		$product = wc_get_product( $variation->ID );
		if ( ! $product instanceof \WC_Product_Variation ) {
			return;
		}

		echo '<div class="souq-pre-order-variation options_group">';
		echo '<p class="form-row form-row-full"><strong>' . esc_html__( 'Pre-order options', 'souq' ) . '</strong></p>';
		$this->render_product_fields( $product, '[' . absint( $loop ) . ']' );
		echo '</div>';
	}

	/**
	 * Render shared product fields, using array names for variations.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param string     $suffix  Empty for simple products or variation array suffix.
	 */
	private function render_product_fields( $product, $suffix = '' ) {
		$id_suffix = '' === $suffix ? '' : '_' . absint( trim( $suffix, '[]' ) );
		$enabled   = 'yes' === $product->get_meta( '_souq_pre_order_enabled' );
		$date_mode = $this->get_availability_mode( $product );
		$price_mode = Pre_Order::get_price_mode( $product );
		if ( ! isset( $this->price_modes[ $price_mode ] ) ) {
			$price_mode = 'default';
		}

		$date_timestamp = (int) $product->get_meta( '_souq_pre_order_release_date' );
		$date_value     = $date_timestamp
			? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $date_timestamp ), 'Y-m-d\TH:i' )
			: '';

		$this->render_checkbox( '_souq_pre_order_enabled', __( 'Enable pre-order for this product', 'souq' ), $enabled, $suffix, $id_suffix );

		echo '<fieldset class="form-field souq-pre-order-date-mode"><legend>' . esc_html__( 'Availability date', 'souq' ) . '</legend>';
		$this->render_radio( '_souq_pre_order_availability_mode', 'no_date', __( 'No date — end pre-order mode manually', 'souq' ), $date_mode, $suffix, $id_suffix );
		$this->render_radio( '_souq_pre_order_availability_mode', 'date', __( 'Set a release date', 'souq' ), $date_mode, $suffix, $id_suffix );
		echo '</fieldset>';

		$this->render_text(
			'_souq_pre_order_release_date',
			__( 'Availability date and time', 'souq' ),
			$date_value,
			'souq-pre-order-date-field',
			'souq-pre-order-date',
			'datetime-local',
			$suffix,
			$id_suffix
		);
		echo '<p class="form-field"><span class="description">' . esc_html__( 'Uses the timezone set in WordPress Settings > General.', 'souq' ) . '</span></p>';

		$this->render_select( '_souq_pre_order_price_mode', __( 'Pre-order price', 'souq' ), $price_mode, $this->price_modes, $suffix, $id_suffix );
		$this->render_text( '_souq_pre_order_price', __( 'Fixed pre-order price', 'souq' ), $this->get_price_value( $product, 'fixed' ), 'souq-pre-order-price-field', 'souq-pre-order-price', 'number', $suffix, $id_suffix, '0.01' );
		$this->render_text( '_souq_pre_order_discount_percentage', __( 'Discount percentage', 'souq' ), $this->get_price_value( $product, 'discount_percentage' ), 'souq-pre-order-price-field', 'souq-pre-order-discount-percentage', 'number', $suffix, $id_suffix, '0.01' );
		$this->render_text( '_souq_pre_order_discount_fixed', __( 'Discount amount', 'souq' ), $this->get_price_value( $product, 'discount_fixed' ), 'souq-pre-order-price-field', 'souq-pre-order-discount-fixed', 'number', $suffix, $id_suffix, '0.01' );
		$this->render_text( '_souq_pre_order_increase_percentage', __( 'Price increase percentage', 'souq' ), $this->get_price_value( $product, 'increase_percentage' ), 'souq-pre-order-price-field', 'souq-pre-order-increase-percentage', 'number', $suffix, $id_suffix, '0.01' );
		$this->render_text( '_souq_pre_order_increase_fixed', __( 'Price increase amount', 'souq' ), $this->get_price_value( $product, 'increase_fixed' ), 'souq-pre-order-price-field', 'souq-pre-order-increase-fixed', 'number', $suffix, $id_suffix, '0.01' );
	}

	/**
	 * Render a checkbox with an explicit false value when unchecked.
	 *
	 * @param string $key       Metadata key.
	 * @param string $label     Label.
	 * @param bool   $checked   Checked state.
	 * @param string $suffix    Field-name suffix.
	 * @param string $id_suffix HTML ID suffix.
	 */
	private function render_checkbox( $key, $label, $checked, $suffix, $id_suffix ) {
		$name = $key . $suffix;
		$id   = $key . $id_suffix;
		echo '<p class="form-field"><label for="' . esc_attr( $id ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="no">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="yes" ' . checked( $checked, true, false ) . '> ';
		echo esc_html( $label ) . '</label></p>';
	}

	/**
	 * Render a radio option.
	 *
	 * @param string $key       Metadata key.
	 * @param string $value     Option value.
	 * @param string $label     Option label.
	 * @param string $selected  Selected value.
	 * @param string $suffix    Field-name suffix.
	 * @param string $id_suffix HTML ID suffix.
	 */
	private function render_radio( $key, $value, $label, $selected, $suffix, $id_suffix ) {
		$id = $key . '_' . $value . $id_suffix;
		echo '<label class="form-row souq-pre-order-radio" for="' . esc_attr( $id ) . '">';
		echo '<input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key . $suffix ) . '" value="' . esc_attr( $value ) . '" ' . checked( $selected, $value, false ) . '> ';
		echo esc_html( $label ) . '</label>';
	}

	/**
	 * Render a select field.
	 *
	 * @param string $key       Metadata key.
	 * @param string $label     Label.
	 * @param string $selected  Selected value.
	 * @param array  $options   Select options.
	 * @param string $suffix    Field-name suffix.
	 * @param string $id_suffix HTML ID suffix.
	 */
	private function render_select( $key, $label, $selected, $options, $suffix, $id_suffix ) {
		$id = $key . $id_suffix;
		echo '<p class="form-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $key . $suffix ) . '">';
		foreach ( $options as $value => $option_label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $option_label ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Render a text-like field.
	 *
	 * @param string $key       Metadata key.
	 * @param string $label     Field label.
	 * @param string $value     Field value.
	 * @param string $class     Wrapper class.
	 * @param string $id_base   ID base.
	 * @param string $type      Input type.
	 * @param string $suffix    Field-name suffix.
	 * @param string $id_suffix HTML ID suffix.
	 * @param string $step      Numeric step.
	 */
	private function render_text( $key, $label, $value, $class, $id_base, $type, $suffix, $id_suffix, $step = '' ) {
		$id = $id_base . $id_suffix;
		echo '<p class="form-field ' . esc_attr( $class ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key . $suffix ) . '" value="' . esc_attr( $value ) . '"';
		if ( 'number' === $type ) {
			echo ' min="0" step="' . esc_attr( $step ) . '"';
		}
		echo '></p>';
	}

	/**
	 * Save simple-product pre-order metadata through WooCommerce CRUD.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public function save_product_data( $product ) {
		if ( ! $product instanceof \WC_Product || ! $product->is_type( 'simple' ) || ! $this->can_save_product( $product->get_id() ) ) {
			return;
		}

		$this->save_pre_order_fields( $product, '' );
	}

	/**
	 * Save variation metadata.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $loop         Variation loop index.
	 */
	public function save_variation_data( $variation_id, $loop ) {
		$variation_id = absint( $variation_id );
		$parent_id    = absint( wp_get_post_parent_id( $variation_id ) );
		if ( ! $variation_id || ! $parent_id || ! current_user_can( 'edit_post', $parent_id ) || ! $this->is_valid_save_request() ) {
			return;
		}

		$product = wc_get_product( $variation_id );
		if ( ! $product instanceof \WC_Product_Variation ) {
			return;
		}

		$this->save_pre_order_fields( $product, absint( $loop ) );
		$product->save();
		$this->update_parent_variation_flag( $parent_id );
	}

	/**
	 * Persist shared product fields.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param string|int $loop    Empty for product or variation index.
	 */
	private function save_pre_order_fields( $product, $loop ) {
		$suffix = '' === (string) $loop ? '' : '[' . absint( $loop ) . ']';
		$posted = wp_unslash( $_POST );
		$product->update_meta_data( '_souq_pre_order_enabled', $this->posted_value( $posted, '_souq_pre_order_enabled', $suffix ) === 'yes' ? 'yes' : 'no' );

		$date_mode = $this->posted_value( $posted, '_souq_pre_order_availability_mode', $suffix );
		if ( '' !== $date_mode && ! in_array( $date_mode, array( 'date', 'no_date' ), true ) ) {
			$this->add_product_data_error( __( 'Choose a valid pre-order availability mode.', 'souq' ) );
		}
		$product->update_meta_data( '_souq_pre_order_availability_mode', in_array( $date_mode, array( 'date', 'no_date' ), true ) ? $date_mode : 'no_date' );
		$date_value = $this->posted_value( $posted, '_souq_pre_order_release_date', $suffix );
		$timestamp = $this->sanitize_date( $date_value );
		if ( '' !== $date_value && '' === $timestamp ) {
			$this->add_product_data_error( __( 'The pre-order availability date is invalid. Use a valid date and time.', 'souq' ) );
		}
		$product->update_meta_data( '_souq_pre_order_release_date', $timestamp );

		$price_mode = $this->posted_value( $posted, '_souq_pre_order_price_mode', $suffix );
		if ( '' !== $price_mode && ! isset( $this->price_modes[ $price_mode ] ) ) {
			$this->add_product_data_error( __( 'Choose a valid pre-order price mode.', 'souq' ) );
		}
		$product->update_meta_data( '_souq_pre_order_price_mode', isset( $this->price_modes[ $price_mode ] ) ? $price_mode : 'default' );

		$price_keys = array(
			'_souq_pre_order_price',
			'_souq_pre_order_discount_percentage',
			'_souq_pre_order_discount_fixed',
			'_souq_pre_order_increase_percentage',
			'_souq_pre_order_increase_fixed',
		);
		foreach ( $price_keys as $price_key ) {
			$value = $this->posted_value( $posted, $price_key, $suffix );
			if ( '' !== $value && ! is_numeric( $value ) ) {
				$this->add_product_data_error( __( 'Pre-order price adjustments must be numeric.', 'souq' ) );
				$value = '';
			} elseif ( '' !== $value && (float) $value < 0 ) {
				$this->add_product_data_error( __( 'Pre-order price adjustments cannot be negative.', 'souq' ) );
				$value = '';
			} else {
				$value = '' === $value ? '' : wc_format_decimal( $value );
			}
			if ( '_souq_pre_order_discount_percentage' === $price_key && '' !== $value ) {
				if ( (float) $value > 100 ) {
					$this->add_product_data_error( __( 'A pre-order discount percentage cannot exceed 100%.', 'souq' ) );
				}
				$value = (string) min( 100, max( 0, (float) $value ) );
			}
			$product->update_meta_data( $price_key, $value );
		}
	}

	/**
	 * Read a posted value, accounting for simple and variation field names.
	 *
	 * @param array  $posted Posted form data.
	 * @param string $key    Field key.
	 * @param string $suffix Variation array suffix.
	 * @return string
	 */
	private function posted_value( $posted, $key, $suffix ) {
		if ( '' === $suffix ) {
			return isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ? sanitize_text_field( (string) $posted[ $key ] ) : '';
		}

		$loop = absint( trim( $suffix, '[]' ) );
		return isset( $posted[ $key ][ $loop ] ) && is_scalar( $posted[ $key ][ $loop ] )
			? sanitize_text_field( (string) $posted[ $key ][ $loop ] )
			: '';
	}

	/**
	 * Convert a local datetime input into a GMT timestamp.
	 *
	 * @param string $value Local datetime string.
	 * @return int|string
	 */
	private function sanitize_date( $value ) {
		if ( '' === $value ) {
			return '';
		}

		$value = str_replace( 'T', ' ', sanitize_text_field( $value ) );
		$date   = \DateTime::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );
		$errors = \DateTime::getLastErrors();
		if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) ) {
			return '';
		}

		return $date->getTimestamp();
	}

	/**
	 * Determine the availability mode, including legacy date-only metadata.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	private function get_availability_mode( $product ) {
		$mode = $product->get_meta( '_souq_pre_order_availability_mode' );
		if ( '' === $mode && $product->get_meta( '_souq_pre_order_release_date' ) ) {
			return 'date';
		}
		return in_array( $mode, array( 'date', 'no_date' ), true ) ? $mode : 'no_date';
	}

	/**
	 * Read current or legacy price values for the product editor.
	 *
	 * @param WC_Product $product   Product or variation.
	 * @param string     $price_mode Price mode.
	 * @return string
	 */
	private function get_price_value( $product, $price_mode ) {
		$keys = array(
			'fixed'               => '_souq_pre_order_price',
			'discount_percentage' => '_souq_pre_order_discount_percentage',
			'discount_fixed'      => '_souq_pre_order_discount_fixed',
			'increase_percentage' => '_souq_pre_order_increase_percentage',
			'increase_fixed'      => '_souq_pre_order_increase_fixed',
		);

		if ( isset( $keys[ $price_mode ] ) ) {
			$value = $product->get_meta( $keys[ $price_mode ] );
			if ( '' !== $value && null !== $value ) {
				return (string) $value;
			}
		}

		return '';
	}

	/**
	 * Check the standard WooCommerce product-save nonce and capability.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function can_save_product( $product_id ) {
		return $product_id
			&& current_user_can( 'edit_post', $product_id )
			&& isset( $_POST['woocommerce_meta_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' );
	}

	/**
	 * Add an admin notice using WooCommerce's product editor error handling.
	 *
	 * @param string $message Error message.
	 */
	private function add_product_data_error( $message ) {
		if ( class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			\WC_Admin_Meta_Boxes::add_error( $message );
		}
	}

	/**
	 * Validate the nonce used by either the standard product editor or variation AJAX.
	 *
	 * @return bool
	 */
	private function is_valid_save_request() {
		if ( isset( $_POST['security'] ) ) {
			return wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'save-variations' );
		}
		return isset( $_POST['woocommerce_meta_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' );
	}

	/**
	 * Update Souq's marker on a variable product after variation saves.
	 *
	 * @param int $parent_id Parent product ID.
	 */
	private function update_parent_variation_flag( $parent_id ) {
		$parent = wc_get_product( $parent_id );
		if ( ! $parent instanceof \WC_Product_Variable ) {
			return;
		}

		$has_pre_order = false;
		foreach ( $parent->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation instanceof \WC_Product_Variation && 'yes' === $variation->get_meta( '_souq_pre_order_enabled' ) ) {
				$has_pre_order = true;
				break;
			}
		}

		update_post_meta( $parent_id, '_souq_pre_order_has_variations', $has_pre_order ? 'yes' : 'no' );
	}

	/**
	 * Toggle price and date fields in the product editor.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue_admin_script( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		$script = "jQuery(function($){function update(container){var mode=container.find('[name^=\"_souq_pre_order_price_mode\"]').first().val();container.find('.souq-pre-order-price-field').hide();var fields={fixed:'[id^=\"souq-pre-order-price\"]',discount_percentage:'[id^=\"souq-pre-order-discount-percentage\"]',discount_fixed:'[id^=\"souq-pre-order-discount-fixed\"]',increase_percentage:'[id^=\"souq-pre-order-increase-percentage\"]',increase_fixed:'[id^=\"souq-pre-order-increase-fixed\"]'};if(fields[mode])container.find(fields[mode]).closest('.form-field').show();var date=container.find('input[name^=\"_souq_pre_order_availability_mode\"]:checked').val();container.find('.souq-pre-order-date-field').toggle(date==='date');}$(document).on('change','[name^=\"_souq_pre_order_price_mode\"], [name^=\"_souq_pre_order_availability_mode\"]',function(){update($(this).closest('.panel, .woocommerce_variation'));});$('#woocommerce-product-data').each(function(){update($(this));});$('#woocommerce-product-data').on('woocommerce_variations_loaded',function(){ $('.woocommerce_variation').each(function(){update($(this));});});});";
		wp_add_inline_script( 'jquery', $script );

		// Availability-date radios: inline side-by-side instead of stacked
		// full-width blocks. Two-class selectors beat WooCommerce's
		// .form-row-full regardless of stylesheet load order.
		$css = '.souq-pre-order-date-mode {
					display: flex;
					gap: 1rem;
					align-items: center;
					flex-wrap: wrap;
					margin: 0.75rem 0;
					padding: 0.75rem 1rem;
				}
				.souq-pre-order-date-mode legend {
					font-size: 0.875rem;
					font-weight: 600;
					margin: 0 0 0.5rem 0;
					flex: 0 0 100%;
				}
				.form-row.souq-pre-order-radio {
					display: inline-flex;
					align-items: center;
					gap: 0.5rem;
					margin: 0;
					cursor: pointer;
				}
				.form-row.souq-pre-order-radio input[type="radio"] {
					margin: 0;
					width: auto;
				}';
		wp_register_style( 'souq-pre-order-admin', false );
		wp_enqueue_style( 'souq-pre-order-admin' );
		wp_add_inline_style( 'souq-pre-order-admin', $css );
	}
}
