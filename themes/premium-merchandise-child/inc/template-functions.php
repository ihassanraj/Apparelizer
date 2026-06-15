<?php
/**
 * Template helpers used by single-product.php and content-single-product.php.
 *
 * Helpers stay thin — anything with business logic belongs in a plugin.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get every WooCommerce product ID managed by Apparelizer.
 *
 * Stored as an array of int even when only one product is configured so that
 * adding a second/third product later is a data change, not a code change.
 * The option is owned and managed by Plugin A (pm-product-variants); the theme
 * is a read-only consumer.
 *
 * @return int[] Possibly empty.
 */
function pm_get_managed_product_ids(): array {
	if ( class_exists( '\\PM\\Shared\\Helpers' ) ) {
		return \PM\Shared\Helpers::managed_product_ids();
	}

	$ids = get_option( 'pm_managed_product_ids', array() );
	if ( ! is_array( $ids ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'absint', $ids ) ) );
}

/**
 * Render the "Features" block in the Product Overview section.
 *
 * Pulls the long product description (post_content). Filtered through
 * `the_content` for shortcodes / wpautop. Wrapped in a labelled container.
 *
 * @param WC_Product $product Current product.
 * @return void
 */
function pm_render_product_features( $product ): void {
	$content = '';
	if ( $product instanceof WC_Product ) {
		$post    = get_post( $product->get_id() );
		$content = $post ? (string) $post->post_content : '';
	}
	?>
	<div class="pm-overview__block pm-overview__block--features">
		<h3 class="pm-overview__block-title"><?php esc_html_e( 'Features', 'apparelizer' ); ?></h3>
		<div class="pm-overview__features-body">
			<?php
			if ( '' !== trim( $content ) ) {
				echo apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — wp_kses via the_content filter chain.
			} else {
				echo '<p>' . esc_html__( 'Product features will appear here.', 'apparelizer' ) . '</p>';
			}
			?>
		</div>
	</div>
	<?php
}

/**
 * Render the "Additional Details" block (SKU, brand, MOQ, sizes).
 *
 * Brand is read from `_pm_brand` post meta with a "BELLA+CANVAS" fallback.
 * MOQ is read from the pricing-rules option owned by Plugin C; the helper
 * gracefully falls back if Plugin C is not active.
 * Sizes are read from `pm_quote_sizes()` (Plugin C) and rendered as a range
 * string like "XS – 4XL".
 *
 * @param WC_Product $product Current product.
 * @return void
 */
function pm_render_product_details( $product ): void {
	if ( ! ( $product instanceof WC_Product ) ) {
		return;
	}

	$sku           = $product->get_sku();
	$brand         = get_post_meta( $product->get_id(), '_pm_brand', true );
	if ( '' === $brand ) {
		$brand = 'BELLA+CANVAS';
	}

	$min_order_qty = 0;
	if ( class_exists( 'PM_Quote_Rules' ) ) {
		$rules         = PM_Quote_Rules::get_rules();
		$min_order_qty = (int) ( $rules['min_order_qty'] ?? 0 );
	}

	$size_range = '';
	if ( function_exists( 'pm_quote_sizes' ) ) {
		$sizes = pm_quote_sizes();
		if ( ! empty( $sizes ) ) {
			$first      = $sizes[0]['label'] ?? '';
			$last       = $sizes[ count( $sizes ) - 1 ]['label'] ?? '';
			$size_range = ( $first && $last ) ? $first . ' – ' . $last : $first;
		}
	}
	?>
	<div class="pm-overview__block pm-overview__block--details">
		<h3 class="pm-overview__block-title"><?php esc_html_e( 'Additional Details', 'apparelizer' ); ?></h3>
		<ul class="pm-overview__details-list">
			<?php if ( $sku ) : ?>
				<li>
					<span class="pm-overview__detail-label"><?php esc_html_e( 'SKU:', 'apparelizer' ); ?></span>
					<span class="pm-overview__detail-value"><?php echo esc_html( $sku ); ?></span>
				</li>
			<?php endif; ?>
			<li>
				<span class="pm-overview__detail-label"><?php esc_html_e( 'Manufacturer:', 'apparelizer' ); ?></span>
				<span class="pm-overview__detail-value"><?php echo esc_html( $brand ); ?></span>
			</li>
			<?php if ( $min_order_qty > 0 ) : ?>
				<li>
					<span class="pm-overview__detail-label"><?php esc_html_e( 'Minimum Order Quantity:', 'apparelizer' ); ?></span>
					<span class="pm-overview__detail-value"><?php echo esc_html( (string) $min_order_qty ); ?></span>
				</li>
			<?php endif; ?>
			<?php if ( '' !== $size_range ) : ?>
				<li>
					<span class="pm-overview__detail-label"><?php esc_html_e( 'Available Sizes:', 'apparelizer' ); ?></span>
					<span class="pm-overview__detail-value"><?php echo esc_html( $size_range ); ?></span>
				</li>
			<?php endif; ?>
		</ul>
	</div>
	<?php
}
