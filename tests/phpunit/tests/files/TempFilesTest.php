<?php
/**
 * Temp uploads (2.15.0): every visitor (logged-in user or guest token) has a temp directory of their own,
 * and a temp file is found, read, deleted or submitted only by its uploader.
 *
 * Security fixes covered:
 * - an unauthenticated visitor could delete another visitor's pending registration upload;
 * - an unauthenticated visitor could read a file another user staged on a form but not yet submitted;
 * - unauthenticated claiming of another visitor's staged registration upload.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_TempFilesTest
 *
 * @group files
 * @group security
 * @covers \um\common\Filesystem::get_user_temp_dir
 * @covers \um\common\Filesystem::get_file_by_hash
 * @covers \um\common\Filesystem::is_file_author
 * @covers \um\core\Files::delete_temp_file
 * @covers \um\core\Files::temp_files_routing
 */
class UM_Files_TempFilesTest extends UM_Files_TestCase {

	/**
	 * @var int
	 */
	private $form_id;

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'user' );
		$this->create_core_page( 'register' );
		$_SERVER['REQUEST_URI'] = '/register/';

		$this->form_id = $this->create_um_form(
			'register',
			array(),
			array(
				'cv' => array(
					'type'          => 'file',
					'metakey'       => 'cv',
					'title'         => 'CV',
					'label'         => 'CV',
					'public'        => '1',
					'editable'      => true,
					'allowed_types' => array( 'pdf' ),
					'max_size'      => 1048576,
					'position'      => '10',
				),
			)
		);
	}

	/**
	 * The temp directory is per visitor: two guests and a member each have their own.
	 */
	public function test_each_visitor_has_own_temp_directory() {
		$this->become_new_guest();
		$guest_a               = UM()->common()->filesystem()->get_user_temp_dir();
		$this->created_paths[] = $guest_a;

		$this->become_new_guest();
		$guest_b               = UM()->common()->filesystem()->get_user_temp_dir();
		$this->created_paths[] = $guest_b;

		$member_id = self::factory()->user->create();
		$this->act_as( $member_id );
		$member                = UM()->common()->filesystem()->get_user_temp_dir();
		$this->created_paths[] = $member;

		$this->assertNotSame( $guest_a, $guest_b );
		$this->assertStringEndsWith( '/' . $member_id, wp_normalize_path( $member ) );
		$this->assertCount( 3, array_unique( array( $guest_a, $guest_b, $member ) ) );
	}

	/**
	 * @dataProvider data_other_visitor
	 *
	 * @param string $owner Uploader: `guest` or `member`.
	 * @param string $other Other visitor: `guest` or `member`.
	 */
	public function test_other_visitor_cannot_find_the_temp_file( $owner, $other ) {
		$this->become( $owner );
		$file = $this->put_temp_file( 'upload_' . $owner . '.pdf' );

		$this->assertSame( $file['path'], UM()->common()->filesystem()->get_file_by_hash( $file['temp_hash'] ), 'Uploader finds the file.' );
		$this->assertTrue( UM()->common()->filesystem()->is_file_author( $file['temp_hash'] ) );

		$this->become( $other );

		$this->assertFalse( UM()->common()->filesystem()->get_file_by_hash( $file['temp_hash'] ) );
		$this->assertFalse( UM()->common()->filesystem()->is_file_author( $file['temp_hash'] ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_other_visitor() {
		return array(
			'guest → other guest'   => array( 'guest', 'guest' ),
			'guest → member'        => array( 'guest', 'member' ),
			'member → guest'        => array( 'member', 'guest' ),
			'member → other member' => array( 'member', 'member' ),
		);
	}

	/**
	 * A new guest or a new member.
	 *
	 * @param string $who `guest` or `member`.
	 */
	private function become( $who ) {
		if ( 'guest' === $who ) {
			$this->become_new_guest();
		} else {
			unset( $_COOKIE['um_guest_token'] );
			self::reset_guest_state();
			$this->act_as( self::factory()->user->create() );
		}
	}

	/**
	 * @param string $name      Temp file name.
	 * @param string $temp_hash Temp hash.
	 *
	 * @return array|int Decoded JSON response.
	 */
	private function ajax_delete( $name, $temp_hash ) {
		$_REQUEST = array(
			'name'  => $name,
			'hash'  => $temp_hash,
			'nonce' => wp_create_nonce( 'um_delete_temp_file' . $name ),
		);
		$_POST    = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification

		return $this->call_ajax( array( UM()->files(), 'delete_temp_file' ) );
	}

	public function test_guest_cannot_delete_another_guests_temp_file() {
		$this->become_new_guest();
		$file = $this->put_temp_file( 'registration_upload.pdf' );

		$this->become_new_guest();
		$response = $this->ajax_delete( 'registration_upload.pdf', $file['temp_hash'] );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Unknown file.', $response['data'] );
		$this->assertFileExists( $file['path'] );
	}

	public function test_uploader_deletes_own_temp_file() {
		$this->become_new_guest();
		$file = $this->put_temp_file( 'registration_upload.pdf' );

		$response = $this->ajax_delete( 'registration_upload.pdf', $file['temp_hash'] );

		$this->assertTrue( $response['success'] );
		$this->assertFileDoesNotExist( $file['path'] );
	}

	/**
	 * Query vars of the temp file URL (`um-temp/{user}/{nonce}/{hash}.{ext}`) for the current visitor.
	 *
	 * @param array $file `put_temp_file()` result.
	 *
	 * @return array
	 */
	private function temp_url_vars( array $file ) {
		$user     = is_user_logged_in() ? get_current_user_id() : UM()->common()->guest()->get_guest_token();
		$filename = $file['temp_hash'] . '.pdf';

		return array(
			'um_action'   => 'temp-download',
			'um_user'     => $user,
			'um_nonce'    => wp_create_nonce( "um-temp-download-nonce-$user-$filename" ),
			'um_filename' => $filename,
		);
	}

	public function test_uploader_reads_own_temp_file() {
		$this->become_new_guest();
		$file = $this->put_temp_file();

		$result = $this->run_route( array( UM()->files(), 'temp_files_routing' ), $this->temp_url_vars( $file ) );

		$this->assertSame( 'temp', $result['context'], 'The file is served, without cache.' );
		$this->assertFalse( $result['is_404'] );
	}

	public function test_other_guest_cannot_read_the_temp_file_by_its_url() {
		$this->become_new_guest();
		$file = $this->put_temp_file();
		$url  = $this->temp_url_vars( $file );

		$this->become_new_guest();

		$result = $this->run_route( array( UM()->files(), 'temp_files_routing' ), $url );
		$this->assertTrue( $result['is_404'], 'The URL of another visitor.' );
		$this->assertNull( $result['context'] );

		$result = $this->run_route( array( UM()->files(), 'temp_files_routing' ), $this->temp_url_vars( $file ) );
		$this->assertTrue( $result['is_404'], 'Own token and nonce, but the file of another visitor.' );
		$this->assertNull( $result['context'] );
	}

	public function test_temp_file_url_with_invalid_nonce_is_404() {
		$this->become_new_guest();
		$file            = $this->put_temp_file();
		$url             = $this->temp_url_vars( $file );
		$url['um_nonce'] = 'invalid';

		$result = $this->run_route( array( UM()->files(), 'temp_files_routing' ), $url );

		$this->assertTrue( $result['is_404'] );
		$this->assertNull( $result['context'] );
	}

	/**
	 * Submitted value of the `cv` field for a temp file, as the uploader puts it into the form.
	 *
	 * @param array  $file `put_temp_file()` result.
	 * @param string $name Temp file name.
	 *
	 * @return array
	 */
	private function cv_value( array $file, $name ) {
		return array(
			'filename'  => $name,
			'hash'      => md5( $name . '' . $this->form_id . '_um_uploader_security_salt' . NONCE_KEY ),
			'temp_hash' => $file['temp_hash'],
		);
	}

	/**
	 * @param array $cv       Submitted `cv` value.
	 * @param bool  $redirect Whether a successful registration (redirect) is expected.
	 */
	private function register_with_cv( array $cv, $redirect = true ) {
		$submit = function () use ( $cv ) {
				$this->submit_um_form(
					$this->form_id,
					array(
						'user_login'            => 'newbie',
						'user_email'            => 'newbie@example.org',
						'user_password'         => 'Str0ng!Passw0rd',
						'confirm_user_password' => 'Str0ng!Passw0rd',
						'first_name'            => 'New',
						'last_name'             => 'Member',
						'cv'                    => $cv,
					),
					array( '_wpnonce' => wp_create_nonce( 'um_register_form' . $this->form_id ) )
				);
		};

		if ( $redirect ) {
			$this->capture_redirect( $submit );
		} else {
			$submit();
		}
	}

	public function test_registration_moves_own_temp_file_to_user_uploads() {
		$this->become_new_guest();
		$file = $this->put_temp_file( 'my_cv.pdf' );

		$this->register_with_cv( $this->cv_value( $file, 'my_cv.pdf' ) );

		$user = get_user_by( 'login', 'newbie' );
		$this->assertInstanceOf( WP_User::class, $user, 'Registered.' );
		$this->created_paths[] = UM()->common()->filesystem()->get_user_uploads_dir( $user->ID );

		$this->assertSame( 'my_cv.pdf', get_user_meta( $user->ID, 'cv', true ) );
		$this->assertFileExists( UM()->common()->filesystem()->get_user_uploads_dir( $user->ID ) . '/my_cv.pdf' );
		$this->assertFileDoesNotExist( $file['path'], 'Moved out of the temp directory.' );
		$this->assertSame( 'pdf', get_user_meta( $user->ID, 'cv_metadata', true )['ext'] );
	}

	public function test_registration_cannot_claim_another_guests_temp_file() {
		$this->become_new_guest();
		$file = $this->put_temp_file( 'victim_cv.pdf' );

		$this->become_new_guest();
		$this->register_with_cv( $this->cv_value( $file, 'victim_cv.pdf' ), false );

		$this->assertFalse( get_user_by( 'login', 'newbie' ), 'Registration is rejected.' );
		$this->assertTrue( UM()->form()->has_error( 'cv' ) );
		$this->assertStringContainsString( 'Invalid value for current user', UM()->form()->errors['cv'] );
		$this->assertFileExists( $file['path'], 'The file of the other guest stays in their temp directory.' );
	}

	public function test_registration_rejects_a_forged_file_hash() {
		$this->become_new_guest();
		$file           = $this->put_temp_file( 'my_cv.pdf' );
		$cv             = $this->cv_value( $file, 'my_cv.pdf' );
		$cv['filename'] = 'other.pdf';

		$this->register_with_cv( $cv, false );

		$this->assertFalse( get_user_by( 'login', 'newbie' ) );
		$this->assertStringContainsString( 'Invalid field value', UM()->form()->errors['cv'] );
	}

	public function test_cleanup_removes_temp_files_older_than_a_day_and_keeps_new_ones() {
		$this->become_new_guest();
		$old = $this->put_temp_file( 'old.pdf' );
		$new = $this->put_temp_file( 'new.pdf' );
		touch( $old['path'], time() - 2 * DAY_IN_SECONDS, time() - 2 * DAY_IN_SECONDS ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- an old file.

		do_action( 'um_flush_temp_folder' );

		$this->assertFileDoesNotExist( $old['path'] );
		$this->assertFileExists( $new['path'] );
	}
}
