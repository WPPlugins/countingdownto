<?php
/**
 * Uninstall handler for Counting Down To.
 *
 * @package CountingDownTo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Delete stored connection, site-wide bar settings, connection-related transients, and pointer dismissals.
delete_option( 'countingdownto_connection' );
delete_option( 'countingdownto_site_wide_bar' );
delete_transient( 'countingdownto_countdowns_cache' );
delete_transient( 'countingdownto_countdowns_stale' );
delete_transient( 'countingdownto_pending_connect' );
delete_transient( 'countingdownto_me_cache' );
delete_metadata( 'user', 0, 'countingdownto_pointer_dismissed', '', true );

// Current-site scope only. Multisite full-sweep is a pre-listing consideration, Phase 8.
