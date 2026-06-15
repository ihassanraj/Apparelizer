<?php
/**
 * PM_Variants_Plugin — singleton bootstrap.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads subsystems once WooCommerce is confirmed present.
 */
final class PM_Variants_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Plugin|null
	 */
	private static ?PM_Variants_Plugin $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Plugin
	 */
	public static function instance(): PM_Variants_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — gate on WooCommerce and load subsystems.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		$this->load();
	}

	/**
	 * Admin notice shown when WooCommerce is missing.
	 *
	 * @return void
	 */
	public function missing_woocommerce_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Apparelizer Variants requires WooCommerce to be active.', 'pm-product-variants' );
		echo '</p></div>';
	}

	/**
	 * Require subsystem files and instantiate their singletons.
	 *
	 * @return void
	 */
	private function load(): void {
		require_once PM_VARIANTS_DIR . 'includes/class-data.php';
		require_once PM_VARIANTS_DIR . 'includes/class-gallery.php';
		require_once PM_VARIANTS_DIR . 'includes/class-swatches.php';
		require_once PM_VARIANTS_DIR . 'includes/class-settings.php';
		require_once PM_VARIANTS_DIR . 'includes/class-cart.php';
		require_once PM_VARIANTS_DIR . 'includes/class-image-sync.php';

		PM_Variants_Data::instance();
		PM_Variants_Gallery::instance();
		PM_Variants_Swatches::instance();
		PM_Variants_Settings::instance();
		PM_Variants_Cart::instance();
		PM_Variants_Image_Sync::instance();
	}
}
