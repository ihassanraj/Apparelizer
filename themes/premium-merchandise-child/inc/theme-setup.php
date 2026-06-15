<?php
/**
 * Theme setup — theme supports, menus, text domain.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', 'pm_theme_setup' );
/**
 * Register theme supports and load text domain.
 *
 * WooCommerce gallery zoom/lightbox/slider are declared so Storefront picks them up.
 * Plugin A may dequeue the parent gallery JS once its own gallery is functional; keep
 * the supports declared so the toggle is purely a script-dequeue concern.
 *
 * @return void
 */
function pm_theme_setup() {
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support(
		'html5',
		array( 'search-form', 'gallery', 'caption', 'style', 'script' )
	);

	add_theme_support(
		'custom-logo',
		array(
			'height'      => 48,
			'width'       => 200,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);

	register_nav_menus(
		array(
			'pm_primary' => __( 'Primary (Home + Contact)', 'apparelizer' ),
			'pm_footer'  => __( 'Footer', 'apparelizer' ),
		)
	);

	load_child_theme_textdomain( 'apparelizer', PM_CHILD_DIR . '/languages' );
}
