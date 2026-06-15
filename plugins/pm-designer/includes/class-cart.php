<?php
/**
 * PM_Designer_Cart — buy-flow cart writer + line-price authority.
 *
 * Owns the entire BUY NOW → cart pipeline per §6 / §17 (2026-05-20 buy flow
 * decision). The summary panel's BUY NOW posts to {@see self::ACTION} with the
 * full order config (per-color size grids, sides used, serialized design JSON).
 * This class:
 *
 *   1. Verifies the nonce + sanitises every input field.
 *   2. Re-runs {@see PM_Quote_Engine::unit_price()} server-side so the cart
 *      price is locked from authoritative state, never trusting the JS.
 *   3. Adds N cart items (one per selected color) sharing one design payload.
 *      Existing PM cart items are removed first — the cart holds one design
 *      at a time until Day 5/7 saved-designs let multiples coexist.
 *   4. Hooks `woocommerce_before_calculate_totals` to write `_pm_unit_price`
 *      back as the line price on every recalc.
 *   5. Hooks `woocommerce_get_item_data` (priorities 20 + 30 per §6) to show
 *      size breakdown, sides, and a back-to-designer link.
 *   6. Replaces the qty input in the cart with locked text + "Edit" link
 *      (cart qty is locked per §17 2026-05-21).
 *   7. Persists the meta onto the WC order at checkout.
 *
 * Plugin A's class-cart owns `_pm_color` at priority 10 (per §6). This class
 * owns `_pm_size_qty`, `_pm_print_sides`, `_pm_unit_price`, `_pm_quote_breakdown`,
 * `_pm_design_json` — added via cart_item_data, displayed at priorities 20/30.
 * `_pm_design_id`, `_pm_design_preview_url`, `_pm_print_files` are reserved for
 * Days 5/7/9 once the storage + print pipelines land.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart-item writer + line-price authority for the designer buy flow.
 */
final class PM_Designer_Cart {

	/**
	 * AJAX action name (mirrored to JS via `window.PMDesigner.buyNow.action`).
	 */
	public const ACTION = 'pm_designer_buy_now';

	/**
	 * Nonce action name. Mirrored when localising the JS dictionary.
	 */
	public const NONCE_ACTION = 'pm_designer_buy_now';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Designer_Cart|null
	 */
	private static ?PM_Designer_Cart $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Designer_Cart
	 */
	public static function instance(): PM_Designer_Cart {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire AJAX endpoint + cart hooks.
	 */
	private function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_buy_now' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle_buy_now' ) );

		// Lock the line price on every cart recalc.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'set_line_prices' ), 20, 1 );

		// Cart display — size breakdown + sides at priority 20, design link at 30
		// (Plugin A's _pm_color row runs at 10).
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_breakdown' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_design_link' ), 30, 2 );

		// Lock the qty input — clicking the link takes the user back to the
		// designer rather than letting them tweak qty mid-cart.
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'lock_cart_quantity' ), 10, 3 );

		// Composite thumbnail (per-color shirt + design baked together) for
		// every cart/checkout/order surface. WC's admin order screen reads
		// the product image via `woocommerce_product_get_image` — Plugin A's
		// fallback handles that.
		//
		// Thumbnail filters for supported classic templates plus partial Store
		// API image support. MVP still requires classic Cart/Checkout shortcodes.
		//   - `woocommerce_cart_item_thumbnail`: legacy shortcode cart template
		//   - `woocommerce_store_api_cart_item_images`: partial Woo Blocks thumbnail support
		//   - `woocommerce_order_item_thumbnail`: order-received page + order email
		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'override_cart_thumbnail' ), 10, 3 );
		add_filter( 'woocommerce_store_api_cart_item_images', array( $this, 'override_store_api_cart_item_images' ), 10, 3 );
		add_filter( 'woocommerce_order_item_thumbnail', array( $this, 'override_order_item_thumbnail' ), 10, 2 );

		// Render the saved design preview URL as an <img> in admin order meta.
		add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'format_admin_meta_value' ), 10, 3 );

		// Persist meta onto the order line at checkout.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_to_order' ), 20, 4 );
	}

	/* ------------------------------------------------------------------ */
	/*  AJAX — BUY NOW                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Handle BUY NOW. Validates, recomputes pricing server-side, writes N
	 * cart items, returns the cart URL for the JS to redirect to.
	 *
	 * @return void
	 */
	public function handle_buy_now(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, '_wpnonce', false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'bad-nonce',
					'message' => __( 'Security check failed. Please refresh and try again.', 'pm-designer' ),
				),
				403
			);
		}

		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'wc-missing',
					'message' => __( 'WooCommerce is not active.', 'pm-designer' ),
				),
				503
			);
		}

		if ( ! class_exists( 'PM_Quote_Engine' ) || ! class_exists( 'PM_Quote_Rules' ) ) {
			wp_send_json_error(
				array(
					'code'    => 'pricing-missing',
					'message' => __( 'Pricing engine is not available.', 'pm-designer' ),
				),
				503
			);
		}

		$product_id  = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$managed_ids = class_exists( '\\PM\\Shared\\Helpers' ) ? \PM\Shared\Helpers::managed_product_ids() : array();
		if ( $product_id <= 0 || ! in_array( $product_id, $managed_ids, true ) ) {
			wp_send_json_error(
				array(
					'code'    => 'bad-product',
					'message' => __( 'Invalid product.', 'pm-designer' ),
				),
				400
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error(
				array(
					'code'    => 'bad-product',
					'message' => __( 'Product not found.', 'pm-designer' ),
				),
				404
			);
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-key below.
		$raw_qty_by_color = isset( $_POST['size_qty_by_color'] ) && is_array( $_POST['size_qty_by_color'] )
			? wp_unslash( $_POST['size_qty_by_color'] )
			: array();
		$qty_by_color = self::sanitize_qty_by_color( $raw_qty_by_color, $product_id );
		if ( empty( $qty_by_color ) ) {
			wp_send_json_error(
				array(
					'code'    => 'no-items',
					'message' => __( 'No quantities entered.', 'pm-designer' ),
				),
				400
			);
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-key below.
		$raw_sides   = isset( $_POST['print_sides'] ) && is_array( $_POST['print_sides'] )
			? wp_unslash( $_POST['print_sides'] )
			: array();
		$print_sides = self::sanitize_print_sides( $raw_sides );

		$design_json = self::sanitize_design_json(
			isset( $_POST['design_json'] ) ? wp_unslash( $_POST['design_json'] ) : ''
		);
		if ( '' === $design_json ) {
			wp_send_json_error(
				array(
					'code'    => 'empty-design',
					'message' => __( 'Design data is missing or too large. Please save the design again and try Buy Now once more.', 'pm-designer' ),
				),
				400
			);
		}

		// Day 7: optional `design_id` — links the cart line back to the
		// saved `pm_design` post (Day 5). We re-fetch via load() because
		// PM_Designer_Storage::load() runs the same ownership check used by
		// save() — admins always pass, logged-in users need matching
		// post_author, anons need matching `pm_design_anon` cookie. Any
		// failure (missing, wrong owner, wrong product) downgrades to
		// `$design_id = 0` so the buy flow still works for unsaved designs.
		$design_id = isset( $_POST['design_id'] ) ? absint( $_POST['design_id'] ) : 0;
		if ( $design_id > 0 && class_exists( 'PM_Designer_Storage' ) ) {
			$loaded = PM_Designer_Storage::load( $design_id );
			if ( ! is_array( $loaded ) || (int) $loaded['productId'] !== $product_id ) {
				$design_id = 0;
			}
		}

		// Per-color composite PNGs (shirt + design baked together, generated
		// client-side at BUY NOW per §17 2026-05-26 Step 2). Map shape:
		//   composites[ colorSlug ] = "data:image/png;base64,…"
		// Each successful save becomes that cart line's `_pm_design_preview_*`
		// meta — one attachment per line — used by classic cart/checkout and
		// the limited Store API thumbnail filter.
		$composites_raw = array();
		if ( isset( $_POST['composites'] ) && is_array( $_POST['composites'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated per-entry by save_preview_attachment.
			$composites_raw = wp_unslash( $_POST['composites'] );
		}
		$composites_clean = array();
		foreach ( $composites_raw as $color_slug => $data_url ) {
			$color_slug = sanitize_key( (string) $color_slug );
			if ( '' === $color_slug || ! is_string( $data_url ) ) {
				continue;
			}
			$composites_clean[ $color_slug ] = $data_url;
		}

		$missing_composites = array();
		foreach ( array_keys( $qty_by_color ) as $color_slug ) {
			if ( empty( $composites_clean[ $color_slug ] ) ) {
				$missing_composites[] = $color_slug;
			}
		}
		if ( ! empty( $missing_composites ) ) {
			wp_send_json_error(
				array(
					'code'    => 'missing-previews',
					'message' => sprintf(
						/* translators: %s: comma-separated color slugs. */
						__( 'Could not prepare design previews for these colors: %s. Please wait for the shirt images to finish loading and try again.', 'pm-designer' ),
						implode( ', ', $missing_composites )
					),
					'colors'  => $missing_composites,
				),
				400
			);
		}

		// Validate pricing/cart before any media or pm_design writes. This keeps
		// invalid direct/stale AJAX requests from creating orphaned attachments.
		$total_qty = 0;
		foreach ( $qty_by_color as $sizes ) {
			$total_qty += array_sum( array_map( 'intval', $sizes ) );
		}

		$rules         = PM_Quote_Rules::get_rules();
		$min_order_qty = (int) ( $rules['min_order_qty'] ?? 1 );

		if ( $total_qty < $min_order_qty ) {
			wp_send_json_error(
				array(
					'code'        => 'below-moq',
					'minOrderQty' => $min_order_qty,
					'totalQty'    => $total_qty,
					'message'     => sprintf(
						/* translators: 1: minimum order qty, 2: actual total */
						__( 'Minimum order is %1$d shirts. You have %2$d.', 'pm-designer' ),
						$min_order_qty,
						$total_qty
					),
				),
				400
			);
		}

		$quote = PM_Quote_Engine::unit_price( $total_qty, $print_sides, $rules );
		if ( empty( $quote['ok'] ) ) {
			wp_send_json_error(
				array(
					'code'    => 'no-tier',
					'message' => __( 'No pricing tier matches that quantity.', 'pm-designer' ),
				),
				500
			);
		}

		$unit_price = (float) $quote['unit_price'];
		$cart       = WC()->cart;
		if ( ! $cart ) {
			wp_send_json_error(
				array(
					'code'    => 'cart-unavailable',
					'message' => __( 'Cart is unavailable on this request.', 'pm-designer' ),
				),
				500
			);
		}

		// Fallback single preview for the saved pm_design thumbnail. Cart
		// lines no longer use this as a per-color fallback: each cart color
		// must provide its own composite above so checkout cannot show Aqua
		// for every line when one preview build fails.
		$fallback_preview_id  = 0;
		$fallback_preview_url = '';
		if ( isset( $_POST['design_preview_dataurl'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by save_preview_attachment.
			$fallback_preview_id = self::save_preview_attachment(
				(string) wp_unslash( $_POST['design_preview_dataurl'] ),
				$product_id
			);
			if ( $fallback_preview_id > 0 ) {
				$fallback_preview_url = (string) wp_get_attachment_url( $fallback_preview_id );
			}
		}

		// Day 9 — per-side print-ready PNGs. Map shape:
		//   print_files[ sideId ] = "data:image/png;base64,…"  (multiplier=4)
		// One PNG per side that has design content. Attached to the
		// pm_design CPT post (not the cart line) because print files are
		// design-scoped, not cart-line-scoped — every color line sharing
		// the same design uses the same print files.
		//
		// If the customer never saved (design_id is 0 here), we auto-create
		// a pm_design now via PM_Designer_Storage::save() so print files
		// have somewhere to attach. The newly-created design also gets
		// stamped onto every cart line below.
		$print_files_raw = array();
		if ( isset( $_POST['print_files'] ) && is_array( $_POST['print_files'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated per-entry by save_print_file.
			$print_files_raw = wp_unslash( $_POST['print_files'] );
		}

		if ( ! empty( $print_files_raw ) && $design_id <= 0 && class_exists( 'PM_Designer_Storage' ) ) {
			// Auto-save design so print files have an owning pm_design post.
			// Use the fallback __primary__ preview as the design's thumbnail —
			// that's the active-color composite which is what the customer was
			// just looking at.
			$default_color = (string) array_key_first( $qty_by_color );
			$autosave = PM_Designer_Storage::save(
				array(
					'product_id'      => $product_id,
					'color'           => $default_color,
					'design_json'     => $design_json,
					'preview_dataurl' => isset( $_POST['design_preview_dataurl'] )
						? (string) wp_unslash( $_POST['design_preview_dataurl'] )
						: '',
				)
			);
			if ( is_array( $autosave ) && ! empty( $autosave['designId'] ) ) {
				$design_id = (int) $autosave['designId'];
			}
		}

		// Save each print file to the owning pm_design post. Failures are
		// logged but don't block the buy — print shops can regenerate later
		// from the saved design JSON if any file is missing.
		if ( $design_id > 0 && ! empty( $print_files_raw ) && class_exists( 'PM_Designer_Storage' ) ) {
			foreach ( $print_files_raw as $side => $data_url ) {
				$side = sanitize_key( (string) $side );
				if ( ! is_string( $data_url ) || '' === $data_url ) {
					continue;
				}
				PM_Designer_Storage::save_print_file( $data_url, $design_id, $side );
			}
		}

		$line_previews    = array();
		$preview_failures = array();
		foreach ( $qty_by_color as $color_slug => $sizes_map ) {
			$color_total = array_sum( array_map( 'intval', $sizes_map ) );
			if ( $color_total <= 0 ) {
				continue;
			}
			$preview_id = self::save_preview_attachment( $composites_clean[ $color_slug ], $product_id );
			if ( $preview_id <= 0 ) {
				$preview_failures[] = $color_slug;
				continue;
			}
			$line_previews[ $color_slug ] = array(
				'id'  => $preview_id,
				'url' => (string) wp_get_attachment_url( $preview_id ),
			);
		}
		if ( ! empty( $preview_failures ) ) {
			foreach ( $line_previews as $preview ) {
				if ( ! empty( $preview['id'] ) ) {
					wp_delete_attachment( (int) $preview['id'], true );
				}
			}
			wp_send_json_error(
				array(
					'code'    => 'preview-save-failed',
					'message' => sprintf(
						/* translators: %s: comma-separated color slugs. */
						__( 'Could not save design previews for these colors: %s. Please try Buy Now again.', 'pm-designer' ),
						implode( ', ', $preview_failures )
					),
					'colors'  => $preview_failures,
				),
				500
			);
		}

		// Remove any existing PM lines first — the cart holds one design at a
		// time. Day 5/7 saved-designs will let multiple coexist; for MVP we
		// keep the mental model simple ("buy now replaces what's in cart").
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['_pm_unit_price'] ) ) {
				$cart->remove_cart_item( $key );
			}
		}

		// Common meta shared by every color line. Each color line additionally
		// gets its own `_pm_color`, `_pm_size_qty`, and per-line composite
		// preview (set in the loop below).
		$common_meta = array(
			'_pm_unit_price'      => $unit_price,
			'_pm_print_sides'     => $print_sides,
			'_pm_quote_breakdown' => array(
				'tier'         => $quote['tier'],
				'tier_index'   => (int) $quote['tier_index'],
				'base_unit'    => (float) $quote['base_unit_price'],
				'side_charges' => (float) $quote['side_charges'],
				'sides'        => $quote['sides'],
				'total_qty'    => $total_qty,
				'order_total'  => (float) $quote['order_total'],
			),
			'_pm_design_json'     => $design_json,
			// Day 7: link back to the saved pm_design post when the customer
			// previously hit Save / auto-save. 0 when this design was never
			// saved (still a valid buy flow). Day 7's hydration uses this to
			// pre-load the right design when the customer clicks Edit-design.
			'_pm_design_id'       => $design_id,
		);

		$added   = 0;
		$skipped = array();
		foreach ( $qty_by_color as $color_slug => $sizes_map ) {
			$color_total = array_sum( array_map( 'intval', $sizes_map ) );
			if ( $color_total <= 0 ) {
				continue;
			}

			$variant = class_exists( 'PM_Variants_Data' )
				? PM_Variants_Data::get_variant( $product_id, $color_slug )
				: null;
			if ( ! $variant ) {
				$skipped[] = $color_slug;
				continue;
			}

			$line_preview_id  = isset( $line_previews[ $color_slug ]['id'] ) ? (int) $line_previews[ $color_slug ]['id'] : 0;
			$line_preview_url = isset( $line_previews[ $color_slug ]['url'] ) ? (string) $line_previews[ $color_slug ]['url'] : '';

			$line_meta = array_merge(
				$common_meta,
				array(
					'_pm_color'              => $color_slug,
					'_pm_size_qty'           => $sizes_map,
					'_pm_design_preview_id'  => $line_preview_id,
					'_pm_design_preview_url' => $line_preview_url,
					// Force WC to treat each color as its own line — otherwise
					// re-adding the same product collapses qty into one line.
					'pm_unique_key'          => wp_generate_uuid4(),
				)
			);

			$cart_key = $cart->add_to_cart(
				$product_id,
				$color_total,
				0,
				array(),
				$line_meta
			);

			if ( $cart_key ) {
				++$added;
			} else {
				$skipped[] = $color_slug;
			}
		}

		if ( 0 === $added ) {
			wp_send_json_error(
				array(
					'code'    => 'add-failed',
					'message' => __( 'Could not add this order to the cart.', 'pm-designer' ),
					'skipped' => $skipped,
				),
				500
			);
		}

		wp_send_json_success(
			array(
				'addedLines' => $added,
				'totalQty'   => $total_qty,
				'unitPrice'  => $unit_price,
				'orderTotal' => (float) $quote['order_total'],
				'cartUrl'    => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' ),
				'skipped'    => $skipped,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/*  Sanitisers                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Validate the per-color size map. Drops unknown colors + sizes + non-positive qty.
	 *
	 * @param array $raw        Raw input.
	 * @param int   $product_id Managed product ID.
	 * @return array<string,array<string,int>> Clean { colorSlug: { sizeSlug: qty } }.
	 */
	private static function sanitize_qty_by_color( array $raw, int $product_id ): array {
		$valid_sizes = function_exists( 'pm_quote_sizes' ) ? pm_quote_sizes() : array();
		$allowed     = array();
		foreach ( $valid_sizes as $size ) {
			$slug = (string) ( $size['slug'] ?? '' );
			if ( '' !== $slug ) {
				$allowed[ $slug ] = true;
			}
		}

		$clean = array();
		foreach ( $raw as $color_slug => $sizes ) {
			$color_slug = sanitize_key( (string) $color_slug );
			if ( '' === $color_slug || ! is_array( $sizes ) ) {
				continue;
			}
			$variant = class_exists( 'PM_Variants_Data' )
				? PM_Variants_Data::get_variant( $product_id, $color_slug )
				: null;
			if ( ! $variant || empty( $variant['in_stock'] ) ) {
				continue;
			}

			$sizes_clean = array();
			foreach ( $sizes as $size_slug => $qty ) {
				$size_slug = sanitize_key( (string) $size_slug );
				if ( '' === $size_slug || empty( $allowed[ $size_slug ] ) ) {
					continue;
				}
				$n = (int) $qty;
				if ( $n > 0 ) {
					$sizes_clean[ $size_slug ] = $n;
				}
			}
			if ( ! empty( $sizes_clean ) ) {
				$clean[ $color_slug ] = $sizes_clean;
			}
		}
		return $clean;
	}

	/**
	 * Coerce print-sides input to canonical sides + valid color keys.
	 *
	 * @param array $raw Raw input.
	 * @return array<string,string>
	 */
	private static function sanitize_print_sides( array $raw ): array {
		$valid_sides_list = function_exists( 'pm_quote_sides' ) ? pm_quote_sides() : array();
		$allowed_sides    = array();
		foreach ( $valid_sides_list as $side ) {
			$slug = (string) ( $side['slug'] ?? '' );
			if ( '' !== $slug ) {
				$allowed_sides[ $slug ] = true;
			}
		}
		$allowed_keys      = array_fill_keys( PM_Quote_Rules::COLOR_KEYS, true );
		$allowed_keys['0'] = true;

		$clean = array();
		foreach ( $raw as $side_slug => $key ) {
			$side_slug = sanitize_key( (string) $side_slug );
			if ( '' === $side_slug || empty( $allowed_sides[ $side_slug ] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $key );
			if ( '0' === $key || isset( $allowed_keys[ $key ] ) ) {
				$clean[ $side_slug ] = $key;
			}
		}
		return $clean;
	}

	/**
	 * Decode + re-encode the design JSON, dropping anything that isn't a plain
	 * JSON-decodable structure. Re-encoding strips wp_slash quoting + ensures
	 * the value is safe to round-trip through cart meta and into order meta.
	 *
	 * @param string $raw Raw input string.
	 * @return string Re-encoded JSON, or '' if the input wasn't valid.
	 */
	/**
	 * Decode + persist a base64 PNG dataURL as a media-library attachment.
	 *
	 * Validation gate:
	 *   - prefix must be `data:image/png;base64,`
	 *   - decoded payload must start with the 8-byte PNG signature
	 *   - payload must be ≤ 2 MB (canvas at 600×750 PNG is ~50-200 KB; cap
	 *     is generous but prevents 100 MB blobs from filling /uploads)
	 *
	 * The attachment is `post_status: inherit` (standard media-library) and
	 * doesn't have a parent — orphan cleanup is a Day 7 cron concern.
	 *
	 * @param string $data_url   Full `data:image/png;base64,...` string.
	 * @param int    $product_id Managed product ID (used in the post title).
	 * @return int Attachment ID, or 0 on failure.
	 */
	private static function save_preview_attachment( string $data_url, int $product_id ): int {
		// Accept both image/png (transparent design-only fallback) and image/jpeg
		// (per-color composite, opaque shirt + design). Per §17 2026-05-27 perf
		// pass, composites switched from PNG to JPEG@0.85 — ~10× smaller files
		// cut the round-trip from ~20s to ~5s on a 2-color order.
		if ( '' === $data_url || ! preg_match( '#^data:image/(png|jpe?g);base64,#i', $data_url, $m ) ) {
			return 0;
		}
		$is_jpeg = false !== stripos( $m[1], 'jp' );
		$comma   = strpos( $data_url, ',' );
		if ( false === $comma ) {
			return 0;
		}
		$base64 = substr( $data_url, $comma + 1 );
		$binary = base64_decode( $base64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own canvas export.
		if ( false === $binary ) {
			return 0;
		}
		// 4 MB cap still gates against runaway payloads — composites at the
		// reduced 480×600 JPEG land ~50-150 KB so the headroom is generous.
		if ( strlen( $binary ) > ( 4 * 1024 * 1024 ) ) {
			return 0;
		}
		// Magic-byte check matches format header so a malformed payload can't
		// sneak past the dataURL prefix.
		if ( $is_jpeg ) {
			if ( "\xFF\xD8\xFF" !== substr( $binary, 0, 3 ) ) {
				return 0;
			}
		} else {
			if ( "\x89PNG\r\n\x1a\n" !== substr( $binary, 0, 8 ) ) {
				return 0;
			}
		}

		$ext      = $is_jpeg ? 'jpg' : 'png';
		$mime     = $is_jpeg ? 'image/jpeg' : 'image/png';
		$filename = 'pm-design-' . wp_generate_password( 8, false ) . '.' . $ext;
		$upload   = wp_upload_bits( $filename, null, $binary );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$filetype   = wp_check_filetype( $upload['file'] );
		$attachment = array(
			'post_mime_type' => $filetype['type'] ?: $mime,
			'post_title'     => sprintf( 'PM Design Preview — product %d', $product_id ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			if ( file_exists( $upload['file'] ) ) {
				wp_delete_file( $upload['file'] );
			}
			return 0;
		}
		// Tag this attachment so the Media Library admin UI hides it (Layer 1
		// media cleanup, 2026-06-05). PM-internal lookups by attachment ID
		// are unaffected.
		PM_Designer_Media_Library::tag_attachment( (int) $attach_id );

		// Perf (§17 2026-05-29): we intentionally SKIP
		// wp_generate_attachment_metadata() for design previews. That call
		// spawns Imagick/GD to make 5 resized variants per attachment which
		// runs 2-5s on shared hosts — on a multi-color BUY NOW that compounds
		// (3 colors = 6-15s of pure wasted resize work). We only ever render
		// these attachments at their source dimensions (the composite is
		// already 480×600; cart thumbnail is 160×200 = 320×400 retina, well
		// within the source). Writing minimal metadata directly so the
		// attachment URL helpers still work, and skipping the resize pipeline
		// entirely. Sizes intentionally empty — `wp_get_attachment_image_url`
		// with no `$size` arg falls back to the original file, which is what
		// we want everywhere this attachment is consumed.
		$dims = @getimagesize( $upload['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- defensive against unreadable files.
		wp_update_attachment_metadata(
			$attach_id,
			array(
				'width'      => $dims ? (int) $dims[0] : 0,
				'height'     => $dims ? (int) $dims[1] : 0,
				'file'       => _wp_relative_upload_path( $upload['file'] ),
				'sizes'      => array(),
				'image_meta' => array(),
			)
		);

		return (int) $attach_id;
	}

	private static function sanitize_design_json( string $raw ): string {
		if ( '' === $raw ) {
			return '';
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}
		/* QA round 25 (2026-06-05) — bumped 256 KB → 2 MB. fabric.js
		   inlines uploaded images as base64 inside the design JSON, so
		   even a modest phone photo exceeds 256 KB after encoding. The
		   BUY NOW endpoint silently failed for any design that included
		   an upload. Mirror of the same fix in class-storage.php. */
		$json = wp_json_encode( $decoded );
		if ( false === $json || strlen( $json ) > 2097152 ) { // 2 MB
			return '';
		}
		return $json;
	}

	/* ------------------------------------------------------------------ */
	/*  Cart line pricing                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Override line pricing for every PM cart item from stored `_pm_unit_price`.
	 *
	 * Runs on `woocommerce_before_calculate_totals`. Guarded with did_action
	 * so we don't recurse when WC fires totals recalc cascades.
	 *
	 * @param WC_Cart $cart The cart being calculated.
	 * @return void
	 */
	public function set_line_prices( $cart ): void {
		if ( ! ( $cart instanceof WC_Cart ) ) {
			return;
		}
		if ( did_action( 'woocommerce_before_calculate_totals' ) >= 2 ) {
			return;
		}
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['_pm_unit_price'] ) ) {
				continue;
			}
			$unit = (float) $cart_item['_pm_unit_price'];
			if ( $unit <= 0 ) {
				continue;
			}
			if ( isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
				$cart_item['data']->set_price( $unit );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/*  Cart display                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Append size breakdown + sides + unit price to the cart row. Priority 20
	 * per §6 (Plugin A's color row runs at 10).
	 *
	 * @param array $item_data Existing cart-display rows.
	 * @param array $cart_item WC cart-item array.
	 * @return array
	 */
	public function display_breakdown( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item['_pm_unit_price'] ) ) {
			return $item_data;
		}

		if ( ! empty( $cart_item['_pm_size_qty'] ) && is_array( $cart_item['_pm_size_qty'] ) ) {
			$parts = array();
			foreach ( $cart_item['_pm_size_qty'] as $size_slug => $qty ) {
				$parts[] = strtoupper( (string) $size_slug ) . ' × ' . (int) $qty;
			}
			if ( ! empty( $parts ) ) {
				$item_data[] = array(
					'key'   => __( 'Sizes', 'pm-designer' ),
					'value' => implode( ', ', $parts ),
				);
			}
		}

		if ( ! empty( $cart_item['_pm_print_sides'] ) && is_array( $cart_item['_pm_print_sides'] ) ) {
			$side_labels = array(
				'front'       => __( 'Front', 'pm-designer' ),
				'back'        => __( 'Back', 'pm-designer' ),
				'leftSleeve'  => __( 'Left Sleeve', 'pm-designer' ),
				'rightSleeve' => __( 'Right Sleeve', 'pm-designer' ),
			);
			$sides_used = array();
			foreach ( $cart_item['_pm_print_sides'] as $side_slug => $key ) {
				if ( '0' === $key || '' === $key ) {
					continue;
				}
				$label       = $side_labels[ $side_slug ] ?? $side_slug;
				$color_label = ( 'full' === $key )
					? __( 'Full Color', 'pm-designer' )
					/* translators: %s: color count */
					: sprintf( __( '%s colors', 'pm-designer' ), $key );
				$sides_used[] = $label . ' — ' . $color_label;
			}
			if ( ! empty( $sides_used ) ) {
				$item_data[] = array(
					'key'   => __( 'Print sides', 'pm-designer' ),
					'value' => implode( ', ', $sides_used ),
				);
			}
		}

		$item_data[] = array(
			'key'   => __( 'Unit price', 'pm-designer' ),
			'value' => wp_strip_all_tags( html_entity_decode( wc_price( (float) $cart_item['_pm_unit_price'] ) ) ),
		);

		return $item_data;
	}

	/**
	 * Append an "Open in designer" link to the cart row. Priority 30 per §6.
	 *
	 * Until Day 5/7 saved-designs land, the link just routes back to the
	 * product page — the design isn't restored on the canvas. The user starts
	 * a fresh design on edit; the cart line they were editing is replaced
	 * when they BUY NOW again (handle_buy_now removes existing PM lines first).
	 *
	 * @param array $item_data Existing cart-display rows.
	 * @param array $cart_item WC cart-item array.
	 * @return array
	 */
	public function display_design_link( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item['_pm_design_json'] ) ) {
			return $item_data;
		}
		$product_id = (int) ( $cart_item['product_id'] ?? 0 );
		$edit_url   = $product_id > 0 ? get_permalink( $product_id ) : '';
		if ( ! $edit_url ) {
			return $item_data;
		}

		$link = sprintf(
			'<a class="pm-cart-edit-link" href="%s">%s</a>',
			esc_url( $edit_url ),
			esc_html__( 'Open in designer', 'pm-designer' )
		);

		$item_data[] = array(
			'key'     => __( 'Design', 'pm-designer' ),
			'value'   => __( 'Open in designer', 'pm-designer' ),
			'display' => $link,
		);

		return $item_data;
	}

	/**
	 * Override the cart-row thumbnail with a composite (variant's shirt + the
	 * customer's transparent design PNG layered on top). Falls through to the
	 * default thumbnail for non-PM cart items.
	 *
	 * @param string $thumbnail     Default thumbnail HTML.
	 * @param array  $cart_item     Cart item array.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function override_cart_thumbnail( $thumbnail, $cart_item, $cart_item_key ): string {
		if ( empty( $cart_item['_pm_unit_price'] ) ) {
			return (string) $thumbnail;
		}
		$composite = $this->render_composite_thumb(
			isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0,
			isset( $cart_item['_pm_color'] ) ? (string) $cart_item['_pm_color'] : '',
			isset( $cart_item['_pm_design_preview_url'] ) ? (string) $cart_item['_pm_design_preview_url'] : '',
			80
		);
		return '' !== $composite ? $composite : (string) $thumbnail;
	}

	/**
	 * Provide partial Store API thumbnail support for PM-designed lines.
	 *
	 * This does not make Woo Blocks fully supported; MVP checkout compatibility
	 * is still enforced by PM_Designer_Compatibility and classic shortcodes.
	 *
	 * StoreAPI returns a structured array (id, src, thumbnail, srcset, sizes,
	 * name, alt), not HTML. The block renders the `src` (or `thumbnail` for
	 * small contexts) into an `<img>`; it expects a real URL with a real
	 * attachment id. Our per-color composite saved in handle_buy_now is
	 * exactly that — a real Media Library attachment whose URL points at the
	 * shirt-photo + design composite. Returning a fresh single-image array
	 * replaces whatever WC was going to render (the product's featured image,
	 * or the placeholder if none).
	 *
	 * Earlier attempt (2026-05-26) returned a data-URI src here, which the
	 * block silently rejected. Real attachment URL fixes it.
	 *
	 * @param array  $images        StoreAPI image entries for this cart item.
	 * @param array  $cart_item     WC cart item array.
	 * @param string $cart_item_key Cart item key.
	 * @return array
	 */
	public function override_store_api_cart_item_images( $images, $cart_item, $cart_item_key ): array {
		if ( empty( $cart_item['_pm_unit_price'] ) ) {
			return is_array( $images ) ? $images : array();
		}

		$preview_url = isset( $cart_item['_pm_design_preview_url'] ) ? (string) $cart_item['_pm_design_preview_url'] : '';
		$preview_id  = isset( $cart_item['_pm_design_preview_id'] ) ? (int) $cart_item['_pm_design_preview_id'] : 0;
		if ( '' === $preview_url ) {
			return is_array( $images ) ? $images : array();
		}

		// Prefer a registered thumbnail size for the small cart context so the
		// browser doesn't paint a full-size composite into a 64×80 slot.
		$thumb_url = $preview_id > 0
			? (string) ( wp_get_attachment_image_url( $preview_id, 'woocommerce_thumbnail' ) ?: $preview_url )
			: $preview_url;

		return array(
			array(
				'id'        => $preview_id,
				'src'       => $preview_url,
				'thumbnail' => $thumb_url,
				'srcset'    => '',
				'sizes'     => '',
				'name'      => '',
				'alt'       => '',
			),
		);
	}

	/**
	 * Same composite for order-received page + order email line items.
	 *
	 * @param string $image_html Default image HTML.
	 * @param mixed  $item       Order item.
	 * @return string
	 */
	public function override_order_item_thumbnail( $image_html, $item ): string {
		if ( ! ( $item instanceof WC_Order_Item_Product ) ) {
			return (string) $image_html;
		}
		$unit_price = $item->get_meta( '_pm_unit_price', true );
		if ( empty( $unit_price ) ) {
			return (string) $image_html;
		}
		$composite = $this->render_composite_thumb(
			(int) $item->get_product_id(),
			(string) $item->get_meta( '_pm_color', true ),
			(string) $item->get_meta( '_pm_design_preview_url', true ),
			72
		);
		return '' !== $composite ? $composite : (string) $image_html;
	}

	/**
	 * Render the design preview URL as an inline <img> in the admin order
	 * line-meta display. The visible meta key set in save_to_order is
	 * "Design preview" with the URL as its value; this filter swaps that
	 * text for an actual image preview the admin can scan at a glance.
	 *
	 * @param string $display_value Default formatted value.
	 * @param object $meta          Meta data object (key/value).
	 * @param mixed  $item          Order item.
	 * @return string
	 */
	public function format_admin_meta_value( $display_value, $meta, $item ): string {
		if ( ! is_object( $meta ) ) {
			return (string) $display_value;
		}

		// "Design preview" — render the stored URL as an inline thumbnail.
		if ( __( 'Design preview', 'pm-designer' ) === $meta->key ) {
			$url = wp_strip_all_tags( (string) $display_value );
			if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				return (string) $display_value;
			}
			return sprintf(
				'<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="" style="max-width:140px;display:block;margin-top:6px;border:1px solid #ccc;border-radius:3px;"></a>',
				esc_url( $url )
			);
		}

		// Day 9 — "Source design" stores the pm_design post ID. Render as a
		// clickable admin link so fulfillment staff can jump straight to the
		// design's meta box (where the print-file downloads live) in one
		// click. Falls back to the raw ID if the link can't be built.
		if ( __( 'Source design', 'pm-designer' ) === $meta->key ) {
			$design_id = (int) wp_strip_all_tags( (string) $display_value );
			if ( $design_id <= 0 ) {
				return (string) $display_value;
			}
			$edit = get_edit_post_link( $design_id );
			if ( ! $edit ) {
				return sprintf( '#%d', $design_id );
			}
			return sprintf(
				'<a href="%1$s">#%2$d — %3$s</a>',
				esc_url( $edit ),
				$design_id,
				esc_html__( 'View print files', 'pm-designer' )
			);
		}

		return (string) $display_value;
	}

	/**
	 * Build the layered shirt + design composite HTML. Returns '' when there's
	 * no usable shirt URL AND no usable design URL — caller falls back to
	 * WC's default thumbnail.
	 *
	 * Two `<img>`s stacked via CSS in header-footer.css (`.pm-cart-thumb`) —
	 * cheaper than server-side compositing via Imagick + no CORS issues with
	 * the inksoft CDN (whose images we can't safely draw into a canvas).
	 *
	 * @param int    $product_id Product ID.
	 * @param string $color_slug Color slug (used to look up the shirt URL).
	 * @param string $design_url Design preview attachment URL.
	 * @param int    $size       Output width in px (aspect ratio fixed 4:5).
	 * @return string
	 */
	private function render_composite_thumb( int $product_id, string $color_slug, string $design_url, int $size = 80 ): string {
		$shirt_url = self::variant_thumb_url( $product_id, $color_slug );
		if ( '' === $shirt_url && '' === $design_url ) {
			return '';
		}
		$width  = max( 32, (int) $size );
		$height = (int) round( $width * 1.25 ); // 4:5 aspect — matches the canvas.

		$shirt_html  = '' !== $shirt_url
			? sprintf( '<img class="pm-cart-thumb__shirt" src="%s" alt="" loading="lazy">', esc_url( $shirt_url ) )
			: '';
		$design_html = '' !== $design_url
			? sprintf( '<img class="pm-cart-thumb__design" src="%s" alt="" loading="lazy">', esc_url( $design_url ) )
			: '';

		return sprintf(
			'<div class="pm-cart-thumb" style="width:%1$dpx;height:%2$dpx;">%3$s%4$s</div>',
			$width,
			$height,
			$shirt_html,
			$design_html
		);
	}

	/**
	 * Look up the front-view thumbnail URL for a (product, color) pair from
	 * the variants blob owned by Plugin A. Returns '' if anything is missing.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $color_slug Color slug.
	 * @return string
	 */
	private static function variant_thumb_url( int $product_id, string $color_slug ): string {
		if ( $product_id <= 0 || '' === $color_slug || ! class_exists( 'PM_Variants_Data' ) ) {
			return '';
		}
		$variant = PM_Variants_Data::get_variant( $product_id, $color_slug );
		if ( ! is_array( $variant ) || empty( $variant['images']['front'] ) ) {
			return '';
		}
		return (string) $variant['images']['front'];
	}

	/**
	 * Replace WC's qty input with locked text + "Edit" link. Cart qty is locked
	 * per §17 2026-05-21 — adjustments happen in the designer, not the cart.
	 *
	 * @param string $product_quantity Default qty input HTML.
	 * @param string $cart_item_key    Cart-item key.
	 * @param array  $cart_item        Cart item.
	 * @return string
	 */
	public function lock_cart_quantity( string $product_quantity, string $cart_item_key, array $cart_item ): string {
		if ( empty( $cart_item['_pm_unit_price'] ) ) {
			return $product_quantity;
		}
		$qty        = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
		$product_id = (int) ( $cart_item['product_id'] ?? 0 );
		$edit_url   = $product_id > 0 ? get_permalink( $product_id ) : '';

		$html = '<span class="pm-cart-qty-locked">' . esc_html( (string) $qty ) . '</span>';
		if ( $edit_url ) {
			$html .= '<a class="pm-cart-qty-edit" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'pm-designer' ) . '</a>';
		}
		return $html;
	}

	/* ------------------------------------------------------------------ */
	/*  Order persistence                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Persist all designer meta onto the order line item at checkout.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order.
	 * @return void
	 */
	public function save_to_order( $item, string $cart_item_key, array $values, $order ): void {
		if ( empty( $values['_pm_unit_price'] ) ) {
			return;
		}

		// Hidden / programmatic meta — underscore-prefixed, ignored by WC's
		// default order-line meta renderer. These are what other code reads
		// for fulfillment, refunds, and (Day 9) print-file generation.
		$hidden = array(
			'_pm_size_qty',
			'_pm_print_sides',
			'_pm_unit_price',
			'_pm_quote_breakdown',
			'_pm_design_json',
			'_pm_design_preview_url',
			'_pm_design_preview_id',
			'_pm_design_id', // Day 7 — links to the pm_design CPT post.
		);
		foreach ( $hidden as $meta_key ) {
			if ( isset( $values[ $meta_key ] ) ) {
				$item->add_meta_data( $meta_key, $values[ $meta_key ], true );
			}
		}

		// Visible meta with friendly labels — what the admin sees on the order
		// screen and the customer sees in emails. Dual-meta pattern mirrors
		// Plugin A's PM_Variants_Cart::save_to_order for `_pm_color` + "Color".
		if ( ! empty( $values['_pm_size_qty'] ) && is_array( $values['_pm_size_qty'] ) ) {
			$parts = array();
			foreach ( $values['_pm_size_qty'] as $size_slug => $qty ) {
				$parts[] = strtoupper( (string) $size_slug ) . ' × ' . (int) $qty;
			}
			if ( ! empty( $parts ) ) {
				$item->add_meta_data( __( 'Sizes', 'pm-designer' ), implode( ', ', $parts ), true );
			}
		}

		if ( ! empty( $values['_pm_print_sides'] ) && is_array( $values['_pm_print_sides'] ) ) {
			$side_labels = array(
				'front'       => __( 'Front', 'pm-designer' ),
				'back'        => __( 'Back', 'pm-designer' ),
				'leftSleeve'  => __( 'Left Sleeve', 'pm-designer' ),
				'rightSleeve' => __( 'Right Sleeve', 'pm-designer' ),
			);
			$sides_used = array();
			foreach ( $values['_pm_print_sides'] as $side_slug => $key ) {
				if ( '0' === $key || '' === $key ) {
					continue;
				}
				$label       = $side_labels[ $side_slug ] ?? $side_slug;
				$color_label = ( 'full' === $key )
					? __( 'Full Color', 'pm-designer' )
					/* translators: %s: color count */
					: sprintf( __( '%s colors', 'pm-designer' ), $key );
				$sides_used[] = $label . ' — ' . $color_label;
			}
			if ( ! empty( $sides_used ) ) {
				$item->add_meta_data( __( 'Print sides', 'pm-designer' ), implode( ', ', $sides_used ), true );
			}
		}

		$item->add_meta_data(
			__( 'Unit price', 'pm-designer' ),
			wp_strip_all_tags( html_entity_decode( wc_price( (float) $values['_pm_unit_price'] ) ) ),
			true
		);

		if ( ! empty( $values['_pm_design_preview_url'] ) ) {
			$item->add_meta_data(
				__( 'Design preview', 'pm-designer' ),
				(string) $values['_pm_design_preview_url'],
				true
			);
		}

		// Day 9 — link to the source pm_design post so admin can jump to the
		// print-file download UI in one click. Rendered as an admin URL by
		// format_admin_meta_value so it's a clickable anchor on the order
		// screen rather than a raw post ID.
		if ( ! empty( $values['_pm_design_id'] ) ) {
			$item->add_meta_data(
				__( 'Source design', 'pm-designer' ),
				(int) $values['_pm_design_id'],
				true
			);
		}
	}
}
