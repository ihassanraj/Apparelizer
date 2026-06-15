<?php
/**
 * PM_Variants_Swatches — 50+ color swatch grid with keyboard nav and ARIA.
 *
 * Emits `pm:color-changed` on document with the selected color's full payload
 * (slug, hex, view URLs) so Plugin C and Plugin B can subscribe without an
 * AJAX call.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Color swatch grid on the single product page.
 */
final class PM_Variants_Swatches {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Swatches|null
	 */
	private static ?PM_Variants_Swatches $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Swatches
	 */
	public static function instance(): PM_Variants_Swatches {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire product-page hooks.
	 */
	private function __construct() {
		add_action( 'woocommerce_single_product_summary', array( $this, 'render' ), 15 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Render the swatch grid on managed products.
	 *
	 * @return void
	 */
	public function render(): void {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$product_id  = $product->get_id();
		$managed_ids = \PM\Shared\Helpers::managed_product_ids();

		if ( ! in_array( $product_id, $managed_ids, true ) ) {
			return;
		}

		$variants = PM_Variants_Data::get_variants( $product_id );
		$default  = PM_Variants_Data::get_default( $product_id );

		if ( empty( $variants ) ) {
			return;
		}

		$in_stock = array_filter(
			$variants,
			static function ( array $v ): bool {
				return ! empty( $v['in_stock'] );
			}
		);

		if ( empty( $in_stock ) ) {
			return;
		}

		include PM_VARIANTS_DIR . 'templates/swatches.php';
	}

	/**
	 * Check if a hex color is perceptually light (needs a border on white).
	 *
	 * @param string $hex Hex color with or without #.
	 * @return bool
	 */
	public static function is_light_hex( string $hex ): bool {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return false;
		}
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );
		$lum = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;
		return $lum > 0.85;
	}

	/**
	 * Enqueue frontend CSS + JS and localize the variant dictionary.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_managed_product_page() ) {
			return;
		}

		$css_path = PM_VARIANTS_DIR . 'assets/css/frontend.css';
		wp_enqueue_style(
			'pm-variants-frontend',
			PM_VARIANTS_URL . 'assets/css/frontend.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : PM_VARIANTS_VERSION
		);

		$js_path = PM_VARIANTS_DIR . 'assets/js/variants.js';
		wp_enqueue_script(
			'pm-variants',
			PM_VARIANTS_URL . 'assets/js/variants.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : PM_VARIANTS_VERSION,
			true
		);

		$product_id = $this->get_current_managed_product_id();
		if ( ! $product_id ) {
			return;
		}

		$blob     = PM_Variants_Data::get_blob( $product_id );
		$variants = $blob['variants'] ?? array();
		$default  = $blob['default'] ?? '';

		$js_variants = array();
		foreach ( $variants as $v ) {
			if ( empty( $v['in_stock'] ) ) {
				continue;
			}
			$js_variants[] = array(
				'id'        => $v['id'] ?? '',
				'label'     => $v['label'] ?? '',
				'hex'       => $v['hex'] ?? '#cccccc',
				'images'    => array(
					'front'       => $v['images']['front'] ?? '',
					'back'        => $v['images']['back'] ?? '',
					'leftSleeve'  => $v['images']['leftSleeve'] ?? '',
					'rightSleeve' => $v['images']['rightSleeve'] ?? '',
				),
				'thumbnail' => $v['thumbnail'] ?? '',
			);
		}

		wp_localize_script(
			'pm-variants',
			'PMVariants',
			array(
				'productId'    => $product_id,
				'defaultColor' => $default,
				'variants'     => $js_variants,
			)
		);
	}

	/**
	 * Whether the current page displays a single managed product.
	 *
	 * @return bool
	 */
	private function is_managed_product_page(): bool {
		// Defense in depth — Plugin A doesn't self-deactivate if WC vanishes,
		// so guard the WC conditional. Symmetric with the theme-side guard in
		// premium-merchandise-child/inc/storefront-overrides.php.
		if ( ! function_exists( 'is_product' ) ) {
			return false;
		}
		if ( ! is_product() && ! is_front_page() ) {
			return false;
		}
		return (bool) $this->get_current_managed_product_id();
	}

	/**
	 * Return the managed product ID for the current page, or 0.
	 *
	 * Uses `get_queried_object_id()` rather than `global $product`. The
	 * enqueue callback fires on `wp_enqueue_scripts`, which runs inside
	 * `wp_head()` — that's before the main loop calls `the_post()`, and
	 * WooCommerce only populates `global $product` from a `the_post`
	 * subscriber. Reading the queried object ID is safe at every stage of
	 * the request, so the swatch CSS/JS reliably load on `/product/[slug]/`
	 * URLs (front-page.php was bridging this for `/`, but the canonical
	 * product URL has no such bridge).
	 *
	 * @return int
	 */
	private function get_current_managed_product_id(): int {
		if ( ! function_exists( 'is_product' ) ) {
			return 0;
		}
		$managed_ids = \PM\Shared\Helpers::managed_product_ids();

		if ( is_product() ) {
			$id = (int) get_queried_object_id();
			return in_array( $id, $managed_ids, true ) ? $id : 0;
		}

		if ( is_front_page() && 1 === count( $managed_ids ) ) {
			return $managed_ids[0];
		}

		return 0;
	}
}

if ( ! function_exists( 'pm_swatch_is_light_hex' ) ) {
	/**
	 * Global wrapper — delegates to PM_Variants_Swatches::is_light_hex().
	 *
	 * @param string $hex Hex color.
	 * @return bool
	 */
	function pm_swatch_is_light_hex( string $hex ): bool {
		return PM_Variants_Swatches::is_light_hex( $hex );
	}
}
