<?php
/**
 * PM_Designer_Dashboard — central Apparelizer admin dashboard.
 *
 * This is intentionally a coordinator screen, not a new ownership layer. The
 * three existing plugins keep their current responsibilities; the dashboard
 * reads their public surfaces and links operators to the right editor.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central status page for non-technical operators.
 */
final class PM_Designer_Dashboard {

	/**
	 * Admin page slug.
	 */
	private const PAGE_SLUG = 'apparelizer';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Dashboard|null
	 */
	private static ?PM_Designer_Dashboard $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return PM_Designer_Dashboard
	 */
	public static function instance(): PM_Designer_Dashboard {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire admin hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 8 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register the top-level Apparelizer menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$hook = add_menu_page(
			__( 'Apparelizer', 'pm-designer' ),
			__( 'Apparelizer', 'pm-designer' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-art',
			56
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}

		$sub_hook = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Apparelizer Dashboard', 'pm-designer' ),
			__( 'Dashboard', 'pm-designer' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( $sub_hook && $sub_hook !== $hook ) {
			add_action( 'load-' . $sub_hook, array( $this, 'add_help_tabs' ) );
		}
	}

	/**
	 * Add WordPress help tabs for the dashboard.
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
				'id'      => 'apparelizer-overview',
				'title'   => __( 'Overview', 'pm-designer' ),
				'content' => '<p>' . esc_html__( 'Use this dashboard as the operator map for Apparelizer. It checks product setup, colors/images, pricing, cart/checkout compatibility, upload limits, saved-design storage, and generated media tags without changing storefront data.', 'pm-designer' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-launch-flow',
				'title'   => __( 'Launch Flow', 'pm-designer' ),
				'content' => '<ol><li>' . esc_html__( 'Enable a managed WooCommerce product in Apparelizer Variants.', 'pm-designer' ) . '</li><li>' . esc_html__( 'Confirm every live color has front, back, left sleeve, and right sleeve images.', 'pm-designer' ) . '</li><li>' . esc_html__( 'Review the product print areas in the WooCommerce product editor.', 'pm-designer' ) . '</li><li>' . esc_html__( 'Set real pricing tiers, print-color charges, and MOQ in Apparelizer Pricing.', 'pm-designer' ) . '</li><li>' . esc_html__( 'Use raw WooCommerce shortcodes or the WooCommerce Classic Cart / Classic Checkout blocks.', 'pm-designer' ) . '</li><li>' . esc_html__( 'Run a complete design-to-checkout test before pushing live.', 'pm-designer' ) . '</li></ol>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-naming',
				'title'   => __( 'Naming Rule', 'pm-designer' ),
				'content' => '<p>' . esc_html__( 'The customer/admin product name is Apparelizer. Internal keys intentionally remain pm_, _pm_, PM_, PMDesigner, PMQuote, and PMVariants until a deliberate migration is built.', 'pm-designer' ) . '</p>',
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'Important', 'pm-designer' ) . '</strong></p>' .
			'<p>' . esc_html__( 'Do not switch Cart or Checkout to the modern WooCommerce Blocks for this MVP. Use classic rendering only.', 'pm-designer' ) . '</p>'
		);
	}

	/**
	 * Load dashboard CSS only on the Apparelizer page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}

		$css_rel = 'assets/css/admin.css';
		$css_abs = PM_DESIGNER_DIR . $css_rel;
		if ( file_exists( $css_abs ) ) {
			wp_enqueue_style(
				'apparelizer-admin',
				PM_DESIGNER_URL . $css_rel,
				array(),
				(string) filemtime( $css_abs )
			);
		}
	}

	/**
	 * Render the dashboard page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pm-designer' ) );
		}

		$checks   = $this->build_checks();
		$products = $this->managed_products();
		$steps    = $this->build_setup_steps( $products );
		$notice   = isset( $_GET['apparelizer_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['apparelizer_notice'] ) ) : '';
		?>
		<div class="wrap apparelizer-dashboard">
			<h1><?php esc_html_e( 'Apparelizer Dashboard', 'pm-designer' ); ?></h1>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html( $notice ); ?></p>
				</div>
			<?php endif; ?>
			<p class="apparelizer-dashboard__intro">
				<?php esc_html_e( 'Use this page as the launch-readiness map for Apparelizer. It does not replace the component editors; it tells you what is ready, what needs attention, and where to fix it.', 'pm-designer' ); ?>
			</p>

			<section class="apparelizer-card apparelizer-card--wide">
				<div class="apparelizer-card__header">
					<h2><?php esc_html_e( 'Setup checklist', 'pm-designer' ); ?></h2>
				</div>
				<ol class="apparelizer-setup">
					<?php foreach ( $steps as $step ) : ?>
						<li class="<?php echo esc_attr( ! empty( $step['ok'] ) ? 'is-complete' : 'needs-work' ); ?>">
							<div class="apparelizer-setup__status">
								<?php $this->render_badge( (bool) $step['ok'] ); ?>
							</div>
							<div class="apparelizer-setup__body">
								<strong><?php echo esc_html( $step['label'] ); ?></strong>
								<span><?php echo esc_html( $step['detail'] ); ?></span>
							</div>
							<div class="apparelizer-setup__action">
								<?php if ( ! empty( $step['url'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['action'] ); ?></a>
								<?php else : ?>
									<span aria-hidden="true">-</span>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>

			<div class="apparelizer-dashboard__grid">
				<section class="apparelizer-card apparelizer-card--wide">
					<div class="apparelizer-card__header">
						<h2><?php esc_html_e( 'Launch readiness', 'pm-designer' ); ?></h2>
					</div>
					<table class="widefat striped apparelizer-checks">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Check', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Status', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Details', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Action', 'pm-designer' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $checks as $check ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $check['label'] ); ?></strong></td>
									<td><?php $this->render_badge( (bool) $check['ok'] ); ?></td>
									<td><?php echo wp_kses_post( $check['detail'] ); ?></td>
									<td>
										<?php if ( ! empty( $check['url'] ) ) : ?>
											<a class="button button-small" href="<?php echo esc_url( $check['url'] ); ?>"><?php echo esc_html( $check['action'] ); ?></a>
										<?php else : ?>
											<span aria-hidden="true">-</span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</section>

				<section class="apparelizer-card">
					<div class="apparelizer-card__header">
						<h2><?php esc_html_e( 'Component editors', 'pm-designer' ); ?></h2>
					</div>
					<ul class="apparelizer-links">
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=pm-variants' ) ); ?>"><?php esc_html_e( 'Apparelizer Variants', 'pm-designer' ); ?></a><span><?php esc_html_e( 'Products, colors, garment images, and print areas.', 'pm-designer' ); ?></span></li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=pm-quote-calculator' ) ); ?>"><?php esc_html_e( 'Apparelizer Pricing', 'pm-designer' ); ?></a><span><?php esc_html_e( 'MOQ, tiers, and print charges.', 'pm-designer' ); ?></span></li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=pm-designer' ) ); ?>"><?php esc_html_e( 'Apparelizer Designer', 'pm-designer' ); ?></a><span><?php esc_html_e( 'Customizer status and cart/checkout compatibility.', 'pm-designer' ); ?></span></li>
					</ul>
				</section>

				<section class="apparelizer-card">
					<div class="apparelizer-card__header">
						<h2><?php esc_html_e( 'Technical naming rule', 'pm-designer' ); ?></h2>
					</div>
					<p><?php esc_html_e( 'The visible product name is Apparelizer. Internal storage and integration keys intentionally remain pm_, _pm_, PM_, PMDesigner, PMQuote, and PMVariants until a real migration exists.', 'pm-designer' ); ?></p>
				</section>

				<?php $this->render_media_tools_card(); ?>
			</div>

			<section class="apparelizer-card apparelizer-card--wide">
				<div class="apparelizer-card__header">
					<h2><?php esc_html_e( 'Managed products', 'pm-designer' ); ?></h2>
				</div>
				<?php if ( empty( $products ) ) : ?>
					<p><?php esc_html_e( 'No products are enabled for Apparelizer yet.', 'pm-designer' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pm-variants' ) ); ?>"><?php esc_html_e( 'Open Apparelizer Variants', 'pm-designer' ); ?></a></p>
				<?php else : ?>
					<table class="widefat striped apparelizer-products">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Product', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Colors', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Default color', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Missing images', 'pm-designer' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'pm-designer' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $products as $product ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $product['title'] ); ?></strong>
										<span class="apparelizer-muted">#<?php echo esc_html( (string) $product['id'] ); ?></span>
									</td>
									<td><?php echo esc_html( (string) $product['colors'] ); ?></td>
									<td><?php echo esc_html( $product['default'] ); ?></td>
									<td>
										<?php if ( $product['missing_images'] > 0 ) : ?>
											<span class="apparelizer-status apparelizer-status--bad"><?php echo esc_html( (string) $product['missing_images'] ); ?></span>
										<?php else : ?>
											<span class="apparelizer-status apparelizer-status--good"><?php esc_html_e( 'Ready', 'pm-designer' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( $product['edit_url'] ) : ?>
											<a href="<?php echo esc_url( $product['edit_url'] ); ?>"><?php esc_html_e( 'Edit product', 'pm-designer' ); ?></a>
										<?php endif; ?>
										<?php if ( $product['view_url'] ) : ?>
											<span aria-hidden="true"> | </span><a href="<?php echo esc_url( $product['view_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'pm-designer' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Build dashboard readiness checks.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function build_checks(): array {
		$checks = array();

		$checks[] = array(
			'label'  => __( 'WooCommerce', 'pm-designer' ),
			'ok'     => class_exists( 'WooCommerce' ),
			'detail' => class_exists( 'WooCommerce' ) ? __( 'WooCommerce is active.', 'pm-designer' ) : __( 'WooCommerce is not active.', 'pm-designer' ),
			'url'    => admin_url( 'plugins.php' ),
			'action' => __( 'Plugins', 'pm-designer' ),
		);

		$product_count = count( \PM\Shared\Helpers::managed_product_ids() );
		$checks[] = array(
			'label'  => __( 'Managed products', 'pm-designer' ),
			'ok'     => $product_count > 0,
			'detail' => sprintf(
				/* translators: %d: managed product count. */
				_n( '%d product is enabled for Apparelizer.', '%d products are enabled for Apparelizer.', $product_count, 'pm-designer' ),
				$product_count
			),
			'url'    => admin_url( 'admin.php?page=pm-variants' ),
			'action' => __( 'Open Variants', 'pm-designer' ),
		);

		$pricing_ready = class_exists( 'PM_Quote_Rules' );
		$rules         = $pricing_ready ? PM_Quote_Rules::get_rules() : array();
		$tier_count    = isset( $rules['tiers'] ) && is_array( $rules['tiers'] ) ? count( $rules['tiers'] ) : 0;
		$checks[] = array(
			'label'  => __( 'Pricing rules', 'pm-designer' ),
			'ok'     => $pricing_ready && $tier_count > 0,
			'detail' => $pricing_ready
				? sprintf(
					/* translators: %d: tier count. */
					_n( '%d pricing tier configured.', '%d pricing tiers configured.', $tier_count, 'pm-designer' ),
					$tier_count
				)
				: __( 'Apparelizer Pricing is not active.', 'pm-designer' ),
			'url'    => admin_url( 'admin.php?page=pm-quote-calculator' ),
			'action' => __( 'Open Pricing', 'pm-designer' ),
		);

		if ( class_exists( 'PM_Designer_Compatibility' ) ) {
			$ready = PM_Designer_Compatibility::is_ready();
			$checks[] = array(
				'label'  => __( 'Classic cart/checkout', 'pm-designer' ),
				'ok'     => $ready,
				'detail' => $ready
					? __( 'Cart and Checkout use supported classic rendering.', 'pm-designer' )
					: __( 'Cart or Checkout is missing classic rendering, or a modern WooCommerce Block is active.', 'pm-designer' ),
				'url'    => admin_url( 'admin.php?page=pm-designer' ),
				'action' => __( 'View Details', 'pm-designer' ),
			);
		}

		$count = post_type_exists( 'pm_design' ) ? wp_count_posts( 'pm_design' ) : null;
		$total = is_object( $count )
			? (int) ( ( $count->publish ?? 0 ) + ( $count->draft ?? 0 ) + ( $count->private ?? 0 ) )
			: 0;
		$checks[] = array(
			'label'  => __( 'Saved designs', 'pm-designer' ),
			'ok'     => post_type_exists( 'pm_design' ),
			'detail' => post_type_exists( 'pm_design' )
				? sprintf(
					/* translators: %d: saved design count. */
					_n( '%d saved design exists.', '%d saved designs exist.', $total, 'pm-designer' ),
					$total
				)
				: __( 'Saved-design storage is not registered.', 'pm-designer' ),
			'url'    => admin_url( 'edit.php?post_type=pm_design' ),
			'action' => __( 'View Designs', 'pm-designer' ),
		);

		$checks[] = array(
			'label'  => __( 'Upload limits', 'pm-designer' ),
			'ok'     => $this->bytes_from_ini( (string) ini_get( 'post_max_size' ) ) >= 8388608,
			'detail' => sprintf(
				/* translators: 1: upload_max_filesize, 2: post_max_size. */
				__( 'PHP upload_max_filesize: %1$s. post_max_size: %2$s.', 'pm-designer' ),
				(string) ini_get( 'upload_max_filesize' ),
				(string) ini_get( 'post_max_size' )
			),
			'url'    => '',
			'action' => '',
		);

		if ( class_exists( 'PM_Designer_Media_Library' ) ) {
			$untagged = PM_Designer_Media_Library::untagged_generated_count();
			$checks[] = array(
				'label'  => __( 'Generated media tags', 'pm-designer' ),
				'ok'     => 0 === $untagged,
				'detail' => 0 === $untagged
					? __( 'Generated Apparelizer media is tagged for hiding and cleanup.', 'pm-designer' )
					: sprintf(
						/* translators: %d: untagged generated attachment count. */
						_n( '%d older generated media file needs tagging.', '%d older generated media files need tagging.', $untagged, 'pm-designer' ),
						$untagged
					),
				'url'    => admin_url( 'admin.php?page=apparelizer' ),
				'action' => __( 'Review', 'pm-designer' ),
			);
		}

		return $checks;
	}

	/**
	 * Render generated-media maintenance tools.
	 *
	 * @return void
	 */
	private function render_media_tools_card(): void {
		if ( ! class_exists( 'PM_Designer_Media_Library' ) ) {
			return;
		}

		$untagged = PM_Designer_Media_Library::untagged_generated_count();
		?>
		<section class="apparelizer-card">
			<div class="apparelizer-card__header">
				<h2><?php esc_html_e( 'Generated media', 'pm-designer' ); ?></h2>
			</div>
			<p>
				<?php
				echo esc_html(
					0 === $untagged
						? __( 'All detected Apparelizer-generated media is tagged for Media Library hiding and cleanup.', 'pm-designer' )
						: sprintf(
							/* translators: %d: untagged generated attachment count. */
							_n( '%d older generated media file still needs the Apparelizer tag.', '%d older generated media files still need the Apparelizer tag.', $untagged, 'pm-designer' ),
							$untagged
						)
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( PM_Designer_Media_Library::NONCE_BACKFILL ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( PM_Designer_Media_Library::ACTION_BACKFILL ); ?>">
				<?php
				$button_attrs = 0 === $untagged ? array( 'disabled' => 'disabled' ) : array();
				submit_button( __( 'Tag older generated media', 'pm-designer' ), 'secondary', 'submit', false, $button_attrs );
				?>
			</form>
			<p class="description"><?php esc_html_e( 'This only tags older Apparelizer preview and print-file attachments. It does not delete files, and it is safe to run more than once.', 'pm-designer' ); ?></p>
		</section>
		<?php
	}

	/**
	 * Build the operator-facing setup checklist.
	 *
	 * @param array<int,array<string,mixed>> $products Managed product summaries.
	 * @return array<int,array<string,mixed>>
	 */
	private function build_setup_steps( array $products ): array {
		$product_count  = count( $products );
		$missing_images = 0;
		$total_colors   = 0;
		foreach ( $products as $product ) {
			$missing_images += (int) ( $product['missing_images'] ?? 0 );
			$total_colors   += (int) ( $product['colors'] ?? 0 );
		}

		$pricing_ready = false;
		$tier_count    = 0;
		if ( class_exists( 'PM_Quote_Rules' ) ) {
			$rules         = PM_Quote_Rules::get_rules();
			$tier_count    = isset( $rules['tiers'] ) && is_array( $rules['tiers'] ) ? count( $rules['tiers'] ) : 0;
			$pricing_ready = $tier_count > 0;
		}

		$classic_ready = class_exists( 'PM_Designer_Compatibility' ) && PM_Designer_Compatibility::is_ready();
		$post_max      = (string) ini_get( 'post_max_size' );
		$post_max_ok   = $this->bytes_from_ini( $post_max ) >= 8388608;

		return array(
			array(
				'label'  => __( 'Enable one managed product', 'pm-designer' ),
				'ok'     => $product_count > 0,
				'detail' => $product_count > 0
					? sprintf(
						/* translators: %d: product count. */
						_n( '%d product is enabled for Apparelizer.', '%d products are enabled for Apparelizer.', $product_count, 'pm-designer' ),
						$product_count
					)
					: __( 'No WooCommerce product is enabled for Apparelizer yet.', 'pm-designer' ),
				'url'    => admin_url( 'admin.php?page=pm-variants' ),
				'action' => __( 'Open Variants', 'pm-designer' ),
			),
			array(
				'label'  => __( 'Add product colors and garment images', 'pm-designer' ),
				'ok'     => $product_count > 0 && $total_colors > 0 && 0 === $missing_images,
				'detail' => $product_count > 0
					? sprintf(
						/* translators: 1: color count, 2: missing image count. */
						__( '%1$d colors configured. %2$d image slots missing across front, back, and sleeves.', 'pm-designer' ),
						$total_colors,
						$missing_images
					)
					: __( 'Enable a product first, then add colors and four-view garment images.', 'pm-designer' ),
				'url'    => admin_url( 'admin.php?page=pm-variants' ),
				'action' => __( 'Open Variants', 'pm-designer' ),
			),
			array(
				'label'  => __( 'Review product print areas', 'pm-designer' ),
				'ok'     => $product_count > 0 && class_exists( 'PM_Variants_Data' ) && method_exists( 'PM_Variants_Data', 'get_print_areas' ),
				'detail' => $product_count > 0
					? __( 'Each managed product has editable front, back, left sleeve, and right sleeve print boxes in the product editor.', 'pm-designer' )
					: __( 'Enable a product first, then review its print-area boxes.', 'pm-designer' ),
				'url'    => isset( $products[0]['edit_url'] ) ? (string) $products[0]['edit_url'] : admin_url( 'admin.php?page=pm-variants' ),
				'action' => __( 'Edit Product', 'pm-designer' ),
			),
			array(
				'label'  => __( 'Configure pricing and MOQ', 'pm-designer' ),
				'ok'     => $pricing_ready,
				'detail' => $pricing_ready
					? sprintf(
						/* translators: %d: tier count. */
						_n( '%d pricing tier is configured.', '%d pricing tiers are configured.', $tier_count, 'pm-designer' ),
						$tier_count
					)
					: __( 'Pricing rules are missing or Apparelizer Pricing is inactive.', 'pm-designer' ),
				'url'    => admin_url( 'admin.php?page=pm-quote-calculator' ),
				'action' => __( 'Open Pricing', 'pm-designer' ),
			),
			array(
				'label'  => __( 'Use supported cart and checkout pages', 'pm-designer' ),
				'ok'     => $classic_ready,
				'detail' => $classic_ready
					? __( 'Cart and Checkout use classic WooCommerce rendering.', 'pm-designer' )
					: __( 'Use raw shortcodes or the WooCommerce Classic Cart / Classic Checkout blocks, not the modern blocks.', 'pm-designer' ),
				'url'    => admin_url( 'admin.php?page=pm-designer' ),
				'action' => __( 'View Details', 'pm-designer' ),
			),
			array(
				'label'  => __( 'Confirm upload capacity', 'pm-designer' ),
				'ok'     => $post_max_ok,
				'detail' => sprintf(
					/* translators: %s: PHP post_max_size. */
					__( 'post_max_size is %s. 8M or higher is recommended for design JSON, previews, and print files.', 'pm-designer' ),
					$post_max
				),
				'url'    => '',
				'action' => '',
			),
		);
	}

	/**
	 * Read managed product summaries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function managed_products(): array {
		$out = array();
		$ids = \PM\Shared\Helpers::managed_product_ids();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$summary = $this->variant_summary( (int) $id );
			$out[] = array(
				'id'             => (int) $id,
				'title'          => $product->get_name(),
				'colors'         => $summary['colors'],
				'default'        => $summary['default'],
				'missing_images' => $summary['missing_images'],
				'edit_url'       => get_edit_post_link( (int) $id, '' ),
				'view_url'       => get_permalink( (int) $id ),
			);
		}
		return $out;
	}

	/**
	 * Summarize color data for one product.
	 *
	 * @param int $product_id Product ID.
	 * @return array{colors:int,default:string,missing_images:int}
	 */
	private function variant_summary( int $product_id ): array {
		$variants = class_exists( 'PM_Variants_Data' ) ? PM_Variants_Data::get_variants( $product_id ) : array();
		$default  = class_exists( 'PM_Variants_Data' ) ? PM_Variants_Data::get_default( $product_id ) : '';
		$views    = array( 'front', 'back', 'leftSleeve', 'rightSleeve' );
		$missing  = 0;
		foreach ( $variants as $variant ) {
			$images = isset( $variant['images'] ) && is_array( $variant['images'] ) ? $variant['images'] : array();
			foreach ( $views as $view ) {
				if ( empty( $images[ $view ] ) ) {
					++$missing;
				}
			}
		}
		return array(
			'colors'         => count( $variants ),
			'default'        => '' !== $default ? $default : __( 'Not set', 'pm-designer' ),
			'missing_images' => $missing,
		);
	}

	/**
	 * Convert shorthand php.ini sizes such as 8M into bytes.
	 *
	 * @param string $value Size string.
	 * @return int
	 */
	private function bytes_from_ini( string $value ): int {
		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_convert_hr_to_bytes( $value );
		}

		$value = trim( $value );
		if ( '' === $value ) {
			return 0;
		}
		$unit   = strtolower( substr( $value, -1 ) );
		$number = (float) $value;
		switch ( $unit ) {
			case 'g':
				$number *= 1024;
				// Fall through.
			case 'm':
				$number *= 1024;
				// Fall through.
			case 'k':
				$number *= 1024;
				break;
		}
		return (int) $number;
	}

	/**
	 * Render a ready/attention badge.
	 *
	 * @param bool $ok Whether the check passed.
	 * @return void
	 */
	private function render_badge( bool $ok ): void {
		$class = $ok ? 'apparelizer-status apparelizer-status--good' : 'apparelizer-status apparelizer-status--bad';
		$text  = $ok ? __( 'Ready', 'pm-designer' ) : __( 'Attention', 'pm-designer' );
		echo '<span class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
	}
}
