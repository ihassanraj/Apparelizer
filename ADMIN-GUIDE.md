# Apparelizer Admin Guide

This guide is for store owners, operators, and support teams setting up Apparelizer inside WordPress.

## Setup Order

1. Activate WooCommerce.
2. Install the Storefront parent theme.
3. Activate the Apparelizer child theme.
4. Activate Apparelizer Variants, Apparelizer Pricing, and Apparelizer Designer.
5. Open **Apparelizer** in wp-admin.
6. Enable one WooCommerce product for Apparelizer.
7. Add product colors and four-view garment images.
8. Review product print areas.
9. Set real pricing tiers and minimum order quantity.
10. Confirm Cart and Checkout use classic WooCommerce rendering.
11. Run a full design-to-checkout test.

## Product Setup

Open the WooCommerce product editor and use the **Apparelizer Product** panel to enable the customizer for a product.

After the product is enabled, use **Apparelizer Color Variants** to configure:

- Color name
- Hex color
- Front image
- Back image
- Left sleeve image
- Right sleeve image
- Stock status
- Default color

Every live color should have all four images. Missing images can cause incomplete previews in the designer, quantity screen, cart, checkout, and order records.

## Print Areas

Managed products include an **Apparelizer Print Areas** panel in the product editor.

Each side has:

- X
- Y
- Width
- Height

Coordinates use the Apparelizer designer canvas size: `600 x 750`.

X/Y are the top-left corner of the printable area. Width/Height control the size of the box. These settings control both the visible print mask and the customer placement limit in the designer.

Use small changes, save the product, then test the designer.

## Pricing Setup

Open **WooCommerce → Apparelizer Pricing**.

Configure:

- Minimum order quantity
- Quantity tiers
- Unit prices
- 1-color through 6-color print charges
- Full-color print charge

The quote calculator is informational on the product page. The Designer Buy Now flow verifies pricing server-side before writing cart lines.

## Cart And Checkout Compatibility

Apparelizer requires classic WooCommerce Cart and Checkout rendering for the current version.

Use one of these on the Cart page:

- `[woocommerce_cart]`
- WooCommerce Classic Cart block

Use one of these on the Checkout page:

- `[woocommerce_checkout]`
- WooCommerce Classic Checkout block

Do not use the modern WooCommerce Cart Block or Checkout Block until a Store API compatibility layer exists.

## Saved Designs And Generated Media

- Logged-in users can auto-save designs.
- Guests must click Save intentionally.
- Anonymous saved designs are temporary and are pruned after 3 days.
- Generated preview and print-file attachments are tagged as Apparelizer media.
- Tagged generated media is hidden from the normal WordPress Media Library.
- The Apparelizer Dashboard can backfill tags for older generated files.

## Full Launch QA

Before going live, test this flow:

1. Open the product page.
2. Select at least three colors.
3. Open the designer.
4. Add text, uploaded art, or clipart.
5. Continue to Edit Quantity.
6. Enter quantities across multiple colors and sizes.
7. Open Estimated Price Summary.
8. Confirm every selected color shows the design preview.
9. Click Buy Now.
10. Confirm cart lines show the correct color, design preview, sizes, price, and Special Instructions field.
11. Continue to checkout.
12. Confirm checkout review shows the correct color and design preview per line.
13. Place a test order.
14. Confirm order admin and emails include design previews, source design data, print files, sizes, pricing, and special instructions.

## Troubleshooting

### The admin shows “Apparelizer setup needs attention”

Open **Apparelizer** or **WooCommerce → Apparelizer Designer** and review the Cart/Checkout compatibility table. The Cart and Checkout pages must use supported classic rendering.

### The color picker does not open

Hard-refresh wp-admin and clear any admin cache. The color picker depends on WordPress' built-in color picker scripts.

### Cart or checkout shows the wrong preview

Confirm the site is using classic Cart and Checkout rendering. Then run a fresh design-to-cart test after clearing browser cache.

### Add to cart asks “Leave site?”

Update Apparelizer Designer to the latest files. Buy Now should mark the successful cart redirect as intentional navigation.

