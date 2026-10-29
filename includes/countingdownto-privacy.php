<?php
/**
 * Privacy & data disclosures for Counting Down To.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Suggested privacy-policy HTML for wp_add_privacy_policy_content().
 *
 * Contingent on the cookieless fixed-date /w4 embed guarantee (Phase 1b).
 *
 * @return string
 */
function countingdownto_privacy_policy_content(): string {
	$base = trailingslashit( countingdownto_base_url() ) . 'privacy-policy';

	return '<p>' . __(
		'This site embeds countdown timers hosted by CountingDownTo (countingdownto.com) via an iframe. Loading an embed (including a site-wide bar) makes a request from the visitor\'s browser to countingdownto.com, which typically receives the visitor\'s IP address, User-Agent, and the referring page URL (iframes use referrerpolicy="no-referrer-when-downgrade", so the referrer is sent on normal HTTPS pages). Fixed-date countdown embeds do not set cookies on visitors; that does not mean the request is anonymous. Evergreen (rolling) countdowns may set a partitioned cookie named vid on countingdownto.com (not on this site) for about 180 days, so the rolling timer continues across visits.',
		'countingdownto'
	) . '</p>'
	. '<p>' . __(
		'When a site administrator connects a CountingDownTo account, this plugin stores a read-only access token on the WordPress site so the block editor can list that account\'s countdowns. The token is never exposed to site visitors. Uninstalling the plugin deletes the stored token; countdowns themselves remain in the CountingDownTo account.',
		'countingdownto'
	) . '</p>'
	. '<p>' . sprintf(
		/* translators: %s: privacy policy URL */
		__( 'CountingDownTo\'s own privacy policy: <a href="%1$s" target="_blank" rel="noopener">%1$s</a>.', 'countingdownto' ),
		esc_url( $base )
	) . '</p>';
}

/**
 * Register suggested text with the WP privacy policy tool.
 */
function countingdownto_register_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	wp_add_privacy_policy_content(
		__( 'CountingDownTo', 'countingdownto' ),
		wp_kses_post( countingdownto_privacy_policy_content() )
	);
}
add_action( 'admin_init', 'countingdownto_register_privacy_policy_content' );

/**
 * Render the Privacy & data settings card.
 *
 * @param string $base_url Base Counting Down To URL.
 */
function countingdownto_render_privacy_section( string $base_url ) {
	echo '<h2>' . esc_html__( 'Privacy & data', 'countingdownto' ) . '</h2>';
	echo '<p>' . esc_html__(
		'This plugin does not add tracking scripts or client-side telemetry. Functional requests may include a disclosed src=wp parameter so CountingDownTo can attribute WordPress-originated editor opens and upgrades.',
		'countingdownto'
	) . '</p>';

	echo '<ul style="list-style:disc;margin-left:1.5em;">';
	printf(
		'<li>%s</li>',
		esc_html__(
			'Front-end embeds: visitors load an iframe from countingdownto.com (/w4/:slug). That request can include IP, User-Agent, and page referrer (referrerpolicy=no-referrer-when-downgrade). Fixed-date embeds set no cookies, but are not anonymous network requests.',
			'countingdownto'
		)
	);
	printf(
		'<li>%s</li>',
		esc_html__(
			'oEmbed: when a countdown URL is pasted into the editor, WordPress may fetch oEmbed JSON from countingdownto.com.',
			'countingdownto'
		)
	);
	printf(
		'<li>%s</li>',
		esc_html__(
			'Connected account: server-side API calls to /api/wp/v1/* use the stored read-only token (never sent to browsers).',
			'countingdownto'
		)
	);
	printf(
		'<li>%s</li>',
		esc_html__(
			'Create / connect handoffs open countingdownto.com with src=wp plus timezone, locale, and site host.',
			'countingdownto'
		)
	);
	echo '</ul>';

	printf(
		'<p><a href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
		esc_url( trailingslashit( $base_url ) . 'privacy-policy' ),
		esc_html__( 'CountingDownTo privacy policy ↗', 'countingdownto' )
	);

	echo '<p class="description">' . esc_html__(
		'Uninstalling deletes the stored access token. Your countdowns live in your CountingDownTo account and are never deleted by this plugin.',
		'countingdownto'
	) . '</p>';
}
