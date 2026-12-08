<?php
/**
 * Guest tokens (2.15.0): identity of a not logged-in visitor for temp uploads.
 *
 * - Created lazily, only by the upload handlers (`get_guest_token( true )`), so page views of guests get
 *   no cookie and no DB row and full-page caching keeps working.
 * - Bound to the IP address and the User-Agent of the visitor; a stolen cookie isn't accepted from another
 *   browser or address.
 * - Guest downloads of temp files are rate limited.
 * - Expired tokens, their temp folders and old download attempts are removed by the scheduled cleanup.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_GuestTokenTest
 *
 * @group files
 * @group security
 * @covers \um\common\Guest
 * @covers \um\common\actions\Guests::flush_guest_data
 */
class UM_Files_GuestTokenTest extends UM_Files_TestCase {

	/**
	 * @return int
	 */
	private static function tokens_count() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_tokens" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_guest_token_is_not_created_on_read() {
		$this->act_as( 0 );
		$before = self::tokens_count();

		$this->assertNull( UM()->common()->guest()->get_guest_token() );
		$this->assertNull( UM()->common()->filesystem()->get_user_temp_dir() ? 'dir' : null, 'No temp dir without a token.' );
		$this->assertSame( $before, self::tokens_count(), 'No DB row for a visitor who did not upload anything.' );
	}

	public function test_guest_token_is_created_on_demand_once_per_request() {
		$this->act_as( 0 );
		$before = self::tokens_count();

		$token = UM()->common()->guest()->get_guest_token( true );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $token );
		$this->assertSame( $token, UM()->common()->guest()->get_guest_token( true ), 'Same token in the same request.' );
		$this->assertSame( $token, UM()->common()->guest()->get_guest_token(), 'Read returns the token of this request.' );
		$this->assertSame( $before + 1, self::tokens_count() );
	}

	public function test_logged_in_user_has_no_guest_token() {
		$this->act_as( self::factory()->user->create() );

		$this->assertNull( UM()->common()->guest()->get_guest_token( true ) );
	}

	public function test_guest_token_cookie_is_accepted_in_the_next_request() {
		$token = $this->become_new_guest();

		$this->assertSame( $token, UM()->common()->guest()->get_guest_token() );
		$this->assertTrue( UM()->common()->guest()->verify_guest_token( $token ) );
	}

	/**
	 * @dataProvider data_stolen_cookie
	 *
	 * @param string $server_key Changed request property.
	 * @param string $value      Value of the other visitor.
	 */
	public function test_guest_token_is_bound_to_ip_and_user_agent( $server_key, $value ) {
		$token = $this->become_new_guest();

		$_SERVER[ $server_key ] = $value;
		$this->become_guest( $token );

		$this->assertNull( UM()->common()->guest()->get_guest_token(), 'Read: not accepted.' );

		$this->become_guest( $token );
		$new_token = UM()->common()->guest()->get_guest_token( true );
		$this->assertNotEmpty( $new_token, 'Upload: a new token for the other visitor.' );
		$this->assertNotSame( $token, $new_token );
	}

	/**
	 * @return array[]
	 */
	public static function data_stolen_cookie() {
		return array(
			'other IP address' => array( 'REMOTE_ADDR', '198.51.100.7' ),
			'other browser'    => array( 'HTTP_USER_AGENT', 'Other browser' ),
		);
	}

	public function test_forged_guest_token_is_not_accepted() {
		$this->become_guest( str_repeat( 'a', 64 ) );

		$this->assertNull( UM()->common()->guest()->get_guest_token() );
		$this->assertSame( '', UM()->common()->filesystem()->get_user_temp_dir() );
	}

	public function test_guest_downloads_are_rate_limited() {
		$this->become_new_guest();
		$limit = 3;
		add_filter(
			'um_guest_download_attempts_limit',
			static function () use ( $limit ) {
				return $limit;
			}
		);

		for ( $i = 0; $i < $limit; $i++ ) {
			$this->assertFalse( UM()->common()->guest()::check_excessive_downloads(), "Attempt $i is allowed." );
			UM()->common()->guest()::set_download_attempts();
		}

		$this->assertTrue( UM()->common()->guest()::check_excessive_downloads() );
	}

	public function test_login_flushes_the_guest_token_of_the_request() {
		$token = $this->become_new_guest();
		$this->assertSame( $token, UM()->common()->guest()->get_guest_token() );

		do_action( 'wp_login', 'someone', get_userdata( self::factory()->user->create() ) );
		unset( $_COOKIE['um_guest_token'] );

		$this->assertNull( UM()->common()->guest()->get_guest_token(), 'The cached token of the request is dropped.' );
	}

	public function test_cleanup_removes_expired_tokens_their_temp_folders_and_old_attempts() {
		global $wpdb;

		$expired = $this->become_new_guest();
		$file    = $this->put_temp_file();
		UM()->common()->guest()::set_download_attempts();

		$fresh = $this->become_new_guest();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}um_guest_tokens SET created_at = NOW() - INTERVAL 2 DAY WHERE token = %s", $expired ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}um_guest_download_attempts SET request_time = NOW() - INTERVAL 2 DAY WHERE token = %s", $expired ) );

		do_action( 'um_flush_guest_tokens' );

		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_tokens WHERE token = %s", $expired ) ) );
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_tokens WHERE token = %s", $fresh ) ) );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_download_attempts WHERE token = %s", $expired ) ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$this->assertFileDoesNotExist( $file['path'] );
		$this->assertDirectoryDoesNotExist( dirname( $file['path'] ) );
	}
}
