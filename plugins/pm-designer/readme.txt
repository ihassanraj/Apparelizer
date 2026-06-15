=== Apparelizer Designer ===
Contributors: apparelizer
Requires at least: 6.4
Requires PHP: 8.1
Tested up to: 6.6
WC requires at least: 8.0
Stable tag: 0.1.0
License: Proprietary

Customer design tool, saved designs, cart writer, preview pipeline, and print-file export for Apparelizer.

== Description ==

Apparelizer Designer owns the customer customization and buy path:

Design Now -> canvas editing -> Edit Quantity -> Estimated Price Summary -> Buy Now -> cart -> checkout -> order metadata.

The plugin stores saved designs in the private `pm_design` post type, generates per-color cart previews, writes cart/order metadata, and attaches print files for fulfillment.

== What This Plugin Owns ==

* Fabric.js designer modal.
* Text, uploaded art, clipart, layers, per-side canvas state, and mobile designer UI.
* `pm_design` saved design records.
* Manual Save and logged-in auto-save.
* Guest save policy and anonymous cleanup.
* Buy Now AJAX endpoint.
* Cart line creation and `_pm_*` design/order meta.
* Per-color preview attachments.
* Print-file attachments.
* Media Library hiding and generated-media tag backfill.
* Classic Cart/Checkout compatibility checks.
* Apparelizer Dashboard.

== Cart And Checkout Requirement ==

Supported for MVP:

* `[woocommerce_cart]`
* `[woocommerce_checkout]`
* WooCommerce Classic Cart block
* WooCommerce Classic Checkout block

Not supported for MVP:

* Modern WooCommerce Cart Block
* Modern WooCommerce Checkout Block

Modern blocks bypass parts of the custom cart and checkout template flow.

== Save And Media Policy ==

Logged-in users auto-save after idle changes.

Guests must click Save intentionally. Anonymous saved designs prune after 3 days with their preview and print-file attachments.

Generated preview and print-file attachments are tagged with `_pm_design_attachment` so normal Media Library views stay clean. The Apparelizer Dashboard includes a safe backfill action for older generated media.

== Operator QA Flow ==

Before launch, test:

* Design with text and art.
* Quantity across multiple colors and sizes.
* Estimate summary.
* Buy Now.
* Cart previews, colors, size breakdowns, prices, and Special Instructions.
* Checkout previews and totals.
* Order admin metadata.
* Customer/admin emails.

== Developer Notes ==

Keep internal `pm_`, `_pm_`, `PM_`, `PMDesigner`, cart meta, order meta, text domains, and plugin folders stable until a deliberate migration exists.

Visible labels should say Apparelizer.

== Dependencies ==

* WooCommerce
* Apparelizer Variants
* Apparelizer Pricing

== Changelog ==

= 0.1.0 =
* Designer modal, saved designs, cart writer, print-file pipeline, mobile UI, dashboard, compatibility checks, generated-media cleanup, and Apparelizer visible rebrand.

