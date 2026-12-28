# Souq

<p align="center">
  <img src="docs/screenshots/homepage.png" alt="Souq WooCommerce theme homepage" width="100%">
</p>

**Souq** is a modular, re-skinable WooCommerce storefront theme for fashion and apparel. It combines an editorial photography-led layout with practical commerce features including variation swatches, size charts, product galleries, Ajax search, recommendations, and a configurable checkout.

[![Version](https://img.shields.io/badge/version-0.3.2-8b4a38)](https://github.com/2HAAS/souq/releases/tag/v0.3.2)
[![WordPress](https://img.shields.io/badge/WordPress-6.4%2B-21759b)](https://wordpress.org/)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-8.0%2B-96588a)](https://woocommerce.com/)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)

## Features

- **Fashion-first storefront** - Editorial layouts, portrait product imagery, and a focused card-less catalogue.
- **Variable product selectors** - Rectangular size buttons and circular colour swatches powered by WooCommerce variations.
- **Variation images** - Link a selected attribute term to an image from the product gallery.
- **Custom swatches** - Assign colours to WooCommerce attribute terms from the WordPress admin.
- **Product galleries** - Responsive thumbnails, keyboard-friendly controls, and variation-aware image updates.
- **Recommended products** - Display related merchandise with duplicate-product protection.
- **Size charts** - Maintain measurement tables with a tabbed, responsive purchasing panel.
- **Ajax search** - Fast storefront search with thumbnail results.
- **Configurable checkout** - Customize address fields and country availability; WooCommerce shipping zones control shipping methods and rates.
- **Editable order pages** - Order confirmation, thank you, failed payment, order error and cancellation pages, edited in the block editor.
- **Easy re-branding** - Configure brand colours, typography, logo, header behaviour, and homepage sections in the Customizer.
- **Block-ready content** - Includes theme JSON settings and a dedicated Souq product-grid block.
- **Accessibility** - Semantic templates, keyboard controls, visible focus states, and screen-reader-friendly variation controls.

## Requirements

| Requirement | Minimum |
| --- | --- |
| WordPress | 6.4 |
| WooCommerce | 8.0 |
| PHP | 8.0 |
| MySQL / MariaDB | Compatible with WordPress requirements |

## Installation

### Download a release

1. Download `Souq-0.3.2.zip` from the [latest release](https://github.com/2HAAS/souq/releases/tag/v0.3.2).
2. In WordPress, open **Appearance > Themes > Add New > Upload Theme**.
3. Upload the ZIP, install the theme, and activate it.
4. Install and activate the [WooCommerce](https://wordpress.org/plugins/woocommerce/) plugin.

### Install from Git

From your WordPress project root, clone the repository into the `wp-content/themes` directory:

```bash
cd wp-content/themes
git clone https://github.com/2HAAS/souq.git Souq
```

Activate **Souq** from **Appearance > Themes**, then activate WooCommerce.

## Store Setup

1. Open **Appearance > Customize**.
2. Configure the brand logo, identity colours, typography, layout, and header.
3. Create primary and footer menus under **Appearance > Menus**.
4. Add WooCommerce categories and variable products.
5. Assign colours to global attribute terms.
6. Open a variable product and use the **Souq Variation Images** panel to connect swatches with gallery images.
7. Configure homepage content and sections from the Souq Customizer controls.
8. Complete WooCommerce settings for currency, tax, shipping, and payment methods.

### Checkout Form Builder

The builder under **Souq > Checkout Form** customizes the classic WooCommerce checkout. The assigned Checkout page must use the `[woocommerce_checkout]` shortcode. The WooCommerce Checkout block is not affected by the builder; edit the assigned page and replace that block with the shortcode if you want to use Souq's field settings. After saving builder changes, clear any active page or site cache if checkout still shows the previous form.

The classic checkout places address, shipping, payment, and order notes in the left column. On desktop, the coupon form and live order summary share one panel in the right column. On mobile, that panel follows the checkout fields and appears before Terms and Place Order; WooCommerce shipping zones remain responsible for method selection and prices.

If you keep the WooCommerce Checkout block, its **Shipping Options**, **Payment Options**, and **Order Note** blocks belong inside **Checkout Fields**. Shipping choices appear only when an enabled shipping rate matches the customer's address and cart. Payment choices require at least one enabled payment method.

### Order Pages

**Souq > Order Pages** sets what shoppers see after they press Place Order. **Create missing pages** adds a ready-made page for each outcome, which you then edit like any other WordPress page:

| Page | Shown when |
| --- | --- |
| Order Confirmed | The order is Processing or Completed |
| Thank You | The order is On hold or Pending payment, for example a bank transfer |
| Payment Failed | The order's payment was declined (Failed) |
| Order Error | The checkout form was valid, but the order or payment could not be processed |
| Order Cancelled | The shopper cancelled at the payment provider |
| Order Not Found | The order link is wrong or no longer valid |

An outcome without a published page uses the built-in design. Text can include `{first_name}`, `{order_number}`, `{order_date}`, `{order_total}`, `{payment_method}`, `{email}` and `{site_name}`. Live order data comes from the Order Summary, Order Details, Order Error Message and Order Button blocks, or the `[souq_order_summary]`, `[souq_order_details]`, `[souq_order_message]` and `[souq_order_button]` shortcodes. Payment instructions and tracking still run if the Order Details block is removed.

The Order Error page opens from the classic checkout only. The WooCommerce Checkout block shows its own errors inline.

## Development

This is a standalone WordPress theme with no build-step dependency.

```text
Souq/
├── assets/
│   ├── css/
│   ├── icons/
│   ├── images/
│   └── js/
├── inc/
│   ├── blocks/
│   └── woocommerce/
├── template-parts/
├── woocommerce/
├── docs/
│   └── screenshots/
├── front-page.php
├── functions.php
├── screenshot.png
├── style.css
└── theme.json
```

Changes to PHP templates, CSS, or JavaScript are picked up by WordPress directly. The packaged theme should be validated against the supported WordPress, WooCommerce, and PHP versions before release.

## Project Structure

| Area | Responsibility |
| --- | --- |
| `assets/css` | Theme, layout, component, and WooCommerce styles |
| `assets/js` | Galleries, search, product interactions, and admin controls |
| `inc/` | Theme setup, Customizer settings, SEO, assets, and blocks |
| `inc/woocommerce/` | Commerce overrides and Souq-specific WooCommerce features |
| `template-parts/` | Header, footer, homepage, and product partials |
| `woocommerce/` | WooCommerce template overrides |

## Releases

Published releases, source tags, branch references, and downloadable binaries are available on the [GitHub Releases page](https://github.com/2HAAS/souq/releases).

## Contributing

1. Create a focused feature or fix branch.
2. Make and test the change against WordPress and WooCommerce.
3. Keep WooCommerce template overrides compatible with the theme contract.
4. Submit a pull request with screenshots for visible UI changes.

## License

Souq is distributed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html).
