<?php
/**
 * REST proxy for Counting Down To countdown data.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register plugin REST routes.
 */
function countingdownto_register_rest_routes() {
	register_rest_route(
		'countingdownto/v1',
		'/countdowns',
		array(
			'methods'             => 'GET',
			'callback'            => 'countingdownto_rest_get_countdowns',
			'permission_callback' => 'countingdownto_rest_countdowns_permission',
			'args'                => array(
				'refresh' => array(
					'default'           => 0,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'absint',
					'type'              => 'integer',
				),
			),
		)
	);

	register_rest_route(
		'countingdownto/v1',
		'/pending',
		array(
			'methods'             => 'POST',
			'callback'            => 'countingdownto_rest_mint_pending',
			'permission_callback' => 'countingdownto_rest_countdowns_permission',
		)
	);

	register_rest_route(
		'countingdownto/v1',
		'/pending',
		array(
			'methods'             => 'GET',
			'callback'            => 'countingdownto_rest_poll_pending',
			'permission_callback' => 'countingdownto_rest_countdowns_permission',
			'args'                => array(
				// Optional query fallback; prefer X-CountingDownTo-Pending-State header.
				'state' => array(
					'required'          => false,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'countingdownto_register_rest_routes' );

/**
 * Permission check for the countdowns endpoint.
 *
 * @return bool
 */
function countingdownto_rest_countdowns_permission(): bool {
	return current_user_can( 'edit_posts' );
}

/**
 * Handler for GET /countingdownto/v1/countdowns.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response
 */
function countingdownto_rest_get_countdowns( WP_REST_Request $request ): WP_REST_Response {
	$refresh = $request->get_param( 'refresh' );
	if ( 1 === $refresh ) {
		delete_transient( 'countingdownto_countdowns_cache' );
	}

	$result = countingdownto_fetch_countdowns();

	$result['connected'] = countingdownto_is_connected();

	if ( current_user_can( 'manage_options' ) ) {
		$result['settings_url'] = admin_url( 'options-general.php?page=counting-down-to' );
	}

	return rest_ensure_response( $result );
}

/**
 * Handler for POST /countingdownto/v1/pending — mint a pending-connect state.
 *
 * @return WP_REST_Response
 */
function countingdownto_rest_mint_pending(): WP_REST_Response {
	$body = array();
	$site = countingdownto_site_host();
	if ( '' !== $site ) {
		$body['site'] = $site;
	}

	$response = countingdownto_api_post_json( '/api/wp/v1/pending', $body );
	$status   = $response['status'];
	$payload  = $response['body'];

	if ( 200 === $status && is_array( $payload ) && ! empty( $payload['state'] ) && is_string( $payload['state'] ) ) {
		$expires_in = isset( $payload['expires_in'] ) ? (int) $payload['expires_in'] : 900;
		if ( $expires_in <= 0 ) {
			$expires_in = 900;
		}

		return rest_ensure_response(
			array(
				'status'     => 'ok',
				'state'      => $payload['state'],
				'expires_in' => $expires_in,
			)
		);
	}

	if ( 429 === $status ) {
		return new WP_REST_Response(
			array(
				'status' => 'rate_limited',
				'error'  => 'rate_limited',
			),
			429
		);
	}

	return new WP_REST_Response(
		array(
			'status' => 'upstream_error',
			'error'  => 'upstream_error',
		),
		502
	);
}

/**
 * Handler for GET /countingdownto/v1/pending — poll a pending-connect state.
 *
 * Prefer the raw state in `X-CountingDownTo-Pending-State` (avoids access-log / proxy URL
 * leakage). Query `?state=` remains as a same-origin fallback. Forwarded
 * upstream in Authorization: Bearer — never in the upstream URL.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response
 */
function countingdownto_rest_poll_pending( WP_REST_Request $request ): WP_REST_Response {
	$state = (string) $request->get_header( 'X-CountingDownTo-Pending-State' );
	if ( '' === $state ) {
		$state = (string) $request->get_param( 'state' );
	}
	if ( '' === $state ) {
		return new WP_REST_Response(
			array(
				'status' => 'not_found',
			),
			404
		);
	}

	$response = countingdownto_api_get( '/api/wp/v1/pending', $state );
	$status   = $response['status'];
	$payload  = $response['body'];

	if ( null === $status ) {
		return new WP_REST_Response(
			array(
				'status' => 'upstream_error',
				'error'  => 'upstream_error',
			),
			502
		);
	}

	if ( 429 === $status ) {
		return new WP_REST_Response(
			array(
				'status' => 'rate_limited',
				'error'  => 'rate_limited',
			),
			429
		);
	}

	if ( 404 === $status ) {
		return new WP_REST_Response(
			array(
				'status' => 'not_found',
			),
			404
		);
	}

	if ( 200 === $status && is_array( $payload ) && ! empty( $payload['status'] ) && is_string( $payload['status'] ) ) {
		$result = array(
			'status' => $payload['status'],
		);

		if ( 'complete' === $payload['status'] ) {
			if ( ! empty( $payload['slug'] ) && is_string( $payload['slug'] ) && countingdownto_valid_slug( $payload['slug'] ) ) {
				$result['slug'] = $payload['slug'];
			} else {
				return new WP_REST_Response(
					array(
						'status' => 'upstream_error',
						'error'  => 'invalid_slug',
					),
					502
				);
			}

			if ( ! empty( $payload['claim_token'] ) && is_string( $payload['claim_token'] ) ) {
				$result['claim_token'] = $payload['claim_token'];
			}

			delete_transient( 'countingdownto_countdowns_cache' );
		}

		return rest_ensure_response( $result );
	}

	return new WP_REST_Response(
		array(
			'status' => 'upstream_error',
			'error'  => 'upstream_error',
		),
		502
	);
}
