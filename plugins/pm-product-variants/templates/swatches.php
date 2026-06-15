<?php
/**
 * Template — color swatch grid.
 *
 * Rendered by PM_Variants_Swatches::render(). Expects $in_stock, $default
 * in scope from the calling method.
 *
 * @package PM_Product_Variants
 *
 * @var array  $in_stock Array of in-stock variant arrays.
 * @var string $default  Slug of the default variant.
 */

defined( 'ABSPATH' ) || exit;

$pm_sw_count   = count( $in_stock );
$pm_sw_default = '';

foreach ( $in_stock as $v ) {
	if ( ( $v['id'] ?? '' ) === $default ) {
		$pm_sw_default = $v;
		break;
	}
}
if ( empty( $pm_sw_default ) ) {
	$pm_sw_default = reset( $in_stock );
}
?>
<div class="pm-swatches" data-pm-swatches>
	<div class="pm-swatches__header">
		<span class="pm-swatches__title">
			<?php
			printf(
				/* translators: %d: number of available colors */
				esc_html__( 'Colors (%d)', 'pm-product-variants' ),
				(int) $pm_sw_count
			);
			?>
		</span>
		<span class="pm-swatches__selected-label" data-pm-color-label>
			<?php echo esc_html( $pm_sw_default['label'] ?? '' ); ?>
		</span>
	</div>

	<div class="pm-swatches__grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Color selection', 'pm-product-variants' ); ?>">
		<?php foreach ( $in_stock as $variant ) :
			$v_id       = $variant['id'] ?? '';
			$v_label    = $variant['label'] ?? '';
			$v_hex      = $variant['hex'] ?? '#cccccc';
			$is_default = $v_id === ( $pm_sw_default['id'] ?? '' );
			$is_light   = pm_swatch_is_light_hex( $v_hex );
			?>
			<button
				type="button"
				class="pm-swatch<?php echo $is_default ? ' pm-swatch--selected' : ''; ?><?php echo $is_light ? ' pm-swatch--light' : ''; ?>"
				role="radio"
				aria-checked="<?php echo $is_default ? 'true' : 'false'; ?>"
				aria-label="<?php echo esc_attr( $v_label ); ?>"
				tabindex="<?php echo $is_default ? '0' : '-1'; ?>"
				data-slug="<?php echo esc_attr( $v_id ); ?>"
				data-hex="<?php echo esc_attr( $v_hex ); ?>"
				data-label="<?php echo esc_attr( $v_label ); ?>"
			>
				<span class="pm-swatch__fill" style="background-color:<?php echo esc_attr( $v_hex ); ?>;"></span>
				<span class="pm-swatch__check" aria-hidden="true">
					<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M2.5 6L5 8.5L9.5 3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</span>
			</button>
		<?php endforeach; ?>
	</div>
</div>
