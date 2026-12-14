<?php
/**
 * PHPUnit bootstrap for the "all extensions" suite of Ultimate Member.
 *
 * Loads UM core together with every UM extension found next to it (`<plugins>/um-*`) and the 3rd-party
 * plugins they integrate with, all "active" at once, the same way a site with everything installed runs.
 * Runs locally against your plugins folder: `npm run test:php:extensions` (see CLAUDE.md).
 *
 * - `UM_TESTS_WITHOUT` – comma-separated folder names to leave out (e.g. `woocommerce,um-woocommerce`).
 * - `UM_TESTS_ONLY`    – comma-separated UM extension folder names to load instead of all of them.
 *
 * @package UM\Tests
 */

require_once dirname( __DIR__ ) . '/includes/extension-bootstrap.php';

$um_tests_plugins_dir = getenv( 'UM_TESTS_PLUGINS_DIR' );
if ( ! $um_tests_plugins_dir ) {
	$um_tests_plugins_dir = dirname( __DIR__, 4 );
}

/**
 * 3rd-party plugins UM extensions integrate with or require. Loaded when installed.
 * WooCommerce goes before its extensions, ForumWP/JobBoardWP before theirs, etc.
 */
$um_tests_third_party = array(
	'bbpress/bbpress.php',
	'forumwp/forumwp.php',
	'jobboardwp/jobboardwp.php',
	'mycred/mycred.php',
	'woocommerce/woocommerce.php',
);

$um_tests_only    = um_tests_env_list( 'UM_TESTS_ONLY' );
$um_tests_without = um_tests_env_list( 'UM_TESTS_WITHOUT' );

$um_tests_requires = array();
foreach ( $um_tests_third_party as $um_tests_plugin ) {
	if ( file_exists( $um_tests_plugins_dir . '/' . $um_tests_plugin ) ) {
		$um_tests_requires[] = $um_tests_plugin;
	}
}

$um_tests_extensions = array();
foreach ( (array) glob( $um_tests_plugins_dir . '/um-*/um-*.php' ) as $um_tests_file ) {
	$um_tests_folder = basename( dirname( $um_tests_file ) );
	if ( basename( $um_tests_file, '.php' ) !== $um_tests_folder ) {
		continue; // Only the main file `um-{key}/um-{key}.php`.
	}
	if ( in_array( $um_tests_folder, $um_tests_without, true ) ) {
		continue;
	}
	if ( $um_tests_only && ! in_array( $um_tests_folder, $um_tests_only, true ) ) {
		continue;
	}
	$um_tests_extensions[] = $um_tests_folder . '/' . $um_tests_folder . '.php';
}

if ( ! $um_tests_extensions ) {
	fwrite( STDERR, "No UM extensions found in {$um_tests_plugins_dir}.\n" );
	exit( 1 );
}

/*
 * um_tests_bootstrap_extension() loads one extension under test with optional ones. Here all of them are
 * "under test": the last one is passed as `plugin`, the others as `optional` loaded with `UM_TESTS_WITH=all`.
 */
putenv( 'UM_TESTS_WITH=all' );

um_tests_bootstrap_extension(
	array(
		'plugin'    => array_pop( $um_tests_extensions ),
		'requires'  => $um_tests_requires,
		'optional'  => $um_tests_extensions,
		'polyfills' => dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills',
	)
);
