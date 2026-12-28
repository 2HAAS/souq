<?php
/**
 * Souq admin menu: top-level "Souq" page with Setup, Settings, Checkout, and
 * Pre-Order subpages.
 *
 * Provides a central place to:
 *  * Verify the store setup (WooCommerce active, theme active, permalinks,
 *    shipping zone, payment methods).
 *  * Open the theme Customizer / Souq theme options with one click.
 *  * Configure checkout form field visibility, ordering and required/optional
 *    state (see class-souq-checkout-customizer.php).
 *
 * All output is escaped; all write paths are nonce + capability protected.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin
 */
class Admin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 25 );
		// Fires just before WordPress refuses an admin page that no longer
		// exists, which is exactly when an old bookmark is opened.
		add_action( 'admin_page_access_denied', array( $this, 'redirect_retired_pages' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_souq_save_checkout', array( $this, 'save_checkout_builder' ) );
	}

	/**
	 * Save the Checkout Form Builder, then redirect back to it.
	 *
	 * Runs on admin-post.php rather than while the page renders, so reloading
	 * the page after a save does not submit the form a second time.
	 */
	public function save_checkout_builder() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit the checkout form.', 'souq' ), 403 );
		}
		check_admin_referer( 'souq_checkout_save', 'souq_checkout_nonce' );

		// wp_unslash: WordPress magic-quotes $_POST, so without it every
		// save adds backslashes to labels such as "Driver\'s note".
		$posted_fields = isset( $_POST['souq_checkout'] ) && is_array( $_POST['souq_checkout'] )
			? wp_unslash( $_POST['souq_checkout'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field in sanitize_checkout_config().
			: array();
		$posted_deleted = isset( $_POST['souq_checkout_deleted'] )
			? wp_unslash( (array) $_POST['souq_checkout_deleted'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize_deleted_checkout_fields().
			: array();

		$fields  = $this->sanitize_checkout_config( $posted_fields );
		$deleted = $this->sanitize_deleted_checkout_fields( $posted_deleted );
		$same    = ! empty( $_POST['souq_checkout_billing_same'] );

		// Billing is saved as a copy of shipping, so unticking the box later
		// starts billing from the same fields.
		if ( $same ) {
			$fields['billing'] = \Souq\Checkout_Customizer::mirror_shipping_fields( $fields['shipping'] );
			$deleted           = \Souq\Checkout_Customizer::mirror_shipping_deleted( $deleted );
		}

		update_option(
			\Souq\Checkout_Customizer::OPTION_KEY,
			array(
				'version'                                     => \Souq\Checkout_Customizer::CONFIG_VERSION,
				'fields'                                      => $fields,
				'deleted_fields'                              => $deleted,
				\Souq\Checkout_Customizer::SAME_AS_SHIPPING => $same,
			)
		);

		wp_safe_redirect( add_query_arg( 'souq-saved', '1', admin_url( 'admin.php?page=souq-checkout' ) ) );
		exit;
	}

	/**
	 * Add the top-level Souq menu and its subpages.
	 *
	 * The top-level item opens the setup checklist. Its first submenu entry
	 * shares the "souq" slug, so WordPress lists it as "Setup" rather than
	 * repeating "Souq".
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Store Setup', 'souq' ),
			__( 'Souq', 'souq' ),
			'manage_options',
			'souq',
			array( $this, 'render_setup' ),
			'dashicons-store',
			55
		);

		add_submenu_page(
			'souq',
			__( 'Store Setup', 'souq' ),
			__( 'Setup', 'souq' ),
			'manage_options',
			'souq',
			array( $this, 'render_setup' )
		);

		add_submenu_page(
			'souq',
			__( 'Settings', 'souq' ),
			__( 'Settings', 'souq' ),
			'manage_options',
			'souq-settings',
			array( $this, 'render_settings' )
		);

		add_submenu_page(
			'souq',
			__( 'Checkout Form', 'souq' ),
			__( 'Checkout Form', 'souq' ),
			'manage_options',
			'souq-checkout',
			array( $this, 'render_checkout_builder' )
		);

		add_submenu_page(
			'souq',
			__( 'Order Pages', 'souq' ),
			__( 'Order Pages', 'souq' ),
			'manage_options',
			\Souq\Order_Pages::PAGE_SLUG,
			array( \Souq\Order_Pages::instance(), 'render_panel' )
		);

		add_submenu_page(
			'souq',
			__( 'Pre-Order', 'souq' ),
			__( 'Pre-Order', 'souq' ),
			'manage_options',
			'souq-pre-order',
			array( $this, 'render_pre_order_settings' )
		);

		// Load page-specific assets.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Send old bookmarks to where those pages live now: the Setup checklist
	 * was souq-setup, and Storefront Setup was under Appearance.
	 */
	public function redirect_retired_pages() {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'admin.php' === $pagenow && 'souq-setup' === $page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=souq' ) );
			exit;
		}
		if ( 'themes.php' === $pagenow && 'souq-storefront-setup' === $page ) {
			// Keep the result flags the old page used.
			$args = array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'souq-setup', 'souq-templates' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( add_query_arg( array_map( 'sanitize_key', $args ), admin_url( 'admin.php?page=souq-settings' ) ) );
			exit;
		}
	}

	/**
	 * Register settings used by the Settings page.
	 */
	public function register_settings() {
		$this->register_pre_order_settings();
	}

	/**
	 * Register Souq pre-order settings.
	 */
	private function register_pre_order_settings() {
		$string_options = array(
			'souq_pre_order_add_to_cart_label'       => array( 'sanitize_callback' => 'sanitize_text_field' ),
			'souq_pre_order_availability_label' => array( 'sanitize_callback' => array( $this, 'sanitize_pre_order_availability_label' ) ),
			'souq_pre_order_no_date_label'              => array( 'sanitize_callback' => 'sanitize_textarea_field' ),
		);

		foreach ( $string_options as $option_name => $args ) {
			register_setting(
				'souq_pre_order_settings',
				$option_name,
				array(
					'type'              => 'string',
					'sanitize_callback' => $args['sanitize_callback'],
					'show_in_rest'      => false,
				)
			);
		}

		$toggle_options = array(
			'souq_pre_order_enabled',
			'souq_pre_order_auto_end',
			'souq_pre_order_show_regular_price',
			'souq_pre_order_show_availability_in_shop',
		);

		foreach ( $toggle_options as $option_name ) {
			register_setting(
				'souq_pre_order_settings',
				$option_name,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_pre_order_toggle' ),
					'show_in_rest'      => false,
				)
			);
		}
	}

	/**
	 * Restrict Souq toggle settings to supported values.
	 *
	 * @param mixed  $value    Submitted value.
	 * @param string $option   Option name.
	 * @param mixed  $original Original submitted value.
	 * @return string
	 */
	public function sanitize_pre_order_toggle( $value, $option = '', $original = null ) {
		unset( $original );
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( in_array( $value, array( 'yes', 'no' ), true ) ) {
			return $value;
		}

		add_settings_error(
			'souq_pre_order_settings',
			'invalid_pre_order_toggle',
			__( 'Choose either Yes or No for each pre-order option.', 'souq' ),
			'error'
		);

		return get_option( $option, 'yes' );
	}

	/**
	 * Sanitize the availability label while retaining supported placeholders.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_pre_order_availability_label( $value ) {
		$value = sanitize_textarea_field( $value );
		return str_replace(
			array( '{date}', '{time}' ),
			array( '{availability_date}', '{availability_time}' ),
			$value
		);
	}

	/**
	 * Enqueue admin assets for Souq pages only.
	 */
	public function enqueue_assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_souq', 'souq_page_souq-settings', 'souq_page_souq-checkout', 'souq_page_souq-order-pages', 'souq_page_souq-pre-order' ), true ) ) {
			return;
		}

		$admin_css = SOUQ_DIR . '/assets/css/admin.css';
		wp_enqueue_style(
			'souq-admin',
			SOUQ_URI . '/assets/css/admin.css',
			array( 'dashicons' ),
			file_exists( $admin_css ) ? (string) filemtime( $admin_css ) : SOUQ_VERSION
		);

		if ( 'souq_page_souq-checkout' === $screen->id ) {
			$builder_js = SOUQ_DIR . '/assets/js/admin-checkout-builder.js';
			wp_enqueue_script(
				'souq-checkout-builder',
				SOUQ_URI . '/assets/js/admin-checkout-builder.js',
				array( 'wp-a11y' ),
				file_exists( $builder_js ) ? (string) filemtime( $builder_js ) : SOUQ_VERSION,
				true
			);
			wp_localize_script(
				'souq-checkout-builder',
				'souqCheckoutBuilder',
				array(
					/* translators: %d: new position number. */
					'moved'   => __( 'Moved to position %d.', 'souq' ),
					/* translators: %s: field label. */
					'removed' => __( '%s removed from checkout. Add it back from the removed fields below the list.', 'souq' ),
					/* translators: %s: field label. */
					'added'     => __( '%s added back to checkout.', 'souq' ),
					'mirrorOn'  => __( 'Billing fields now copy the shipping fields.', 'souq' ),
					'mirrorOff' => __( 'Billing fields can now be edited on their own.', 'souq' ),
				)
			);
		}
	}

	/**
	 * Setup checklist page.
	 */
	public function render_setup() {
		$setup = $this->get_setup_status();
		?>
		<div class="wrap souq-admin-setup">
			<h1><?php esc_html_e( 'Store Setup', 'souq' ); ?></h1>
			<p><?php esc_html_e( 'Verify the essentials before you start selling.', 'souq' ); ?></p>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Requirement', 'souq' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'souq' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What to do', 'souq' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $setup as $check ) : ?>
						<tr>
							<td><?php echo esc_html( $check['label'] ); ?></td>
							<td>
								<span class="souq-status souq-status--<?php echo esc_attr( $check['ok'] ? 'ok' : 'warn' ); ?>">
									<?php echo esc_html( $check['ok'] ? __( 'OK', 'souq' ) : __( 'Needs attention', 'souq' ) ); ?>
								</span>
							</td>
							<td>
								<p><?php echo esc_html( $check['message'] ); ?></p>
								<?php echo $check['action']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Settings page: theme shortcuts and the storefront setup tools
	 * (Souq\Onboarding, formerly under Appearance).
	 */
	public function render_settings() {
		?>
		<div class="wrap souq-admin-settings">
			<h1><?php esc_html_e( 'Souq Settings', 'souq' ); ?></h1>
			<p><?php esc_html_e( 'Global theme defaults. Colour, typography and layout are managed in the Theme Customizer.', 'souq' ); ?></p>

			<h2><?php esc_html_e( 'Theme settings', 'souq' ); ?></h2>
			<ul class="souq-quick-links">
				<li>
					<a class="button" href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=title_tagline' ) ); ?>">
						<?php esc_html_e( 'Site title, tagline and logo', 'souq' ); ?>
					</a>
				</li>
				<li>
					<a class="button" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>">
						<?php esc_html_e( 'Colours, fonts, header and shop layout', 'souq' ); ?>
					</a>
				</li>
				<li>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=souq-pre-order' ) ); ?>">
						<?php esc_html_e( 'Pre-order settings', 'souq' ); ?>
					</a>
				</li>
			</ul>

			<?php
			\Souq\Product_Page_Settings::instance()->render();

			if ( class_exists( '\Souq\Onboarding' ) ) {
				\Souq\Onboarding::instance()->render_panel();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render Souq's standalone pre-order settings.
	 */
	public function render_pre_order_settings() {
		?>
		<div class="wrap souq-admin-settings">
			<h1><?php esc_html_e( 'Pre-Order Settings', 'souq' ); ?></h1>
			<p><?php esc_html_e( 'Configure Souq’s built-in pre-order system. Existing product and order data is migrated to Souq storage automatically.', 'souq' ); ?></p>

			<div class="notice notice-success inline">
				<p><?php esc_html_e( 'Souq’s standalone pre-order engine manages product controls, pricing, order handling, notifications, downloads, and My Account details.', 'souq' ); ?></p>
			</div>

			<p>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>">
					<?php esc_html_e( 'Manage Products', 'souq' ); ?>
				</a>
			</p>
			<p class="description"><?php esc_html_e( 'Enable pre-orders from Product data > Pre-Order on simple products, or configure each variation in the Variations tab. WooCommerce email notifications are managed under WooCommerce > Settings > Emails.', 'souq' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'souq_pre_order_settings' ); ?>

				<h2><?php esc_html_e( 'General', 'souq' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable pre-orders', 'souq' ); ?></th>
						<td>
							<select name="souq_pre_order_enabled" id="souq_pre_order_enabled">
								<option value="yes" <?php selected( get_option( 'souq_pre_order_enabled', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'souq' ); ?></option>
								<option value="no" <?php selected( get_option( 'souq_pre_order_enabled', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'souq' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Enable or disable pre-order features on the storefront.', 'souq' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automatically end pre-order mode', 'souq' ); ?></th>
						<td>
							<select name="souq_pre_order_auto_end" id="souq_pre_order_auto_end">
								<option value="yes" <?php selected( get_option( 'souq_pre_order_auto_end', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'souq' ); ?></option>
								<option value="no" <?php selected( get_option( 'souq_pre_order_auto_end', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'souq' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'When enabled, Souq removes pre-order mode when the product availability date is reached.', 'souq' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Storefront display', 'souq' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Show regular price', 'souq' ); ?></th>
						<td>
							<select name="souq_pre_order_show_regular_price" id="souq_pre_order_show_regular_price">
								<option value="yes" <?php selected( get_option( 'souq_pre_order_show_regular_price', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes, show it crossed out', 'souq' ); ?></option>
								<option value="no" <?php selected( get_option( 'souq_pre_order_show_regular_price', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No, hide it', 'souq' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pre-order button label', 'souq' ); ?></th>
						<td>
							<input class="regular-text" type="text" name="souq_pre_order_add_to_cart_label" id="souq_pre_order_add_to_cart_label" value="<?php echo esc_attr( get_option( 'souq_pre_order_add_to_cart_label', __( 'Pre-order now', 'souq' ) ) ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Availability date text', 'souq' ); ?></th>
						<td>
							<textarea class="large-text" rows="3" name="souq_pre_order_availability_label" id="souq_pre_order_availability_label"><?php echo esc_textarea( get_option( 'souq_pre_order_availability_label', __( 'Available on: {availability_date} at {availability_time}', 'souq' ) ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Use {availability_date} and {availability_time} where the date and time should appear.', 'souq' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show availability text in the shop', 'souq' ); ?></th>
						<td>
							<select name="souq_pre_order_show_availability_in_shop" id="souq_pre_order_show_availability_in_shop">
								<option value="yes" <?php selected( get_option( 'souq_pre_order_show_availability_in_shop', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'souq' ); ?></option>
								<option value="no" <?php selected( get_option( 'souq_pre_order_show_availability_in_shop', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'souq' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'No-date message', 'souq' ); ?></th>
						<td>
							<textarea class="large-text" rows="3" name="souq_pre_order_no_date_label" id="souq_pre_order_no_date_label"><?php echo esc_textarea( get_option( 'souq_pre_order_no_date_label', __( 'Pre-order now, ships when ready.', 'souq' ) ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Souq displays this message when a pre-order has no availability date.', 'souq' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Build the setup status array.
	 *
	 * @return array<int, array{label:string, ok:bool, message:string, action:string}>
	 */
	private function get_setup_status() {
		$checks = array();

		$woocommerce_active = class_exists( '\WooCommerce' );
		$checks[] = array(
			'label' => __( 'WooCommerce is active', 'souq' ),
			'ok'    => $woocommerce_active,
			'message' => $woocommerce_active
				? __( 'WooCommerce is active; store settings and checkout features are available.', 'souq' )
				: __( 'Install and activate WooCommerce to enable the store and checkout features.', 'souq' ),
			'action' => $woocommerce_active
				? sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), __( 'View plugins', 'souq' ) )
				: sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugin-install.php?s=woocommerce' ) ), __( 'Install WooCommerce', 'souq' ) ),
		);

		$parent_theme      = wp_get_theme( get_template() );
		$parent_theme_name = $parent_theme->get( 'Name' );
		$souq_active       = 'souq' === strtolower( (string) $parent_theme->get( 'TextDomain' ) )
			|| 'souq' === strtolower( (string) $parent_theme_name );
		$checks[] = array(
			'label' => __( 'Souq theme is active', 'souq' ),
			'ok'    => $souq_active,
			'message' => $souq_active
				? __( 'Souq is active. Child themes using Souq as their parent are supported.', 'souq' )
				: sprintf(
					/* translators: %s: active parent theme name. */
					__( 'WordPress reports "%s" as the active parent theme, not Souq. Activate Souq or set it as the parent theme.', 'souq' ),
					$parent_theme_name ? $parent_theme_name : $parent_theme->get_stylesheet()
				),
			'action' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'themes.php' ) ), __( 'Manage themes', 'souq' ) ),
		);

		$permalinks_flushed = get_option( 'permalink_structure' ) !== '';
		$checks[] = array(
			'label' => __( 'Permalinks are flushed', 'souq' ),
			'ok'    => $permalinks_flushed,
			'message' => $permalinks_flushed
				? __( 'Pretty permalinks are enabled.', 'souq' )
				: __( 'Choose a permalink structure and save it to refresh WordPress rewrite rules.', 'souq' ),
			'action' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-permalink.php' ) ), __( 'Open Permalink Settings', 'souq' ) ),
		);

		$zones = class_exists( '\WC_Shipping_Zones' ) ? \WC_Shipping_Zones::get_zones() : array();
		$shipping_configured = count( $zones ) > 0;
		$checks[] = array(
			'label' => __( 'Shipping zones configured', 'souq' ),
			'ok'    => $shipping_configured,
			'message' => $shipping_configured
				? __( 'At least one shipping zone is configured.', 'souq' )
				: __( 'Add a shipping zone and at least one shipping method if you deliver physical products.', 'souq' ),
			'action' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ), __( 'Configure shipping', 'souq' ) ),
		);

		$gateways = class_exists( '\WC_Payment_Gateways' )
			? \WC_Payment_Gateways::instance()->payment_gateways()
			: array();
		$enabled_gateways = array_filter(
			$gateways,
			function ( $gateway ) {
				return isset( $gateway->enabled ) && 'yes' === $gateway->enabled;
			}
		);
		$checks[] = array(
			'label' => __( 'Payment methods enabled', 'souq' ),
			'ok'    => count( $enabled_gateways ) > 0,
			'message' => count( $enabled_gateways ) > 0
				? __( 'At least one payment method is enabled.', 'souq' )
				: __( 'Enable a payment method so customers can pay for their orders.', 'souq' ),
			'action' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ), __( 'Configure payments', 'souq' ) ),
		);

		$checks[] = array_merge(
			array( 'label' => __( 'Checkout page setup', 'souq' ) ),
			$this->get_checkout_page_status()
		);

		return $checks;
	}

	/**
	 * Check the assigned checkout page's layout and native checkout blocks.
	 *
	 * @return array{ok:bool,message:string,action:string}
	 */
	private function get_checkout_page_status() {
		$checkout_page_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$checkout_page    = $checkout_page_id > 0 ? get_post( $checkout_page_id ) : null;

		if ( ! $checkout_page ) {
			return array(
				'ok'      => false,
				'message' => __( 'No checkout page is assigned. Assign one in WooCommerce settings before testing the builder.', 'souq' ),
				'action'  => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced' ) ), __( 'Open WooCommerce settings', 'souq' ) ),
			);
		}

		$edit_url = $this->get_checkout_page_edit_url();
		if ( has_block( 'woocommerce/checkout', $checkout_page ) ) {
			$required_blocks = array(
				'woocommerce/checkout-shipping-methods-block' => __( 'Shipping Options', 'souq' ),
				'woocommerce/checkout-payment-block'          => __( 'Payment Options', 'souq' ),
				'woocommerce/checkout-order-note-block'       => __( 'Order Note', 'souq' ),
			);
			$missing_blocks = array();

			foreach ( $required_blocks as $block_name => $block_label ) {
				if ( ! has_block( $block_name, $checkout_page ) ) {
					$missing_blocks[] = $block_label;
				}
			}

			if ( empty( $missing_blocks ) ) {
				return array(
					'ok'      => true,
					'message' => __( 'The Checkout block includes Shipping Options, Payment Options, and Order Note in its checkout fields area. These are native WooCommerce blocks, not settings controlled by the Souq Checkout Form Builder. Shipping rates must match the customer address and cart, and at least one payment method must be enabled.', 'souq' ),
					'action'  => sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), __( 'Edit Checkout Page', 'souq' ) ),
				);
			}

			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: checkout blocks missing from the page. */
					__( 'The Checkout block is missing: %s. Add these blocks inside Checkout Fields in the page editor. To use the Souq classic Checkout Form Builder instead, replace the Checkout block with the [woocommerce_checkout] shortcode.', 'souq' ),
					implode( ', ', $missing_blocks )
				),
				'action'  => sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), __( 'Edit Checkout Page', 'souq' ) ),
			);
		}

		if ( has_shortcode( $checkout_page->post_content, 'woocommerce_checkout' ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'This page uses the classic [woocommerce_checkout] shortcode, which is supported by the Souq Checkout Form Builder. If saved changes are not visible, clear the site or page cache and reload checkout.', 'souq' ),
				'action'  => sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $checkout_page_id ) ), __( 'View Checkout Page', 'souq' ) ),
			);
		}

		return array(
			'ok'      => false,
			'message' => __( 'The assigned page does not contain the classic [woocommerce_checkout] shortcode. The builder will not change a custom checkout layout; use the shortcode if you want to use this builder.', 'souq' ),
			'action'  => sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), __( 'Edit Checkout Page', 'souq' ) ),
		);
	}

	/**
	 * Get a valid editor URL for the assigned WooCommerce checkout page.
	 *
	 * @return string
	 */
	private function get_checkout_page_edit_url() {
		$checkout_page_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$edit_url         = $checkout_page_id > 0 ? get_edit_post_link( $checkout_page_id, 'raw' ) : false;

		return $edit_url ? $edit_url : admin_url( 'admin.php?page=wc-settings&tab=advanced' );
	}

	/**
	 * Checkout Form Builder page.
	 *
	 * Every WooCommerce address field has a row, always present in the form:
	 * removing one hides its row and shows it as a pill in the "Removed
	 * WooCommerce fields" tray; clicking the pill brings the row back exactly
	 * as it was. Country and district rows are locked. Custom fields are
	 * added with "Add custom field" and deleted outright.
	 */
	public function render_checkout_builder() {
		$checkout_status = $this->get_checkout_page_status();
		$config          = \Souq\Checkout_Customizer::get_config();
		$shipping_first  = class_exists( '\WC_Shipping_Zones' ) && count( \WC_Shipping_Zones::get_zones() ) > 0;

		if ( $shipping_first ) {
			$groups = array(
				'shipping' => array(
					'title' => __( 'Shipping details', 'souq' ),
					'hint'  => __( 'The main checkout form. Customers fill this in for every order that ships.', 'souq' ),
				),
				'billing'  => array(
					'title' => __( 'Billing details', 'souq' ),
					'hint'  => __( 'Shown only when the customer ticks “Bill to a different address?”. Otherwise billing copies the shipping details, and orders that don’t ship use this form on its own.', 'souq' ),
				),
			);
		} else {
			$groups = array(
				'billing' => array(
					'title' => __( 'Billing details', 'souq' ),
					'hint'  => __( 'Add a shipping zone under WooCommerce → Settings → Shipping to collect a separate shipping address.', 'souq' ),
				),
			);
		}

		$next_custom = 1;
		foreach ( $config['fields'] as $group_fields ) {
			foreach ( array_keys( $group_fields ) as $field_id ) {
				if ( preg_match( '/^souq_custom_(\d+)$/', $field_id, $match ) ) {
					$next_custom = max( $next_custom, (int) $match[1] + 1 );
				}
			}
		}

		$just_saved = isset( $_GET['souq-saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		?>
		<div class="wrap souq-admin-checkout">
			<h1><?php esc_html_e( 'Checkout Form Builder', 'souq' ); ?></h1>
			<?php if ( $just_saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Checkout form saved.', 'souq' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Choose which fields customers fill in at checkout, rename them, mark them required, and drag to reorder. Removed WooCommerce fields wait below each list so you can add them back. Country restrictions are managed under WooCommerce → Settings → General.', 'souq' ); ?></p>
			<div class="notice <?php echo esc_attr( $checkout_status['ok'] ? 'notice-info' : 'notice-warning' ); ?>">
				<p><?php echo esc_html( $checkout_status['message'] ); ?></p>
				<p><?php echo wp_kses_post( $checkout_status['action'] ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="souq-builder" data-next-custom="<?php echo esc_attr( $next_custom ); ?>">
				<input type="hidden" name="action" value="souq_save_checkout" />
				<?php wp_nonce_field( 'souq_checkout_save', 'souq_checkout_nonce' ); ?>

				<?php $same_as_shipping = $shipping_first && \Souq\Checkout_Customizer::billing_same_as_shipping( $config ); ?>
				<?php foreach ( $groups as $group => $group_info ) : ?>
					<?php $rows = $this->get_builder_rows( $group, $config ); ?>
					<?php if ( 'billing' === $group && $shipping_first ) : ?>
						<div class="souq-builder-sync">
							<label class="souq-builder-sync__toggle">
								<input type="checkbox" id="souq-billing-same" name="souq_checkout_billing_same" value="1"<?php checked( $same_as_shipping ); ?> aria-describedby="souq-billing-same-hint" />
								<span><?php esc_html_e( 'Keep billing fields same as shipping', 'souq' ); ?></span>
							</label>
							<p id="souq-billing-same-hint" class="souq-builder-sync__hint"><?php esc_html_e( 'Every change to the shipping fields (labels, required, order, removed and custom fields) is copied to billing. Untick to edit billing on its own, starting from the copy.', 'souq' ); ?></p>
						</div>
					<?php endif; ?>
					<section class="souq-field-section<?php echo ( 'billing' === $group && $same_as_shipping ) ? ' souq-field-section--mirrored' : ''; ?>" data-group="<?php echo esc_attr( $group ); ?>">
						<header class="souq-field-section__header">
							<h2 class="souq-field-section__title"><?php echo esc_html( $group_info['title'] ); ?></h2>
							<p class="souq-field-section__hint"><?php echo esc_html( $group_info['hint'] ); ?></p>
							<?php if ( 'billing' === $group && $shipping_first ) : ?>
								<p class="souq-field-section__mirror-note"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span> <?php esc_html_e( 'Copied from shipping. Edit the shipping fields above, or untick “Keep billing fields same as shipping” to edit these.', 'souq' ); ?></p>
							<?php endif; ?>
						</header>

						<div class="souq-field-section__body"<?php echo ( 'billing' === $group && $same_as_shipping ) ? ' inert' : ''; ?>>
						<div class="souq-field-list" data-group="<?php echo esc_attr( $group ); ?>">
							<?php
							foreach ( $rows as $row ) {
								$this->render_builder_row( $group, $row );
							}
							?>
						</div>

						<?php $has_removed = (bool) array_filter( wp_list_pluck( $rows, 'removed' ) ); ?>
						<div class="souq-field-tray" data-group="<?php echo esc_attr( $group ); ?>"<?php echo $has_removed ? '' : ' hidden'; ?>>
							<p class="souq-field-tray__label"><?php esc_html_e( 'Removed WooCommerce fields', 'souq' ); ?></p>
							<p class="souq-field-tray__hint"><?php esc_html_e( 'Not on the checkout. Click one to add it back.', 'souq' ); ?></p>
							<div class="souq-field-tray__pills">
								<?php foreach ( $rows as $row ) : ?>
									<?php
									if ( ! $row['builtin'] || $row['locked'] ) {
										continue;
									}
									?>
									<button type="button" class="souq-field-pill" data-field-id="<?php echo esc_attr( $row['id'] ); ?>"<?php echo $row['removed'] ? '' : ' hidden'; ?>>
										<span class="souq-field-pill__plus" aria-hidden="true">+</span>
										<span class="souq-field-pill__label"><?php echo esc_html( $row['label'] ); ?></span>
										<span class="screen-reader-text"><?php esc_html_e( '(add back to checkout)', 'souq' ); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<button type="button" class="souq-field-add" data-group="<?php echo esc_attr( $group ); ?>">
							<span aria-hidden="true">+</span> <?php esc_html_e( 'Add custom field', 'souq' ); ?>
						</button>
						</div>
					</section>
				<?php endforeach; ?>

				<?php submit_button( __( 'Save checkout form', 'souq' ), 'primary', 'souq_checkout_save' ); ?>
			</form>

			<template id="souq-field-row-template">
				<?php
				$this->render_builder_row(
					'__group__',
					array(
						'id'          => '__id__',
						'label'       => __( 'New field', 'souq' ),
						'placeholder' => '',
						'type'        => 'text',
						'required'    => false,
						'order'       => 999,
						'enabled'     => true,
						'builtin'     => false,
						'locked'      => false,
						'removed'     => false,
					)
				);
				?>
			</template>
		</div>
		<?php
	}

	/**
	 * Rows for one builder group: built-in fields (removed ones included)
	 * and the group's custom fields, sorted by saved order.
	 *
	 * @param string $group  billing|shipping.
	 * @param array  $config Config from Checkout_Customizer::get_config().
	 * @return array[]
	 */
	private function get_builder_rows( $group, $config ) {
		$rows      = array();
		$group_cfg = $config['fields'][ $group ] ?? array();

		foreach ( \Souq\Checkout_Customizer::default_fields()[ $group ] as $field_id => $definition ) {
			$cfg    = isset( $group_cfg[ $field_id ] ) && is_array( $group_cfg[ $field_id ] ) ? $group_cfg[ $field_id ] : array();
			$locked = \Souq\Checkout_Customizer::is_locked_field( $field_id );
			$rows[] = array(
				'id'          => $field_id,
				'label'       => isset( $cfg['label'] ) && '' !== $cfg['label'] ? $cfg['label'] : $definition['label'],
				'placeholder' => $cfg['placeholder'] ?? $definition['placeholder'],
				'type'        => \Souq\Checkout_Customizer::sanitize_field_type( $field_id, $cfg['type'] ?? $definition['type'] ),
				'required'    => $locked ? true : ( array_key_exists( 'required', $cfg ) ? (bool) $cfg['required'] : (bool) $definition['required'] ),
				'order'       => (int) ( $cfg['order'] ?? $definition['order'] ),
				'enabled'     => true,
				'builtin'     => true,
				'locked'      => $locked,
				'removed'     => in_array( $field_id, $config['deleted_fields'], true ),
			);
		}

		foreach ( $group_cfg as $field_id => $cfg ) {
			if ( ! \Souq\Checkout_Customizer::is_custom_id( $field_id ) || ! is_array( $cfg ) ) {
				continue;
			}
			$rows[] = array(
				'id'          => $field_id,
				'label'       => isset( $cfg['label'] ) && '' !== $cfg['label'] ? $cfg['label'] : __( 'New field', 'souq' ),
				'placeholder' => $cfg['placeholder'] ?? '',
				'type'        => \Souq\Checkout_Customizer::sanitize_field_type( $field_id, $cfg['type'] ?? 'text' ),
				'required'    => ! empty( $cfg['required'] ),
				'order'       => (int) ( $cfg['order'] ?? 999 ),
				'enabled'     => ! empty( $cfg['enabled'] ),
				'builtin'     => false,
				'locked'      => false,
				'removed'     => false,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['order'] <=> $b['order'];
			}
		);

		return $rows;
	}

	/**
	 * Render one builder row.
	 *
	 * @param string $group billing|shipping (or a template token).
	 * @param array  $row   Row from get_builder_rows().
	 */
	private function render_builder_row( $group, $row ) {
		$name    = static function ( $prop ) use ( $group, $row ) {
			return 'souq_checkout[' . $group . '][' . $row['id'] . '][' . $prop . ']';
		};
		$classes = array( 'souq-field-item' );
		if ( $row['locked'] ) {
			$classes[] = 'souq-field-item--locked';
		}
		if ( ! $row['enabled'] ) {
			$classes[] = 'souq-field-item--disabled';
		}
		$type_options = $row['locked']
			? array( $row['type'] => 'country' === $row['type'] ? __( 'Country', 'souq' ) : __( 'District / State', 'souq' ) )
			: array(
				'text'     => __( 'Text', 'souq' ),
				'email'    => __( 'Email', 'souq' ),
				'tel'      => __( 'Phone', 'souq' ),
				'textarea' => __( 'Textarea', 'souq' ),
				'checkbox' => __( 'Checkbox', 'souq' ),
			);
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-field-id="<?php echo esc_attr( $row['id'] ); ?>" data-kind="<?php echo esc_attr( $row['builtin'] ? 'builtin' : 'custom' ); ?>"<?php echo $row['removed'] ? ' hidden' : ''; ?>>
			<button type="button" class="souq-field-item__handle" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field label. */ __( 'Reorder %s (use arrow keys)', 'souq' ), $row['label'] ) ); ?>">
				<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
					<circle cx="5" cy="4" r="1.1" fill="currentColor"/><circle cx="5" cy="8" r="1.1" fill="currentColor"/><circle cx="5" cy="12" r="1.1" fill="currentColor"/>
					<circle cx="11" cy="4" r="1.1" fill="currentColor"/><circle cx="11" cy="8" r="1.1" fill="currentColor"/><circle cx="11" cy="12" r="1.1" fill="currentColor"/>
				</svg>
			</button>

			<div class="souq-field-item__label">
				<span class="souq-field-item__name"><?php echo esc_html( $row['label'] ); ?></span>
				<span class="souq-field-item__meta">
					<code class="souq-field-item__id"><?php echo esc_html( $row['id'] ); ?></code>
					<?php if ( $row['locked'] ) : ?>
						<span class="souq-field-badge souq-field-badge--locked"><?php esc_html_e( 'Always on', 'souq' ); ?></span>
					<?php elseif ( $row['builtin'] ) : ?>
						<span class="souq-field-badge"><?php esc_html_e( 'WooCommerce', 'souq' ); ?></span>
					<?php else : ?>
						<span class="souq-field-badge souq-field-badge--custom"><?php esc_html_e( 'Custom', 'souq' ); ?></span>
					<?php endif; ?>
				</span>
			</div>

			<div class="souq-field-item__controls">
				<label class="souq-field-item__control">
					<span class="souq-field-item__control-label"><?php esc_html_e( 'Label', 'souq' ); ?></span>
					<input type="text" class="souq-field-item__label-input" name="<?php echo esc_attr( $name( 'label' ) ); ?>" value="<?php echo esc_attr( $row['label'] ); ?>" />
				</label>

				<label class="souq-field-item__control">
					<span class="souq-field-item__control-label"><?php esc_html_e( 'Placeholder', 'souq' ); ?></span>
					<input type="text" name="<?php echo esc_attr( $name( 'placeholder' ) ); ?>" value="<?php echo esc_attr( $row['placeholder'] ); ?>" />
				</label>

				<label class="souq-field-item__control souq-field-item__control--narrow">
					<span class="souq-field-item__control-label"><?php esc_html_e( 'Type', 'souq' ); ?></span>
					<select name="<?php echo esc_attr( $name( 'type' ) ); ?>"<?php disabled( $row['locked'] ); ?>>
						<?php foreach ( $type_options as $value => $text ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $row['type'], $value ); ?>><?php echo esc_html( $text ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="souq-field-item__control souq-field-item__control--check">
					<input type="hidden" name="<?php echo esc_attr( $name( 'required' ) ); ?>" value="0"<?php disabled( $row['locked'] ); ?> />
					<input type="checkbox" name="<?php echo esc_attr( $name( 'required' ) ); ?>" value="1"<?php checked( $row['required'] ); ?><?php disabled( $row['locked'] ); ?> />
					<span><?php esc_html_e( 'Required', 'souq' ); ?></span>
				</label>

				<?php if ( ! $row['builtin'] ) : ?>
					<label class="souq-field-item__control souq-field-item__control--check">
						<input type="hidden" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="0" />
						<input type="checkbox" class="souq-field-item__enabled" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="1"<?php checked( $row['enabled'] ); ?> />
						<span><?php esc_html_e( 'Enabled', 'souq' ); ?></span>
					</label>
				<?php else : ?>
					<span class="souq-field-item__spacer" aria-hidden="true"></span>
				<?php endif; ?>

				<input type="hidden" class="souq-field-item__order" name="<?php echo esc_attr( $name( 'order' ) ); ?>" value="<?php echo esc_attr( $row['order'] ); ?>" />
				<?php if ( $row['builtin'] && ! $row['locked'] ) : ?>
					<input type="hidden" class="souq-field-item__removed" name="souq_checkout_deleted[]" value="<?php echo esc_attr( $row['id'] ); ?>"<?php disabled( ! $row['removed'] ); ?> />
				<?php endif; ?>

				<?php if ( $row['locked'] ) : ?>
					<span class="souq-field-item__lock" title="<?php esc_attr_e( 'WooCommerce needs this field to match shipping zones, so it can’t be removed.', 'souq' ); ?>">
						<span class="dashicons dashicons-lock" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Can’t be removed: needed for shipping zones.', 'souq' ); ?></span>
					</span>
				<?php else : ?>
					<button type="button" class="souq-field-item__delete" aria-label="<?php echo esc_attr( $row['builtin'] ? __( 'Remove from checkout', 'souq' ) : __( 'Delete custom field', 'souq' ) ); ?>" title="<?php echo esc_attr( $row['builtin'] ? __( 'Remove from checkout (you can add it back)', 'souq' ) : __( 'Delete custom field', 'souq' ) ); ?>">&times;</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Sanitize the posted list of removed built-in fields.
	 *
	 * @param array $deleted Posted field IDs.
	 * @return string[]
	 */
	private function sanitize_deleted_checkout_fields( $deleted ) {
		$builtin = \Souq\Checkout_Customizer::builtin_ids();
		$clean   = array();
		foreach ( (array) $deleted as $id ) {
			$id = is_string( $id ) ? sanitize_key( $id ) : '';
			if ( in_array( $id, $builtin, true ) && ! \Souq\Checkout_Customizer::is_locked_field( $id ) ) {
				$clean[] = $id;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitize the posted builder rows.
	 *
	 * Built-in rows are always posted (removed ones too), so their labels
	 * survive a remove-and-add-back. A deleted custom field is not posted
	 * and so disappears.
	 *
	 * @param array $posted Posted souq_checkout array.
	 * @return array
	 */
	private function sanitize_checkout_config( $posted ) {
		$clean = array();

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$clean[ $group ] = array();
			if ( empty( $posted[ $group ] ) || ! is_array( $posted[ $group ] ) ) {
				continue;
			}
			$builtin = \Souq\Checkout_Customizer::builtin_ids( $group );

			foreach ( $posted[ $group ] as $field_id => $cfg ) {
				$field_id = sanitize_key( $field_id );
				$custom   = \Souq\Checkout_Customizer::is_custom_id( $field_id );
				if ( ! is_array( $cfg ) || ( ! $custom && ! in_array( $field_id, $builtin, true ) ) ) {
					continue;
				}
				$locked = \Souq\Checkout_Customizer::is_locked_field( $field_id );

				$row = array(
					'label'       => sanitize_text_field( $cfg['label'] ?? '' ),
					'placeholder' => sanitize_text_field( $cfg['placeholder'] ?? '' ),
					'type'        => \Souq\Checkout_Customizer::sanitize_field_type( $field_id, $cfg['type'] ?? 'text' ),
					'required'    => $locked || ! empty( $cfg['required'] ),
					'order'       => absint( $cfg['order'] ?? 999 ),
				);
				if ( $custom ) {
					$row['enabled'] = ! empty( $cfg['enabled'] );
				}
				$clean[ $group ][ $field_id ] = $row;
			}
		}

		return $clean;
	}
}

/**
 * Unique access to Souq\Admin.
 *
 * @return \Souq\Admin
 */
function souq_admin() {
	return \Souq\Admin::instance();
}
