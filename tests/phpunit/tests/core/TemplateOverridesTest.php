<?php
/**
 * Template overrides (2.15.0): the template files are scanned from the plugin's `templates/` directory (the path
 * was built with a double slash, `UM_PATH . '/templates/'`), and the theme copies are found and compared by
 * version for the "Override templates" status.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_TemplateOverridesTest
 *
 * @group core
 * @covers \um\common\Theme::scan_template_files
 * @covers \um\common\Theme::get_all_templates
 * @covers \um\common\Theme::get_custom_templates_list
 * @covers \um\common\Theme::build_templates_data
 * @covers \um\common\Theme::is_outdated_template_exist
 * @covers \um\common\Theme::get_file_version
 */
class UM_Core_TemplateOverridesTest extends UM_UnitTestCase {

	/**
	 * Temporary directories created by the test.
	 *
	 * @var string[]
	 */
	private $tmp_dirs = array();

	/**
	 * Temporary theme directory used as `get_stylesheet_directory()`.
	 *
	 * @var string
	 */
	private $theme_dir = '';

	public function set_up() {
		parent::set_up();
		UM()->common()->theme()->flush_transient_templates_data();
	}

	public function tear_down() {
		remove_all_filters( 'stylesheet_directory' );
		remove_all_filters( 'um_override_templates_scan_files' );
		UM()->common()->theme()->flush_transient_templates_data();

		foreach ( $this->tmp_dirs as $dir ) {
			$this->remove_dir( $dir );
		}
		$this->tmp_dirs  = array();
		$this->theme_dir = '';

		parent::tear_down();
	}

	public function test_all_core_templates_are_found() {
		$expected = $this->list_files( UM_PATH . 'templates' );
		$this->assertNotEmpty( $expected );

		$all = \um\common\Theme::get_all_templates();
		$this->assertArrayHasKey( 'um', $all );

		$this->assertSame( $expected, $this->normalize( $all['um'] ) );
	}

	public function test_core_templates_are_relative_paths_of_existing_files() {
		$files = $this->normalize( \um\common\Theme::get_all_templates()['um'] );

		foreach ( $files as $file ) {
			$this->assertStringStartsNotWith( '/', $file, $file );
			$this->assertStringNotContainsString( '//', $file, $file );
			$this->assertFileExists( UM_PATH . 'templates/' . $file );
		}

		// Templates in the root and in subdirectories.
		$this->assertContains( 'login.php', $files );
		$this->assertContains( 'profile/posts.php', $files );
		$this->assertNotEmpty( preg_grep( '#^email/.+\.php$#', $files ) );
	}

	/**
	 * @dataProvider data_path_variants
	 *
	 * @param string $suffix Templates directory suffix after the plugin path.
	 */
	public function test_scan_result_does_not_depend_on_slashes( $suffix ) {
		$expected = $this->list_files( UM_PATH . 'templates' );

		$this->assertSame( $expected, $this->normalize( \um\common\Theme::scan_template_files( UM_PATH . $suffix ) ) );
	}

	/**
	 * @return array
	 */
	public function data_path_variants() {
		return array(
			'trailing slash'          => array( 'templates/' ),
			'without trailing slash'  => array( 'templates' ),
			'legacy double slash'     => array( '/templates/' ),
		);
	}

	public function test_scan_nested_directories() {
		$dir = $this->make_tmp_dir();
		$this->put( $dir . '/a.php' );
		$this->put( $dir . '/sub/b.php' );
		$this->put( $dir . '/sub/deep/c.php' );
		wp_mkdir_p( $dir . '/empty' );

		$this->assertSame(
			array( 'a.php', 'sub/b.php', 'sub/deep/c.php' ),
			$this->normalize( \um\common\Theme::scan_template_files( $dir . '/' ) )
		);
	}

	public function test_scan_missing_directory_is_empty() {
		$this->assertSame( array(), \um\common\Theme::scan_template_files( get_temp_dir() . 'um-tests-missing-' . wp_generate_password( 8, false ) . '/' ) );
	}

	public function test_extensions_templates_are_added_by_filter() {
		$dir = $this->make_tmp_dir();
		$this->put( $dir . '/ext.php' );

		add_filter(
			'um_override_templates_scan_files',
			static function ( $scan_files ) use ( $dir ) {
				$scan_files['um-test-extension'] = \um\common\Theme::scan_template_files( $dir . '/' );
				return $scan_files;
			}
		);

		$all = \um\common\Theme::get_all_templates();

		$this->assertSame( array( 'um', 'um-test-extension' ), array_keys( $all ) );
		$this->assertSame( array( 'ext.php' ), $all['um-test-extension'] );
	}

	public function test_theme_overrides_are_found() {
		$this->use_tmp_theme();
		$this->put( $this->theme_dir . '/ultimate-member/templates/login.php', '2.14.0' );
		$this->put( $this->theme_dir . '/ultimate-member/templates/profile/posts.php', '2.14.0' );
		// An exception: looked up in the theme's `ultimate-member/` root.
		$this->put( $this->theme_dir . '/ultimate-member/members-grid.php', '2.11.1' );
		// Email templates aren't listed.
		$this->put( $this->theme_dir . '/ultimate-member/templates/email/approved_email.php', '2.0' );
		// Not a core template.
		$this->put( $this->theme_dir . '/ultimate-member/templates/not-a-core-template.php', '1.0' );

		$list = UM()->common()->theme()->get_custom_templates_list();

		$this->assertEqualSets(
			array(
				array(
					'core'  => UM_PATH . 'templates/login.php',
					'theme' => $this->theme_dir . '/ultimate-member/templates/login.php',
				),
				array(
					'core'  => UM_PATH . 'templates/profile/posts.php',
					'theme' => $this->theme_dir . '/ultimate-member/templates/profile/posts.php',
				),
				array(
					'core'  => UM_PATH . 'templates/members-grid.php',
					'theme' => $this->theme_dir . '/ultimate-member/members-grid.php',
				),
			),
			$list
		);

		foreach ( $list as $files ) {
			$this->assertFileExists( $files['core'] );
			$this->assertStringNotContainsString( '//', $files['core'] );
		}
	}

	public function test_no_theme_overrides() {
		$this->use_tmp_theme();

		$this->assertSame( array(), UM()->common()->theme()->get_custom_templates_list() );
		$this->assertSame( array(), UM()->common()->theme()->build_templates_data() );
		$this->assertFalse( UM()->common()->theme()->is_outdated_template_exist() );
	}

	/**
	 * @dataProvider data_theme_versions
	 *
	 * @param string|null $theme_version Version in the theme copy, null for the core version, '' for none.
	 * @param int         $status_code   Expected status code.
	 * @param bool        $is_outdated   Expected `is_outdated_template_exist()`.
	 */
	public function test_theme_override_status( $theme_version, $status_code, $is_outdated ) {
		$core_version = \um\common\Theme::get_file_version( UM_PATH . 'templates/login.php' );
		$this->assertNotSame( '', $core_version );

		if ( null === $theme_version ) {
			$theme_version = $core_version;
		}

		$this->use_tmp_theme();
		$this->put( $this->theme_dir . '/ultimate-member/templates/login.php', $theme_version );

		$data = UM()->common()->theme()->build_templates_data();

		$this->assertCount( 1, $data );
		$this->assertSame( $core_version, $data[0]['core_version'] );
		$this->assertSame( $theme_version, $data[0]['theme_version'] );
		$this->assertSame( $status_code, $data[0]['status_code'] );
		$this->assertStringEndsWith( 'templates/login.php', $data[0]['core_file'] );
		$this->assertStringNotContainsString( '//', $data[0]['core_file'] );

		$this->assertSame( $is_outdated, UM()->common()->theme()->is_outdated_template_exist() );
	}

	/**
	 * @return array
	 */
	public function data_theme_versions() {
		return array(
			'same version'    => array( null, 1, false ),
			'newer version'   => array( '99.0.0', 1, false ),
			'older version'   => array( '1.0.0', 0, true ),
			'without version' => array( '', 0, true ),
		);
	}

	/**
	 * Lists files under a directory independently of the scanner: relative paths with `/`, sorted.
	 *
	 * @param string $dir Directory.
	 *
	 * @return string[]
	 */
	private function list_files( $dir ) {
		$files    = array();
		$dir      = wp_normalize_path( untrailingslashit( $dir ) );
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$files[] = substr( wp_normalize_path( $file->getPathname() ), strlen( $dir ) + 1 );
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * Normalizes the scanner result: `/` separators, sorted.
	 *
	 * @param string[] $files Relative paths.
	 *
	 * @return string[]
	 */
	private function normalize( $files ) {
		$files = array_map( 'wp_normalize_path', $files );
		sort( $files );
		return $files;
	}

	/**
	 * @return string
	 */
	private function make_tmp_dir() {
		$dir = untrailingslashit( get_temp_dir() ) . '/um-tests-' . wp_generate_password( 8, false, false );
		wp_mkdir_p( $dir );
		$this->tmp_dirs[] = $dir;
		return $dir;
	}

	/**
	 * Makes `get_stylesheet_directory()` return a temporary theme directory.
	 */
	private function use_tmp_theme() {
		$this->theme_dir = $this->make_tmp_dir();
		$theme_dir       = $this->theme_dir;
		add_filter(
			'stylesheet_directory',
			static function () use ( $theme_dir ) {
				return $theme_dir;
			}
		);
	}

	/**
	 * Creates a template file.
	 *
	 * @param string      $path    File path.
	 * @param string|null $version `@version` in the file header; null or '' for no header.
	 */
	private function put( $path, $version = null ) {
		wp_mkdir_p( dirname( $path ) );
		$header = ( null === $version || '' === $version ) ? '' : " * @version {$version}\n";
		file_put_contents( $path, "<?php\n/**\n * Test template.\n{$header} */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * @param string $dir Directory to remove.
	 */
	private function remove_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $iterator as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				unlink( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
