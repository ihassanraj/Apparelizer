<?php
/**
 * PM_Variants_Settings — admin menu, settings page, and demo-seed actions.
 *
 * Adds "WooCommerce → Apparelizer Variants" with three things:
 *   1. Current managed-product status
 *   2. "Seed demo product" / "Reset demo data" button
 *   3. List of managed product IDs (with admin links)
 *
 * The variant meta box on the product edit screen lives in PM_Variants_Data.
 * This page handles the demo seeder and managed-product status.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI for variant data and the demo seeder.
 */
final class PM_Variants_Settings {

	/**
	 * Admin slug for the menu page.
	 */
	private const PAGE_SLUG = 'pm-variants';

	/**
	 * Action name used by the seed/reset form.
	 */
	private const ACTION = 'pm_variants_seed_action';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Settings|null
	 */
	private static ?PM_Variants_Settings $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Settings
	 */
	public static function instance(): PM_Variants_Settings {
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
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_action' ) );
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
			__( 'Apparelizer — Variants', 'pm-product-variants' ),
			__( 'Apparelizer Variants', 'pm-product-variants' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}
	}

	/**
	 * Add WordPress help tabs for the variants page.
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
				'id'      => 'apparelizer-variants-products',
				'title'   => __( 'Managed Product', 'pm-product-variants' ),
				'content' => '<p>' . esc_html__( 'A managed product is a normal WooCommerce Simple product with Apparelizer color data attached. Product title, description, base price, and featured image stay editable in the standard product editor.', 'pm-product-variants' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-variants-images',
				'title'   => __( 'Colors & Images', 'pm-product-variants' ),
				'content' => '<p>' . esc_html__( 'Each live color should have front, back, left sleeve, and right sleeve images. Missing images can prevent accurate previews in the designer, quantity screen, cart, and checkout.', 'pm-product-variants' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-variants-sync',
				'title'   => __( 'Media Sync', 'pm-product-variants' ),
				'content' => '<p>' . esc_html__( 'The image sync tool copies external demo images into the Media Library and updates variant image URLs to local copies. It is safe to re-run because already-local images are skipped.', 'pm-product-variants' ) . '</p>',
			)
		);
	}

	/**
	 * Enqueue admin CSS only on our settings page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}
		$css_path = PM_VARIANTS_DIR . 'assets/css/admin.css';
		wp_enqueue_style(
			'pm-variants-admin',
			PM_VARIANTS_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : PM_VARIANTS_VERSION
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pm-product-variants' ) );
		}

		require_once PM_VARIANTS_DIR . 'includes/class-seed.php';

		$ids        = \PM\Shared\Helpers::managed_product_ids();
		$has_seeded = ! empty( $ids );
		$notice     = isset( $_GET['pm_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['pm_notice'] ) ) : '';
		?>
		<div class="wrap pm-variants-wrap">
			<h1><?php esc_html_e( 'Apparelizer — Variants', 'pm-product-variants' ); ?></h1>

			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<div class="pm-variants-card">
				<h2><?php esc_html_e( 'Managed product', 'pm-product-variants' ); ?></h2>

				<?php if ( $has_seeded ) : ?>
					<p><?php esc_html_e( 'The following WooCommerce product is managed by Apparelizer:', 'pm-product-variants' ); ?></p>
					<ul class="pm-variants-list">
						<?php foreach ( $ids as $id ) : ?>
							<?php
							$title    = get_the_title( $id );
							$edit_url = get_edit_post_link( $id );
							$view_url = get_permalink( $id );
							?>
							<li>
								<strong>#<?php echo esc_html( (string) $id ); ?></strong> —
								<?php echo esc_html( $title ? $title : __( '(no title)', 'pm-product-variants' ) ); ?>
								<?php if ( $edit_url ) : ?>
									· <a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'pm-product-variants' ); ?></a>
								<?php endif; ?>
								<?php if ( $view_url ) : ?>
									· <a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'pm-product-variants' ); ?></a>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p><?php esc_html_e( 'No managed product yet. Click below to create the demo BELLA+CANVAS tee with 55 colors and demo pricing.', 'pm-product-variants' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="pm-variants-card">
				<h2><?php echo $has_seeded ? esc_html__( 'Reset demo data', 'pm-product-variants' ) : esc_html__( 'Seed demo product', 'pm-product-variants' ); ?></h2>

				<p>
					<?php
					echo wp_kses_post(
						$has_seeded
							? __( 'Re-writes <code>_pm_variants</code> with the 55 demo colors and resets <code>pm_pricing_rules</code> to demo defaults. Does <strong>not</strong> delete the WooCommerce product — title, description, and base price stay as you edited them.', 'pm-product-variants' )
							: __( 'Creates a Simple WooCommerce product, registers it in <code>pm_managed_product_ids</code>, populates <code>_pm_variants</code> with the 55-color demo data, and seeds <code>pm_pricing_rules</code> with demo tiers. Idempotent.', 'pm-product-variants' )
					);
					?>
				</p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<input type="hidden" name="mode" value="<?php echo esc_attr( $has_seeded ? 'reset' : 'seed' ); ?>">
					<?php
					submit_button(
						$has_seeded ? __( 'Reset to demo data', 'pm-product-variants' ) : __( 'Seed demo product', 'pm-product-variants' ),
						'primary',
						'submit',
						false
					);
					?>
				</form>
			</div>

			<?php if ( $has_seeded ) : ?>
			<div class="pm-variants-card">
				<h2><?php esc_html_e( 'Sync variant images to Media Library', 'pm-product-variants' ); ?></h2>
				<p>
					<?php
					echo wp_kses_post(
						__( 'Downloads each external variant image (the inksoft demo URLs) into the Media Library and updates <code>_pm_variants</code> to point at the local copies. Sets the default color\'s front view as the WooCommerce featured image. Safe to re-run — images that are already local are skipped.', 'pm-product-variants' )
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( PM_Variants_Image_Sync::ACTION ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( PM_Variants_Image_Sync::ACTION ); ?>">
					<p>
						<label>
							<input type="checkbox" name="only_front" value="1">
							<?php esc_html_e( 'Front view only (faster — skip back + sleeves)', 'pm-product-variants' ); ?>
						</label>
					</p>
					<?php
					submit_button(
						__( 'Sync images now', 'pm-product-variants' ),
						'secondary',
						'submit',
						false
					);
					?>
				</form>
				<p class="description" style="margin-top:10px;">
					<?php esc_html_e( 'Large color counts may take a couple of minutes. If the request times out, just click again — partial syncs are saved per-variant.', 'pm-product-variants' ); ?>
				</p>
			</div>
			<?php endif; ?>

			<div class="pm-variants-card">
				<h2><?php esc_html_e( 'How this works', 'pm-product-variants' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'The seed creates a normal WooCommerce product (type: Simple, SKU: BC3001).', 'pm-product-variants' ); ?></li>
					<li><?php esc_html_e( 'Title, description, base price, and featured image are editable in the standard Products → Edit screen afterwards.', 'pm-product-variants' ); ?></li>
					<li><?php esc_html_e( 'The colors and their 4-view images live in a single _pm_variants meta blob on the product. Edit them in the "Apparelizer Color Variants" meta box on the product edit screen.', 'pm-product-variants' ); ?></li>
					<li><?php esc_html_e( 'Pricing tiers and per-side print-color charges live in WooCommerce → Apparelizer Pricing.', 'pm-product-variants' ); ?></li>
					<li><?php esc_html_e( 'Image URLs hot-link to inksoft.com for the demo. Replace with locally-hosted, licensed assets before launch.', 'pm-product-variants' ); ?></li>
				</ol>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle the seed/reset form submission.
	 *
	 * @return void
	 */
	public function handle_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'pm-product-variants' ) );
		}

		check_admin_referer( self::ACTION );

		require_once PM_VARIANTS_DIR . 'includes/class-seed.php';

		$mode   = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'seed';
		$result = 'reset' === $mode ? PM_Variants_Seed::reset() : PM_Variants_Seed::seed();

		$redirect = add_query_arg(
			array(
				'page'      => self::PAGE_SLUG,
				'pm_notice' => rawurlencode( $result['message'] ?? '' ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}
}
