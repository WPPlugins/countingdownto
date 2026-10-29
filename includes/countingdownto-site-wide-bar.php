<?php
/**
 * Site-wide fixed top/bottom countdown bar (opt-in, off by default).
 *
 * Mirrors CounterPageView.embed_code/1 fixed_*_iframe sizing + body padding.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option key for the site-wide bar settings.
 */
const COUNTINGDOWNTO_SITE_WIDE_BAR_OPTION = 'countingdownto_site_wide_bar';

/**
 * Default site-wide bar settings (disabled).
 *
 * @return array{enabled:bool,slug:string,position:string}
 */
function countingdownto_site_wide_bar_defaults(): array {
	return array(
		'enabled'  => false,
		'slug'     => '',
		'position' => 'top',
	);
}

/**
 * Sanitize and normalize site-wide bar settings.
 *
 * @param mixed $input Raw option value.
 * @return array{enabled:bool,slug:string,position:string}
 */
function countingdownto_sanitize_site_wide_bar( $input ): array {
	$defaults = countingdownto_site_wide_bar_defaults();
	if ( ! is_array( $input ) ) {
		return $defaults;
	}

	$enabled = ! empty( $input['enabled'] );
	$slug    = isset( $input['slug'] ) ? sanitize_text_field( (string) $input['slug'] ) : '';
	if ( '' !== $slug && ! countingdownto_valid_slug( $slug ) ) {
		$slug = '';
	}

	$position = isset( $input['position'] ) ? sanitize_text_field( (string) $input['position'] ) : 'top';
	if ( ! in_array( $position, array( 'top', 'bottom' ), true ) ) {
		$position = 'top';
	}

	// Enabling without a valid slug is a no-op (stay off).
	if ( $enabled && '' === $slug ) {
		$enabled = false;
	}

	return array(
		'enabled'  => $enabled,
		'slug'     => $slug,
		'position' => $position,
	);
}

/**
 * Get the current site-wide bar settings.
 *
 * @return array{enabled:bool,slug:string,position:string}
 */
function countingdownto_get_site_wide_bar(): array {
	$stored = get_option( COUNTINGDOWNTO_SITE_WIDE_BAR_OPTION, array() );
	return countingdownto_sanitize_site_wide_bar( $stored );
}

/**
 * Whether the site-wide bar should render on the front end.
 *
 * @param array{enabled:bool,slug:string,position:string}|null $settings Optional settings.
 * @return bool
 */
function countingdownto_site_wide_bar_should_render( ?array $settings = null ): bool {
	$settings = null === $settings ? countingdownto_get_site_wide_bar() : countingdownto_sanitize_site_wide_bar( $settings );
	return ! empty( $settings['enabled'] ) && countingdownto_valid_slug( (string) $settings['slug'] );
}

/**
 * Body-padding CSS for a fixed bar position (static; no user input).
 *
 * Note: themes and the WP admin bar may also pad `body`; those offsets can stack
 * with this rule (intentional simple port of the fixed iframe embed styles).
 *
 * @param string $position 'top' or 'bottom'.
 * @return string
 */
function countingdownto_site_wide_bar_padding_css( string $position ): string {
	return 'bottom' === $position
		? 'body{padding-bottom:3.5rem!important;}'
		: 'body{padding-top:3.5rem!important;}';
}

/**
 * Build fixed-bar iframe markup (body padding is enqueued separately).
 *
 * @param string $slug     Validated slug.
 * @param string $position 'top' or 'bottom'.
 * @return string Safe HTML (escaped).
 */
function countingdownto_build_site_wide_bar_iframe( string $slug, string $position ): string {
	$src = trailingslashit( countingdownto_base_url() ) . 'w4/' . rawurlencode( $slug );

	$is_top = 'bottom' !== $position;
	// Ported from CounterPageView.embed_code/1 fixed_top/bottom_iframe styles.
	$iframe_style = $is_top
		? 'position:fixed;left:0;top:0;margin:0!important;width:100%;height:3.5rem;z-index:99999;border:0;'
		: 'position:fixed;left:0;bottom:0;margin:0!important;width:100%;height:3.5rem;z-index:99999;border:0;';

	$label = __( 'Site-wide countdown', 'countingdownto' );

	return sprintf(
		'<iframe id="countingdownto-site-wide-bar" src="%1$s" title="%2$s" style="%3$s" loading="lazy" frameborder="0" referrerpolicy="no-referrer-when-downgrade" sandbox="allow-scripts allow-same-origin allow-popups"></iframe>',
		esc_url( $src ),
		esc_attr( $label ),
		esc_attr( $iframe_style )
	);
}

/**
 * Enqueue the body-padding style for the site-wide bar when it renders.
 */
function countingdownto_enqueue_site_wide_bar_style() {
	$settings = countingdownto_get_site_wide_bar();
	if ( ! countingdownto_site_wide_bar_should_render( $settings ) ) {
		return;
	}

	wp_register_style( 'countingdownto-site-wide-bar', false, array(), COUNTINGDOWNTO_VERSION );
	wp_enqueue_style( 'countingdownto-site-wide-bar' );
	wp_add_inline_style( 'countingdownto-site-wide-bar', countingdownto_site_wide_bar_padding_css( $settings['position'] ) );
}
add_action( 'wp_enqueue_scripts', 'countingdownto_enqueue_site_wide_bar_style' );

/**
 * Print the site-wide bar in the footer when enabled.
 */
function countingdownto_render_site_wide_bar() {
	if ( is_admin() ) {
		return;
	}

	$settings = countingdownto_get_site_wide_bar();
	if ( ! countingdownto_site_wide_bar_should_render( $settings ) ) {
		return;
	}

	echo wp_kses(
		countingdownto_build_site_wide_bar_iframe( $settings['slug'], $settings['position'] ),
		countingdownto_allowed_iframe_html()
	);
}
add_action( 'wp_footer', 'countingdownto_render_site_wide_bar', 5 );
