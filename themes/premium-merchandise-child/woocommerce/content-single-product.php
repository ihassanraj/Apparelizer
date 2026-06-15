<?php
/**
 * Single product content.
 *
 * Two stacked sections:
 *
 * 1. Top section (.pm-product) — gallery + summary
 *    - Gallery: Plugin A renders the 4-view image carousel.
 *    - Summary: title (priority 5) + tier-price range (priority 10, filtered
 *      by Plugin C to "$min – $max") + swatches (priority 15, Plugin A).
 *      Short description (priority 20) and Add-to-Cart (priority 30) are
 *      suppressed on managed products — they move to the calculator card.
 *
 * 2. Product Overview section (.pm-overview) — features + calculator
 *    - Left: long description (Features) + Additional Details (SKU, brand,
 *      MOQ, sizes).
 *    - Right: Plugin C's calculator card via `do_action('pm_quote_card_slot')`.
 *
 * The Product Overview section only renders on managed products; non-managed
 * products fall back to the standard WooCommerce after-summary template tabs.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

global $product;

/**
 * Hook: woocommerce_before_single_product. Used by Woo for stock notices.
 */
do_action( 'woocommerce_before_single_product' );

if ( post_password_required() ) {
	echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$is_managed = function_exists( 'pm_is_managed_product_page' ) && pm_is_managed_product_page();
?>
<div id="product-<?php the_ID(); ?>" <?php wc_product_class( 'pm-product', $product ); ?>>

	<div class="pm-product__gallery">
		<?php
		/**
		 * Hook: woocommerce_before_single_product_summary.
		 *
		 * Plugin A's gallery renders here (replacing Storefront's default).
		 */
		do_action( 'woocommerce_before_single_product_summary' );
		?>
	</div>

	<div class="pm-product__summary summary entry-summary">
		<?php
		/**
		 * Hook: woocommerce_single_product_summary.
		 *
		 * Active priorities on managed products:
		 *   5  — title
		 *   10 — price (filtered by Plugin C to a tier range "$min – $max")
		 *   15 — Plugin A swatches
		 *
		 * Suppressed by storefront-overrides.php on managed products:
		 *   20 — short description (moves into Product Overview Features)
		 *   30 — add to cart (replaced by Plugin B's "Design Now" flow)
		 *   40 — meta (declutter)
		 */
		do_action( 'woocommerce_single_product_summary' );

		/**
		 * Slot — designer CTAs. Plugin B's PM_Designer_Frontend renders a
		 * "Design Now" button here (and again at the bottom of Plugin C's
		 * calculator card). Both buttons open the same modal overlay.
		 *
		 * Silent if Plugin B is not active.
		 */
		do_action( 'pm_designer_cta_slot' );
		?>
	</div>

</div>

<?php if ( $is_managed ) : ?>
	<section class="pm-overview">
		<div class="pm-overview__inner">
			<header class="pm-overview__header">
				<h2 class="pm-overview__heading"><?php esc_html_e( 'Product Overview', 'apparelizer' ); ?></h2>
				<span class="pm-overview__divider" aria-hidden="true"></span>
			</header>

			<div class="pm-overview__grid">
				<div class="pm-overview__col pm-overview__col--info">
					<?php pm_render_product_features( $product ); ?>
					<?php pm_render_product_details( $product ); ?>
				</div>

				<div class="pm-overview__col pm-overview__col--quote">
					<?php
					/**
					 * Slot for Plugin C's calculator card. PM_Quote_Form hooks here.
					 *
					 * Other phase-2 surfaces (e.g. Plugin B's "Open designer" button)
					 * can attach to this action without theme changes.
					 */
					do_action( 'pm_quote_card_slot' );
					?>
				</div>
			</div>
		</div>
	</section>
<?php else : ?>
	<div class="pm-product__details">
		<div class="pm-product__description">
			<?php the_content(); ?>
		</div>
	</div>
<?php endif; ?>

<?php
/**
 * Hook: woocommerce_after_single_product.
 */
do_action( 'woocommerce_after_single_product' );
