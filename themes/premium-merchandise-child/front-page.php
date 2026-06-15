<?php
/**
 * Front page template.
 *
 * Renders managed products at '/' without a redirect. Scales naturally:
 *   - 1 product:  full single-product experience (gallery, swatches, calculator)
 *   - 2+ products: product grid with cards linking to individual pages
 *   - 0 products:  placeholder until a product is seeded
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

$pm_product_ids = pm_get_managed_product_ids();

/*
 * If WooCommerce is inactive, fall through to the standard WP front-page —
 * none of the WC-dependent rendering below will work. Letting these blocks
 * run with WC off would fatal on wc_setup_product_data() / wc_get_product().
 */
if ( ! function_exists( 'wc_setup_product_data' ) ) {
	get_header();
	if ( have_posts() ) {
		while ( have_posts() ) {
			the_post();
			the_content();
		}
	}
	get_footer();
	return;
}

/*
 * Single managed product — render the full WooCommerce single-product template
 * directly on the front page. Sets up the product globals so all WC hooks fire.
 */
if ( 1 === count( $pm_product_ids ) ) {
	$pm_fp_post = get_post( $pm_product_ids[0] );

	if ( $pm_fp_post && 'product' === $pm_fp_post->post_type ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- required for WC template compat.
		$GLOBALS['post'] = $pm_fp_post;
		setup_postdata( $pm_fp_post );
		wc_setup_product_data( $pm_fp_post );

		// Force WP conditional flags so is_product() / is_singular('product')
		// return true. Without this, WC core and plugin code that checks
		// is_product() directly would skip the front page.
		global $wp_query;
		$wp_query->is_singular  = true;
		$wp_query->is_single    = true;
		$wp_query->is_page      = false;
		$wp_query->is_home      = false;
		$wp_query->is_front_page = true;
		$wp_query->queried_object    = $pm_fp_post;
		$wp_query->queried_object_id = $pm_fp_post->ID;

		get_header( 'shop' );

		do_action( 'woocommerce_before_main_content' );
		wc_get_template_part( 'content', 'single-product' );
		do_action( 'woocommerce_after_main_content' );
		do_action( 'woocommerce_sidebar' );

		get_footer( 'shop' );

		wp_reset_postdata();
		return;
	}
}

/*
 * Multiple managed products — product grid.
 */
if ( count( $pm_product_ids ) > 1 ) {
	get_header( 'shop' );
	?>
	<div class="pm-product-grid">
		<h1 class="pm-product-grid__title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
		<div class="pm-product-grid__items">
			<?php foreach ( $pm_product_ids as $pm_pid ) : ?>
				<?php
				$pm_grid_product = wc_get_product( $pm_pid );
				if ( ! $pm_grid_product ) {
					continue;
				}
				$pm_grid_image = $pm_grid_product->get_image( 'woocommerce_thumbnail' );
				$pm_grid_url   = get_permalink( $pm_pid );
				?>
				<a href="<?php echo esc_url( $pm_grid_url ); ?>" class="pm-product-grid__card">
					<div class="pm-product-grid__image">
						<?php echo $pm_grid_image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC generates safe HTML. ?>
					</div>
					<h2 class="pm-product-grid__name"><?php echo esc_html( $pm_grid_product->get_name() ); ?></h2>
					<span class="pm-product-grid__price">
						<?php echo $pm_grid_product->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes internally. ?>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	get_footer( 'shop' );
	return;
}

/*
 * No managed products yet — show a placeholder.
 */
get_header();
?>
<div class="pm-placeholder" style="text-align:center;padding:4rem 1rem;">
	<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
	<p><?php esc_html_e( 'Products coming soon.', 'apparelizer' ); ?></p>
</div>
<?php
get_footer();
