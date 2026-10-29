<?php
/**
 * Settings page + admin-post handlers for Counting Down To.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page hook suffix WordPress assigns to the settings page below.
 */
const COUNTINGDOWNTO_SETTINGS_HOOK_SUFFIX = 'settings_page_counting-down-to';

/**
 * Register the plugin settings page.
 */
function countingdownto_register_settings_page() {
	add_options_page(
		__( 'CountingDownTo', 'countingdownto' ),
		__( 'CountingDownTo', 'countingdownto' ),
		'manage_options',
		'counting-down-to',
		'countingdownto_render_settings_page'
	);
}
add_action( 'admin_menu', 'countingdownto_register_settings_page' );

/**
 * Add a Settings action link on the plugins list row.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function countingdownto_plugin_action_links( array $links ): array {
	$url = admin_url( 'options-general.php?page=counting-down-to' );

	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( $url ),
		esc_html__( 'Settings', 'countingdownto' )
	);

	return array_merge( array( $settings_link ), $links );
}
add_filter( 'plugin_action_links_' . COUNTINGDOWNTO_PLUGIN_BASENAME, 'countingdownto_plugin_action_links' );

/**
 * Return the URL for the settings page, optionally with a notice key.
 *
 * @param string|null $notice Notice key.
 * @return string
 */
function countingdownto_settings_page_url( ?string $notice = null ): string {
	$url = admin_url( 'options-general.php?page=counting-down-to' );
	if ( null !== $notice ) {
		$url = add_query_arg( 'countingdownto_notice', $notice, $url );
	}

	return $url;
}

/**
 * Render the Account card on the settings page.
 */
function countingdownto_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	$connection = countingdownto_get_connection();
	$base_url   = countingdownto_base_url();
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<?php countingdownto_render_admin_notice(); ?>

		<h2><?php esc_html_e( 'Account', 'countingdownto' ); ?></h2>

		<?php if ( null === $connection ) : ?>
			<p>
				<a
					href="<?php echo esc_url( countingdownto_connect_start_url() ); ?>"
					class="button button-primary"
					target="_blank"
					rel="noopener"
				>
					<?php esc_html_e( 'Connect your account', 'countingdownto' ); ?>
				</a>
			</p>

			<details>
				<summary><?php esc_html_e( 'Advanced: paste an access token', 'countingdownto' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'countingdownto_save_token' ); ?>
					<input type="hidden" name="action" value="countingdownto_save_token">
					<p>
						<label for="countingdownto_token">
							<?php esc_html_e( 'Access token', 'countingdownto' ); ?>
						</label>
						<input
							type="password"
							id="countingdownto_token"
							name="countingdownto_token"
							class="regular-text"
						>
					</p>
					<p class="description">
						<?php
						/* translators: %s: account settings URL */
						$settings_link_text = __( 'Generate a token in your <a href="%s" target="_blank" rel="noopener">CountingDownTo account settings ↗</a>', 'countingdownto' );
						printf(
							wp_kses(
								$settings_link_text,
								array(
									'a' => array(
										'href'   => array(),
										'target' => array(),
										'rel'    => array(),
									),
								)
							),
							esc_url( $base_url . '/users/settings' )
						);
						?>
					</p>
					<p>
						<button type="submit" class="button">
							<?php esc_html_e( 'Save token', 'countingdownto' ); ?>
						</button>
					</p>
				</form>
			</details>
		<?php else : ?>
			<p>
				<?php
				printf(
					/* translators: %s: connected date */
					esc_html__( 'Connected to countingdownto.com on %s.', 'countingdownto' ),
					esc_html( date_i18n( get_option( 'date_format' ), (int) $connection['connected_at'] ) )
				);
				?>
			</p>
			<p>
				<?php
				$method_label = 'connect' === $connection['method']
					? __( 'via connect', 'countingdownto' )
					: __( 'via pasted token', 'countingdownto' );
				printf(
					/* translators: 1: connection method, 2: site host */
					esc_html__( 'Connected %1$s from %2$s.', 'countingdownto' ),
					esc_html( $method_label ),
					esc_html( is_string( $connection['site'] ?? null ) ? $connection['site'] : '' )
				);
				?>
			</p>

			<?php
			$me_status = countingdownto_get_me_status( $connection['token'] );
			?>
			<p>
				<?php if ( 'ok' === $me_status['status'] ) : ?>
					<?php
					printf(
						/* translators: %s: plan name */
						esc_html__( 'Connection healthy (%s).', 'countingdownto' ),
						esc_html( ucfirst( $me_status['plan'] ) )
					);
					?>
				<?php elseif ( 'revoked' === $me_status['status'] ) : ?>
					<strong><?php esc_html_e( 'This connection has been revoked. Reconnect below.', 'countingdownto' ); ?></strong>
				<?php else : ?>
					<?php esc_html_e( 'Couldn\'t reach countingdownto.com just now.', 'countingdownto' ); ?>
				<?php endif; ?>
			</p>

			<?php if ( 'revoked' === $me_status['status'] ) : ?>
				<p>
					<a
						href="<?php echo esc_url( countingdownto_connect_start_url() ); ?>"
						class="button button-primary"
						target="_blank"
						rel="noopener"
					>
						<?php esc_html_e( 'Connect your account', 'countingdownto' ); ?>
					</a>
				</p>
			<?php endif; ?>

			<form
				method="post"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				data-countingdownto-confirm="<?php esc_attr_e( 'Disconnect this site from CountingDownTo?', 'countingdownto' ); ?>"
			>
				<?php wp_nonce_field( 'countingdownto_disconnect' ); ?>
				<input type="hidden" name="action" value="countingdownto_disconnect">
				<p>
					<button type="submit" class="button">
						<?php esc_html_e( 'Disconnect', 'countingdownto' ); ?>
					</button>
				</p>
			</form>

			<p class="description">
				<?php
				/* translators: %s: account settings URL */
				$revoke_link_text = __( 'Disconnecting removes the token from this site only. You can also revoke it from your <a href="%s" target="_blank" rel="noopener">CountingDownTo account settings ↗</a>.', 'countingdownto' );
				printf(
					wp_kses(
						$revoke_link_text,
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					),
					esc_url( $base_url . '/users/settings' )
				);
				?>
			</p>
		<?php endif; ?>

		<?php countingdownto_render_countdowns_section( $connection, $base_url ); ?>

		<?php countingdownto_render_site_wide_bar_section( $base_url ); ?>

		<?php countingdownto_render_diagnostics_section(); ?>

		<?php countingdownto_render_privacy_section( $base_url ); ?>
	</div>
	<?php
}

/**
 * Render the Site-wide bar settings section (off by default).
 *
 * @param string $base_url Base Counting Down To URL.
 */
function countingdownto_render_site_wide_bar_section( string $base_url ) {
	$settings = countingdownto_get_site_wide_bar();
	?>
	<h2><?php esc_html_e( 'Site-wide bar', 'countingdownto' ); ?></h2>
	<p>
		<?php esc_html_e( 'Optionally show one countdown as a fixed bar across every page. Off by default.', 'countingdownto' ); ?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'countingdownto_save_site_wide_bar' ); ?>
		<input type="hidden" name="action" value="countingdownto_save_site_wide_bar">
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable', 'countingdownto' ); ?></th>
				<td>
					<label for="countingdownto_bar_enabled">
						<input
							type="checkbox"
							id="countingdownto_bar_enabled"
							name="countingdownto_bar_enabled"
							value="1"
							<?php checked( ! empty( $settings['enabled'] ) ); ?>
						>
						<?php esc_html_e( 'Show a site-wide countdown bar', 'countingdownto' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="countingdownto_bar_slug"><?php esc_html_e( 'Countdown slug', 'countingdownto' ); ?></label>
				</th>
				<td>
					<input
						type="text"
						id="countingdownto_bar_slug"
						name="countingdownto_bar_slug"
						class="regular-text"
						value="<?php echo esc_attr( $settings['slug'] ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. my-countdown', 'countingdownto' ); ?>"
					>
					<p class="description">
						<?php
						printf(
							/* translators: %s: example embed URL */
							esc_html__( 'The slug from your countdown URL (…/w4/slug). Example: %s', 'countingdownto' ),
							esc_html( trailingslashit( $base_url ) . 'w4/…' )
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Position', 'countingdownto' ); ?></th>
				<td>
					<fieldset>
						<label>
							<input
								type="radio"
								name="countingdownto_bar_position"
								value="top"
								<?php checked( $settings['position'], 'top' ); ?>
							>
							<?php esc_html_e( 'Fixed top', 'countingdownto' ); ?>
						</label>
						<br>
						<label>
							<input
								type="radio"
								name="countingdownto_bar_position"
								value="bottom"
								<?php checked( $settings['position'], 'bottom' ); ?>
							>
							<?php esc_html_e( 'Fixed bottom', 'countingdownto' ); ?>
						</label>
					</fieldset>
					<p class="description">
						<?php esc_html_e( 'Adds matching body padding so page content is not covered by the bar. Themes or the WordPress admin bar that also pad the body may stack with this offset.', 'countingdownto' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<p>
			<button type="submit" class="button button-primary">
				<?php esc_html_e( 'Save site-wide bar', 'countingdownto' ); ?>
			</button>
		</p>
	</form>
	<?php
}

/**
 * Render the Diagnostics settings section.
 */
function countingdownto_render_diagnostics_section() {
	?>
	<h2><?php esc_html_e( 'Diagnostics', 'countingdownto' ); ?></h2>
	<p>
		<?php esc_html_e( 'Check whether this WordPress site can reach CountingDownTo (server) and whether browsers can load countdown assets.', 'countingdownto' ); ?>
	</p>
	<p>
		<button type="button" class="button" id="countingdownto-run-diagnostics">
			<?php esc_html_e( 'Run diagnostics', 'countingdownto' ); ?>
		</button>
	</p>
	<div id="countingdownto-diagnostics-results" class="countingdownto-diagnostics-results" aria-live="polite" style="max-width:40rem;"></div>
	<?php
}

/**
 * Enqueue the settings page script (diagnostics + disconnect confirm).
 *
 * @param string $hook_suffix Current admin page hook.
 */
function countingdownto_enqueue_settings_assets( $hook_suffix ) {
	if ( COUNTINGDOWNTO_SETTINGS_HOOK_SUFFIX !== $hook_suffix ) {
		return;
	}

	wp_enqueue_script(
		'countingdownto-admin-settings',
		plugin_dir_url( __DIR__ ) . 'assets/js/admin-settings.js',
		array(),
		COUNTINGDOWNTO_VERSION,
		true
	);

	wp_localize_script(
		'countingdownto-admin-settings',
		'countingdowntoAdminSettings',
		array(
			'restUrl'  => esc_url_raw( rest_url( 'countingdownto/v1/diagnostics' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'assetUrl' => esc_url_raw( countingdownto_diagnostics_browser_asset_url() ),
			'strings'  => array(
				'running'       => __( 'Running…', 'countingdownto' ),
				'serverFailed'  => __( 'Server check failed.', 'countingdownto' ),
				'browserOk'     => __( 'Browsers on this site can load CountingDownTo assets (favicon check). Embeds should display for visitors.', 'countingdownto' ),
				'browserFailed' => __( 'Browsers could not load a CountingDownTo asset. Check ad blockers, mixed content (HTTPS site loading HTTP embeds), or network filters.', 'countingdownto' ),
				'requestFailed' => __( 'Diagnostics request failed. Try refreshing the page.', 'countingdownto' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'countingdownto_enqueue_settings_assets' );

/**
 * Starter cards shown when the site has no connected countdowns yet.
 *
 * Slugs are real production gallery starters (event / sale / wedding). Each
 * opens the W5 editor with ?from=<slug> so the template is pre-loaded.
 *
 * @return array<int, array<string, string>>
 */
function countingdownto_starter_cards(): array {
	return array(
		array(
			'key'   => 'event',
			'label' => __( 'Event', 'countingdownto' ),
			'slug'  => 'z03bDYMi',
			'blurb' => __( 'A clean event countdown to customize.', 'countingdownto' ),
		),
		array(
			'key'   => 'sale',
			'label' => __( 'Sale', 'countingdownto' ),
			'slug'  => 'VfcfAP2S',
			'blurb' => __( 'A sale / launch countdown starter.', 'countingdownto' ),
		),
		array(
			'key'   => 'wedding',
			'label' => __( 'Wedding', 'countingdownto' ),
			'slug'  => 'S11WpsAa',
			'blurb' => __( 'A wedding countdown starter.', 'countingdownto' ),
		),
	);
}

/**
 * Build a create-countdown URL for settings starter cards (no pending state —
 * settings opens the editor for discovery; the block owns the handoff poll).
 *
 * @param string      $base_url Base Counting Down To URL.
 * @param string|null $from_slug Optional gallery starter slug.
 * @return string
 */
function countingdownto_settings_create_url( string $base_url, ?string $from_slug = null ): string {
	$timezone = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '';
	if ( ! is_string( $timezone ) || '' === $timezone ) {
		$timezone = 'UTC';
	}

	$args = array(
		'src'    => 'wp',
		'tz'     => $timezone,
		'locale' => get_locale(),
		'site'   => countingdownto_site_host(),
	);
	if ( null !== $from_slug && '' !== $from_slug ) {
		$args['from'] = $from_slug;
	}

	return trailingslashit( $base_url ) . 'c/create-countdown?' . http_build_query( $args );
}

/**
 * Render the "Your countdowns" settings section (table or starter-card empty state).
 *
 * @param array<string, mixed>|null $connection Connection or null.
 * @param string                    $base_url   Base URL.
 */
function countingdownto_render_countdowns_section( ?array $connection, string $base_url ) {
	echo '<h2>' . esc_html__( 'Your countdowns', 'countingdownto' ) . '</h2>';

	$countdowns = array();
	if ( null !== $connection ) {
		$result = countingdownto_fetch_countdowns();
		if ( 'ok' === ( $result['status'] ?? '' ) && ! empty( $result['countdowns'] ) && is_array( $result['countdowns'] ) ) {
			$countdowns = $result['countdowns'];
		}
	}

	if ( count( $countdowns ) > 0 ) {
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Title', 'countingdownto' ) . '</th>';
		echo '<th>' . esc_html__( 'Slug', 'countingdownto' ) . '</th>';
		echo '<th>' . esc_html__( 'Target', 'countingdownto' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $countdowns as $item ) {
			$title  = is_string( $item['title'] ?? null ) ? $item['title'] : __( 'Countdown', 'countingdownto' );
			$slug   = is_string( $item['slug'] ?? null ) ? $item['slug'] : '';
			$target = ! empty( $item['target_at'] ) && is_string( $item['target_at'] )
				? $item['target_at']
				: __( 'Evergreen', 'countingdownto' );
			printf(
				'<tr><td>%1$s</td><td><code>%2$s</code></td><td>%3$s</td></tr>',
				esc_html( $title ),
				esc_html( $slug ),
				esc_html( $target )
			);
		}
		echo '</tbody></table>';
		printf(
			'<p><a class="button" href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
			esc_url( countingdownto_settings_create_url( $base_url ) ),
			esc_html__( 'Create a countdown ↗', 'countingdownto' )
		);
		return;
	}

	echo '<p>' . esc_html__( 'No countdowns yet. Start from a template or from scratch.', 'countingdownto' ) . '</p>';
	echo '<div class="countingdownto-starter-cards" style="display:flex;flex-wrap:wrap;gap:12px;margin:12px 0 16px;">';
	foreach ( countingdownto_starter_cards() as $card ) {
		printf(
			'<div class="card countingdownto-starter-card" style="width:220px;min-width:0;margin:0;padding:12px;">
				<p><strong>%1$s</strong><br><span class="description">%2$s</span></p>
				<p><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a></p>
			</div>',
			esc_html( $card['label'] ),
			esc_html( $card['blurb'] ),
			esc_url( countingdownto_settings_create_url( $base_url, $card['slug'] ) ),
			esc_html__( 'Use this starter ↗', 'countingdownto' )
		);
	}
	echo '</div>';
	printf(
		'<p><a class="button" href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
		esc_url( countingdownto_settings_create_url( $base_url ) ),
		esc_html__( 'Start from scratch ↗', 'countingdownto' )
	);
}

/**
 * Get cached /api/wp/v1/me status.
 *
 * @param string $token Access token.
 * @return array<string, mixed>
 */
function countingdownto_get_me_status( string $token ): array {
	$cache = get_transient( 'countingdownto_me_cache' );
	if ( is_array( $cache ) && isset( $cache['status'] ) ) {
		return $cache;
	}

	$response = countingdownto_api_get( '/api/wp/v1/me', $token );
	$status   = $response['status'];
	$body     = $response['body'];

	if ( 200 === $status && is_array( $body ) && ! empty( $body['plan'] ) && is_string( $body['plan'] ) ) {
		$result = array(
			'status' => 'ok',
			'plan'   => $body['plan'],
		);
	} elseif ( 401 === $status ) {
		$result = array( 'status' => 'revoked' );
	} else {
		$result = array( 'status' => 'error' );
	}

	set_transient( 'countingdownto_me_cache', $result, MINUTE_IN_SECONDS );

	return $result;
}

/**
 * Render a dismissible admin notice if a notice query arg is present.
 *
 * Only renders on the plugin settings page.
 */
function countingdownto_render_admin_notice() {
	if ( empty( $_GET['countingdownto_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$notice = sanitize_text_field( wp_unslash( $_GET['countingdownto_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$messages = array(
		'connected'              => __( 'Connected to CountingDownTo.', 'countingdownto' ),
		'disconnected'           => __( 'Disconnected from CountingDownTo.', 'countingdownto' ),
		'connect_expired'        => __( 'The connection request expired. Please try again.', 'countingdownto' ),
		'connect_cancelled'      => __( 'Connection cancelled.', 'countingdownto' ),
		'connect_state_mismatch' => __( 'Connection request could not be verified. Please try again.', 'countingdownto' ),
		'connect_failed'         => __( 'Connection failed. Please try again or paste a token below.', 'countingdownto' ),
		'token_invalid'          => __( 'That token is not valid. Please check it and try again.', 'countingdownto' ),
		'token_unverified'       => __( 'We could not verify that token right now. Please try again.', 'countingdownto' ),
		'token_empty'            => __( 'Please paste an access token.', 'countingdownto' ),
		'bar_saved'              => __( 'Site-wide bar settings saved.', 'countingdownto' ),
		'bar_invalid'            => __( 'Enter a valid countdown slug to enable the site-wide bar.', 'countingdownto' ),
	);

	if ( ! isset( $messages[ $notice ] ) ) {
		return;
	}

	$type = in_array( $notice, array( 'connect_failed', 'token_invalid', 'token_unverified', 'token_empty', 'connect_state_mismatch', 'connect_expired', 'bar_invalid' ), true ) ? 'error' : 'success';

	printf(
		'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
		esc_attr( $type ),
		esc_html( $messages[ $notice ] )
	);
}

/**
 * Build the connect-start URL (admin-post action).
 *
 * @return string
 */
function countingdownto_connect_start_url(): string {
	return wp_nonce_url( admin_url( 'admin-post.php?action=countingdownto_connect_start' ), 'countingdownto_connect_start' );
}

/**
 * Start the connect flow: mint PKCE pair + state, store pending transient,
 * redirect to Counting Down To consent page.
 */
function countingdownto_handle_connect_start() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	check_admin_referer( 'countingdownto_connect_start' );

	$state    = countingdownto_pkce_verifier();
	$verifier = countingdownto_pkce_verifier();

	set_transient(
		'countingdownto_pending_connect',
		array(
			'state_hash' => hash( 'sha256', $state ),
			'verifier'   => $verifier,
		),
		15 * MINUTE_IN_SECONDS
	);

	$redirect_uri = admin_url( 'admin-post.php' ) . '?action=countingdownto_connect_callback';
	$site         = wp_parse_url( admin_url(), PHP_URL_HOST );
	if ( ! is_string( $site ) || '' === $site ) {
		$site = wp_parse_url( get_home_url(), PHP_URL_HOST );
		if ( ! is_string( $site ) ) {
			$site = '';
		}
	}

	$consent_url = countingdownto_base_url() . '/wp-connect?' . http_build_query(
		array(
			'site'                  => $site,
			'redirect_uri'          => $redirect_uri,
			'state'                 => $state,
			'code_challenge'        => countingdownto_pkce_challenge( $verifier ),
			'code_challenge_method' => 'S256',
		)
	);

	wp_redirect( $consent_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	exit;
}
add_action( 'admin_post_countingdownto_connect_start', 'countingdownto_handle_connect_start' );

/**
 * Handle the connect callback from Counting Down To.
 */
function countingdownto_handle_connect_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	// No nonce check here: this handler receives a cross-site redirect from
	// Counting Down To. The single-use server-side state transient is the CSRF
	// control.

	$pending = get_transient( 'countingdownto_pending_connect' );
	delete_transient( 'countingdownto_pending_connect' );

	if ( ! is_array( $pending ) || empty( $pending['state_hash'] ) || empty( $pending['verifier'] ) ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'connect_expired' ) );
		exit;
	}

	$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'access_denied' === $error ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'connect_cancelled' ) );
		exit;
	}

	$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! hash_equals( (string) $pending['state_hash'], hash( 'sha256', $state ) ) ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'connect_state_mismatch' ) );
		exit;
	}

	$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' === $code ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'connect_failed' ) );
		exit;
	}

	$response = countingdownto_api_post_json(
		'/api/wp/v1/token',
		array(
			'code'          => $code,
			'code_verifier' => (string) $pending['verifier'],
		)
	);

	$status = $response['status'];
	$body   = $response['body'];

	if ( 200 === $status && is_array( $body ) && ! empty( $body['access_token'] ) && is_string( $body['access_token'] ) && 'read' === ( $body['scope'] ?? null ) ) {
		$token = $body['access_token'];

		$site = wp_parse_url( admin_url(), PHP_URL_HOST );
		if ( ! is_string( $site ) || '' === $site ) {
			$site = wp_parse_url( get_home_url(), PHP_URL_HOST );
			if ( ! is_string( $site ) ) {
				$site = '';
			}
		}

		countingdownto_save_connection( $token, 'connect', $site );
		delete_transient( 'countingdownto_countdowns_cache' );
		delete_transient( 'countingdownto_countdowns_stale' );
		delete_transient( 'countingdownto_me_cache' );

		wp_safe_redirect( countingdownto_settings_page_url( 'connected' ) );
		exit;
	}

	wp_safe_redirect( countingdownto_settings_page_url( 'connect_failed' ) );
	exit;
}
add_action( 'admin_post_countingdownto_connect_callback', 'countingdownto_handle_connect_callback' );

/**
 * Save a manually pasted access token after verifying it.
 */
function countingdownto_handle_save_token() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	check_admin_referer( 'countingdownto_save_token' );

	$token = isset( $_POST['countingdownto_token'] ) ? sanitize_text_field( wp_unslash( $_POST['countingdownto_token'] ) ) : '';
	if ( '' === $token ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'token_empty' ) );
		exit;
	}

	$response = countingdownto_api_get( '/api/wp/v1/me', $token );
	$status   = $response['status'];

	if ( 200 === $status ) {
		$site = wp_parse_url( admin_url(), PHP_URL_HOST );
		if ( ! is_string( $site ) || '' === $site ) {
			$site = wp_parse_url( get_home_url(), PHP_URL_HOST );
			if ( ! is_string( $site ) ) {
				$site = '';
			}
		}

		countingdownto_save_connection( $token, 'manual', $site );
		delete_transient( 'countingdownto_countdowns_cache' );
		delete_transient( 'countingdownto_countdowns_stale' );
		delete_transient( 'countingdownto_me_cache' );

		wp_safe_redirect( countingdownto_settings_page_url( 'connected' ) );
		exit;
	}

	if ( 401 === $status ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'token_invalid' ) );
		exit;
	}

	wp_safe_redirect( countingdownto_settings_page_url( 'token_unverified' ) );
	exit;
}
add_action( 'admin_post_countingdownto_save_token', 'countingdownto_handle_save_token' );

/**
 * Disconnect the site.
 */
function countingdownto_handle_disconnect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	check_admin_referer( 'countingdownto_disconnect' );

	countingdownto_delete_connection();

	wp_safe_redirect( countingdownto_settings_page_url( 'disconnected' ) );
	exit;
}
add_action( 'admin_post_countingdownto_disconnect', 'countingdownto_handle_disconnect' );

/**
 * Save site-wide bar settings.
 */
function countingdownto_handle_save_site_wide_bar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this site.', 'countingdownto' ) );
	}

	check_admin_referer( 'countingdownto_save_site_wide_bar' );

	$wanted_enabled = ! empty( $_POST['countingdownto_bar_enabled'] );
	$slug           = isset( $_POST['countingdownto_bar_slug'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['countingdownto_bar_slug'] ) ) : '';
	$position       = isset( $_POST['countingdownto_bar_position'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['countingdownto_bar_position'] ) ) : 'top';

	if ( $wanted_enabled && ( '' === $slug || ! countingdownto_valid_slug( $slug ) ) ) {
		wp_safe_redirect( countingdownto_settings_page_url( 'bar_invalid' ) );
		exit;
	}

	$settings = countingdownto_sanitize_site_wide_bar(
		array(
			'enabled'  => $wanted_enabled,
			'slug'     => $slug,
			'position' => $position,
		)
	);

	update_option( COUNTINGDOWNTO_SITE_WIDE_BAR_OPTION, $settings, false );

	wp_safe_redirect( countingdownto_settings_page_url( 'bar_saved' ) );
	exit;
}
add_action( 'admin_post_countingdownto_save_site_wide_bar', 'countingdownto_handle_save_site_wide_bar' );

/**
 * Whether the first-run admin pointer should still be shown.
 *
 * @return bool
 */
function countingdownto_should_show_pointer(): bool {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	$user_id = get_current_user_id();
	if ( $user_id <= 0 ) {
		return false;
	}

	$dismissed = get_user_meta( $user_id, 'countingdownto_pointer_dismissed', true );
	return '1' !== (string) $dismissed;
}

/**
 * Enqueue the one-time Settings pointer (guideline-11: dismissible, no nag).
 *
 * @param string $hook_suffix Current admin page hook.
 */
function countingdownto_enqueue_admin_pointer( $hook_suffix ) {
	if ( ! countingdownto_should_show_pointer() ) {
		return;
	}

	// Show on the dashboard and plugins list — not on our settings page itself
	// (the empty state there already is the first-run screen).
	$allowed = array( 'index.php', 'plugins.php' );
	if ( ! in_array( $hook_suffix, $allowed, true ) ) {
		return;
	}

	wp_enqueue_style( 'wp-pointer' );
	wp_enqueue_script( 'wp-pointer' );

	$settings_url = admin_url( 'options-general.php?page=counting-down-to' );
	$content      = '<p>' . esc_html__( 'Create and embed countdowns from Settings → CountingDownTo.', 'countingdownto' ) . '</p>';
	$content     .= '<p><a class="button button-primary" href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open settings', 'countingdownto' ) . '</a></p>';

	$script = sprintf(
		'(function($){
			var options = {
				content: %1$s,
				position: { edge: "left", align: "center" },
				close: function() {
					$.post( ajaxurl, {
						action: "countingdownto_dismiss_pointer",
						_ajax_nonce: %2$s
					} );
				}
			};
			var $target = $("#menu-settings");
			if ( ! $target.length ) { return; }
			$target.pointer( options ).pointer( "open" );
		})(jQuery);',
		wp_json_encode( $content ),
		wp_json_encode( wp_create_nonce( 'countingdownto_dismiss_pointer' ) )
	);

	wp_add_inline_script( 'wp-pointer', $script );
}
add_action( 'admin_enqueue_scripts', 'countingdownto_enqueue_admin_pointer' );

/**
 * Persist pointer dismissal per user.
 */
function countingdownto_ajax_dismiss_pointer() {
	check_ajax_referer( 'countingdownto_dismiss_pointer' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( -1, 403 );
	}
	update_user_meta( get_current_user_id(), 'countingdownto_pointer_dismissed', '1' );
	wp_die( 1 );
}
add_action( 'wp_ajax_countingdownto_dismiss_pointer', 'countingdownto_ajax_dismiss_pointer' );
