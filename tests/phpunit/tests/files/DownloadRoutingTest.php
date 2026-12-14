<?php
/**
 * Download permalinks of uploaded files (2.15.0): `um-download/{form}/{field}/{user}/{nonce}/{name}.{ext}`.
 *
 * Files are served by PHP after the permission checks instead of direct links:
 * - a file field visible to the profile owner only can't be downloaded by other members (security fix);
 * - profile and cover photos follow the role visibility, also for private profiles (bugfix);
 * - invalid nonces, unknown fields and path traversal give 404.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_DownloadRoutingTest
 *
 * @group files
 * @group security
 * @covers \um\core\Files::download_routing
 * @covers \um\core\Files::get_download_link
 */
class UM_Files_DownloadRoutingTest extends UM_Files_TestCase {

	/**
	 * @var int
	 */
	private $form_id;

	/**
	 * @var int
	 */
	private $owner_id;

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'user' );

		$file_field    = array(
			'type'          => 'file',
			'title'         => 'Document',
			'label'         => 'Document',
			'editable'      => true,
			'allowed_types' => array( 'pdf' ),
		);
		$this->form_id = $this->create_um_form(
			'profile',
			array(),
			array(
				'passport' => array_merge(
					$file_field,
					array(
						'metakey'  => 'passport',
						'public'   => '-1',
						'position' => '10',
					)
				),
				'brochure' => array_merge(
					$file_field,
					array(
						'metakey'  => 'brochure',
						'public'   => '1',
						'position' => '11',
					)
				),
			)
		);

		$this->owner_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		UM()->common()->users()->set_status( $this->owner_id, 'approved' );

		$dir                   = UM()->common()->filesystem()->get_user_uploads_dir( $this->owner_id );
		$this->created_paths[] = $dir;
		$filesystem            = UM()->common()->filesystem()::get_wp_filesystem();
		foreach ( array( 'passport.pdf', 'brochure.pdf', 'profile_photo.jpg' ) as $name ) {
			$filesystem->put_contents( $dir . '/' . $name, 'content of ' . $name );
		}
		update_user_meta( $this->owner_id, 'passport', 'passport.pdf' );
		update_user_meta( $this->owner_id, 'brochure', 'brochure.pdf' );
		update_user_meta( $this->owner_id, 'profile_photo', 'profile_photo.jpg' );
	}

	/**
	 * Query vars of the download permalink, with a nonce of the current user.
	 *
	 * @param string $field    Field key.
	 * @param string $filename File name for photos (`um_filename`).
	 *
	 * @return array
	 */
	private function download_vars( $field, $filename = '' ) {
		$vars = array(
			'um_action' => 'download',
			'um_form'   => $this->form_id,
			'um_field'  => $field,
			'um_user'   => $this->owner_id,
			'um_verify' => wp_create_nonce( "um-download-nonce-{$this->owner_id}-{$this->form_id}-{$field}" ),
		);
		if ( $filename ) {
			$vars['um_filename'] = $filename;
		}
		return $vars;
	}

	/**
	 * @param array $vars Query vars.
	 *
	 * @return array `run_route()` result.
	 */
	private function download( array $vars ) {
		return $this->run_route( array( UM()->files(), 'download_routing' ), $vars );
	}

	/**
	 * @dataProvider data_owner_only_file
	 *
	 * @param string $viewer   `owner`, `member`, `admin` or `guest`.
	 * @param bool   $expected Whether the file is served.
	 */
	public function test_owner_only_file( $viewer, $expected ) {
		$this->act_as_viewer( $viewer );

		$result = $this->download( $this->download_vars( 'passport' ) );

		$this->assertSame( $expected ? 'file' : null, $result['context'] );
		$this->assertSame( ! $expected, $result['is_404'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_owner_only_file() {
		return array(
			'profile owner'           => array( 'owner', true ),
			'administrator'           => array( 'admin', true ),
			'other member (security)' => array( 'member', false ),
			'guest'                   => array( 'guest', false ),
		);
	}

	public function test_public_file_is_served_to_other_members() {
		$this->act_as_viewer( 'member' );

		$this->assertSame( 'file', $this->download( $this->download_vars( 'brochure' ) )['context'] );
	}

	/**
	 * @param string $viewer `owner`, `member`, `admin` or `guest`.
	 */
	private function act_as_viewer( $viewer ) {
		switch ( $viewer ) {
			case 'owner':
				$this->act_as( $this->owner_id );
				break;
			case 'admin':
				$this->act_as( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
				break;
			case 'member':
				$member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
				UM()->common()->users()->set_status( $member, 'approved' );
				$this->act_as( $member );
				break;
			default:
				$this->act_as( 0 );
		}
	}

	/**
	 * @dataProvider data_invalid_requests
	 *
	 * @param array $override Query vars to replace.
	 */
	public function test_invalid_requests_are_404( array $override ) {
		$this->act_as( $this->owner_id );

		$result = $this->download( array_merge( $this->download_vars( 'brochure' ), $override ) );

		$this->assertTrue( $result['is_404'] );
		$this->assertNull( $result['context'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_invalid_requests() {
		return array(
			'invalid nonce'         => array( array( 'um_verify' => 'invalid' ) ),
			'no nonce'              => array( array( 'um_verify' => '' ) ),
			'field not in the form' => array( array( 'um_field' => 'user_pass' ) ),
			'unknown user'          => array( array( 'um_user' => PHP_INT_MAX ) ),
			'no form'               => array( array( 'um_form' => '' ) ),
		);
	}

	public function test_nonce_of_another_user_is_404() {
		$this->act_as( $this->owner_id );
		$vars = $this->download_vars( 'brochure' );

		$this->act_as_viewer( 'member' );

		$this->assertTrue( $this->download( $vars )['is_404'] );
	}

	public function test_profile_photo_is_served_for_a_private_profile() {
		update_user_meta( $this->owner_id, 'profile_privacy', 'Only me' );
		$this->act_as_viewer( 'member' );

		$result = $this->download( $this->download_vars( 'profile_photo', 'profile_photo.jpg' ) );

		$this->assertSame( 'image', $result['context'] );
	}

	public function test_profile_photo_route_rejects_path_traversal() {
		$this->act_as( $this->owner_id );

		$result = $this->download( $this->download_vars( 'profile_photo', '../../../../wp-config.php' ) );

		$this->assertTrue( $result['is_404'] );
		$this->assertNull( $result['context'] );
	}

	/**
	 * The photo route serves only the photo and its thumbnails, not other files from the user's folder.
	 *
	 * @dataProvider data_photo_route_filenames
	 *
	 * @param string $field    `profile_photo` or `cover_photo`.
	 * @param string $filename Requested file name.
	 * @param bool   $expected Whether the file is served.
	 */
	public function test_photo_route_serves_only_photo_files( $field, $filename, $expected ) {
		$dir        = UM()->common()->filesystem()->get_user_uploads_dir( $this->owner_id );
		$filesystem = UM()->common()->filesystem()::get_wp_filesystem();
		foreach ( array( 'profile_photo-80x80.jpg', 'cover_photo.jpg', 'cover_photo-300.jpg', 'cover_photo-1.jpg', 'notes.txt' ) as $name ) {
			$filesystem->put_contents( $dir . '/' . $name, 'content of ' . $name );
		}
		$this->act_as_viewer( 'member' );

		$result = $this->download( $this->download_vars( $field, $filename ) );

		$this->assertSame( $expected ? 'image' : null, $result['context'] );
		$this->assertSame( ! $expected, $result['is_404'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_photo_route_filenames() {
		return array(
			'profile photo'                         => array( 'profile_photo', 'profile_photo.jpg', true ),
			'profile photo thumbnail'               => array( 'profile_photo', 'profile_photo-80x80.jpg', true ),
			'cover photo'                           => array( 'cover_photo', 'cover_photo.jpg', true ),
			'cover photo thumbnail'                 => array( 'cover_photo', 'cover_photo-300.jpg', true ),
			'cover photo with unique suffix'        => array( 'cover_photo', 'cover_photo-1.jpg', true ),
			'file field upload (security)'          => array( 'profile_photo', 'passport.pdf', false ),
			'public file field upload (security)'   => array( 'cover_photo', 'brochure.pdf', false ),
			'other file in the folder (security)'   => array( 'profile_photo', 'notes.txt', false ),
			'cover photo through the profile photo' => array( 'profile_photo', 'cover_photo.jpg', false ),
		);
	}

	public function test_download_link_points_to_the_download_route() {
		$this->act_as( $this->owner_id );

		$link = UM()->files()->get_download_link( $this->form_id, 'brochure', $this->owner_id );

		$this->assertNotEmpty( $link );
		$this->assertStringNotContainsString( '/uploads/ultimatemember/', $link, 'No direct link to the file.' );
		$this->assertMatchesRegularExpression( '/um-download|um_action=download/', $link );
	}
}
