<?php
/**
 * Shared countdown iframe renderer, shortcode, and oEmbed registration.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Allowed HTML for the rendered countdown (a wrapper div + a single iframe).
 *
 * Every dynamic value is already escaped in countingdownto_build_iframe_html(), and the
 * slug is allowlisted before use. Passing the final markup through wp_kses() at
 * the output boundary is a defense-in-depth control and makes the escaping
 * visible to static analysis (WordPress.Security.EscapeOutput / Plugin Check).
 *
 * @return array<string, array<string, bool>>
 */
function countingdownto_allowed_iframe_html(): array {
	return array(
		'div'    => array(
			'class' => true,
			'style' => true,
			'id'    => true,
		),
		'iframe' => array(
			'src'            => true,
			'title'          => true,
			'style'          => true,
			'loading'        => true,
			'frameborder'    => true,
			'referrerpolicy' => true,
			'sandbox'        => true,
			'width'          => true,
			'height'         => true,
			'id'             => true,
		),
	);
}

/**
 * Resolve slug from block/shortcode attributes.
 *
 * @param array<string, mixed> $atts Attributes.
 * @return string|null
 */
function countingdownto_resolve_slug_from_atts( array $atts ): ?string {
	if ( ! empty( $atts['slug'] ) && is_string( $atts['slug'] ) ) {
		$slug = $atts['slug'];
		return countingdownto_valid_slug( $slug ) ? $slug : null;
	}

	if ( ! empty( $atts['url'] ) && is_string( $atts['url'] ) ) {
		return countingdownto_extract_slug( $atts['url'] );
	}

	return null;
}

/**
 * Build iframe markup for a validated slug.
 *
 * @param string               $slug Validated slug.
 * @param array<string, mixed> $atts Render attributes.
 * @return string
 */
function countingdownto_build_iframe_html( string $slug, array $atts ): string {
	$src = trailingslashit( countingdownto_base_url() ) . 'w4/' . rawurlencode( $slug );

	$height = null;
	if ( isset( $atts['height'] ) && is_numeric( $atts['height'] ) ) {
		$height = (int) $atts['height'];
		if ( $height <= 0 ) {
			$height = null;
		}
	}

	$aspect_ratio = null;
	if ( ! empty( $atts['aspectRatio'] ) && is_string( $atts['aspectRatio'] ) ) {
		$aspect_ratio = $atts['aspectRatio'];
	}

	$styles = countingdownto_sizing_style( $height, $aspect_ratio );

	$label = '';
	if ( ! empty( $atts['label'] ) && is_string( $atts['label'] ) ) {
		$label = $atts['label'];
	}
	if ( '' === $label ) {
		$label = __( 'Countdown timer', 'countingdownto' );
	}

	// allow-scripts = ticker JS; allow-same-origin = embed reads its own first-party
	// context; allow-popups = badge click-through. No allow-top-navigation or allow-modals.
	return sprintf(
		'<iframe src="%1$s" title="%2$s" style="%3$s" loading="lazy" frameborder="0" referrerpolicy="no-referrer-when-downgrade" sandbox="allow-scripts allow-same-origin allow-popups"></iframe>',
		esc_url( $src ),
		esc_attr( $label ),
		esc_attr( $styles )
	);
}

/**
 * Render countdown iframe HTML from attributes.
 *
 * @param array<string, mixed> $atts  Block or shortcode attributes.
 * @param bool                 $wrap  Wrap in block wrapper attributes when true.
 * @return string
 */
function countingdownto_render_countdown( array $atts, bool $wrap = false ): string {
	$slug = countingdownto_resolve_slug_from_atts( $atts );
	if ( null === $slug ) {
		return '';
	}

	$iframe = countingdownto_build_iframe_html( $slug, $atts );

	if ( $wrap && function_exists( 'get_block_wrapper_attributes' ) ) {
		return sprintf(
			'<div %1$s>%2$s</div>',
			get_block_wrapper_attributes(),
			$iframe
		);
	}

	return $iframe;
}

/**
 * Shortcode handler for [countingdownto].
 *
 * @param array<string, string>|string $atts Shortcode attributes.
 * @return string
 */
function countingdownto_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'slug'         => '',
			'url'          => '',
			'height'       => '',
			'aspect_ratio' => '',
			'label'        => '',
			'align'        => '',
		),
		$atts,
		'countingdownto'
	);

	$render_atts = array(
		'slug'        => sanitize_text_field( $atts['slug'] ),
		'url'         => sanitize_text_field( $atts['url'] ),
		'label'       => sanitize_text_field( $atts['label'] ),
		'aspectRatio' => sanitize_text_field( $atts['aspect_ratio'] ),
	);

	if ( '' !== $atts['height'] ) {
		$render_atts['height'] = (int) $atts['height'];
	}

	$iframe = countingdownto_render_countdown( $render_atts );
	if ( '' === $iframe ) {
		return '';
	}

	// A bare iframe is inline, so the theme's auto margins cannot centre it. A display:block
	// span with the block's classes lays out like the block and, unlike a div, stays valid
	// when the shortcode sits inside a paragraph.
	$class = 'wp-block-countingdownto-countdown';
	if ( in_array( $atts['align'], array( 'wide', 'full' ), true ) ) {
		$class .= ' align' . $atts['align'];
	}

	// The wrapper stays outside wp_kses: on WordPress 6.8 and earlier, safecss_filter_attr()
	// strips display, which would leave the span inline.
	return '<span class="' . esc_attr( $class ) . '" style="display:block">'
		. wp_kses( $iframe, countingdownto_allowed_iframe_html() )
		. '</span>';
}

/**
 * URL patterns that WordPress sends to the CountingDownTo oEmbed endpoint.
 *
 * @param string $base_url Value of countingdownto_base_url().
 * @return string[]
 */
function countingdownto_oembed_patterns( string $base_url ): array {
	$hosts = array( '(www\.)?countingdownto\.com' );

	$base_parts = wp_parse_url( $base_url );
	$base_host  = is_array( $base_parts ) && isset( $base_parts['host'] ) ? (string) $base_parts['host'] : '';
	if ( '' !== $base_host && ! in_array( strtolower( $base_host ), array( 'countingdownto.com', 'www.countingdownto.com' ), true ) ) {
		$base_port = isset( $base_parts['port'] ) ? ':' . (int) $base_parts['port'] : '';
		$hosts[]   = '(www\.)?' . preg_quote( $base_host, '#' ) . $base_port;
	}

	$patterns = array();
	foreach ( $hosts as $host ) {
		$patterns[] = '#^https?://' . $host . '/(w4/display|w4|countdown-pages)/.+#i';
		// `/?c=<slug>` or `/<locale>/?c=<slug>`. The last `c` must be the slug, as in the
		// parsers; an all-digit `c` is a legacy widget id.
		$patterns[] = '#^https?://' . $host . '(/[^/?\#]+)?/?\?([^\#]*&)?c=(?![0-9]+([&\#]|$))[A-Za-z0-9_-]+(?=[&\#]|$)(?![^\#]*&c=)#i';
	}

	return $patterns;
}

/**
 * Register oEmbed provider for bare countdown URLs.
 */
function countingdownto_register_oembed_provider() {
	// WP matches the provider against the pasted URL's host; registering the dev
	// host too (when it differs from production) lets local verification work.
	$provider_url = trailingslashit( countingdownto_base_url() ) . 'oembed';

	foreach ( countingdownto_oembed_patterns( countingdownto_base_url() ) as $pattern ) {
		wp_oembed_add_provider( $pattern, $provider_url, true );
	}
}

add_shortcode( 'countingdownto', 'countingdownto_shortcode' );
add_action( 'init', 'countingdownto_register_oembed_provider' );
