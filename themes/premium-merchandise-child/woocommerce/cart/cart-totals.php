<?php
/**
 * Cart totals — Apparelizer override.
 *
 * Replaces WC's default cart-totals.php with an itemised list (Order Item
 * Count → Item Subtotal → Shipping → Subtotal → Tax → Estimated Total)
 * matching the polish pass from 2026-06-05. Keeps every WC action hook so
 * shipping calculators / coupon plugins still wire in.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

$pm_cart        = WC()->cart;
$pm_item_count  = $pm_cart ? (int) $pm_cart->get_cart_contents_count() : 0;
$pm_item_subtotal = $pm_cart ? $pm_cart->get_cart_subtotal() : '';
$pm_total_label = wc_tax_enabled() && ! $pm_cart->display_prices_including_tax() ? __( 'Estimated Total', 'apparelizer' ) : __( 'Total', 'apparelizer' );
?>

<div class="cart_totals <?php echo ( WC()->customer && WC()->customer->has_calculated_shipping() ) ? 'calculated_shipping' : ''; ?>">

	<?php do_action( 'woocommerce_before_cart_totals' ); ?>

	<h2><?php esc_html_e( 'Order summary', 'apparelizer' ); ?></h2>

	<table cellspacing="0" class="shop_table shop_table_responsive">

		<tr class="cart-item-count">
			<th><?php esc_html_e( 'Order Item Count', 'apparelizer' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Order Item Count', 'apparelizer' ); ?>">
				<?php echo esc_html( (string) $pm_item_count ); ?>
			</td>
		</tr>

		<tr class="cart-subtotal">
			<th><?php esc_html_e( 'Item Subtotal', 'apparelizer' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Item Subtotal', 'apparelizer' ); ?>">
				<?php echo wp_kses_post( $pm_item_subtotal ); ?>
			</td>
		</tr>

		<?php foreach ( $pm_cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th>
					<?php
					wc_cart_totals_coupon_label( $coupon );
					?>
				</th>
				<td data-title="<?php echo esc_attr( wc_cart_totals_coupon_label( $coupon, false ) ); ?>">
					<?php wc_cart_totals_coupon_html( $coupon ); ?>
				</td>
			</tr>
		<?php endforeach; ?>

		<?php if ( $pm_cart->needs_shipping() && $pm_cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_cart_totals_before_shipping' ); ?>
			<?php wc_cart_totals_shipping_html(); ?>
			<?php do_action( 'woocommerce_cart_totals_after_shipping' ); ?>
		<?php elseif ( $pm_cart->needs_shipping() && 'yes' === get_option( 'woocommerce_enable_shipping_calc' ) ) : ?>
			<tr class="shipping">
				<th><?php esc_html_e( 'Shipping and Handling', 'apparelizer' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Shipping and Handling', 'apparelizer' ); ?>">
					<?php woocommerce_shipping_calculator(); ?>
				</td>
			</tr>
		<?php else : ?>
			<tr class="shipping shipping--placeholder">
				<th><?php esc_html_e( 'Shipping and Handling', 'apparelizer' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Shipping and Handling', 'apparelizer' ); ?>">
					<span class="pm-cart__placeholder">—</span>
				</td>
			</tr>
		<?php endif; ?>

		<?php foreach ( $pm_cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th><?php echo esc_html( $fee->name ); ?></th>
				<td data-title="<?php echo esc_attr( $fee->name ); ?>">
					<?php wc_cart_totals_fee_html( $fee ); ?>
				</td>
			</tr>
		<?php endforeach; ?>

		<?php
		if ( wc_tax_enabled() && ! $pm_cart->display_prices_including_tax() ) {
			$pm_taxable_address = WC()->customer->get_taxable_address();
			$pm_estimated_text  = WC()->customer->is_customer_outside_base() && ! WC()->customer->has_calculated_shipping()
				? sprintf( ' <small>' . esc_html__( '(estimated for %s)', 'woocommerce' ) . '</small>', WC()->countries->estimated_for_prefix( $pm_taxable_address[0] ) . WC()->countries->countries[ $pm_taxable_address[0] ] )
				: '';

			if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) {
				foreach ( $pm_cart->get_tax_totals() as $code => $tax ) :
					?>
					<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
						<th><?php echo esc_html( $tax->label ) . esc_html( $pm_estimated_text ); ?></th>
						<td data-title="<?php echo esc_attr( $tax->label ); ?>"><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
					</tr>
					<?php
				endforeach;
			} else {
				?>
				<tr class="tax-total">
					<th><?php echo esc_html( WC()->countries->tax_or_vat() ) . esc_html( $pm_estimated_text ); ?></th>
					<td data-title="<?php echo esc_attr( WC()->countries->tax_or_vat() ); ?>"><?php wc_cart_totals_taxes_total_html(); ?></td>
				</tr>
				<?php
			}
		} else {
			?>
			<tr class="tax-total tax-total--placeholder">
				<th><?php esc_html_e( 'Tax', 'apparelizer' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Tax', 'apparelizer' ); ?>">
					<span class="pm-cart__placeholder">—</span>
				</td>
			</tr>
			<?php
		}
		?>

		<?php do_action( 'woocommerce_cart_totals_before_order_total' ); ?>

		<tr class="order-total">
			<th><?php echo esc_html( $pm_total_label ); ?></th>
			<td data-title="<?php echo esc_attr( $pm_total_label ); ?>">
				<?php wc_cart_totals_order_total_html(); ?>
			</td>
		</tr>

		<?php do_action( 'woocommerce_cart_totals_after_order_total' ); ?>

	</table>

	<?php do_action( 'woocommerce_proceed_to_checkout' ); ?>

	<?php do_action( 'woocommerce_after_cart_totals' ); ?>

</div>
