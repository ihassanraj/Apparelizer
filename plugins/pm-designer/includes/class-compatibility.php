<?php
/**
 * PM_Designer_Compatibility — launch-readiness checks for Apparelizer.
 *
 * The current MVP renders its polished cart and checkout through WooCommerce's
 * classic cart/checkout flow. Raw shortcodes and WooCommerce's Classic Cart /
 * Classic Checkout blocks are supported; modern Cart / Checkout Blocks route
 * through the Store API and block templates, which bypass theme overrides and
 * some display hooks used for per-color previews and special instructions.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin compatibility checks for the designer/cart flow.
 */
final class PM_Designer_Compatibility {

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
	}

	/**
	 * Get both WooCommerce page reports.
	 *
	 * @return array{cart:array,checkout:array}
	 */
	public static function reports(): array {
		return array(
			'cart'     => self::page_report( 'cart' ),
			'checkout' => self::page_report( 'checkout' ),
		);
	}

	/**
	 * Check whether all required classic cart/checkout pages are configured.
	 *
	 * @return bool
	 */
	public static function is_ready(): bool {
		foreach ( self::reports() as $report ) {
			if ( empty( $report['ok'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Render a dashboard-wide admin warning when unsupported blocks are detected.
	 *
	 * @return void
	 */
	public static function render_admin_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || self::is_ready() ) {
			return;
		}

		$reports = self::reports();
		?>
		<div class="notice notice-error is-dismissible apparelizer-compat-notice">
			<p><strong><?php esc_html_e( 'Apparelizer setup needs attention.', 'pm-designer' ); ?></strong></p>
			<p>
				<?php esc_html_e( 'This version of Apparelizer requires WooCommerce classic Cart and Checkout rendering. Use either the raw WooCommerce shortcodes or the WooCommerce Classic Cart / Classic Checkout blocks. Do not use the modern Cart Block or Checkout Block, because those bypass the current templates and can hide Apparelizer previews, colors, special instructions, and cart polish.', 'pm-designer' ); ?>
			</p>
			<ul style="list-style:disc;margin-left:1.5em;">
				<?php foreach ( $reports as $type => $report ) : ?>
					<?php if ( ! empty( $report['ok'] ) ) { continue; } ?>
					<li>
						<?php echo esc_html( self::page_label( $type ) ); ?>:
						<?php echo esc_html( self::status_message( $type, $report ) ); ?>
						<?php if ( ! empty( $report['edit_url'] ) ) : ?>
							<a href="<?php echo esc_url( $report['edit_url'] ); ?>"><?php esc_html_e( 'Edit page', 'pm-designer' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Build a status report for one WooCommerce system page.
	 *
	 * @param string $type Either 'cart' or 'checkout'.
	 * @return array<string,mixed>
	 */
	public static function page_report( string $type ): array {
		$page_id   = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $type ) : 0;
		$shortcode = 'woocommerce_' . $type;
		$block     = 'woocommerce/' . $type;
		$page      = $page_id > 0 ? get_post( $page_id ) : null;
		$content   = $page instanceof WP_Post ? (string) $page->post_content : '';

		$has_shortcode     = '' !== $content && has_shortcode( $content, $shortcode );
		$has_classic_block = self::has_classic_block( $content, $type );
		$has_block         = self::has_modern_block( $content, $block );
		$ok                = $page instanceof WP_Post && ( $has_shortcode || $has_classic_block ) && ! $has_block;
		$detected          = __( 'Missing', 'pm-designer' );
		if ( $has_shortcode ) {
			$detected = __( 'Shortcode', 'pm-designer' );
		} elseif ( $has_classic_block ) {
			$detected = self::classic_block_label( $type );
		}

		return array(
			'type'              => $type,
			'page_id'           => $page_id,
			'page_title'        => $page instanceof WP_Post ? get_the_title( $page ) : '',
			'edit_url'          => $page instanceof WP_Post ? get_edit_post_link( $page->ID, '' ) : '',
			'detected'          => $detected,
			'shortcode'         => '[' . $shortcode . ']',
			'classic_block'     => self::classic_block_label( $type ),
			'required_content'  => '[' . $shortcode . '] or ' . self::classic_block_label( $type ),
			'block'             => $block,
			'has_shortcode'     => $has_shortcode,
			'has_classic_block' => $has_classic_block,
			'has_block'         => $has_block,
			'ok'                => $ok,
		);
	}

	/**
	 * Human label for a WooCommerce page type.
	 *
	 * @param string $type Page type.
	 * @return string
	 */
	public static function page_label( string $type ): string {
		return 'checkout' === $type
			? __( 'Checkout page', 'pm-designer' )
			: __( 'Cart page', 'pm-designer' );
	}

	/**
	 * Explain a report in admin-facing language.
	 *
	 * @param string $type   Page type.
	 * @param array  $report Report from page_report().
	 * @return string
	 */
	public static function status_message( string $type, array $report ): string {
		$shortcode = '[' . 'woocommerce_' . $type . ']';
		if ( empty( $report['page_id'] ) ) {
			return sprintf(
				/* translators: 1: required shortcode, 2: classic block label. */
				__( 'WooCommerce page is not assigned. Assign a page containing %1$s or the %2$s.', 'pm-designer' ),
				$shortcode,
				self::classic_block_label( $type )
			);
		}
		if ( ! empty( $report['has_block'] ) ) {
			return sprintf(
				/* translators: 1: required shortcode, 2: classic block label. */
				__( 'Modern WooCommerce Block detected. Replace it with %1$s or the %2$s.', 'pm-designer' ),
				$shortcode,
				self::classic_block_label( $type )
			);
		}
		if ( empty( $report['has_shortcode'] ) && empty( $report['has_classic_block'] ) ) {
			return sprintf(
				/* translators: 1: required shortcode, 2: classic block label. */
				__( 'Classic cart/checkout content missing. Use %1$s or the %2$s.', 'pm-designer' ),
				$shortcode,
				self::classic_block_label( $type )
			);
		}
		return __( 'Ready.', 'pm-designer' );
	}

	/**
	 * Label for the accepted WooCommerce classic block.
	 *
	 * @param string $type Either 'cart' or 'checkout'.
	 * @return string
	 */
	private static function classic_block_label( string $type ): string {
		return 'checkout' === $type
			? __( 'Classic Checkout block', 'pm-designer' )
			: __( 'Classic Cart block', 'pm-designer' );
	}

	/**
	 * Detect WooCommerce's classic cart/checkout block variants.
	 *
	 * WooCommerce has used explicit classic block names and a generic
	 * classic-shortcode block with shortcode attributes, so we accept both.
	 *
	 * @param string $content Post content.
	 * @param string $type    Either 'cart' or 'checkout'.
	 * @return bool
	 */
	private static function has_classic_block( string $content, string $type, array $visited_refs = array() ): bool {
		if ( '' === $content ) {
			return false;
		}

		$names = 'checkout' === $type
			? array( 'woocommerce/classic-checkout', 'woocommerce/checkout-shortcode', 'woocommerce/classic-checkout-shortcode' )
			: array( 'woocommerce/classic-cart', 'woocommerce/cart-shortcode', 'woocommerce/classic-cart-shortcode' );

		foreach ( $names as $name ) {
			if ( self::has_block_marker( $content, $name ) ) {
				return true;
			}
		}

		if ( self::has_classic_shortcode_block( $content, $type ) ) {
			return true;
		}

		if ( function_exists( 'parse_blocks' ) ) {
			foreach ( self::flatten_blocks( parse_blocks( $content ) ) as $block ) {
				if ( self::block_matches_classic_page_type( $block, $type ) ) {
					return true;
				}
				if ( self::block_reusable_content_matches( $block, $visited_refs, function ( string $reusable_content, array $next_visited ) use ( $type ): bool {
					return self::has_classic_block( $reusable_content, $type, $next_visited );
				} ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Detect the generic WooCommerce classic-shortcode block for this page type.
	 *
	 * @param string $content Post content.
	 * @param string $type    Either 'cart' or 'checkout'.
	 * @return bool
	 */
	private static function has_classic_shortcode_block( string $content, string $type ): bool {
		if (
			! self::has_block_marker( $content, 'woocommerce/classic-shortcode' )
			&& ! self::has_block_marker( $content, 'core/shortcode' )
		) {
			return false;
		}

		if ( function_exists( 'parse_blocks' ) ) {
			foreach ( self::flatten_blocks( parse_blocks( $content ) ) as $block ) {
				$block_name = (string) ( $block['blockName'] ?? '' );
				if ( ! in_array( $block_name, array( 'woocommerce/classic-shortcode', 'core/shortcode' ), true ) ) {
					continue;
				}
				if ( self::block_has_shortcode_for_type( $block, $type ) ) {
					return true;
				}
			}
		}

		return (bool) preg_match(
			'/<!--\s+wp:woocommerce\/classic-shortcode\b[^>]*"shortcode"\s*:\s*"(?:woocommerce_)?' . preg_quote( $type, '/' ) . '"/i',
			$content
		);
	}

	/**
	 * Whether a parsed block is a WooCommerce classic block for this page type.
	 *
	 * @param array<string,mixed> $block Parsed block.
	 * @param string              $type  Either 'cart' or 'checkout'.
	 * @return bool
	 */
	private static function block_matches_classic_page_type( array $block, string $type ): bool {
		$block_name = strtolower( (string) ( $block['blockName'] ?? '' ) );
		if ( '' === $block_name ) {
			return false;
		}

		$is_woocommerce = 0 === strpos( $block_name, 'woocommerce/' );
		$is_classic     = false !== strpos( $block_name, 'classic' ) || false !== strpos( $block_name, 'shortcode' );
		$mentions_type  = false !== strpos( $block_name, $type );
		if ( $is_woocommerce && $is_classic && $mentions_type ) {
			return true;
		}

		return $is_woocommerce && $is_classic && self::block_has_shortcode_for_type( $block, $type );
	}

	/**
	 * Whether a parsed block carries the cart/checkout shortcode in attrs or HTML.
	 *
	 * @param array<string,mixed> $block Parsed block.
	 * @param string              $type  Either 'cart' or 'checkout'.
	 * @return bool
	 */
	private static function block_has_shortcode_for_type( array $block, string $type ): bool {
		$needles = array( $type, 'woocommerce_' . $type, '[' . 'woocommerce_' . $type . ']' );
		$attrs   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		foreach ( $attrs as $value ) {
			if ( is_scalar( $value ) && self::value_matches_page_type( (string) $value, $needles ) ) {
				return true;
			}
		}

		foreach ( array( 'innerHTML', 'innerContent' ) as $key ) {
			if ( empty( $block[ $key ] ) ) {
				continue;
			}
			$values = is_array( $block[ $key ] ) ? $block[ $key ] : array( $block[ $key ] );
			foreach ( $values as $value ) {
				if ( is_scalar( $value ) && self::value_matches_page_type( (string) $value, $needles ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Compare a free-form block value against accepted page-type markers.
	 *
	 * @param string            $value   Raw value.
	 * @param array<int,string> $needles Accepted markers.
	 * @return bool
	 */
	private static function value_matches_page_type( string $value, array $needles ): bool {
		$normalized = strtolower( trim( $value ) );
		$normalized = trim( $normalized, "[] \t\n\r\0\x0B" );
		foreach ( $needles as $needle ) {
			$needle = strtolower( trim( $needle, "[] \t\n\r\0\x0B" ) );
			if (
				$normalized === $needle
				|| false !== strpos( $normalized, '[' . $needle . ']' )
				|| false !== strpos( $normalized, 'woocommerce_' . $needle )
				|| false !== strpos( $normalized, 'classic-' . $needle )
				|| false !== strpos( $normalized, $needle . '-shortcode' )
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Flatten parsed Gutenberg blocks so nested blocks are checked too.
	 *
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @return array<int,array<string,mixed>>
	 */
	private static function flatten_blocks( array $blocks ): array {
		$flat = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$flat[] = $block;
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$flat = array_merge( $flat, self::flatten_blocks( $block['innerBlocks'] ) );
			}
		}
		return $flat;
	}

	/**
	 * Detect a block marker without requiring block editor APIs to be loaded.
	 *
	 * @param string $content Post content.
	 * @param string $block   Block name, for example 'woocommerce/cart'.
	 * @return bool
	 */
	private static function has_block_marker( string $content, string $block ): bool {
		if ( '' === $content ) {
			return false;
		}
		if ( function_exists( 'has_block' ) && has_block( $block, $content ) ) {
			return true;
		}
		return false !== stripos( $content, '<!-- wp:' . $block );
	}

	/**
	 * Detect unsupported modern Cart/Checkout blocks, including reusable blocks.
	 *
	 * @param string     $content      Post content.
	 * @param string     $block        Modern block name.
	 * @param array<int> $visited_refs Reusable block IDs already checked.
	 * @return bool
	 */
	private static function has_modern_block( string $content, string $block, array $visited_refs = array() ): bool {
		if ( self::has_block_marker( $content, $block ) ) {
			return true;
		}

		if ( ! function_exists( 'parse_blocks' ) ) {
			return false;
		}

		foreach ( self::flatten_blocks( parse_blocks( $content ) ) as $parsed_block ) {
			if ( self::block_reusable_content_matches( $parsed_block, $visited_refs, function ( string $reusable_content, array $next_visited ) use ( $block ): bool {
				return self::has_modern_block( $reusable_content, $block, $next_visited );
			} ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve a Gutenberg reusable/synced block and test its saved content.
	 *
	 * @param array<string,mixed> $block        Parsed block.
	 * @param array<int>         $visited_refs Reusable block IDs already checked.
	 * @param callable           $callback     Receives content and visited refs.
	 * @return bool
	 */
	private static function block_reusable_content_matches( array $block, array $visited_refs, callable $callback ): bool {
		$block_name = (string) ( $block['blockName'] ?? '' );
		if ( 'core/block' !== $block_name ) {
			return false;
		}

		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$ref   = isset( $attrs['ref'] ) ? absint( $attrs['ref'] ) : 0;
		if ( $ref <= 0 || in_array( $ref, $visited_refs, true ) ) {
			return false;
		}

		$reusable = get_post( $ref );
		if ( ! $reusable instanceof WP_Post || '' === (string) $reusable->post_content ) {
			return false;
		}

		$visited_refs[] = $ref;
		return (bool) call_user_func( $callback, (string) $reusable->post_content, $visited_refs );
	}
}
