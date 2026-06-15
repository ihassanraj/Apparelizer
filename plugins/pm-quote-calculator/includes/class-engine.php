<?php
/**
 * PM_Quote_Engine — pure pricing function.
 *
 * No WordPress dependencies (no globals, no options reads, no I/O). Takes a
 * quantity + side-color map + decoded rules array and returns a structured
 * pricing breakdown. Easy to unit-test in isolation; called from the AJAX
 * endpoint that drives the calculator card, and from Plugin B's cart push
 * (the designer flow's "Buy Now" verifies its calculated price server-side
 * before writing it to the cart line).
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure pricing computations. Static, no state.
 */
final class PM_Quote_Engine {

	/**
	 * Hidden constructor — class is static-only.
	 */
	private function __construct() {}

	/**
	 * Compute the unit price for a given quantity + per-side color counts.
	 *
	 * Returns a structured array shaped like:
	 *   [
	 *     'ok'              => bool,        // false when total_qty matches no tier
	 *     'total_qty'       => int,
	 *     'tier'            => array{min_qty:int, max_qty:?int, unit_price:float},
	 *     'tier_index'      => int,         // position of $tier in rules['tiers']
	 *     'base_unit_price' => float,       // tier unit price, no side charges
	 *     'side_charges'    => float,       // sum of per-side surcharges
	 *     'unit_price'      => float,       // base + side charges
	 *     'order_total'     => float,       // unit_price * total_qty
	 *     'sides'           => array<string,array{key:string,charge:float}>,
	 *     'next_tiers'      => array<int,array{min_qty:int,unit_price:float}>
	 *                                       // every tier above the matched one,
	 *                                       // unit_price including the same side charges
	 *   ]
	 *
	 * @param int   $total_qty    Sum of qty across all sizes.
	 * @param array $print_sides  Map of side_slug => color count key ("0", "1"-"6", "full").
	 * @param array $rules        Decoded pm_pricing_rules (see PM_Quote_Rules).
	 * @return array
	 */
	public static function unit_price( int $total_qty, array $print_sides, array $rules ): array {
		$tiers = isset( $rules['tiers'] ) && is_array( $rules['tiers'] ) ? array_values( $rules['tiers'] ) : array();
		if ( empty( $tiers ) || $total_qty < 1 ) {
			return array( 'ok' => false );
		}

		$matched_index = self::find_tier_index( $total_qty, $tiers );
		if ( null === $matched_index ) {
			return array( 'ok' => false );
		}
		$tier = $tiers[ $matched_index ];

		$print_map     = isset( $rules['print_colors'] ) && is_array( $rules['print_colors'] ) ? $rules['print_colors'] : array();
		$side_breakdown = array();
		$side_charges   = 0.0;
		foreach ( $print_sides as $side => $color_key ) {
			$key = (string) $color_key;
			if ( '' === $key || '0' === $key ) {
				continue;
			}
			$charge = isset( $print_map[ $key ] ) ? (float) $print_map[ $key ] : 0.0;
			$side_charges += $charge;
			$side_breakdown[ (string) $side ] = array(
				'key'    => $key,
				'charge' => round( $charge, 2 ),
			);
		}

		$base       = (float) $tier['unit_price'];
		$unit_price = round( $base + $side_charges, 2 );
		$order_total = round( $unit_price * $total_qty, 2 );

		$next_tiers = array();
		for ( $i = $matched_index + 1; $i < count( $tiers ); $i++ ) {
			$next_base       = (float) $tiers[ $i ]['unit_price'];
			$next_unit_price = round( $next_base + $side_charges, 2 );
			$next_tiers[]    = array(
				'min_qty'    => (int) $tiers[ $i ]['min_qty'],
				'unit_price' => $next_unit_price,
			);
		}

		return array(
			'ok'              => true,
			'total_qty'       => $total_qty,
			'tier'            => $tier,
			'tier_index'      => $matched_index,
			'base_unit_price' => round( $base, 2 ),
			'side_charges'    => round( $side_charges, 2 ),
			'unit_price'      => $unit_price,
			'order_total'     => $order_total,
			'sides'           => $side_breakdown,
			'next_tiers'      => $next_tiers,
		);
	}

	/**
	 * Locate the tier whose [min_qty, max_qty] range contains $total_qty.
	 *
	 * Tiers are assumed sorted ascending by min_qty (PM_Quote_Rules::sanitize
	 * normalizes them on save). Returns the integer index into $tiers or null
	 * when no tier matches (shouldn't happen with a well-formed rule set since
	 * tier 0 starts at 1, but the engine is defensive).
	 *
	 * @param int   $total_qty Total quantity.
	 * @param array $tiers     Tier list.
	 * @return int|null
	 */
	private static function find_tier_index( int $total_qty, array $tiers ): ?int {
		foreach ( $tiers as $i => $tier ) {
			$min = (int) ( $tier['min_qty'] ?? 0 );
			$max = isset( $tier['max_qty'] ) && null !== $tier['max_qty'] ? (int) $tier['max_qty'] : null;
			if ( $total_qty >= $min && ( null === $max || $total_qty <= $max ) ) {
				return (int) $i;
			}
		}
		return null;
	}
}
