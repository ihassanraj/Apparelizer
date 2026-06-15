<?php
/**
 * Plugin Name: Apparelizer Designer
 * Description: Customer design tool for Apparelizer. Owns the buy flow (Design Now → canvas → Edit Quantity → Get Price → Buy Now), saved design records, multi-side Fabric.js canvas state, cart-line writes, and server-side print-ready file generation via Imagick.
 * Version:     0.1.0
 * Author:      Apparelizer
 * Text Domain: pm-designer
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * WC requires at least: 8.0
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

define( 'PM_DESIGNER_VERSION', '0.1.0' );
define( 'PM_DESIGNER_FILE', __FILE__ );
define( 'PM_DESIGNER_DIR', plugin_dir_path( __FILE__ ) );
define( 'PM_DESIGNER_URL', plugin_dir_url( __FILE__ ) );

require_once PM_DESIGNER_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'PM_Designer_Plugin', 'instance' ), 20 );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				PM_DESIGNER_FILE,
				true
			);
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( array $links ): array {
		$url  = admin_url( 'admin.php?page=pm-designer' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'pm-designer' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				esc_html__( 'Apparelizer Designer requires Apparelizer Variants to be active. Activate it first, then try again.', 'pm-designer' ),
				esc_html__( 'Missing dependency', 'pm-designer' ),
				array( 'back_link' => true )
			);
		}

		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'pm-designs';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
			$htaccess = $dir . '/.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				file_put_contents( $htaccess, "Order deny,allow\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		// Day 7: schedule the daily anon-draft prune. PM_Designer_Storage::
		// schedule_prune_cron() is idempotent (uses wp_next_scheduled), so
		// this is just here to fire on first install — class instance isn't
		// loaded yet at activation time.
		if ( ! wp_next_scheduled( 'pm_designer_prune_anon_drafts' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pm_designer_prune_anon_drafts' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		// Day 7: clear the anon-draft prune cron so we don't leave a dangling
		// schedule pointing at a missing handler if the plugin is uninstalled.
		$timestamp = wp_next_scheduled( 'pm_designer_prune_anon_drafts' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'pm_designer_prune_anon_drafts' );
		}
	}
);
