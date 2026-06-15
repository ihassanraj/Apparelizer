<?php
/**
 * PM_Designer_Plugin — singleton bootstrap.
 *
 * Loads after Plugin A on plugins_loaded priority 20. Gates on WooCommerce and
 * PM\Shared\Helpers. Loads only the subsystems with real wiring (Settings,
 * Storage, Frontend) — Canvas, Cart, Print are scaffolded files in the tree
 * that get required + instantiated as their behaviour lands.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Designer subsystem bootstrap.
 */
final class PM_Designer_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Plugin|null
	 */
	private static ?PM_Designer_Plugin $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Plugin
	 */
	public static function instance(): PM_Designer_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — gate dependencies and load subsystems.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_variants_notice' ) );
			return;
		}

		$this->load();
	}

	/**
	 * Notice when WooCommerce is missing.
	 *
	 * @return void
	 */
	public function missing_woocommerce_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Apparelizer Designer requires WooCommerce to be active.', 'pm-designer' );
		echo '</p></div>';
	}

	/**
	 * Notice when Plugin A is missing.
	 *
	 * @return void
	 */
	public function missing_variants_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Apparelizer Designer requires Apparelizer Variants to be active.', 'pm-designer' );
		echo '</p></div>';
	}

	/**
	 * Require subsystem files and instantiate.
	 *
	 * Canvas and Print remain scaffolds — Canvas's logic lives in designer.js
	 * (fabric is browser-side), and Print is Day 9. Cart is now loaded as of
	 * Day 3 (BUY NOW → AJAX → cart writes).
	 *
	 * @return void
	 */
	private function load(): void {
		require_once PM_DESIGNER_DIR . 'includes/class-settings.php';
		require_once PM_DESIGNER_DIR . 'includes/class-storage.php';
		require_once PM_DESIGNER_DIR . 'includes/class-frontend.php';
		require_once PM_DESIGNER_DIR . 'includes/class-cart.php';
		require_once PM_DESIGNER_DIR . 'includes/class-art.php';
		require_once PM_DESIGNER_DIR . 'includes/class-media-library.php';
		require_once PM_DESIGNER_DIR . 'includes/class-compatibility.php';
		require_once PM_DESIGNER_DIR . 'includes/class-dashboard.php';

		PM_Designer_Settings::instance();
		PM_Designer_Dashboard::instance();
		PM_Designer_Storage::instance();
		PM_Designer_Frontend::instance();
		PM_Designer_Cart::instance();
		PM_Designer_Media_Library::init();
		PM_Designer_Compatibility::init();
		// PM_Designer_Art is static — no instance() needed.
	}
}
