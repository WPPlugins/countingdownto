<?php
/**
 * Diagnostics: server-side health check + browser-side asset reachability.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Run the server-side diagnostics probe (wp_remote_get to /healthz).
 *
 * @return array{ok:bool,message:string,http_status:int|null,detail:string}
 */
function countingdownto_run_server_diagnostics(): array {
	$url = trailingslashit( countingdownto_api_base_url() ) . 'healthz';

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 8,
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'ok'          => false,
			'message'     => __(
				'This WordPress site could not reach CountingDownTo from the server. Your host may be blocking outbound HTTP, or countingdownto.com may be temporarily unavailable. Published countdown embeds still work for visitors (they load the iframe in the browser).',
				'countingdownto'
			),
			'http_status' => null,
			'detail'      => $response->get_error_message(),
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = (string) wp_remote_retrieve_body( $response );

	if ( $code >= 200 && $code < 300 ) {
		return array(
			'ok'          => true,
			'message'     => __(
				'Server can reach CountingDownTo. Connect, picker, and create-handoff should work.',
				'countingdownto'
			),
			'http_status' => $code,
			'detail'      => '' !== $body ? $body : (string) $code,
		);
	}

	return array(
		'ok'          => false,
		'message'     => __(
			'CountingDownTo responded with an unexpected status. Try again shortly. Published embeds are unaffected.',
			'countingdownto'
		),
		'http_status' => $code,
		'detail'      => '' !== $body ? $body : (string) $code,
	);
}

/**
 * URL used for the browser-side asset fetch (no CORS required for <img>/opaque fetch of a static file).
 *
 * Prefer a tiny static asset over /healthz so the check works without CORS headers.
 *
 * @return string
 */
function countingdownto_diagnostics_browser_asset_url(): string {
	return trailingslashit( countingdownto_base_url() ) . 'favicon.ico';
}

/**
 * REST permission: diagnostics requires manage_options.
 *
 * @return bool
 */
function countingdownto_rest_diagnostics_permission(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * Register REST route for server-side diagnostics (nonce + manage_options).
 */
function countingdownto_register_diagnostics_rest_route() {
	register_rest_route(
		'countingdownto/v1',
		'/diagnostics',
		array(
			'methods'             => 'POST',
			'callback'            => 'countingdownto_rest_run_diagnostics',
			'permission_callback' => 'countingdownto_rest_diagnostics_permission',
		)
	);
}
add_action( 'rest_api_init', 'countingdownto_register_diagnostics_rest_route' );

/**
 * REST callback: run server diagnostics.
 *
 * @return WP_REST_Response
 */
function countingdownto_rest_run_diagnostics(): WP_REST_Response {
	$result                      = countingdownto_run_server_diagnostics();
	$result['browser_asset_url'] = countingdownto_diagnostics_browser_asset_url();
	return rest_ensure_response( $result );
}
