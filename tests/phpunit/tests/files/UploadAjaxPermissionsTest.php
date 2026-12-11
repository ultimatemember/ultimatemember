<?php
/**
 * Permission checks of the upload AJAX handlers (`um_imageupload`, `um_fileupload`) that run before a file is
 * accepted: only users who can edit the profile upload to it, guests upload on registration forms only, and a
 * guest gets a guest token (lazily) on the first upload.
 *
 * The upload itself (`wp_handle_upload()`) needs a real HTTP upload and isn't run here.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_UploadAjaxPermissionsTest
 *
 * @group files
 * @group security
 * @covers \um\core\Files::ajax_image_upload
 * @covers \um\core\Files::ajax_file_upload
 */
class UM_Files_UploadAjaxPermissionsTest extends UM_Files_TestCase {

	/**
	 * @var int[]
	 */
	private $forms = array();

	/**
	 * @var int[]
	 */
	private $users = array();

	public function set_up() {
		parent::set_up();

		$this->forms['profile']  = $this->create_um_form( 'profile' );
		$this->forms['register'] = $this->create_um_form( 'register' );

		$this->users['owner']  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->users['member'] = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->users['admin']  = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * @param string $handler `ajax_image_upload` or `ajax_file_upload`.
	 * @param string $key     Field key.
	 * @param string $mode    Form mode.
	 * @param int    $user_id Profile owner, 0 for none.
	 *
	 * @return array Decoded JSON response.
	 */
	private function upload( $handler, $key, $mode, $user_id ) {
		$timestamp = time();
		$user_arg  = $user_id ? $user_id : '';

		$_POST    = array(
			'key'       => $key,
			'set_id'    => $this->forms[ $mode ],
			'set_mode'  => $mode,
			'user_id'   => $user_arg,
			'timestamp' => $timestamp,
			'_wpnonce'  => wp_create_nonce( 'um_upload_nonce-' . $timestamp . '-' . $key . '-' . ( $user_id ? $user_id : '' ) . '-' . $mode ),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification

		return $this->call_ajax( array( UM()->files(), $handler ) );
	}

	/**
	 * @param string $who `guest` or a key of `$this->users`.
	 */
	private function act_as_key( $who ) {
		if ( 'guest' === $who ) {
			$this->act_as( 0 );
		} else {
			$this->act_as( $this->users[ $who ] );
		}
	}

	/**
	 * @dataProvider data_denied
	 *
	 * @param string $handler Handler.
	 * @param string $actor   Uploader.
	 * @param string $mode    Form mode.
	 * @param string $owner   Profile owner key, empty for none.
	 * @param string $error   Expected error.
	 */
	public function test_denied( $handler, $actor, $mode, $owner, $error ) {
		$this->act_as_key( $actor );

		$response = $this->upload( $handler, 'profile_photo', $mode, $owner ? $this->users[ $owner ] : 0 );

		$this->assertFalse( $response['success'] );
		$this->assertSame( $error, $response['data']['error'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_denied() {
		$cases = array();
		// The file handler uses one message for all the "can't edit this user" cases.
		$messages = array(
			'ajax_image_upload' => array(
				'login'   => 'Please login to edit this user',
				'profile' => 'You have no permission to edit user profile',
			),
			'ajax_file_upload'  => array(
				'login'   => 'You have no permission to edit this user',
				'profile' => 'You have no permission to edit this user',
			),
		);
		foreach ( $messages as $handler => $message ) {
			$cases += array(
				"$handler: member uploads to another member's profile" => array( $handler, 'member', 'profile', 'owner', 'You have no permission to edit this user' ),
				"$handler: guest uploads to a member's profile"        => array( $handler, 'guest', 'profile', 'owner', $message['login'] ),
				"$handler: guest uploads to a profile form"            => array( $handler, 'guest', 'profile', '', $message['profile'] ),
				"$handler: member passes a user ID on registration"    => array( $handler, 'owner', 'register', 'owner', 'User has to be empty on registration' ),
			);
		}
		return $cases;
	}

	/**
	 * Allowed uploaders pass the permission checks (the request then stops at the missing file).
	 *
	 * @dataProvider data_allowed
	 *
	 * @param string $actor Uploader.
	 * @param string $mode  Form mode.
	 * @param string $owner Profile owner key, empty for none.
	 */
	public function test_allowed_uploaders_pass_the_permission_checks( $actor, $mode, $owner ) {
		$this->act_as_key( $actor );

		$response = $this->upload( 'ajax_image_upload', 'profile_photo', $mode, $owner ? $this->users[ $owner ] : 0 );

		$error = isset( $response['data']['error'] ) ? $response['data']['error'] : '';
		$this->assertStringNotContainsString( 'permission', $error );
		$this->assertStringNotContainsString( 'Please login', $error );
		$this->assertStringNotContainsString( 'Invalid nonce', $error );
	}

	/**
	 * @return array[]
	 */
	public static function data_allowed() {
		return array(
			'owner uploads to own profile'    => array( 'owner', 'profile', 'owner' ),
			'admin uploads to member profile' => array( 'admin', 'profile', 'owner' ),
			'guest uploads on registration'   => array( 'guest', 'register', '' ),
		);
	}

	public function test_logged_in_upload_with_invalid_nonce_is_rejected() {
		$this->act_as( $this->users['owner'] );
		$this->upload( 'ajax_image_upload', 'profile_photo', 'profile', $this->users['owner'] );

		$_POST['_wpnonce'] = 'invalid';
		$_REQUEST          = $_POST; // phpcs:ignore WordPress.Security.NonceVerification
		$response          = $this->call_ajax( array( UM()->files(), 'ajax_image_upload' ) );

		$this->assertSame( 'Invalid nonce', $response['data']['error'] );
	}

	public function test_guest_upload_creates_the_guest_token_and_temp_directory() {
		global $wpdb;
		$this->act_as( 0 );
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_tokens" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->upload( 'ajax_image_upload', 'profile_photo', 'register', 0 );

		$token = UM()->common()->guest()->get_guest_token();
		$this->assertNotEmpty( $token );
		$this->assertSame( $before + 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}um_guest_tokens" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$dir                   = UM()->common()->filesystem()->get_user_temp_dir();
		$this->created_paths[] = $dir;
		$this->assertDirectoryExists( $dir );
		$this->assertStringEndsWith( '/' . $token, wp_normalize_path( $dir ) );
	}
}
