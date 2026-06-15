<?php
/**
 * Uninstall — clear signed-URL salts. Preserve design CPT data and print files.
 *
 * Customer designs and the print files generated from them are part of the
 * order record (purchasable artifacts). Deliberately preserved on uninstall so
 * past orders remain fulfillable. Only the rotating salts used for download
 * URLs are removed.
 *
 * @package PM_Designer
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pm_designer_url_salt' );
