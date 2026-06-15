<?php
/**
 * PM_Variants_Image_Sync — admin action that pulls remote variant images into
 * the Media Library and rewrites `_pm_variants` to point at local URLs.
 *
 * Fixes three problems at once (per §17 2026-05-26 conversation):
 *
 *   1. **CORS / canvas taint.** Local images can be drawn into a canvas, which
 *      unblocks the Day 9 print export and the Day 4 cart composite preview.
 *   2. **Block-cart visibility.** Setting the default variant as the WC
 *      featured image (`set_post_thumbnail`) gives the WC Cart Block
 *      something to render natively, so cart/checkout stop showing
 *      `placeholder.png`.
 *   3. **Speed + reliability.** Local URLs cut the perf cost we diagnosed
 *      earlier (head-of-line blocking on inksoft) and remove the runtime
 *      dependency on a third-party CDN.
 *
 * Idempotent: re-running skips URLs whose host is already same-origin. The
 * `_pm_variants` blob is saved after each variant completes so a long-running
 * sync that hits the PHP `max_execution_time` ceiling doesn't lose progress
 * — re-clicking "Sync" picks up exactly where it left off.
 *
 * @package PM_Product_Variants
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bulk-fetch remote variant images into the Media Library.
 *
 * Only callable via the admin-post action below; no public API.
 */
final class PM_Variants_Image_Sync {

	/**
	 * `admin-post.php?action=…` slug. Mirrored by the form hidden input.
	 */
	public const ACTION = 'pm_sync_variant_images';

	/**
	 * Canonical sides — kept in step with PM_Variants_Data::VIEWS.
	 */
	private const SIDES = array( 'front', 'back', 'leftSleeve', 'rightSleeve' );

	/**
	 * Per-request HTTP timeout for each image fetch (seconds).
	 */
	private const FETCH_TIMEOUT = 25;

	/**
	 * Singleton instance.
	 *
	 * @var PM_Variants_Image_Sync|null
	 */
	private static ?PM_Variants_Image_Sync $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Variants_Image_Sync
	 */
	public static function instance(): PM_Variants_Image_Sync {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire the admin-post handler.
	 */
	private function __construct() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_action' ) );
	}

	/* ------------------------------------------------------------------ */
	/*  admin-post handler                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Handle the sync form submission.
	 *
	 * Verifies nonce + capability, walks every managed product's variants,
	 * sideloads each remote image into the Media Library, and redirects back
	 * to the settings page with a stats notice.
	 *
	 * @return void
	 */
	public function handle_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'pm-product-variants' ) );
		}
		check_admin_referer( self::ACTION );

		// Sideloading + metadata generation isn't autoloaded outside admin pages
		// that explicitly call media uploaders. We're in admin-post, so require.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// 55 colors × 4 sides at ~500 ms each is ~2 min on the upper bound.
		// Most managed-hosts cap PHP CLI at 60-120s; bumping here is a hint,
		// not a guarantee. Either way the per-variant `save_blob()` below
		// makes partial sync safe to resume from.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- harmless on safe-mode hosts.
		}

		$mode_only_front = isset( $_POST['only_front'] ) && '1' === sanitize_key( wp_unslash( $_POST['only_front'] ) );
		$sides           = $mode_only_front ? array( 'front' ) : self::SIDES;

		$managed_ids = \PM\Shared\Helpers::managed_product_ids();
		$stats       = array(
			'synced'   => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'featured' => 0,
		);

		foreach ( $managed_ids as $product_id ) {
			$this->sync_product( (int) $product_id, $sides, $stats );
		}

		$message = sprintf(
			/* translators: 1: synced, 2: skipped, 3: failed, 4: products with featured image set */
			__( 'Image sync complete — %1$d downloaded, %2$d already local, %3$d failed. Featured image set on %4$d product(s).', 'pm-product-variants' ),
			$stats['synced'],
			$stats['skipped'],
			$stats['failed'],
			$stats['featured']
		);

		$redirect = add_query_arg(
			array(
				'page'      => 'pm-variants',
				'pm_notice' => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/*  Per-product sync                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Sideload every external image on this product's variants.
	 *
	 * Re-saves the `_pm_variants` blob after each variant so a timeout midway
	 * through doesn't lose what was already fetched. Sets the default color's
	 * front-view attachment as the WC featured image once available.
	 *
	 * @param int                   $product_id Managed product ID.
	 * @param string[]              $sides      Sides to fetch (subset of self::SIDES).
	 * @param array<string,int>     $stats      Running counters (passed by ref).
	 * @return void
	 */
	private function sync_product( int $product_id, array $sides, array &$stats ): void {
		$blob = PM_Variants_Data::get_blob( $product_id );
		if ( empty( $blob['variants'] ) ) {
			return;
		}

		$default_slug         = (string) ( $blob['default'] ?? '' );
		$featured_attach_id   = (int) get_post_thumbnail_id( $product_id ); // already set?
		$updated_default_done = $featured_attach_id > 0;

		foreach ( $blob['variants'] as $i => $variant ) {
			$variant_modified = false;

			foreach ( $sides as $side ) {
				$url = (string) ( $variant['images'][ $side ] ?? '' );
				if ( '' === $url || ! $this->is_external_url( $url ) ) {
					++$stats['skipped'];
					continue;
				}

				$attach_id = $this->sideload_to_attachment(
					$url,
					(string) ( $variant['id'] ?? '' ),
					$side,
					(string) ( $variant['label'] ?? '' ),
					$product_id
				);
				if ( $attach_id <= 0 ) {
					++$stats['failed'];
					continue;
				}

				$new_url = (string) wp_get_attachment_url( $attach_id );
				if ( '' === $new_url ) {
					++$stats['failed'];
					continue;
				}

				$blob['variants'][ $i ]['images'][ $side ]                  = $new_url;
				$blob['variants'][ $i ]['images'][ $side . '_attachment' ] = $attach_id;

				if ( 'front' === $side ) {
					$blob['variants'][ $i ]['thumbnail'] = $new_url;
					if ( ! $updated_default_done && ( $variant['id'] ?? '' ) === $default_slug ) {
						set_post_thumbnail( $product_id, $attach_id );
						$updated_default_done = true;
						++$stats['featured'];
					}
				}

				$variant_modified = true;
				++$stats['synced'];
			}

			// Save after each variant — resumable on timeout.
			if ( $variant_modified ) {
				PM_Variants_Data::save_blob( $product_id, $blob );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/*  HTTP + attachment helpers                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Is this URL on a different host than the WP install?
	 *
	 * @param string $url Candidate URL.
	 * @return bool True if hostname differs from `home_url()`'s host.
	 */
	private function is_external_url( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || ! is_string( $home ) ) {
			return false;
		}
		return strtolower( $host ) !== strtolower( $home );
	}

	/**
	 * Fetch a remote image and turn it into a Media Library attachment.
	 *
	 * Mirrors {@see PM_Designer_Cart::save_preview_attachment()} for the
	 * design-preview case, but pulls binary bytes from a URL instead of a
	 * data URI. Returns 0 on any failure so the caller can keep counters
	 * accurate and skip without aborting.
	 *
	 * @param string $url          Source URL.
	 * @param string $variant_id   Variant slug (used in filename).
	 * @param string $side         Side key (used in filename).
	 * @param string $variant_label Friendly label (used in attachment title).
	 * @param int    $product_id   Owning product ID (set as attachment parent).
	 * @return int Attachment ID, or 0 on failure.
	 */
	private function sideload_to_attachment( string $url, string $variant_id, string $side, string $variant_label, int $product_id ): int {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => self::FETCH_TIMEOUT,
				'user-agent' => 'Apparelizer Variants Sync',
			)
		);
		if ( is_wp_error( $response ) ) {
			return 0;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return 0;
		}

		// Cap at 4 MB — guard against accidentally pulling huge originals.
		// Per-color shirt photos from inksoft sit around ~100 KB.
		if ( strlen( $body ) > ( 4 * 1024 * 1024 ) ) {
			return 0;
		}

		// Sniff filename from the URL path; fall back to a deterministic one.
		// Use slug + side so re-running with `force_refresh` (future) can
		// recognise + replace prior syncs by filename.
		$ext      = self::guess_extension( $url, $response );
		$slug     = sanitize_title( $variant_id );
		$side_key = sanitize_key( $side );
		$filename = sprintf( 'pm-shirt-%s-%s.%s', $slug, $side_key, $ext );

		$upload = wp_upload_bits( $filename, null, $body );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$filetype = wp_check_filetype( $upload['file'] );
		$attach   = array(
			'post_mime_type' => $filetype['type'] ?: 'image/png',
			'post_title'     => sprintf(
				/* translators: 1: color label, 2: side key */
				__( 'PM Shirt — %1$s (%2$s)', 'pm-product-variants' ),
				'' !== $variant_label ? $variant_label : $variant_id,
				$side
			),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attach, $upload['file'], $product_id );
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			if ( file_exists( $upload['file'] ) ) {
				wp_delete_file( $upload['file'] );
			}
			return 0;
		}

		$meta = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		if ( ! is_wp_error( $meta ) ) {
			wp_update_attachment_metadata( $attach_id, $meta );
		}

		return (int) $attach_id;
	}

	/**
	 * Best-effort extension picker — URL suffix first, content-type second,
	 * default `png` so we always have something safe to write.
	 *
	 * @param string $url      Source URL.
	 * @param array  $response HTTP response from wp_remote_get.
	 * @return string Extension without the leading dot.
	 */
	private static function guess_extension( string $url, $response ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' !== $path ) {
			$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp', 'gif' ), true ) ) {
				return 'jpeg' === $ext ? 'jpg' : $ext;
			}
		}
		$ctype = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$map   = array(
			'image/png'  => 'png',
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/webp' => 'webp',
			'image/gif'  => 'gif',
		);
		foreach ( $map as $needle => $ext ) {
			if ( false !== strpos( $ctype, $needle ) ) {
				return $ext;
			}
		}
		return 'png';
	}
}
