<?php
/**
 * Product-page sections that a merchant can show or hide from the admin
 * (Souq → Settings): the "You may also like" recommendations and the
 * customer reviews (comments). Each is its own switch.
 *
 * Recommendations used to be a Customizer checkbox. The option below is now
 * the source of truth; until it has been saved once, the old theme_mod is
 * honoured so an existing store keeps whatever it had chosen.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Product_Page_Settings {

	const GROUP = 'souq_product_page_settings';

	/** Switch key => option name. */
	const OPTIONS = array(
		'recommendations' => 'souq_show_recommendations',
		'reviews'         => 'souq_show_reviews',
	);

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Whether a product-page section is switched on.
	 *
	 * @param string $key 'recommendations' or 'reviews'.
	 * @return bool
	 */
	public static function enabled( $key ) {
		if ( ! isset( self::OPTIONS[ $key ] ) ) {
			return false;
		}

		$stored = get_option( self::OPTIONS[ $key ], null );

		if ( null === $stored ) {
			// Not saved yet: recommendations inherit the old Customizer
			// choice, reviews stay off (they were never shown before).
			return 'recommendations' === $key
				? (bool) get_theme_mod( 'souq_show_recommendations', true )
				: false;
		}

		return 'yes' === $stored;
	}

	public function register() {
		foreach ( self::OPTIONS as $option ) {
			register_setting(
				self::GROUP,
				$option,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_switch' ),
					'show_in_rest'      => false,
				)
			);
		}
	}

	public function sanitize_switch( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * The settings form, printed inside Souq → Settings.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$rows = array(
			'recommendations' => array(
				__( 'Recommendations', 'souq' ),
				__( 'Show the “You may also like” cards beneath a product. Choose the heading, how many to show and whether to fill from the same category in the Customizer; pick products per product in its editor.', 'souq' ),
			),
			'reviews'         => array(
				__( 'Customer reviews', 'souq' ),
				__( 'Show ratings and the review form on product pages. Shoppers can only post when WooCommerce → Settings → Products → “Enable product reviews” is on.', 'souq' ),
			),
		);
		?>
		<h2><?php esc_html_e( 'Product page sections', 'souq' ); ?></h2>
		<p><?php esc_html_e( 'Show or hide each section of the product page on its own.', 'souq' ); ?></p>
		<form method="post" action="options.php" class="souq-section-toggles">
			<?php settings_fields( self::GROUP ); ?>
			<table class="form-table" role="presentation">
				<tbody>
				<?php foreach ( $rows as $key => $row ) : ?>
					<?php $name = self::OPTIONS[ $key ]; ?>
					<tr>
						<th scope="row"><?php echo esc_html( $row[0] ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="no">
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( self::enabled( $key ) ); ?>>
								<?php esc_html_e( 'Show on product pages', 'souq' ); ?>
							</label>
							<p class="description"><?php echo esc_html( $row[1] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Save sections', 'souq' ) ); ?>
		</form>
		<?php
	}
}
