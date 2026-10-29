<?php
/**
 * Base URL resolver for Counting Down To embeds.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the Counting Down To base URL for iframe/oEmbed requests.
 *
 * Override mechanisms (both work; filter runs after the constant default):
 * 1. Define COUNTINGDOWNTO_BASE_URL in wp-config.php (e.g. http://localhost:4001 for local dev).
 * 2. Use the `countingdownto_base_url` filter to adjust the URL at runtime.
 *
 * @return string
 */
function countingdownto_base_url() {
	$default = defined( 'COUNTINGDOWNTO_BASE_URL' ) ? COUNTINGDOWNTO_BASE_URL : 'https://countingdownto.com';

	return apply_filters( 'countingdownto_base_url', $default );
}
