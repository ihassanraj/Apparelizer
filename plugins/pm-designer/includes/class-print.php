<?php
/**
 * PM_Designer_Print — Imagick-based print-ready file generation.
 *
 * Server-side rather than client-side because mobile browsers cap canvas
 * resolution and JPEG encode is unreliable on iOS. Generates a 300dpi PNG per
 * side actually used. Files live under uploads/pm-designs/ with .htaccess deny;
 * admin downloads use a signed URL keyed on `pm_designer_url_salt`.
 *
 * Scaffold — wiring lands during the admin order-preview + print-pipeline work
 * (after Buy Now adds-to-cart is in place). Not required or instantiated by
 * class-plugin.php yet.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Print-ready file generator and signed-URL issuer.
 */
final class PM_Designer_Print {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Print|null
	 */
	private static ?PM_Designer_Print $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Print
	 */
	public static function instance(): PM_Designer_Print {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Scaffold — no hooks wired yet.
	 */
	private function __construct() {}
}
