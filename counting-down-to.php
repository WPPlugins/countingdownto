<?php
/**
 * Plugin Name:       CountingDownTo
 * Description:       Embeds CountingDownTo countdowns via a block/shortcode.
 * Version:           0.2.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       countingdownto
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin basename, used for action/filter hooks that depend on the plugin's
 * directory name (e.g. plugin_action_links_<basename>).
 */
define( 'COUNTINGDOWNTO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

define( 'COUNTINGDOWNTO_VERSION', '0.2.3' );

require_once __DIR__ . '/includes/countingdownto-base-url.php';
require_once __DIR__ . '/includes/countingdownto-slug.php';
require_once __DIR__ . '/includes/countingdownto-render.php';
require_once __DIR__ . '/includes/countingdownto-connection.php';
require_once __DIR__ . '/includes/countingdownto-site-wide-bar.php';
require_once __DIR__ . '/includes/countingdownto-diagnostics.php';
require_once __DIR__ . '/includes/countingdownto-privacy.php';
require_once __DIR__ . '/includes/countingdownto-patterns.php';
require_once __DIR__ . '/includes/countingdownto-admin.php';
require_once __DIR__ . '/includes/countingdownto-rest.php';

/**
 * Register the countdown block.
 */
function countingdownto_register_block() {
	register_block_type( __DIR__ . '/build/countdown' );
}
add_action( 'init', 'countingdownto_register_block' );

/**
 * Expose countingdownto_base_url() and WP site context to the block editor script.
 */
function countingdownto_enqueue_block_editor_assets() {
	$timezone = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '';
	if ( ! is_string( $timezone ) || '' === $timezone ) {
		$timezone = 'UTC';
	}

	$site = wp_parse_url( admin_url(), PHP_URL_HOST );
	if ( ! is_string( $site ) || '' === $site ) {
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $site ) ) {
			$site = '';
		}
	}

	wp_add_inline_script(
		'countingdownto-countdown-editor-script',
		'window.countingdowntoBlockData = ' . wp_json_encode(
			array(
				'baseUrl'       => countingdownto_base_url(),
				'timezone'      => $timezone,
				'locale'        => get_locale(),
				'site'          => $site,
				'proPriceLabel' => __( '$28/mo', 'countingdownto' ),
				'settingsUrl'   => admin_url( 'options-general.php?page=counting-down-to' ),
			)
		) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'countingdownto_enqueue_block_editor_assets' );
