<?php
/**
 * PM\Shared\Helpers — cross-cutting helpers exposed by Plugin A (the dependency root).
 *
 * Other plugins check class_exists('PM\Shared\Helpers') on activation and self-deactivate
 * if missing. Lives inside this plugin instead of a fourth "shared" plugin to avoid
 * plugin-load-order complexity and honor the three-plugin constraint.
 *
 * @package PM_Product_Variants
 */

namespace PM\Shared;

defined( 'ABSPATH' ) || exit;

/**
 * Static helper bag. Do not instantiate.
 */
final class Helpers {

	/**
	 * Get the list of WooCommerce product IDs managed by Apparelizer.
	 *
	 * Stored as an array of int from day one so adding a second/third product later
	 * is a data change, not a code change. Returns an empty array when nothing is
	 * configured — callers must handle that.
	 *
	 * @return int[]
	 */
	public static function managed_product_ids(): array {
		$ids = get_option( 'pm_managed_product_ids', array() );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_filter( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Resolve the managed product ID for the current request.
	 *
	 * Works at `wp_enqueue_scripts` time (before the loop fires `the_post()`).
	 * Handles two surfaces:
	 *
	 *   - `/product/[slug]/` — `get_queried_object_id()` is the product.
	 *   - `/` (front page) with exactly one managed product — `front-page.php`
	 *     forces that product into the loop *inside the template*, so the
	 *     query state at enqueue-time still points at whatever Reading→Front
	 *     is set to (page ID or 0). We resolve from the option directly.
	 *
	 * Returns 0 when no managed product applies (non-managed page, multiple
	 * managed products on the front page, etc.). Callers must handle 0.
	 *
	 * @return int
	 */
	public static function current_managed_product_id(): int {
		if ( ! function_exists( 'is_product' ) ) {
			return 0;
		}
		$ids = self::managed_product_ids();
		if ( empty( $ids ) ) {
			return 0;
		}
		if ( function_exists( 'is_front_page' ) && is_front_page() && 1 === count( $ids ) ) {
			return (int) $ids[0];
		}
		if ( is_product() ) {
			$queried_id = (int) get_queried_object_id();
			if ( $queried_id > 0 && in_array( $queried_id, $ids, true ) ) {
				return $queried_id;
			}
		}
		return 0;
	}

	/**
	 * Derive a small thumbnail URL from a full-size variant image URL.
	 *
	 * Currently aware of one CDN pattern: the inksoft demo URLs (`/.../500.png`)
	 * also expose a `/150.png` variant at ~11.5 KB (vs ~106 KB for the 500). For
	 * any other URL — media library uploads, future S3, anything not matching
	 * the inksoft pattern — we return the URL unchanged so callers can swap in
	 * `srcset` later without rewriting templates.
	 *
	 * @param string $url Original image URL.
	 * @return string
	 */
	public static function thumbnail_url( string $url ): string {
		if ( '' === $url ) {
			return '';
		}
		if ( false !== strpos( $url, 'stores.inksoft.com' ) && preg_match( '#/500\.png(\?.*)?$#', $url ) ) {
			return preg_replace( '#/500\.png(\?.*)?$#', '/150.png$1', $url );
		}
		return $url;
	}

	/**
	 * Get a design token value at runtime, e.g. for inline SVG fills.
	 *
	 * CSS already references custom properties directly; this is a fallback for
	 * contexts that need a raw value (server-rendered SVG, email).
	 *
	 * @param string $token Token name without the --pm- prefix (e.g. 'color-accent').
	 * @return string|null
	 */
	public static function token( string $token ): ?string {
		$map = array(
			'color-ink'           => '#0a0a0a',
			'color-surface'       => '#ffffff',
			'color-accent'        => '#1e63d0',
			'color-announce'      => '#1d3fbf',
			'color-announce-text' => '#ffffff',
			'color-muted'         => '#5a5a5a',
			'color-border'        => '#e6e6e6',
		);
		return $map[ $token ] ?? null;
	}

	/**
	 * Debug logger gated on WP_DEBUG. No-op in production.
	 *
	 * @param string $channel Short tag for grep ('variants', 'quote', 'designer').
	 * @param mixed  $payload Anything printable.
	 * @return void
	 */
	public static function log( string $channel, $payload ): void {
		if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( '[pm:' . $channel . '] ' . ( is_scalar( $payload ) ? $payload : wp_json_encode( $payload ) ) );
	}
}
