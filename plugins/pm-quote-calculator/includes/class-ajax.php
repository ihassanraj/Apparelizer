<?php
/**
 * PM_Quote_Ajax — pm_quote_calculate endpoint.
 *
 * Nonce-protected bridge between the calculator card JS and PM_Quote_Engine.
 * Sanitizes the incoming qty + sides arrays, validates MOQ, calls the engine,
 * returns a JSON response shaped for the JS to render directly.
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX endpoint owner.
 */
final class PM_Quote_Ajax {

	/**
	 * Public nonce action name. Mirrored in PM_Quote_Form::enqueue_assets()
	 * when localizing the JS dictionary.
	 */
	public const NONCE_ACTION = 'pm_quote_calculate';

	/**
	 * AJAX action name (used as `wp_ajax_<this>` + `wp_ajax_nopriv_<this>`).
	 */
	public const ACTION = 'pm_quote_calculate';

	/**
	 * Singleton instance.
	 *
	 * @var PM_Quote_Ajax|null
	 */
	private static ?PM_Quote_Ajax $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Quote_Ajax
	 */
	public static function instance(): PM_Quote_Ajax {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register both authenticated and guest endpoints.
	 */
	private function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Handle a calculate request.
	 *
	 * Expected POST shape:
	 *   _wpnonce  : string
	 *   pm_qty    : array<string,int>     // size_slug => qty
	 *   pm_sides  : array<string,string>  // side_slug => "0"|"1"-"6"|"full"
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, '_wpnonce', false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'bad-nonce',
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'pm-quote-calculator' ),
				),
				403
			);
		}

		require_once PM_QUOTE_DIR . 'includes/class-rules.php';
		require_once PM_QUOTE_DIR . 'includes/class-engine.php';

		$rules = PM_Quote_Rules::get_rules();

		$qty_in   = isset( $_POST['pm_qty'] ) && is_array( $_POST['pm_qty'] ) ? wp_unslash( $_POST['pm_qty'] ) : array();
		$sides_in = isset( $_POST['pm_sides'] ) && is_array( $_POST['pm_sides'] ) ? wp_unslash( $_POST['pm_sides'] ) : array();

		$qty_by_size = self::sanitize_qty( $qty_in );
		$sides       = self::sanitize_sides( $sides_in, $rules );

		$total_qty = array_sum( $qty_by_size );

		$min_order_qty = (int) ( $rules['min_order_qty'] ?? 1 );
		if ( $total_qty < $min_order_qty ) {
			wp_send_json_error(
				array(
					'code'        => 'below-moq',
					'minOrderQty' => $min_order_qty,
					'totalQty'    => $total_qty,
					'message'     => sprintf(
						/* translators: 1: minimum order qty, 2: customer's current total */
						__( 'Minimum order is %1$d shirts. You have %2$d.', 'pm-quote-calculator' ),
						$min_order_qty,
						$total_qty
					),
				),
				400
			);
		}

		$result = PM_Quote_Engine::unit_price( $total_qty, $sides, $rules );

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'code'    => 'no-tier',
					'message' => __( 'No pricing tier matches that quantity. Try a different total.', 'pm-quote-calculator' ),
				),
				400
			);
		}

		$next_tiers_formatted = array_map(
			static function ( array $tier ): array {
				return array(
					'min_qty'        => (int) $tier['min_qty'],
					'unit_price'     => (float) $tier['unit_price'],
					'unitPriceLabel' => self::format_money( (float) $tier['unit_price'] ),
				);
			},
			$result['next_tiers']
		);

		$payload = array(
			'totalQty'    => (int) $result['total_qty'],
			'unitPrice'   => (float) $result['unit_price'],
			'baseUnit'    => (float) $result['base_unit_price'],
			'sideCharges' => (float) $result['side_charges'],
			'orderTotal'  => (float) $result['order_total'],
			'tier'        => $result['tier'],
			'nextTiers'   => $next_tiers_formatted,
			'sides'       => $result['sides'],
			'qtyBySize'   => $qty_by_size,
			'formatted'   => array(
				'unitPrice'  => self::format_money( (float) $result['unit_price'] ),
				'orderTotal' => self::format_money( (float) $result['order_total'] ),
			),
		);

		wp_send_json_success( $payload );
	}

	/**
	 * Coerce the incoming size => qty map to ints, drop empty/invalid keys.
	 *
	 * @param array $raw Raw input.
	 * @return array<string,int>
	 */
	private static function sanitize_qty( array $raw ): array {
		$valid_sizes = function_exists( 'pm_quote_sizes' ) ? pm_quote_sizes() : array();
		$allowed     = array();
		foreach ( $valid_sizes as $size ) {
			$allowed[ (string) ( $size['slug'] ?? '' ) ] = true;
		}

		$out = array();
		foreach ( $raw as $slug => $qty ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug || empty( $allowed[ $slug ] ) ) {
				continue;
			}
			$n = (int) $qty;
			if ( $n < 0 ) {
				$n = 0;
			}
			$out[ $slug ] = $n;
		}
		return $out;
	}

	/**
	 * Coerce the incoming side => color-count map to valid keys only.
	 *
	 * @param array $raw   Raw input.
	 * @param array $rules Pricing rules (for COLOR_KEYS membership).
	 * @return array<string,string>
	 */
	private static function sanitize_sides( array $raw, array $rules ): array {
		$valid_sides_list = function_exists( 'pm_quote_sides' ) ? pm_quote_sides() : array();
		$allowed_sides    = array();
		foreach ( $valid_sides_list as $side ) {
			$allowed_sides[ (string) ( $side['slug'] ?? '' ) ] = true;
		}

		$allowed_keys = array_fill_keys( PM_Quote_Rules::COLOR_KEYS, true );
		$allowed_keys['0'] = true; // explicit "no print" option

		$out = array();
		foreach ( $raw as $slug => $key ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug || empty( $allowed_sides[ $slug ] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $key );
			if ( '0' === $key || isset( $allowed_keys[ $key ] ) ) {
				$out[ $slug ] = $key;
			}
		}
		return $out;
	}

	/**
	 * Format a float as a currency string using WC if available, otherwise
	 * a plain "$X.XX" fallback.
	 *
	 * @param float $amount Amount in store currency.
	 * @return string
	 */
	private static function format_money( float $amount ): string {
		if ( function_exists( 'wc_price' ) ) {
			return wp_strip_all_tags( html_entity_decode( wc_price( $amount ) ) );
		}
		return '$' . number_format( $amount, 2 );
	}
}
