<?php
/**
 * PM_Designer_Settings — WooCommerce → Apparelizer Designer admin page.
 *
 * Currently a status / info page (no editable settings yet). Explains what
 * the plugin does, where it appears on the storefront, and reports the
 * current implementation status (which subsystems are wired vs scaffolded).
 *
 * Same shape as PM_Quote_Settings (Plugin C) — mirrors the convention so the
 * admin UX is consistent across the three plugins.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Designer admin info / settings screen.
 */
final class PM_Designer_Settings {

	/**
	 * Admin page slug. Public — referenced by the Settings action link in the
	 * plugin bootstrap and (eventually) by Plugin A's wayfinder.
	 */
	public const PAGE_SLUG = 'pm-designer';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Settings|null
	 */
	private static ?PM_Designer_Settings $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Settings
	 */
	public static function instance(): PM_Designer_Settings {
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
	}

	/**
	 * Register the WooCommerce submenu page.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Apparelizer — Designer', 'pm-designer' ),
			__( 'Apparelizer Designer', 'pm-designer' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}
	}

	/**
	 * Add WordPress help tabs for the designer settings page.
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
				'id'      => 'apparelizer-designer-flow',
				'title'   => __( 'Buy Flow', 'pm-designer' ),
				'content' => '<p>' . esc_html__( 'Apparelizer Designer owns the customer buy path: Design Now, canvas editing, quantity selection, estimate summary, Buy Now, cart metadata, order metadata, preview images, and print files.', 'pm-designer' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-designer-compatibility',
				'title'   => __( 'Cart/Checkout', 'pm-designer' ),
				'content' => '<p>' . esc_html__( 'Supported: raw [woocommerce_cart] / [woocommerce_checkout] shortcodes or WooCommerce Classic Cart / Classic Checkout blocks. Unsupported for MVP: modern WooCommerce Cart / Checkout Blocks.', 'pm-designer' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'apparelizer-designer-saves',
				'title'   => __( 'Saves & Media', 'pm-designer' ),
				'content' => '<p>' . esc_html__( 'Logged-in users auto-save after idle changes. Guests must click Save intentionally. Anonymous saved designs prune after 3 days with their preview and print-file attachments.', 'pm-designer' ) . '</p>',
			)
		);
	}

	/**
	 * Render the info page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pm-designer' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Apparelizer — Designer', 'pm-designer' ); ?></h1>

			<div class="card" style="max-width:720px;">
				<h2><?php esc_html_e( 'What this plugin does', 'pm-designer' ); ?></h2>
				<p><?php esc_html_e( 'Provides a Fabric.js-powered custom design tool where customers can upload logos, add text, and arrange artwork on each side of the garment. Owns the buy flow on this store: customers Design Now → arrange artwork → Edit Quantity → Get Price → Buy Now, which writes the cart line with design payload + per-size quantities + the verified unit price.', 'pm-designer' ); ?></p>

				<h3><?php esc_html_e( 'Where it appears', 'pm-designer' ); ?></h3>
				<ul style="list-style:disc;padding-left:1.5em;">
					<li><?php esc_html_e( 'Product page — "Design Now" CTA in the top section (under swatches) and inside the quote calculator card', 'pm-designer' ); ?></li>
					<li><?php esc_html_e( 'Designer modal — full-viewport overlay on the product page (no separate URL)', 'pm-designer' ); ?></li>
					<li><?php esc_html_e( 'Edit Quantity screen — per-size steppers + sticky footer, opens after the design is locked', 'pm-designer' ); ?></li>
					<li><?php esc_html_e( 'Estimated Price Summary modal — line items + Money-Saving Tips + Buy Now', 'pm-designer' ); ?></li>
					<li><?php esc_html_e( 'Cart & orders — design preview thumbnail + per-size breakdown + print-file download links', 'pm-designer' ); ?></li>
				</ul>
			</div>

			<?php $this->render_compatibility_card(); ?>

			<div class="card" style="max-width:720px;margin-top:1em;">
				<h2><?php esc_html_e( 'Status', 'pm-designer' ); ?></h2>
				<p>
					<?php
					if ( post_type_exists( 'pm_design' ) ) {
						echo '<span style="color:#00863c;">●</span> ';
						$count = wp_count_posts( 'pm_design' );
						$total = is_object( $count )
							? (int) ( ( $count->publish ?? 0 ) + ( $count->draft ?? 0 ) + ( $count->private ?? 0 ) )
							: 0;
						/* translators: %d: number of saved designs */
						printf( esc_html__( 'Saved-design storage is registered (%d designs saved).', 'pm-designer' ), $total );
					} else {
						echo '<span style="color:#d63638;">●</span> ';
						esc_html_e( 'Saved-design storage is not registered yet.', 'pm-designer' );
					}
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the classic cart/checkout compatibility status.
	 *
	 * @return void
	 */
	private function render_compatibility_card(): void {
		if ( ! class_exists( 'PM_Designer_Compatibility' ) ) {
			return;
		}

		$reports = PM_Designer_Compatibility::reports();
		$ready   = PM_Designer_Compatibility::is_ready();
		?>
		<div class="card" style="max-width:720px;margin-top:1em;">
			<h2><?php esc_html_e( 'Cart and checkout compatibility', 'pm-designer' ); ?></h2>
			<p>
				<?php esc_html_e( 'Apparelizer MVP requires WooCommerce classic Cart and Checkout rendering. Raw shortcodes and WooCommerce Classic Cart / Classic Checkout blocks are supported; modern Cart / Checkout Blocks are not supported yet.', 'pm-designer' ); ?>
			</p>
			<p>
				<strong style="color:<?php echo esc_attr( $ready ? '#00863c' : '#b32d2e' ); ?>;">
					<?php echo esc_html( $ready ? __( 'Ready', 'pm-designer' ) : __( 'Needs attention', 'pm-designer' ) ); ?>
				</strong>
			</p>
			<table class="widefat striped" style="max-width:680px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Page', 'pm-designer' ); ?></th>
						<th><?php esc_html_e( 'Required content', 'pm-designer' ); ?></th>
						<th><?php esc_html_e( 'Detected', 'pm-designer' ); ?></th>
						<th><?php esc_html_e( 'Status', 'pm-designer' ); ?></th>
						<th><?php esc_html_e( 'Action', 'pm-designer' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $reports as $type => $report ) : ?>
						<tr>
							<td><?php echo esc_html( PM_Designer_Compatibility::page_label( $type ) ); ?></td>
							<td><?php echo esc_html( (string) $report['required_content'] ); ?></td>
							<td><?php echo esc_html( (string) $report['detected'] ); ?></td>
							<td>
								<?php if ( ! empty( $report['ok'] ) ) : ?>
									<span style="color:#00863c;"><?php esc_html_e( 'Ready', 'pm-designer' ); ?></span>
								<?php else : ?>
									<span style="color:#b32d2e;"><?php echo esc_html( PM_Designer_Compatibility::status_message( $type, $report ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $report['edit_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $report['edit_url'] ); ?>"><?php esc_html_e( 'Edit page', 'pm-designer' ); ?></a>
								<?php else : ?>
									<span aria-hidden="true">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
