<?php
/**
 * PM_Quote_Rules — CRUD on the pm_pricing_rules option.
 *
 * Owns the canonical read/write/sanitize surface for the pricing-rules blob.
 * The engine, settings page, and (eventually) AJAX endpoint all go through
 * here so validation lives in one place.
 *
 * Schema mirrors the sew-nc.com reference
 * calculator: nine quantity tiers and seven per-side print options (1c–6c
 * plus a flat "Full Color" surcharge).
 *
 * @package PM_Quote_Calculator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, writes, and validates the pricing-rules option.
 */
final class PM_Quote_Rules {

	/**
	 * Option key in wp_options.
	 */
	public const OPTION_KEY = 'pm_pricing_rules';

	/**
	 * Current schema version. Bump when the shape changes.
	 */
	public const SCHEMA_VERSION = 2;

	/**
	 * Allowed print-color count keys. Order matters — used to render dropdowns.
	 */
	public const COLOR_KEYS = array( '1', '2', '3', '4', '5', '6', 'full' );

	/**
	 * Singleton instance.
	 *
	 * @var PM_Quote_Rules|null
	 */
	private static ?PM_Quote_Rules $instance = null;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return PM_Quote_Rules
	 */
	public static function instance(): PM_Quote_Rules {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire init-time migration. Singleton owns the migration so callers don't
	 * have to remember to run it before reading.
	 */
	private function __construct() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate' ) );
	}

	/**
	 * Default rules — delegates to the bootstrap helper.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return pm_quote_default_rules();
	}

	/**
	 * Read and decode the stored rules.
	 *
	 * Returns the defaults if the option is missing, empty, or fails to decode.
	 * Never returns a partially populated blob — fields not in storage are
	 * filled from defaults.
	 *
	 * @return array
	 */
	public static function get_rules(): array {
		$raw = get_option( self::OPTION_KEY, '' );

		if ( '' === $raw || ! is_string( $raw ) ) {
			return self::defaults();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return self::defaults();
		}

		return self::hydrate( $decoded );
	}

	/**
	 * Persist a rules array. Sanitizes everything before writing.
	 *
	 * @param array $input Raw input (typically from $_POST or a programmatic caller).
	 * @return array Sanitized blob that was written.
	 */
	public static function save_rules( array $input ): array {
		$clean = self::sanitize( $input );
		update_option( self::OPTION_KEY, wp_json_encode( $clean ), false );
		return $clean;
	}

	/**
	 * Replace stored rules with the canonical defaults.
	 *
	 * @return array The defaults that were written.
	 */
	public static function reset_to_defaults(): array {
		$defaults = self::defaults();
		update_option( self::OPTION_KEY, wp_json_encode( $defaults ), false );
		return $defaults;
	}

	/**
	 * One-shot upgrade for installs seeded on the older 4-tier / 4-color schema.
	 *
	 * If the stored schema is older than SCHEMA_VERSION we overwrite with the
	 * current defaults — safe because both shapes are demo placeholders flagged
	 * for store-owner confirmation. Real edits only land once an
	 * admin saves through the settings page, which writes the current schema.
	 *
	 * @return void
	 */
	public static function maybe_migrate(): void {
		$raw = get_option( self::OPTION_KEY, '' );
		if ( '' === $raw ) {
			return;
		}
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $decoded ) ) {
			self::reset_to_defaults();
			return;
		}
		$stored_version = isset( $decoded['schemaVersion'] ) ? (int) $decoded['schemaVersion'] : 0;
		if ( $stored_version < self::SCHEMA_VERSION ) {
			self::reset_to_defaults();
		}
	}

	/**
	 * Fill missing keys from defaults so callers always see a complete blob.
	 *
	 * @param array $decoded Decoded option.
	 * @return array
	 */
	private static function hydrate( array $decoded ): array {
		$defaults = self::defaults();
		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'tiers'         => isset( $decoded['tiers'] ) && is_array( $decoded['tiers'] ) && ! empty( $decoded['tiers'] )
				? array_values( $decoded['tiers'] )
				: $defaults['tiers'],
			'print_colors'  => isset( $decoded['print_colors'] ) && is_array( $decoded['print_colors'] )
				? array_merge( $defaults['print_colors'], $decoded['print_colors'] )
				: $defaults['print_colors'],
			'min_order_qty' => isset( $decoded['min_order_qty'] ) ? max( 1, (int) $decoded['min_order_qty'] ) : (int) $defaults['min_order_qty'],
		);
	}

	/**
	 * Sanitize an entire rules input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ): array {
		$defaults = self::defaults();

		$tiers = isset( $input['tiers'] ) && is_array( $input['tiers'] ) ? $input['tiers'] : array();
		$tiers = array_values( array_filter( array_map( array( __CLASS__, 'sanitize_tier' ), $tiers ) ) );
		if ( empty( $tiers ) ) {
			$tiers = $defaults['tiers'];
		}
		$tiers = self::normalize_tiers( $tiers );

		$print_colors_in = isset( $input['print_colors'] ) && is_array( $input['print_colors'] ) ? $input['print_colors'] : array();
		$print_colors    = array();
		foreach ( self::COLOR_KEYS as $key ) {
			$value              = $print_colors_in[ $key ] ?? $defaults['print_colors'][ $key ];
			$print_colors[ $key ] = self::sanitize_price( $value );
		}

		$min_qty = isset( $input['min_order_qty'] ) ? max( 1, (int) $input['min_order_qty'] ) : (int) $defaults['min_order_qty'];

		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'tiers'         => $tiers,
			'print_colors'  => $print_colors,
			'min_order_qty' => $min_qty,
		);
	}

	/**
	 * Sanitize a single tier row.
	 *
	 * Returns null for rows that fail validation so array_filter strips them.
	 * Empty/null max_qty stays as null (open-ended top tier); anything else
	 * is cast to a positive int.
	 *
	 * @param mixed $row Raw row.
	 * @return array|null
	 */
	public static function sanitize_tier( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$min = isset( $row['min_qty'] ) ? (int) $row['min_qty'] : 0;
		if ( $min < 1 ) {
			return null;
		}
		$max_raw = $row['max_qty'] ?? null;
		if ( null === $max_raw || '' === $max_raw ) {
			$max = null;
		} else {
			$max = (int) $max_raw;
			if ( $max < $min ) {
				return null;
			}
		}
		$unit_price = isset( $row['unit_price'] ) ? self::sanitize_price( $row['unit_price'] ) : 0.0;

		return array(
			'min_qty'    => $min,
			'max_qty'    => $max,
			'unit_price' => $unit_price,
		);
	}

	/**
	 * Sort tiers ascending by min_qty and ensure only the last has null max_qty.
	 *
	 * Any intermediate row with null max_qty inherits (next tier min - 1).
	 *
	 * @param array $tiers Tiers (already row-sanitized).
	 * @return array
	 */
	private static function normalize_tiers( array $tiers ): array {
		usort(
			$tiers,
			static function ( array $a, array $b ): int {
				return $a['min_qty'] <=> $b['min_qty'];
			}
		);
		$count = count( $tiers );
		for ( $i = 0; $i < $count - 1; $i++ ) {
			if ( null === $tiers[ $i ]['max_qty'] ) {
				$tiers[ $i ]['max_qty'] = max( $tiers[ $i ]['min_qty'], $tiers[ $i + 1 ]['min_qty'] - 1 );
			}
		}
		return $tiers;
	}

	/**
	 * Cast any price-ish input to a non-negative float with 2-decimal rounding.
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	public static function sanitize_price( $value ): float {
		$f = (float) $value;
		if ( $f < 0 ) {
			$f = 0.0;
		}
		return round( $f, 2 );
	}
}
