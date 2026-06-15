<?php
/**
 * Plugin Name: Apparelizer Variants
 * Description: Product color data, swatch grid, and 4-view gallery for Apparelizer. Dependency root for Apparelizer Pricing and Apparelizer Designer.
 * Version:     0.2.0
 * Author:      Apparelizer
 * Text Domain: pm-product-variants
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * WC requires at least: 8.0
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

define( 'PM_VARIANTS_VERSION', '0.2.0' );
define( 'PM_VARIANTS_FILE', __FILE__ );
define( 'PM_VARIANTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PM_VARIANTS_URL', plugin_dir_url( __FILE__ ) );

require_once PM_VARIANTS_DIR . 'includes/Shared/Helpers.php';
require_once PM_VARIANTS_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'PM_Variants_Plugin', 'instance' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				PM_VARIANTS_FILE,
				true
			);
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		add_option( 'pm_managed_product_ids', array() );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( array $links ): array {
		$url  = admin_url( 'admin.php?page=pm-variants' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pm-product-variants' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
);
