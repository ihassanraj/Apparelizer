<?php
/**
 * Storefront parent-theme overrides.
 *
 * Removes Storefront features that don't apply to a single-product site:
 * homepage product/category blocks, footer credit, handheld footer bar.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'pm_remove_storefront_features' );
/**
 * Remove default Storefront homepage and footer hooks.
 *
 * @return void
 */
function pm_remove_storefront_features() {
	remove_action( 'homepage', 'storefront_homepage_content', 10 );
	remove_action( 'homepage', 'storefront_product_categories', 20 );
	remove_action( 'homepage', 'storefront_recent_products', 30 );
	remove_action( 'homepage', 'storefront_featured_products', 40 );
	remove_action( 'homepage', 'storefront_popular_products', 50 );
	remove_action( 'homepage', 'storefront_on_sale_products', 60 );
	remove_action( 'homepage', 'storefront_best_selling_products', 70 );

	remove_action( 'storefront_footer', 'storefront_credit', 20 );
	remove_action( 'storefront_footer', 'storefront_handheld_footer_bar', 999 );
}

add_action( 'wp', 'pm_suppress_summary_hooks_on_managed_product' );
/**
 * Remove WooCommerce summary hooks that don't apply to managed products.
 *
 * On managed products the pricing is dynamic (calculator) and the buy flow
 * goes through Calculate, not the standard Add-to-Cart. The short description
 * moves to the Product Overview "Features" column. Meta clutter (categories,
 * tags) is removed because the site has one product.
 *
 * Runs on `wp` so `is_product()` / front-page detection is resolved before we
 * touch the hooks.
 *
 * @return void
 */
function pm_suppress_summary_hooks_on_managed_product(): void {
	if ( ! pm_is_managed_product_page() ) {
		return;
	}
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30 );
	remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
}

add_action( 'wp_enqueue_scripts', 'pm_dequeue_storefront_scripts', 99 );
/**
 * Dequeue WooCommerce/Storefront gallery scripts on managed product pages.
 *
 * Plugin A's variant-aware gallery replaces the default Woo gallery.
 *
 * @return void
 */
function pm_dequeue_storefront_scripts() {
	if ( ! pm_is_managed_product_page() ) {
		return;
	}
	wp_dequeue_script( 'flexslider' );
	wp_dequeue_script( 'photoswipe' );
	wp_dequeue_script( 'photoswipe-ui-default' );
	wp_dequeue_script( 'zoom' );
	wp_dequeue_style( 'photoswipe' );
	wp_dequeue_style( 'photoswipe-default-skin' );
}

add_action( 'wp', 'pm_remove_photoswipe_markup', 11 );
/**
 * Remove WooCommerce's PhotoSwipe fullscreen-dialog markup from wp_footer.
 *
 * Dequeueing the photoswipe scripts (above) stops the lightbox from working
 * but does NOT remove the `<div id="photoswipe-fullscreen-dialog" class="pswp">`
 * markup itself, which WC prints via its own `wp_footer` action. That hidden
 * dialog renders ~55px of empty layout below the footer because its inner
 * `.pswp__ui--hidden` div is still `display:block`. Unhook the action so the
 * markup never reaches the DOM. Runs on `wp` (after pm_is_managed_product_page
 * can resolve) at priority 11 so it fires after WC has wired its own hooks.
 *
 * @return void
 */
function pm_remove_photoswipe_markup(): void {
	if ( ! pm_is_managed_product_page() ) {
		return;
	}
	remove_action( 'wp_footer', 'woocommerce_photoswipe' );
}

/**
 * Whether the current page is a managed product (single or front page).
 *
 * Uses `get_queried_object_id()` rather than `global $product` because this
 * helper is called from `wp_enqueue_scripts`, which fires before the main
 * loop runs `the_post()` — and WooCommerce only populates `global $product`
 * once the loop is entered. Reading the queried object ID works at every
 * stage of the request, so CSS/JS reliably enqueue on `/product/[slug]/`.
 *
 * @return bool
 */
function pm_is_managed_product_page(): bool {
	// WC may be inactive — `is_product()` is a WC conditional that fatals
	// when WC isn't loaded. Bail before touching it. Without this guard,
	// disabling WC takes the front-end down (white screen on every page).
	if ( ! function_exists( 'is_product' ) ) {
		return false;
	}
	if ( ! is_product() && ! is_front_page() ) {
		return false;
	}
	$ids = pm_get_managed_product_ids();
	if ( empty( $ids ) ) {
		return false;
	}
	if ( is_front_page() ) {
		return 1 === count( $ids );
	}
	$queried_id = (int) get_queried_object_id();
	return $queried_id > 0 && in_array( $queried_id, $ids, true );
}

add_filter( 'body_class', 'pm_front_page_body_classes' );
/**
 * Add WooCommerce body classes when the front page renders a single product.
 *
 * front-page.php sets up WC globals and includes the single-product template,
 * but WC's own body-class logic only fires on is_product() pages. We bridge
 * the gap so WC + Storefront CSS targets apply.
 *
 * @param string[] $classes Existing body classes.
 * @return string[]
 */
function pm_front_page_body_classes( array $classes ): array {
	if ( ! is_front_page() ) {
		return $classes;
	}
	$ids = pm_get_managed_product_ids();
	if ( 1 === count( $ids ) ) {
		$classes[] = 'woocommerce';
		$classes[] = 'woocommerce-page';
		$classes[] = 'single-product';
	} elseif ( count( $ids ) > 1 ) {
		$classes[] = 'woocommerce';
		$classes[] = 'woocommerce-page';
	}
	return $classes;
}

add_action( 'wp_enqueue_scripts', 'pm_front_page_wc_scripts' );
/**
 * Ensure WooCommerce single-product scripts load on the front page.
 *
 * WC conditionally enqueues wc-single-product only on is_product() pages.
 * Since our front page renders a product via front-page.php, we enqueue
 * it here so Add to Cart and gallery JS work.
 *
 * @return void
 */
function pm_front_page_wc_scripts(): void {
	if ( ! is_front_page() ) {
		return;
	}
	$ids = pm_get_managed_product_ids();
	if ( ! empty( $ids ) ) {
		wp_enqueue_script( 'wc-single-product' );
	}
}
