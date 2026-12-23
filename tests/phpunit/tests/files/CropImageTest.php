<?php
/**
 * Image crop AJAX handler (`um_crop_image`): where the cropped profile photo goes.
 *
 * - on a profile form the cropped `profile_photo` replaces the user's photo in the user's uploads folder;
 * - on a registration form there is no user yet, so the cropped photo stays in the visitor's temp folder and is
 *   moved on submission (bugfix: it was moved to `{empty user folder}/profile_photo.{ext}`, i.e. the filesystem
 *   root, and the crop failed).
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_CropImageTest
 *
 * @group files
 * @group security
 * @covers \um\core\Files::crop_image
 */
class UM_Files_CropImageTest extends UM_Files_TestCase {

	/**
	 * A small JPEG image.
	 *
	 * @return string
	 */
	private static function jpeg() {
		$image = imagecreatetruecolor( 40, 40 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 30, 30 ) );
		ob_start();
		imagejpeg( $image );
		$content = ob_get_clean();
		imagedestroy( $image );

		return $content;
	}

	/**
	 * Run the crop handler for the `profile_photo` field.
	 *
	 * @param int      $form_id   Form ID.
	 * @param string   $temp_hash Hash of the uploaded temp file.
	 * @param int|null $user_id   Profile owner, null for none.
	 *
	 * @return array Decoded JSON response.
	 */
	private function crop( $form_id, $temp_hash, $user_id = null ) {
		$_POST = array(
			'field_id'  => 'profile_photo',
			'form_id'   => $form_id,
			'src'       => 'temp',
			'temp_hash' => $temp_hash,
			'coord'     => '0,0,20,20',
			'_wpnonce'  => wp_create_nonce( 'um_field_image_crop_apply' . 'profile_photo' ),
		);
		if ( null !== $user_id ) {
			$_POST['user_id'] = $user_id;
		}
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification

		return $this->call_ajax( array( UM()->files(), 'crop_image' ) );
	}

	public function test_registration_crop_keeps_the_photo_in_the_temp_folder() {
		$form_id = $this->create_um_form(
			'register',
			array(),
			array(
				'profile_photo' => array(
					'type'     => 'image',
					'title'    => 'Profile Photo',
					'metakey'  => 'profile_photo',
					'crop'     => 1,
					'position' => '10',
				),
			)
		);
		$this->become_new_guest();
		$temp = $this->put_temp_file( 'upload.jpg', self::jpeg() );

		$response = $this->crop( $form_id, $temp['temp_hash'] );

		$this->assertTrue( $response['success'], 'The crop succeeds: ' . wp_json_encode( $response ) );
		$this->assertSame( 'upload.jpg', $response['data']['filename'], 'The cropped photo stays in the temp folder.' );
		$this->assertFileExists( $temp['path'] );
		$this->assertMatchesRegularExpression( '/um-temp|temp-download/', $response['data']['src'] );
	}

	public function test_profile_crop_moves_the_photo_to_the_user_folder() {
		$form_id = $this->create_um_form( 'profile' );
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->act_as( $user_id );
		$this->created_paths[] = UM()->common()->filesystem()->get_user_uploads_dir( $user_id );
		$temp                  = $this->put_temp_file( 'upload.jpg', self::jpeg() );

		$response = $this->crop( $form_id, $temp['temp_hash'], $user_id );

		$this->assertTrue( $response['success'], 'The crop succeeds: ' . wp_json_encode( $response ) );
		$this->assertSame( 'profile_photo.jpg', $response['data']['filename'] );
		$this->assertSame( 'profile_photo.jpg', get_user_meta( $user_id, 'profile_photo', true ) );
		$this->assertFileExists( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . 'profile_photo.jpg' );
	}
}
