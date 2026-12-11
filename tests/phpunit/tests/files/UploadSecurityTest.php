<?php
/**
 * Upload protection check (2.15.0): Site Health test, admin notices and the `.htaccess` action.
 *
 * The check writes synthetic test files into the UM upload directory, requests them anonymously and
 * classifies the responses. The HTTP layer is simulated here with `pre_http_request`: the "server" maps the
 * requested URL to the file in the uploads directory and serves it, or denies it.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_UploadSecurityTest
 *
 * @group files
 * @group security
 * @covers \um\common\Upload_Security
 * @covers \um\admin\core\Admin_Notices::upload_security
 */
class UM_Files_UploadSecurityTest extends UM_Files_TestCase {

	/**
	 * Simulated server: `serve` (everything public), `deny_um` (UM directory denied), `deny_all`, `error`.
	 *
	 * @var string
	 */
	private $server = 'serve';

	/**
	 * @var bool|null
	 */
	private $previous_is_apache;

	/**
	 * @var string|null Original content of the UM uploads .htaccess, null if there was none.
	 */
	private $htaccess_backup;

	public function set_up() {
		parent::set_up();

		global $is_apache;
		$this->previous_is_apache = $is_apache;

		$htaccess              = $this->htaccess_path();
		$this->htaccess_backup = file_exists( $htaccess ) ? file_get_contents( $htaccess ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		delete_option( \um\common\Upload_Security::OPTION );
		delete_transient( \um\common\Upload_Security::LOCK );
		delete_option( 'um_hidden_admin_notices' );
		add_filter( 'pre_http_request', array( $this, 'simulated_server' ), 10, 3 );
	}

	public function tear_down() {
		global $is_apache;
		$is_apache = $this->previous_is_apache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$htaccess = $this->htaccess_path();
		if ( null === $this->htaccess_backup ) {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		} else {
			file_put_contents( $htaccess, $this->htaccess_backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		remove_filter( 'pre_http_request', array( $this, 'simulated_server' ), 10 );

		parent::tear_down();
	}

	/**
	 * @return string
	 */
	private function htaccess_path() {
		return wp_normalize_path( UM()->common()->filesystem()->get_basedir() . '/.htaccess' );
	}

	/**
	 * `pre_http_request` filter: answer the probe requests like a web server would.
	 *
	 * @param false|array $pre  Preempted response.
	 * @param array       $args Request arguments.
	 * @param string      $url  Request URL.
	 *
	 * @return array|WP_Error
	 */
	public function simulated_server( $pre, $args, $url ) {
		if ( 'error' === $this->server ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}

		$uploads = wp_upload_dir();
		$path    = str_replace( $uploads['baseurl'], $uploads['basedir'], $url );
		$is_um   = 0 === strpos( wp_normalize_path( $path ), wp_normalize_path( UM()->common()->filesystem()->get_basedir() ) );

		if ( 'deny_all' === $this->server || ( 'deny_um' === $this->server && $is_um ) || ! file_exists( $path ) ) {
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => file_exists( $path ) ? 403 : 404,
					'message' => '',
				),
				'cookies'  => array(),
			);
		}

		return array(
			'headers'  => array(),
			'body'     => file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * @dataProvider data_classify_response
	 *
	 * @param array|string $response HTTP response: [code, body], or `error`.
	 * @param string       $state    Expected state.
	 * @param string       $reason   Expected reason.
	 */
	public function test_classify_response( $response, $state, $reason ) {
		$marker = 'um-access-check:marker';
		if ( 'error' === $response ) {
			$response = new WP_Error( 'http_request_failed', 'timeout' );
		} else {
			$response = array(
				'body'     => str_replace( '{marker}', $marker, $response[1] ),
				'response' => array( 'code' => $response[0] ),
			);
		}

		$result = \um\common\Upload_Security::classify_response( $response, $marker );

		$this->assertSame( $state, $result['state'] );
		$this->assertSame( $reason, $result['reason'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_classify_response() {
		return array(
			'content served'                  => array( array( 200, '{marker}' ), 'exposed', 'content_received' ),
			'content in an error page'        => array( array( 403, 'Forbidden {marker}' ), 'exposed', 'content_received' ),
			'forbidden'                       => array( array( 403, '' ), 'blocked', 'access_denied' ),
			'not found'                       => array( array( 404, 'Not found' ), 'blocked', 'access_denied' ),
			'200 without the content'         => array( array( 200, '<html>login</html>' ), 'unknown', 'unexpected_response' ),
			'redirect'                        => array( array( 302, '' ), 'unknown', 'unexpected_response' ),
			'HTTP error is never "protected"' => array( 'error', 'unknown', 'request_failed' ),
		);
	}

	/**
	 * @dataProvider data_run
	 *
	 * @param string $server Simulated server.
	 * @param string $state  Expected state.
	 * @param string $reason Expected reason.
	 */
	public function test_run( $server, $state, $reason ) {
		$this->server = $server;

		$result = UM()->common()->upload_security()->run();

		$this->assertSame( $state, $result['state'] );
		$this->assertSame( $reason, $result['reason'] );
		$this->assertSame( $result, get_option( \um\common\Upload_Security::OPTION ), 'Stored for notices and Site Health.' );
		$this->assertSame( array(), $this->leftover_probe_files(), 'Test files are removed.' );
	}

	/**
	 * @return array[]
	 */
	public static function data_run() {
		return array(
			'uploads served directly'           => array( 'serve', 'exposed', 'content_received' ),
			'UM directory denied'               => array( 'deny_um', 'blocked', 'access_denied' ),
			'everything denied (control fails)' => array( 'deny_all', 'unknown', 'control_failed' ),
			'loopback request fails'            => array( 'error', 'unknown', 'request_failed' ),
		);
	}

	/**
	 * @return string[]
	 */
	private function leftover_probe_files() {
		$uploads = wp_upload_dir();
		$found   = array();
		$items   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads['basedir'], FilesystemIterator::SKIP_DOTS ) );
		foreach ( $items as $item ) {
			if ( 0 === strpos( $item->getFilename(), 'um-access-check-' ) ) {
				$found[] = $item->getPathname();
			}
		}
		return $found;
	}

	/**
	 * "Check upload protection again" right after a check must run a new check: the lock only prevents
	 * overlapping checks, it's released when the check is done.
	 */
	public function test_check_again_after_a_finished_check_runs_a_new_check() {
		$this->server = 'serve';
		$this->assertSame( 'exposed', UM()->common()->upload_security()->run()['state'] );

		// The admin blocks direct access in the server configuration and checks again.
		$this->server = 'deny_um';

		$this->assertSame( 'blocked', UM()->common()->upload_security()->run()['state'] );
		$this->assertFalse( get_transient( \um\common\Upload_Security::LOCK ) );
	}

	public function test_run_returns_the_cached_result_while_locked() {
		$this->server = 'serve';
		$first        = UM()->common()->upload_security()->run();

		$this->server = 'deny_um';
		set_transient( \um\common\Upload_Security::LOCK, 1, MINUTE_IN_SECONDS );

		$this->assertSame( $first, UM()->common()->upload_security()->run() );
	}

	/**
	 * @return array Notices created by `Admin_Notices::upload_security()` for the stored result.
	 */
	private function upload_notices() {
		$this->act_as( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$notices = new \um\admin\core\Admin_Notices();
		$notices->upload_security();

		return array_intersect_key(
			(array) $notices->get_admin_notices(),
			array_flip( array( 'um_upload_security_exposed', 'um_upload_security_unknown' ) )
		);
	}

	/**
	 * @dataProvider data_notice
	 *
	 * @param string $server        Simulated server.
	 * @param bool   $apache        Whether the server is Apache.
	 * @param string $key           Expected notice key, empty for none.
	 * @param bool   $dismissible   Expected dismissible.
	 * @param bool   $htaccess_link Whether the notice links to the one-click .htaccess fix.
	 */
	public function test_notice( $server, $apache, $key, $dismissible, $htaccess_link ) {
		global $is_apache;
		$is_apache    = $apache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->server = $server;
		UM()->common()->upload_security()->run();

		$notices = $this->upload_notices();

		if ( '' === $key ) {
			$this->assertSame( array(), $notices );
			return;
		}

		$this->assertSame( array( $key ), array_keys( $notices ) );
		$this->assertSame( $dismissible, (bool) $notices[ $key ]['dismissible'], 'dismissible' );
		$has_link = false !== strpos( $notices[ $key ]['message'], 'um_set_htaccess_rule' );
		$this->assertSame( $htaccess_link, $has_link, '.htaccess link' );
	}

	/**
	 * @return array[]
	 */
	public static function data_notice() {
		return array(
			'Apache, open: one-click fix, not dismissible' => array( 'serve', true, 'um_upload_security_exposed', false, true ),
			'nginx, open: dismissible'                     => array( 'serve', false, 'um_upload_security_exposed', true, false ),
			'cannot verify: dismissible warning'           => array( 'error', true, 'um_upload_security_unknown', true, false ),
			'protected: no notice'                         => array( 'deny_um', true, '', false, false ),
		);
	}

	public function test_dismissed_notice_doesnt_hide_the_other_state_and_resets_when_protected() {
		global $is_apache;
		$is_apache = false; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->server = 'serve';
		UM()->common()->upload_security()->run();
		update_option( 'um_hidden_admin_notices', array( 'um_upload_security_exposed' ) );

		$this->server = 'error';
		UM()->common()->upload_security()->run();
		$this->assertArrayHasKey( 'um_upload_security_unknown', $this->upload_notices(), '"Could not verify" is shown.' );

		$this->server = 'deny_um';
		UM()->common()->upload_security()->run();
		$this->upload_notices();
		$this->assertSame( array(), array_values( (array) get_option( 'um_hidden_admin_notices' ) ), 'Dismissals are reset once protected.' );
	}

	public function test_htaccess_action_adds_the_deny_rule_and_rechecks() {
		global $is_apache;
		$is_apache = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->act_as( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->server = 'serve';
		// The simulated Apache applies the rule once it's in the .htaccess file.
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				$this->server = file_exists( $this->htaccess_path() ) && false !== strpos( file_get_contents( $this->htaccess_path() ), 'deny from all' ) ? 'deny_um' : 'serve'; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				return $pre;
			},
			5
		);

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'set_htaccess_rule' );
		$location             = $this->capture_redirect(
			static function () {
				UM()->common()->upload_security()->set_htaccess_rule();
			}
		);

		$this->assertStringEndsWith( 'site-health.php', $location );
		$this->assertStringContainsString( 'deny from all', file_get_contents( $this->htaccess_path() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$result = UM()->common()->upload_security()->get_result();
		$this->assertSame( 'blocked', $result['state'] );
		$this->assertTrue( $result['htaccess_rule'] );
	}

	public function test_htaccess_action_requires_manage_options() {
		global $is_apache;
		$is_apache = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->act_as( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'set_htaccess_rule' );

		$this->expectException( WPDieException::class );
		UM()->common()->upload_security()->set_htaccess_rule();
	}
}
