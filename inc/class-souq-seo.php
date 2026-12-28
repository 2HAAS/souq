<?php
/**
 * SEO foundations: meta description, Open Graph / Twitter Card tags, and
 * WebSite structured data. Defers entirely to an active SEO plugin (Yoast,
 * Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, Squirrly,
 * SmartCrawl, Jetpack SEO, or any plugin answering the souq_seo_plugin_active
 * filter) rather than emitting competing tags — WooCommerce's own
 * WC_Structured_Data class already covers Product JSON-LD, so this class
 * does not duplicate that.
 *
 * @package Souq
 */

namespace Souq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEO {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Decided once the request is parsed, so a plugin or child theme can
		// still answer the souq_seo_plugin_active filter.
		add_action( 'template_redirect', array( $this, 'register' ) );
	}

	/**
	 * Print the theme's tags only when no SEO plugin prints its own.
	 */
	public function register() {
		// Meta's catalog tags are not printed by general SEO plugins, so
		// they are added either way.
		add_action( 'wp_head', array( $this, 'output_catalog_tags' ), 4 );

		if ( self::seo_plugin_active() ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'output_meta_description' ), 1 );
		add_action( 'wp_head', array( $this, 'output_social_tags' ), 2 );
		add_action( 'wp_head', array( $this, 'output_website_schema' ), 3 );
	}

	/**
	 * Whether an SEO plugin that prints its own meta description, social
	 * and structured-data tags is active. The theme then prints none, so
	 * there are no duplicate or conflicting tags.
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		$active = defined( 'WPSEO_VERSION' )                                  // Yoast SEO.
			|| defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) // Rank Math.
			|| defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' )    // All in One SEO.
			|| defined( 'SEOPRESS_VERSION' )                                 // SEOPress.
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' )                        // The SEO Framework.
			|| defined( 'SLIM_SEO_VER' )                                     // Slim SEO.
			|| defined( 'SQ_VERSION' )                                       // Squirrly SEO.
			|| defined( 'SMARTCRAWL_VERSION' ) || defined( 'WDS_VERSION' )   // SmartCrawl.
			|| defined( 'PREMIUM_SEO_PACK_VERSION' )                         // Premium SEO Pack.
			|| ( class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_module_active' ) && \Jetpack::is_module_active( 'seo-tools' ) ); // Jetpack SEO.

		/**
		 * Filter whether an SEO plugin handles the meta tags, so the theme
		 * prints none. Return true for an SEO plugin the theme does not know.
		 *
		 * @param bool $active Whether a known SEO plugin is active.
		 */
		return (bool) apply_filters( 'souq_seo_plugin_active', $active );
	}

	private function get_description() {
		if ( is_singular() ) {
			global $post;
			if ( $post instanceof \WP_Post ) {
				// Never derive public meta from content the visitor can't read.
				if ( post_password_required( $post ) ) {
					return get_bloginfo( 'description' );
				}
				if ( $post->post_excerpt ) {
					return wp_strip_all_tags( $post->post_excerpt );
				}
				if ( is_singular( 'product' ) ) {
					$product = wc_get_product( $post->ID );
					if ( $product && $product->get_short_description() ) {
						return wp_strip_all_tags( $product->get_short_description() );
					}
				}
				return wp_trim_words( wp_strip_all_tags( $post->post_content ), 30 );
			}
		}

		if ( is_shop() ) {
			$shop_page = get_post( wc_get_page_id( 'shop' ) );
			if ( $shop_page && $shop_page->post_excerpt ) {
				return wp_strip_all_tags( $shop_page->post_excerpt );
			}
		}

		if ( is_product_category() || is_product_tag() ) {
			return wp_strip_all_tags( term_description() );
		}

		return get_bloginfo( 'description' );
	}

	private function get_image() {
		if ( is_singular() && post_password_required() ) {
			return '';
		}

		if ( is_singular( 'product' ) ) {
			global $post;
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				$image_id = $product->get_image_id();
				if ( $image_id ) {
					$src = wp_get_attachment_image_url( $image_id, 'souq-product-gallery' );
					if ( $src ) {
						return $src;
					}
				}
			}
		}

		if ( is_singular() && has_post_thumbnail() ) {
			$src = get_the_post_thumbnail_url( null, 'large' );
			if ( $src ) {
				return $src;
			}
		}

		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$src = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			if ( $src ) {
				return $src;
			}
		}

		return '';
	}

	public function output_meta_description() {
		$description = trim( $this->get_description() );
		if ( '' === $description ) {
			return;
		}
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_trim_words( $description, 35 ) ) );
	}

	public function output_social_tags() {
		$title       = wp_get_document_title();
		$description = wp_trim_words( trim( $this->get_description() ), 35 );
		$image       = $this->get_image();
		$url         = is_singular() ? get_permalink() : home_url( add_query_arg( array(), $GLOBALS['wp']->request ) );
		$type        = is_singular( 'product' ) ? 'product' : ( is_singular() ? 'article' : 'website' );
		?>
		<meta property="og:type" content="<?php echo esc_attr( $type ); ?>">
		<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
		<meta property="og:description" content="<?php echo esc_attr( $description ); ?>">
		<meta property="og:url" content="<?php echo esc_url( $url ); ?>">
		<meta property="og:site_name" content="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
		<?php if ( $image ) : ?>
			<meta property="og:image" content="<?php echo esc_url( $image ); ?>">
		<?php endif; ?>
		<meta name="twitter:card" content="<?php echo esc_attr( $image ? 'summary_large_image' : 'summary' ); ?>">
		<meta name="twitter:title" content="<?php echo esc_attr( $title ); ?>">
		<meta name="twitter:description" content="<?php echo esc_attr( $description ); ?>">
		<?php if ( is_singular( 'product' ) && ! post_password_required() ) : ?>
			<?php
			global $post;
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				printf( '<meta property="product:price:amount" content="%s">' . "\n", esc_attr( $product->get_price() ) );
				printf( '<meta property="product:price:currency" content="%s">' . "\n", esc_attr( get_woocommerce_currency() ) );
			}
			?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Product tags Meta's pixel reads to match events to catalog items
	 * (Commerce Manager's "catalog match rate"): the catalog ID, the item
	 * group of a variable product, availability, condition and brand.
	 */
	public function output_catalog_tags() {
		if ( ! is_singular( 'product' ) || post_password_required() || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product ) {
			return;
		}

		// A variable product is not a catalog item itself: its variations
		// are, grouped under the parent's ID. The page describes the default
		// variation (or the first one on sale) as the item.
		$item = $product;
		if ( $product->is_type( 'variable' ) ) {
			$item = self::representative_variation( $product );
		}

		$tags = array(
			'product:retailer_item_id' => $item ? self::catalog_id( $item ) : '',
			'product:item_group_id'    => $product->is_type( 'variable' ) ? self::catalog_id( $product ) : '',
			'product:availability'     => self::availability( $item ? $item : $product ),
			'product:condition'        => 'new',
			'product:brand'            => get_bloginfo( 'name' ),
		);

		/**
		 * Filter the Meta catalog tags printed on a product page.
		 *
		 * @param array       $tags    Property => content.
		 * @param \WC_Product $product Product.
		 */
		$tags = (array) apply_filters( 'souq_catalog_meta_tags', $tags, $product );

		foreach ( $tags as $property => $content ) {
			if ( '' !== (string) $content ) {
				printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $property ), esc_attr( $content ) );
			}
		}
	}

	/**
	 * The variation a variable product page stands for: the default
	 * attributes' variation, otherwise the first one in stock, otherwise
	 * the first one.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return \WC_Product|null
	 */
	private static function representative_variation( $product ) {
		$defaults = $product->get_default_attributes();
		if ( $defaults && class_exists( '\WC_Data_Store' ) ) {
			$prefixed = array();
			foreach ( $defaults as $name => $value ) {
				$prefixed[ 'attribute_' . $name ] = $value;
			}
			$id = \WC_Data_Store::load( 'product' )->find_matching_product_variation( $product, $prefixed );
			if ( $id && ( $variation = wc_get_product( $id ) ) ) {
				return $variation;
			}
		}

		$first = null;
		foreach ( $product->get_visible_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation ) {
				continue;
			}
			if ( $variation->is_in_stock() ) {
				return $variation;
			}
			$first = $first ? $first : $variation;
		}
		return $first;
	}

	/**
	 * Meta availability value for a product.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	private static function availability( $product ) {
		if ( $product->is_on_backorder() ) {
			return 'available for order';
		}
		return $product->is_in_stock() ? 'in stock' : 'out of stock';
	}

	/**
	 * The product's ID in the Meta catalog.
	 *
	 * Facebook for WooCommerce, when active, decides it (SKU_ID, or
	 * wc_post_id_ID without a SKU), so the tags match the catalog it syncs
	 * and the events it sends. Otherwise the WooCommerce product ID, as
	 * PixelYourSite sends by default. A store whose catalog uses SKUs
	 * can switch with the souq_catalog_retailer_id filter.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function catalog_id( $product ) {
		if ( class_exists( '\WC_Facebookcommerce_Utils' ) && method_exists( '\WC_Facebookcommerce_Utils', 'get_fb_retailer_id' ) ) {
			$id = \WC_Facebookcommerce_Utils::get_fb_retailer_id( $product );
		} else {
			$id = (string) $product->get_id();
		}

		/**
		 * Filter the product's ID in the Meta catalog. Match it to the
		 * "ID" column of the catalog in Commerce Manager.
		 *
		 * @param string      $id      Catalog ID.
		 * @param \WC_Product $product Product.
		 */
		return (string) apply_filters( 'souq_catalog_retailer_id', $id, $product );
	}

	public function output_website_schema() {
		if ( ! is_front_page() ) {
			return;
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'WebSite',
			'name'     => get_bloginfo( 'name' ),
			'url'      => home_url( '/' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term}&post_type=product' ),
				),
				'query-input' => 'required name=search_term',
			),
		);

		printf( '<script type="application/ld+json">%s</script>' . "\n", wp_json_encode( $schema ) );
	}
}
