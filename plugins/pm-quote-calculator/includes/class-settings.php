<?php
/**
 * PM_Quote_Settings — WooCommerce → Apparelizer Pricing admin page.
 *
 * Full editor for the pm_pricing_rules option: tier table (add/remove rows),
 * per-side print-color surcharges (1c–6c + Full Color), minimum order quantity,
 * and a "Reset to demo defaults" action. All writes route through
 * PM_Quote_Rules::save_rules() so validation lives in one place.
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pricing rules admin screen.
 */
final class PM_Quote_Settings {

	/**
	 * Admin page slug.
	 */
	private const PAGE_SLUG = 'pm-quote-calculator';

	/**
	 * admin-post action name (save form).
	 */
	private const ACTION_SAVE = 'pm_quote_save_rules';

	/**
	 * admin-post action name (reset to defaults).
	 */
	private const ACTION_RESET = 'pm_quote_reset_rules';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Quote_Settings|null
	 */
	private static ?PM_Quote_Settings $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Quote_Settings
	 */
	public static function instance(): PM_Quote_Settings {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire admin hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_RESET, array( $this, 'handle_reset' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register the WooCommerce submenu page.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Apparelizer — Pricing', 'pm-quote-calculator' ),
			__( 'Apparelizer Pricing', 'pm-quote-calculator' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}
	}

	/**
	 * Add WordPress help tabs for the pricing page.
	 *
	 * @return void
	 */
	public function add_help_tabs(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-pricing-tiers',
				'title'   => __( 'Quantity Tiers', 'pm-quote-calculator' ),
				'content' => '<p>' . esc_html__( 'Quantity tiers map the total shirt quantity to a per-shirt base price. The customer can split quantity across colors and sizes; tier selection still uses the grand total.', 'pm-quote-calculator' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-pricing-print-colors',
				'title'   => __( 'Print Colors', 'pm-quote-calculator' ),
				'content' => '<p>' . esc_html__( 'Print-color surcharges are added per printed side. Full Color is the fallback for photos or artwork with more than six ink colors.', 'pm-quote-calculator' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-pricing-authority',
				'title'   => __( 'Cart Pricing', 'pm-quote-calculator' ),
				'content' => '<p>' . esc_html__( 'This plugin owns pricing rules and the quote engine. Apparelizer Designer calls that engine server-side during Buy Now, then writes the verified unit price onto each cart line.', 'pm-quote-calculator' ) . '</p>',
			)
		);
	}

	/**
	 * Enqueue admin CSS/JS only on our settings page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		$css_rel = 'assets/css/admin.css';
		$js_rel  = 'assets/js/admin.js';
		$css_abs = PM_QUOTE_DIR . $css_rel;
		$js_abs  = PM_QUOTE_DIR . $js_rel;

		wp_enqueue_style(
			'pm-quote-admin',
			PM_QUOTE_URL . $css_rel,
			array(),
			file_exists( $css_abs ) ? (string) filemtime( $css_abs ) : PM_QUOTE_VERSION
		);

		if ( file_exists( $js_abs ) ) {
			wp_enqueue_script(
				'pm-quote-admin',
				PM_QUOTE_URL . $js_rel,
				array(),
				(string) filemtime( $js_abs ),
				true
			);
		}
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pm-quote-calculator' ) );
		}

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';

		$rules        = PM_Quote_Rules::get_rules();
		$notice       = isset( $_GET['pm_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['pm_notice'] ) ) : '';
		$notice_type  = isset( $_GET['pm_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['pm_notice_type'] ) ) : 'success';
		$color_labels = self::color_labels();
		?>
		<div class="wrap pm-quote-wrap">
			<h1><?php esc_html_e( 'Apparelizer — Pricing', 'pm-quote-calculator' ); ?></h1>

			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $notice_type ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="pm-quote-card">
				<h2><?php esc_html_e( 'What this plugin does', 'pm-quote-calculator' ); ?></h2>
				<p><?php esc_html_e( 'Owns the tier-pricing structure and per-side print-color surcharges. Drives the "Get a Quick Quote" card on the product page and sets the authoritative unit price on every cart line item.', 'pm-quote-calculator' ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pm-quote-form">
				<?php wp_nonce_field( self::ACTION_SAVE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>">

				<div class="pm-quote-card">
					<h2><?php esc_html_e( 'Quantity tiers', 'pm-quote-calculator' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Each row maps a quantity range to a per-shirt unit price. Leave the "Max qty" cell of the last (highest) row empty for an open-ended top tier (e.g. 2500+).', 'pm-quote-calculator' ); ?>
					</p>

					<table class="widefat striped pm-quote-tiers" id="pm-quote-tiers">
						<thead>
							<tr>
								<th class="pm-col-min"><?php esc_html_e( 'Min qty', 'pm-quote-calculator' ); ?></th>
								<th class="pm-col-max"><?php esc_html_e( 'Max qty', 'pm-quote-calculator' ); ?></th>
								<th class="pm-col-price"><?php esc_html_e( 'Unit price ($)', 'pm-quote-calculator' ); ?></th>
								<th class="pm-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'pm-quote-calculator' ); ?></span></th>
							</tr>
						</thead>
						<tbody id="pm-quote-tiers-body">
							<?php foreach ( $rules['tiers'] as $i => $tier ) : ?>
								<?php self::render_tier_row( (int) $i, $tier ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>

					<p>
						<button type="button" class="button" id="pm-quote-add-tier">
							<?php esc_html_e( '+ Add tier', 'pm-quote-calculator' ); ?>
						</button>
					</p>

					<template id="pm-quote-tier-template">
						<?php self::render_tier_row( -1, array(), true ); ?>
					</template>
				</div>

				<div class="pm-quote-card">
					<h2><?php esc_html_e( 'Print-color surcharges (per side)', 'pm-quote-calculator' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Flat dollar amount added to the unit price for each side that has prints. "Full Color" is treated as a single per-side surcharge — pick this for photo prints or designs with more than six ink colors.', 'pm-quote-calculator' ); ?>
					</p>
					<table class="widefat striped pm-quote-colors">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Print option', 'pm-quote-calculator' ); ?></th>
								<th><?php esc_html_e( 'Surcharge per side ($)', 'pm-quote-calculator' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( PM_Quote_Rules::COLOR_KEYS as $key ) : ?>
								<tr>
									<td><?php echo esc_html( $color_labels[ $key ] ); ?></td>
									<td>
										<input
											type="number"
											step="0.01"
											min="0"
											name="rules[print_colors][<?php echo esc_attr( $key ); ?>]"
											value="<?php echo esc_attr( number_format( (float) ( $rules['print_colors'][ $key ] ?? 0 ), 2, '.', '' ) ); ?>"
										>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="pm-quote-card">
					<h2><?php esc_html_e( 'Minimum order quantity', 'pm-quote-calculator' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Total number of shirts (summed across all sizes) required before checkout is allowed.', 'pm-quote-calculator' ); ?>
					</p>
					<p>
						<label>
							<input
								type="number"
								name="rules[min_order_qty]"
								value="<?php echo esc_attr( (string) (int) $rules['min_order_qty'] ); ?>"
								min="1"
								step="1"
								class="small-text"
							>
							<?php esc_html_e( 'shirts', 'pm-quote-calculator' ); ?>
						</label>
					</p>
				</div>

				<p class="submit">
					<?php submit_button( __( 'Save pricing rules', 'pm-quote-calculator' ), 'primary', 'submit', false ); ?>
				</p>
			</form>

			<div class="pm-quote-card">
				<h2><?php esc_html_e( 'Reset to demo defaults', 'pm-quote-calculator' ); ?></h2>
				<p>
					<?php
					echo wp_kses_post(
						__( 'Replaces the current rules with the seeded demo placeholders (nine quantity tiers from $30 down to $10 per shirt; 1c–6c plus Full Color surcharges). Useful when iterating before client pricing lands. <strong>Cannot be undone.</strong>', 'pm-quote-calculator' )
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::ACTION_RESET ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_RESET ); ?>">
					<?php submit_button( __( 'Reset to demo defaults', 'pm-quote-calculator' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<div class="pm-quote-card pm-quote-card--meta">
				<h2><?php esc_html_e( 'Where this appears on the storefront', 'pm-quote-calculator' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'Product page — drives the "Or, Get a Quick Quote" card under Product Overview (per-size quantity inputs, per-side color dropdowns, multi-row "Buy More, Save More" upsell after Calculate).', 'pm-quote-calculator' ); ?></li>
					<li><?php esc_html_e( 'Product page — feeds the tier price range ("$min – $max") shown under the product title.', 'pm-quote-calculator' ); ?></li>
					<li><?php esc_html_e( 'Designer "Buy Now" flow — used by Plugin B to verify the unit price server-side before pushing the cart line.', 'pm-quote-calculator' ); ?></li>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a single tier <tr>. Used both for stored rows and the <template>.
	 *
	 * @param int   $index    Row index for the field-name array key.
	 * @param array $tier     Tier data (min_qty, max_qty, unit_price).
	 * @param bool  $template When true, leave value attrs empty (template row).
	 * @return void
	 */
	private static function render_tier_row( int $index, array $tier, bool $template = false ): void {
		$min   = $template ? '' : (string) ( (int) ( $tier['min_qty'] ?? 0 ) );
		$max   = $template || null === ( $tier['max_qty'] ?? null ) ? '' : (string) (int) $tier['max_qty'];
		$price = $template ? '' : number_format( (float) ( $tier['unit_price'] ?? 0 ), 2, '.', '' );
		$key   = $template ? '__INDEX__' : (string) $index;
		?>
		<tr class="pm-quote-tier-row">
			<td>
				<input
					type="number"
					min="1"
					step="1"
					name="rules[tiers][<?php echo esc_attr( $key ); ?>][min_qty]"
					value="<?php echo esc_attr( $min ); ?>"
					class="small-text"
					required
				>
			</td>
			<td>
				<input
					type="number"
					min="1"
					step="1"
					name="rules[tiers][<?php echo esc_attr( $key ); ?>][max_qty]"
					value="<?php echo esc_attr( $max ); ?>"
					class="small-text"
					placeholder="<?php esc_attr_e( '(open-ended)', 'pm-quote-calculator' ); ?>"
				>
			</td>
			<td>
				<input
					type="number"
					min="0"
					step="0.01"
					name="rules[tiers][<?php echo esc_attr( $key ); ?>][unit_price]"
					value="<?php echo esc_attr( $price ); ?>"
					class="small-text"
					required
				>
			</td>
			<td>
				<button type="button" class="button-link-delete pm-quote-remove-tier" aria-label="<?php esc_attr_e( 'Remove tier', 'pm-quote-calculator' ); ?>">
					<?php esc_html_e( 'Remove', 'pm-quote-calculator' ); ?>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Human labels for the print-color keys.
	 *
	 * @return array<string,string>
	 */
	private static function color_labels(): array {
		return array(
			'1'    => __( '1 color', 'pm-quote-calculator' ),
			'2'    => __( '2 colors', 'pm-quote-calculator' ),
			'3'    => __( '3 colors', 'pm-quote-calculator' ),
			'4'    => __( '4 colors', 'pm-quote-calculator' ),
			'5'    => __( '5 colors', 'pm-quote-calculator' ),
			'6'    => __( '6 colors', 'pm-quote-calculator' ),
			'full' => __( 'Full Color (photo / 7+ inks)', 'pm-quote-calculator' ),
		);
	}

	/**
	 * Handle the save form submission.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'pm-quote-calculator' ) );
		}

		check_admin_referer( self::ACTION_SAVE );

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';

		// Field comes in as a nested array under $_POST['rules']. Each leaf is
		// re-sanitized by PM_Quote_Rules::sanitize() so unslashing here is enough.
		$raw   = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array();
		$clean = PM_Quote_Rules::save_rules( $raw );

		$message = sprintf(
			/* translators: %d: number of tiers saved */
			_n( 'Pricing rules saved — %d tier active.', 'Pricing rules saved — %d tiers active.', count( $clean['tiers'] ), 'pm-quote-calculator' ),
			count( $clean['tiers'] )
		);

		self::redirect_with_notice( $message, 'success' );
	}

	/**
	 * Handle the reset form submission.
	 *
	 * @return void
	 */
	public function handle_reset(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'pm-quote-calculator' ) );
		}

		check_admin_referer( self::ACTION_RESET );

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';

		PM_Quote_Rules::reset_to_defaults();

		self::redirect_with_notice( __( 'Pricing rules reset to demo defaults.', 'pm-quote-calculator' ), 'success' );
	}

	/**
	 * Redirect back to the settings page with a notice in the query string.
	 *
	 * @param string $message Human-readable notice.
	 * @param string $type    'success' or 'error'.
	 * @return void
	 */
	private static function redirect_with_notice( string $message, string $type ): void {
		$redirect = add_query_arg(
			array(
				'page'           => self::PAGE_SLUG,
				'pm_notice'      => rawurlencode( $message ),
				'pm_notice_type' => rawurlencode( $type ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}
}
