<?php
/**
 * PHPUnit bootstrap file
 *
 * @package gravityformsvalidationalerts
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = dirname( dirname( __FILE__ ) ) . '/tmp/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find $_tests_dir/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
	$plugin_dir = dirname( dirname( __FILE__ ) );

	if ( ! class_exists( 'GFForms' ) ) {
		require_once $plugin_dir . '/tmp/wordpress/wp-content/plugins/gravityforms/gravityforms.php';
		GFForms::include_addon_framework();
	}

	require dirname( dirname( __FILE__ ) ) . '/validationalerts.php';
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';
