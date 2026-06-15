<?php
/**
 * Single product wrapper override.
 *
 * Mirrors the WooCommerce template but uses our header/footer pair and lets
 * content-single-product.php do the actual page composition. Plugins hook
 * into woocommerce_before_main_content / after_main_content / single_product_summary
 * as usual.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

get_header( 'shop' );

/**
 * Hook: woocommerce_before_main_content.
 *
 * Storefront normally prints the breadcrumb here. We keep the hook so plugins
 * can opt in.
 */
do_action( 'woocommerce_before_main_content' );

while ( have_posts() ) :
	the_post();
	wc_get_template_part( 'content', 'single-product' );
endwhile;

/**
 * Hook: woocommerce_after_main_content.
 */
do_action( 'woocommerce_after_main_content' );

/**
 * Hook: woocommerce_sidebar.
 *
 * Single-product page is full width; no sidebar is rendered in the layout, but
 * the hook is preserved so themes/plugins that depend on it continue to work.
 */
do_action( 'woocommerce_sidebar' );

get_footer( 'shop' );
