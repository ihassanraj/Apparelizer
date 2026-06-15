<?php
/**
 * Enqueue parent + child theme assets.
 *
 * Load order: parent style → tokens.css → child style → page-conditional sheets.
 * Tokens must load before any sheet that references --pm-* custom properties.
 *
 * Asset versions use filemtime() so browser caches are busted automatically
 * whenever a file changes — no manual version bumps required.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'pm_enqueue_assets' );
/**
 * Register and enqueue parent, tokens, child, and page-conditional assets.
 *
 * @return void
 */
function pm_enqueue_assets() {
	$parent = wp_get_theme( 'storefront' );

	wp_enqueue_style(
		'storefront-parent',
		get_template_directory_uri() . '/style.css',
		array(),
		$parent->exists() ? $parent->get( 'Version' ) : PM_CHILD_VERSION
	);

	wp_enqueue_style(
		'pm-tokens',
		PM_CHILD_URI . '/assets/css/tokens.css',
		array( 'storefront-parent' ),
		pm_asset_ver( PM_CHILD_DIR . '/assets/css/tokens.css' )
	);

	wp_enqueue_style(
		'premium-merchandise-child',
		get_stylesheet_uri(),
		array( 'pm-tokens' ),
		pm_asset_ver( PM_CHILD_DIR . '/style.css' )
	);

	wp_enqueue_style(
		'pm-header-footer',
		PM_CHILD_URI . '/assets/css/header-footer.css',
		array( 'premium-merchandise-child' ),
		pm_asset_ver( PM_CHILD_DIR . '/assets/css/header-footer.css' )
	);

	if ( pm_is_product_page() ) {
		wp_enqueue_style(
			'pm-product-page',
			PM_CHILD_URI . '/assets/css/product-page.css',
			array( 'premium-merchandise-child' ),
			pm_asset_ver( PM_CHILD_DIR . '/assets/css/product-page.css' )
		);
	}

	/*
	 * Phase 2 cleanup (2026-06-04) — header-footer.css was split into
	 * cart.css / checkout.css / wc-defaults.css so non-shopping pages
	 * don't carry 600+ unused lines of cart/checkout/WC CSS.
	 *
	 * wc-defaults.css holds rules that apply across every WC frontend
	 * page (cart-thumb composite, WC notices, WC block-image fits). It
	 * loads alongside cart.css and checkout.css so each page gets only
	 * the bytes it actually needs.
	 */
	if ( pm_is_wc_frontend_page() ) {
		wp_enqueue_style(
			'pm-wc-defaults',
			PM_CHILD_URI . '/assets/css/wc-defaults.css',
			array( 'premium-merchandise-child' ),
			pm_asset_ver( PM_CHILD_DIR . '/assets/css/wc-defaults.css' )
		);
	}

	if ( function_exists( 'is_cart' ) && is_cart() ) {
		wp_enqueue_style(
			'pm-cart',
			PM_CHILD_URI . '/assets/css/cart.css',
			array( 'pm-wc-defaults' ),
			pm_asset_ver( PM_CHILD_DIR . '/assets/css/cart.css' )
		);
		// QA round 20 (2026-06-05) — cart.js drives the Special-Instructions
		// auto-save AJAX call and the Clear-cart confirm() prompt. Loaded only
		// on the cart page so non-cart visits don't pay the bytes.
		wp_enqueue_script(
			'pm-cart',
			PM_CHILD_URI . '/assets/js/cart.js',
			array(),
			pm_asset_ver( PM_CHILD_DIR . '/assets/js/cart.js' ),
			true
		);
		wp_localize_script(
			'pm-cart',
			'PMCart',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pm-cart' ),
			)
		);
	}

	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		wp_enqueue_style(
			'pm-checkout',
			PM_CHILD_URI . '/assets/css/checkout.css',
			array( 'pm-wc-defaults' ),
			pm_asset_ver( PM_CHILD_DIR . '/assets/css/checkout.css' )
		);
	}

	wp_enqueue_script(
		'pm-theme',
		PM_CHILD_URI . '/assets/js/theme.js',
		array(),
		pm_asset_ver( PM_CHILD_DIR . '/assets/js/theme.js' ),
		true
	);
}

/**
 * Whether the current request is any WooCommerce frontend page where
 * wc-defaults.css should load — cart, checkout, my account, order
 * confirmation, etc. Centralized so the conditional matches the same
 * shape we use for other WC-aware logic in the theme + plugins.
 *
 * Guarded so the theme doesn't fatal if WC is inactive.
 *
 * @return bool
 */
function pm_is_wc_frontend_page(): bool {
	if ( ! function_exists( 'is_cart' ) ) {
		return false;
	}
	return is_cart()
		|| is_checkout()
		|| ( function_exists( 'is_account_page' ) && is_account_page() )
		|| ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) )
		|| ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) );
}

/**
 * Whether the current request is the single product page (which is also the homepage).
 *
 * @return bool
 */
function pm_is_product_page() {
	// Guard against WC being inactive — `is_product()` is a WC conditional
	// and fatals when WC isn't loaded. Same defense as
	// pm_is_managed_product_page() in storefront-overrides.php.
	if ( ! function_exists( 'is_product' ) ) {
		return is_front_page();
	}
	return is_product() || is_front_page();
}

/**
 * Return filemtime-based version string for an asset path.
 *
 * Falls back to PM_CHILD_VERSION if the file doesn't exist (e.g. during
 * development before the file is created).
 *
 * @param string $path Absolute filesystem path to the asset.
 * @return string
 */
function pm_asset_ver( string $path ): string {
	return file_exists( $path ) ? (string) filemtime( $path ) : PM_CHILD_VERSION;
}
