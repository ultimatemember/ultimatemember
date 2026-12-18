<?php
/**
 * Base class for the upload tests: guest identities, temp files and the download routes.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Files_TestCase
 */
abstract class UM_Files_TestCase extends UM_UnitTestCase {

	/**
	 * Files created by the test, removed in `tear_down()`.
	 *
	 * @var string[]
	 */
	protected $created_paths = array();

	public function set_up() {
		parent::set_up();

		$_SERVER['REMOTE_ADDR']     = '203.0.113.10';
		$_SERVER['HTTP_USER_AGENT'] = 'UM tests browser';
		self::reset_guest_state();
	}

	public function tear_down() {
		$filesystem = UM()->common()->filesystem()::get_wp_filesystem();
		foreach ( array_reverse( $this->created_paths ) as $path ) {
			if ( $filesystem->exists( $path ) ) {
				$filesystem->delete( $path, true );
			}
		}
		$this->created_paths = array();

		unset( $_COOKIE['um_guest_token'] );
		self::reset_guest_state();

		parent::tear_down();
	}

	/**
	 * `um\common\Guest` caches the token of the current request in static properties.
	 */
	protected static function reset_guest_state() {
		$class = new ReflectionClass( 'um\common\Guest' );
		foreach ( array(
			'current_token' => null,
			'regenerated'   => false,
		) as $property => $value ) {
			$prop = $class->getProperty( $property );
			$prop->setAccessible( true );
			$prop->setValue( null, $value );
		}
	}

	/**
	 * Become a not logged-in visitor with a new guest token, as after the first upload. Returns the token.
	 *
	 * The token is created the way the upload handlers do it, then the request is "repeated" with the cookie,
	 * so the next calls read and validate it like a new request would.
	 *
	 * @return string
	 */
	protected function become_new_guest() {
		$this->act_as( 0 );
		unset( $_COOKIE['um_guest_token'] );
		self::reset_guest_state();

		$token = UM()->common()->guest()->get_guest_token( true );
		$this->assertNotEmpty( $token, 'Guest token is created.' );

		return $this->become_guest( $token );
	}

	/**
	 * Continue as the visitor that has the given guest token cookie (a new request).
	 *
	 * @param string $token Guest token.
	 *
	 * @return string
	 */
	protected function become_guest( $token ) {
		$this->act_as( 0 );
		$_COOKIE['um_guest_token'] = $token;
		self::reset_guest_state();

		return $token;
	}

	/**
	 * Put a file into the temp directory of the current visitor/user, as the upload handlers do.
	 *
	 * @param string $name    File name in the temp directory.
	 * @param string $content File content.
	 *
	 * @return array {
	 *     @type string $path      Absolute path.
	 *     @type string $temp_hash Hash that identifies the file (`get_file_by_hash()`).
	 * }
	 */
	protected function put_temp_file( $name = 'test.pdf', $content = '%PDF-1.4 test' ) {
		$dir = UM()->common()->filesystem()->get_user_temp_dir();
		$this->assertNotEmpty( $dir, 'The temp directory of the current visitor exists.' );
		$this->created_paths[] = $dir;

		$path = wp_normalize_path( $dir . DIRECTORY_SEPARATOR . $name );
		$this->assertTrue( UM()->common()->filesystem()::get_wp_filesystem()->put_contents( $path, $content ) );
		$this->created_paths[] = $path;

		return array(
			'path'      => $path,
			'temp_hash' => md5( $name . '_um_uploader_security_salt' ),
		);
	}

	/**
	 * Run a template_redirect route handler.
	 *
	 * @param callable $handler     Route handler.
	 * @param array    $query_vars  Query vars of the request.
	 *
	 * @return array {
	 *     @type bool        $is_404  Whether the handler set the 404.
	 *     @type string|null $context Download context passed to the cache headers (`temp`, `image`, `file`) when
	 *                                the file is served; null if the handler didn't serve a file.
	 * }
	 */
	protected function run_route( callable $handler, array $query_vars ) {
		global $wp_query;

		$wp_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- fresh query of the request.
		foreach ( $query_vars as $var => $value ) {
			set_query_var( $var, $value );
		}

		$served_context = null;
		// The cache headers are sent right before the content and the final `exit`: stop there.
		$stop = static function ( $no_cache, $context ) {
			throw new UM_Test_Stop_Exception( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
		};
		add_filter( 'um_filesystem_no_cache', $stop, PHP_INT_MAX, 2 );

		$previous_handler = null;
		$previous_handler = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- headers can't be sent in CLI.
			static function ( $errno, $errstr, $errfile = '', $errline = 0 ) use ( &$previous_handler ) {
				if ( E_WARNING === $errno && 0 === strpos( $errstr, 'Cannot modify header information' ) ) {
					return true;
				}
				return $previous_handler ? call_user_func( $previous_handler, $errno, $errstr, $errfile, $errline ) : false;
			}
		);

		try {
			$handler();
		} catch ( UM_Test_Stop_Exception $e ) {
			$served_context = $e->getMessage();
		} finally {
			remove_filter( 'um_filesystem_no_cache', $stop, PHP_INT_MAX );
			restore_error_handler();
		}

		return array(
			'is_404'  => $wp_query->is_404(),
			'context' => $served_context,
		);
	}
}
