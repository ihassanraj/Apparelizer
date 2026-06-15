<?php
/**
 * WooCommerce theme integration hooks.
 *
 * Owns:
 *   - "Special instructions" per-cart-item flow (textarea in cart →
 *     cart-item meta → order-line-item meta → admin order screen → order
 *     email to the printer). One feature, end-to-end here, so it's easy
 *     to delete or change later without hunting through the codebase.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

/* ============================================================
   Special Instructions per cart item.
   ============================================================ */

/**
 * AJAX endpoint — save the customer's note into the active cart line.
 *
 * Triggered by themes/premium-merchandise-child/assets/js/cart.js on
 * textarea blur. Nonce-protected. Sanitised + length-capped server-side
 * so a malicious payload can't bloat the session.
 *
 * @return void Sends a JSON response and exits.
 */
function pm_save_special_instructions(): void {
	check_ajax_referer( 'pm-cart', 'nonce' );

	$cart_item_key = isset( $_POST['cart_item_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_item_key'] ) ) : '';
	$instructions  = isset( $_POST['instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['instructions'] ) ) : '';

	if ( '' === $cart_item_key ) {
		wp_send_json_error( array( 'message' => 'Missing cart item key' ), 400 );
	}

	// Cap at 500 chars — printers don't need essays, and we don't want a
	// single line item to balloon the WC session payload.
	if ( strlen( $instructions ) > 500 ) {
		$instructions = mb_substr( $instructions, 0, 500 );
	}

	$cart = WC()->cart;
	if ( ! $cart || ! isset( $cart->cart_contents[ $cart_item_key ] ) ) {
		wp_send_json_error( array( 'message' => 'Cart item not found' ), 404 );
	}

	$cart->cart_contents[ $cart_item_key ]['_pm_special_instructions'] = $instructions;
	$cart->set_session();

	wp_send_json_success(
		array(
			'saved'        => true,
			'instructions' => $instructions,
		)
	);
}
add_action( 'wp_ajax_pm_save_special_instructions',        'pm_save_special_instructions' );
add_action( 'wp_ajax_nopriv_pm_save_special_instructions', 'pm_save_special_instructions' );

/**
 * Copy the cart-item special-instructions meta onto the order line item at
 * checkout. Without this hook, the data lives only in the WC session and
 * vanishes the moment the order is created.
 *
 * Stored on the order item as `_pm_special_instructions` so admin + email
 * templates can read it via $item->get_meta().
 *
 * @param WC_Order_Item_Product $item          The order line item.
 * @param string                $cart_item_key The cart-item key.
 * @param array                 $values        The cart-item values (incl. our meta).
 * @return void
 */
function pm_copy_special_instructions_to_order( $item, $cart_item_key, $values ): void {
	if ( ! empty( $values['_pm_special_instructions'] ) ) {
		$item->add_meta_data( '_pm_special_instructions', $values['_pm_special_instructions'], true );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'pm_copy_special_instructions_to_order', 10, 3 );

/**
 * Display the special-instructions line on the customer-facing order email,
 * admin order screen, and "Thank you" / order-received page.
 *
 * `woocommerce_order_item_get_formatted_meta_data` is the canonical hook —
 * WC iterates this when rendering line items in EVERY context (admin, email,
 * order-received, my-account). Hooking once covers all four.
 *
 * The underscore-prefixed meta key is normally hidden by WC; we surface ours
 * by appending a meta-data row with the customer-visible label "Special
 * Instructions".
 *
 * @param array               $formatted The current formatted meta array.
 * @param WC_Order_Item_Product $item    The order item being rendered.
 * @return array
 */
function pm_show_special_instructions_in_order( $formatted, $item ) {
	if ( ! ( $item instanceof WC_Order_Item ) ) {
		return $formatted;
	}
	$instructions = (string) $item->get_meta( '_pm_special_instructions', true );
	if ( '' === $instructions ) {
		return $formatted;
	}
	// Emit as a stdClass that matches WC's internal meta-data shape so the
	// downstream renderer (whether admin table, email template, or order-
	// received page) treats it as a first-class meta row.
	$row              = new stdClass();
	$row->key         = '_pm_special_instructions';
	$row->value       = $instructions;
	$row->display_key = __( 'Special Instructions', 'apparelizer' );
	$row->display_value = wp_kses_post( wpautop( esc_html( $instructions ) ) );
	$formatted[]      = $row;
	return $formatted;
}
add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'pm_show_special_instructions_in_order', 10, 2 );

/**
 * Also display in the cart + checkout review (before order placement).
 *
 * Different hook chain than the order side: the cart uses
 * `woocommerce_get_item_data` to render meta below the product name.
 *
 * @param array $item_data Existing item data (color, size already added by Plugin A/C).
 * @param array $cart_item The cart-item array.
 * @return array
 */
function pm_show_special_instructions_in_cart( $item_data, $cart_item ): array {
	if ( ! empty( $cart_item['_pm_special_instructions'] ) ) {
		$item_data[] = array(
			'key'   => __( 'Special Instructions', 'apparelizer' ),
			'value' => wp_kses_post( wpautop( esc_html( $cart_item['_pm_special_instructions'] ) ) ),
		);
	}
	return $item_data;
}
add_filter( 'woocommerce_get_item_data', 'pm_show_special_instructions_in_cart', 10, 2 );

/* ============================================================
   Empty-cart action — handled here via nonce so the cart.php
   "Clear cart" link uses a stable theme-owned route rather than
   relying on WC's internal cart-actions detector (which has
   shifted between WC versions).
   ============================================================ */

/**
 * Detect the `?empty-cart=1` + `_pm_empty_cart_nonce` query combo and clear
 * the cart, then redirect back to /cart/ without the query string so a page
 * refresh doesn't double-trigger.
 *
 * @return void
 */
function pm_handle_empty_cart_action(): void {
	if ( ! function_exists( 'is_cart' ) || ! is_cart() ) {
		return;
	}
	if ( empty( $_GET['empty-cart'] ) || empty( $_GET['_pm_empty_cart_nonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_pm_empty_cart_nonce'] ) ), 'pm-empty-cart' ) ) {
		return;
	}
	if ( WC()->cart instanceof WC_Cart ) {
		WC()->cart->empty_cart( true );
	}
	wp_safe_redirect( wc_get_cart_url() );
	exit;
}
add_action( 'template_redirect', 'pm_handle_empty_cart_action' );
