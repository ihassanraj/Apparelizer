<?php
/**
 * PM_Variants_Gallery — 4-view product gallery with thumbnail strip.
 *
 * Renders the front/back/leftSleeve/rightSleeve carousel matching sew-nc.com.
 * Subscribes to the selected color and swaps all four view images on change.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Variant-aware product gallery.
 */
final class PM_Variants_Gallery {

	/**
	 * Canonical view order.
	 */
	private const VIEWS = array(
		'front'       => 'Front',
		'back'        => 'Back',
		'leftSleeve'  => 'Left Sleeve',
		'rightSleeve' => 'Right Sleeve',
	);

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Gallery|null
	 */
	private static ?PM_Variants_Gallery $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Gallery
	 */
	public static function instance(): PM_Variants_Gallery {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire hooks — replace WooCommerce default gallery.
	 */
	private function __construct() {
		remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
		remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );

		add_action( 'woocommerce_before_single_product_summary', array( $this, 'render' ), 20 );
		add_action( 'wp_head', array( $this, 'emit_perf_hints' ), 1 );
	}

	/**
	 * Emit <link rel="preconnect"> + <link rel="preload"> hints in <head>.
	 *
	 * Two browser-level optimizations that meaningfully cut first-paint time
	 * for the default-color shirt views without changing any data shape:
	 *
	 *   - preconnect: warms the TCP + TLS handshake to the inksoft CDN before
	 *     the parser reaches the first <img>. Saves ~200-300 ms on first byte.
	 *   - preload: starts fetching the 4 default-color view PNGs during HTML
	 *     parse, in parallel with stylesheet/JS downloads. By the time the
	 *     designer modal opens or the user clicks a side tab, the image is
	 *     already in the disk cache.
	 *
	 * Only fires on managed product pages (and only when the default variant
	 * actually has URLs). Preload + preconnect must NOT carry the `crossorigin`
	 * attribute when the actual <img> requests omit it — browsers cache the two
	 * shapes under different keys and download the image twice. Since the
	 * demo CDN (inksoft) sends no CORS headers and our <img> tags don't set
	 * crossorigin, we omit it here too so the preload actually warms the cache
	 * the gallery + designer will hit.
	 *
	 * @return void
	 */
	public function emit_perf_hints(): void {
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			return;
		}
		$product_id = \PM\Shared\Helpers::current_managed_product_id();
		if ( $product_id <= 0 ) {
			return;
		}
		$blob = PM_Variants_Data::get_blob( $product_id );
		if ( empty( $blob['variants'] ) ) {
			return;
		}
		$default_slug = $blob['default'] ?? '';
		$variant      = PM_Variants_Data::get_variant( $product_id, $default_slug );
		if ( empty( $variant ) || empty( $variant['images'] ) ) {
			return;
		}

		// Deduplicate hosts we preconnect to — usually one (inksoft) for demo,
		// will be same-origin once locally hosted at launch.
		$preconnected = array();
		foreach ( $variant['images'] as $url ) {
			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( ! $host || isset( $preconnected[ $host ] ) ) {
				continue;
			}
			$preconnected[ $host ] = true;
			$origin = wp_parse_url( $url, PHP_URL_SCHEME ) . '://' . $host;
			printf(
				'<link rel="preconnect" href="%s">' . "\n",
				esc_url( $origin )
			);
		}

		// Preload only the LCP image (front view of default color).
		// Preloading all 4 views floods the 6-connection-per-host limit and
		// pushes the image actually being painted behind the speculative ones —
		// the back / sleeve views get fetched on demand when the user clicks
		// a side tab or opens the designer.
		if ( ! empty( $variant['images']['front'] ) ) {
			printf(
				'<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n",
				esc_url( $variant['images']['front'] )
			);
		}
	}

	/**
	 * Render the 4-view gallery on managed products.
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
			woocommerce_show_product_images();
			return;
		}

		$blob    = PM_Variants_Data::get_blob( $product_id );
		$default = $blob['default'] ?? '';
		$variant = PM_Variants_Data::get_variant( $product_id, $default );

		if ( ! $variant ) {
			$variants = $blob['variants'] ?? array();
			$variant  = ! empty( $variants ) ? $variants[0] : null;
		}

		$views      = self::VIEWS;
		$images     = $variant['images'] ?? array();
		$color_label = $variant['label'] ?? '';

		include PM_VARIANTS_DIR . 'templates/gallery.php';
	}
}
