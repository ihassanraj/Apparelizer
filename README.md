# Apparelizer

Apparelizer is a WooCommerce apparel customization package for selling decorated products with color variants, tier pricing, a browser-based designer, saved designs, print files, and a polished classic cart/checkout flow.

This repository is arranged like a clean `wp-content` package:

```text
Apparelizer/
├── plugins/
│   ├── pm-product-variants/
│   ├── pm-quote-calculator/
│   └── pm-designer/
├── themes/
│   └── premium-merchandise-child/
├── README.md
├── ADMIN-GUIDE.md
└── LICENSE
```

## What Is Included

- **Apparelizer Variants**: managed products, color swatches, four-view garment images, product gallery, and product print-area settings.
- **Apparelizer Pricing**: minimum order quantity, quantity tiers, print-color charges, and quote calculations.
- **Apparelizer Designer**: Fabric.js design modal, uploaded art, clipart, saved designs, per-color previews, print files, Buy Now flow, cart metadata, and order metadata.
- **Apparelizer child theme**: Storefront child theme templates and styling for the product page, cart, checkout review, and special instructions.

## Requirements

- WordPress 6.4 or newer
- WooCommerce 8.0 or newer
- PHP 8.1 or newer
- Storefront parent theme installed separately
- WooCommerce classic Cart and Checkout rendering

## Installation

1. Copy the three folders in `plugins/` into your site's `wp-content/plugins/` directory.
2. Copy `themes/premium-merchandise-child/` into `wp-content/themes/`.
3. Install and activate WooCommerce.
4. Install the Storefront parent theme.
5. Activate the Apparelizer child theme.
6. Activate the plugins in this order:
   - Apparelizer Variants
   - Apparelizer Pricing
   - Apparelizer Designer
7. Open **Apparelizer** in the WordPress admin menu and follow the setup checklist.

## Important Cart And Checkout Rule

Apparelizer currently requires WooCommerce classic Cart and Checkout rendering.

Supported:

- `[woocommerce_cart]`
- `[woocommerce_checkout]`
- WooCommerce Classic Cart block
- WooCommerce Classic Checkout block

Not supported yet:

- Modern WooCommerce Cart Block
- Modern WooCommerce Checkout Block

The modern blocks use Store API templates and can bypass the current cart/checkout templates, hiding Apparelizer previews, colors, special instructions, and cart polish.

## Documentation

Read [ADMIN-GUIDE.md](ADMIN-GUIDE.md) for the setup order, product configuration, pricing setup, print-area settings, media policy, and launch QA checklist.

## Open Source License

Apparelizer is released under the GNU General Public License v2.0 or later. See [LICENSE](LICENSE).

