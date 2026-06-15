<?php
/**
 * Template — 4-view product gallery.
 *
 * Rendered by PM_Variants_Gallery::render(). Expects $views (view key → label),
 * $images (view key → URL), $color_label in scope.
 *
 * @package PM_Product_Variants
 *
 * @var array  $views       Associative array of view keys to labels.
 * @var array  $images      Associative array of view keys to image URLs.
 * @var string $color_label Label of the default color.
 */

defined( 'ABSPATH' ) || exit;

$pm_gal_view_keys = array_keys( $views );
$pm_gal_first     = $pm_gal_view_keys[0] ?? 'front';
$pm_gal_first_url = $images[ $pm_gal_first ] ?? '';
?>
<div class="pm-gallery" data-pm-gallery>
	<div class="pm-gallery__main">
		<button type="button" class="pm-gallery__arrow pm-gallery__arrow--prev" data-pm-gallery-prev aria-label="<?php esc_attr_e( 'Previous view', 'pm-product-variants' ); ?>">
			<svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M12.5 15L7.5 10L12.5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</button>

		<img
			class="pm-gallery__image"
			data-pm-gallery-main
			src="<?php echo esc_url( $pm_gal_first_url ); ?>"
			alt="<?php echo esc_attr( $color_label . ' — ' . ( $views[ $pm_gal_first ] ?? '' ) ); ?>"
			width="500"
			height="500"
		>

		<button type="button" class="pm-gallery__arrow pm-gallery__arrow--next" data-pm-gallery-next aria-label="<?php esc_attr_e( 'Next view', 'pm-product-variants' ); ?>">
			<svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M7.5 5L12.5 10L7.5 15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</button>
	</div>

	<div class="pm-gallery__thumbs" role="tablist" aria-label="<?php esc_attr_e( 'Product views', 'pm-product-variants' ); ?>">
		<?php foreach ( $views as $key => $label ) :
			$url       = $images[ $key ] ?? '';
			$thumb_url = class_exists( '\\PM\\Shared\\Helpers' ) ? \PM\Shared\Helpers::thumbnail_url( $url ) : $url;
			$is_active = $key === $pm_gal_first;
			?>
			<button
				type="button"
				class="pm-gallery__thumb<?php echo $is_active ? ' pm-gallery__thumb--active' : ''; ?>"
				role="tab"
				aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
				aria-label="<?php echo esc_attr( $label ); ?>"
				data-pm-gallery-thumb
				data-view="<?php echo esc_attr( $key ); ?>"
				data-src="<?php echo esc_url( $url ); ?>"
			>
				<img
					src="<?php echo esc_url( $thumb_url ); ?>"
					alt="<?php echo esc_attr( $label ); ?>"
					width="80"
					height="80"
					loading="lazy"
					decoding="async"
				>
				<span class="pm-gallery__thumb-label"><?php echo esc_html( $label ); ?></span>
			</button>
		<?php endforeach; ?>
	</div>
</div>
