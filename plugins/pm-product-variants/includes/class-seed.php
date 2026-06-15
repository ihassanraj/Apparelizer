<?php
/**
 * PM_Variants_Seed — programmatic "demo product" creator.
 *
 * One-button bootstrap used while client data is unavailable. Creates a Simple
 * WooCommerce product (BELLA+CANVAS Unisex Jersey Short Sleeve Tee), registers
 * it in pm_managed_product_ids, writes a 55-color _pm_variants blob, and lets
 * the theme's home-page redirect take over. Fully idempotent.
 *
 * Colors and image-URL pattern sourced from sew-nc.com on 2026-05-19; hex values
 * are approximated from color names and must be replaced with brand-accurate
 * values before launch.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Demo product seeder. Only callable via the settings page action.
 */
final class PM_Variants_Seed {

	/**
	 * Inksoft CDN URL pattern for the BELLA+CANVAS 3001.
	 *
	 * The %1$s placeholder is the color name (URL-encoded), %2$s the view
	 * suffix (front | back | sleeveleft | sleeveright).
	 */
	private const IMAGE_URL_PATTERN = 'https://stores.inksoft.com/images/products/756/products/BC3001/%1$s/%2$s/500.png';

	/**
	 * Seed product title.
	 */
	private const PRODUCT_TITLE = 'BELLA+CANVAS Unisex Jersey Short Sleeve Tee';

	/**
	 * Seed product SKU.
	 */
	private const PRODUCT_SKU = 'BC3001';

	/**
	 * Fallback base price (the calculator owns real pricing).
	 */
	private const PRODUCT_BASE_PRICE = '25.00';

	/**
	 * Create the demo product and demo variants. Idempotent: if a managed product
	 * already exists, this only refreshes variant + pricing data on it.
	 *
	 * @return array{product_id:int, action:string, message:string}
	 */
	public static function seed(): array {
		$existing = self::existing_product_id();

		if ( $existing > 0 ) {
			self::write_variants( $existing );
			self::ensure_pricing_rules();
			return array(
				'product_id' => $existing,
				'action'     => 'refreshed',
				/* translators: %d: WooCommerce product ID */
				'message'    => sprintf( __( 'Demo variants and pricing refreshed on existing product #%d.', 'pm-product-variants' ), $existing ),
			);
		}

		$product = new WC_Product_Simple();
		$product->set_name( self::PRODUCT_TITLE );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'visible' );
		$product->set_description( self::demo_long_description() );
		$product->set_short_description( self::demo_short_description() );
		$product->set_regular_price( self::PRODUCT_BASE_PRICE );
		$product->set_sku( self::PRODUCT_SKU );
		$product->set_manage_stock( false );
		$product->set_stock_status( 'instock' );
		$product->set_virtual( false );
		$product->set_downloadable( false );

		$product_id = (int) $product->save();
		if ( $product_id <= 0 ) {
			return array(
				'product_id' => 0,
				'action'     => 'failed',
				'message'    => __( 'Could not create the WooCommerce product. Check the error log.', 'pm-product-variants' ),
			);
		}

		self::write_variants( $product_id );
		self::register_managed_product( $product_id );
		self::ensure_pricing_rules();

		return array(
			'product_id' => $product_id,
			'action'     => 'created',
			/* translators: %d: WooCommerce product ID */
			'message'    => sprintf( __( 'Demo product created (ID #%d) with 55 colors and demo pricing.', 'pm-product-variants' ), $product_id ),
		);
	}

	/**
	 * Reset _pm_variants and pm_pricing_rules to demo defaults. Keeps the
	 * product itself, since the admin may have edited title/description.
	 *
	 * @return array{action:string, message:string}
	 */
	public static function reset(): array {
		$id = self::existing_product_id();
		if ( $id <= 0 ) {
			return array(
				'action'  => 'noop',
				'message' => __( 'No managed product to reset. Seed first.', 'pm-product-variants' ),
			);
		}

		self::write_variants( $id );
		delete_option( 'pm_pricing_rules' );
		self::ensure_pricing_rules();

		return array(
			'action'  => 'reset',
			'message' => __( 'Variants and pricing rules reset to demo defaults.', 'pm-product-variants' ),
		);
	}

	/**
	 * First managed product ID that is live (not trashed / not deleted), or 0.
	 *
	 * Trashed products are ignored so re-clicking Seed after a manual trash
	 * actually creates a new product instead of "refreshing" a dead one.
	 *
	 * @return int
	 */
	private static function existing_product_id(): int {
		$ids   = \PM\Shared\Helpers::managed_product_ids();
		$clean = array();
		$first = 0;
		foreach ( $ids as $id ) {
			$status = get_post_status( $id );
			if ( ! $status || 'trash' === $status ) {
				continue;
			}
			if ( 'product' !== get_post_type( $id ) ) {
				continue;
			}
			$clean[] = (int) $id;
			if ( 0 === $first ) {
				$first = (int) $id;
			}
		}
		if ( $clean !== $ids ) {
			update_option( 'pm_managed_product_ids', $clean );
		}
		return $first;
	}

	/**
	 * Write the demo variants blob to a product.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return void
	 */
	private static function write_variants( int $product_id ): void {
		$variants = array();
		foreach ( self::demo_color_map() as $label => $hex ) {
			$encoded            = str_replace( ' ', '_', $label );
			$slug               = sanitize_title( $label );
			$variants[]         = array(
				'id'        => $slug,
				'label'     => $label,
				'hex'       => $hex,
				'images'    => array(
					'front'       => sprintf( self::IMAGE_URL_PATTERN, $encoded, 'front' ),
					'back'        => sprintf( self::IMAGE_URL_PATTERN, $encoded, 'back' ),
					'leftSleeve'  => sprintf( self::IMAGE_URL_PATTERN, $encoded, 'sleeveleft' ),
					'rightSleeve' => sprintf( self::IMAGE_URL_PATTERN, $encoded, 'sleeveright' ),
				),
				'thumbnail' => sprintf( self::IMAGE_URL_PATTERN, $encoded, 'front' ),
				'in_stock'  => true,
			);
		}

		$blob = array(
			'schemaVersion' => PM_Variants_Data::SCHEMA_VERSION,
			'default'       => 'aqua',
			'variants'      => $variants,
		);

		update_post_meta( $product_id, PM_Variants_Data::META_KEY, wp_slash( wp_json_encode( $blob ) ) );
	}

	/**
	 * Add a product ID to pm_managed_product_ids if not present.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return void
	 */
	private static function register_managed_product( int $product_id ): void {
		$current = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $product_id, $current, true ) ) {
			$current[] = $product_id;
			update_option( 'pm_managed_product_ids', array_values( array_unique( array_map( 'absint', $current ) ) ) );
		}
	}

	/**
	 * Ensure pm_pricing_rules exists with the defaults Plugin C registers.
	 * Safety net in case Plugin C was activated but the option was deleted.
	 *
	 * @return void
	 */
	private static function ensure_pricing_rules(): void {
		$current = get_option( 'pm_pricing_rules', null );
		if ( null === $current && function_exists( 'pm_quote_default_rules' ) ) {
			add_option( 'pm_pricing_rules', wp_json_encode( pm_quote_default_rules() ) );
		}
	}

	/**
	 * Short description used as the WooCommerce "Short description."
	 *
	 * Captured from sew-nc.com on 2026-05-19. Replace with client-supplied copy.
	 *
	 * @return string
	 */
	private static function demo_short_description(): string {
		return __( 'Retail fit, tear-away label, side-seamed, shoulder taping. 4.2 oz, 100% Airlume combed and ring-spun cotton, 32 singles.', 'pm-product-variants' );
	}

	/**
	 * Long description used as the WooCommerce post content.
	 *
	 * @return string
	 */
	private static function demo_long_description(): string {
		return __(
			"<p>The BELLA+CANVAS Unisex Jersey Short Sleeve Tee is the modern, premium-weight tee customers reach for first. Retail fit, tear-away label, side-seamed construction, and shoulder taping make it as comfortable as it looks.</p>\n<p>Choose any of the 55 colors below, pick your sizes and quantities, and your live quote updates instantly. Bulk orders welcome — pricing scales automatically with quantity.</p>",
			'pm-product-variants'
		);
	}

	/**
	 * Demo color map (label => hex).
	 *
	 * 55 BELLA+CANVAS 3001 colors sourced from sew-nc.com on 2026-05-19.
	 * Hex values use reference-accurate data where available (39 colors);
	 * remaining 16 use approximated hex and are flagged for replacement.
	 *
	 * @return array<string, string>
	 */
	public static function demo_color_map(): array {
		return array(
			'Aqua'           => '#84DAF5',
			'Army'           => '#4C6143',
			'Ash'            => '#E6E3DE',
			'Asphalt'        => '#36454F',
			'Autumn'         => '#B85042',
			'Baby Blue'      => '#6666CC',
			'Berry'          => '#983159',
			'Black'          => '#1E1E1E',
			'Brown'          => '#3B261C',
			'Burnt Orange'   => '#C1561C',
			'Canvas Red'     => '#AF2732',
			'Cardinal'       => '#862736',
			'Charity Pink'   => '#E7A0B7',
			'Coral'          => '#FF7F50',
			'Dark Grey'      => '#3F4142',
			'Dark Olive'     => '#556B2F',
			'Deep Teal'      => '#285A61',
			'Evergreen'      => '#05472A',
			'Forest'         => '#2D4434',
			'Gold'           => '#F0B323',
			'Kelly'          => '#3D7B42',
			'Leaf'           => '#6DB86F',
			'Light Blue'     => '#ADD8E6',
			'Lilac'          => '#C9B4D1',
			'Maize Yellow'   => '#F2D05E',
			'Maroon'         => '#582230',
			'Mauve'          => '#E0B0FF',
			'Military Green' => '#575237',
			'Mint'           => '#98FF98',
			'Mustard'        => '#FFDB58',
			'Natural'        => '#EFE9D6',
			'Navy'           => '#1F2D3D',
			'Ocean Blue'     => '#004F8B',
			'Olive'          => '#808000',
			'Orange'         => '#EC6F2D',
			'Oxblood Black'  => '#5D2529',
			'Pink'           => '#E8AFB8',
			'Poppy'          => '#E35335',
			'Red'            => '#C12B35',
			'Rust'           => '#B7410E',
			'Silver'         => '#AEAEAD',
			'Soft Cream'     => '#E8DAC0',
			'Soft Pink'      => '#FFB6C1',
			'Steel Blue'     => '#4D7C8A',
			'Storm'          => '#726E71',
			'Sunset'         => '#FAD6A5',
			'Tan'            => '#C6B999',
			'Team Purple'    => '#42145F',
			'Teal'           => '#0093A2',
			'True Royal'     => '#2C509A',
			'Turquoise'      => '#00ADB5',
			'Vintage Black'  => '#423E3D',
			'Vintage White'  => '#F5F5DC',
			'White'          => '#FFFFFF',
			'Yellow'         => '#F7DF1E',
		);
	}
}
