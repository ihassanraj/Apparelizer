=== Apparelizer Pricing ===
Contributors: apparelizer
Requires at least: 6.4
Requires PHP: 8.1
Tested up to: 6.6
WC requires at least: 8.0
Stable tag: 0.1.0
License: Proprietary

Tier pricing and per-side print-color charges for Apparelizer.

== Description ==

Apparelizer Pricing owns the pricing rules and quote engine for the store. It powers the product-page quote card and provides the server-side pricing authority used by Apparelizer Designer during Buy Now.

The plugin is intentionally not a cart writer. Apparelizer Designer owns the customer buy path and writes verified pricing meta to cart lines after calling the quote engine.

== What This Plugin Owns ==

* `pm_pricing_rules` option.
* Pricing schema v2.
* Quantity tiers.
* Minimum order quantity.
* Per-side print-color charges for 1c through 6c and Full Color.
* `PM_Quote_Engine::unit_price()`.
* Quote AJAX endpoint.
* Product-page quote card.

== What This Plugin Does Not Own ==

* Product color data.
* Designer canvas state.
* Cart item creation.
* Saved design records.
* Checkout templates.

== Operator Notes ==

Quantity tiers use the grand total across all colors and sizes. For example, a customer ordering 12 aqua shirts and 12 black shirts is priced at the 24-shirt tier.

Full Color should be used for photos or designs with more than six ink colors.

Before launch, replace demo tier amounts and print-color charges with real pricing.

== Developer Notes ==

Apparelizer Designer should continue to call `PM_Quote_Engine::unit_price()` server-side before writing cart lines. Do not duplicate pricing logic in the designer.

Keep `pm_pricing_rules` and `PM_Quote_Engine` stable until a planned migration exists.

== Dependencies ==

* WooCommerce
* Apparelizer Variants

== Changelog ==

= 0.1.0 =
* Pricing editor with MOQ, nine demo tiers, print-color charges, and quote engine.
* Apparelizer visible rebrand.

