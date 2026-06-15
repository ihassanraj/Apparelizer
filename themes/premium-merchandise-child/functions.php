<?php
/**
 * Apparelizer child theme bootstrap.
 *
 * Loads inc/ files only. No logic here.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

define( 'PM_CHILD_VERSION', '0.2.0' );
define( 'PM_CHILD_DIR', get_stylesheet_directory() );
define( 'PM_CHILD_URI', get_stylesheet_directory_uri() );

require_once PM_CHILD_DIR . '/inc/enqueue.php';
require_once PM_CHILD_DIR . '/inc/theme-setup.php';
require_once PM_CHILD_DIR . '/inc/storefront-overrides.php';
require_once PM_CHILD_DIR . '/inc/template-functions.php';
require_once PM_CHILD_DIR . '/inc/customizer.php';
require_once PM_CHILD_DIR . '/inc/woocommerce.php';
