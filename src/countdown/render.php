<?php
/**
 * Server-side render for the countdown block.
 *
 * Sizing rules match the CountingDownTo server's embed code and oEmbed iframe
 * markup. The WP block CANNOT introspect the CounterPage
 * (no API call at front-end render — hard invariant), so sizing is derived from the
 * block's own attributes captured at edit time, and we ALWAYS collapse to an in-content
 * responsive iframe (never position:fixed) exactly as oembed.ex does for in-flow embeds.
 * Escaping + logic live in includes/countingdownto-render.php / includes/countingdownto-slug.php (PHPCS-linted,
 * unit-tested); this file is a thin shim.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

$countingdownto_atts = is_array( $attributes ?? null ) ? $attributes : array();

// Output is escaped in includes/countingdownto-render.php; wp_kses() at the boundary is
// defense-in-depth and makes the escaping visible to static analysis.
echo wp_kses( countingdownto_render_countdown( $countingdownto_atts, true ), countingdownto_allowed_iframe_html() );
