<?php
/**
 * Customizer settings for Apparelizer.
 *
 * Adds an "Apparelizer" section with the client-editable strings used
 * in the header announcement bar and the footer. Logo is the standard WP
 * custom-logo (declared in theme-setup.php).
 *
 * Settings owned here are pure presentation strings — never business logic,
 * which always lives in a plugin.
 *
 * @package Apparelizer_Child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registered defaults for every PM customizer setting.
 *
 * Single source of truth: both add_setting() and pm_get_mod() read from here,
 * so the announcement bar / footer render out-of-the-box (without requiring a
 * trip through Customizer to "save" the registered defaults first).
 *
 * @param string $key Setting id.
 * @return string
 */
function pm_mod_default( string $key ): string {
	$defaults = array(
		'pm_announcement_text' => __( 'Free shipping on orders over 50 shirts — quote in seconds', 'apparelizer' ),
		'pm_announcement_link' => '',
		'pm_footer_blurb'      => __( 'Apparelizer — custom apparel printed in the USA. Order 10 or 10,000 with one quote.', 'apparelizer' ),
		'pm_footer_contact'    => 'hello@apparelizer.example',
		'pm_footer_copyright'  => sprintf(
			/* translators: %s: current year */
			__( '© %s Apparelizer. All rights reserved.', 'apparelizer' ),
			gmdate( 'Y' )
		),
		// Dark-surface logo used in the footer. The white-on-black PNG client
		// uploaded 2026-06-02. Customizer image picker overrides; empty string
		// falls back to the site title text.
		'pm_footer_logo'       => '/wp-content/uploads/2026/06/Gemini_Generated_Image_sbxebpsbxebpsbxe.png',
	);
	if ( 'pm_footer_logo' === $key ) {
		// Convert the path default into an absolute URL at read time so
		// production / staging / local environments resolve correctly.
		return home_url( $defaults[ $key ] );
	}
	return $defaults[ $key ] ?? '';
}

add_action( 'customize_register', 'pm_customize_register' );
/**
 * Register the Apparelizer customizer section + controls.
 *
 * @param WP_Customize_Manager $wp_customize Customizer manager.
 * @return void
 */
function pm_customize_register( WP_Customize_Manager $wp_customize ): void {
	$wp_customize->add_section(
		'pm_brand',
		array(
			'title'    => __( 'Apparelizer', 'apparelizer' ),
			'priority' => 30,
		)
	);

	$wp_customize->add_setting(
		'pm_announcement_text',
		array(
			'default'           => pm_mod_default( 'pm_announcement_text' ),
			'sanitize_callback' => 'sanitize_text_field',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'pm_announcement_text',
		array(
			'label'   => __( 'Announcement bar text', 'apparelizer' ),
			'section' => 'pm_brand',
			'type'    => 'text',
		)
	);

	$wp_customize->add_setting(
		'pm_announcement_link',
		array(
			'default'           => pm_mod_default( 'pm_announcement_link' ),
			'sanitize_callback' => 'esc_url_raw',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'pm_announcement_link',
		array(
			'label'       => __( 'Announcement link (optional)', 'apparelizer' ),
			'description' => __( 'If set, the announcement bar becomes a link.', 'apparelizer' ),
			'section'     => 'pm_brand',
			'type'        => 'url',
		)
	);

	$wp_customize->add_setting(
		'pm_footer_blurb',
		array(
			'default'           => pm_mod_default( 'pm_footer_blurb' ),
			'sanitize_callback' => 'wp_kses_post',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'pm_footer_blurb',
		array(
			'label'   => __( 'Footer blurb', 'apparelizer' ),
			'section' => 'pm_brand',
			'type'    => 'textarea',
		)
	);

	$wp_customize->add_setting(
		'pm_footer_contact',
		array(
			'default'           => pm_mod_default( 'pm_footer_contact' ),
			'sanitize_callback' => 'sanitize_text_field',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'pm_footer_contact',
		array(
			'label'   => __( 'Footer contact (email or phone)', 'apparelizer' ),
			'section' => 'pm_brand',
			'type'    => 'text',
		)
	);

	$wp_customize->add_setting(
		'pm_footer_copyright',
		array(
			'default'           => pm_mod_default( 'pm_footer_copyright' ),
			'sanitize_callback' => 'wp_kses_post',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'pm_footer_copyright',
		array(
			'label'   => __( 'Copyright line', 'apparelizer' ),
			'section' => 'pm_brand',
			'type'    => 'text',
		)
	);

	/*
	 * Footer logo (dark-surface). Separate from the Site Identity "logo"
	 * Customizer field because the footer renders on a black background and
	 * needs a different colour treatment than the designer-modal header
	 * (which uses the Site Identity logo on a white background). Stored as
	 * an image URL via the standard WP_Customize_Image_Control — Media
	 * Library picker shows up in Customize → Apparelizer so the
	 * client can swap it without editing code.
	 */
	$wp_customize->add_setting(
		'pm_footer_logo',
		array(
			'default'           => pm_mod_default( 'pm_footer_logo' ),
			'sanitize_callback' => 'esc_url_raw',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		new WP_Customize_Image_Control(
			$wp_customize,
			'pm_footer_logo',
			array(
				'label'       => __( 'Footer logo', 'apparelizer' ),
				'description' => __( 'Shown on the dark footer. Use a logo with a transparent or dark background — Site Identity → Logo handles the light-surface header logo separately.', 'apparelizer' ),
				'section'     => 'pm_brand',
			)
		)
	);
}

/**
 * Read a PM customizer string, falling back to the registered default if unset.
 *
 * Without an explicit $default the registered default from pm_mod_default()
 * is used, so templates render correctly on a fresh install (before the user
 * has opened Customizer and saved anything).
 *
 * @param string      $key     Customizer setting id.
 * @param string|null $default Optional override of the registered default.
 * @return string
 */
function pm_get_mod( string $key, ?string $default = null ): string {
	if ( null === $default ) {
		$default = pm_mod_default( $key );
	}
	$value = get_theme_mod( $key, $default );
	return is_string( $value ) ? $value : $default;
}
