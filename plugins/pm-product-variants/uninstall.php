<?php
/**
 * Uninstall — clean plugin options. Preserve variant post meta.
 *
 * The _pm_variants blob holds 50+ color image URLs that took significant client
 * effort to upload. Deliberately preserved so reactivating restores a working
 * store. Only the main-product pointer is removed.
 *
 * @package PM_Product_Variants
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pm_managed_product_ids' );
