=== Apparelizer Variants ===
Contributors: apparelizer
Requires at least: 6.4
Requires PHP: 8.1
Tested up to: 6.6
WC requires at least: 8.0
Stable tag: 0.2.0
License: Proprietary

Product color data, swatch grid, and four-view garment gallery for Apparelizer.

== Description ==

Apparelizer Variants is the dependency root for the Apparelizer system. It owns managed product selection, color metadata, swatches, product gallery images, per-product print areas, and shared helper functions consumed by Apparelizer Pricing and Apparelizer Designer.

It intentionally does not use WooCommerce product variations. Apparelizer stores color data in product meta so large color sets stay manageable in wp-admin.

== What This Plugin Owns ==

* Managed product IDs via `pm_managed_product_ids`.
* Variant color data via `_pm_variants`.
* Product print areas via `_pm_print_areas`.
* The storefront swatch grid and four-view gallery.
* `_pm_color` cart item meta.
* Shared helper namespace `PM\Shared\Helpers`.
* Product edit metabox for enabling Apparelizer and editing color data.
* Demo product seed/reset tools.
* Variant image sync into the Media Library.

== What This Plugin Does Not Own ==

* Pricing rules and quote math.
* Designer canvas or saved design records.
* Cart line pricing.
* Checkout display templates.

== Operator Notes ==

Each live color should have front, back, left sleeve, and right sleeve images. Missing images can cause incomplete previews in the designer, quantity screen, cart, and checkout.

Managed products also include an Apparelizer Print Areas panel. Review the front, back, left sleeve, and right sleeve X/Y/Width/Height fields before launch so the designer mask matches the product photos.

Before launch, replace demo image URLs with local, licensed images. Use the sync tool to copy external demo images into the Media Library when needed.

== Developer Notes ==

Keep internal `pm_`, `_pm_`, and `PM_` identifiers stable until a migration exists. Visible labels may say Apparelizer, but stored options, post meta, cart meta, events, and helper APIs are part of the current data contract.

== Dependencies ==

* WooCommerce

== Changelog ==

= 0.2.0 =
* Apparelizer visible rebrand.
* Managed-product metabox and 55-color demo flow.
* Variant image sync support.
