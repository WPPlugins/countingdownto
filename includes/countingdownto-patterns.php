<?php
/**
 * Block patterns for Counting Down To.
 *
 * @package CountingDownTo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register pattern category + two starter patterns.
 */
function countingdownto_register_block_patterns() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}

	if ( function_exists( 'register_block_pattern_category' ) ) {
		register_block_pattern_category(
			'counting-down-to',
			array(
				'label' => __( 'CountingDownTo', 'countingdownto' ),
			)
		);
	}

	// Event-style in-content embed (empty slug → placeholder until the user pastes/creates).
	register_block_pattern(
		'countingdownto/event-countdown',
		array(
			'title'       => __( 'Event countdown', 'countingdownto' ),
			'description' => __( 'A wide countdown embed for event pages.', 'countingdownto' ),
			'categories'  => array( 'counting-down-to' ),
			'content'     => '<!-- wp:countingdownto/countdown {"aspectRatio":"16/7","align":"wide","label":"Event countdown"} /-->',
		)
	);

	// Compact sale / urgency strip.
	register_block_pattern(
		'countingdownto/sale-urgency',
		array(
			'title'       => __( 'Sale urgency countdown', 'countingdownto' ),
			'description' => __( 'A compact countdown for sale or launch urgency.', 'countingdownto' ),
			'categories'  => array( 'counting-down-to' ),
			'content'     => '<!-- wp:countingdownto/countdown {"aspectRatio":"16/4","align":"full","label":"Sale countdown"} /-->',
		)
	);
}
add_action( 'init', 'countingdownto_register_block_patterns' );
