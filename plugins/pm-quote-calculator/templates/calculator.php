<?php
/**
 * Quote calculator card template.
 *
 * Variables in scope (set by PM_Quote_Form::render()):
 *   - array $rules          Decoded pm_pricing_rules.
 *   - array $sizes          [{slug, label}, ...] from pm_quote_sizes().
 *   - array $sides          [{slug, label}, ...] from pm_quote_sides().
 *   - int   $min_order_qty  Total MOQ across all sizes.
 *   - string $default_color Initial color label (e.g. "Aqua") for subtitle.
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="pm-quote" id="pm-quote">
	<div class="pm-quote__head">
		<div class="pm-quote__head-left">
			<h2 class="pm-quote__title"><?php esc_html_e( 'Or, Get a Quick Quote', 'pm-quote-calculator' ); ?></h2>
			<p class="pm-quote__subtitle">
				<?php
				printf(
					/* translators: 1: minimum order qty, 2: current color label */
					esc_html__( 'Min Qty: %1$s | %2$s', 'pm-quote-calculator' ),
					'<span class="pm-quote__minqty">' . esc_html( (string) $min_order_qty ) . '</span>',
					'<span class="pm-quote__colorname">' . esc_html( $default_color ) . '</span>'
				);
				?>
			</p>
		</div>
		<div class="pm-quote__head-right" hidden>
			<h2 class="pm-quote__price">
				<span class="pm-quote__unit"></span><span class="pm-quote__each"><?php esc_html_e( 'ea', 'pm-quote-calculator' ); ?></span>
			</h2>
			<p class="pm-quote__subtotal">
				<?php
				printf(
					/* translators: %s: order subtotal */
					esc_html__( 'Subtotal %s', 'pm-quote-calculator' ),
					'<span class="pm-quote__subtotal-value"></span>'
				);
				?>
			</p>
		</div>
	</div>

	<div class="pm-quote__fields">

		<div class="pm-quote__group">
			<h3 class="pm-quote__group-title"><?php esc_html_e( 'Enter Qty', 'pm-quote-calculator' ); ?></h3>
			<div class="pm-quote__inputs pm-quote__inputs--sizes">
				<?php foreach ( $sizes as $size ) : ?>
					<label class="pm-quote__field">
						<input
							type="number"
							min="0"
							step="1"
							placeholder="0"
							class="pm-quote__qty"
							name="pm_qty[<?php echo esc_attr( $size['slug'] ); ?>]"
							data-size="<?php echo esc_attr( $size['slug'] ); ?>"
						>
						<span class="pm-quote__field-label"><?php echo esc_html( $size['label'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pm-quote__group">
			<h3 class="pm-quote__group-title"><?php esc_html_e( 'No. of Colors', 'pm-quote-calculator' ); ?></h3>
			<div class="pm-quote__inputs pm-quote__inputs--sides">
				<?php foreach ( $sides as $side ) : ?>
					<label class="pm-quote__field">
						<span class="pm-quote__select">
							<select
								class="pm-quote__colors"
								name="pm_sides[<?php echo esc_attr( $side['slug'] ); ?>]"
								data-side="<?php echo esc_attr( $side['slug'] ); ?>"
							>
								<option value="0" selected>0</option>
								<?php foreach ( PM_Quote_Rules::COLOR_KEYS as $key ) : ?>
									<?php if ( 'full' === $key ) : ?>
										<option value="full"><?php esc_html_e( 'Full Color', 'pm-quote-calculator' ); ?></option>
									<?php else : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $key ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
						</span>
						<span class="pm-quote__field-label"><?php echo esc_html( $side['label'] ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

	</div>

	<button type="button" class="pm-quote__cta" id="pm-quote-cta">
		<span class="pm-quote__cta-label"><?php esc_html_e( 'Calculate', 'pm-quote-calculator' ); ?></span>
		<span class="pm-quote__cta-spinner" hidden aria-hidden="true"></span>
	</button>

	<p class="pm-quote__disclaimer"><?php esc_html_e( 'Not including taxes and shipping', 'pm-quote-calculator' ); ?></p>

	<div class="pm-quote__upsell" hidden>
		<h4 class="pm-quote__upsell-title"><?php esc_html_e( 'Buy More, Save More', 'pm-quote-calculator' ); ?></h4>
		<ul class="pm-quote__upsell-list">
			<li>
				<?php
				printf(
					/* translators: 1: next-tier piece count, 2: next-tier price */
					esc_html__( 'Order %1$s pieces and pay ~ %2$s each', 'pm-quote-calculator' ),
					'<span class="pm-quote__upsell-pieces"></span>',
					'<span class="pm-quote__upsell-price"></span>'
				);
				?>
			</li>
		</ul>
	</div>

	<div class="pm-quote__error" role="alert" hidden></div>

	<?php
	/**
	 * Slot — designer CTA inside the calculator card. Plugin B's
	 * PM_Designer_Frontend hooks here to render a "Design Now" button below
	 * the quote breakdown. Wrapped in a hidden container that JS reveals on
	 * the first successful Calculate — we don't surface the buy-flow entry
	 * until the customer has actually seen a price. Silent if Plugin B is
	 * not active — the calculator card is a complete UI on its own.
	 */
	?>
	<div class="pm-quote__designer-cta" hidden>
		<?php do_action( 'pm_designer_cta_slot' ); ?>
	</div>
</div>
