<?php
/**
 * Uninstall — delete the pricing-rules option. Nothing else to clean.
 *
 * Plugin C does not write any cart-item meta, post meta, or order meta. The
 * cart-line pricing keys (`_pm_size_qty`, `_pm_print_sides`, `_pm_unit_price`,
 * `_pm_quote_breakdown`) are written by Plugin B during the designer flow and
 * are removed by Plugin B's uninstall handler (with the same preserve-order-
 * record policy). All this file owns is the `pm_pricing_rules` option.
 *
 * @package PM_Quote_Calculator
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pm_pricing_rules' );
