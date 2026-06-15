<?php
/**
 * Plugin Name: Apparelizer Pricing
 * Description: Tier pricing and per-side print-color charges for Apparelizer. Owns the unit-price authority for cart line items.
 * Version:     0.1.0
 * Author:      Apparelizer
 * Text Domain: pm-quote-calculator
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * WC requires at least: 8.0
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

define( 'PM_QUOTE_VERSION', '0.1.0' );
define( 'PM_QUOTE_FILE', __FILE__ );
define( 'PM_QUOTE_DIR', plugin_dir_path( __FILE__ ) );
define( 'PM_QUOTE_URL', plugin_dir_url( __FILE__ ) );

require_once PM_QUOTE_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'PM_Quote_Plugin', 'instance' ), 20 );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				PM_QUOTE_FILE,
				true
			);
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				esc_html__( 'Apparelizer Pricing requires Apparelizer Variants to be active. Activate it first, then try again.', 'pm-quote-calculator' ),
				esc_html__( 'Missing dependency', 'pm-quote-calculator' ),
				array( 'back_link' => true )
			);
		}
		add_option( 'pm_pricing_rules', wp_json_encode( pm_quote_default_rules() ) );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( array $links ): array {
		$url  = admin_url( 'admin.php?page=pm-quote-calculator' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pm-quote-calculator' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
);

/**
 * Default pricing rules used on activation and demo reset.
 *
 * Mirrors the reference site's calculator structure (sew-nc.com BC3001 tee):
 * nine quantity tiers (12 / 24 / 50 / 100 / 250 / 500 / 1000 / 2500 breakpoints)
 * and seven per-side print options (1c–6c plus a flat "Full Color" surcharge).
 * Dollar amounts are starter placeholders. Store owners should replace them with real pricing before launch.
 *
 * The size list (XS–4XL) and side list (front/back/leftSleeve/rightSleeve) are
 * BC3001-specific constants exposed via pm_quote_sizes() / pm_quote_sides() so
 * the engine and UI stay in lock-step with the seeded product.
 *
 * @return array
 */
function pm_quote_default_rules(): array {
	return array(
		'schemaVersion' => 2,
		'tiers'         => array(
			array(
				'min_qty'    => 1,
				'max_qty'    => 11,
				'unit_price' => 30.00,
			),
			array(
				'min_qty'    => 12,
				'max_qty'    => 23,
				'unit_price' => 25.00,
			),
			array(
				'min_qty'    => 24,
				'max_qty'    => 49,
				'unit_price' => 22.00,
			),
			array(
				'min_qty'    => 50,
				'max_qty'    => 99,
				'unit_price' => 19.00,
			),
			array(
				'min_qty'    => 100,
				'max_qty'    => 249,
				'unit_price' => 17.00,
			),
			array(
				'min_qty'    => 250,
				'max_qty'    => 499,
				'unit_price' => 15.00,
			),
			array(
				'min_qty'    => 500,
				'max_qty'    => 999,
				'unit_price' => 13.00,
			),
			array(
				'min_qty'    => 1000,
				'max_qty'    => 2499,
				'unit_price' => 11.00,
			),
			array(
				'min_qty'    => 2500,
				'max_qty'    => null,
				'unit_price' => 10.00,
			),
		),
		'print_colors'  => array(
			'1'    => 0.00,
			'2'    => 2.00,
			'3'    => 3.50,
			'4'    => 5.00,
			'5'    => 6.50,
			'6'    => 8.00,
			'full' => 12.00,
		),
		'min_order_qty' => 10,
	);
}

/**
 * Size list for the BC3001 (BELLA+CANVAS Unisex Jersey Short Sleeve Tee).
 *
 * Single-product project — the size set is a constant, not configurable from
 * the admin. If we ever go multi-product this becomes a per-product meta blob.
 *
 * @return array<int,array{slug:string,label:string}>
 */
function pm_quote_sizes(): array {
	return array(
		array(
			'slug'  => 'xs',
			'label' => 'XS',
		),
		array(
			'slug'  => 's',
			'label' => 'S',
		),
		array(
			'slug'  => 'm',
			'label' => 'M',
		),
		array(
			'slug'  => 'l',
			'label' => 'L',
		),
		array(
			'slug'  => 'xl',
			'label' => 'XL',
		),
		array(
			'slug'  => '2xl',
			'label' => '2XL',
		),
		array(
			'slug'  => '3xl',
			'label' => '3XL',
		),
		array(
			'slug'  => '4xl',
			'label' => '4XL',
		),
	);
}

/**
 * Print-side list. Matches the four-view set Plugin A's gallery renders.
 *
 * @return array<int,array{slug:string,label:string}>
 */
function pm_quote_sides(): array {
	return array(
		array(
			'slug'  => 'front',
			'label' => __( 'Front', 'pm-quote-calculator' ),
		),
		array(
			'slug'  => 'back',
			'label' => __( 'Back', 'pm-quote-calculator' ),
		),
		array(
			'slug'  => 'leftSleeve',
			'label' => __( 'Left Sleeve', 'pm-quote-calculator' ),
		),
		array(
			'slug'  => 'rightSleeve',
			'label' => __( 'Right Sleeve', 'pm-quote-calculator' ),
		),
	);
}
