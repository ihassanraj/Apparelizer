<?php
/**
 * PM_Designer_Frontend — product-page UI for the designer.
 *
 * Owns:
 *   - "Design Now" CTAs (hooks `pm_designer_cta_slot` — theme dispatches in the
 *     top section, Plugin C's calculator template dispatches at the card footer)
 *   - The modal overlay markup (rendered once in the footer; hidden until JS
 *     reveals it)
 *   - Frontend CSS + JS enqueue on managed product pages
 *   - `window.PMDesigner` localized dictionary
 *
 * The Fabric.js canvas itself lives in PM_Designer_Canvas (scaffolded, not
 * yet loaded). Right now the modal opens to a placeholder body.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product-page integration for the designer.
 */
final class PM_Designer_Frontend {

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Frontend|null
	 */
	private static ?PM_Designer_Frontend $instance = null;

	/**
	 * Track whether we've already rendered the modal markup this request.
	 * Multiple CTA slot dispatches share one modal in the footer; this guard
	 * keeps the modal markup from being emitted twice if a future caller does.
	 *
	 * @var bool
	 */
	private bool $modal_rendered = false;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Frontend
	 */
	public static function instance(): PM_Designer_Frontend {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire frontend hooks.
	 */
	private function __construct() {
		add_action( 'pm_designer_cta_slot', array( $this, 'render_cta' ) );
		add_action( 'wp_footer', array( $this, 'render_modal' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Render a "Design Now" button. Dispatched by the theme (top section) and
	 * by Plugin C's calculator card template (card footer).
	 *
	 * @return void
	 */
	public function render_cta(): void {
		if ( ! self::is_managed_product_page() ) {
			return;
		}
		?>
		<button
			type="button"
			class="pm-designer-cta"
			data-pm-designer-open
			aria-haspopup="dialog"
			aria-controls="pm-designer-modal"
		>
			<?php esc_html_e( 'Design Now', 'pm-designer' ); ?>
		</button>
		<?php
	}

	/**
	 * Render the modal overlay once per request, in wp_footer.
	 *
	 * @return void
	 */
	public function render_modal(): void {
		if ( $this->modal_rendered || ! self::is_managed_product_page() ) {
			return;
		}
		$this->modal_rendered = true;
		$resolved_id           = class_exists( '\\PM\\Shared\\Helpers' )
			? \PM\Shared\Helpers::current_managed_product_id()
			: (int) get_queried_object_id();
		$product_title         = (string) get_the_title( $resolved_id );
		// Phase-1 inspector pivot (2026-06-02): single source of truth for the
		// header logo / home / cart URLs. Same helper feeds build_localized_data
		// so the server-rendered <a> tags and the JS dict can never drift.
		$header_config = self::header_config_for( $resolved_id );
		$logo_url      = (string) $header_config['logoUrl'];
		$logo_alt      = (string) $header_config['logoAlt'];
		$home_url      = (string) $header_config['homeUrl'];
		$cart_url      = (string) $header_config['cartUrl'];
		include PM_DESIGNER_DIR . 'templates/modal.php';
	}

	/**
	 * Emit the 8-icon ACTIONS row shared across the layers view + every edit-*
	 * sub-view (edit-image now; edit-text + edit-art in Phases 4 + 6). Buttons
	 * are tagged with `data-pm-action`s already handled by the click delegate
	 * in designer.js (flip-h / flip-v / center-h / center-v / center-both /
	 * copy-object / paste-object / delete-object).
	 *
	 * Class hook for the JS state walker (`.pm-designer-layers-actions__row`)
	 * is identical across all instances so updateActionsRowState() can sync
	 * the disabled state in every visible row at once.
	 *
	 * @return void
	 */
	public static function render_inspector_actions_row(): void {
		?>
		<section class="pm-designer-layers-actions" aria-label="<?php esc_attr_e( 'Actions for selected layer', 'pm-designer' ); ?>">
			<h4 class="pm-designer-layers-actions__title"><?php esc_html_e( 'ACTIONS', 'pm-designer' ); ?></h4>
			<div class="pm-designer-layers-actions__row">
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="flip-h" disabled aria-label="<?php esc_attr_e( 'Flip horizontally', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Flip horizontally', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18"/><path d="M4 8l5 4-5 4z" fill="currentColor"/><path d="M20 8l-5 4 5 4z" fill="currentColor"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="flip-v" disabled aria-label="<?php esc_attr_e( 'Flip vertically', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Flip vertically', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18"/><path d="M8 4l4 5 4-5z" fill="currentColor"/><path d="M8 20l4-5 4 5z" fill="currentColor"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="center-h" disabled aria-label="<?php esc_attr_e( 'Center horizontally on print area', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Center horizontally', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18" opacity="0.5"/><rect x="6" y="8" width="12" height="8" rx="1"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="center-v" disabled aria-label="<?php esc_attr_e( 'Center vertically on print area', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Center vertically', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18" opacity="0.5"/><rect x="8" y="6" width="8" height="12" rx="1"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="center-both" disabled aria-label="<?php esc_attr_e( 'Center on print area', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Center on print area', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 4v3M12 17v3M4 12h3M17 12h3"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="copy-object" disabled aria-label="<?php esc_attr_e( 'Copy selected layer (use Paste to add to another side)', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Copy', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="1.5"/><path d="M5 16V5a1 1 0 0 1 1-1h11" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn" data-pm-action="paste-object" disabled aria-label="<?php esc_attr_e( 'Paste copied layer', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Paste', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="6" width="13" height="14" rx="1.5"/><rect x="9" y="3" width="7" height="4" rx="1"/></svg>
				</button>
				<button type="button" class="pm-designer-layers-actions__btn pm-designer-layers-actions__btn--danger" data-pm-action="delete-object" disabled aria-label="<?php esc_attr_e( 'Delete selected layer', 'pm-designer' ); ?>" title="<?php esc_attr_e( 'Delete', 'pm-designer' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>
				</button>
			</div>
		</section>
		<?php
	}

	/**
	 * Emit the 9-swatch color palette shared by the edit-text view (Phase 4)
	 * and the edit-art view (Phase 6). Extracted on Phase 6 so the same nine
	 * colors don't drift between the two views — and so a future color list
	 * change touches one place.
	 *
	 * Container id + action are caller-supplied so the JS click delegate
	 * keeps separate cases for `set-text-color` vs `set-art-color` (each
	 * targets a different fabric property: text fill vs. group child fills).
	 *
	 * @param string $list_id        DOM id for the container (JS state grabs it).
	 * @param string $action         `data-pm-action` value on each swatch button.
	 * @param string $aria_label     Radiogroup label for the palette (translated).
	 * @param string $custom_action  Optional. When non-empty, appends a rainbow
	 *                               "custom" chip with this `data-pm-action`
	 *                               that opens the OS native color picker.
	 *                               Edit-art renders its custom chip per-row in
	 *                               JS (each row carries its own data-pm-orig);
	 *                               edit-text uses this single chip since there's
	 *                               only one current text color.
	 * @return void
	 */
	public static function render_inspector_color_palette( string $list_id, string $action, string $aria_label, string $custom_action = '' ): void {
		$colors = array(
			array( '#000000', __( 'Black', 'pm-designer' ) ),
			array( '#ffffff', __( 'White', 'pm-designer' ) ),
			array( '#e53935', __( 'Red', 'pm-designer' ) ),
			array( '#fb8c00', __( 'Orange', 'pm-designer' ) ),
			array( '#fdd835', __( 'Yellow', 'pm-designer' ) ),
			array( '#43a047', __( 'Green', 'pm-designer' ) ),
			array( '#1e63d0', __( 'Blue', 'pm-designer' ) ),
			array( '#8e24aa', __( 'Purple', 'pm-designer' ) ),
			array( '#ec407a', __( 'Pink', 'pm-designer' ) ),
		);
		?>
		<div class="pm-designer-color-palette" id="<?php echo esc_attr( $list_id ); ?>" role="radiogroup" aria-label="<?php echo esc_attr( $aria_label ); ?>">
			<?php foreach ( $colors as $c ) : ?>
				<button
					type="button"
					class="pm-designer-color-swatch<?php echo '#ffffff' === $c[0] ? ' pm-designer-color-swatch--light' : ''; ?>"
					role="radio"
					aria-checked="false"
					data-pm-action="<?php echo esc_attr( $action ); ?>"
					data-pm-color="<?php echo esc_attr( $c[0] ); ?>"
					style="background:<?php echo esc_attr( $c[0] ); ?>;"
					aria-label="<?php echo esc_attr( $c[1] ); ?>"
					title="<?php echo esc_attr( $c[1] ); ?>"
				></button>
			<?php endforeach; ?>
			<?php if ( '' !== $custom_action ) : ?>
				<button
					type="button"
					class="pm-designer-color-swatch pm-designer-color-swatch--custom"
					data-pm-action="<?php echo esc_attr( $custom_action ); ?>"
					aria-label="<?php esc_attr_e( 'Custom color', 'pm-designer' ); ?>"
					title="<?php esc_attr_e( 'Custom color', 'pm-designer' ); ?>"
				></button>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Emit the standard sub-view header (back + title + close ×) used by every
	 * inspector sub-view (product-info now; edit-image / edit-text / edit-art
	 * / upload in Phases 3-6). Both the back arrow and the × call the same
	 * `close-inspector-sub` action — JS routes to closeInspectorSubView()
	 * which clears the pinned attribute and returns to layers/empty.
	 *
	 * Echoes directly so it can be dropped into modal.php template flow.
	 *
	 * @param string $title  Translated heading shown between back and close.
	 * @return void
	 */
	public static function render_inspector_sub_header( string $title ): void {
		?>
		<header class="pm-designer-inspector__sub-header">
			<button type="button" class="pm-designer-inspector__back" data-pm-action="close-inspector-sub" aria-label="<?php esc_attr_e( 'Back to layers', 'pm-designer' ); ?>">
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
					<path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
			</button>
			<h3 class="pm-designer-inspector__sub-title"><?php echo esc_html( $title ); ?></h3>
			<button type="button" class="pm-designer-inspector__close" data-pm-action="close-inspector-sub" aria-label="<?php esc_attr_e( 'Close sub-view', 'pm-designer' ); ?>">&times;</button>
		</header>
		<?php
	}

	/**
	 * Build the header config shared by the server-rendered modal markup and
	 * the JS dictionary. Resolves: Customizer site logo (preferred) →
	 * hard-coded fallback URL → `pm_designer_header_logo_url` filter for prod
	 * override. Cart URL routes through `wc_get_cart_url()` when WC is loaded.
	 *
	 * @param int $product_id Managed-product ID for the filter context.
	 *
	 * @return array{logoUrl:string,logoAlt:string,homeUrl:string,cartUrl:string}
	 */
	public static function header_config_for( int $product_id ): array {
		$logo_url     = '';
		$site_logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		if ( $site_logo_id > 0 ) {
			$resolved = wp_get_attachment_image_url( $site_logo_id, 'medium' );
			if ( is_string( $resolved ) && '' !== $resolved ) {
				$logo_url = $resolved;
			}
		}
		if ( '' === $logo_url ) {
			$logo_url = home_url( '/wp-content/uploads/2026/06/Gemini_Generated_Image_9cte6k9cte6k9cte.png' );
		}
		$logo_url = (string) apply_filters( 'pm_designer_header_logo_url', $logo_url, $product_id );

		return array(
			'logoUrl' => $logo_url,
			'logoAlt' => (string) get_bloginfo( 'name' ),
			'homeUrl' => home_url( '/' ),
			'cartUrl' => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' ),
		);
	}

	/**
	 * Enqueue frontend CSS + JS on managed product pages.
	 *
	 * Fabric.js 5.3.0 ships as a separate handle so the ~300 KB UMD bundle is
	 * only fetched on managed product pages and stays cacheable across modal
	 * opens. designer.js declares it as a dependency so order is guaranteed.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! self::is_managed_product_page() ) {
			return;
		}

		$css_rel    = 'assets/css/designer.css';
		$js_rel     = 'assets/js/designer.js';
		$fabric_rel = 'assets/vendor/fabric.min.js';
		$css_abs    = PM_DESIGNER_DIR . $css_rel;
		$js_abs     = PM_DESIGNER_DIR . $js_rel;
		$fabric_abs = PM_DESIGNER_DIR . $fabric_rel;

		wp_enqueue_style(
			'pm-designer-frontend',
			PM_DESIGNER_URL . $css_rel,
			array(),
			file_exists( $css_abs ) ? (string) filemtime( $css_abs ) : PM_DESIGNER_VERSION
		);

		// Perf (§17 2026-05-29): fabric.js is ~300 KB (~100 KB gzipped) and
		// most product-page visits never open the designer. Don't enqueue it
		// here — designer.js loads it on-demand from `PMDesigner.fabricSrc`
		// on first `open()` call. Saves ~100 KB and 50-200 ms of parse time
		// on every uncached product-page load.
		wp_enqueue_script(
			'pm-designer-frontend',
			PM_DESIGNER_URL . $js_rel,
			array(),
			file_exists( $js_abs ) ? (string) filemtime( $js_abs ) : PM_DESIGNER_VERSION,
			true
		);

		wp_localize_script(
			'pm-designer-frontend',
			'PMDesigner',
			$this->build_localized_data() + array(
				'fabricSrc'     => PM_DESIGNER_URL . $fabric_rel . ( file_exists( $fabric_abs ) ? '?ver=' . (int) filemtime( $fabric_abs ) : '' ),
				'fabricVersion' => '5.3.0',
			)
		);
	}

	/**
	 * Build the dictionary exposed as `window.PMDesigner`.
	 *
	 * Includes the canonical four-side list (sides + labels), the default
	 * color slug + its view-URL map, and the canvas dimensions so the JS can
	 * hydrate without waiting for the first `pm:color-changed` event.
	 *
	 * @return array<string, mixed>
	 */
	private function build_localized_data(): array {
		$product_id = class_exists( '\\PM\\Shared\\Helpers' )
			? \PM\Shared\Helpers::current_managed_product_id()
			: 0;

		$sides = array(
			array( 'id' => 'front',       'label' => __( 'Front', 'pm-designer' ) ),
			array( 'id' => 'back',        'label' => __( 'Back', 'pm-designer' ) ),
			array( 'id' => 'leftSleeve',  'label' => __( 'Left Sleeve', 'pm-designer' ) ),
			array( 'id' => 'rightSleeve', 'label' => __( 'Right Sleeve', 'pm-designer' ) ),
		);

		$default_slug = '';
		$default_views = array(
			'front'       => '',
			'back'        => '',
			'leftSleeve'  => '',
			'rightSleeve' => '',
		);

		if ( $product_id > 0 && class_exists( 'PM_Variants_Data' ) ) {
			$default_slug = (string) PM_Variants_Data::get_default( $product_id );
			if ( '' !== $default_slug ) {
				$variant = PM_Variants_Data::get_variant( $product_id, $default_slug );
				if ( is_array( $variant ) && ! empty( $variant['images'] ) ) {
					foreach ( $default_views as $side => $_v ) {
						if ( ! empty( $variant['images'][ $side ] ) ) {
							$default_views[ $side ] = (string) $variant['images'][ $side ];
						}
					}
				}
			}
		}

		$buy_now = array();
		if ( class_exists( 'PM_Designer_Cart' ) ) {
			$buy_now = array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => PM_Designer_Cart::ACTION,
				'nonce'   => wp_create_nonce( PM_Designer_Cart::NONCE_ACTION ),
				'cartUrl' => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' ),
			);
		}

		// Save endpoint (Day 5). Shares admin-ajax.php with BUY NOW; separate
		// action + nonce so the two flows can't be confused server-side.
		$save = array();
		if ( class_exists( 'PM_Designer_Storage' ) ) {
			$save = array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'action'       => PM_Designer_Storage::ACTION_SAVE,
				'nonce'        => wp_create_nonce( PM_Designer_Storage::NONCE_SAVE ),
				'autoSaveMs'   => 30000,
				'autoSave'     => is_user_logged_in(),
				// Day 6 — list endpoint for the "My Saved Art" panel. Same
				// admin-ajax.php; separate nonce so list reads can't piggy-back
				// on a save nonce (no privilege escalation since both are
				// caller-scoped, but cleaner audit trail).
				'listAction'   => PM_Designer_Storage::ACTION_LIST,
				'listNonce'    => wp_create_nonce( PM_Designer_Storage::NONCE_LIST ),
			);
		}

		// Day 7: hydrate from `?pm-design-id=N` (set by the cart Edit-design
		// link). Runs the same ownership check as save() so an anon user
		// can't load someone else's saved design just by guessing IDs.
		// Pushed as raw JSON string the JS can pass straight to
		// fabric's loadFromJSON — saves a round-trip.
		$preloaded_design = null;
		if ( $product_id > 0 && class_exists( 'PM_Designer_Storage' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read, ownership checked in load().
			$preload_id = isset( $_GET['pm-design-id'] ) ? absint( $_GET['pm-design-id'] ) : 0;
			if ( $preload_id > 0 ) {
				$loaded = PM_Designer_Storage::load( $preload_id );
				if ( is_array( $loaded ) && (int) $loaded['productId'] === $product_id ) {
					$preloaded_design = $loaded;
				}
			}
		}

		// Day 8 — print-area masks. Re-tuned 2026-05-30 after second QA pass:
		// front/back masks were still too tall (extending past the chest into
		// torso); sleeve masks were positioned at the canvas center which
		// landed in empty space because the sleeve photos are side-profile
		// shots of a model where the visible sleeve is offset from the
		// canvas center, not at center like a flat-shirt photo.
		//
		// Final defaults (BELLA+CANVAS Unisex Jersey Short Sleeve Tee on the
		// stock inksoft photo composition):
		//   Front:  ~8×10″ chest print, upper-chest centered (top 30%, height 28%)
		//   Back:   ~8×11″ upper-back print (top 26%, height 32%)
		//   Sleeves: ~3×3″ badge on the visible sleeve of the side-profile
		//            photo — model is roughly center-frame so the sleeve sits
		//            in the upper-center area (top 28%, NOT at frame midpoint)
		//
		// `pct` fields are % of the stage frame for the CSS overlay div (math
		// done once in PHP). Coordinates in `x, y, width, height` are fabric
		// internal coords (600×750 canvas) — used by the JS clip-mode
		// constraint. NOTE: these defaults are tuned for the current demo
		// photos; once client-real garment images land (§16), each photo's
		// composition will likely shift the per-side coordinates — that's a
		// data change, not code. `pm_print_areas` filter is the swap point.
		$print_areas = array(
			'front'       => array( 'x' => 210, 'y' => 225, 'width' => 180, 'height' => 210, 'pct' => array( 'left' => 35, 'top' => 30, 'width' => 30, 'height' => 28 ) ),
			'back'        => array( 'x' => 210, 'y' => 195, 'width' => 180, 'height' => 240, 'pct' => array( 'left' => 35, 'top' => 26, 'width' => 30, 'height' => 32 ) ),
			'leftSleeve'  => array( 'x' => 306, 'y' => 248, 'width' => 60,  'height' => 75,  'pct' => array( 'left' => 51, 'top' => 33, 'width' => 10, 'height' => 10 ) ),
			'rightSleeve' => array( 'x' => 234, 'y' => 248, 'width' => 60,  'height' => 75,  'pct' => array( 'left' => 39, 'top' => 33, 'width' => 10, 'height' => 10 ) ),
		);
		if ( $product_id > 0 && class_exists( 'PM_Variants_Data' ) && method_exists( 'PM_Variants_Data', 'get_print_areas' ) ) {
			$print_areas = PM_Variants_Data::get_print_areas( $product_id );
		}
		$print_areas = apply_filters( 'pm_print_areas', $print_areas, $product_id );

		// Phase-1 inspector pivot (2026-06-02). Header config (logo, home, cart
		// URLs) comes from the same helper that feeds render_modal() so the
		// JS dict can never drift from the server-rendered <a> tags.
		$header_config = self::header_config_for( $product_id );

		// Phase-2 inspector pivot (2026-06-02). Product-info sub-view metadata
		// — name + SKU + manufacturer + description. Read from WC product +
		// our _pm_brand meta with the same fallback chain the theme uses for
		// pm_render_product_details. Description is wp_kses_post-cleaned on
		// the server so JS can drop it into innerHTML safely.
		$product_info = array(
			'name'         => '',
			'sku'          => '',
			'manufacturer' => '',
			'description'  => '',
		);
		if ( $product_id > 0 && function_exists( 'wc_get_product' ) ) {
			$pm_wc_product = wc_get_product( $product_id );
			if ( $pm_wc_product instanceof WC_Product ) {
				$product_info['name'] = (string) $pm_wc_product->get_name();
				$product_info['sku']  = (string) $pm_wc_product->get_sku();
				$pm_brand_meta        = (string) get_post_meta( $product_id, '_pm_brand', true );
				$product_info['manufacturer'] = '' !== $pm_brand_meta ? $pm_brand_meta : 'BELLA+CANVAS';
				$pm_description       = (string) $pm_wc_product->get_description();
				if ( '' === $pm_description ) {
					$pm_description = (string) $pm_wc_product->get_short_description();
				}
				$product_info['description'] = wp_kses_post( $pm_description );
			}
		}

		return array(
			'productId'    => $product_id,
			'sides'        => $sides,
			'defaultSide'  => 'front',
			'defaultColor' => $default_slug,
			'defaultViews' => $default_views,
			'canvas'       => array(
				'width'  => 600,
				'height' => 750,
			),
			'printAreas'   => $print_areas,
			'buyNow'       => $buy_now,
			'save'         => $save,
			'header'       => $header_config,
			'product'      => $product_info,
			'preloadedDesign' => $preloaded_design,
			'artCatalog'   => class_exists( 'PM_Designer_Art' ) ? PM_Designer_Art::catalog_for_js() : array(),
			'i18n'         => array(
				'closeLabel'   => __( 'Close designer', 'pm-designer' ),
				'loadingShirt' => __( 'Loading shirt…', 'pm-designer' ),
				'addingToCart' => __( 'Adding to cart…', 'pm-designer' ),
				'cartError'    => __( 'Could not add to cart. Please try again.', 'pm-designer' ),
				// Shown when the serialized design JSON exceeds the server's
				// 2 MB cap (uploads auto-downscale, so this needs several
				// large images stacked in one design to trigger).
				'designTooLarge' => __( 'Your design is too large — try removing an image or using a smaller photo.', 'pm-designer' ),
				'previewBuildError' => __( 'Could not prepare previews for: %s. Please wait for the shirt images to finish loading and try again.', 'pm-designer' ),
				'saving'          => __( 'Saving…', 'pm-designer' ),
				'savedNow'        => __( 'Saved just now', 'pm-designer' ),
				/* translators: %d: seconds */
				'savedAgo'        => __( 'Saved %ds ago', 'pm-designer' ),
				'saveError'       => __( 'Save failed', 'pm-designer' ),
				'loadingDesigner' => __( 'Loading designer…', 'pm-designer' ),
				'clearNoSelection' => __( 'Select something to clear first.', 'pm-designer' ),
				// Phase-1 inspector pivot — strings consumed by the right-panel
				// state machine. Headlines for sub-views are pre-translated so
				// the JS view-builder doesn't need a lookup table.
				'inspectorTitle' => __( 'Create your design', 'pm-designer' ),
				'tapToEdit'      => __( 'Tap an object to edit', 'pm-designer' ),
				'backToLayers'   => __( 'Back to layers', 'pm-designer' ),
				'editText'       => __( 'Edit Text', 'pm-designer' ),
				'editImage'      => __( 'Edit Layer', 'pm-designer' ),
				'editArt'        => __( 'Edit Art', 'pm-designer' ),
				'uploadArt'      => __( 'Upload Art', 'pm-designer' ),
				'backToProducts' => __( 'Back to Products', 'pm-designer' ),
				'goHome'         => __( 'Go to home page', 'pm-designer' ),
				'viewCart'       => __( 'View cart', 'pm-designer' ),
				// Phase-2 inspector pivot — toast shown after the copy action
				// in the layers-view ACTIONS row so the customer knows the
				// clipboard caught their selection. Paste enables instantly.
				'copiedToast'    => __( 'Copied — switch sides and click Paste', 'pm-designer' ),
			),
		);
	}

	/**
	 * Whether the current request is a managed product page.
	 *
	 * Mirrors PM_Quote_Form::is_managed_product_page() — uses the canonical
	 * `\PM\Shared\Helpers::managed_product_ids()` (theme-agnostic) and
	 * `get_queried_object_id()` (safe at wp_enqueue_scripts time).
	 *
	 * @return bool
	 */
	public static function is_managed_product_page(): bool {
		if ( ! function_exists( 'is_product' ) ) {
			return false;
		}
		if ( ! is_product() && ! is_front_page() ) {
			return false;
		}
		if ( ! class_exists( '\\PM\\Shared\\Helpers' ) ) {
			return false;
		}
		$ids = \PM\Shared\Helpers::managed_product_ids();
		if ( empty( $ids ) ) {
			return false;
		}
		if ( is_front_page() ) {
			return 1 === count( $ids );
		}
		$queried_id = (int) get_queried_object_id();
		return $queried_id > 0 && in_array( $queried_id, $ids, true );
	}
}
