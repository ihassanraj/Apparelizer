<?php
/**
 * Site header.
 *
 * Overrides Storefront's header.php with a leaner structure: announcement bar,
 * logo, optional center nav (Contact only via custom menu), and right-side
 * actions (My Account + Cart). Editable strings from the Customizer.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

$pm_announce      = pm_get_mod( 'pm_announcement_text' );
$pm_announce_link = pm_get_mod( 'pm_announcement_link' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="profile" href="https://gmpg.org/xfn/11">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<?php if ( '' !== $pm_announce ) : ?>
	<div class="pm-announcement" role="region" aria-label="<?php esc_attr_e( 'Site announcement', 'apparelizer' ); ?>">
		<?php if ( '' !== $pm_announce_link ) : ?>
			<a href="<?php echo esc_url( $pm_announce_link ); ?>" class="pm-announcement__link">
				<?php echo esc_html( $pm_announce ); ?>
			</a>
		<?php else : ?>
			<span><?php echo esc_html( $pm_announce ); ?></span>
		<?php endif; ?>
	</div>
<?php endif; ?>

<header class="pm-header" role="banner">
	<div class="pm-header__inner">
		<div class="pm-header__brand">
			<?php
			if ( function_exists( 'the_custom_logo' ) && has_custom_logo() ) {
				the_custom_logo();
			} else {
				printf(
					'<a href="%1$s" class="pm-header__title" rel="home">%2$s</a>',
					esc_url( home_url( '/' ) ),
					esc_html( get_bloginfo( 'name' ) )
				);
			}
			?>
		</div>

		<nav class="pm-header__nav" role="navigation" aria-label="<?php esc_attr_e( 'Primary', 'apparelizer' ); ?>">
			<?php
			if ( has_nav_menu( 'pm_primary' ) ) {
				wp_nav_menu(
					array(
						'theme_location' => 'pm_primary',
						'container'      => false,
						'menu_class'     => 'pm-header__menu',
						'depth'          => 1,
						'fallback_cb'    => false,
					)
				);
			} else {
				$pm_contact_page = get_page_by_path( 'contact' );
				if ( $pm_contact_page instanceof WP_Post ) {
					echo '<ul class="pm-header__menu">';
					printf(
						'<li><a href="%1$s">%2$s</a></li>',
						esc_url( get_permalink( $pm_contact_page ) ),
						esc_html__( 'Contact', 'apparelizer' )
					);
					echo '</ul>';
				}
			}
			?>
		</nav>

		<div class="pm-header__actions">
			<?php if ( function_exists( 'wc_get_page_permalink' ) ) : ?>
				<?php $pm_account_url = wc_get_page_permalink( 'myaccount' ); ?>
				<?php if ( is_user_logged_in() ) : ?>
					<a class="pm-header__account" href="<?php echo esc_url( $pm_account_url ); ?>">
						<?php esc_html_e( 'My Account', 'apparelizer' ); ?>
					</a>
				<?php else : ?>
					<a class="pm-header__account" href="<?php echo esc_url( $pm_account_url ); ?>">
						<?php esc_html_e( 'Login', 'apparelizer' ); ?>
					</a>
					<a class="pm-header__account pm-header__account--signup" href="<?php echo esc_url( $pm_account_url ); ?>">
						<?php esc_html_e( 'Sign Up', 'apparelizer' ); ?>
					</a>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			$pm_cart_count = 0;
			if ( function_exists( 'WC' ) && WC()->cart instanceof WC_Cart ) {
				$pm_cart_count = (int) WC()->cart->get_cart_contents_count();
			}
			if ( function_exists( 'wc_get_cart_url' ) ) :
				?>
				<a class="pm-header__cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php esc_attr_e( 'View cart', 'apparelizer' ); ?>">
					<span class="pm-header__cart-label"><?php esc_html_e( 'Cart', 'apparelizer' ); ?></span>
					<span class="pm-header__cart-count" data-pm-cart-count>
						<?php echo esc_html( (string) $pm_cart_count ); ?>
					</span>
				</a>
			<?php endif; ?>
		</div>
	</div>
</header>

<div id="content" class="site-content">
	<div class="col-full">