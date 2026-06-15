<?php
/**
 * PM_Quote_Form — renders the calculator card on the product page.
 *
 * Hooks into the theme-defined action `pm_quote_card_slot` (dispatched from
 * the Product Overview section in content-single-product.php) and renders
 * templates/calculator.php with a per-size qty input grid + per-side color
 * dropdowns + Calculate button.
 *
 * Also enqueues the frontend CSS/JS and localizes `window.PMQuote` with the
 * sizes, sides, pricing rules, ajax URL/nonce, and i18n labels the JS needs
 * at runtime. The card is informational only — there is no Add-to-Cart on the
 * calculator itself. The buy path goes through Plugin B's designer.
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calculator card frontend render.
 */
final class PM_Quote_Form {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Quote_Form|null
	 */
	private static ?PM_Quote_Form $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Quote_Form
	 */
	public static function instance(): PM_Quote_Form {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire render + asset hooks.
	 */
	private function __construct() {
		add_action( 'pm_quote_card_slot', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Render the calculator card. Dispatched by the theme template.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! self::is_managed_product_page() ) {
			return;
		}

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';

		$rules         = PM_Quote_Rules::get_rules();
		$sizes         = pm_quote_sizes();
		$sides         = pm_quote_sides();
		$min_order_qty = (int) $rules['min_order_qty'];
		$default_color = self::default_color_label();

		// Variables in scope for the template.
		include PM_QUOTE_DIR . 'templates/calculator.php';
	}

	/**
	 * Enqueue frontend CSS/JS only on managed product pages.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! self::is_managed_product_page() ) {
			return;
		}

		$css_rel = 'assets/css/frontend.css';
		$js_rel  = 'assets/js/calculator.js';
		$css_abs = PM_QUOTE_DIR . $css_rel;
		$js_abs  = PM_QUOTE_DIR . $js_rel;

		wp_enqueue_style(
			'pm-quote-frontend',
			PM_QUOTE_URL . $css_rel,
			array(),
			file_exists( $css_abs ) ? (string) filemtime( $css_abs ) : PM_QUOTE_VERSION
		);

		wp_enqueue_script(
			'pm-quote-frontend',
			PM_QUOTE_URL . $js_rel,
			array(),
			file_exists( $js_abs ) ? (string) filemtime( $js_abs ) : PM_QUOTE_VERSION,
			true
		);

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';
		require_once PM_QUOTE_DIR . 'includes/class-ajax.php';
		$rules = PM_Quote_Rules::get_rules();

		/* translators: %d: minimum order quantity. */
		$below_min_msg = __( 'Total quantity must be at least %d.', 'pm-quote-calculator' );
		/* translators: %d: next-tier quantity threshold. */
		$upsell_template = __( 'Order %1$s pieces and pay ~ %2$s each', 'pm-quote-calculator' );

		wp_localize_script(
			'pm-quote-frontend',
			'PMQuote',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'action'      => PM_Quote_Ajax::ACTION,
				'nonce'       => wp_create_nonce( PM_Quote_Ajax::NONCE_ACTION ),
				'sizes'       => pm_quote_sizes(),
				'sides'       => pm_quote_sides(),
				'rules'       => $rules,
				'colorKeys'   => PM_Quote_Rules::COLOR_KEYS,
				'minOrderQty' => (int) $rules['min_order_qty'],
				'currency'    => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$',
				'i18n'        => array(
					'minQtyLabel'      => __( 'Min Qty', 'pm-quote-calculator' ),
					'eachLabel'        => __( 'ea', 'pm-quote-calculator' ),
					'subtotalLabel'    => __( 'Subtotal', 'pm-quote-calculator' ),
					'taxShippingNote'  => __( 'Not including taxes and shipping', 'pm-quote-calculator' ),
					'belowMinOrderQty' => $below_min_msg,
					'calculatingLabel' => __( 'Calculating…', 'pm-quote-calculator' ),
					'calculateLabel'   => __( 'Calculate', 'pm-quote-calculator' ),
					'upsellTemplate'   => $upsell_template,
					'genericError'     => __( 'Something went wrong. Please try again.', 'pm-quote-calculator' ),
				),
			)
		);
	}

	/**
	 * Default color label to seed the "Min Qty: N | {color}" subtitle before
	 * the user clicks a swatch. Falls back to the first in-stock variant from
	 * Plugin A. JS will overwrite this on `pm:color-changed`.
	 *
	 * @return string
	 */
	private static function default_color_label(): string {
		if ( ! class_exists( 'PM_Variants_Data' ) || ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			return '';
		}
		$id = \PM\Shared\Helpers::current_managed_product_id();
		if ( $id <= 0 ) {
			return '';
		}
		$variant = PM_Variants_Data::get_variant( $id, PM_Variants_Data::get_default( $id ) );
		return is_array( $variant ) && isset( $variant['label'] ) ? (string) $variant['label'] : '';
	}

	/**
	 * Whether the current request is a managed product page.
	 *
	 * Mirrors the helper in storefront-overrides.php — duplicated here so the
	 * plugin doesn't depend on the theme. Uses get_queried_object_id() rather
	 * than $product because this runs in `wp_enqueue_scripts` (before the loop
	 * sets the WC product global on /product/[slug]/ URLs).
	 *
	 * @return bool
	 */
	public static function is_managed_product_page(): bool {
		if ( ! function_exists( 'is_product' ) ) {
			return false;
		}
		if ( ! is_product() && ! is_front_page() ) {
			return false;
		}
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			return false;
		}
		$ids = \PM\Shared\Helpers::managed_product_ids();
		if ( empty( $ids ) ) {
			return false;
		}
		if ( is_front_page() ) {
			return 1 === count( $ids );
		}
		$queried_id = (int) get_queried_object_id();
		return $queried_id > 0 && in_array( $queried_id, $ids, true );
	}

	/**
	 * Human label for a print-color count key.
	 *
	 * @param string $key Key from PM_Quote_Rules::COLOR_KEYS.
	 * @return string
	 */
	public static function color_option_label( string $key ): string {
		if ( 'full' === $key ) {
			return __( 'Full Color', 'pm-quote-calculator' );
		}
		return $key;
	}
}
