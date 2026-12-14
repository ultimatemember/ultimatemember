<?php
/**
 * All installed UM extensions work with this core version and with each other when active together.
 *
 * - every extension is known to core (`ext_required_version`) and its version satisfies it;
 * - the "UM version" header doesn't require a newer core;
 * - every extension passes its own dependency check and boots (an extension defines its
 *   `{prefix}_dependencies()` admin notice callback only when the check fails);
 * - the "UM Cross Extensions" header lists existing extensions only.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Extensions_CompatibilityTest
 *
 * @group extensions
 */
class UM_Extensions_CompatibilityTest extends UM_Extension_UnitTestCase {

	/**
	 * Main file headers of the loaded UM extensions.
	 *
	 * @return array[] Keyed by the extension folder name.
	 */
	public function data_extensions() {
		$data = array();
		foreach ( (array) UM_TESTS_LOADED_PLUGINS as $plugin ) {
			$folder = dirname( $plugin );
			if ( 0 !== strpos( $folder, 'um-' ) ) {
				continue;
			}

			$headers = get_file_data(
				WP_PLUGIN_DIR . '/' . $plugin,
				array(
					'name'       => 'Plugin Name',
					'version'    => 'Version',
					'um_version' => 'UM version',
					'cross'      => 'UM Cross Extensions',
				)
			);

			$data[ $folder ] = array( $plugin, substr( $folder, 3 ), $headers );
		}

		return $data;
	}

	/**
	 * @dataProvider data_extensions
	 *
	 * @param string $plugin  Plugin basename.
	 * @param string $key     Extension key in `ext_required_version`.
	 * @param array  $headers Plugin headers.
	 */
	public function test_extension_is_compatible_with_core( $plugin, $key, $headers ) {
		$this->assertArrayHasKey( $key, UM()->dependencies()->ext_required_version, "{$plugin} is unknown to core: add it to ext_required_version." );
		$this->assertNotSame( '', $headers['version'], "{$plugin} has no Version header." );
		$this->assertNotSame( '', $headers['um_version'], "{$plugin} has no \"UM version\" header." );

		$result = UM()->dependencies()->compare_versions( $headers['um_version'], $headers['version'], $key, $headers['name'] );
		$this->assertTrue( $result, is_string( $result ) ? wp_strip_all_tags( $result ) : '' );
	}

	/**
	 * The "UM version" header (shown on wp-admin > Plugins and in the docs) and the `UM_*_REQUIRES`
	 * constant (used by the dependency check) must name the same core version.
	 *
	 * @dataProvider data_extensions
	 *
	 * @param string $plugin  Plugin basename.
	 * @param string $key     Extension key in `ext_required_version`.
	 * @param array  $headers Plugin headers.
	 */
	public function test_um_version_header_matches_requires_constant( $plugin, $key, $headers ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$source = file_get_contents( WP_PLUGIN_DIR . '/' . $plugin );
		if ( ! preg_match( "/define\(\s*'(UM_[A-Z0-9_]+_REQUIRES)'\s*,\s*'([^']+)'/", $source, $matches ) ) {
			$this->markTestSkipped( "{$plugin} has no UM_*_REQUIRES constant." );
		}

		$this->assertSame( $matches[2], $headers['um_version'], "{$plugin}: \"UM version\" header differs from {$matches[1]}." );
	}

	/**
	 * @dataProvider data_extensions
	 *
	 * @param string $plugin  Plugin basename.
	 * @param string $key     Extension key in `ext_required_version`.
	 * @param array  $headers Plugin headers.
	 */
	public function test_extension_is_booted( $plugin, $key, $headers ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$source = file_get_contents( WP_PLUGIN_DIR . '/' . $plugin );
		preg_match_all( '/function\s+(\w+(?<!_check)_dependencies)\s*\(/', $source, $matches );

		$this->assertNotEmpty( $matches[1], "{$plugin} has no dependencies notice callback to check." );
		foreach ( $matches[1] as $callback ) {
			$this->assertFalse( function_exists( $callback ), "{$plugin} didn't pass its dependency check: {$callback}() is defined." );
		}
	}

	/**
	 * @dataProvider data_extensions
	 *
	 * @param string $plugin  Plugin basename.
	 * @param string $key     Extension key in `ext_required_version`.
	 * @param array  $headers Plugin headers.
	 */
	public function test_cross_extensions_header_lists_known_extensions( $plugin, $key, $headers ) {
		if ( '' === $headers['cross'] ) {
			$this->assertSame( '', $headers['cross'] );
			return;
		}

		foreach ( array_map( 'trim', explode( ',', $headers['cross'] ) ) as $cross ) {
			$this->assertMatchesRegularExpression( '/^um-[a-z0-9-]+$/', $cross, "{$plugin}: \"UM Cross Extensions\" must list folder names only." );
			$this->assertArrayHasKey( substr( $cross, 3 ), UM()->dependencies()->ext_required_version, "{$plugin}: unknown extension \"{$cross}\" in \"UM Cross Extensions\"." );
		}
	}
}
