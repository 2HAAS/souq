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

		$config = \Souq\Checkout_Customizer::get_config();
		$fields = isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array();

		// wp_unslash: WordPress magic-quotes $_POST, so without it every
		// save adds backslashes to labels such as "Driver\'s note".
		$posted_fields = isset( $_POST['souq_checkout'] ) && is_array( $_POST['souq_checkout'] )
			? wp_unslash( $_POST['souq_checkout'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field in sanitize_checkout_config().
			: array();
		$posted_deleted = isset( $_POST['souq_checkout_deleted'] )
			? wp_unslash( (array) $_POST['souq_checkout_deleted'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize_deleted_checkout_fields().
			: array();

		update_option(
			\Souq\Checkout_Customizer::OPTION_KEY,
			array(
				'fields'         => $this->sanitize_checkout_config( $posted_fields, $fields ),
				'deleted_fields' => $this->sanitize_deleted_checkout_fields( $posted_deleted ),
			)
		);

		wp_safe_redirect( add_query_arg( 'souq-saved', '1', admin_url( 'admin.php?page=souq-checkout' ) ) );
		exit;
	}

	/**
	 * Add the top-level Souq menu and its subpages.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Souq', 'souq' ),
			__( 'Souq', 'souq' ),
			'manage_options',
			'souq',
			array( $this, 'render_dashboard' ),
			'dashicons-store',
			55
		);

		add_submenu_page(
			'souq',
			__( 'Setup', 'souq' ),
			__( 'Setup', 'souq' ),
			'manage_options',
			'souq-setup',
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
		if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_souq', 'souq_page_souq-setup', 'souq_page_souq-settings', 'souq_page_souq-checkout', 'souq_page_souq-pre-order' ), true ) ) {
			return;
		}

		$admin_css = SOUQ_DIR . '/assets/css/admin.css';
		wp_enqueue_style(
			'souq-admin',
			SOUQ_URI . '/assets/css/admin.css',
			array(),
			file_exists( $admin_css ) ? (string) filemtime( $admin_css ) : SOUQ_VERSION
		);
	}

	/**
	 * Top-level dashboard: quick status + shortcuts.
	 */
	public function render_dashboard() {
		?>
		<div class="wrap souq-admin-dashboard">
			<h1><?php esc_html_e( 'Souq', 'souq' ); ?></h1>
			<?php
			$setup = $this->get_setup_status();
			?>
			<div class="souq-admin__grid">
				<div class="souq-admin__card">
					<h2><?php esc_html_e( 'Store setup', 'souq' ); ?></h2>
					<table class="souq-status-table wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Check', 'souq' ); ?></th>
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

				<div class="souq-admin__card">
					<h2><?php esc_html_e( 'Quick links', 'souq' ); ?></h2>
					<ul class="souq-quick-links">
						<li>
							<a class="souq-btn souq-btn--primary" href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>">
								<?php esc_html_e( 'Open Theme Customizer', 'souq' ); ?>
							</a>
						</li>
						<li>
							<a class="souq-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=souq-checkout' ) ); ?>">
								<?php esc_html_e( 'Checkout Form Builder', 'souq' ); ?>
							</a>
						</li>
						<li>
							<a class="souq-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=souq-pre-order' ) ); ?>">
								<?php esc_html_e( 'Pre-Order Settings', 'souq' ); ?>
							</a>
						</li>
						<li>
							<a class="souq-btn" href="<?php echo esc_url( $this->get_checkout_page_edit_url() ); ?>">
								<?php esc_html_e( 'Edit Checkout Page', 'souq' ); ?>
							</a>
						</li>
						<li>
							<a class="souq-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>">
								<?php esc_html_e( 'WooCommerce Shipping Settings', 'souq' ); ?>
							</a>
						</li>
						<li>
							<a class="souq-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>">
								<?php esc_html_e( 'WooCommerce Payments', 'souq' ); ?>
							</a>
						</li>
					</ul>
				</div>
			</div>
		</div>
		<?php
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
	 * Settings page: site identity shortcuts.
	 */
	public function render_settings() {
		?>
		<div class="wrap souq-admin-settings">
			<h1><?php esc_html_e( 'Souq Settings', 'souq' ); ?></h1>
			<p><?php esc_html_e( 'Global theme defaults. Colour, typography and layout are managed in the Theme Customizer.', 'souq' ); ?></p>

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
	 * Checkout Form Builder page: lets merchants enable/disable fields,
	 * set labels, placeholders, required/optional state and ordering.
	 */
	public function render_checkout_builder() {
		$checkout_status = $this->get_checkout_page_status();
		$config = \Souq\Checkout_Customizer::get_config();
		$fields = isset( $config['fields'] ) && is_array( $config['fields'] )
			? $config['fields']
			: array();
		$deleted_fields = isset( $config['deleted_fields'] ) && is_array( $config['deleted_fields'] )
			? $config['deleted_fields']
			: array();

		$shipping_enabled = class_exists( '\WC_Shipping_Zones' ) && count( \WC_Shipping_Zones::get_zones() ) > 0;

		$groups = array(
			'billing' => __( 'Billing address', 'souq' ),
		);

		if ( $shipping_enabled ) {
			$groups['shipping'] = __( 'Shipping address', 'souq' );
		}

		$field_defs = \Souq\Checkout_Customizer::default_fields();

		$field_defs['shipping'] = array();
		foreach ( $field_defs['billing'] as $field_id => $field_definition ) {
			if ( in_array( $field_id, array( 'billing_phone', 'billing_email' ), true ) ) {
				continue;
			}
			$shipping_field_id = preg_replace( '/^billing_/', 'shipping_', $field_id );
			$field_defs['shipping'][ $shipping_field_id ] = $field_definition;
		}

		$deleted_fields = $this->sanitize_deleted_checkout_fields( $deleted_fields );

		$just_saved = isset( $_GET['souq-saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		?>
		<div class="wrap souq-admin-checkout">
			<h1><?php esc_html_e( 'Checkout Form Builder', 'souq' ); ?></h1>
			<?php if ( $just_saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Checkout form saved.', 'souq' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Choose which fields to collect on checkout, mark them required or optional, and set their order. Drag to reorder. Country restrictions are managed under WooCommerce &rarr; Settings &rarr; General.', 'souq' ); ?></p>
			<div class="notice <?php echo esc_attr( $checkout_status['ok'] ? 'notice-info' : 'notice-warning' ); ?>">
					<p><?php echo esc_html( $checkout_status['message'] ); ?></p>
					<p><?php echo $checkout_status['action']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="souq_save_checkout" />
				<?php wp_nonce_field( 'souq_checkout_save', 'souq_checkout_nonce' ); ?>
				<?php foreach ( $deleted_fields as $deleted_field_id ) : ?>
					<input type="hidden" name="souq_checkout_deleted[]" value="<?php echo esc_attr( $deleted_field_id ); ?>" />
				<?php endforeach; ?>

				<?php foreach ( $groups as $group => $group_label ) : ?>
					<?php
					$group_defs = isset( $field_defs[ $group ] ) ? $field_defs[ $group ] : array();
					$group_cfg  = isset( $fields[ $group ] ) ? $fields[ $group ] : array();
					$all_fields = array_merge( $group_defs, $group_cfg );
						$field_orders = array();
						foreach ( $all_fields as $field_id => $definition ) {
							$field_orders[ $field_id ] = isset( $group_cfg[ $field_id ]['order'] )
								? (int) $group_cfg[ $field_id ]['order']
								: ( isset( $definition['order'] ) ? (int) $definition['order'] : 999 );
						}
						asort( $field_orders, SORT_NUMERIC );
						$sorted_fields = array();
						foreach ( array_keys( $field_orders ) as $field_id ) {
							$sorted_fields[ $field_id ] = $all_fields[ $field_id ];
						}
						$all_fields = $sorted_fields;
					if ( empty( $all_fields ) ) {
						continue;
					}
					?>
				<div class="souq-field-section souq-field-section--shipping" data-group="<?php echo esc_attr( $group ); ?>">
					<h2 class="souq-field-section__title"><?php echo esc_html( $group_label ); ?></h2>
					<div class="souq-field-list" data-group="<?php echo esc_attr( $group ); ?>">
							<input type="hidden" name="souq_checkout[<?php echo esc_attr( $group ); ?>][_souq_group]" value="1" />
							<?php foreach ( $all_fields as $field_id => $def ) :
									// Skip internal config keys that are not real checkout fields
									// (e.g. _mirror_billing flag, _souq_group marker).
									if ( '_mirror_billing' === $field_id || '_souq_group' === $field_id ) {
										continue;
									}

								// Skip fields the merchant has deleted.
								if ( $this->is_checkout_field_deleted( $field_id, $group, $deleted_fields ) ) {
									continue;
								}
								$cfg = isset( $group_cfg[ $field_id ] ) ? $group_cfg[ $field_id ] : array();

								$is_builtin = isset( $group_defs[ $field_id ] );
								$enabled = ! array_key_exists( 'enabled', $cfg ) || ! empty( $cfg['enabled'] ) ? ' checked="checked"' : '';
								$order   = isset( $cfg['order'] ) ? $cfg['order'] : ( isset( $def['order'] ) ? $def['order'] : 999 );
								// Country and district are always kept: WooCommerce needs them
								// to match shipping zones (it already handles single-country stores).
								$field_locked = in_array( $field_id, array( 'billing_state', 'shipping_state', 'billing_country', 'shipping_country' ), true );
									$label   = isset( $cfg['label'] ) ? $cfg['label'] : ( isset( $def['label'] ) ? $def['label'] : $field_id );
									$ph      = isset( $cfg['placeholder'] ) ? $cfg['placeholder'] : ( isset( $def['placeholder'] ) ? $def['placeholder'] : '' );
									$type    = isset( $cfg['type'] ) ? $cfg['type'] : ( isset( $def['type'] ) ? $def['type'] : 'text' );
									$req     = array_key_exists( 'required', $cfg ) ? ( ! empty( $cfg['required'] ) ? ' checked="checked"' : '' ) : ( ! empty( $def['required'] ) ? ' checked="checked"' : '' );
						$is_disabled = ( ! $is_builtin && array_key_exists( 'enabled', $cfg ) && empty( $cfg['enabled'] ) ) || $field_locked;
						?>
						<div class="souq-field-item<?php echo $is_disabled ? ' souq-field-item--disabled' : ''; ?>" data-field-id="<?php echo esc_attr( $field_id ); ?>" data-group="<?php echo esc_attr( $group ); ?>"<?php echo $is_builtin ? ' data-builtin="1"' : ''; ?>>
							<div class="souq-field-item__handle" aria-label="<?php echo esc_attr__( 'Reorder field', 'souq' ); ?>" role="button" tabindex="0">
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
									<circle cx="3" cy="4" r="1" fill="currentColor"/>
									<circle cx="3" cy="8" r="1" fill="currentColor"/>
									<circle cx="3" cy="12" r="1" fill="currentColor"/>
									<circle cx="9" cy="4" r="1" fill="currentColor"/>
									<circle cx="9" cy="8" r="1" fill="currentColor"/>
									<circle cx="9" cy="12" r="1" fill="currentColor"/>
								</svg>
							</div>

									<div class="souq-field-item__main">
										<div class="souq-field-item__label">
											<span class="souq-field-item__name"><?php echo esc_html( $label ); ?></span>
											<span class="souq-field-item__id"><?php echo esc_html( $field_id ); ?></span>
										</div>

										<div class="souq-field-item__controls">
											<label class="souq-field-item__control">
												<span class="souq-field-item__control-label"><?php esc_html_e( 'Label', 'souq' ); ?></span>
												<input type="text" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][label]" value="<?php echo esc_attr( $label ); ?>"<?php echo $is_disabled ? ' disabled' : ''; ?> />
											</label>

											<label class="souq-field-item__control">
												<span class="souq-field-item__control-label"><?php esc_html_e( 'Placeholder', 'souq' ); ?></span>
												<input type="text" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][placeholder]" value="<?php echo esc_attr( $ph ); ?>"<?php echo $is_disabled ? ' disabled' : ''; ?> />
											</label>

											<label class="souq-field-item__control souq-field-item--control-compact">
												<span class="souq-field-item__control-label"><?php esc_html_e( 'Type', 'souq' ); ?></span>
												<select name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][type]"<?php echo $is_disabled ? ' disabled' : ''; ?>>
													<option value="text"<?php echo $type === 'text' ? ' selected' : ''; ?>><?php esc_html_e( 'Text', 'souq' ); ?></option>
													<option value="email"<?php echo $type === 'email' ? ' selected' : ''; ?>><?php esc_html_e( 'Email', 'souq' ); ?></option>
													<option value="tel"<?php echo $type === 'tel' ? ' selected' : ''; ?>><?php esc_html_e( 'Phone', 'souq' ); ?></option>
													<option value="textarea"<?php echo $type === 'textarea' ? ' selected' : ''; ?>><?php esc_html_e( 'Textarea', 'souq' ); ?></option>
													<?php if ( $is_builtin ) : ?>
														<option value="country"<?php echo $type === 'country' ? ' selected' : ''; ?>><?php esc_html_e( 'Country', 'souq' ); ?></option>
														<option value="state"<?php echo $type === 'state' ? ' selected' : ''; ?>><?php esc_html_e( 'District / State', 'souq' ); ?></option>
													<?php endif; ?>
													<option value="checkbox"<?php echo $type === 'checkbox' ? ' selected' : ''; ?>><?php esc_html_e( 'Checkbox', 'souq' ); ?></option>
												</select>
											</label>

											<label class="souq-field-item__control souq-field-item--control-compact">
												<input type="hidden" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][required]" value="0"<?php echo $is_disabled ? ' disabled' : ''; ?> />
												<input type="checkbox" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][required]" value="1"<?php echo $req; echo $is_disabled ? ' disabled' : ''; ?> />
												<span><?php esc_html_e( 'Required', 'souq' ); ?></span>
											</label>

											<?php if ( ! $is_builtin ) : ?>
				<label class="souq-field-item__control souq-field-item--control-compact souq-field-item__enabled-control">
					<input type="checkbox" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][enabled]" value="1"<?php echo $enabled; ?> />
					<span><?php esc_html_e( 'Enabled', 'souq' ); ?></span>
				</label>
											<?php endif; ?>

											<?php if ( ! $field_locked ) : ?>
				<button type="button" class="souq-field-item__delete" aria-label="<?php echo esc_attr__( 'Delete field', 'souq' ); ?>">&times;</button>
											<?php endif; ?>
				<input type="hidden" name="souq_checkout[<?php echo esc_attr( $group ); ?>][<?php echo esc_attr( $field_id ); ?>][order]" value="<?php echo esc_attr( $order ); ?>" />
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
						<?php
						$restore_fields = array_intersect_key( $group_defs, array_flip( $deleted_fields ) );
						if ( ! empty( $restore_fields ) ) :
							?>
							<div class="souq-field-restore-list" aria-label="<?php echo esc_attr__( 'Add a built-in checkout field', 'souq' ); ?>">
								<span class="souq-field-restore-list__label"><?php esc_html_e( 'Available built-in fields', 'souq' ); ?></span>
								<?php foreach ( $restore_fields as $restore_field_id => $restore_def ) :
									$restore_cfg = isset( $group_cfg[ $restore_field_id ] ) ? $group_cfg[ $restore_field_id ] : array();
									$restore_label = isset( $restore_cfg['label'] ) ? $restore_cfg['label'] : $restore_def['label'];
									$restore_placeholder = isset( $restore_cfg['placeholder'] ) ? $restore_cfg['placeholder'] : $restore_def['placeholder'];
									$restore_type = isset( $restore_cfg['type'] ) ? $restore_cfg['type'] : $restore_def['type'];
									$restore_required = array_key_exists( 'required', $restore_cfg ) ? ! empty( $restore_cfg['required'] ) : ! empty( $restore_def['required'] );
																		?>
									<button type="button" class="souq-field-restore" data-field-id="<?php echo esc_attr( $restore_field_id ); ?>" data-group="<?php echo esc_attr( $group ); ?>" data-label="<?php echo esc_attr( $restore_label ); ?>" data-placeholder="<?php echo esc_attr( $restore_placeholder ); ?>" data-type="<?php echo esc_attr( $restore_type ); ?>" data-required="<?php echo $restore_required ? '1' : '0'; ?>">
										<span class="souq-field-restore__plus" aria-hidden="true">+</span>
											<span class="souq-field-restore__label"><?php echo esc_html( $restore_label ); ?></span>
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<button type="button" class="souq-btn souq-btn--ghost souq-field-add" data-group="<?php echo esc_attr( $group ); ?>">
							<span>+</span> <?php esc_html_e( 'Add field', 'souq' ); ?>
						</button>
					</div>
				<?php endforeach; ?>

				<?php submit_button( __( 'Save checkout form', 'souq' ), 'primary', 'souq_checkout_save' ); ?>
			</form>

			<script id="souq-field-item-template" type="text/html">
				<div class="souq-field-item" data-field-id="{{field_id}}" data-group="{{group}}">
					<div class="souq-field-item__handle" aria-label="<?php echo esc_attr__( 'Reorder field', 'souq' ); ?>" role="button" tabindex="0">
						<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
							<circle cx="3" cy="4" r="1" fill="currentColor"/>
							<circle cx="3" cy="8" r="1" fill="currentColor"/>
							<circle cx="3" cy="12" r="1" fill="currentColor"/>
							<circle cx="9" cy="4" r="1" fill="currentColor"/>
							<circle cx="9" cy="8" r="1" fill="currentColor"/>
							<circle cx="9" cy="12" r="1" fill="currentColor"/>
						</svg>
					</div>
					<div class="souq-field-item__main">
						<div class="souq-field-item__label">
							<span class="souq-field-item__name">{{label}}</span>
							<span class="souq-field-item__id">{{field_id}}</span>
						</div>
						<div class="souq-field-item__controls">
							<label class="souq-field-item__control">
								<span class="souq-field-item__control-label"><?php echo esc_html__( 'Label', 'souq' ); ?></span>
								<input type="text" name="souq_checkout[{{group}}][{{field_id}}][label]" value="{{label}}" />
							</label>
							<label class="souq-field-item__control">
								<span class="souq-field-item__control-label"><?php echo esc_html__( 'Placeholder', 'souq' ); ?></span>
								<input type="text" name="souq_checkout[{{group}}][{{field_id}}][placeholder]" value="{{placeholder}}" />
							</label>
							<label class="souq-field-item__control souq-field-item--control-compact">
								<span class="souq-field-item__control-label"><?php echo esc_html__( 'Type', 'souq' ); ?></span>
								<select name="souq_checkout[{{group}}][{{field_id}}][type]">
									<option value="text"><?php echo esc_html__( 'Text', 'souq' ); ?></option>
									<option value="email"><?php echo esc_html__( 'Email', 'souq' ); ?></option>
									<option value="tel"><?php echo esc_html__( 'Phone', 'souq' ); ?></option>
									<option value="textarea"><?php echo esc_html__( 'Textarea', 'souq' ); ?></option>
									<option value="checkbox"><?php echo esc_html__( 'Checkbox', 'souq' ); ?></option>
								</select>
							</label>
							<label class="souq-field-item__control souq-field-item--control-compact">
								<input type="hidden" name="souq_checkout[{{group}}][{{field_id}}][required]" value="0" />
								<input type="checkbox" name="souq_checkout[{{group}}][{{field_id}}][required]" value="1" />
								<span><?php echo esc_html__( 'Required', 'souq' ); ?></span>
							</label>
							<label class="souq-field-item__control souq-field-item--control-compact souq-field-item__enabled-control">
								<input type="checkbox" name="souq_checkout[{{group}}][{{field_id}}][enabled]" value="1" checked="checked" />
								<span><?php echo esc_html__( 'Enabled', 'souq' ); ?></span>
							</label>
							<button type="button" class="souq-field-item__delete" aria-label="<?php echo esc_attr__( 'Delete field', 'souq' ); ?>">&times;</button>
			<input type="hidden" name="souq_checkout[{{group}}][{{field_id}}][order]" value="{{order}}" />
						</div>
					</div>
				</div>
			</script>

			<script>
			( function () {
				/**
				 * Escape a value for the HTML template (used in both text and
				 * attribute positions), so a label like `x" onfocus="…` stays text.
				 */
				function escHtml( value ) {
					return String( null == value ? '' : value )
						.replace( /&/g, '&amp;' )
						.replace( /</g, '&lt;' )
						.replace( />/g, '&gt;' )
						.replace( /"/g, '&quot;' )
						.replace( /'/g, '&#39;' );
				}

				/**
				 * Fill the field-row template. Function replacements avoid
				 * String.replace treating "$&" etc. inside a label specially.
				 */
				function fillTemplate( template, values ) {
					return template.replace( /\{\{(field_id|group|label|placeholder|order)\}\}/g, function ( match, key ) {
						return escHtml( values[ key ] );
					} );
				}

				var nextCustom = 1;
				document.querySelectorAll( '.souq-field-item[data-field-id^="souq_custom_"]' ).forEach( function ( item ) {
					var match = item.getAttribute( 'data-field-id' ).match( /^souq_custom_(\d+)$/ );
					if ( match ) {
						nextCustom = Math.max( nextCustom, parseInt( match[1], 10 ) + 1 );
					}
				} );
				var dragSrc = null;

				function syncItem( item ) {
					var enabledInput = item.querySelector( 'input[name$="[enabled]"]' );
					var disabledClass = 'souq-field-item--disabled';
					// Built-in fields have no 'enabled' checkbox — they're always on.
					var isDisabled = enabledInput ? ! enabledInput.checked : false;
					item.classList.toggle( disabledClass, isDisabled );
				}

				document.querySelectorAll( '.souq-field-item' ).forEach( syncItem );

				// Drag and drop reordering — only from the circular handle, so
				// text selection inside inputs is not interrupted.
				function initDrag( handle ) {
					var item = handle.closest( '.souq-field-item' );
					var list = handle.closest( '.souq-field-list' );
					if ( ! item || ! list ) {
						return;
					}

					var startY = 0;
					var isDragging = false;

					function onMouseDown( e ) {
						if ( e.button !== 0 ) {
							return;
						}
						startY = e.clientY;
						isDragging = false;

						document.addEventListener( 'mousemove', onMouseMove );
						document.addEventListener( 'mouseup', onMouseUp );
						document.addEventListener( 'selectstart', preventSelect, { passive: false } );

						item.classList.add( 'souq-field-item--dragging' );
						e.preventDefault();
						e.stopPropagation();
					}

					function onMouseMove( e ) {
						if ( ! isDragging && Math.abs( e.clientY - startY ) < 5 ) {
							return;
						}
						isDragging = true;

						var items = Array.from( list.querySelectorAll( '.souq-field-item:not(.souq-field-item--dragging)' ) );

						items.forEach( function ( el ) {
							el.classList.remove( 'souq-field-item--drag-over' );
						} );

						var target = null;
						items.forEach( function ( el ) {
							var rect = el.getBoundingClientRect();
							if ( e.clientY > rect.top && e.clientY < rect.bottom ) {
								target = el;
							}
						} );

						if ( target && target !== item ) {
							if ( e.clientY > startY ) {
								target.parentNode.insertBefore( item, target.nextSibling );
							} else {
								target.parentNode.insertBefore( item, target );
							}
						}
					}

					function onMouseUp() {
						document.removeEventListener( 'mousemove', onMouseMove );
						document.removeEventListener( 'mouseup', onMouseUp );
						document.removeEventListener( 'selectstart', preventSelect );

						item.classList.remove( 'souq-field-item--dragging' );
						document.querySelectorAll( '.souq-field-item--drag-over' ).forEach( function ( el ) {
							el.classList.remove( 'souq-field-item--drag-over' );
						} );

						if ( isDragging ) {
							renumberOrders( list );
						}
						isDragging = false;
					}

					function preventSelect( e ) {
						e.preventDefault();
					}

					handle.addEventListener( 'mousedown', onMouseDown );
				}

				document.querySelectorAll( '.souq-field-item__handle' ).forEach( initDrag );

				// Add drag handle initialization for dynamically added fields.
				var addFieldObserver = new MutationObserver( function ( mutations ) {
					mutations.forEach( function ( mutation ) {
						mutation.addedNodes.forEach( function ( node ) {
							if ( node.nodeType === 1 ) {
								node.querySelectorAll( '.souq-field-item__handle' ).forEach( initDrag );
								if ( node.classList && node.classList.contains( 'souq-field-item__handle' ) ) {
									initDrag( node );
								}
							}
						} );
					} );
				} );

				var wrapper = document.querySelector( '.souq-admin-checkout' );
				if ( wrapper ) {
					addFieldObserver.observe( wrapper, { childList: true, subtree: true } );
				}

				/**
				 * Renumber the order inputs on each field row after a drag reorder
				 * so the saved order matches the visual order.
				 */
				function renumberOrders( list ) {
					var items = Array.from( list.querySelectorAll( '.souq-field-item' ) );
					items.forEach( function ( item, index ) {
						var orderInput = item.querySelector( 'input[name$="[order]"]' );
						if ( orderInput ) {
							orderInput.value = ( index + 1 ) * 10;
						}
					} );
				}

				/**
				 * Render a removed built-in field as a capsule pill immediately,
				 * so it shows up as "removed" the moment it is deleted, not only
				 * after a save + reload.
				 */
				function renderPill( fieldId, group, label, placeholder, type, required ) {
					var section = document.querySelector( '.souq-field-section[data-group="' + group + '"]' );
					if ( ! section ) {
						return;
					}
					var list = section.querySelector( '.souq-field-restore-list' );
					if ( ! list ) {
						list = document.createElement( 'div' );
						list.className = 'souq-field-restore-list';
						list.setAttribute( 'aria-label', 'Add a built-in checkout field' );
						var listLabel = document.createElement( 'span' );
						listLabel.className = 'souq-field-restore-list__label';
						listLabel.textContent = 'Available built-in fields';
						list.appendChild( listLabel );
						var addBtn = section.querySelector( '.souq-field-add' );
						if ( addBtn && addBtn.parentNode ) {
							addBtn.parentNode.insertBefore( list, addBtn );
						} else {
							section.appendChild( list );
						}
					}
					// Avoid duplicate pills for the same field.
					if ( list.querySelector( '.souq-field-restore[data-field-id="' + fieldId + '"][data-group="' + group + '"]' ) ) {
						return;
					}
					var btn = document.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'souq-field-restore';
					btn.setAttribute( 'data-field-id', fieldId );
					btn.setAttribute( 'data-group', group );
					btn.setAttribute( 'data-label', label || '' );
					btn.setAttribute( 'data-placeholder', placeholder || '' );
					btn.setAttribute( 'data-type', type || 'text' );
					btn.setAttribute( 'data-required', required ? '1' : '0' );
					var plus = document.createElement( 'span' );
					plus.className = 'souq-field-restore__plus';
					plus.setAttribute( 'aria-hidden', 'true' );
					plus.textContent = '+';
					var pillLabel = document.createElement( 'span' );
					pillLabel.className = 'souq-field-restore__label';
					pillLabel.textContent = label || '';
					btn.appendChild( plus );
					btn.appendChild( pillLabel );
					list.appendChild( btn );
				}

				// Toggle enabled/disabled.
				document.addEventListener( 'change', function ( e ) {
					if ( e.target && e.target.name && e.target.name.indexOf( '][enabled]' ) !== -1 ) {
						syncItem( e.target.closest( '.souq-field-item' ) );
					}
				} );
				
				
				/**
				 * Enable/disable every shipping field item based on the mirror
				 * billing checkbox state. Called on change and on page load.
				 */
				
				

				// Delete field (track it so default fields stay deleted on reload).
				document.addEventListener( 'click', function ( e ) {
					if ( e.target && e.target.classList.contains( 'souq-field-item__delete' ) ) {
						var item = e.target.closest( '.souq-field-item' );
						if ( item ) {
							var fieldId = item.getAttribute( 'data-field-id' );
							var group = item.getAttribute( 'data-group' ) || '';
							var deletedId = item.getAttribute( 'data-builtin' ) === '1' ? fieldId : group + ':' + fieldId;
							// Track the deletion in every deleted-fields hidden
							// input (PHP renders one per deleted field).
							if ( fieldId ) {
								var hiddens = document.querySelectorAll( 'input[name="souq_checkout_deleted[]"]' );
								if ( hiddens.length === 0 ) {
									var form = document.querySelector( 'form[method="post"]' );
									if ( form ) {
										var created = document.createElement( 'input' );
										created.type = 'hidden';
										created.name = 'souq_checkout_deleted[]';
										created.value = deletedId;
										form.appendChild( created );
										hiddens = document.querySelectorAll( 'input[name="souq_checkout_deleted[]"]' );
									}
								}
								hiddens.forEach( function ( hidden ) {
									var existing = hidden.value.split( ',' ).filter( Boolean );
									if ( existing.indexOf( deletedId ) === -1 ) {
										existing.push( deletedId );
									}
									hidden.value = existing.join( ',' );
								} );
							}
							// Show the removed field as a pill right away (built-in fields only).
							if ( item.getAttribute( 'data-builtin' ) === '1' ) {
								var nameEl = item.querySelector( '.souq-field-item__name' );
								var label = nameEl ? nameEl.textContent.trim() : fieldId;
								var placeholderInput = item.querySelector( 'input[name$="[placeholder]"]' );
								var placeholder = placeholderInput ? placeholderInput.value : '';
								var typeSelect = item.querySelector( 'select[name$="[type]"]' );
								var type = typeSelect ? typeSelect.value : 'text';
								var requiredInput = item.querySelector( 'input[type="checkbox"][name$="[required]"]' );
								renderPill( fieldId, group, label, placeholder, type, requiredInput && requiredInput.checked );
							}
							item.remove();

						}
					}
						// Restore a deleted built-in field (pill button).
						// Use closest() so clicks land even on the plus icon or
						// label span inside the pill button.
						var pillBtn = e.target && e.target.closest( '.souq-field-restore' );
						if ( pillBtn ) {
							var btn = pillBtn;
							var fieldId = btn.getAttribute( 'data-field-id' );
							var group = btn.getAttribute( 'data-group' );
							if ( ! fieldId || ! group ) {
								return;
							}
							// Remove from the deleted-fields hidden inputs.
							document.querySelectorAll( 'input[name="souq_checkout_deleted[]"]' ).forEach( function ( hidden ) {
								var existing = hidden.value.split( ',' ).filter( Boolean );
								var idx = existing.indexOf( fieldId );
								if ( idx !== -1 ) {
									existing.splice( idx, 1 );
								}
								hidden.value = existing.join( ',' );
							} );
							// Remove the pill itself.
							btn.remove();
							// Re-insert the field into the field list.
							var section = document.querySelector( '.souq-field-section[data-group="' + group.replace( /[^a-z_]/gi, '' ) + '"]' );
							if ( ! section ) {
								return;
							}
							var list = section.querySelector( '.souq-field-list' );
							var template = document.getElementById( 'souq-field-item-template' );
							if ( ! list || ! template ) {
								return;
							}
							var orderInput = list.querySelector( 'input[name$="[order]"]:last-of-type' );
							var order = orderInput ? parseInt( orderInput.value, 10 ) + 10 : 999;
							var html = fillTemplate( template.innerHTML, {
								field_id: fieldId,
								group: group,
								label: btn.getAttribute( 'data-label' ) || '',
								placeholder: btn.getAttribute( 'data-placeholder' ) || '',
								order: order
							} );
							var div = document.createElement( 'div' );
							div.innerHTML = html;
							var item = div.firstElementChild;
							// Mark it as built-in so it never gets an 'enabled' checkbox.
							item.setAttribute( 'data-builtin', '1' );
							var requiredInput = item.querySelector( 'input[type="checkbox"][name$="[required]"]' );
							if ( requiredInput ) {
								requiredInput.checked = '1' === btn.getAttribute( 'data-required' );
							}
							list.insertBefore( item, list.querySelector( '.souq-field-add' ) );
							syncItem( item );
						}
				} );
				// Add new custom field.
				document.addEventListener( 'click', function ( e ) {
					var addBtn = e.target.closest( '.souq-field-add' );
					if ( ! addBtn ) {
						return;
					}
					var group = addBtn.getAttribute( 'data-group' );
					var list = addBtn.closest( '.souq-field-section' ).querySelector( '.souq-field-list' );
					var template = document.getElementById( 'souq-field-item-template' );
					if ( ! template || ! list ) {
						return;
					}
					var fieldId = 'souq_custom_' + nextCustom++;
					var html = fillTemplate( template.innerHTML, {
						field_id: fieldId,
						group: group,
						label: 'New field',
						placeholder: '',
						order: '999'
					} );
					var div = document.createElement( 'div' );
					div.innerHTML = html;
					addBtn.parentNode.insertBefore( div.firstElementChild, addBtn );
					syncItem( div.firstElementChild );
				} );
			} )();
			</script>
		</div>
		<?php
	}

	/**
	 * Check whether a field was deleted, with legacy unscoped ID support.
	 *
	 * @param string $field_id     Field ID.
	 * @param string $group        Checkout group.
	 * @param array  $deleted_ids  Deleted field IDs.
	 * @return bool
	 */
	private function is_checkout_field_deleted( $field_id, $group, $deleted_ids ) {
		$deleted_ids = (array) $deleted_ids;
		return in_array( $field_id, $deleted_ids, true )
			|| in_array( $group . ':' . $field_id, $deleted_ids, true );
	}

	/**
	 * Sanitize the list of deleted checkout field IDs.
	 *
	 * @param array $deleted Posted deleted field IDs.
	 * @return array
	 */
	private function sanitize_deleted_checkout_fields( $deleted ) {
		$clean = array();
		foreach ( (array) $deleted as $id ) {
			$id = sanitize_text_field( $id );
			// The JS stores deleted IDs comma-separated in a single input, so
			// split on commas to handle both PHP-rendered and JS-managed values.
			foreach ( explode( ',', $id ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part && ! in_array( $part, $clean, true ) ) {
					$clean[] = $part;
				}
			}
		}
		return array_values( $clean );
	}

	/**
	 * Sanitize and normalize the posted checkout config before saving.
	 *
	 * Enforces the constraints required by Souq's shipping system:
	 *  * State fields remain enabled because WooCommerce shipping zones may use
	 *    the address region when matching a destination.
	 *  * Country (billing_country / shipping_country) can only be disabled when
	 *    shipping is restricted to a single country; otherwise it must remain
	 *    selectable so WooCommerce can match shipping zones.
	 *  * Built-in WooCommerce fields are never allowed to drop out of the form:
	 *    they always remain enabled. Only custom fields the merchant added can
	 *    be disabled/removed via the 'enabled' checkbox.
	 *
	 * @param array $fields Posted fields config.
	 * @return array
	 */
		private function sanitize_checkout_config( $fields, $existing_fields = array() ) {
			$clean = array();

			$always_enabled = array( 'billing_state', 'shipping_state', 'billing_country', 'shipping_country' );
			$state_fields   = array( 'billing_state', 'shipping_state' );

			$builtin_fields = array();
			$default_fields = \Souq\Checkout_Customizer::default_fields();
			foreach ( $default_fields as $group => $group_defs ) {
				if ( is_array( $group_defs ) ) {
					$builtin_fields = array_merge( $builtin_fields, array_keys( $group_defs ) );
				}
			}
			foreach ( array_keys( $default_fields['billing'] ) as $field_id ) {
				if ( ! in_array( $field_id, array( 'billing_phone', 'billing_email' ), true ) ) {
					$builtin_fields[] = preg_replace( '/^billing_/', 'shipping_', $field_id );
				}
			}
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				if ( ! isset( $fields[ $group ] ) || ! is_array( $fields[ $group ] ) ) {
					continue;
				}
				foreach ( $fields[ $group ] as $field_id => $cfg ) {
					if ( ! is_array( $cfg ) ) {
						continue;
					}
					$field_id = sanitize_key( $field_id );
					if ( '' === $field_id ) {
						continue;
					}
					if ( ! in_array( $field_id, $builtin_fields, true )
						&& ! preg_match( '/^souq_custom_[0-9]+$/', $field_id ) ) {
						continue;
					}

					$default_cfg = isset( $default_fields[ $group ][ $field_id ] )
						? $default_fields[ $group ][ $field_id ]
						: array();
					if ( empty( $default_cfg ) && 'shipping' === $group ) {
						$billing_field_id = preg_replace( '/^shipping_/', 'billing_', $field_id );
						$default_cfg = isset( $default_fields['billing'][ $billing_field_id ] )
							? $default_fields['billing'][ $billing_field_id ]
							: array();
					}
					$existing_cfg = isset( $existing_fields[ $group ] ) && is_array( $existing_fields[ $group ] )
						&& isset( $existing_fields[ $group ][ $field_id ] ) && is_array( $existing_fields[ $group ][ $field_id ] )
						? $existing_fields[ $group ][ $field_id ]
						: array();
					// Disabled controls are absent from POST, so retain existing values and defaults.
					$cfg = array_merge( $default_cfg, $existing_cfg, $cfg );

					if ( in_array( $field_id, $state_fields, true ) ) {
						$state_defaults = $default_fields['billing']['billing_state'];
						foreach ( array( 'type', 'label', 'placeholder', 'required' ) as $key ) {
							$cfg[ $key ] = $state_defaults[ $key ];
						}
					}

					$enabled = ! empty( $cfg['enabled'] );
					
					// Built-in fields are always enabled — the 'enabled' checkbox only
					// exists for custom fields the merchant added.
					if ( in_array( $field_id, $builtin_fields, true ) ) {
						$enabled = true;
					}
					
					// Country and district are mandatory for shipping-zone matching.
					if ( in_array( $field_id, $always_enabled, true ) ) {
						$enabled = true;
					}

					$type = sanitize_key( $cfg['type'] ?? 'text' );
					if ( 0 === strpos( $field_id, 'souq_custom_' ) ) {
						$allowed_types = array( 'text', 'email', 'tel', 'textarea', 'checkbox' );
					} else {
						$allowed_types = array( 'text', 'email', 'tel', 'textarea', 'password', 'country', 'state', 'checkbox' );
					}
					if ( ! in_array( $type, $allowed_types, true ) ) {
						$type = 'text';
					}

					$clean_cfg = array(
						'enabled'    => $enabled,
						'label'      => sanitize_text_field( $cfg['label'] ?? '' ),
						'placeholder' => sanitize_text_field( $cfg['placeholder'] ?? '' ),
						'type'       => $type,
						'order'      => absint( $cfg['order'] ?? 999 ),
					);
					
					// Only persist 'required' when the merchant explicitly posted it.
					// An absent key means "don't override WooCommerce's default."
					if ( isset( $cfg['required'] ) ) {
						$clean_cfg['required'] = ! empty( $cfg['required'] );
					}
					
					$clean[ $group ][ $field_id ] = $clean_cfg;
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
