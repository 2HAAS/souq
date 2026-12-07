<?php
/**
 * Souq Checkout Customizer.
 *
 * Gives merchants full control over the checkout form without touching code:
 *  * Add / remove / reorder checkout fields (billing, shipping, account).
 * * Mark each field as required or optional individually.
 * * Change field labels, placeholders and field types (text, email, tel, select, checkbox, textarea).
 *
 * Only Souq's built-in fields and souq_custom_* fields are managed. WooCommerce's
 * company / address line 2 / shipping phone stay hidden (filterable via
 * souq_checkout_hidden_core_fields); every other field — account fields and
 * fields added by plugins — passes through untouched. Country restrictions
 * are WooCommerce's own Selling/Shipping location settings.
 *
 * All settings are stored as options under the `souq_checkout` key and applied
 * via WooCommerce checkout-field filters and order metadata.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Checkout_Customizer
 */
class Checkout_Customizer {

	private static $instance = null;

	const OPTION_KEY = 'souq_checkout';

	/**
	 * Default field definitions. Mirrors WooCommerce's default checkout fields
	 * so merchants can toggle, reorder and re-label them.
	 *
	 * @return array
	 */
	public static function default_fields() {
		return array(
			'billing' => array(
				'billing_first_name'  => array(
					'type'        => 'text',
					'label'       => __( 'First name', 'souq' ),
					'placeholder' => __( 'First name', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 10,
				),
				'billing_last_name'   => array(
					'type'        => 'text',
					'label'       => __( 'Last name', 'souq' ),
					'placeholder' => __( 'Last name', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 20,
				),
				'billing_country'     => array(
					'type'        => 'country',
					'label'       => __( 'Country / Region', 'souq' ),
					'placeholder' => '',
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 30,
				),
				'billing_state'       => array(
					'type'        => 'state',
					'label'       => __( 'District', 'souq' ),
					'placeholder' => __( 'Select a district', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 40,
				),
				'billing_address_1'   => array(
					'type'        => 'textarea',
					'label'       => __( 'Address', 'souq' ),
					'placeholder' => __( 'Enter your address', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 50,
				),
				'billing_city'        => array(
					'type'        => 'text',
					'label'       => __( 'City', 'souq' ),
					'placeholder' => __( 'City', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 60,
				),
				'billing_postcode'    => array(
					'type'        => 'text',
					'label'       => __( 'Postal code', 'souq' ),
					'placeholder' => __( 'Postal code', 'souq' ),
					'required'    => false,
					'class'       => array( 'form-row-wide' ),
					'order'       => 70,
				),
				'billing_phone'       => array(
					'type'        => 'tel',
					'label'       => __( 'Phone', 'souq' ),
					'placeholder' => __( 'Your phone number', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 80,
				),
				'billing_email'       => array(
					'type'        => 'email',
					'label'       => __( 'Email', 'souq' ),
					'placeholder' => __( 'your-email@gmail.com', 'souq' ),
					'required'    => true,
					'class'       => array( 'form-row-wide' ),
					'order'       => 90,
				),
			),
			'shipping' => array(),
			'account'  => array(
				'account_password'    => array(
					'type'        => 'password',
					'label'       => __( 'Account password', 'souq' ),
					'placeholder' => __( 'Create a password', 'souq' ),
					'required'    => false,
					'class'       => array( 'form-row-wide' ),
					'order'       => 10,
				),
				'account_password_confirm' => array(
					'type'        => 'password',
					'label'       => __( 'Confirm password', 'souq' ),
					'placeholder' => __( 'Confirm your password', 'souq' ),
					'required'    => false,
					'class'       => array( 'form-row-wide' ),
					'order'       => 20,
				),
			),
		);
	}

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

		// Single-country stores need no special handling here: WooCommerce
		// renders the only allowed country, loads its states and posts it
		// even when the field is absent (Settings > General > Selling locations).
		add_filter( 'woocommerce_checkout_fields', array( $this, 'customize_checkout_fields' ), 99 );
		add_filter( 'woocommerce_billing_fields', array( $this, 'customize_billing_fields' ), 99 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'customize_shipping_fields' ), 99 );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'customize_country_locale' ), 99 );
		add_filter( 'woocommerce_get_country_locale_default', array( $this, 'customize_default_country_locale' ), 99 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_custom_checkout_fields' ), 20, 2 );
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'add_admin_billing_custom_fields' ), 20, 3 );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'add_admin_shipping_custom_fields' ), 20, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'render_customer_custom_fields' ), 20 );
		add_filter( 'woocommerce_email_order_meta_fields', array( $this, 'add_custom_fields_to_emails' ), 20, 3 );
	}

	/**
	 * Fields the builder must never remove: WooCommerce needs country and
	 * state to match shipping zones and taxes.
	 *
	 * @param string $field_id Field ID (prefixed or unprefixed).
	 * @return bool
	 */
	private static function is_protected_field( $field_id ) {
		return (bool) preg_match( '/(^|_)(country|state)$/', $field_id );
	}

	/**
	 * WooCommerce core address fields that the builder does not list and has
	 * always left off the Souq checkout (company, address line 2, shipping
	 * phone). Everything else it doesn't manage passes through untouched.
	 *
	 * @param string $field_id Field ID (billing_/shipping_ prefixed or bare).
	 * @param string $group    billing|shipping|account.
	 * @return bool
	 */
	private static function is_hidden_core_field( $field_id, $group ) {
		if ( ! in_array( $group, array( 'billing', 'shipping' ), true ) ) {
			return false;
		}
		$key    = preg_replace( '/^' . preg_quote( $group, '/' ) . '_/', '', $field_id );
		$hidden = array( 'company', 'address_2' );
		if ( 'shipping' === $group ) {
			$hidden[] = 'phone'; // billing_phone is a managed built-in field.
		}

		/**
		 * Filter the WooCommerce core address fields Souq keeps off checkout.
		 *
		 * @param string[] $hidden Unprefixed keys, e.g. 'company', 'address_2'.
		 * @param string   $group  billing|shipping.
		 */
		$hidden = (array) apply_filters( 'souq_checkout_hidden_core_fields', $hidden, $group );

		return in_array( $key, $hidden, true );
	}

	/**
	 * Get the stored checkout configuration.
	 *
	 * @return array
	 */
	public static function get_config() {
		$config = (array) get_option( self::OPTION_KEY, array() );
		// 'countries' was a hidden allowed-country restriction with no UI;
		// country restrictions belong to WooCommerce > Settings > General.
		unset( $config['shipping'], $config['countries'] );

		$config = array_merge(
			array(
				'fields'          => array(),
				'deleted_fields'  => array(),
			),
			$config
		);

		$default_state = self::default_fields()['billing']['billing_state'];
		if ( ! isset( $config['fields'] ) || ! is_array( $config['fields'] ) ) {
			$config['fields'] = array();
		}

		// Locked state controls may have been saved without their disabled inputs.
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$field_id = $group . '_state';
			if ( ! isset( $config['fields'][ $group ] ) || ! is_array( $config['fields'][ $group ] ) ) {
				$config['fields'][ $group ] = array();
			}
			$stored = isset( $config['fields'][ $group ][ $field_id ] ) && is_array( $config['fields'][ $group ][ $field_id ] )
				? $config['fields'][ $group ][ $field_id ]
				: array();
			$field = array_merge( $default_state, $stored );

			foreach ( array( 'type', 'label', 'placeholder', 'required' ) as $key ) {
				$field[ $key ] = $default_state[ $key ];
			}

			$config['fields'][ $group ][ $field_id ] = $field;
		}

		return $config;
	}

	/**
	 * Get the countries available for a checkout address group.
	 *
	 * @param string $group Address group.
	 * @return array
	 */
	public static function get_available_countries( $group ) {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->countries ) {
			return array();
		}

		if ( 'shipping' === $group ) {
			return WC()->countries->get_shipping_countries();
		}

		return WC()->countries->get_allowed_countries();
	}

	/**
	 * Apply required-state overrides to locale fields that WooCommerce changes
	 * in the browser after the checkout form has initially rendered.
	 *
	 * @param array $locales Country locale definitions.
	 * @return array
	 */
	public function customize_country_locale( $locales ) {
		$requirements = $this->get_address_field_requirements();

		foreach ( $locales as &$locale ) {
			foreach ( $requirements as $field => $required ) {
				if ( isset( $locale[ $field ] ) ) {
					$locale[ $field ]['required'] = $required;
				}
			}
		}
		unset( $locale );

		return $locales;
	}

	/**
	 * Apply required-state overrides to WooCommerce's default locale fields.
	 *
	 * @param array $fields Default locale fields.
	 * @return array
	 */
	public function customize_default_country_locale( $fields ) {
		foreach ( $this->get_address_field_requirements() as $field => $required ) {
			if ( ! isset( $fields[ $field ] ) || ! is_array( $fields[ $field ] ) ) {
				$fields[ $field ] = array();
			}
			$fields[ $field ]['required'] = $required;
		}

		return $fields;
	}

	/**
	 * Return explicitly configured required states for address locale fields.
	 *
	 * @return array<string, bool>
	 */
	private function get_address_field_requirements() {
		$field_map = array(
			'billing_country'   => 'country',
			'billing_state'     => 'state',
			'billing_address_1' => 'address_1',
			'billing_city'      => 'city',
			'billing_postcode'  => 'postcode',
			'billing_phone'     => 'phone',
			'shipping_country'  => 'country',
			'shipping_state'    => 'state',
			'shipping_address_1'=> 'address_1',
			'shipping_city'     => 'city',
			'shipping_postcode' => 'postcode',
			'shipping_phone'    => 'phone',
		);
		$config       = self::get_config();
		$field_config = isset( $config['fields'] ) && is_array( $config['fields'] )
			? $config['fields']
			: array();
		$requirements = array();

		foreach ( $field_config as $group_fields ) {
			if ( ! is_array( $group_fields ) ) {
				continue;
			}
			foreach ( $group_fields as $field_id => $field_cfg ) {
				if ( ! isset( $field_map[ $field_id ] ) || ! is_array( $field_cfg ) || ! array_key_exists( 'required', $field_cfg ) ) {
					continue;
				}
				$requirements[ $field_map[ $field_id ] ] = (bool) $field_cfg['required'];
			}
		}

		return $requirements;
	}

	/**
	 * Apply merchant field customisations to WooCommerce checkout fields.
	 *
	 * @param array $fields WooCommerce checkout fields.
	 * @return array
	 */
	public function customize_checkout_fields( $fields ) {
		$config  = self::get_config();
		$fields_config = isset( $config['fields'] ) && is_array( $config['fields'] )
			? $config['fields']
			: array();

		// Built-in field IDs per group — these always render on the checkout flow
		// unless the merchant explicitly deleted them. Only custom fields the
		// merchant added (souq_custom_*) are subject to the 'enabled' toggle.
		$builtin_by_group = array();
		$billing_defaults = self::default_fields()['billing'] ?? array();
		foreach ( array_keys( $billing_defaults ) as $field_id ) {
			$builtin_by_group['billing'][] = $field_id;
			// Shipping fields are derived from billing by prefix swap (minus
			// phone/email, which are billing-only).
			if ( ! in_array( $field_id, array( 'billing_phone', 'billing_email' ), true ) ) {
				$builtin_by_group['shipping'][] = preg_replace( '/^billing_/', 'shipping_', $field_id );
			}
		}
		$builtin_by_group['account'] = array_keys( self::default_fields()['account'] ?? array() );

		foreach ( array( 'billing', 'shipping', 'account' ) as $group ) {
			if ( ! isset( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}

			$group_cfg = isset( $fields_config[ $group ] ) && is_array( $fields_config[ $group ] )
				? $fields_config[ $group ]
				: array();

			// Build ordered list: start from WooCommerce defaults as the base,
			// apply merchant overrides on top (labels, required, type, order).
			// Built-in fields always render unless deleted; custom fields are
			// gated by the 'enabled' toggle. Sorted by merchant's saved order.
			$ordered = array();
			$orders  = array();

			foreach ( $fields[ $group ] as $field_id => $wc_field ) {
				$is_builtin = in_array( $field_id, $builtin_by_group[ $group ] ?? array(), true );

				// Fields the builder doesn't manage (WooCommerce's company /
				// address_2 / account_username, or fields added by payment,
				// VAT or delivery plugins) pass through untouched. Their
				// visibility stays under WooCommerce's own settings.
				if ( ! $is_builtin ) {
					if ( self::is_hidden_core_field( $field_id, $group ) ) {
						continue;
					}
					$ordered[ $field_id ] = array();
					$orders[ $field_id ]  = isset( $wc_field['priority'] ) ? (int) $wc_field['priority'] : 999;
					continue;
				}

				$field_cfg = isset( $group_cfg[ $field_id ] ) && is_array( $group_cfg[ $field_id ] ) ? $group_cfg[ $field_id ] : array();
				if ( self::is_protected_field( $field_id )
					|| ! $this->is_checkout_field_deleted( $field_id, $group, $config['deleted_fields'] ) ) {
					$ordered[ $field_id ] = $field_cfg;
					$orders[ $field_id ]  = isset( $field_cfg['order'] ) ? (int) $field_cfg['order'] : 999;
				}
			}

			if ( in_array( $group, array( 'billing', 'shipping' ), true ) ) {
				foreach ( $group_cfg as $field_id => $field_cfg ) {
					if ( 0 !== strpos( $field_id, 'souq_custom_' ) || ! is_array( $field_cfg ) || empty( $field_cfg['enabled'] ) ) {
						continue;
					}

					$checkout_field_id = $group . '_' . $field_id;
					if ( $this->is_checkout_field_deleted( $field_id, $group, $config['deleted_fields'] ) ) {
						continue;
					}

					$ordered[ $checkout_field_id ] = $field_cfg;
					$orders[ $checkout_field_id ]  = isset( $field_cfg['order'] ) ? (int) $field_cfg['order'] : 999;
				}
			}

			asort( $orders, SORT_NUMERIC );
			$new_fields = array();
			foreach ( $orders as $field_id => $dummy ) {
				if ( ! isset( $ordered[ $field_id ] ) ) {
					continue;
				}
				$field_cfg = $ordered[ $field_id ];

				// Start from WooCommerce default for the field if we have it,
				// otherwise build a blank one.
				if ( isset( $fields[ $group ][ $field_id ] ) ) {
					$field = $fields[ $group ][ $field_id ];
				} else {
					$field = array(
						'type'        => 'text',
						'label'       => '',
						'placeholder' => '',
						'required'    => true,
						'class'       => array(),
					);
				}

				// Apply customisations.
				if ( isset( $field_cfg['label'] ) && '' !== $field_cfg['label'] ) {
					$field['label'] = $field_cfg['label'];
				}
				if ( isset( $field_cfg['placeholder'] ) ) {
					$field['placeholder'] = $field_cfg['placeholder'];
				}
				if ( array_key_exists( 'required', $field_cfg ) ) {
					$field['required'] = (bool) $field_cfg['required'];
				}
				if ( isset( $field_cfg['type'] ) ) {
					$field['type'] = $this->get_checkout_field_type( $field_id, $field_cfg['type'] );
				}
				if ( 'checkbox' === ( $field['type'] ?? '' ) ) {
					$field['unchecked_value'] = '';
				}
				// CSS classes are deliberately NOT overridden: WooCommerce's
				// checkout.js keys off them (e.g. `.address-field select`
				// triggers the shipping-rate refresh when the district changes).
				$field['priority'] = isset( $field_cfg['order'] )
					? (int) $field_cfg['order']
					: ( isset( $field['priority'] ) ? (int) $field['priority'] : 999 );

				// Country and state keep WooCommerce's own field types.
				if ( preg_match( '/^(billing|shipping)_(country|state)$/', $field_id, $locale_match ) ) {
					$field['type'] = $locale_match[2];
				}

				$new_fields[ $field_id ] = $field;
			}

			$fields[ $group ] = $new_fields;
		}

		return $fields;
	}

	/**
	 * Resolve a safe checkout field type.
	 *
	 * @param string $field_id Checkout field ID.
	 * @param string $type     Requested field type.
	 * @return string
	 */
	private function get_checkout_field_type( $field_id, $type ) {
		$type = sanitize_key( $type );

		if ( false !== strpos( $field_id, '_souq_custom_' ) ) {
			$allowed_types = array( 'text', 'email', 'tel', 'textarea', 'checkbox' );
			return in_array( $type, $allowed_types, true ) ? $type : 'text';
		}

		$allowed_types = array( 'text', 'email', 'tel', 'textarea', 'password', 'country', 'state', 'checkbox' );
		return in_array( $type, $allowed_types, true ) ? $type : 'text';
	}

	/**
	 * Check whether a field was removed, supporting group-specific custom IDs.
	 *
	 * @param string $field_id Field ID.
	 * @param string $group    Checkout group.
	 * @param array  $deleted  Deleted field IDs.
	 * @return bool
	 */
	private function is_checkout_field_deleted( $field_id, $group, $deleted ) {
		$deleted = (array) $deleted;
		return in_array( $field_id, $deleted, true )
			|| in_array( $group . ':' . $field_id, $deleted, true );
	}

	/**
	 * Snapshot custom checkout values on the order with their submitted labels.
	 *
	 * @param \WC_Order $order Order being created.
	 * @param array     $data  Sanitized checkout data.
	 * @return void
	 */
	public function save_custom_checkout_fields( $order, $data ) {
		$config = self::get_config();
		$records = array();

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$group_fields = isset( $config['fields'][ $group ] ) && is_array( $config['fields'][ $group ] )
				? $config['fields'][ $group ]
				: array();

			foreach ( $group_fields as $field_id => $field_cfg ) {
				if ( 0 !== strpos( $field_id, 'souq_custom_' )
					|| ! is_array( $field_cfg )
					|| empty( $field_cfg['enabled'] )
					|| $this->is_checkout_field_deleted( $field_id, $group, $config['deleted_fields'] ) ) {
					continue;
				}

				$checkout_field_id = $group . '_' . $field_id;
				if ( ! array_key_exists( $checkout_field_id, $data ) || ! is_scalar( $data[ $checkout_field_id ] ) ) {
					continue;
				}

				$type  = $this->get_checkout_field_type( $checkout_field_id, $field_cfg['type'] ?? 'text' );
				$value = $data[ $checkout_field_id ];
				if ( 'checkbox' === $type ) {
					$value = empty( $value ) ? '' : __( 'Yes', 'souq' );
				} elseif ( 'email' === $type ) {
					$value = sanitize_email( $value );
				} elseif ( 'textarea' === $type ) {
					$value = sanitize_textarea_field( $value );
				} else {
					$value = sanitize_text_field( $value );
				}

				if ( '' === $value ) {
					continue;
				}

				$records[ $checkout_field_id ] = array(
					'group' => $group,
					'label' => sanitize_text_field( $field_cfg['label'] ?? $field_id ),
					'type'  => $type,
					'value' => $value,
				);
			}
		}

		if ( ! empty( $records ) ) {
			$order->update_meta_data( '_souq_checkout_custom_fields', $records );
		}
	}

	/**
	 * Add billing custom fields to WooCommerce's editable order address fields.
	 *
	 * @param array         $fields Order fields.
	 * @param \WC_Order|bool $order  Order being edited.
	 * @param string        $context Field context.
	 * @return array
	 */
	public function add_admin_billing_custom_fields( $fields, $order = false, $context = 'edit' ) {
		return $this->add_admin_custom_fields( $fields, $order, 'billing' );
	}

	/**
	 * Add shipping custom fields to WooCommerce's editable order address fields.
	 *
	 * @param array         $fields Order fields.
	 * @param \WC_Order|bool $order  Order being edited.
	 * @param string        $context Field context.
	 * @return array
	 */
	public function add_admin_shipping_custom_fields( $fields, $order = false, $context = 'edit' ) {
		return $this->add_admin_custom_fields( $fields, $order, 'shipping' );
	}

	/**
	 * Render custom checkout values on the customer's order details page.
	 *
	 * @param \WC_Order $order Order being viewed.
	 * @return void
	 */
	public function render_customer_custom_fields( $order ) {
		$records = $this->get_custom_order_fields( $order );
		if ( empty( $records ) ) {
			return;
		}

		echo '<section class="souq-order-custom-fields"><h2>' . esc_html__( 'Additional checkout details', 'souq' ) . '</h2><dl class="souq-order-custom-fields__list">';
		$this->render_custom_order_fields( $order );
		echo '</dl></section>';
	}

	/**
	 * Add custom checkout values to WooCommerce order emails.
	 *
	 * @param array    $fields       Existing email fields.
	 * @param bool     $sent_to_admin Whether the email is for an administrator.
	 * @param \WC_Order $order       Order being emailed.
	 * @return array
	 */
	public function add_custom_fields_to_emails( $fields, $sent_to_admin, $order ) {
		foreach ( $this->get_custom_order_fields( $order ) as $field_id => $field ) {
			$fields[ 'souq_' . sanitize_key( $field_id ) ] = array(
				'label' => $field['label'],
				'value' => $field['value'],
			);
		}

		return $fields;
	}

	/**
	 * Get custom checkout values saved on an order.
	 *
	 * @param \WC_Order $order Order to read.
	 * @return array
	 */
	private function get_custom_order_fields( $order ) {
		$fields = $order->get_meta( '_souq_checkout_custom_fields', true );
		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Add saved custom values to WooCommerce's address fields for an order.
	 *
	 * @param array         $fields Order fields.
	 * @param \WC_Order|bool $order  Order being edited.
	 * @param string        $group  Address group.
	 * @return array
	 */
	private function add_admin_custom_fields( $fields, $order, $group ) {
		if ( ! $order instanceof \WC_Order ) {
			return $fields;
		}

		foreach ( $this->get_custom_order_fields( $order ) as $field_id => $field ) {
			if ( ! is_array( $field )
				|| ! isset( $field['group'], $field['label'], $field['value'] )
				|| $group !== $field['group']
				|| ! preg_match( '/^' . preg_quote( $group, '/' ) . '_(souq_custom_[0-9]+)$/', $field_id, $matches ) ) {
				continue;
			}

			$fields[ $matches[1] ] = array(
				'label'           => sanitize_text_field( $field['label'] ),
				'show'            => true,
				'type'            => 'text',
				'id'              => '_' . $field_id,
				'value'           => $field['value'],
				'update_callback' => array( $this, 'update_admin_custom_field' ),
			);
		}

		return $fields;
	}

	/**
	 * Save an edited custom field and keep the customer-facing order snapshot in sync.
	 *
	 * @param string   $meta_key Meta key being updated.
	 * @param string   $value    Submitted field value.
	 * @param \WC_Order $order   Order being edited.
	 * @return void
	 */
	public function update_admin_custom_field( $meta_key, $value, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$field_id = ltrim( $meta_key, '_' );
		if ( ! preg_match( '/^(billing|shipping)_souq_custom_[0-9]+$/', $field_id ) ) {
			return;
		}

		$fields = $this->get_custom_order_fields( $order );
		if ( ! isset( $fields[ $field_id ] ) || ! is_array( $fields[ $field_id ] ) ) {
			return;
		}

		$type = isset( $fields[ $field_id ]['type'] ) ? $fields[ $field_id ]['type'] : 'text';
		if ( 'textarea' === $type && isset( $_POST[ $meta_key ] ) && is_scalar( $_POST[ $meta_key ] ) ) {
			$value = sanitize_textarea_field( wp_unslash( $_POST[ $meta_key ] ) );
		} else {
			$value = sanitize_text_field( $value );
		}
		$fields[ $field_id ]['value'] = $value;
		$order->update_meta_data( $meta_key, $value );
		$order->update_meta_data( '_souq_checkout_custom_fields', $fields );
	}

	/**
	 * Render saved custom checkout values.
	 *
	 * @param \WC_Order $order Order to render.
	 * @param string    $group Optional address group filter.
	 * @return void
	 */
	private function render_custom_order_fields( $order, $group = '' ) {
		foreach ( $this->get_custom_order_fields( $order ) as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['group'], $field['label'], $field['value'] )
				|| ( '' !== $group && $group !== $field['group'] ) ) {
				continue;
			}

			echo '<div class="souq-order-custom-fields__item"><dt>' . esc_html( $field['label'] ) . '</dt><dd>' . nl2br( esc_html( $field['value'] ) ) . '</dd></div>';
		}
	}

	public function customize_billing_fields( $fields ) {
		return $this->customize_group_fields( $fields, 'billing' );
	}

	public function customize_shipping_fields( $fields ) {
		return $this->customize_group_fields( $fields, 'shipping' );
	}

	/**
	 * Shared field customisation for an address group.
	 *
	 * @param array $fields
	 * @param string $group 'billing' or 'shipping'.
	 * @return array
	 */
	private function customize_group_fields( $fields, $group ) {
		$config      = self::get_config();
		$fields_conf = isset( $config['fields'][ $group ] ) && is_array( $config['fields'][ $group ] )
			? $config['fields'][ $group ]
			: array();

		// Built-in field IDs — these always render unless deleted. Only custom
		// fields the merchant added (souq_custom_*) are gated by 'enabled'.
		$builtin_by_group = array();
		$billing_defaults = self::default_fields()['billing'] ?? array();
		foreach ( array_keys( $billing_defaults ) as $field_id ) {
			$builtin_by_group['billing'][] = $field_id;
			if ( ! in_array( $field_id, array( 'billing_phone', 'billing_email' ), true ) ) {
				$builtin_by_group['shipping'][] = preg_replace( '/^billing_/', 'shipping_', $field_id );
			}
		}
		$builtin_by_group['account'] = array_keys( self::default_fields()['account'] ?? array() );

		// Start from WooCommerce defaults as the base, apply merchant overrides
		// on top. Built-in fields always render unless deleted; custom fields are
		// gated by 'enabled'. Sorted by merchant's saved order.
		$ordered = array();
		$orders  = array();

		$config_ids = array();

		foreach ( $fields as $field_id => $wc_field ) {
			$config_field_id = 0 === strpos( $field_id, $group . '_' )
				? $field_id
				: $group . '_' . $field_id;
			$is_builtin = in_array( $config_field_id, $builtin_by_group[ $group ] ?? array(), true );

			// Unmanaged fields (WooCommerce or plugin-added) pass through.
			if ( ! $is_builtin ) {
				if ( self::is_hidden_core_field( $config_field_id, $group ) ) {
					continue;
				}
				$ordered[ $field_id ] = array();
				$orders[ $field_id ]  = isset( $wc_field['priority'] ) ? (int) $wc_field['priority'] : 999;
				continue;
			}

			$field_cfg = isset( $fields_conf[ $config_field_id ] ) && is_array( $fields_conf[ $config_field_id ] ) ? $fields_conf[ $config_field_id ] : array();
			if ( self::is_protected_field( $config_field_id )
				|| ! $this->is_checkout_field_deleted( $config_field_id, $group, $config['deleted_fields'] ) ) {
				$ordered[ $field_id ]    = $field_cfg;
				$orders[ $field_id ]     = isset( $field_cfg['order'] ) ? (int) $field_cfg['order'] : 999;
				$config_ids[ $field_id ] = $config_field_id;
			}
		}

		asort( $orders, SORT_NUMERIC );
		$new_fields = array();
		foreach ( array_keys( $orders ) as $field_id ) {
			if ( ! isset( $ordered[ $field_id ], $fields[ $field_id ] ) ) {
				continue;
			}
			$field_cfg       = $ordered[ $field_id ];
			$field           = $fields[ $field_id ];
			$config_field_id = isset( $config_ids[ $field_id ] ) ? $config_ids[ $field_id ] : $field_id;

			if ( isset( $field_cfg['label'] ) && '' !== $field_cfg['label'] ) {
				$field['label'] = $field_cfg['label'];
			}
			if ( isset( $field_cfg['placeholder'] ) ) {
				$field['placeholder'] = $field_cfg['placeholder'];
			}
			if ( array_key_exists( 'required', $field_cfg ) ) {
				$field['required'] = (bool) $field_cfg['required'];
			}
			if ( isset( $field_cfg['type'] ) ) {
				$field['type'] = $this->get_checkout_field_type( $config_field_id, $field_cfg['type'] );
			}
			if ( isset( $field_cfg['order'] ) ) {
				$field['priority'] = (int) $field_cfg['order'];
			}

			// Country and state keep WooCommerce's own field types (and its
			// single-country rendering).
			if ( preg_match( '/_(country|state)$/', $config_field_id, $locale_match ) ) {
				$field['type'] = $locale_match[1];
			}

			$new_fields[ $field_id ] = $field;
		}

		return $new_fields;
	}
}

/**
 * Unique access to Souq\Checkout_Customizer.
 *
 * @return \Souq\Checkout_Customizer
 */
function souq_checkout_customizer() {
	return \Souq\Checkout_Customizer::instance();
}
