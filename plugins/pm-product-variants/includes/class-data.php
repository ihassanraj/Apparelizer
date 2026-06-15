<?php
/**
 * PM_Variants_Data — CRUD on _pm_variants post meta + product edit meta box.
 *
 * Variants are stored as a single JSON blob on the managed product post.
 * WooCommerce native variations are deliberately not used — 50+ Woo variations
 * make the admin unusable and slow REST queries.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read/write access to the variants schema and the product-edit meta box.
 */
final class PM_Variants_Data {

	/**
	 * Post meta key for the variants blob.
	 */
	public const META_KEY = '_pm_variants';

	/**
	 * Post meta key for per-product designer print areas.
	 */
	public const PRINT_AREAS_META_KEY = '_pm_print_areas';

	/**
	 * Current schema version. Bumped when migrations land.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * The four garment views in canonical order.
	 */
	private const VIEWS = array( 'front', 'back', 'leftSleeve', 'rightSleeve' );

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Data|null
	 */
	private static ?PM_Variants_Data $instance = null;

	/**
	 * Per-request in-memory cache for decoded variant blobs. Keyed by
	 * product ID. Wiped on save_blob to keep callers within the same request
	 * from reading stale data after an edit. Layered above the cross-request
	 * transient cache so a typical product-page render hits zero JSON decodes
	 * after the first lookup.
	 *
	 * @var array<int,array>
	 */
	private static array $request_cache = array();

	/**
	 * Transient key prefix for the cross-request cache.
	 */
	private const TRANSIENT_PREFIX = 'pm_variants_blob_';

	/**
	 * Transient TTL — 1 hour. Variants don't change between admin edits, and
	 * every code path that mutates the blob calls `save_blob` which busts
	 * both the request cache and the transient.
	 */
	private const TRANSIENT_TTL = HOUR_IN_SECONDS;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Data
	 */
	public static function instance(): PM_Variants_Data {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire admin hooks for the product-edit meta box.
	 *
	 * `save_customizer_toggle` runs at priority 5 — before `save_meta_box` at
	 * priority 10 — so the managed-products list reflects the new state by the
	 * time the variants blob save checks it. Otherwise unchecking the toggle
	 * would leave the metabox save running against a stale list.
	 */
	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_print_areas_meta_box' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_customizer_toggle_metabox' ) );
		add_action( 'save_post_product', array( $this, 'save_customizer_toggle' ), 5, 2 );
		add_action( 'save_post_product', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'save_post_product', array( $this, 'save_print_areas_meta_box' ), 15, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_meta_box_assets' ) );
	}

	/* ------------------------------------------------------------------ */
	/*  Static CRUD helpers                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Decode and return the full variants blob for a product.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return array{ schemaVersion: int, default: string, variants: array }
	 */
	public static function get_blob( int $product_id ): array {
		// Per-request in-memory cache (avoid repeat JSON decodes when the
		// gallery, swatches, and designer all ask for the same blob on one
		// page render — typically 3-4 calls per product page).
		if ( isset( self::$request_cache[ $product_id ] ) ) {
			return self::$request_cache[ $product_id ];
		}

		// Cross-request transient cache. Busted in save_blob on every edit
		// so callers never see stale data. 1h TTL is defensive cap — in
		// practice the bust always wins.
		$transient_key = self::TRANSIENT_PREFIX . $product_id;
		$cached        = get_transient( $transient_key );
		if ( is_array( $cached ) && isset( $cached['variants'] ) ) {
			self::$request_cache[ $product_id ] = $cached;
			return $cached;
		}

		$raw = get_post_meta( $product_id, self::META_KEY, true );
		if ( empty( $raw ) ) {
			$empty = self::empty_blob();
			// Cache the empty shape too so a no-variants product doesn't
			// re-decode + re-query on every gallery render.
			self::$request_cache[ $product_id ] = $empty;
			return $empty;
		}
		$blob = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $blob ) || ! isset( $blob['variants'] ) ) {
			$empty = self::empty_blob();
			self::$request_cache[ $product_id ] = $empty;
			return $empty;
		}

		set_transient( $transient_key, $blob, self::TRANSIENT_TTL );
		self::$request_cache[ $product_id ] = $blob;
		return $blob;
	}

	/**
	 * Return only the variants array.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return array<int, array>
	 */
	public static function get_variants( int $product_id ): array {
		return self::get_blob( $product_id )['variants'];
	}

	/**
	 * Look up a single variant by its ID (slug).
	 *
	 * @param int    $product_id WooCommerce product post ID.
	 * @param string $variant_id Variant slug.
	 * @return array|null Variant data or null if not found.
	 */
	public static function get_variant( int $product_id, string $variant_id ): ?array {
		foreach ( self::get_variants( $product_id ) as $v ) {
			if ( ( $v['id'] ?? '' ) === $variant_id ) {
				return $v;
			}
		}
		return null;
	}

	/**
	 * Return the slug of the default variant.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return string Variant slug, or empty string if unset.
	 */
	public static function get_default( int $product_id ): string {
		return self::get_blob( $product_id )['default'] ?? '';
	}

	/**
	 * Persist a full variants blob (overwrite).
	 *
	 * @param int   $product_id WooCommerce product post ID.
	 * @param array $blob       Full blob with schemaVersion, default, variants.
	 * @return bool
	 */
	public static function save_blob( int $product_id, array $blob ): bool {
		$blob['schemaVersion'] = self::SCHEMA_VERSION;
		$json = wp_json_encode( $blob );
		if ( false === $json ) {
			return false;
		}
		$saved = (bool) update_post_meta( $product_id, self::META_KEY, wp_slash( $json ) );
		// Bust both caches so callers later in the same request (and on the
		// next request) see the freshly-saved data. update_post_meta returns
		// false when the value is unchanged — bust anyway so any cache
		// poisoning between save calls clears.
		unset( self::$request_cache[ $product_id ] );
		delete_transient( self::TRANSIENT_PREFIX . $product_id );
		return $saved;
	}

	/**
	 * Count the number of variants on a product.
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @return int
	 */
	public static function count( int $product_id ): int {
		return count( self::get_variants( $product_id ) );
	}

	/**
	 * Default print areas for the 600x750 designer canvas.
	 *
	 * @return array<string,array<string,int>>
	 */
	public static function default_print_areas(): array {
		return array(
			'front'       => array( 'x' => 210, 'y' => 225, 'width' => 180, 'height' => 210 ),
			'back'        => array( 'x' => 210, 'y' => 195, 'width' => 180, 'height' => 240 ),
			'leftSleeve'  => array( 'x' => 306, 'y' => 248, 'width' => 60,  'height' => 75 ),
			'rightSleeve' => array( 'x' => 234, 'y' => 248, 'width' => 60,  'height' => 75 ),
		);
	}

	/**
	 * Read sanitized print areas for a product, falling back to defaults.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string,array{x:int,y:int,width:int,height:int,pct:array{left:float,top:float,width:float,height:float}}>
	 */
	public static function get_print_areas( int $product_id ): array {
		$defaults = self::default_print_areas();
		$stored   = get_post_meta( $product_id, self::PRINT_AREAS_META_KEY, true );
		$stored   = is_array( $stored ) ? $stored : array();
		$out      = array();

		foreach ( $defaults as $side => $area ) {
			$raw          = isset( $stored[ $side ] ) && is_array( $stored[ $side ] ) ? $stored[ $side ] : array();
			$out[ $side ] = self::sanitize_print_area( array_merge( $area, $raw ) );
		}

		return $out;
	}

	/**
	 * Sanitize one print area and derive percentage overlay coordinates.
	 *
	 * @param array $area Raw area.
	 * @return array{x:int,y:int,width:int,height:int,pct:array{left:float,top:float,width:float,height:float}}
	 */
	private static function sanitize_print_area( array $area ): array {
		$x      = max( 0, min( 599, absint( $area['x'] ?? 0 ) ) );
		$y      = max( 0, min( 749, absint( $area['y'] ?? 0 ) ) );
		$width  = max( 1, min( 600 - $x, absint( $area['width'] ?? 1 ) ) );
		$height = max( 1, min( 750 - $y, absint( $area['height'] ?? 1 ) ) );

		return array(
			'x'      => $x,
			'y'      => $y,
			'width'  => $width,
			'height' => $height,
			'pct'    => array(
				'left'   => round( ( $x / 600 ) * 100, 3 ),
				'top'    => round( ( $y / 750 ) * 100, 3 ),
				'width'  => round( ( $width / 600 ) * 100, 3 ),
				'height' => round( ( $height / 750 ) * 100, 3 ),
			),
		);
	}

	/**
	 * Return an empty blob with default structure.
	 *
	 * @return array
	 */
	private static function empty_blob(): array {
		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'default'       => '',
			'variants'      => array(),
		);
	}

	/* ------------------------------------------------------------------ */
	/*  Meta box registration                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the meta box on managed products only.
	 *
	 * @return void
	 */
	public function register_meta_box(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		global $post;
		if ( ! $post ) {
			return;
		}

		$managed = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( (int) $post->ID, $managed, true ) ) {
			return;
		}

		add_meta_box(
			'pm-variants-data',
			__( 'Apparelizer Color Variants', 'pm-product-variants' ),
			array( $this, 'render_meta_box' ),
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Register the print-area metabox on managed products.
	 *
	 * @return void
	 */
	public function register_print_areas_meta_box(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		global $post;
		if ( ! $post ) {
			return;
		}

		$managed = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( (int) $post->ID, $managed, true ) ) {
			return;
		}

		add_meta_box(
			'pm-print-areas',
			__( 'Apparelizer Print Areas', 'pm-product-variants' ),
			array( $this, 'render_print_areas_meta_box' ),
			'product',
			'normal',
			'default'
		);
	}

	/* ------------------------------------------------------------------ */
	/*  Customizable-product toggle (WC Product Data → General)            */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the customizer-toggle side metabox on the product edit screen.
	 *
	 * Lives in its own metabox in the right sidebar (not inside the WC Product
	 * Data tabs) so it reads as a top-level product attribute — "is this a
	 * customizable product?" — rather than getting clustered with SKU /
	 * Virtual / Downloadable. High-priority side metabox sits near the top of
	 * the sidebar, immediately visible to a non-technical admin.
	 *
	 * @return void
	 */
	public function register_customizer_toggle_metabox(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		add_meta_box(
			'pm-customizer-toggle',
			__( 'Apparelizer Product', 'pm-product-variants' ),
			array( $this, 'render_customizer_toggle' ),
			'product',
			'side',
			'high'
		);
	}

	/**
	 * Render the toggle metabox.
	 *
	 * Source of truth for the on/off state stays the `pm_managed_product_ids`
	 * option — we deliberately do NOT write a `_pm_customizable` post meta to
	 * avoid two sources that can drift. The option is what every read site-wide
	 * already consults (`\PM\Shared\Helpers::managed_product_ids()`), and the
	 * toggle just adds/removes the post ID on save.
	 *
	 * @param WP_Post $post Current product post.
	 * @return void
	 */
	public function render_customizer_toggle( WP_Post $post ): void {
		$managed = \PM\Shared\Helpers::managed_product_ids();
		$enabled = in_array( (int) $post->ID, $managed, true );

		wp_nonce_field( 'pm_customizer_toggle_save', 'pm_customizer_toggle_nonce' );
		?>
		<p class="pm-toggle__row">
			<label class="pm-toggle__label">
				<input type="checkbox"
					name="_pm_customizable"
					value="yes"
					<?php checked( $enabled ); ?>>
				<span class="pm-toggle__text"><?php esc_html_e( 'Enable customizer', 'pm-product-variants' ); ?></span>
			</label>
		</p>
		<p class="description pm-toggle__desc">
			<?php esc_html_e( 'Turns on color variants, the variant-aware gallery, and the design tool for this product.', 'pm-product-variants' ); ?>
		</p>
		<?php
		if ( $enabled ) :
			$variants_count = self::count( (int) $post->ID );
			if ( $variants_count > 0 ) :
				?>
				<p class="pm-toggle__active">
					<?php
					printf(
						/* translators: %d: number of color variants currently saved */
						esc_html( _n( 'Customizer is active with %d color variant.', 'Customizer is active with %d color variants.', $variants_count, 'pm-product-variants' ) ),
						(int) $variants_count
					);
					?>
				</p>
			<?php else : ?>
				<p class="pm-toggle__warning">
					<?php esc_html_e( 'Apparelizer is enabled but no color variants exist yet. Add at least one in the "Apparelizer Color Variants" panel below, or this product renders without swatches or a gallery.', 'pm-product-variants' ); ?>
				</p>
				<?php
			endif;
		endif;
		?>
		<?php
	}

	/**
	 * Persist the toggle by adding/removing the post ID from the option.
	 *
	 * Runs at save_post_product priority 5 so the managed-products list is
	 * already updated by the time the variants metabox save (priority 10) runs.
	 *
	 * Uses our own nonce (`pm_customizer_toggle_nonce`) rather than WC's
	 * `woocommerce_meta_nonce` because the side metabox is part of the WP post
	 * form, not WC's product-data form. Both nonces are submitted together on
	 * Publish/Update, so the distinction is only about scoping verification to
	 * the right field group.
	 *
	 * No-ops when:
	 *   - nonce is missing or fails;
	 *   - current user lacks `manage_woocommerce`;
	 *   - autosave or wrong post type.
	 *
	 * The `_pm_variants` post meta is NOT deleted when the toggle is turned
	 * off — if the user re-enables later, all their color rows return.
	 *
	 * @param int     $post_id Saved product ID.
	 * @param WP_Post $post    Saved product post.
	 * @return void
	 */
	public function save_customizer_toggle( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['pm_customizer_toggle_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['pm_customizer_toggle_nonce'] ) ), 'pm_customizer_toggle_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( 'product' !== $post->post_type ) {
			return;
		}

		$managed = \PM\Shared\Helpers::managed_product_ids();
		$checked = isset( $_POST['_pm_customizable'] )
			&& 'yes' === sanitize_key( wp_unslash( $_POST['_pm_customizable'] ) );
		$already = in_array( $post_id, $managed, true );

		if ( $checked && ! $already ) {
			$managed[] = $post_id;
			update_option(
				'pm_managed_product_ids',
				array_values( array_unique( array_map( 'absint', $managed ) ) )
			);
		} elseif ( ! $checked && $already ) {
			$managed = array_values( array_diff( $managed, array( $post_id ) ) );
			update_option( 'pm_managed_product_ids', $managed );
		}
	}

	/* ------------------------------------------------------------------ */
	/*  Meta box render                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the variant editor meta box.
	 *
	 * @param WP_Post $post Current product post.
	 * @return void
	 */
	public function render_meta_box( WP_Post $post ): void {
		$blob     = self::get_blob( $post->ID );
		$variants = $blob['variants'];
		$default  = $blob['default'];

		$view_labels = array(
			'front'       => __( 'Front', 'pm-product-variants' ),
			'back'        => __( 'Back', 'pm-product-variants' ),
			'leftSleeve'  => __( 'Left sleeve', 'pm-product-variants' ),
			'rightSleeve' => __( 'Right sleeve', 'pm-product-variants' ),
		);

		wp_nonce_field( 'pm_variants_save', 'pm_variants_nonce' );
		?>
		<div class="pm-mb" id="pm-mb">
			<p class="pm-mb__count">
				<?php
				printf(
					/* translators: %d: number of color variants */
					esc_html__( '%d color variants', 'pm-product-variants' ),
					count( $variants )
				);
				?>
			</p>

			<div class="pm-mb__table-wrap">
				<table class="pm-mb__table widefat">
					<thead>
						<tr>
							<th class="pm-mb__col--swatch"></th>
							<th class="pm-mb__col--label"><?php esc_html_e( 'Label', 'pm-product-variants' ); ?></th>
							<th class="pm-mb__col--hex"><?php esc_html_e( 'Hex', 'pm-product-variants' ); ?></th>
							<th class="pm-mb__col--images"><?php esc_html_e( 'Images (F / B / L / R)', 'pm-product-variants' ); ?></th>
							<th class="pm-mb__col--stock"><?php esc_html_e( 'In stock', 'pm-product-variants' ); ?></th>
							<th class="pm-mb__col--default"><?php esc_html_e( 'Default', 'pm-product-variants' ); ?></th>
							<th class="pm-mb__col--actions"></th>
						</tr>
					</thead>
					<tbody id="pm-mb-tbody">
						<?php foreach ( $variants as $i => $v ) : ?>
							<?php $this->render_variant_row( $i, $v, $default, $view_labels ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="pm-mb__footer">
				<button type="button" class="button pm-mb__add" id="pm-mb-add">
					<?php esc_html_e( '+ Add color variant', 'pm-product-variants' ); ?>
				</button>
			</div>

			<?php if ( class_exists( 'PM_Quote_Settings' ) ) : ?>
				<p class="pm-mb__wayfinder description">
					<?php
					printf(
						/* translators: %s: anchor opening tag for the Apparelizer Pricing settings page */
						esc_html__( 'Pricing tiers and per-side print-color charges are managed separately under %sWooCommerce → Apparelizer Pricing →%s. They apply to every managed product, not just this one.', 'pm-product-variants' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=pm-quote-calculator' ) ) . '">',
						'</a>'
					);
					?>
				</p>
			<?php endif; ?>

			<?php // Hidden template row for JS cloning. ?>
			<script type="text/html" id="tmpl-pm-variant-row">
				<?php $this->render_variant_row( '__INDEX__', self::empty_variant(), '', $view_labels ); ?>
			</script>
		</div>
		<?php
	}

	/**
	 * Render the per-product print area editor.
	 *
	 * These values feed the Designer canvas and CSS mask overlay. The fixed
	 * canvas coordinate system is 600 x 750, so non-technical admins can tune
	 * a product without touching code while existing saved design coordinates
	 * stay stable.
	 *
	 * @param WP_Post $post Current product post.
	 * @return void
	 */
	public function render_print_areas_meta_box( WP_Post $post ): void {
		$areas    = self::get_print_areas( (int) $post->ID );
		$defaults = self::default_print_areas();
		$labels   = array(
			'front'       => __( 'Front', 'pm-product-variants' ),
			'back'        => __( 'Back', 'pm-product-variants' ),
			'leftSleeve'  => __( 'Left sleeve', 'pm-product-variants' ),
			'rightSleeve' => __( 'Right sleeve', 'pm-product-variants' ),
		);

		wp_nonce_field( 'pm_print_areas_save', 'pm_print_areas_nonce' );
		?>
		<div class="pm-print-areas">
			<p class="pm-print-areas__intro">
				<?php esc_html_e( 'Set the printable box for each product view. Coordinates use the Apparelizer designer canvas: 600 px wide by 750 px tall. X/Y are the top-left corner.', 'pm-product-variants' ); ?>
			</p>
			<table class="widefat striped pm-print-areas__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'View', 'pm-product-variants' ); ?></th>
						<th scope="col"><?php esc_html_e( 'X', 'pm-product-variants' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Y', 'pm-product-variants' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Width', 'pm-product-variants' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Height', 'pm-product-variants' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Default', 'pm-product-variants' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( self::VIEWS as $side ) : ?>
						<?php
						$area    = $areas[ $side ];
						$default = $defaults[ $side ];
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $labels[ $side ] ); ?></th>
							<td>
								<input type="number" class="small-text" min="0" max="599" step="1" name="pm_print_areas[<?php echo esc_attr( $side ); ?>][x]" value="<?php echo esc_attr( (string) $area['x'] ); ?>">
							</td>
							<td>
								<input type="number" class="small-text" min="0" max="749" step="1" name="pm_print_areas[<?php echo esc_attr( $side ); ?>][y]" value="<?php echo esc_attr( (string) $area['y'] ); ?>">
							</td>
							<td>
								<input type="number" class="small-text" min="1" max="600" step="1" name="pm_print_areas[<?php echo esc_attr( $side ); ?>][width]" value="<?php echo esc_attr( (string) $area['width'] ); ?>">
							</td>
							<td>
								<input type="number" class="small-text" min="1" max="750" step="1" name="pm_print_areas[<?php echo esc_attr( $side ); ?>][height]" value="<?php echo esc_attr( (string) $area['height'] ); ?>">
							</td>
							<td class="pm-print-areas__default">
								<?php
								printf(
									/* translators: 1: x coordinate, 2: y coordinate, 3: width, 4: height */
									esc_html__( 'X %1$d, Y %2$d, W %3$d, H %4$d', 'pm-product-variants' ),
									(int) $default['x'],
									(int) $default['y'],
									(int) $default['width'],
									(int) $default['height']
								);
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description pm-print-areas__help">
				<?php esc_html_e( 'Use small changes first. These values control where customers can place artwork and where the visible print mask appears in the designer.', 'pm-product-variants' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render a single variant table row.
	 *
	 * @param int|string $i           Row index (or __INDEX__ for template).
	 * @param array      $v           Variant data.
	 * @param string     $default     Current default variant slug.
	 * @param array      $view_labels Translated view labels.
	 * @return void
	 */
	private function render_variant_row( $i, array $v, string $default, array $view_labels ): void {
		$id       = $v['id'] ?? '';
		$label    = $v['label'] ?? '';
		$hex      = $v['hex'] ?? '#cccccc';
		$in_stock = $v['in_stock'] ?? true;
		$images   = $v['images'] ?? array();
		?>
		<tr class="pm-mb__row" data-index="<?php echo esc_attr( (string) $i ); ?>">
			<td class="pm-mb__col--swatch">
				<span class="pm-mb__dot" style="background:<?php echo esc_attr( $hex ); ?>;"></span>
			</td>
			<td class="pm-mb__col--label">
				<input type="hidden"
					name="pm_variants[<?php echo esc_attr( (string) $i ); ?>][id]"
					value="<?php echo esc_attr( $id ); ?>"
					class="pm-mb__input-id"
					<?php echo '' !== $id ? 'data-locked="1"' : ''; ?>>
				<input type="text"
					name="pm_variants[<?php echo esc_attr( (string) $i ); ?>][label]"
					value="<?php echo esc_attr( $label ); ?>"
					class="pm-mb__input-label"
					placeholder="<?php esc_attr_e( 'Color name', 'pm-product-variants' ); ?>"
					required>
			</td>
			<td class="pm-mb__col--hex">
				<input type="text"
					name="pm_variants[<?php echo esc_attr( (string) $i ); ?>][hex]"
					value="<?php echo esc_attr( $hex ); ?>"
					class="pm-mb__input-hex"
					maxlength="7"
					pattern="#[0-9A-Fa-f]{6}"
					placeholder="#000000">
				<button type="button"
					class="pm-mb__eyedropper"
					title="<?php esc_attr_e( 'Pick a color from anywhere on this page (Chrome / Edge / Brave / Opera)', 'pm-product-variants' ); ?>"
					aria-label="<?php esc_attr_e( 'Eyedropper — pick color from page', 'pm-product-variants' ); ?>"
					hidden>
					<span class="dashicons dashicons-color-picker" aria-hidden="true"></span>
				</button>
			</td>
			<td class="pm-mb__col--images">
				<div class="pm-mb__views">
					<?php foreach ( self::VIEWS as $view ) : ?>
						<?php $url = $images[ $view ] ?? ''; ?>
						<div class="pm-mb__view-slot" data-view="<?php echo esc_attr( $view ); ?>">
							<input type="hidden"
								name="pm_variants[<?php echo esc_attr( (string) $i ); ?>][images][<?php echo esc_attr( $view ); ?>]"
								value="<?php echo esc_url( $url ); ?>"
								class="pm-mb__view-url">
							<button type="button"
								class="pm-mb__upload-btn"
								title="<?php echo esc_attr( $view_labels[ $view ] ); ?>">
								<?php if ( '' !== $url ) : ?>
									<img src="<?php echo esc_url( $url ); ?>" alt="" class="pm-mb__thumb">
								<?php else : ?>
									<span class="dashicons dashicons-format-image"></span>
								<?php endif; ?>
							</button>
							<button type="button"
								class="pm-mb__remove-img <?php echo '' === $url ? 'hidden' : ''; ?>"
								title="<?php esc_attr_e( 'Remove image', 'pm-product-variants' ); ?>">&times;</button>
							<span class="pm-mb__view-label"><?php echo esc_html( mb_substr( $view_labels[ $view ], 0, 1 ) ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</td>
			<td class="pm-mb__col--stock">
				<input type="checkbox"
					name="pm_variants[<?php echo esc_attr( (string) $i ); ?>][in_stock]"
					value="1"
					<?php checked( $in_stock ); ?>>
			</td>
			<td class="pm-mb__col--default">
				<input type="radio"
					name="pm_default"
					value="<?php echo esc_attr( $id ); ?>"
					<?php checked( $default, $id ); ?>>
			</td>
			<td class="pm-mb__col--actions">
				<button type="button" class="pm-mb__delete button-link" title="<?php esc_attr_e( 'Delete variant', 'pm-product-variants' ); ?>">
					<span class="dashicons dashicons-trash"></span>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Return an empty variant for the template row.
	 *
	 * @return array
	 */
	private static function empty_variant(): array {
		return array(
			'id'       => '',
			'label'    => '',
			'hex'      => '#cccccc',
			'images'   => array(
				'front'       => '',
				'back'        => '',
				'leftSleeve'  => '',
				'rightSleeve' => '',
			),
			'in_stock' => true,
		);
	}

	/* ------------------------------------------------------------------ */
	/*  Meta box save                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Persist variant data from the meta box form.
	 *
	 * @param int     $post_id Product post ID.
	 * @param WP_Post $post    Product post object.
	 * @return void
	 */
	public function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['pm_variants_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['pm_variants_nonce'] ) ), 'pm_variants_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		$managed = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $post_id, $managed, true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-field below.
		$raw_variants = isset( $_POST['pm_variants'] ) ? wp_unslash( $_POST['pm_variants'] ) : array();
		$raw_default  = isset( $_POST['pm_default'] ) ? sanitize_key( wp_unslash( $_POST['pm_default'] ) ) : '';

		$variants = array();
		$seen_ids = array();

		if ( is_array( $raw_variants ) ) {
			foreach ( $raw_variants as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}

				$label = sanitize_text_field( $entry['label'] ?? '' );
				if ( '' === $label ) {
					continue;
				}

				$id = sanitize_title( $entry['id'] ?? '' );
				if ( '' === $id ) {
					$id = sanitize_title( $label );
				}

				// Deduplicate IDs.
				$base = $id;
				$n    = 2;
				while ( in_array( $id, $seen_ids, true ) ) {
					$id = $base . '-' . $n;
					++$n;
				}
				$seen_ids[] = $id;

				$hex = sanitize_hex_color( $entry['hex'] ?? '' );
				if ( ! $hex ) {
					$hex = '#000000';
				}

				$images     = array();
				$raw_images = is_array( $entry['images'] ?? null ) ? $entry['images'] : array();
				foreach ( self::VIEWS as $view ) {
					$images[ $view ] = isset( $raw_images[ $view ] ) ? esc_url_raw( $raw_images[ $view ] ) : '';
				}

				$variants[] = array(
					'id'        => $id,
					'label'     => $label,
					'hex'       => $hex,
					'images'    => $images,
					'thumbnail' => $images['front'],
					'in_stock'  => ! empty( $entry['in_stock'] ),
				);
			}
		}

		$variant_ids = array_column( $variants, 'id' );
		if ( '' === $raw_default || ! in_array( $raw_default, $variant_ids, true ) ) {
			$raw_default = $variant_ids[0] ?? '';
		}

		self::save_blob(
			$post_id,
			array(
				'schemaVersion' => self::SCHEMA_VERSION,
				'default'       => $raw_default,
				'variants'      => $variants,
			)
		);
	}

	/**
	 * Persist per-product print area coordinates.
	 *
	 * Stores only raw canvas coordinates; derived percentage values are
	 * calculated at read time so the frontend receives both shapes without
	 * risking stale duplicate data.
	 *
	 * @param int     $post_id Product post ID.
	 * @param WP_Post $post    Product post object.
	 * @return void
	 */
	public function save_print_areas_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['pm_print_areas_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['pm_print_areas_nonce'] ) ), 'pm_print_areas_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( 'product' !== $post->post_type ) {
			return;
		}

		$managed = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( $post_id, $managed, true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each coordinate is sanitized below.
		$raw      = isset( $_POST['pm_print_areas'] ) ? wp_unslash( $_POST['pm_print_areas'] ) : array();
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::default_print_areas();
		$clean    = array();

		foreach ( self::VIEWS as $side ) {
			$entry     = isset( $raw[ $side ] ) && is_array( $raw[ $side ] ) ? $raw[ $side ] : array();
			$sanitized = self::sanitize_print_area( array_merge( $defaults[ $side ], $entry ) );
			$clean[ $side ] = array(
				'x'      => $sanitized['x'],
				'y'      => $sanitized['y'],
				'width'  => $sanitized['width'],
				'height' => $sanitized['height'],
			);
		}

		if ( $clean === $defaults ) {
			delete_post_meta( $post_id, self::PRINT_AREAS_META_KEY );
			return;
		}

		update_post_meta( $post_id, self::PRINT_AREAS_META_KEY, $clean );
	}

	/* ------------------------------------------------------------------ */
	/*  Admin asset enqueue                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Enqueue admin assets on the product edit screen.
	 *
	 * Split into two scopes:
	 *   - admin.css: loaded for EVERY product edit screen (managed or not),
	 *     because the "Apparelizer Product" toggle metabox is visible everywhere
	 *     and needs its `.pm-toggle__*` styles. The unused `.pm-mb__*` rules
	 *     are inert when the variants metabox isn't rendered.
	 *   - JS + wp-color-picker + media uploader: only loaded when the product
	 *     is in `pm_managed_product_ids`, since they exclusively support the
	 *     variants metabox (which doesn't render on non-managed products).
	 *
	 * Our .pm-mb overrides of wp-color-picker styling win on specificity
	 * regardless of stylesheet load order — no dependency chain needed.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_meta_box_assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		global $post;
		if ( ! $post ) {
			return;
		}

		$css_path = PM_VARIANTS_DIR . 'assets/css/admin.css';
		wp_enqueue_style(
			'pm-variants-admin',
			PM_VARIANTS_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : PM_VARIANTS_VERSION
		);

		$managed = \PM\Shared\Helpers::managed_product_ids();
		if ( ! in_array( (int) $post->ID, $managed, true ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );

		$js_path = PM_VARIANTS_DIR . 'assets/js/admin-variants.js';
		wp_enqueue_script(
			'pm-variants-admin-js',
			PM_VARIANTS_URL . 'assets/js/admin-variants.js',
			array( 'jquery', 'wp-color-picker' ),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : PM_VARIANTS_VERSION,
			true
		);

		wp_localize_script(
			'pm-variants-admin-js',
			'PMVariantsAdmin',
			array(
				'mediaTitle'  => __( 'Select or upload a variant image', 'pm-product-variants' ),
				'mediaButton' => __( 'Use this image', 'pm-product-variants' ),
			)
		);
	}
}
