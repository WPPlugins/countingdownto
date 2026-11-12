<?php
/**
 * Slug validation and URL parsing for Counting Down To embeds.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a slug matches the strict allowlist.
 *
 * @param string $slug Slug candidate.
 * @return bool
 */
function countingdownto_valid_slug( string $slug ): bool {
	return (bool) preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $slug );
}

/**
 * Extract a slug from a URL path (pure helper).
 *
 * @param string $path URL path component.
 * @return string|null
 */
function countingdownto_extract_slug_from_path( string $path ): ?string {
	if ( preg_match( '#^/countdown-pages/([^/]+)$#', $path, $matches ) ) {
		return $matches[1];
	}

	if ( preg_match( '#^/w4/display/([^/]+)$#', $path, $matches ) ) {
		return $matches[1];
	}

	if ( preg_match( '#^/w4/([^/]+)$#', $path, $matches ) ) {
		return $matches[1];
	}

	if ( preg_match( '#^/[^/]+/countdown-pages/([^/]+)$#', $path, $matches ) ) {
		return $matches[1];
	}

	return null;
}

/**
 * Extract a slug from a homepage share link: `/?c=<slug>` or `/<locale>/?c=<slug>`.
 *
 * All-digit values are legacy widget ids, which the plugin does not embed.
 *
 * @param string $path  URL path component.
 * @param string $query URL query component.
 * @return string|null
 */
function countingdownto_extract_slug_from_share_query( string $path, string $query ): ?string {
	if ( ! preg_match( '#^(/[^/]+)?/?$#', $path ) ) {
		return null;
	}

	parse_str( $query, $params );
	$slug = $params['c'] ?? null;
	if ( ! is_string( $slug ) || ! countingdownto_valid_slug( $slug ) || preg_match( '/^[0-9]+$/', $slug ) ) {
		return null;
	}

	return $slug;
}

/**
 * Production hosts always accepted for countdown URLs.
 *
 * @return string[]
 */
function countingdownto_production_hosts(): array {
	return array( 'countingdownto.com', 'www.countingdownto.com' );
}

/**
 * Build the allowed host list (production + optional base-URL host).
 *
 * @param string|null $base_url_host Host from countingdownto_base_url(), if any.
 * @return string[]
 */
function countingdownto_allowed_hosts( ?string $base_url_host = null ): array {
	$hosts = countingdownto_production_hosts();

	if ( is_string( $base_url_host ) && '' !== $base_url_host ) {
		$base_url_host = strtolower( $base_url_host );
		if ( ! in_array( $base_url_host, $hosts, true ) ) {
			$hosts[] = $base_url_host;
		}
	}

	return $hosts;
}

/**
 * Whether a port is acceptable for a countdown URL.
 *
 * @param int|null $port            Parsed port, or null for scheme default.
 * @param int|null $base_url_port   Non-default port from countingdownto_base_url(), if any.
 * @return bool
 */
function countingdownto_accepted_port( ?int $port, ?int $base_url_port = null ): bool {
	if ( null === $port ) {
		return true;
	}

	if ( 80 === $port || 443 === $port ) {
		return true;
	}

	if ( null !== $base_url_port && $base_url_port === $port ) {
		return true;
	}

	return false;
}

/**
 * Extract slug from parsed URL parts (pure, unit-testable).
 *
 * @param array<string, mixed> $parts          parse_url() components.
 * @param string[]             $allowed_hosts  Lowercase hostnames.
 * @param int|null             $base_url_port  Non-default port from countingdownto_base_url().
 * @return string|null
 */
function countingdownto_extract_slug_from_url_parts( array $parts, array $allowed_hosts, ?int $base_url_port = null ): ?string {
	$scheme = $parts['scheme'] ?? null;
	if ( ! is_string( $scheme ) || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return null;
	}

	if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
		return null;
	}

	$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
	if ( '' === $host || ! in_array( $host, array_map( 'strtolower', $allowed_hosts ), true ) ) {
		return null;
	}

	$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;
	if ( ! countingdownto_accepted_port( $port, $base_url_port ) ) {
		return null;
	}

	$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
	$slug = countingdownto_extract_slug_from_path( $path );
	if ( null === $slug ) {
		$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
		$slug  = countingdownto_extract_slug_from_share_query( $path, $query );
	}
	if ( null === $slug || ! countingdownto_valid_slug( $slug ) ) {
		return null;
	}

	return $slug;
}

/**
 * Extract a validated slug from a full countdown URL.
 *
 * @param string $url Countdown page or embed URL.
 * @return string|null
 */
function countingdownto_extract_slug( string $url ): ?string {
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return null;
	}

	$base_parts = wp_parse_url( countingdownto_base_url() );
	$base_host  = is_array( $base_parts ) && isset( $base_parts['host'] ) ? (string) $base_parts['host'] : null;
	$base_port  = is_array( $base_parts ) && isset( $base_parts['port'] ) ? (int) $base_parts['port'] : null;
	$allowed    = countingdownto_allowed_hosts( $base_host );

	return countingdownto_extract_slug_from_url_parts( $parts, $allowed, $base_port );
}

/**
 * Build inline sizing styles for an in-content responsive iframe.
 *
 * Ported from CounterPageView.in_content_sizing_styles/4 and oembed.ex collapse
 * to responsive (never position:fixed).
 *
 * @param int|null    $height       Fixed height in pixels.
 * @param string|null $aspect_ratio Aspect ratio string (e.g. "16/7").
 * @return string Safe inline-style string (no user input reflected unvalidated).
 */
function countingdownto_sizing_style( ?int $height, ?string $aspect_ratio ): string {
	if ( is_int( $height ) && $height > 0 ) {
		return 'width:100%;height:' . $height . 'px;';
	}

	if ( is_string( $aspect_ratio ) && preg_match( '/^\d{1,3}\/\d{1,3}$/', $aspect_ratio ) ) {
		return 'width:100%;aspect-ratio:' . $aspect_ratio . ';';
	}

	return 'width:100%;aspect-ratio:16/7;';
}
