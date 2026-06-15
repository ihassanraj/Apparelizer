<?php
/**
 * Site footer.
 *
 * Overrides Storefront's footer.php with a minimal three-column layout:
 * brand blurb, contact, and a single nav menu. All editable strings come
 * from the Customizer (see inc/customizer.php).
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

$pm_blurb     = pm_get_mod( 'pm_footer_blurb' );
$pm_contact   = pm_get_mod( 'pm_footer_contact' );
$pm_copyright = pm_get_mod( 'pm_footer_copyright' );
?>
	</div><!-- .col-full -->
</div><!-- #content -->

<footer class="pm-footer" role="contentinfo">
	<div class="pm-footer__inner">
		<div class="pm-footer__col pm-footer__col--brand">
			<?php
			/*
			 * Footer logo. Sourced from the `pm_footer_logo` Customizer setting
			 * (Customize → Apparelizer → Footer logo) so non-technical
			 * users can swap the image through the WP admin without editing code.
			 * The Site Identity "logo" remains the light-surface version used by
			 * the designer-modal header — two settings, two surfaces.
			 *
			 * `pm_footer_logo_url` filter is the dev escape hatch for code-level
			 * overrides (e.g. multi-site networks pointing at a CDN).
			 */
			$pm_footer_logo = pm_get_mod( 'pm_footer_logo' );
			$pm_footer_logo = (string) apply_filters( 'pm_footer_logo_url', $pm_footer_logo );
			$pm_site_name   = get_bloginfo( 'name' );
			if ( '' !== $pm_footer_logo ) :
				?>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="pm-footer__logo-link" rel="home">
					<img
						src="<?php echo esc_url( $pm_footer_logo ); ?>"
						alt="<?php echo esc_attr( $pm_site_name ); ?>"
						class="pm-footer__logo"
					/>
				</a>
			<?php else : ?>
				<span class="pm-footer__title"><?php echo esc_html( $pm_site_name ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $pm_blurb ) : ?>
				<p class="pm-footer__blurb"><?php echo wp_kses_post( $pm_blurb ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $pm_contact ) : ?>
			<div class="pm-footer__col pm-footer__col--contact">
				<h3 class="pm-footer__heading"><?php esc_html_e( 'Contact', 'apparelizer' ); ?></h3>
				<p class="pm-footer__contact">
					<?php
					if ( is_email( $pm_contact ) ) {
						printf(
							'<a href="mailto:%1$s">%2$s</a>',
							esc_attr( $pm_contact ),
							esc_html( $pm_contact )
						);
					} else {
						echo esc_html( $pm_contact );
					}
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( has_nav_menu( 'pm_footer' ) ) : ?>
			<div class="pm-footer__col pm-footer__col--menu">
				<h3 class="pm-footer__heading"><?php esc_html_e( 'Links', 'apparelizer' ); ?></h3>
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'pm_footer',
						'container'      => false,
						'menu_class'     => 'pm-footer__menu',
						'depth'          => 1,
						'fallback_cb'    => false,
					)
				);
				?>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( '' !== $pm_copyright ) : ?>
		<div class="pm-footer__bar">
			<small><?php echo wp_kses_post( $pm_copyright ); ?></small>
		</div>
	<?php endif; ?>
</footer>

<?php wp_footer(); ?>
</body>
</html>
