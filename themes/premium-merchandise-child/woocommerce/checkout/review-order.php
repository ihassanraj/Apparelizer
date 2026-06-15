<?php
/**
 * Checkout — Review order — Apparelizer override.
 *
 * Adds a product-image column to the "Your order" sidebar. The stock WC
 * template is text-only (product name + qty + meta in one cell). For a
 * custom-design store the customer's design preview is the most important
 * confirmation right before Place Order — without it the checkout reads as
 * a stripped-down list instead of "here's your custom shirt, ready to ship".
 *
 * Renders each row as `[thumbnail] | [name + qty + meta] | [subtotal]`.
 * Thumbnail routes through the existing `woocommerce_cart_item_thumbnail`
 * filter, which means PM-designed lines automatically render the
 * shirt + design composite that's already in place for the cart.
 *
 * Mirror WC's stock template otherwise — all actions/filters preserved so
 * 3rd-party extensions still wire in (coupons, fees, tax, totals).
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

/*
 * QA round 23 (2026-06-05) — DO NOT re-wrap with `<div id="order_review">`.
 * WC's parent form-checkout.php already opens that div around the
 * `woocommerce_checkout_order_review` action that includes this template.
 * Wrapping again here caused triple-nested duplicate IDs in markup and
 * collapsed the product-name column to ~1ch wide (chars rendered vertically).
 */
?>
	<table class="shop_table woocommerce-checkout-review-order-table pm-checkout-review">
		<thead>
			<tr>
				<th class="product-name"><?php esc_html_e( 'Product', 'woocommerce' ); ?></th>
				<th class="product-total"><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			do_action( 'woocommerce_review_order_before_cart_contents' );

			foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );

				if ( ! $_product || ! $_product->exists() || $cart_item['quantity'] <= 0 ) {
					continue;
				}
				if ( ! apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key ) ) {
					continue;
				}

				$thumbnail = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image(), $cart_item, $cart_item_key );
				?>
				<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item pm-checkout-row', $cart_item, $cart_item_key ) ); ?>">
					<td class="product-name pm-checkout-row__name">
						<?php
						/*
						 * QA round 24 (2026-06-05) — flex moved from <td> to an
						 * inner wrapper div. Setting `display: flex !important`
						 * on the cell broke the table's column-width logic and
						 * the cell collapsed to its content's natural size, so
						 * the product name rendered one letter per line.
						 */
						?>
						<div class="pm-checkout-row__flex">
							<div class="pm-checkout-row__thumb">
								<?php echo wp_kses_post( $thumbnail ); ?>
							</div>
							<div class="pm-checkout-row__info">
								<strong><?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key ) ); ?></strong>
								<span class="pm-checkout-row__qty">
									<?php
									echo apply_filters( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes internally.
										'woocommerce_checkout_cart_item_quantity',
										'&times;&nbsp;' . esc_html( $cart_item['quantity'] ),
										$cart_item,
										$cart_item_key
									);
									?>
								</span>
								<?php
								// PM cart-item meta (color / sizes / sides / unit price) rendered
								// by our `woocommerce_get_item_data` hooks (Plugin A + Plugin B).
								// `wc_get_formatted_cart_item_data` joins them into a definition
								// list which we restyle inside `.pm-checkout-row .wc-item-meta`.
								echo wc_get_formatted_cart_item_data( $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes internally.
								?>
							</div>
						</div>
					</td>
					<td class="product-total">
						<?php echo apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</td>
				</tr>
				<?php
			}

			do_action( 'woocommerce_review_order_after_cart_contents' );
			?>
		</tbody>
		<tfoot>

			<tr class="cart-subtotal">
				<th><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
				<td><?php wc_cart_totals_subtotal_html(); ?></td>
			</tr>

			<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
				<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
					<th><?php wc_cart_totals_coupon_label( $coupon ); ?></th>
					<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>

				<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>

				<?php wc_cart_totals_shipping_html(); ?>

				<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>

			<?php endif; ?>

			<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
				<tr class="fee">
					<th><?php echo esc_html( $fee->name ); ?></th>
					<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php
			if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) {
				$taxable_address = WC()->customer->get_taxable_address();
				$estimated_text  = WC()->customer->is_customer_outside_base() && ! WC()->customer->has_calculated_shipping()
					? sprintf( ' <small>' . esc_html__( '(estimated for %s)', 'woocommerce' ) . '</small>', WC()->countries->estimated_for_prefix( $taxable_address[0] ) . WC()->countries->countries[ $taxable_address[0] ] )
					: '';

				if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) {
					foreach ( WC()->cart->get_tax_totals() as $code => $tax ) :
						?>
						<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
							<th><?php echo esc_html( $tax->label ) . $estimated_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<td><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
						</tr>
						<?php
					endforeach;
				} else {
					?>
					<tr class="tax-total">
						<th><?php echo esc_html( WC()->countries->tax_or_vat() ) . $estimated_text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
						<td><?php wc_cart_totals_taxes_total_html(); ?></td>
					</tr>
					<?php
				}
			}
			?>

			<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

			<tr class="order-total">
				<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
				<td><?php wc_cart_totals_order_total_html(); ?></td>
			</tr>

			<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>

		</tfoot>
	</table>
