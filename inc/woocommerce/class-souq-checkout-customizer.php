<?php
/**
 * Souq Checkout Customizer.
 *
 * Applies the Checkout Form Builder (Souq > Checkout Form) to WooCommerce's
 * billing and shipping fields:
 *  * WooCommerce's own address fields (name, company, country, district,
 *    address lines, city, postcode, phone, email) can be relabelled, made
 *    required or optional, reordered, and removed. A removed one is kept in
 *    `deleted_fields` and shown in the builder as a pill to add it back.
 *    Country and district can never be removed: shipping zones need them.
 *  * Merchants can add their own fields per group (souq_custom_N); deleting
 *    one simply drops it.
 *  * Fields added by WooCommerce extensions pass through untouched.
 *
 * The builder is authoritative for its fields: a field it shows is rendered
 * even if WooCommerce would not add it by default (shipping email, or
 * company / address line 2 hidden in WooCommerce's Customizer settings).
 *
 * Stored in the `souq_checkout` option:
 *   fields[billing|shipping][field_id] = label, placeholder, type, required, order (+ enabled for custom fields)
 *   deleted_fields                      = removed built-in field IDs
 *   billing_same_as_shipping            = billing fields copy the shipping setup
 *   version                             = schema version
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
	 * Schema version. Version 2 made company / address line 2 builder-managed
	 * (they were always hidden before, so they start removed).
	 */
	const CONFIG_VERSION = 2;

	/** Config flag: billing fields are kept the same as the shipping fields. */
	const SAME_AS_SHIPPING = 'billing_same_as_shipping';

	/** Field types a merchant may choose for a built-in text field. */
	const BUILTIN_TYPES = array( 'text', 'email', 'tel', 'textarea', 'checkbox' );

	/** Field types a merchant may choose for a custom field. */
	const CUSTOM_TYPES = array( 'text', 'email', 'tel', 'textarea', 'checkbox' );

	/**
	 * Built-in address fields managed by the builder, keyed by group.
	 *
	 * @return array{billing: array, shipping: array}
	 */
	public static function default_fields() {
		$fields = array();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( self::address_definitions() as $suffix => $definition ) {
				$fields[ $group ][ $group . '_' . $suffix ] = $definition;
			}
		}
		return $fields;
	}

	/**
	 * Built-in address field definitions without a group prefix.
	 *
	 * @return array
	 */
	private static function address_definitions() {
		return array(
			'first_name' => array( 'type' => 'text', 'label' => __( 'First name', 'souq' ), 'placeholder' => __( 'First name', 'souq' ), 'required' => true, 'order' => 10, 'autocomplete' => 'given-name' ),
			'last_name'  => array( 'type' => 'text', 'label' => __( 'Last name', 'souq' ), 'placeholder' => __( 'Last name', 'souq' ), 'required' => true, 'order' => 20, 'autocomplete' => 'family-name' ),
			'company'    => array( 'type' => 'text', 'label' => __( 'Company name', 'souq' ), 'placeholder' => __( 'Company name', 'souq' ), 'required' => false, 'order' => 25, 'autocomplete' => 'organization' ),
			'country'    => array( 'type' => 'country', 'label' => __( 'Country / Region', 'souq' ), 'placeholder' => '', 'required' => true, 'order' => 30, 'autocomplete' => 'country' ),
			'state'      => array( 'type' => 'state', 'label' => __( 'District', 'souq' ), 'placeholder' => __( 'Select a district', 'souq' ), 'required' => true, 'order' => 40, 'autocomplete' => 'address-level1' ),
			'address_1'  => array( 'type' => 'textarea', 'label' => __( 'Address', 'souq' ), 'placeholder' => __( 'Enter your address', 'souq' ), 'required' => true, 'order' => 50, 'autocomplete' => 'address-line1' ),
			'address_2'  => array( 'type' => 'text', 'label' => __( 'Apartment, suite, etc.', 'souq' ), 'placeholder' => __( 'Apartment, suite, unit, etc.', 'souq' ), 'required' => false, 'order' => 55, 'autocomplete' => 'address-line2' ),
			'city'       => array( 'type' => 'text', 'label' => __( 'City', 'souq' ), 'placeholder' => __( 'City', 'souq' ), 'required' => true, 'order' => 60, 'autocomplete' => 'address-level2' ),
			'postcode'   => array( 'type' => 'text', 'label' => __( 'Postal code', 'souq' ), 'placeholder' => __( 'Postal code', 'souq' ), 'required' => false, 'order' => 70, 'autocomplete' => 'postal-code' ),
			'phone'      => array( 'type' => 'tel', 'label' => __( 'Phone', 'souq' ), 'placeholder' => __( 'Your phone number', 'souq' ), 'required' => true, 'order' => 80, 'autocomplete' => 'tel' ),
			'email'      => array( 'type' => 'email', 'label' => __( 'Email', 'souq' ), 'placeholder' => __( 'your-email@example.com', 'souq' ), 'required' => true, 'order' => 90, 'autocomplete' => 'email' ),
		);
	}

	/**
	 * Built-in field IDs for a group (or both groups).
	 *
	 * @param string $group billing|shipping, or '' for both.
	 * @return string[]
	 */
	public static function builtin_ids( $group = '' ) {
		$defaults = self::default_fields();
		if ( '' === $group ) {
			return array_merge( array_keys( $defaults['billing'] ), array_keys( $defaults['shipping'] ) );
		}
		return isset( $defaults[ $group ] ) ? array_keys( $defaults[ $group ] ) : array();
	}

	/**
	 * Country and district: never removable, because WooCommerce needs them
	 * to match shipping zones and taxes.
	 *
	 * @param string $field_id Prefixed field ID.
	 * @return bool
	 */
	public static function is_locked_field( $field_id ) {
		return (bool) preg_match( '/^(billing|shipping)_(country|state)$/', $field_id );
	}

	/**
	 * Whether a custom field ID (unprefixed, as stored) is well formed.
	 *
	 * @param string $field_id Field ID.
	 * @return bool
	 */
	public static function is_custom_id( $field_id ) {
		return (bool) preg_match( '/^souq_custom_[0-9]+$/', $field_id );
	}

	/**
	 * Whether a checkout field key (prefixed) is one the builder manages.
	 *
	 * @param string $key   Checkout field key, e.g. billing_city or billing_souq_custom_1.
	 * @param string $group billing|shipping.
	 * @return bool
	 */
	public static function is_managed_field( $key, $group ) {
		if ( in_array( $key, self::builtin_ids( $group ), true ) ) {
			return true;
		}
		return 0 === strpos( $key, $group . '_' ) && self::is_custom_id( substr( $key, strlen( $group ) + 1 ) );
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

		// Address filters run for checkout and for My Account address forms.
		add_filter( 'woocommerce_billing_fields', array( $this, 'customize_billing_fields' ), 99 );
		add_filter( 'woocommerce_shipping_fields', array( $this, 'customize_shipping_fields' ), 99 );
		// Custom fields are checkout-only.
		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_custom_checkout_fields' ), 99 );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'customize_country_locale' ), 99 );
		add_filter( 'woocommerce_get_country_locale_default', array( $this, 'customize_default_country_locale' ), 99 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_custom_checkout_fields' ), 20, 2 );
		add_filter( 'woocommerce_admin_billing_fields', array( $this, 'add_admin_billing_custom_fields' ), 20, 3 );
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'add_admin_shipping_custom_fields' ), 20, 3 );
		// Custom fields (and the shipping email) are shown inside the billing
		// or shipping address they belong to: order preview, order screen,
		// thank-you page, My Account and emails all use these addresses.
		add_filter( 'woocommerce_order_get_formatted_billing_address', array( $this, 'append_billing_details' ), 20, 3 );
		add_filter( 'woocommerce_order_get_formatted_shipping_address', array( $this, 'append_shipping_details' ), 20, 3 );
	}

	/**
	 * Get the stored checkout configuration, normalised and migrated.
	 *
	 * @return array{fields: array, deleted_fields: string[], version: int}
	 */
	public static function get_config() {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$fields = isset( $stored['fields'] ) && is_array( $stored['fields'] ) ? $stored['fields'] : array();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$fields[ $group ] = isset( $fields[ $group ] ) && is_array( $fields[ $group ] ) ? $fields[ $group ] : array();
		}

		$deleted = isset( $stored['deleted_fields'] ) && is_array( $stored['deleted_fields'] ) ? $stored['deleted_fields'] : array();
		$deleted = array_filter( $deleted, 'is_string' );

		if ( (int) ( $stored['version'] ?? 1 ) < 2 ) {
			// Before version 2 these were always hidden; keep them off until
			// the merchant adds them back from the builder.
			$deleted = array_merge( $deleted, array( 'billing_company', 'billing_address_2', 'shipping_company', 'shipping_address_2' ) );
		}

		// "Keep billing fields same as shipping": billing is a copy of the
		// shipping setup (fields, removed fields and custom fields).
		$same_as_shipping = ! empty( $stored[ self::SAME_AS_SHIPPING ] );
		if ( $same_as_shipping ) {
			$fields['billing'] = self::mirror_shipping_fields( $fields['shipping'] );
			$deleted           = self::mirror_shipping_deleted( $deleted );
		}

		// Only built-in, removable fields can be "deleted". This also drops
		// legacy entries such as "_mirror_billing" or "billing:souq_custom_1".
		$builtin = self::builtin_ids();
		$deleted = array_values(
			array_unique(
				array_filter(
					$deleted,
					static function ( $id ) use ( $builtin ) {
						return in_array( $id, $builtin, true ) && ! self::is_locked_field( $id );
					}
				)
			)
		);

		// District keeps WooCommerce's own type and is always required.
		$state_default = self::address_definitions()['state'];
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$id   = $group . '_state';
			$cfg  = isset( $fields[ $group ][ $id ] ) && is_array( $fields[ $group ][ $id ] ) ? $fields[ $group ][ $id ] : array();
			$cfg['type']     = 'state';
			$cfg['required'] = true;
			$fields[ $group ][ $id ] = $cfg + array(
				'label'       => $state_default['label'],
				'placeholder' => $state_default['placeholder'],
				'order'       => $state_default['order'],
			);
		}

		return array(
			'fields'                 => $fields,
			'deleted_fields'         => $deleted,
			'version'                => self::CONFIG_VERSION,
			self::SAME_AS_SHIPPING   => $same_as_shipping,
		);
	}

	/**
	 * Whether the builder's "Keep billing fields same as shipping" is on.
	 *
	 * @param array $config Optional config from get_config().
	 * @return bool
	 */
	public static function billing_same_as_shipping( $config = null ) {
		$config = null === $config ? self::get_config() : $config;
		return ! empty( $config[ self::SAME_AS_SHIPPING ] );
	}

	/**
	 * Billing field settings copied from the shipping ones: shipping_X
	 * becomes billing_X; custom fields keep their ID.
	 *
	 * @param array $shipping Shipping field settings keyed by field ID.
	 * @return array
	 */
	public static function mirror_shipping_fields( $shipping ) {
		$billing = array();
		foreach ( (array) $shipping as $field_id => $cfg ) {
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			if ( self::is_custom_id( $field_id ) ) {
				$billing[ $field_id ] = $cfg;
			} elseif ( 0 === strpos( $field_id, 'shipping_' ) ) {
				$billing[ 'billing_' . substr( $field_id, 9 ) ] = $cfg;
			}
		}
		return $billing;
	}

	/**
	 * Removed fields with billing's replaced by a copy of shipping's.
	 *
	 * @param string[] $deleted Removed built-in field IDs.
	 * @return string[]
	 */
	public static function mirror_shipping_deleted( $deleted ) {
		$out = array();
		foreach ( (array) $deleted as $id ) {
			if ( 0 === strpos( $id, 'shipping_' ) ) {
				$out[] = $id;
				$out[] = 'billing_' . substr( $id, 9 );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a built-in field has been removed in the builder.
	 *
	 * @param string $field_id Prefixed field ID.
	 * @param array  $config   Optional config from get_config().
	 * @return bool
	 */
	public static function is_removed( $field_id, $config = null ) {
		$config = null === $config ? self::get_config() : $config;
		return in_array( $field_id, $config['deleted_fields'], true );
	}

	/**
	 * Resolve a safe field type for a built-in or custom field.
	 *
	 * @param string $field_id Prefixed checkout key or stored ID.
	 * @param string $type     Requested type.
	 * @return string
	 */
	public static function sanitize_field_type( $field_id, $type ) {
		if ( preg_match( '/(^|_)(country|state)$/', $field_id, $match ) ) {
			return $match[2];
		}
		$type    = sanitize_key( (string) $type );
		$allowed = false !== strpos( $field_id, 'souq_custom_' ) ? self::CUSTOM_TYPES : self::BUILTIN_TYPES;
		return in_array( $type, $allowed, true ) ? $type : 'text';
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
			if ( ! is_array( $locale ) ) {
				continue;
			}
			foreach ( $requirements as $field => $required ) {
				if ( isset( $locale[ $field ] ) ) {
					$locale[ $field ]['required'] = $required;
				}
			}
			$locale = self::without_locale_priorities( $locale );
		}
		unset( $locale );

		return $locales;
	}

	/**
	 * Remove locale settings that would undo the builder in the browser.
	 *
	 * WooCommerce's address-i18n.js applies the locale whenever the country
	 * loads or changes: it re-sorts fields by priority and rewrites labels
	 * and placeholders. Priorities are always dropped (the server renders the
	 * builder's order, per group). Labels and placeholders come from the
	 * builder too, except country and district, which keep the locale's
	 * country wording unless the builder sets its own. Required states can't differ per group in the shared
	 * locale; the checkout script restores them (assets/js/checkout-address.js).
	 *
	 * @param array $locale Locale fields.
	 * @return array
	 */
	private static function without_locale_priorities( $locale ) {
		static $custom = null;
		if ( null === $custom ) {
			$custom = array(
				'label'       => array(),
				'placeholder' => array(),
			);
			$config = self::get_config();
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				foreach ( $config['fields'][ $group ] as $field_id => $cfg ) {
					if ( ! is_array( $cfg ) || ! preg_match( '/^' . $group . '_(.+)$/', $field_id, $match ) ) {
						continue;
					}
					if ( isset( $cfg['label'] ) && '' !== $cfg['label'] ) {
						$custom['label'][ $match[1] ] = true;
					}
					if ( isset( $cfg['placeholder'] ) ) {
						$custom['placeholder'][ $match[1] ] = true;
					}
				}
			}
		}

		foreach ( $locale as $field => $settings ) {
			if ( ! is_array( $settings ) ) {
				continue;
			}
			unset( $locale[ $field ]['priority'] );
			$locale_worded = in_array( $field, array( 'country', 'state' ), true );
			if ( ! $locale_worded || isset( $custom['label'][ $field ] ) ) {
				unset( $locale[ $field ]['label'] );
			}
			if ( ! $locale_worded || isset( $custom['placeholder'][ $field ] ) ) {
				unset( $locale[ $field ]['placeholder'] );
			}
		}
		return $locale;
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

		return self::without_locale_priorities( $fields );
	}

	/**
	 * Required states for locale-driven address fields.
	 *
	 * WooCommerce's locale is shared by billing and shipping, so one value
	 * per field: the shipping setting wins, as shipping is the main form.
	 *
	 * @return array<string, bool>
	 */
	private function get_address_field_requirements() {
		$locale_keys  = array( 'country', 'state', 'address_1', 'address_2', 'city', 'postcode', 'company' );
		$config       = self::get_config();
		$requirements = array();

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( $locale_keys as $suffix ) {
				$cfg = $config['fields'][ $group ][ $group . '_' . $suffix ] ?? null;
				if ( is_array( $cfg ) && array_key_exists( 'required', $cfg ) ) {
					$requirements[ $suffix ] = (bool) $cfg['required'];
				}
			}
		}

		return $requirements;
	}

	public function customize_billing_fields( $fields ) {
		return $this->customize_group_fields( (array) $fields, 'billing' );
	}

	public function customize_shipping_fields( $fields ) {
		return $this->customize_group_fields( (array) $fields, 'shipping' );
	}

	/**
	 * Apply the builder to one address group.
	 *
	 * @param array  $fields WooCommerce fields for the group.
	 * @param string $group  billing|shipping.
	 * @return array
	 */
	private function customize_group_fields( $fields, $group ) {
		$config      = self::get_config();
		$definitions = self::default_fields()[ $group ];
		$group_cfg   = $config['fields'][ $group ];
		$out         = array();

		// Fields added by WooCommerce extensions pass through untouched.
		foreach ( $fields as $key => $field ) {
			if ( ! isset( $definitions[ $key ] ) ) {
				$out[ $key ] = $field;
			}
		}

		foreach ( $definitions as $key => $definition ) {
			if ( self::is_removed( $key, $config ) ) {
				continue;
			}
			$base        = isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) ? $fields[ $key ] : self::field_from_definition( $key, $definition );
			$cfg         = isset( $group_cfg[ $key ] ) && is_array( $group_cfg[ $key ] ) ? $group_cfg[ $key ] : array();
			$out[ $key ] = $this->apply_field_config( $base, $key, $cfg, $definition );
		}

		return self::sort_by_priority( $out );
	}

	/**
	 * Add the merchant's custom fields to the checkout (not to My Account).
	 *
	 * @param array $fields WooCommerce checkout fields.
	 * @return array
	 */
	public function add_custom_checkout_fields( $fields ) {
		$config = self::get_config();

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( ! isset( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
				continue;
			}
			foreach ( $config['fields'][ $group ] as $field_id => $cfg ) {
				if ( ! self::is_custom_id( $field_id ) || ! is_array( $cfg ) || empty( $cfg['enabled'] ) ) {
					continue;
				}
				$key = $group . '_' . $field_id;
				$fields[ $group ][ $key ] = $this->apply_field_config(
					array(
						'type'     => 'text',
						'label'    => '',
						'required' => false,
						'class'    => array( 'form-row-wide' ),
					),
					$key,
					$cfg,
					array( 'order' => 999 )
				);
			}
			$fields[ $group ] = self::sort_by_priority( $fields[ $group ] );
		}

		return $fields;
	}

	/**
	 * Build a WooCommerce field array for a built-in field WooCommerce did not
	 * provide (shipping email, or one hidden in WooCommerce's own settings).
	 *
	 * @param string $key        Prefixed field key.
	 * @param array  $definition Built-in definition.
	 * @return array
	 */
	private static function field_from_definition( $key, $definition ) {
		$suffix = preg_replace( '/^(billing|shipping)_/', '', $key );
		$field  = array(
			'type'         => $definition['type'],
			'label'        => $definition['label'],
			'placeholder'  => $definition['placeholder'],
			'required'     => $definition['required'],
			'class'        => array( 'form-row-wide' ),
			'autocomplete' => $definition['autocomplete'],
			'priority'     => $definition['order'],
		);
		if ( in_array( $suffix, array( 'country', 'state', 'address_1', 'address_2', 'city', 'postcode' ), true ) ) {
			$field['class'][] = 'address-field';
		}
		if ( 'email' === $suffix ) {
			$field['validate'] = array( 'email' );
		} elseif ( 'phone' === $suffix ) {
			$field['validate'] = array( 'phone' );
		} elseif ( 'postcode' === $suffix ) {
			$field['validate'] = array( 'postcode' );
		} elseif ( 'state' === $suffix ) {
			$field['validate'] = array( 'state' );
		}
		return $field;
	}

	/**
	 * Apply the merchant's settings to one field.
	 *
	 * @param array  $field      WooCommerce field.
	 * @param string $key        Prefixed field key.
	 * @param array  $cfg        Stored settings.
	 * @param array  $definition Built-in definition (or defaults for custom fields).
	 * @return array
	 */
	private function apply_field_config( $field, $key, $cfg, $definition ) {
		// Without a saved value the builder's default applies, so checkout
		// shows what the builder shows. Country and district keep
		// WooCommerce's country-specific wording unless the merchant set one.
		$use_defaults = ! self::is_locked_field( $key );

		if ( isset( $cfg['label'] ) && '' !== $cfg['label'] ) {
			$field['label'] = $cfg['label'];
		} elseif ( $use_defaults && isset( $definition['label'] ) ) {
			$field['label'] = $definition['label'];
		}
		if ( isset( $cfg['placeholder'] ) ) {
			$field['placeholder'] = $cfg['placeholder'];
		} elseif ( $use_defaults && isset( $definition['placeholder'] ) ) {
			$field['placeholder'] = $definition['placeholder'];
		}
		// Without a saved choice, the builder's default applies, so the
		// checkout matches what the builder shows.
		if ( array_key_exists( 'required', $cfg ) ) {
			$field['required'] = (bool) $cfg['required'];
		} elseif ( array_key_exists( 'required', $definition ) ) {
			$field['required'] = (bool) $definition['required'];
		}
		if ( isset( $cfg['type'] ) ) {
			$field['type'] = self::sanitize_field_type( $key, $cfg['type'] );
		}
		if ( self::is_locked_field( $key ) ) {
			$field['type'] = preg_replace( '/^(billing|shipping)_/', '', $key );
		}
		if ( 'checkbox' === ( $field['type'] ?? '' ) ) {
			$field['unchecked_value'] = '';
		}
		// CSS classes are deliberately left alone: WooCommerce's checkout.js
		// keys off them (e.g. `.address-field` refreshes shipping rates).
		$field['priority'] = isset( $cfg['order'] ) ? (int) $cfg['order'] : (int) ( $definition['order'] ?? ( $field['priority'] ?? 999 ) );

		return $field;
	}

	/**
	 * Sort fields by priority, keeping the order of equal priorities.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	private static function sort_by_priority( $fields ) {
		uasort(
			$fields,
			static function ( $a, $b ) {
				return ( (int) ( $a['priority'] ?? 999 ) ) <=> ( (int) ( $b['priority'] ?? 999 ) );
			}
		);
		return $fields;
	}

	/**
	 * Whether a custom field is active.
	 *
	 * @param array  $config   Config from get_config().
	 * @param string $group    billing|shipping.
	 * @param string $field_id Custom field ID.
	 * @return bool
	 */
	private function is_custom_field_active( $config, $group, $field_id ) {
		$cfg = $config['fields'][ $group ][ $field_id ] ?? null;
		return self::is_custom_id( $field_id ) && is_array( $cfg ) && ! empty( $cfg['enabled'] );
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
				if ( ! $this->is_custom_field_active( $config, $group, $field_id ) ) {
					continue;
				}

				$checkout_field_id = $group . '_' . $field_id;
				if ( ! array_key_exists( $checkout_field_id, $data ) || ! is_scalar( $data[ $checkout_field_id ] ) ) {
					continue;
				}

				$type  = self::sanitize_field_type( $checkout_field_id, $field_cfg['type'] ?? 'text' );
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
		// WooCommerce has no shipping email of its own; the checkout stores
		// it as _shipping_email order meta. Editable here; displayed inside
		// the formatted shipping address (append_shipping_details()).
		if ( ! isset( $fields['email'] ) ) {
			$fields['email'] = array(
				'label' => __( 'Email address', 'souq' ),
				'show'  => false,
			);
		}
		return $this->add_admin_custom_fields( $fields, $order, 'shipping' );
	}

	/**
	 * Add billing custom fields to the order's formatted billing address.
	 *
	 * @param string    $address     Formatted address HTML (lines joined by <br/>).
	 * @param array     $raw_address Address parts.
	 * @param \WC_Order $order       Order.
	 * @return string
	 */
	public function append_billing_details( $address, $raw_address, $order ) {
		return $this->append_address_details( $address, $raw_address, $order, 'billing' );
	}

	/**
	 * Add shipping custom fields, and the shipping email when it differs
	 * from the billing one, to the order's formatted shipping address.
	 *
	 * @param string    $address     Formatted address HTML (lines joined by <br/>).
	 * @param array     $raw_address Address parts.
	 * @param \WC_Order $order       Order.
	 * @return string
	 */
	public function append_shipping_details( $address, $raw_address, $order ) {
		return $this->append_address_details( $address, $raw_address, $order, 'shipping' );
	}

	/**
	 * Append "Label: value" lines for one address group.
	 *
	 * WooCommerce escapes the address parts and joins them with <br/>, and
	 * plain-text emails turn <br/> into new lines, so the extra lines follow
	 * the same format.
	 *
	 * @param string    $address     Formatted address.
	 * @param array     $raw_address Address parts.
	 * @param \WC_Order $order       Order.
	 * @param string    $group       billing|shipping.
	 * @return string
	 */
	private function append_address_details( $address, $raw_address, $order, $group ) {
		// No address of this kind on the order: WooCommerce returned its
		// "N/A"-style placeholder, which must stay as it is.
		if ( ! $order instanceof \WC_Order || ! is_array( $raw_address ) || ! array_filter( array_map( 'strval', $raw_address ) ) ) {
			return $address;
		}

		$lines = array();

		if ( 'shipping' === $group ) {
			$email = (string) $order->get_meta( '_shipping_email', true );
			if ( '' !== $email && strtolower( $email ) !== strtolower( (string) $order->get_billing_email() ) ) {
				$lines[] = esc_html__( 'Email', 'souq' ) . ': ' . esc_html( $email );
			}
		}

		foreach ( $this->get_custom_order_fields( $order ) as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['group'], $field['label'], $field['value'] ) || $group !== $field['group'] || '' === (string) $field['value'] ) {
				continue;
			}
			$lines[] = esc_html( $field['label'] ) . ': ' . nl2br( esc_html( $field['value'] ), false );
		}

		if ( empty( $lines ) ) {
			return $address;
		}

		return ( '' !== (string) $address ? $address . '<br/>' : '' ) . implode( '<br/>', $lines );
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
				// Displayed inside the formatted address; editable here.
				'show'            => false,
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
}

/**
 * Unique access to Souq\Checkout_Customizer.
 *
 * @return \Souq\Checkout_Customizer
 */
function souq_checkout_customizer() {
	return \Souq\Checkout_Customizer::instance();
}
