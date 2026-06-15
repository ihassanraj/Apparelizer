<?php
/**
 * Cart page — Apparelizer override.
 *
 * Replaces WooCommerce's default 6-column shop_table layout with a card-per-
 * line layout that matches the sew-nc reference (2026-05-26): large composite
 * thumbnail left, product + meta + actions middle, totals right. PM-designed
 * lines (those with `_pm_unit_price` meta) render the rich card; non-PM lines
 * fall through to a compact row so the template still works if a stock product
 * lands in the cart later.
 *
 * Hooks preserved so WC/3rd-party extensions still wire in:
 *   - woocommerce_before_cart
 *   - woocommerce_before_cart_table  (inside .pm-cart__form)
 *   - woocommerce_before_cart_contents
 *   - woocommerce_cart_item_thumbnail / *_name / *_quantity (per line)
 *   - woocommerce_cart_contents
 *   - woocommerce_cart_actions
 *   - woocommerce_after_cart_contents
 *   - woocommerce_after_cart_table
 *   - woocommerce_cart_collaterals
 *   - woocommerce_after_cart
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_cart' ); ?>

<?php
// QA round 20 (2026-06-05) — top-of-cart utility row with a "Clear cart"
// action. Uses WC's native `?empty-cart` query param + nonce so we don't
// have to write a new endpoint. JS adds a confirm() before navigating.
$pm_clear_url = wp_nonce_url(
	add_query_arg( 'empty-cart', '1', wc_get_cart_url() ),
	'pm-empty-cart',
	'_pm_empty_cart_nonce'
);
$pm_cart_count = WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
if ( $pm_cart_count > 0 ) : ?>
	<div class="pm-cart__toolbar">
		<span class="pm-cart__toolbar-count">
			<?php
			printf(
				/* translators: %s: item count */
				esc_html( _n( '%s item', '%s items', $pm_cart_count, 'apparelizer' ) ),
				'<strong>' . esc_html( (string) $pm_cart_count ) . '</strong>'
			);
			?>
		</span>
		<a class="pm-cart__toolbar-clear"
			href="<?php echo esc_url( $pm_clear_url ); ?>"
			data-pm-cart-clear
			aria-label="<?php esc_attr_e( 'Empty the cart', 'apparelizer' ); ?>">
			<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
				<path d="M5 7h14M9 7V5h6v2M7 7l1 12h8l1-12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
			</svg>
			<?php esc_html_e( 'Clear cart', 'apparelizer' ); ?>
		</a>
	</div>
<?php endif; ?>

<form class="woocommerce-cart-form pm-cart__form" action="<?php echo esc_url( wc_get_cart_url() ); ?>" method="post">
	<?php do_action( 'woocommerce_before_cart_table' ); ?>

	<div class="pm-cart__list">
		<?php do_action( 'woocommerce_before_cart_contents' ); ?>

		<?php
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$_product   = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
			$product_id = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );

			if ( ! ( $_product && $_product->exists() && $cart_item['quantity'] > 0 && apply_filters( 'woocommerce_cart_item_visible', true, $cart_item, $cart_item_key ) ) ) {
				continue;
			}

			$is_pm        = ! empty( $cart_item['_pm_unit_price'] );
			$product_perm = apply_filters( 'woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink( $cart_item ) : '', $cart_item, $cart_item_key );
			$thumbnail    = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image(), $cart_item, $cart_item_key );
			$name         = apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key );
			$line_subtotal = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key );
			$remove_url   = wc_get_cart_remove_url( $cart_item_key );
			?>

			<div class="pm-cart__item <?php echo $is_pm ? 'pm-cart__item--designed' : 'pm-cart__item--standard'; ?>" data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>">

				<div class="pm-cart__item-thumb">
					<?php
					// Composite (shirt + design) for PM lines via the cart-item
					// thumbnail filter; falls back to WC's product image for any
					// non-PM line that happens to be in the cart.
					echo wp_kses_post( $thumbnail );
					?>
				</div>

				<div class="pm-cart__item-body">
					<h3 class="pm-cart__item-name">
						<?php
						if ( $product_perm ) {
							printf( '<a href="%s">%s</a>', esc_url( $product_perm ), wp_kses_post( $name ) );
						} else {
							echo wp_kses_post( $name );
						}
						?>
					</h3>

					<?php if ( $is_pm ) : ?>
						<dl class="pm-cart__meta">
							<?php if ( ! empty( $cart_item['_pm_color'] ) ) :
								$variant     = class_exists( 'PM_Variants_Data' )
									? PM_Variants_Data::get_variant( (int) $product_id, (string) $cart_item['_pm_color'] )
									: null;
								$color_label = $variant['label'] ?? $cart_item['_pm_color'];
								$color_hex   = $variant['hex']   ?? '#cccccc';
								?>
								<div class="pm-cart__meta-row">
									<dt><?php esc_html_e( 'Color', 'apparelizer' ); ?></dt>
									<dd class="pm-cart__color">
										<span class="pm-cart__color-dot" style="background:<?php echo esc_attr( $color_hex ); ?>"></span>
										<?php echo esc_html( $color_label ); ?>
									</dd>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $cart_item['_pm_size_qty'] ) && is_array( $cart_item['_pm_size_qty'] ) ) : ?>
								<div class="pm-cart__meta-row">
									<dt><?php esc_html_e( 'Sizes', 'apparelizer' ); ?></dt>
									<dd>
										<?php
										$pieces = array();
										foreach ( $cart_item['_pm_size_qty'] as $size_slug => $qty ) {
											$pieces[] = sprintf(
												'<span class="pm-cart__size-pill">%s <strong>×%d</strong></span>',
												esc_html( strtoupper( (string) $size_slug ) ),
												(int) $qty
											);
										}
										echo wp_kses_post( implode( ' ', $pieces ) );
										?>
									</dd>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $cart_item['_pm_print_sides'] ) && is_array( $cart_item['_pm_print_sides'] ) ) :
								$side_labels = array(
									'front'       => __( 'Front', 'apparelizer' ),
									'back'        => __( 'Back', 'apparelizer' ),
									'leftSleeve'  => __( 'Left Sleeve', 'apparelizer' ),
									'rightSleeve' => __( 'Right Sleeve', 'apparelizer' ),
								);
								$sides_used = array();
								foreach ( $cart_item['_pm_print_sides'] as $side_slug => $key ) {
									if ( '0' === $key || '' === $key ) { continue; }
									$label = $side_labels[ $side_slug ] ?? $side_slug;
									$color = ( 'full' === $key )
										? __( 'Full Color', 'apparelizer' )
										/* translators: %s: color count */
										: sprintf( __( '%s colors', 'apparelizer' ), $key );
									$sides_used[] = $label . ' — ' . $color;
								}
								if ( ! empty( $sides_used ) ) : ?>
									<div class="pm-cart__meta-row">
										<dt><?php esc_html_e( 'Print sides', 'apparelizer' ); ?></dt>
										<dd><?php echo esc_html( implode( ', ', $sides_used ) ); ?></dd>
									</div>
								<?php endif;
							endif; ?>

							<div class="pm-cart__meta-row">
								<dt><?php esc_html_e( 'Unit price', 'apparelizer' ); ?></dt>
								<dd><?php echo wp_kses_post( wc_price( (float) $cart_item['_pm_unit_price'] ) ); ?> × <?php echo (int) $cart_item['quantity']; ?> <?php esc_html_e( 'pieces', 'apparelizer' ); ?></dd>
							</div>
						</dl>
					<?php else : ?>
						<div class="pm-cart__qty">
							<?php
							$product_quantity = woocommerce_quantity_input(
								array(
									'input_name'   => "cart[{$cart_item_key}][qty]",
									'input_value'  => $cart_item['quantity'],
									'max_value'    => $_product->get_max_purchase_quantity(),
									'min_value'    => '0',
									'product_name' => $_product->get_name(),
								),
								$_product,
								false
							);
							echo apply_filters( 'woocommerce_cart_item_quantity', $product_quantity, $cart_item_key, $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</div>
					<?php endif; ?>

					<div class="pm-cart__item-actions">
						<?php if ( $is_pm && $product_perm ) :
							// Append `pm-designer=open` so designer.js auto-opens
							// the modal on arrival, and `pm-design-id=N` (Day 7)
							// when the cart line has a saved design so the
							// canvas hydrates from `pm_design` instead of
							// starting blank.
							$pm_edit_args = array( 'pm-designer' => 'open' );
							if ( ! empty( $cart_item['_pm_design_id'] ) ) {
								$pm_edit_args['pm-design-id'] = (int) $cart_item['_pm_design_id'];
							}
							$pm_edit_url = add_query_arg( $pm_edit_args, $product_perm );
							?>
							<a class="pm-cart__action-btn pm-cart__action-btn--primary" href="<?php echo esc_url( $pm_edit_url ); ?>">
								<?php esc_html_e( 'Edit design', 'apparelizer' ); ?>
							</a>
						<?php endif; ?>
						<a class="pm-cart__action-btn pm-cart__action-btn--ghost"
							href="<?php echo esc_url( $remove_url ); ?>"
							aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s from cart', 'apparelizer' ), wp_strip_all_tags( $name ) ) ); ?>"
							data-product_id="<?php echo esc_attr( $product_id ); ?>"
							data-product_sku="<?php echo esc_attr( $_product->get_sku() ); ?>">
							<?php esc_html_e( 'Remove', 'apparelizer' ); ?>
						</a>
					</div>

					<?php
					// QA round 20 (2026-06-05) — Special instructions textarea
					// per item. JS auto-saves on blur via the pm_save_special_
					// instructions AJAX endpoint (themes/inc/woocommerce.php).
					// Persists to the order line item, shows on admin order
					// screens + emailed to the printer.
					$pm_existing_note = isset( $cart_item['_pm_special_instructions'] ) ? (string) $cart_item['_pm_special_instructions'] : '';
					?>
					<div class="pm-cart__instructions">
						<label for="pm-special-<?php echo esc_attr( $cart_item_key ); ?>" class="pm-cart__instructions-label">
							<?php esc_html_e( 'Special instructions', 'apparelizer' ); ?>
							<span class="pm-cart__instructions-hint"><?php esc_html_e( 'optional — notes for the printer', 'apparelizer' ); ?></span>
						</label>
						<textarea
							class="pm-cart__instructions-input"
							id="pm-special-<?php echo esc_attr( $cart_item_key ); ?>"
							data-pm-cart-instructions
							data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
							maxlength="500"
							rows="2"
							placeholder="<?php esc_attr_e( 'e.g. ship by Friday, place logo slightly higher', 'apparelizer' ); ?>"
						><?php echo esc_textarea( $pm_existing_note ); ?></textarea>
						<span class="pm-cart__instructions-status" data-pm-cart-instructions-status aria-live="polite"></span>
					</div>
				</div>

				<div class="pm-cart__item-total">
					<span class="pm-cart__item-total-label"><?php esc_html_e( 'Line total', 'apparelizer' ); ?></span>
					<span class="pm-cart__item-total-value"><?php echo wp_kses_post( $line_subtotal ); ?></span>
				</div>

			</div>

		<?php } ?>

		<?php do_action( 'woocommerce_cart_contents' ); ?>

		<div class="pm-cart__actions">
			<?php if ( wc_coupons_enabled() ) : ?>
				<div class="pm-cart__coupon">
					<label for="coupon_code"><?php esc_html_e( 'Coupon code', 'apparelizer' ); ?></label>
					<input type="text" name="coupon_code" class="input-text pm-cart__coupon-input" id="coupon_code" value="" placeholder="<?php esc_attr_e( 'Coupon code', 'woocommerce' ); ?>">
					<button type="submit" class="button pm-cart__coupon-btn" name="apply_coupon" value="<?php esc_attr_e( 'Apply coupon', 'woocommerce' ); ?>"><?php esc_html_e( 'Apply', 'woocommerce' ); ?></button>
				</div>
			<?php endif; ?>

			<button type="submit" class="button pm-cart__update" name="update_cart" value="<?php esc_attr_e( 'Update cart', 'woocommerce' ); ?>">
				<?php esc_html_e( 'Update cart', 'woocommerce' ); ?>
			</button>

			<?php do_action( 'woocommerce_cart_actions' ); ?>
			<?php wp_nonce_field( 'woocommerce-cart', 'woocommerce-cart-nonce' ); ?>
		</div>

		<?php do_action( 'woocommerce_after_cart_contents' ); ?>
	</div>

	<?php do_action( 'woocommerce_after_cart_table' ); ?>
</form>

<?php do_action( 'woocommerce_before_cart_collaterals' ); ?>

<div class="cart-collaterals pm-cart__collaterals">
	<?php
		/**
		 * Cart collaterals hook — emits the totals box.
		 *
		 * @hooked woocommerce_cross_sell_display
		 * @hooked woocommerce_cart_totals - 10
		 */
		do_action( 'woocommerce_cart_collaterals' );
	?>
</div>

<?php
// QA round 20 (2026-06-05) — sticky bottom CTA. Desktop-only via CSS
// (the totals box already carries a Proceed-to-checkout button on
// mobile; sticky duplicate would crowd the screen). Hidden until you
// scroll past the totals box; pinned to viewport bottom thereafter.
$pm_cart_total = WC()->cart ? WC()->cart->get_total() : '';
?>
<aside class="pm-cart__sticky-cta" aria-hidden="true">
	<span class="pm-cart__sticky-cta__total">
		<?php esc_html_e( 'Estimated total:', 'apparelizer' ); ?>
		<strong><?php echo wp_kses_post( $pm_cart_total ); ?></strong>
	</span>
	<a class="pm-cart__sticky-cta__btn" href="<?php echo esc_url( wc_get_checkout_url() ); ?>">
		<?php esc_html_e( 'Proceed to checkout', 'apparelizer' ); ?>
	</a>
</aside>

<?php do_action( 'woocommerce_after_cart' ); ?>
