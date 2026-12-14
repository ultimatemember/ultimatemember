<?php
/**
 * Base test case for Ultimate Member extensions.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Extension_UnitTestCase
 *
 * Adds the dependency scenario helpers to `UM_UnitTestCase`. The scenario (which plugins are loaded)
 * is set once per run by `um_tests_bootstrap_extension()`, see `UM_TESTS_WITH` / `UM_TESTS_WITHOUT`.
 */
abstract class UM_Extension_UnitTestCase extends UM_UnitTestCase {

	/**
	 * Whether a plugin is loaded (and "active") in the current scenario.
	 *
	 * @param string $plugin Plugin folder name (e.g. `um-notifications`) or basename.
	 *
	 * @return bool
	 */
	protected static function is_plugin_loaded( $plugin ) {
		foreach ( (array) UM_TESTS_LOADED_PLUGINS as $loaded ) {
			if ( $loaded === $plugin || dirname( $loaded ) === $plugin ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Skip the test unless all the plugins are loaded in the current scenario.
	 *
	 * @param string ...$plugins Plugin folder names or basenames.
	 */
	protected function require_plugins( ...$plugins ) {
		foreach ( $plugins as $plugin ) {
			if ( ! self::is_plugin_loaded( $plugin ) ) {
				$this->markTestSkipped( "Requires {$plugin}: run with UM_TESTS_WITH={$plugin}." );
			}
		}
	}

	/**
	 * Skip the test unless none of the plugins is loaded in the current scenario.
	 *
	 * @param string ...$plugins Plugin folder names or basenames.
	 */
	protected function require_plugins_inactive( ...$plugins ) {
		foreach ( $plugins as $plugin ) {
			if ( self::is_plugin_loaded( $plugin ) ) {
				$this->markTestSkipped( "Requires {$plugin} to be inactive: run without it in UM_TESTS_WITH / with it in UM_TESTS_WITHOUT." );
			}
		}
	}

	/**
	 * Read a plugin header of the extension under test (e.g. `Version`, `UM version`).
	 *
	 * @param string $header Header name as written in the main plugin file.
	 *
	 * @return string
	 */
	protected function get_extension_header( $header ) {
		$data = get_file_data( WP_PLUGIN_DIR . '/' . UM_TESTS_EXTENSION, array( 'value' => $header ) );

		return trim( $data['value'] );
	}
}
