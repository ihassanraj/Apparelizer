<?php
/**
 * PM_Quote_Plugin — singleton bootstrap.
 *
 * Loads after Plugin A (priority 20 on plugins_loaded) so PM\Shared\Helpers is available.
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads subsystems once WooCommerce and Plugin A are confirmed present.
 */
final class PM_Quote_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Quote_Plugin|null
	 */
	private static ?PM_Quote_Plugin $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Quote_Plugin
	 */
	public static function instance(): PM_Quote_Plugin {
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
		echo esc_html__( 'Apparelizer Pricing requires WooCommerce to be active.', 'pm-quote-calculator' );
		echo '</p></div>';
	}

	/**
	 * Notice when Plugin A is missing.
	 *
	 * @return void
	 */
	public function missing_variants_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Apparelizer Pricing requires Apparelizer Variants to be active.', 'pm-quote-calculator' );
		echo '</p></div>';
	}

	/**
	 * Require subsystem files and instantiate.
	 *
	 * @return void
	 */
	private function load(): void {
		require_once PM_QUOTE_DIR . 'includes/class-rules.php';
		require_once PM_QUOTE_DIR . 'includes/class-engine.php';
		require_once PM_QUOTE_DIR . 'includes/class-form.php';
		require_once PM_QUOTE_DIR . 'includes/class-ajax.php';
		require_once PM_QUOTE_DIR . 'includes/class-settings.php';

		PM_Quote_Rules::instance();
		PM_Quote_Form::instance();
		PM_Quote_Ajax::instance();
		PM_Quote_Settings::instance();
		// PM_Quote_Engine is a pure static class; no singleton needed.
		// Cart-line price + cart-meta writes are owned by Plugin B (designer).
		// PM_Quote_Engine::unit_price() is the public surface Plugin B calls
		// when its "Buy Now" pushes a designed product into the cart.

		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'tier_range_price_html' ), 10, 2 );
	}

	/**
	 * Replace WooCommerce's product price display with a tier range.
	 *
	 * Managed products are sold on tier pricing — there is no single "regular
	 * price" to show. Instead surface `$min – $max` across the tier table so
	 * the customer sees the realistic floor and ceiling before they engage
	 * with the calculator.
	 *
	 * Non-managed products fall through unchanged.
	 *
	 * @param string     $html    Default price HTML.
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public static function tier_range_price_html( $html, $product ): string {
		if ( ! ( $product instanceof WC_Product ) ) {
			return $html;
		}
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			return $html;
		}
		$ids = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( (int) $product->get_id(), $ids, true ) ) {
			return $html;
		}

		$rules = PM_Quote_Rules::get_rules();
		$tiers = $rules['tiers'] ?? array();
		if ( empty( $tiers ) ) {
			return $html;
		}

		$prices = array_map(
			static function ( array $tier ): float {
				return (float) $tier['unit_price'];
			},
			$tiers
		);
		$min = min( $prices );
		$max = max( $prices );

		if ( $min === $max ) {
			return '<span class="pm-price-range">' . wc_price( $min ) . '</span>';
		}

		return '<span class="pm-price-range">' . wc_price( $min ) . ' &ndash; ' . wc_price( $max ) . '</span>';
	}
}
