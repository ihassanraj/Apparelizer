<?php
/**
 * PM_Variants_Cart — writes _pm_color cart-item meta on add-to-cart.
 *
 * Defines the pm_validate_cart_item filter that Plugin C and Plugin B register
 * validators on. Plugin A is the dependency root, so the validator chain is
 * defined here.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart-item meta + validator chain hub.
 */
final class PM_Variants_Cart {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Cart|null
	 */
	private static ?PM_Variants_Cart $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Cart
	 */
	public static function instance(): PM_Variants_Cart {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire cart hooks.
	 */
	private function __construct() {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_hidden_input' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'capture_color' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_in_cart' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_to_order' ), 10, 4 );

		// Fallback product image — when a managed product has no WC featured
		// image set, return the default variant's front view instead of WC's
		// generic placeholder. Keeps the cart / order / admin / loop thumbnails
		// from showing a blank grey box during the demo build.
		add_filter( 'woocommerce_product_get_image', array( $this, 'fallback_product_image' ), 10, 5 );
	}

	/**
	 * Inject hidden _pm_color input before the Add to Cart button.
	 *
	 * JS updates this value on pm:color-changed.
	 *
	 * @return void
	 */
	public function render_hidden_input(): void {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$managed_ids = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $product->get_id(), $managed_ids, true ) ) {
			return;
		}

		$default = PM_Variants_Data::get_default( $product->get_id() );
		printf(
			'<input type="hidden" name="_pm_color" value="%s" data-pm-color-input>',
			esc_attr( $default )
		);
	}

	/**
	 * Add the selected color slug to cart-item data.
	 *
	 * @param array $cart_item_data Existing cart-item data.
	 * @param int   $product_id    Product being added.
	 * @return array
	 */
	public function capture_color( array $cart_item_data, int $product_id ): array {
		$managed_ids = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $product_id, $managed_ids, true ) ) {
			return $cart_item_data;
		}

		// Programmatic callers (Plugin B's BUY NOW handler) pre-set `_pm_color`
		// in the cart_item_data they pass to WC. Respect it — otherwise the
		// $_POST fallback below would overwrite a deliberate per-color choice
		// when N color lines get added in one buy flow.
		if ( ! empty( $cart_item_data['_pm_color'] ) ) {
			return $cart_item_data;
		}

		$color = isset( $_POST['_pm_color'] ) ? sanitize_key( wp_unslash( $_POST['_pm_color'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $color ) {
			$color = PM_Variants_Data::get_default( $product_id );
		}

		$variant = PM_Variants_Data::get_variant( $product_id, $color );
		if ( $variant ) {
			$cart_item_data['_pm_color'] = $color;
		}

		return $cart_item_data;
	}

	/**
	 * Show the selected color in the cart table.
	 *
	 * Priority 10 per §6 ordering (A=10, C=20, B=30).
	 *
	 * @param array $item_data Existing display data.
	 * @param array $cart_item Cart-item array.
	 * @return array
	 */
	public function display_in_cart( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item['_pm_color'] ) ) {
			return $item_data;
		}

		$product_id = $cart_item['product_id'] ?? 0;
		$variant    = PM_Variants_Data::get_variant( (int) $product_id, $cart_item['_pm_color'] );
		$label      = $variant ? $variant['label'] : $cart_item['_pm_color'];

		$item_data[] = array(
			'key'   => __( 'Color', 'pm-product-variants' ),
			'value' => $label,
		);

		return $item_data;
	}

	/**
	 * Persist _pm_color to the WooCommerce order line item.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item data.
	 * @param WC_Order              $order         Order object.
	 * @return void
	 */
	/**
	 * Replace WC's placeholder image with the default variant's front view
	 * when a managed product has no featured image set. Only kicks in when
	 * WC was about to render the placeholder — products with real featured
	 * images pass through unchanged.
	 *
	 * @param string     $image       Default image HTML.
	 * @param WC_Product $product     Product object.
	 * @param string     $size        Requested image size.
	 * @param array      $attr        <img> attributes.
	 * @param bool       $placeholder Whether to allow placeholder.
	 * @return string
	 */
	public function fallback_product_image( $image, $product, $size = 'woocommerce_thumbnail', $attr = array(), $placeholder = true ): string {
		if ( ! ( $product instanceof WC_Product ) ) {
			return (string) $image;
		}
		// Pass through if a real featured image is set.
		if ( $product->get_image_id() ) {
			return (string) $image;
		}
		$managed_ids = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $product->get_id(), $managed_ids, true ) ) {
			return (string) $image;
		}
		$default = PM_Variants_Data::get_default( $product->get_id() );
		$variant = PM_Variants_Data::get_variant( $product->get_id(), $default );
		if ( ! is_array( $variant ) || empty( $variant['images']['front'] ) ) {
			return (string) $image;
		}
		$thumb_url = class_exists( '\\PM\\Shared\\Helpers' )
			? \PM\Shared\Helpers::thumbnail_url( (string) $variant['images']['front'] )
			: (string) $variant['images']['front'];
		return sprintf(
			'<img src="%1$s" alt="%2$s" class="pm-fallback-image" loading="lazy">',
			esc_url( $thumb_url ),
			esc_attr( $product->get_name() )
		);
	}

	public function save_to_order( $item, string $cart_item_key, array $values, $order ): void {
		if ( ! empty( $values['_pm_color'] ) ) {
			$item->add_meta_data( '_pm_color', sanitize_key( $values['_pm_color'] ), true );

			$product_id = $values['product_id'] ?? 0;
			$variant    = PM_Variants_Data::get_variant( (int) $product_id, $values['_pm_color'] );
			if ( $variant ) {
				$item->add_meta_data( __( 'Color', 'pm-product-variants' ), $variant['label'], true );
			}
		}
	}
}
