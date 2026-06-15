<?php
/**
 * PM_Designer_Media_Library — keep PM design attachments out of the Media
 * Library admin UI.
 *
 * The designer plugin generates two kinds of WP attachments per saved/bought
 * design: a small composite preview (cart thumbnail) and 1-4 large print files
 * (one per side used, at 300 DPI). At scale that's hundreds of files per day
 * cluttering wp-admin/upload.php and burying the legitimate uploads (logos,
 * marketing photos, etc.) the admin actually wants to manage.
 *
 * Strategy (Layer 1 — 2026-06-05):
 *   1. Tag every Apparelizer-generated attachment with `_pm_design_attachment` meta
 *      at insertion time (done in class-cart.php + class-storage.php).
 *   2. Filter media library queries to exclude rows carrying that meta.
 *      Affects: wp-admin/upload.php (Media Library page), the media picker
 *      modal in posts/pages, and REST `/wp/v2/media` endpoint.
 *   3. PM lines in the cart, designer "My Saved Art" panel, order admin
 *      screens, and print-file delivery emails still resolve attachments
 *      by ID directly — they don't hit the media-library query and so are
 *      unaffected by this filter.
 *
 * Layer 1 backfill tags older generated attachments that existed before this
 * meta key landed. Layer 2 pruning uses the same tag and design post meta.
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static class — no state to hold; hooks register once and forget.
 */
final class PM_Designer_Media_Library {

	/**
	 * Meta key applied to every PM-designer-created attachment so they can be
	 * found later for hiding + pruning. Value is always '1' (presence is the
	 * signal, not the value).
	 */
	const ATTACHMENT_META_KEY = '_pm_design_attachment';

	/**
	 * Admin-post action used by the dashboard backfill button.
	 */
	const ACTION_BACKFILL = 'pm_designer_backfill_media_tags';

	/**
	 * Nonce action for the backfill button.
	 */
	const NONCE_BACKFILL = 'pm_designer_backfill_media_tags';

	/**
	 * Register hooks. Called once from PM_Designer_Plugin::load().
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'hide_from_media_picker' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'hide_from_media_library' ) );
		add_filter( 'rest_attachment_query', array( __CLASS__, 'hide_from_rest' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION_BACKFILL, array( __CLASS__, 'handle_backfill' ) );
	}

	/**
	 * Tag an attachment as PM-designer-owned. Called immediately after
	 * wp_insert_attachment() by class-cart.php (composite previews) and
	 * class-storage.php (print files + composite save).
	 *
	 * Centralised here so the meta key is defined in exactly one place —
	 * callers don't hard-code '_pm_design_attachment' all over the codebase.
	 *
	 * @param int $attachment_id WP attachment post ID.
	 * @return void
	 */
	public static function tag_attachment( int $attachment_id ): void {
		if ( $attachment_id <= 0 ) {
			return;
		}
		update_post_meta( $attachment_id, self::ATTACHMENT_META_KEY, '1' );
	}

	/**
	 * Filter the Media Library list-table query (wp-admin/upload.php).
	 *
	 * Runs on `pre_get_posts` and only modifies queries that originate from
	 * the upload screen, so it doesn't accidentally hide attachments anywhere
	 * else they're legitimately needed (e.g. the cart thumbnail render path
	 * resolves attachments by ID, not by listing the library).
	 *
	 * @param WP_Query $query The main query.
	 * @return void
	 */
	public static function hide_from_media_library( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		// `attachment` post type identifies the media library list view.
		$post_type = $query->get( 'post_type' );
		if ( 'attachment' !== $post_type && ! ( is_array( $post_type ) && in_array( 'attachment', $post_type, true ) ) ) {
			return;
		}
		$meta_query = (array) $query->get( 'meta_query' );
		$meta_query[] = array(
			'key'     => self::ATTACHMENT_META_KEY,
			'compare' => 'NOT EXISTS',
		);
		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Filter the AJAX media picker (used in posts/pages/widgets when adding
	 * media). `ajax_query_attachments_args` runs INSIDE the admin-ajax pipe
	 * so we don't reach the pre_get_posts filter above.
	 *
	 * @param array $args Args passed to WP_Query in the AJAX media picker.
	 * @return array Modified args.
	 */
	public static function hide_from_media_picker( array $args ): array {
		$meta_query    = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta_query[]  = array(
			'key'     => self::ATTACHMENT_META_KEY,
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta_query;
		return $args;
	}

	/**
	 * Filter the REST `/wp/v2/media` endpoint so REST clients (the block
	 * editor's media picker, third-party uploaders, future headless UIs)
	 * see the same filtered list as classic admin.
	 *
	 * @param array           $args    WP_Query args built from the REST request.
	 * @param WP_REST_Request $request The REST request object.
	 * @return array
	 */
	public static function hide_from_rest( array $args, $request ): array {
		// Don't filter when an admin user is explicitly requesting "all", which
		// can be handy for support / debugging. Default behaviour still hides.
		if ( current_user_can( 'manage_options' ) && '1' === (string) $request->get_param( 'pm_show_design_files' ) ) {
			return $args;
		}
		$meta_query    = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta_query[]  = array(
			'key'     => self::ATTACHMENT_META_KEY,
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta_query;
		return $args;
	}

	/**
	 * Count older generated attachments that still need the hide/prune tag.
	 *
	 * @return int
	 */
	public static function untagged_generated_count(): int {
		global $wpdb;

		$preview_like = $wpdb->esc_like( 'PM Design Preview' ) . '%';
		$print_like   = $wpdb->esc_like( 'Print file' ) . '%';

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1)
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm
					ON pm.post_id = p.ID
					AND pm.meta_key = %s
				WHERE p.post_type = 'attachment'
					AND pm.post_id IS NULL
					AND (p.post_title LIKE %s OR p.post_title LIKE %s)",
				self::ATTACHMENT_META_KEY,
				$preview_like,
				$print_like
			)
		);
	}

	/**
	 * Handle the dashboard "tag older generated media" action.
	 *
	 * @return void
	 */
	public static function handle_backfill(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'pm-designer' ) );
		}

		check_admin_referer( self::NONCE_BACKFILL );

		$tagged = 0;
		foreach ( self::backfill_candidate_ids( 500 ) as $attachment_id ) {
			self::tag_attachment( (int) $attachment_id );
			++$tagged;
		}

		$remaining = self::untagged_generated_count();
		$message   = sprintf(
			/* translators: 1: tagged count, 2: remaining count. */
			__( 'Tagged %1$d older Apparelizer media files. %2$d remain.', 'pm-designer' ),
			$tagged,
			$remaining
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => 'apparelizer',
					'apparelizer_notice'  => rawurlencode( $message ),
					'apparelizer_updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Get older generated attachment IDs that predate the tag.
	 *
	 * @param int $limit Maximum IDs to return.
	 * @return array<int,int>
	 */
	private static function backfill_candidate_ids( int $limit ): array {
		global $wpdb;

		$limit        = max( 1, min( 500, $limit ) );
		$preview_like = $wpdb->esc_like( 'PM Design Preview' ) . '%';
		$print_like   = $wpdb->esc_like( 'Print file' ) . '%';

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm
					ON pm.post_id = p.ID
					AND pm.meta_key = %s
				WHERE p.post_type = 'attachment'
					AND pm.post_id IS NULL
					AND (p.post_title LIKE %s OR p.post_title LIKE %s)
				ORDER BY p.ID ASC
				LIMIT %d",
				self::ATTACHMENT_META_KEY,
				$preview_like,
				$print_like,
				$limit
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}
}
