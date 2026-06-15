<?php
/**
 * PM_Designer_Canvas — Fabric.js canvas server-side glue.
 *
 * Manages the multi-side state machine (front, back, leftSleeve, rightSleeve)
 * and the print-area mask geometry per view; the JS bridge wires Plugin A's
 * `pm:color-changed` into background swaps without losing design objects.
 *
 * Scaffold — wiring lands next session alongside the Fabric.js bundle.
 * Not required or instantiated by class-plugin.php yet.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Canvas configuration and server-side helpers for the Fabric.js designer.
 */
final class PM_Designer_Canvas {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Canvas|null
	 */
	private static ?PM_Designer_Canvas $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Canvas
	 */
	public static function instance(): PM_Designer_Canvas {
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
