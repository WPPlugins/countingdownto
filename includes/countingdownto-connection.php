<?php
/**
 * Connection state + upstream API client for Counting Down To.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the upstream API base URL.
 *
 * The COUNTINGDOWNTO_API_BASE_URL constant is a dev-only override so wp-env's Docker
 * container can reach a host Phoenix server via http://host.docker.internal:4002
 * while browsers keep using countingdownto_base_url() (http://cdt.localhost:4002).
 *
 * @return string
 */
function countingdownto_api_base_url() {
	if ( defined( 'COUNTINGDOWNTO_API_BASE_URL' ) ) {
		return COUNTINGDOWNTO_API_BASE_URL;
	}

	return apply_filters( 'countingdownto_api_base_url', countingdownto_base_url() );
}

/**
 * Retrieve the stored connection, if any.
 *
 * @return array<string, mixed>|null
 */
function countingdownto_get_connection() {
	$connection = get_option( 'countingdownto_connection', null );
	if ( ! is_array( $connection ) || empty( $connection['token'] ) || ! is_string( $connection['token'] ) ) {
		return null;
	}

	return $connection;
}

/**
 * Persist a connection.
 *
 * @param string $token  Read-only access token.
 * @param string $method 'connect' or 'manual'.
 * @param string $site   Host sent as the connecting site.
 */
function countingdownto_save_connection( string $token, string $method, string $site ) {
	update_option(
		'countingdownto_connection',
		array(
			'token'        => $token,
			'method'       => $method,
			'connected_at' => time(),
			'site'         => $site,
		),
		false
	);
}

/**
 * Delete the stored connection and all cached/transient connection state.
 */
function countingdownto_delete_connection() {
	delete_option( 'countingdownto_connection' );
	delete_transient( 'countingdownto_countdowns_cache' );
	delete_transient( 'countingdownto_countdowns_stale' );
	delete_transient( 'countingdownto_pending_connect' );
	delete_transient( 'countingdownto_me_cache' );
}

/**
 * Whether the plugin currently has a stored connection.
 *
 * @return bool
 */
function countingdownto_is_connected(): bool {
	return null !== countingdownto_get_connection();
}

/**
 * Resolve the WordPress site host for connect / pending metadata.
 *
 * @return string
 */
function countingdownto_site_host(): string {
	$site = wp_parse_url( admin_url(), PHP_URL_HOST );
	if ( ! is_string( $site ) || '' === $site ) {
		$site = wp_parse_url( get_home_url(), PHP_URL_HOST );
		if ( ! is_string( $site ) ) {
			$site = '';
		}
	}

	return $site;
}

/**
 * Make an authenticated GET request to the Counting Down To API.
 *
 * Retries once on network error. Returns the HTTP status and decoded JSON body.
 *
 * @param string $path  API path (e.g. '/api/wp/v1/countdowns').
 * @param string $token Access token.
 * @return array<string, mixed> ['status' => int|null, 'body' => array|null]
 */
function countingdownto_api_get( string $path, string $token ): array {
	$url     = countingdownto_api_base_url() . $path;
	$args    = array(
		'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		'timeout' => 10,
	);
	$attempt = 0;

	while ( true ) {
		$response = wp_remote_get( $url, $args );

		if ( ! is_wp_error( $response ) ) {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = json_decode( wp_remote_retrieve_body( $response ), true );
			return array(
				'status' => $status,
				'body'   => is_array( $body ) ? $body : null,
			);
		}

		++$attempt;
		if ( $attempt > 1 ) {
			return array(
				'status' => null,
				'body'   => null,
			);
		}
	}
}

/**
 * POST JSON to the Counting Down To API.
 *
 * No retry: token exchange codes are single-use, so a blind retry after an
 * ambiguous timeout would burn the code.
 *
 * @param string               $path       API path.
 * @param array<string, mixed> $body_array Request body.
 * @return array<string, mixed> ['status' => int|null, 'body' => array|null]
 */
function countingdownto_api_post_json( string $path, array $body_array ): array {
	$url      = countingdownto_api_base_url() . $path;
	$response = wp_remote_post(
		$url,
		array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body_array ),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'status' => null,
			'body'   => null,
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = json_decode( wp_remote_retrieve_body( $response ), true );

	return array(
		'status' => $status,
		'body'   => is_array( $body ) ? $body : null,
	);
}

/**
 * Validate and normalize a countdown item from the API.
 *
 * Keeps only documented fields and drops items with invalid slugs.
 *
 * @param array<string, mixed> $item Raw countdown item.
 * @return array<string, mixed>|null
 */
function countingdownto_normalize_countdown_item( array $item ): ?array {
	if ( empty( $item['slug'] ) || ! is_string( $item['slug'] ) || ! countingdownto_valid_slug( $item['slug'] ) ) {
		return null;
	}

	$normalized = array(
		'slug'        => $item['slug'],
		'title'       => is_string( $item['title'] ?? null ) ? $item['title'] : __( 'Countdown', 'countingdownto' ),
		'target_at'   => is_string( $item['target_at'] ?? null ) ? $item['target_at'] : null,
		'embed_style' => is_string( $item['embed_style'] ?? null ) ? $item['embed_style'] : 'in_content_iframe',
		'watermarked' => (bool) ( $item['watermarked'] ?? false ),
	);

	return $normalized;
}

/**
 * Fetch the connected user's countdowns, with transient caching.
 *
 * @return array<string, mixed>
 */
function countingdownto_fetch_countdowns(): array {
	$connection = countingdownto_get_connection();
	if ( null === $connection ) {
		return array( 'status' => 'not_connected' );
	}

	$token = $connection['token'];

	$fresh = get_transient( 'countingdownto_countdowns_cache' );
	if ( is_array( $fresh ) ) {
		return array(
			'status'     => 'ok',
			'stale'      => false,
			'countdowns' => $fresh,
		);
	}

	$response = countingdownto_api_get( '/api/wp/v1/countdowns', $token );
	$status   = $response['status'];
	$body     = $response['body'];

	if ( 200 === $status && is_array( $body ) && isset( $body['countdowns'] ) && is_array( $body['countdowns'] ) ) {
		$countdowns = array();
		foreach ( $body['countdowns'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$normalized = countingdownto_normalize_countdown_item( $item );
			if ( null !== $normalized ) {
				$countdowns[] = $normalized;
			}
		}

		set_transient( 'countingdownto_countdowns_cache', $countdowns, 5 * MINUTE_IN_SECONDS );
		set_transient( 'countingdownto_countdowns_stale', $countdowns, 24 * HOUR_IN_SECONDS );

		return array(
			'status'     => 'ok',
			'stale'      => false,
			'countdowns' => $countdowns,
		);
	}

	if ( 401 === $status ) {
		return array( 'status' => 'revoked' );
	}

	$stale = get_transient( 'countingdownto_countdowns_stale' );
	if ( is_array( $stale ) ) {
		return array(
			'status'     => 'ok',
			'stale'      => true,
			'countdowns' => $stale,
		);
	}

	return array( 'status' => 'upstream_error' );
}

/**
 * Generate a PKCE code verifier.
 *
 * @return string 43-character base64url string.
 */
function countingdownto_pkce_verifier(): string {
	return rtrim(
		strtr(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 base64url encoding per RFC 7636, not obfuscation.
			base64_encode( random_bytes( 32 ) ),
			array(
				'+' => '-',
				'/' => '_',
			)
		),
		'='
	);
}

/**
 * Derive a PKCE code challenge from a verifier.
 *
 * @param string $verifier Code verifier.
 * @return string base64url(sha256(verifier)).
 */
function countingdownto_pkce_challenge( string $verifier ): string {
	return rtrim(
		strtr(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 base64url encoding per RFC 7636, not obfuscation.
			base64_encode( hash( 'sha256', $verifier, true ) ),
			array(
				'+' => '-',
				'/' => '_',
			)
		),
		'='
	);
}
