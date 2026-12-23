<?php
/**
 * Settings > General > Uploads > "Image Quality" (`image_compression`): the saved photo and every thumbnail of
 * it use the setting, for any value from 1 to 100.
 *
 * Bugfix (#2027):
 * - the quality was only set when it was lower than the editor's default (82 for JPEG), so 90 and 100 gave 82;
 * - the profile and cover photo thumbnails were always saved at the WordPress default, because
 *   WP_Image_Editor::resize() resets the quality for each size (WordPress 6.8+).
 *
 * The quality is read from the saved files, not from the image editor.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-files-testcase.php';

/**
 * Class UM_Files_ImageQualityTest
 *
 * @group files
 * @covers \um\core\Files::get_image_quality
 * @covers \um\core\Files::create_photo_thumbnails
 * @covers \um\core\Files::crop_image
 * @covers \um\core\Uploader::stream_photo
 */
class UM_Files_ImageQualityTest extends UM_Files_TestCase {

	/**
	 * WordPress default quality of JPEG images (WP_Image_Editor::$default_quality).
	 */
	const WP_DEFAULT_QUALITY = 82;

	/**
	 * IJG standard luminance quantization table (quality 50), in the zigzag order of the JPEG DQT segment.
	 */
	const LUMINANCE_TABLE = array( 16, 11, 12, 14, 12, 10, 16, 14, 13, 14, 18, 17, 16, 19, 24, 40, 26, 24, 22, 22, 24, 49, 35, 37, 29, 40, 58, 51, 61, 60, 57, 51, 56, 55, 64, 72, 92, 78, 64, 68, 87, 69, 55, 56, 80, 109, 81, 87, 95, 98, 103, 104, 103, 62, 77, 113, 121, 112, 100, 120, 92, 101, 103, 99 );

	/**
	 * A JPEG image, saved at quality 100 so every lower setting is visible.
	 *
	 * @param int $width  Width in px.
	 * @param int $height Height in px.
	 *
	 * @return string
	 */
	private static function jpeg( $width, $height ) {
		$image = imagecreatetruecolor( $width, $height );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 30, 30 ) );
		ob_start();
		imagejpeg( $image, null, 100 );

		return ob_get_clean();
	}

	/**
	 * Quality (1-100) a JPEG file was saved at, from its luminance quantization table. GD and Imagick both
	 * scale the IJG standard table, so the table matches one quality exactly.
	 *
	 * @param string $path JPEG file.
	 *
	 * @return int|null Null if the table isn't a scaled standard table.
	 */
	private static function jpeg_quality( $path ) {
		$data   = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test file.
		$length = strlen( $data );
		$table  = null;
		// Walk the segments after SOI (FFD8) up to the first DQT (FFDB). 8-bit precision, as for baseline JPEGs.
		for ( $pos = 2; $pos + 4 <= $length && "\xFF" === $data[ $pos ]; $pos += 2 + unpack( 'n', substr( $data, $pos + 2, 2 ) )[1] ) {
			if ( "\xDB" === $data[ $pos + 1 ] ) {
				$table = array_values( unpack( 'C64', substr( $data, $pos + 5, 64 ) ) );
				break;
			}
		}
		if ( null === $table ) {
			return null;
		}

		for ( $quality = 1; $quality <= 100; $quality++ ) {
			$scale    = $quality < 50 ? intdiv( 5000, $quality ) : 200 - 2 * $quality;
			$expected = array();
			foreach ( self::LUMINANCE_TABLE as $value ) {
				$expected[] = max( 1, min( 255, intdiv( $value * $scale + 50, 100 ) ) );
			}
			if ( $expected === $table ) {
				return $quality;
			}
		}

		return null;
	}

	/**
	 * Quality of a photo and of each of its thumbnails (`{photo}-{w}x{h}.jpg` next to it).
	 *
	 * @param string $photo_path Photo path.
	 *
	 * @return int[] Quality by file name.
	 */
	private function qualities( $photo_path ) {
		$this->assertFileExists( $photo_path );

		$files = array_merge( array( $photo_path ), glob( dirname( $photo_path ) . '/' . pathinfo( $photo_path, PATHINFO_FILENAME ) . '-*.jpg' ) );

		$qualities = array();
		foreach ( $files as $file ) {
			$qualities[ wp_basename( $file ) ] = self::jpeg_quality( $file );
		}

		return $qualities;
	}

	/**
	 * Assert that the photo and its thumbnails exist and all have the expected quality.
	 *
	 * @param string $photo_path       Photo path.
	 * @param int    $thumbnails_count Number of thumbnails the photo must have.
	 * @param int    $expected         Expected quality.
	 */
	private function assert_photo_quality( $photo_path, $thumbnails_count, $expected ) {
		$qualities = $this->qualities( $photo_path );

		$this->assertCount( 1 + $thumbnails_count, $qualities, 'The photo and its thumbnails: ' . wp_json_encode( $qualities ) );
		$this->assertSame( array_fill_keys( array_keys( $qualities ), $expected ), $qualities, 'Quality of each saved file.' );
	}

	/**
	 * A user that edits their own profile, with an uploads folder that is removed after the test.
	 *
	 * @return int
	 */
	private function create_profile_owner() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		UM()->common()->users()->set_status( $user_id, 'approved' );
		$this->act_as( $user_id );
		$this->created_paths[] = UM()->common()->filesystem()->get_user_uploads_dir( $user_id );

		return $user_id;
	}

	/**
	 * Image field data of a form.
	 *
	 * @param string $key Field key.
	 *
	 * @return array
	 */
	private static function image_field( $key ) {
		return array(
			'type'       => 'image',
			'title'      => 'Photo',
			'label'      => 'Photo',
			'metakey'    => $key,
			'crop'       => 1,
			'public'     => 1,
			'editable'   => true,
			'required'   => 0,
			'position'   => '10',
			'in_row'     => '_um_row_1',
			'in_sub_row' => '0',
			'in_column'  => '1',
			'in_group'   => '',
		);
	}

	/**
	 * Run the crop handler on a profile form, as when the user applies the crop of a new profile or cover photo.
	 *
	 * @param string $field_id  `profile_photo` or `cover_photo`.
	 * @param int    $user_id   Profile owner (current user).
	 * @param string $temp_hash Hash of the uploaded temp file.
	 * @param string $coord     Crop area: x, y, width, height.
	 *
	 * @return array Decoded JSON response.
	 */
	private function crop( $field_id, $user_id, $temp_hash, $coord ) {
		$_POST    = array(
			'field_id'  => $field_id,
			'form_id'   => $this->create_um_form( 'profile' ),
			'user_id'   => $user_id,
			'src'       => 'temp',
			'temp_hash' => $temp_hash,
			'coord'     => $coord,
			'_wpnonce'  => wp_create_nonce( 'um_field_image_crop_apply' . $field_id ),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification

		$response = $this->call_ajax( array( UM()->files(), 'crop_image' ) );
		$this->assertTrue( $response['success'], 'The crop succeeds: ' . wp_json_encode( $response ) );

		return $response;
	}

	/**
	 * @return array[]
	 */
	public function data_cropped_photos() {
		// Values below and above the WordPress default (82), and the maximum.
		return array(
			'profile photo, 60'  => array( 'profile_photo', 60 ),
			'profile photo, 90'  => array( 'profile_photo', 90 ),
			'profile photo, 100' => array( 'profile_photo', 100 ),
			'cover photo, 60'    => array( 'cover_photo', 60 ),
			'cover photo, 90'    => array( 'cover_photo', 90 ),
		);
	}

	/**
	 * Profile and cover photos are cropped in the profile header; the thumbnails are made right away.
	 *
	 * @dataProvider data_cropped_photos
	 *
	 * @param string $field_id `profile_photo` or `cover_photo`.
	 * @param int    $quality  Image Quality setting.
	 */
	public function test_cropped_photo_and_its_thumbnails_use_the_image_quality( $field_id, $quality ) {
		UM()->options()->update( 'image_compression', $quality );
		UM()->options()->update( 'profile_cover_enabled', 1 );
		$user_id = $this->create_profile_owner();

		if ( 'profile_photo' === $field_id ) {
			$temp = $this->put_temp_file( 'upload.jpg', self::jpeg( 300, 300 ) );
			$this->crop( $field_id, $user_id, $temp['temp_hash'], '0,0,300,300' );
			$sizes = UM()->options()->get( 'photo_thumb_sizes' );
		} else {
			$temp = $this->put_temp_file( 'upload.jpg', self::jpeg( 700, 200 ) );
			$this->crop( $field_id, $user_id, $temp['temp_hash'], '0,0,700,200' );
			$sizes = UM()->options()->get( 'cover_thumb_sizes' );
		}

		$photo_path = UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . $field_id . '.jpg';
		$this->assert_photo_quality( $photo_path, count( $sizes ), $quality );
	}

	/**
	 * The quality applies to UM's photos only: other images keep the WordPress default.
	 */
	public function test_image_quality_does_not_change_other_images() {
		UM()->options()->update( 'image_compression', 60 );
		$user_id = $this->create_profile_owner();
		$temp    = $this->put_temp_file( 'upload.jpg', self::jpeg( 300, 300 ) );

		$this->crop( 'profile_photo', $user_id, $temp['temp_hash'], '0,0,300,300' );

		$this->assertSame( self::WP_DEFAULT_QUALITY, apply_filters( 'wp_editor_set_quality', self::WP_DEFAULT_QUALITY, 'image/jpeg', array() ) );
	}

	/**
	 * @return array[]
	 */
	public function data_invalid_quality() {
		return array(
			'empty field' => array( 0 ),
			'above 100'   => array( 150 ),
		);
	}

	/**
	 * A value outside of 1-100 keeps the WordPress default for the photo and the thumbnails.
	 *
	 * @dataProvider data_invalid_quality
	 *
	 * @param int $quality Image Quality setting.
	 */
	public function test_invalid_image_quality_keeps_the_wordpress_default( $quality ) {
		UM()->options()->update( 'image_compression', $quality );
		$user_id = $this->create_profile_owner();
		$temp    = $this->put_temp_file( 'upload.jpg', self::jpeg( 300, 300 ) );

		$this->assertNull( UM()->files()->get_image_quality() );

		$this->crop( 'profile_photo', $user_id, $temp['temp_hash'], '0,0,300,300' );

		$photo_path = UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . 'profile_photo.jpg';
		$this->assert_photo_quality( $photo_path, count( UM()->options()->get( 'photo_thumb_sizes' ) ), self::WP_DEFAULT_QUALITY );
	}

	/**
	 * @return array[]
	 */
	public function data_stream_photo_quality() {
		return array(
			'lower than the WordPress default'  => array( 60 ),
			'higher than the WordPress default' => array( 90 ),
		);
	}

	/**
	 * Image Upload fields without crop, and Social Activity / Groups wall images.
	 *
	 * @dataProvider data_stream_photo_quality
	 *
	 * @param int $quality Image Quality setting.
	 */
	public function test_stream_photo_uses_the_image_quality( $quality ) {
		UM()->options()->update( 'image_compression', $quality );
		$user_id = $this->create_profile_owner();
		$temp    = $this->put_temp_file( 'stream_photo.jpg', self::jpeg( 300, 200 ) );

		UM()->uploader()->stream_photo( array(), $temp['path'], '', 'my_image', $user_id );

		$this->assertSame( $quality, self::jpeg_quality( $temp['path'] ) );
	}

	/**
	 * On registration, the cropped profile photo stays in the temp folder; its thumbnails are made when the
	 * form is submitted and the user exists.
	 */
	public function test_registration_makes_thumbnails_at_the_image_quality() {
		UM()->options()->update( 'image_compression', 90 );
		$this->become_new_guest();
		$temp    = $this->put_temp_file( 'upload.jpg', self::jpeg( 300, 300 ) );
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->created_paths[] = UM()->common()->filesystem()->get_user_uploads_dir( $user_id );
		// Stored by UM()->user()->set_registration_details() before the files are saved.
		update_user_meta( $user_id, 'submitted', array( 'profile_photo' => 'upload.jpg' ) );

		um_registration_save_files(
			$user_id,
			array(
				'submitted' => array(
					'profile_photo' => array(
						'filename'  => 'upload.jpg',
						'temp_hash' => $temp['temp_hash'],
					),
				),
			),
			array( 'custom_fields' => array( 'profile_photo' => self::image_field( 'profile_photo' ) ) )
		);

		$this->assertSame( 'profile_photo.jpg', get_user_meta( $user_id, 'profile_photo', true ) );
		// The photo itself was saved by the crop handler at quality 100 (the uploaded file here).
		$qualities = $this->qualities( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . 'profile_photo.jpg' );
		unset( $qualities['profile_photo.jpg'] );
		$this->assertSame( array_fill_keys( array_keys( $qualities ), 90 ), $qualities );
		$this->assertCount( count( UM()->options()->get( 'photo_thumb_sizes' ) ), $qualities, 'All thumbnails are made.' );
	}

	/**
	 * A profile form with a profile photo field: the thumbnails are made when the form is submitted.
	 */
	public function test_profile_form_makes_thumbnails_at_the_image_quality() {
		UM()->options()->update( 'image_compression', 90 );
		$this->create_core_page( 'user' );
		$_SERVER['REQUEST_URI'] = '/user/';
		$user_id                = $this->create_profile_owner();
		$temp                   = $this->put_temp_file( 'upload.jpg', self::jpeg( 300, 300 ) );
		$form_id                = $this->create_um_form( 'profile', array(), array( 'profile_photo' => self::image_field( 'profile_photo' ) ) );

		$this->capture_redirect(
			function () use ( $form_id, $user_id, $temp ) {
				$this->submit_um_form(
					$form_id,
					array(
						'profile_photo' => array(
							'filename'  => 'upload.jpg',
							// The hash the upload and crop handlers return with the file.
							'hash'      => md5( 'upload.jpg' . $user_id . $form_id . '_um_uploader_security_salt' . NONCE_KEY ),
							'temp_hash' => $temp['temp_hash'],
						),
					),
					array(
						'user_id'       => (string) $user_id,
						'profile_nonce' => wp_create_nonce( 'um-profile-nonce' . $form_id . $user_id ),
					)
				);
			}
		);

		$this->assertSame( 'profile_photo.jpg', get_user_meta( $user_id, 'profile_photo', true ) );
		$qualities = $this->qualities( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . 'profile_photo.jpg' );
		unset( $qualities['profile_photo.jpg'] );
		$this->assertSame( array_fill_keys( array_keys( $qualities ), 90 ), $qualities );
		$this->assertCount( count( UM()->options()->get( 'photo_thumb_sizes' ) ), $qualities, 'All thumbnails are made.' );
	}
}
