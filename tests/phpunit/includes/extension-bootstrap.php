<?php
/**
 * Shared PHPUnit bootstrap for Ultimate Member extensions.
 *
 * An extension's `tests/phpunit/bootstrap.php` describes which plugins it needs and calls
 * `um_tests_bootstrap_extension()`. The function loads the WordPress test suite with these plugins
 * "active" the same way a real site has them active:
 *
 * - the `active_plugins` option lists them, so `UM()->dependencies()` checks (`is_um_active()`,
 *   `compare_versions()` incl. the extension folder name, `forumwp_active_check()`, etc.) see the real state;
 * - the plugin files are loaded on `muplugins_loaded`, so the extension boots on `plugins_loaded`
 *   exactly as in production;
 * - activation hooks run once per run (UM core setup, then each plugin's `activate_{plugin}` action),
 *   so custom tables, default settings and roles exist before the first test.
 *
 * Dependency scenarios are switched without changing the code, by environment variables:
 *
 * - `UM_TESTS_WITH`    – comma-separated optional plugins to load as well (folder names, e.g.
 *                        `um-notifications`), or `all` for every optional plugin of the extension.
 * - `UM_TESTS_WITHOUT` – comma-separated required plugins to leave out (e.g. `forumwp`), to test how
 *                        the extension behaves when a dependency is missing.
 *
 * Tests read the scenario with `UM_Extension_UnitTestCase::require_plugins()` /
 * `require_plugins_inactive()` and are skipped when the scenario doesn't match.
 *
 * @package UM\Tests
 */

if ( ! function_exists( 'um_tests_bootstrap_extension' ) ) {
	/**
	 * Load the WordPress test suite with Ultimate Member, the extension and its dependencies.
	 *
	 * @param array $args {
	 *     @type string   $plugin    Extension under test, plugin basename (e.g. `um-reviews/um-reviews.php`).
	 *     @type string[] $requires  Plugins the extension can't work without besides Ultimate Member
	 *                               (e.g. `forumwp/forumwp.php`). Loaded unless listed in `UM_TESTS_WITHOUT`.
	 *     @type string[] $optional  Plugins the extension integrates with (e.g. `um-notifications/um-notifications.php`).
	 *                               Loaded only when listed in `UM_TESTS_WITH`.
	 *     @type string   $polyfills Path to the Yoast PHPUnit Polyfills of the extension's test toolchain.
	 * }
	 */
	function um_tests_bootstrap_extension( array $args ) {
		$args = array_merge(
			array(
				'plugin'    => '',
				'requires'  => array(),
				'optional'  => array(),
				'polyfills' => '',
			),
			$args
		);

		$wp_tests_dir = getenv( 'WP_TESTS_DIR' );
		if ( ! $wp_tests_dir ) {
			$wp_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
		}
		if ( ! file_exists( $wp_tests_dir . '/includes/functions.php' ) ) {
			fwrite( STDERR, "Could not find the WordPress test library in {$wp_tests_dir}.\nRun the tests through wp-env: npm run test:php.\n" );
			exit( 1 );
		}

		if ( ! $args['polyfills'] || ! file_exists( $args['polyfills'] . '/phpunitpolyfills-autoload.php' ) ) {
			fwrite( STDERR, "Yoast PHPUnit Polyfills are missing. Run: npm run test:php:setup\n" );
			exit( 1 );
		}
		define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $args['polyfills'] );

		$plugins = um_tests_resolve_scenario( $args );

		/*
		 * The plugins directory is known only after WordPress is loaded, while the list is needed before.
		 * This file is `<plugins>/ultimate-member/tests/phpunit/includes/extension-bootstrap.php`, so the plugins
		 * directory is 4 levels up. Override with `UM_TESTS_PLUGINS_DIR` for another layout.
		 */
		$plugins_dir = getenv( 'UM_TESTS_PLUGINS_DIR' );
		if ( ! $plugins_dir ) {
			$plugins_dir = dirname( __DIR__, 4 );
		}
		$plugins_dir = rtrim( $plugins_dir, '/\\' );

		$missing = array();
		foreach ( $plugins as $plugin ) {
			if ( ! file_exists( $plugins_dir . '/' . $plugin ) ) {
				$missing[] = $plugin;
			}
		}
		if ( $missing ) {
			fwrite( STDERR, 'Plugins required by the tests scenario are not installed in ' . $plugins_dir . ': ' . implode( ', ', $missing ) . "\nMap them in .wp-env.tests.json (see tests/phpunit/README.md).\n" );
			exit( 1 );
		}

		define( 'UM_TESTS_EXTENSION', $args['plugin'] );
		define( 'UM_TESTS_LOADED_PLUGINS', $plugins );

		// Dependency checks of UM core and extensions read the `active_plugins` option.
		$GLOBALS['wp_tests_options']['active_plugins'] = $plugins;

		require_once $wp_tests_dir . '/includes/functions.php';

		tests_add_filter(
			'muplugins_loaded',
			static function () use ( $plugins, $plugins_dir ) {
				foreach ( $plugins as $plugin ) {
					require_once $plugins_dir . '/' . $plugin;
				}
			}
		);

		require $wp_tests_dir . '/includes/bootstrap.php';

		um_tests_activate_plugins( $plugins );

		require_once __DIR__ . '/class-um-unittestcase.php';
		require_once __DIR__ . '/class-um-test-dummy-users.php';
		require_once __DIR__ . '/class-um-extension-unittestcase.php';
	}
}

if ( ! function_exists( 'um_tests_resolve_scenario' ) ) {
	/**
	 * Build the ordered list of plugins to load: required 3rd-party plugins, Ultimate Member,
	 * optional plugins, the extension under test.
	 *
	 * @param array $args See um_tests_bootstrap_extension().
	 *
	 * @return string[] Plugin basenames.
	 */
	function um_tests_resolve_scenario( array $args ) {
		$with    = um_tests_env_list( 'UM_TESTS_WITH' );
		$without = um_tests_env_list( 'UM_TESTS_WITHOUT' );

		$plugins = array();
		foreach ( (array) $args['requires'] as $plugin ) {
			if ( ! in_array( dirname( $plugin ), $without, true ) ) {
				$plugins[] = $plugin;
			}
		}

		$plugins[] = 'ultimate-member/ultimate-member.php';

		foreach ( (array) $args['optional'] as $plugin ) {
			if ( in_array( 'all', $with, true ) || in_array( dirname( $plugin ), $with, true ) ) {
				$plugins[] = $plugin;
			}
		}

		$plugins[] = $args['plugin'];

		return array_values( array_unique( $plugins ) );
	}
}

if ( ! function_exists( 'um_tests_env_list' ) ) {
	/**
	 * Read a comma-separated list from an environment variable.
	 *
	 * @param string $name Variable name.
	 *
	 * @return string[]
	 */
	function um_tests_env_list( $name ) {
		$value = getenv( $name );
		if ( ! $value ) {
			return array();
		}

		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
	}
}

if ( ! function_exists( 'um_tests_activate_plugins' ) ) {
	/**
	 * Emulate the activation of the loaded plugins once per run, outside of the test transactions.
	 *
	 * Ultimate Member is set up the same way as in its own bootstrap. Other plugins (3rd-party ones and
	 * extensions) run their `activate_{plugin}` action, the one `register_activation_hook()` uses.
	 *
	 * @param string[] $plugins Plugin basenames in the loading order.
	 */
	function um_tests_activate_plugins( array $plugins ) {
		foreach ( $plugins as $plugin ) {
			if ( 'ultimate-member/ultimate-member.php' === $plugin ) {
				UM()->setup()->run_setup();
				continue;
			}

			/** This action is documented in wp-admin/includes/plugin.php */
			do_action( "activate_{$plugin}", false );
		}

		// Options are read once in the constructor; reload them after the setup wrote the defaults.
		UM()->classes['options'] = new um\core\Options();
		// Built-in fields depend on the settings (see the core bootstrap). Build them again with the defaults.
		UM()->builtin()->set_core_fields();
		UM()->builtin()->set_predefined_fields();
		UM()->builtin()->set_custom_fields();
		UM()->builtin()->set_blacklist_fields();
	}
}
