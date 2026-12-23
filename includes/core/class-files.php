<?php
namespace um\core;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'um\core\Files' ) ) {

	/**
	 * Class Files
	 * @package um\core
	 */
	class Files {

		/**
		 * @var
		 */
		public $upload_temp;

		/**
		 * @var
		 */
		public $upload_baseurl;

		/**
		 * @var
		 */
		public $upload_basedir;

		/**
		 * @var array|array[]
		 */
		public $fonticon = array();

		/**
		 * @var null|string
		 */
		public $upload_dir = null;

		/**
		 * @var null
		 */
		public $upload_temp_url = null;

		/**
		 * @var string
		 */
		public $default_file_fonticon = 'um-faicon-file-o';

		/**
		 * Files constructor.
		 */
		public function __construct() {
			$this->setup_paths();

			add_action( 'template_redirect', array( &$this, 'temp_files_routing' ), 1 );
			add_action( 'template_redirect', array( &$this, 'download_routing' ), 1 );

			$this->fonticon = array(
				'pdf' 	=> array('icon' 	=> 'um-faicon-file-pdf-o', 'color' => '#D24D4D' ),
				'txt' 	=> array('icon' 	=> 'um-faicon-file-text-o' ),
				'csv' 	=> array('icon' 	=> 'um-faicon-file-text-o' ),
				'doc' 	=> array('icon' 	=> 'um-faicon-file-text-o', 'color' => '#2C95D5' ),
				'docx' 	=> array('icon' 	=> 'um-faicon-file-text-o', 'color' => '#2C95D5' ),
				'odt' 	=> array('icon' 	=> 'um-faicon-file-text-o', 'color' => '#2C95D5' ),
				'ods' 	=> array('icon' 	=> 'um-faicon-file-excel-o', 'color' => '#51BA6A' ),
				'xls' 	=> array('icon' 	=> 'um-faicon-file-excel-o', 'color' => '#51BA6A' ),
				'xlsx' 	=> array('icon' 	=> 'um-faicon-file-excel-o', 'color' => '#51BA6A' ),
				'zip' 	=> array('icon' 	=> 'um-faicon-file-zip-o' ),
				'rar' 	=> array('icon'		=> 'um-faicon-file-zip-o' ),
				'mp3'	=> array('icon'		=> 'um-faicon-file-audio-o' ),
				'jpg' 	=> array('icon' 	=> 'um-faicon-picture-o' ),
				'jpeg' 	=> array('icon' 	=> 'um-faicon-picture-o' ),
				'png' 	=> array('icon' 	=> 'um-icon-image' ),
				'gif' 	=> array('icon' 	=> 'um-icon-images' ),
				'eps' 	=> array('icon' 	=> 'um-icon-images' ),
				'psd' 	=> array('icon' 	=> 'um-icon-images' ),
				'tif' 	=> array('icon' 	=> 'um-icon-image' ),
				'tiff' 	=> array('icon' 	=> 'um-icon-image' ),
			);
		}

		/**
		 * File download link generate
		 *
		 * @since 1.3.x
		 * @since 2.15.0 Added $field_value attribute.
		 *
		 * @param int        $form_id
		 * @param string     $field_key
		 * @param int        $user_id
		 * @param null|mixed $field_value @since 2.15.0
		 *
		 * @return string
		 */
		public function get_download_link( $form_id, $field_key, $user_id, $field_value = null ) {
			// Don't remove this condition to avoid recursive
			if ( is_null( $field_value ) ) {
				$field_value = UM()->fields()->field_value( $field_key );
				if ( empty( $field_value ) ) {
					return '';
				}
			}

			if ( is_array( $field_value ) && array_key_exists( 'filename', $field_value ) ) {
				if ( empty( $field_value['filename'] ) ) {
					$field_value = '';
				} else {
					$field_value = $field_value['filename'];
				}
			}

			if ( empty( $field_value ) ) {
				return '';
			}

			$file_path = wp_normalize_path( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . $field_value );
			// Validate not exists file.
			if ( ! file_exists( $file_path ) ) {
				return '';
			}

			// Validate traversal file.
			if ( validate_file( $file_path ) === 1 ) {
				return '';
			}

			if ( ! in_array( $field_key, array( 'profile_photo', 'cover_photo' ), true ) ) {
				$filetype    = wp_check_filetype( $file_path );
				$filetime    = filemtime( $file_path );
				$field_value = $filetime . '.' . $filetype['ext'];
			}

			$key       = $field_key;
			$field_key = rawurlencode( $field_key );
			$nonce     = wp_create_nonce( "um-download-nonce-$user_id-$form_id-$key" );

			$url = get_home_url( get_current_blog_id() );
			if ( UM()->is_permalinks ) {
				$url .= "/um-download/{$form_id}/{$field_key}/{$user_id}/{$nonce}/{$field_value}";
			} else {
				$url = add_query_arg(
					array(
						'um_action'   => 'download',
						'um_form'     => $form_id,
						'um_field'    => $field_key,
						'um_user'     => $user_id,
						'um_verify'   => $nonce, // todo change to `um_nonce` after all extensions are ready for old UI in their new UI branches
						'um_filename' => $field_value,
					),
					$url
				);
			}
			return UM()->common()->filesystem()::add_timestamp( $url );
		}

		/**
		 * Handle a secure link of the temp file.
		 * @return void
		 * @throws RandomException
		 */
		public function temp_files_routing() {
			global $wp_query;

			if ( 'temp-download' !== get_query_var( 'um_action' ) ) {
				return;
			}

			$filename = get_query_var( 'um_filename' );
			if ( empty( $filename ) ) {
				$url = UM()->permalinks()->get_current_url();
				if ( UM()->common()->filesystem()::is_timestamp_addable() ) {
					$url = remove_query_arg( 'timestamp', $url );
				}
				$filename = wp_basename( $url );
			}

			if ( is_user_logged_in() ) {
				$user_id = get_current_user_id();
			} else {
				$user_id = UM()->common()->guest()->get_guest_token();
			}

			$queried_user = get_query_var( 'um_user' );
			if ( empty( $queried_user ) || (string) $queried_user !== (string) $user_id ) {
				$wp_query->set_404();
				return;
			}

			$query_verify = get_query_var( 'um_nonce' );
			if ( empty( $query_verify ) || ! wp_verify_nonce( $query_verify, "um-temp-download-nonce-$user_id-$filename" ) ) {
				$wp_query->set_404();
				return;
			}

			$file_path = UM()->common()->filesystem()->get_file_by_hash( $filename );
			if ( false === $file_path ) {
				$wp_query->set_404();
				return;
			}

			if ( ! is_user_logged_in() ) {
				// Check for excessive downloads (e.g., max 5 downloads per 5 minutes)
				$break_due_downloads_limit = UM()->common()->guest()::check_excessive_downloads();
				if ( $break_due_downloads_limit ) {
					return;
				}

				UM()->common()->guest()::set_download_attempts();
			}

			$filesystem = UM()->common()->filesystem()::get_wp_filesystem();

			$pathinfo     = pathinfo( $file_path );
			$size         = filesize( $file_path );
			$originalname = $pathinfo['basename'];
			$filetype     = wp_check_filetype( $file_path, wp_get_mime_types() );
			$type         = $filetype['type'] ? $filetype['type'] : 'application/octet-stream';

			header( 'Content-Description: File Transfer' );
			header( 'Content-Type: ' . $type );
			header( 'Content-Disposition: inline; filename="' . esc_attr( $originalname ) . '"' );
			header( 'Content-Transfer-Encoding: binary' );
			header( 'Pragma: public' );
			header( 'Content-Length: ' . $size );
			self::cache_control_headers( 'temp' );

			$levels = ob_get_level();
			for ( $i = 0; $i < $levels; $i++ ) {
				@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- flush all buffers
			}

			$content = $filesystem->get_contents( $file_path );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- temp file content.
			echo $content;
			exit;
		}

		/**
		 * Download uploaded by the user files routing handler.
		 *
		 * @return void
		 */
		public function download_routing() {
			global $wp_query;

			if ( 'download' !== get_query_var( 'um_action' ) ) {
				return;
			}

			$form_id = get_query_var( 'um_form' );
			if ( empty( $form_id ) ) {
				$wp_query->set_404();
				return;
			}

			$field = get_query_var( 'um_field' );
			if ( empty( $field ) ) {
				$wp_query->set_404();
				return;
			}
			$field     = urldecode( $field );
			$field_key = sanitize_text_field( $field );

			$user_id = get_query_var( 'um_user' );
			if ( empty( $user_id ) ) {
				$wp_query->set_404();
				return;
			}
			$user_id = absint( $user_id );
			if ( ! UM()->common()->users()::user_exists( $user_id ) ) {
				$wp_query->set_404();
				return;
			}

			$query_verify = get_query_var( 'um_verify' );
			if ( empty( $query_verify ) ||
			     ! wp_verify_nonce( $query_verify, "um-download-nonce-$user_id-$form_id-$field" ) ) {
				$wp_query->set_404();
				return;
			}

			if ( 'cover_photo' !== $field_key && 'profile_photo' !== $field_key ) {
				if ( ! UM()->common()->users()->can_view_user_profile( $user_id ) ) {
					$wp_query->set_404();
					return;
				}

				$form_id    = absint( $form_id );
				$field_data = get_post_meta( $form_id, '_um_custom_fields', true );
				if ( empty( $field_data[ $field_key ] ) ) {
					$wp_query->set_404();
					return;
				}

				// Fetch the user data before checking permissions
				um_fetch_user( $user_id );

				// Set the requested user for proper permission checks inside the `um_can_view_field()` function.
				$previous_requested_user = UM()->user()->target_id;
				um_set_requested_user( $user_id );
				$can_view_field = um_can_view_field( $field_data[ $field_key ] );
				um_set_requested_user( $previous_requested_user ); // reset the requested user after permission check.

				if ( ! $can_view_field ) {
					um_reset_user();
					$wp_query->set_404();
					return;
				}

				$download_type = $field_data[ $field_key ]['type'];

				$field_value = UM()->fields()->field_value( $field_key );
				if ( empty( $field_value ) ) {
					um_reset_user();
					$wp_query->set_404();
					return;
				}
			} else {
				// Cover and Profile photos can be visible even for the private users. We just need to check only the case that the current user can see the user with the defined role.
				$can_view_user = UM()->common()->users()->can_view_user( $user_id );
				if ( empty( $can_view_user ) ) {
					$wp_query->set_404();
					return;
				}

				$download_type = 'image';

				// get the file name from the URL and query var. It provides the ability to get different cover/profile photos sizes.
				$field_value = get_query_var( 'um_filename' );
				if ( empty( $field_value ) ) {
					$url = UM()->permalinks()->get_current_url();
					if ( UM()->common()->filesystem()::is_timestamp_addable() ) {
						$url = remove_query_arg( 'timestamp', $url );
					}
					$field_value = wp_basename( $url );
				}

				// Only the user's photo and its thumbnails can be served here, not other files from the user's folder.
				if ( ! $this->is_user_photo_filename( $user_id, $field_key, $field_value ) ) {
					$wp_query->set_404();
					return;
				}
			}

			if ( 'file' === $download_type ) {
				$this->file_download( $user_id, $field_key, $field_value );
			} elseif ( 'image' === $download_type ) {
				$this->image_download( $user_id, $field_key, $field_value );
			}

			um_reset_user();
			$wp_query->set_404();
		}

		/**
		 * Checks that the file name requested through the profile or cover photo download route belongs to that photo.
		 *
		 * Accepted: the file name stored in the user meta, the original `{field_key}.{ext}` and its thumbnails
		 * `{field_key}-{size}.{ext}` / `{field_key}-{width}x{height}.{ext}`.
		 *
		 * @since 2.15.0
		 *
		 * @param int    $user_id   User ID.
		 * @param string $field_key `profile_photo` or `cover_photo`.
		 * @param string $filename  Requested file name.
		 *
		 * @return bool
		 */
		private function is_user_photo_filename( $user_id, $field_key, $filename ) {
			if ( ! is_string( $filename ) || '' === $filename || wp_basename( $filename ) !== $filename ) {
				return false;
			}

			$stored = get_user_meta( $user_id, $field_key, true );
			if ( is_string( $stored ) && '' !== $stored && wp_basename( $stored ) === $filename ) {
				return true;
			}

			$pattern = '/^' . preg_quote( $field_key, '/' ) . '(?:-\d+(?:x\d+)?)?\.(?:jpe?g|jpe|png|gif|webp|avif|bmp|heic|heif)$/i';

			return 1 === preg_match( $pattern, $filename );
		}

		/**
		 * @param $user_id
		 * @param $field_key
		 * @param $field_value
		 */
		private function image_download( $user_id, $field_key, $field_value ) {
			global $wp_query;

			$filesystem = UM()->common()->filesystem()::get_wp_filesystem();

			$file_path = wp_normalize_path( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . $field_value );

			// Validate traversal file
			if ( validate_file( $file_path ) === 1 ) {
				um_reset_user();
				$wp_query->set_404();
				return;
			}

			$file_info = get_user_meta( $user_id, $field_key . '_metadata', true );

			$pathinfo     = pathinfo( $file_path );
			$size         = filesize( $file_path );
			$originalname = ! empty( $file_info['original_name'] ) ? $file_info['original_name'] : $pathinfo['basename'];
			$type         = wp_get_image_mime( $file_path );
			if ( ! $type ) {
				$type = 'application/octet-stream';
			}

			header( 'Content-Description: File Transfer' );
			header( 'Content-Type: ' . $type );
			header( 'Content-Disposition: inline; filename="' . $originalname . '"' );
			header( 'Content-Transfer-Encoding: binary' );
			header( 'Pragma: public' );
			header( 'Content-Length: ' . $size );
			self::cache_control_headers( 'image' );

			$levels = ob_get_level();
			for ( $i = 0; $i < $levels; $i++ ) {
				@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- flush all buffers
			}

			$content = $filesystem->get_contents( $file_path );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image file content.
			echo $content;
			exit;
		}

		/**
		 * @param $user_id
		 * @param $field_key
		 * @param $field_value
		 */
		private function file_download( $user_id, $field_key, $field_value ) {
			global $wp_query;

			$filesystem = UM()->common()->filesystem()::get_wp_filesystem();

			$file_path = wp_normalize_path( UM()->common()->filesystem()->get_user_uploads_dir( $user_id ) . DIRECTORY_SEPARATOR . $field_value );
			// Validate traversal file
			if ( validate_file( $file_path ) === 1 ) {
				um_reset_user();
				$wp_query->set_404();
				return;
			}

			$file_info = get_user_meta( $user_id, $field_key . '_metadata', true );

			$pathinfo     = pathinfo( $file_path );
			$size         = filesize( $file_path );
			$originalname = ! empty( $file_info['original_name'] ) ? $file_info['original_name'] : $pathinfo['basename'];
			$filetype     = wp_check_filetype( $file_path, wp_get_mime_types() );
			$type         = $filetype['type'] ? $filetype['type'] : 'application/octet-stream';

			header( 'Content-Description: File Transfer' );
			header( 'Content-Type: ' . $type );
			header( 'Content-Disposition: attachment; filename="' . $originalname . '"' );
			header( 'Content-Transfer-Encoding: binary' );
			header( 'Pragma: public' );
			header( 'Content-Length: ' . $size );
			self::cache_control_headers( 'file' );

			$levels = ob_get_level();
			for ( $i = 0; $i < $levels; $i++ ) {
				@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- flush all buffers
			}

			$content = $filesystem->get_contents( $file_path );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- file content.
			echo $content;
			exit;
		}

		/**
		 * Send cache control headers for the given filesystem context.
		 *
		 * @param string $context Context used to determine cache behavior.
		 *
		 * @return void
		 */
		private static function cache_control_headers( $context ) {
			$no_cache_control = 'temp' === $context;
			/**
			 * Filters Ultimate Member cache control headers during the file and images download.
			 *
			 * @param {bool}   $no_cache No cache marker.
			 * @param {string} $context  Download context. `temp`, `image` or `file`.
			 *
			 * @return {bool} No cache marker.
			 *
			 * @since 2.15.0
			 * @hook um_filesystem_no_cache
			 *
			 * @example <caption>Change the Ultimate Member cache control headers for iamge download.</caption>
			 * function my_um_filesystem_no_cache( $no_cache, $context ) {
			 *      $no_cache = 'image' === $context ? true : $no_cache;
			 *      return $no_cache;
			 * }
			 * add_filter( 'um_filesystem_no_cache', 'my_um_filesystem_no_cache', 10, 2 );
			 */
			$no_cache_control = apply_filters( 'um_filesystem_no_cache', $no_cache_control, $context );
			if ( $no_cache_control ) {
				header( 'Expires: 0' );
				header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0' );
			} else {
				/**
				 * Filters Ultimate Member cache period during the file and images download.
				 *
				 * @param {int}    $period  Cache period.
				 * @param {string} $context Download context. `temp`, `image` or `file`.
				 *
				 * @return {int} Cache period.
				 *
				 * @since 2.15.0
				 * @hook um_filesystem_caching_period
				 *
				 * @example <caption>Change the Ultimate Member cache period during the image download.</caption>
				 * function my_um_filesystem_caching_period( $period, $context ) {
				 *      $period = 'image' === $context ? HOUR_IN_SECONDS : $period;
				 *      return $period;
				 * }
				 * add_filter( 'um_filesystem_caching_period', 'my_um_filesystem_caching_period', 10, 2 );
				 */
				$caching_period = apply_filters( 'um_filesystem_caching_period', DAY_IN_SECONDS, $context );
				header( "Cache-Control: max-age={$caching_period}, must-revalidate, private" );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s \G\M\T', time() + $caching_period ) );
			}
		}

		/**
		 * Common upload file handler. Default result file in temp directory with unique name.
		 */
		public function delete_temp_file() {
			if ( empty( $_REQUEST['name'] ) || empty( $_REQUEST['hash'] ) ) {
				wp_send_json_error( __( 'Unknown file.', 'ultimate-member' ) );
			}

			check_ajax_referer( 'um_delete_temp_file' . $_REQUEST['name'], 'nonce' );

			$filename = sanitize_text_field( $_REQUEST['hash'] );

			$file_path = UM()->common()->filesystem()->get_file_by_hash( $filename );
			if ( false === $file_path ) {
				wp_send_json_error( __( 'Unknown file.', 'ultimate-member' ) );
			}

			// `wp_delete_file()` returns the result since WordPress 6.7 only, so check that the file is gone.
			wp_delete_file( $file_path );
			if ( file_exists( $file_path ) ) {
				wp_send_json_error( __( 'Cannot remove file from server.', 'ultimate-member' ) );
			}

			wp_send_json_success();
		}

		/**
		 * Resize image AJAX handler
		 */
		public function crop_image() {
			if ( empty( $_REQUEST['field_id'] ) ) {
				wp_send_json_error( __( 'Invalid field ID', 'ultimate-member' ) );
			}

			$context = ! empty( $_REQUEST['context'] ) ? sanitize_key( wp_unslash( $_REQUEST['context'] ) ) : 'core';

			$field_id = ! empty( $_REQUEST['field_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['field_id'] ) ) : '';

			check_ajax_referer( 'um_field_image_crop_apply' . $field_id );

			if ( ! isset( $_REQUEST['src'], $_REQUEST['temp_hash'], $_REQUEST['coord'] ) ) {
				wp_send_json_error( __( 'Invalid parameters', 'ultimate-member' ) );
			}

			$coord   = sanitize_text_field( $_REQUEST['coord'] );
			$coord_n = substr_count( $coord, ',' );
			if ( 3 !== $coord_n ) {
				wp_send_json_error( __( 'Invalid coordinates', 'ultimate-member' ) );
			}

			$user_id = empty( $_REQUEST['user_id'] ) ? null : absint( $_REQUEST['user_id'] );
			if ( $user_id && is_user_logged_in() && ! UM()->common()->users()->can_current_user_edit_user( $user_id ) ) {
				wp_send_json_error( __( 'You have no permission to edit this user', 'ultimate-member' ) );
			}

			if ( $user_id && ! is_user_logged_in() ) {
				wp_send_json_error( __( 'Please login to edit this user', 'ultimate-member' ) );
			}

			$form_id   = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : null;
			$form_post = get_post( $form_id );
			// Invalid post ID. Maybe post doesn't exist.
			if ( empty( $form_post ) ) {
				wp_send_json_error( __( 'Invalid form ID', 'ultimate-member' ) );
			}

			if ( 'um_form' !== $form_post->post_type ) {
				wp_send_json_error( __( 'Invalid form post type', 'ultimate-member' ) );
			}

			$form_status = get_post_status( $form_id );
			if ( 'publish' !== $form_status ) {
				wp_send_json_error( __( 'Invalid form status', 'ultimate-member' ) );
			}

			$post_data = UM()->query()->post_data( $form_id );
			if ( ! array_key_exists( 'mode', $post_data ) ) {
				wp_send_json_error( __( 'Invalid form type', 'ultimate-member' ) );
			}
			$mode = $post_data['mode'];

			UM()->fields()->set_id   = $form_id;
			UM()->fields()->set_mode = $mode;

			if ( ! is_user_logged_in() && 'profile' === $mode ) {
				wp_send_json_error( __( 'You have no permission to edit user profile', 'ultimate-member' ) );
			}

			if ( null !== $user_id && 'register' === $mode ) {
				wp_send_json_error( __( 'User has to be empty on registration', 'ultimate-member' ) );
			}

			// For profiles only.
			if ( 'profile' === $mode && ! empty( $post_data['use_custom_settings'] ) && ! empty( $post_data['role'] ) ) {
				// Option "Apply custom settings to this form". Option "Make this profile form role-specific".
				// Show the first Profile Form with role selected, don't show profile forms below the page with other role-specific setting.
				$current_user_roles = UM()->roles()->get_all_user_roles( $user_id );
				if ( empty( $current_user_roles ) ) {
					wp_send_json_error( __( 'You have no permission to edit this user through this form', 'ultimate-member' ) );
				}

				$post_data['role'] = um_maybe_unserialize( $post_data['role'] );

				if ( is_array( $post_data['role'] ) ) {
					if ( ! count( array_intersect( $post_data['role'], $current_user_roles ) ) ) {
						wp_send_json_error( __( 'You have no permission to edit this user through this form', 'ultimate-member' ) );
					}
				} elseif ( ! in_array( $post_data['role'], $current_user_roles, true ) ) {
					wp_send_json_error( __( 'You have no permission to edit this user through this form', 'ultimate-member' ) );
				}
			}

			if ( ! array_key_exists( 'custom_fields', $post_data ) || empty( $post_data['custom_fields'] ) ) {
				wp_send_json_error( __( 'Invalid form fields', 'ultimate-member' ) );
			}

			$custom_fields = um_maybe_unserialize( $post_data['custom_fields'] );

			if ( 'profile' === $mode ) {
				if ( in_array( $field_id, array( 'cover_photo', 'profile_photo' ), true ) ) {
					if ( 'profile_photo' === $field_id ) {
						$disable_photo_uploader = empty( $post_data['use_custom_settings'] ) ? UM()->options()->get( 'disable_profile_photo_upload' ) : $post_data['disable_photo_upload'];
						if ( $disable_photo_uploader ) {
							wp_send_json_error( esc_js( __( 'You have no permission to edit this field', 'ultimate-member' ) ) );
						}
					} else {
						$cover_enabled_uploader = empty( $post_data['use_custom_settings'] ) ? UM()->options()->get( 'profile_cover_enabled' ) : $post_data['cover_enabled'];
						if ( ! $cover_enabled_uploader ) {
							wp_send_json_error( esc_js( __( 'You have no permission to edit this field', 'ultimate-member' ) ) );
						}
					}
				} elseif ( ! is_array( $custom_fields ) || ! array_key_exists( $field_id, $custom_fields ) ) {
					wp_send_json_error( __( 'Invalid field metakey', 'ultimate-member' ) );
				} elseif ( ! um_can_edit_field( $custom_fields[ $field_id ] ) ) {
					wp_send_json_error( esc_js( __( 'You have no permission to edit this field', 'ultimate-member' ) ) );
				} elseif ( empty( $custom_fields[ $field_id ]['crop'] ) ) {
					wp_send_json_error( __( 'This field doesn\'t support image crop', 'ultimate-member' ) );
				}
			} else {
				if ( ! is_array( $custom_fields ) || ! array_key_exists( $field_id, $custom_fields ) ) {
					wp_send_json_error( __( 'Invalid field metakey', 'ultimate-member' ) );
				}

				if ( empty( $custom_fields[ $field_id ]['crop'] ) ) {
					wp_send_json_error( __( 'This field doesn\'t support image crop', 'ultimate-member' ) );
				}
			}

			$temp_hash = sanitize_text_field( $_REQUEST['temp_hash'] );
			$file_path = UM()->common()->filesystem()->get_file_by_hash( $temp_hash );
			if ( false === $file_path ) {
				// Possible hijacking.
				wp_send_json_error( __( 'Possible hijacking', 'ultimate-member' ) );
			}

			$src = UM()->common()->filesystem()->get_temp_file_url(
				array(
					'file' => $file_path,
					'hash' => $temp_hash,
				)
			);

			if ( ! function_exists( 'wp_get_image_editor' ) ) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
			}

			/**
			 * Return an implementation that extends WP_Image_Editor
			 * @see https://developer.wordpress.org/reference/classes/wp_image_editor/
			 */
			$image = wp_get_image_editor( $file_path );
			if ( is_wp_error( $image ) ) {
				// translators: %s: File path.
				wp_send_json_error( sprintf( __( 'Unable to crop stream image file: %s', 'ultimate-member' ), $file_path ) );
			}

			// Crop
			$crop = explode( ',', $coord );
			$crop = array_map( 'intval', $crop );

			list( $src_x, $src_y, $src_w, $src_h ) = $crop;
			$image->crop( $src_x, $src_y, $src_w, $src_h );

			$max_w = (int) UM()->options()->get( 'image_max_width' );

			// Resize
			$dimensions = $image->get_size();
			if ( ! empty( $max_w ) && $dimensions['width'] > $max_w ) {
				$image->resize( $max_w, null );
			}

			// Quality. After the resize, because resize() resets the quality to the WordPress default.
			$quality = $this->get_image_quality();
			if ( null !== $quality ) {
				$image->set_quality( $quality );
			}

			$image->save( $file_path );

			// The photo is moved to the user's folder on profile forms only. On registration there is no user yet: the
			// cropped photo stays in the temp folder and is moved on the form submission.
			if ( 'core' === $context && $user_id && 'profile' === $mode && in_array( $field_id, array( 'cover_photo', 'profile_photo' ), true ) ) {
				$user_basedir = UM()->common()->filesystem()->get_user_uploads_dir( $user_id );

				$file_type = wp_check_filetype( $file_path );
				$filename  = $field_id . '.' . $file_type['ext'];

				$new_filepath  = wp_normalize_path( $user_basedir . DIRECTORY_SEPARATOR . $filename );
				$moving_result = UM()->common()->filesystem()::get_wp_filesystem()->move( $file_path, $new_filepath, true );
				if ( ! $moving_result ) {
					// translators: %s is a field key.
					wp_send_json_error( sprintf( __( 'Unable to move `%s` file.', 'ultimate-member' ), $field_id ) );
				}

				// Creates new file's thumbnails.
				if ( 'profile_photo' === $field_id ) {
					if ( false !== $this->create_photo_thumbnails( $new_filepath, UM()->options()->get( 'photo_thumb_sizes' ) ) ) {
						delete_user_meta( $user_id, 'synced_profile_photo' );
					}
				} else {
					$this->create_photo_thumbnails( $new_filepath, UM()->options()->get( 'cover_thumb_sizes' ) );
				}

				update_user_meta( $user_id, $field_id, $filename );

				UM()->user()->remove_cache( $user_id );

				$hash = md5( $filename . $user_id . $form_id . '_um_uploader_security_salt' . NONCE_KEY );

				wp_send_json_success(
					array(
						'filename'     => $filename,
						'hash'         => $hash,
						'temp_hash'    => $temp_hash,
						'src'          => $this->get_download_link( $form_id, $field_id, $user_id, $filename ),
						'delete_nonce' => wp_create_nonce( 'um_delete_temp_file' . $filename ),
					)
				);
			} else {
				$filename = wp_basename( $file_path );
				$hash     = md5( $filename . $user_id . $form_id . '_um_uploader_security_salt' . NONCE_KEY );

				wp_send_json_success(
					array(
						'filename'     => $filename,
						'hash'         => $hash,
						'temp_hash'    => $temp_hash,
						'src'          => $src,
						'delete_nonce' => wp_create_nonce( 'um_delete_temp_file' . $filename ),
					)
				);
			}
		}

		/**
		 * Image upload by AJAX
		 *
		 * @throws Exception
		 */
		public function ajax_image_upload() {
			if ( UM()->is_rate_limited( 'upload_image' ) ) {
				wp_send_json_error( __( 'Too many requests', 'ultimate-member' ) );
			}

			if ( ! is_user_logged_in() ) {
				// The guest token is created only here, when a guest really uploads a file.
				UM()->common()->guest()->get_guest_token( true );
			}

			$temp_dir = UM()->common()->filesystem()->get_user_temp_dir();
			if ( empty( $temp_dir ) ) {
				wp_send_json_error( __( 'Something went wrong with temp directory. Please try again.', 'ultimate-member' ) );
			}

			$ret['error'] = null;
			$ret          = array();

			if ( empty( $_POST['key'] ) ) {
				$ret['error'] = esc_html__( 'Invalid image key', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$id      = sanitize_text_field( $_POST['key'] );
			$user_id = empty( $_POST['user_id'] ) ? null : absint( $_POST['user_id'] );
			$mode    = sanitize_key( $_POST['set_mode'] );

			/**
			 * Filters the custom validation marker for 3rd-party uploader.
			 *
			 * @param {bool}   $custom_validation Custom validation marker. Is null by default. Keep null for UM core validation.
			 * @param {string} $id                Uploader field key.
			 * @param {int}    $user_id           User ID.
			 *
			 * @return {bool} Custom validation marker.
			 *
			 * @since 2.9.1
			 * @hook um_image_upload_validation
			 *
			 * @example <caption>Custom validation.</caption>
			 * function my_um_image_upload_validation( $custom_validation, $id, $user_id ) {
			 *     // your code here
			 *     $ret['error'] = esc_html__( 'Error code', 'ultimate-member' );
			 *     wp_send_json_error( $ret );
			 *     return true;
			 * }
			 * add_filter( 'um_image_upload_validation', 'my_um_image_upload_validation', 10, 3 );
			 */
			$custom_validation = apply_filters( 'um_image_upload_validation', null, $id, $user_id );
			if ( is_null( $custom_validation ) ) {
				/**
				 * Filters image upload checking nonce.
				 *
				 * @param {bool} $verify_nonce Verify nonce marker. Default true.
				 *
				 * @return {bool} Verify nonce marker.
				 *
				 * @since 1.3.x
				 * @hook um_image_upload_nonce
				 *
				 * @example <caption>Disable checking nonce on image upload.</caption>
				 * function my_image_upload_nonce( $verify_nonce ) {
				 *     // your code here
				 *     $verify_nonce = false;
				 *     return $verify_nonce;
				 * }
				 * add_filter( 'um_image_upload_nonce', 'my_image_upload_nonce' );
				 */
				$um_image_upload_nonce = apply_filters( 'um_image_upload_nonce', true );
				if ( $um_image_upload_nonce ) {
					$timestamp = absint( $_POST['timestamp'] );
					$nonce     = sanitize_text_field( $_POST['_wpnonce'] );
					if ( ! wp_verify_nonce( $nonce, 'um_upload_nonce-' . $timestamp . '-' . $id . '-' . $user_id . '-' . $mode ) && is_user_logged_in() ) {
						// This nonce is not valid.
						$ret['error'] = esc_html__( 'Invalid nonce', 'ultimate-member' );
						wp_send_json_error( $ret );
					}
				}

				if ( $user_id && is_user_logged_in() && ! UM()->common()->users()->can_current_user_edit_user( $user_id ) ) {
					$ret['error'] = esc_html__( 'You have no permission to edit this user', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				if ( $user_id && ! is_user_logged_in() ) {
					$ret['error'] = esc_html__( 'Please login to edit this user', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$form_id = absint( $_POST['set_id'] );

				UM()->fields()->set_id   = $form_id;
				UM()->fields()->set_mode = $mode;

				if ( ! is_user_logged_in() && 'profile' === $mode ) {
					$ret['error'] = esc_html__( 'You have no permission to edit user profile', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				if ( null !== $user_id && 'register' === $mode ) {
					$ret['error'] = esc_html__( 'User has to be empty on registration', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$form_post = get_post( $form_id );
				// Invalid post ID. Maybe post doesn't exist.
				if ( empty( $form_post ) ) {
					$ret['error'] = esc_html__( 'Invalid form ID', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				if ( 'um_form' !== $form_post->post_type ) {
					$ret['error'] = esc_html__( 'Invalid form post type', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$form_status = get_post_status( $form_id );
				if ( 'publish' !== $form_status ) {
					$ret['error'] = esc_html__( 'Invalid form status', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$post_data = UM()->query()->post_data( $form_id );
				if ( ! array_key_exists( 'mode', $post_data ) || $mode !== $post_data['mode'] ) {
					$ret['error'] = esc_html__( 'Invalid form type', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				// For profiles only.
				if ( 'profile' === $mode && ! empty( $post_data['use_custom_settings'] ) && ! empty( $post_data['role'] ) ) {
					// Option "Apply custom settings to this form". Option "Make this profile form role-specific".
					// Show the first Profile Form with role selected, don't show profile forms below the page with other role-specific setting.
					$current_user_roles = UM()->roles()->get_all_user_roles( $user_id );
					if ( empty( $current_user_roles ) ) {
						$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
						wp_send_json_error( $ret );
					}

					$post_data['role'] = um_maybe_unserialize( $post_data['role'] );

					if ( is_array( $post_data['role'] ) ) {
						if ( ! count( array_intersect( $post_data['role'], $current_user_roles ) ) ) {
							$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
							wp_send_json_error( $ret );
						}
					} elseif ( ! in_array( $post_data['role'], $current_user_roles, true ) ) {
						$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
						wp_send_json_error( $ret );
					}
				}

				if ( ! array_key_exists( 'custom_fields', $post_data ) || empty( $post_data['custom_fields'] ) ) {
					$ret['error'] = esc_html__( 'Invalid form fields', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$custom_fields = um_maybe_unserialize( $post_data['custom_fields'] );
				if ( ! is_array( $custom_fields ) || ! array_key_exists( $id, $custom_fields ) ) {
					if ( ! ( 'profile' === $mode && in_array( $id, array( 'cover_photo', 'profile_photo' ), true ) ) ) {
						$ret['error'] = esc_html__( 'Invalid field metakey', 'ultimate-member' );
						wp_send_json_error( $ret );
					}
				}

				if ( 'profile' === $mode ) {
					if ( in_array( $id, array( 'cover_photo', 'profile_photo' ), true ) ) {
						if ( 'profile_photo' === $id ) {
							$disable_photo_uploader = empty( $post_data['use_custom_settings'] ) ? UM()->options()->get( 'disable_profile_photo_upload' ) : $post_data['disable_photo_upload'];
							if ( $disable_photo_uploader ) {
								$ret['error'] = esc_html__( 'You have no permission to edit this field', 'ultimate-member' );
								wp_send_json_error( $ret );
							}
						} else {
							$cover_enabled_uploader = empty( $post_data['use_custom_settings'] ) ? UM()->options()->get( 'profile_cover_enabled' ) : $post_data['cover_enabled'];
							if ( ! $cover_enabled_uploader ) {
								$ret['error'] = esc_html__( 'You have no permission to edit this field', 'ultimate-member' );
								wp_send_json_error( $ret );
							}
						}
					} elseif ( ! um_can_edit_field( $custom_fields[ $id ] ) ) {
						$ret['error'] = esc_html__( 'You have no permission to edit this field', 'ultimate-member' );
						wp_send_json_error( $ret );
					}
				}
			}

			if ( isset( $_FILES[ $id ]['name'] ) ) {
				if ( ! is_array( $_FILES[ $id ]['name'] ) ) {
					UM()->uploader()->replace_upload_dir = true;

					$uploaded = UM()->uploader()->upload_image( $_FILES[ $id ], $user_id, $id );

					UM()->uploader()->replace_upload_dir = false;

					if ( isset( $uploaded['error'] ) ) {
						$ret['error'] = $uploaded['error'];
					} else {
						$uploaded_image = $uploaded['handle_upload'];

						$uploaded_image['delete_nonce'] = wp_create_nonce( 'um_delete_temp_file' . $uploaded_image['file'] );
						if ( is_null( $custom_validation ) ) {
							$uploaded_image['hash'] = md5( $uploaded_image['file'] . $user_id . $form_id . '_um_uploader_security_salt' . NONCE_KEY );
						}
						$ret[] = $uploaded_image;
					}
				}
			} else {
				$ret['error'] = esc_html__( 'A theme or plugin compatibility issue', 'ultimate-member' );
			}

			wp_send_json_success( $ret );
		}

		/**
		 * File upload by AJAX
		 *
		 * @throws Exception
		 */
		public function ajax_file_upload() {
			if ( UM()->is_rate_limited( 'upload_file' ) ) {
				wp_send_json_error( __( 'Too many requests', 'ultimate-member' ) );
			}

			if ( ! is_user_logged_in() ) {
				// The guest token is created only here, when a guest really uploads a file.
				UM()->common()->guest()->get_guest_token( true );
			}

			$temp_dir = UM()->common()->filesystem()->get_user_temp_dir();
			if ( empty( $temp_dir ) ) {
				wp_send_json_error( __( 'Something went wrong with temp directory. Please try again.', 'ultimate-member' ) );
			}

			$ret['error'] = null;
			$ret          = array();

			$id      = sanitize_text_field( $_POST['key'] );
			$mode    = sanitize_key( $_POST['set_mode'] );
			$user_id = empty( $_POST['user_id'] ) ? null : absint( $_POST['user_id'] );

			/**
			 * Filters file upload checking nonce.
			 *
			 * @param {bool} $verify_nonce Verify nonce marker. Default true.
			 *
			 * @return {bool} Verify nonce marker.
			 *
			 * @since 1.3.x
			 * @hook um_file_upload_nonce
			 *
			 * @example <caption>Disable checking nonce on file upload.</caption>
			 * function my_file_upload_nonce( $verify_nonce ) {
			 *     // your code here
			 *     $verify_nonce = false;
			 *     return $verify_nonce;
			 * }
			 * add_filter( 'um_file_upload_nonce', 'my_file_upload_nonce' );
			 */
			$um_file_upload_nonce = apply_filters( 'um_file_upload_nonce', true );
			if ( $um_file_upload_nonce ) {
				$nonce     = sanitize_text_field( $_POST['_wpnonce'] );
				$timestamp = absint( $_POST['timestamp'] );

				if ( ! wp_verify_nonce( $nonce, 'um_upload_nonce-' . $timestamp . '-' . $id . '-' . $user_id . '-' . $mode ) && is_user_logged_in() ) {
					// This nonce is not valid.
					$ret['error'] = esc_html__( 'Invalid nonce', 'ultimate-member' );
					wp_send_json_error( $ret );
				}
			}

			if ( $user_id && is_user_logged_in() && ! UM()->common()->users()->can_current_user_edit_user( $user_id ) ) {
				$ret['error'] = esc_html__( 'You have no permission to edit this user', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			if ( $user_id && ! is_user_logged_in() ) {
				$ret['error'] = esc_html__( 'You have no permission to edit this user', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$form_id = absint( $_POST['set_id'] );

			UM()->fields()->set_id   = $form_id;
			UM()->fields()->set_mode = $mode;

			if ( ! is_user_logged_in() && 'profile' === $mode ) {
				$ret['error'] = esc_html__( 'You have no permission to edit this user', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			if ( null !== $user_id && 'register' === $mode ) {
				$ret['error'] = esc_html__( 'User has to be empty on registration', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$form_post = get_post( $form_id );
			// Invalid post ID. Maybe post doesn't exist.
			if ( empty( $form_post ) ) {
				$ret['error'] = esc_html__( 'Invalid form ID', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			if ( 'um_form' !== $form_post->post_type ) {
				$ret['error'] = esc_html__( 'Invalid form post type', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$form_status = get_post_status( $form_id );
			if ( 'publish' !== $form_status ) {
				$ret['error'] = esc_html__( 'Invalid form status', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$post_data = UM()->query()->post_data( $form_id );
			if ( ! array_key_exists( 'mode', $post_data ) || $mode !== $post_data['mode'] ) {
				$ret['error'] = esc_html__( 'Invalid form type', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			// For profiles only.
			if ( 'profile' === $mode && ! empty( $post_data['use_custom_settings'] ) && ! empty( $post_data['role'] ) ) {
				// Option "Apply custom settings to this form". Option "Make this profile form role-specific".
				// Show the first Profile Form with role selected, don't show profile forms below the page with other role-specific setting.
				$current_user_roles = UM()->roles()->get_all_user_roles( $user_id );
				if ( empty( $current_user_roles ) ) {
					$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
					wp_send_json_error( $ret );
				}

				$post_data['role'] = um_maybe_unserialize( $post_data['role'] );

				if ( is_array( $post_data['role'] ) ) {
					if ( ! count( array_intersect( $post_data['role'], $current_user_roles ) ) ) {
						$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
						wp_send_json_error( $ret );
					}
				} elseif ( ! in_array( $post_data['role'], $current_user_roles, true ) ) {
					$ret['error'] = esc_html__( 'You have no permission to edit this user through this form', 'ultimate-member' );
					wp_send_json_error( $ret );
				}
			}

			$id = sanitize_text_field( $_POST['key'] );

			if ( ! array_key_exists( 'custom_fields', $post_data ) || empty( $post_data['custom_fields'] ) ) {
				$ret['error'] = esc_html__( 'Invalid form fields', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			$custom_fields = um_maybe_unserialize( $post_data['custom_fields'] );
			if ( ! is_array( $custom_fields ) || ! array_key_exists( $id, $custom_fields ) ) {
				$ret['error'] = esc_html__( 'Invalid field metakey', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			if ( 'profile' === $mode && ! um_can_edit_field( $custom_fields[ $id ] ) ) {
				$ret['error'] = esc_html__( 'You have no permission to edit this field', 'ultimate-member' );
				wp_send_json_error( $ret );
			}

			if ( isset( $_FILES[ $id ]['name'] ) ) {
				if ( ! is_array( $_FILES[ $id ]['name'] ) ) {
					UM()->uploader()->replace_upload_dir = true;

					$uploaded = UM()->uploader()->upload_file( $_FILES[ $id ], $user_id, $id );

					UM()->uploader()->replace_upload_dir = false;

					if ( isset( $uploaded['error'] ) ) {
						$ret['error'] = $uploaded['error'];
					} else {
						$uploaded_file        = $uploaded['handle_upload'];
						$ret['url']           = $uploaded_file['url'];
						$ret['hash']          = md5( $uploaded_file['file_info']['basename'] . $user_id . $form_id . '_um_uploader_security_salt' . NONCE_KEY );
						$ret['temp_hash']     = $uploaded_file['temp_hash'];
						$ret['icon']          = UM()->files()->get_fonticon_by_ext( $uploaded_file['file_info']['ext'] );
						$ret['icon_bg']       = UM()->files()->get_fonticon_bg_by_ext( $uploaded_file['file_info']['ext'] );
						$ret['filename']      = $uploaded_file['file_info']['basename'];
						$ret['original_name'] = $uploaded_file['file_info']['original_name'];
						$ret['delete_nonce']  = wp_create_nonce( 'um_delete_temp_file' . $ret['filename'] );
					}
				}
			} else {
				$ret['error'] = esc_html__( 'A theme or plugin compatibility issue', 'ultimate-member' );
			}

			wp_send_json_success( $ret );
		}

		/**
		 * Allowed image types
		 *
		 * @return array
		 */
		function allowed_image_types() {
			/**
			 * UM hook
			 *
			 * @type filter
			 * @title um_allowed_image_types
			 * @description Extend allowed image types
			 * @input_vars
			 * [{"var":"$types","type":"array","desc":"Image ext types"}]
			 * @change_log
			 * ["Since: 2.0"]
			 * @usage add_filter( 'um_allowed_image_types', 'function_name', 10, 1 );
			 * @example
			 * <?php
			 * add_filter( 'um_allowed_image_types', 'my_allowed_image_types', 10, 1 );
			 * function my_allowed_image_types( $types ) {
			 *     // your code here
			 *     return $types;
			 * }
			 * ?>
			 */
			return apply_filters(
				'um_allowed_image_types',
				array(
					'png'  => 'PNG',
					'jpeg' => 'JPEG',
					'jpg'  => 'JPG',
					'webp' => 'WEBP',
				)
			);
		}


		/**
		 * Allowed file types
		 *
		 * @return mixed
		 */
		function allowed_file_types() {
			/**
			 * UM hook
			 *
			 * @type filter
			 * @title um_allowed_file_types
			 * @description Extend allowed File types
			 * @input_vars
			 * [{"var":"$types","type":"array","desc":"Files ext types"}]
			 * @change_log
			 * ["Since: 2.0"]
			 * @usage add_filter( 'um_allowed_file_types', 'function_name', 10, 1 );
			 * @example
			 * <?php
			 * add_filter( 'um_allowed_file_types', 'my_allowed_file_types', 10, 1 );
			 * function my_allowed_file_types( $types ) {
			 *     // your code here
			 *     return $types;
			 * }
			 * ?>
			 */
			return apply_filters( 'um_allowed_file_types', array(
				'pdf'   => 'PDF',
				'txt'   => 'Text',
				'csv'   => 'CSV',
				'doc'   => 'DOC',
				'docx'  => 'DOCX',
				'odt'   => 'ODT',
				'ods'   => 'ODS',
				'xls'   => 'XLS',
				'xlsx'  => 'XLSX',
				'zip'   => 'ZIP',
				'rar'   => 'RAR',
				'mp3'   => 'MP3',
				'jpg'   => 'JPG',
				'jpeg'  => 'JPEG',
				'png'   => 'PNG',
				'gif'   => 'GIF',
				'eps'   => 'EPS',
				'psd'   => 'PSD',
				'tif'   => 'TIF',
				'tiff'  => 'TIFF',
			) );
		}


		/**
		 * Get extension icon
		 *
		 * @param $extension
		 *
		 * @return string
		 */
		function get_fonticon_by_ext( $extension ) {
			if ( isset( $this->fonticon[$extension]['icon'] ) ) {
				return $this->fonticon[$extension]['icon'];
			} else {
				return $this->default_file_fonticon;
			}
		}


		/**
		 * Get extension icon background
		 *
		 * @param $extension
		 *
		 * @return string
		 */
		function get_fonticon_bg_by_ext( $extension ) {
			if ( isset( $this->fonticon[$extension]['color'] ) ) {
				return $this->fonticon[$extension]['color'];
			} else {
				return '#666';
			}
		}


		/**
		 * Setup upload directory
		 */
		function setup_paths() {

			$this->upload_dir = wp_upload_dir();

			$this->upload_basedir = $this->upload_dir['basedir'] . '/ultimatemember/';
			$this->upload_baseurl = $this->upload_dir['baseurl'] . '/ultimatemember/';

			/**
			 * UM hook
			 *
			 * @type filter
			 * @title um_upload_basedir_filter
			 * @description Change Uploads Basedir
			 * @input_vars
			 * [{"var":"$basedir","type":"string","desc":"Uploads basedir"}]
			 * @change_log
			 * ["Since: 2.0"]
			 * @usage add_filter( 'um_upload_basedir_filter', 'function_name', 10, 1 );
			 * @example
			 * <?php
			 * add_filter( 'um_upload_basedir_filter', 'my_upload_basedir', 10, 1 );
			 * function my_upload_basedir( $basedir ) {
			 *     // your code here
			 *     return $basedir;
			 * }
			 * ?>
			 */
			$this->upload_basedir = apply_filters( 'um_upload_basedir_filter', $this->upload_basedir );
			/**
			 * UM hook
			 *
			 * @type filter
			 * @title um_upload_baseurl_filter
			 * @description Change Uploads Base URL
			 * @input_vars
			 * [{"var":"$baseurl","type":"string","desc":"Uploads base URL"}]
			 * @change_log
			 * ["Since: 2.0"]
			 * @usage add_filter( 'um_upload_baseurl_filter', 'function_name', 10, 1 );
			 * @example
			 * <?php
			 * add_filter( 'um_upload_baseurl_filter', 'my_upload_baseurl', 10, 1 );
			 * function my_upload_baseurl( $baseurl ) {
			 *     // your code here
			 *     return $baseurl;
			 * }
			 * ?>
			 */
			$this->upload_baseurl = apply_filters( 'um_upload_baseurl_filter', $this->upload_baseurl );

			// @note : is_ssl() doesn't work properly for some sites running with load balancers
			// Check the links for more info about this bug
			// https://codex.wordpress.org/Function_Reference/is_ssl
			// http://snippets.webaware.com.au/snippets/wordpress-is_ssl-doesnt-work-behind-some-load-balancers/
			if ( is_ssl() || stripos( get_option( 'siteurl' ), 'https://' ) !== false
			     || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https' ) ) {
				$this->upload_baseurl = str_replace("http://", "https://",  $this->upload_baseurl);
			}

			$this->upload_temp = $this->upload_basedir . 'temp/';
			$this->upload_temp_url = $this->upload_baseurl . 'temp/';

			if ( ! file_exists( $this->upload_basedir ) ) {
				$old = umask(0);
				@mkdir( $this->upload_basedir, 0755, true );
				umask( $old );
			}

			if ( ! file_exists( $this->upload_temp ) ) {
				$old = umask(0);
				@mkdir( $this->upload_temp , 0755, true );
				umask( $old );
			}

		}


		/**
		 * Generate unique temp directory
		 *
		 * @return mixed
		 */
		function unique_dir(){
			$unique_number = UM()->validation()->generate();
			$array['dir'] = $this->upload_temp . $unique_number . '/';
			$array['url'] = $this->upload_temp_url . $unique_number . '/';
			return $array;
		}


		/**
		 * Get path only without file name
		 *
		 * @param $file
		 *
		 * @return string
		 */
		function path_only( $file ) {

			return trailingslashit( dirname( $file ) );
		}


		/**
		 * Fix image orientation
		 *
		 * @param $rotate
		 * @param $source
		 *
		 * @return resource
		 */
		function fix_image_orientation( $rotate, $source ) {
			if ( extension_loaded('exif') ) {
				$exif = @exif_read_data( $source );

				if ( isset( $exif['Orientation'] ) ) {
					switch ( $exif['Orientation'] ) {
						case 3:
							$rotate = imagerotate( $rotate, 180, 0 );
							break;

						case 6:
							$rotate = imagerotate( $rotate, -90, 0 );
							break;

						case 8:
							$rotate = imagerotate( $rotate, 90, 0 );
							break;
					}
				}
			}
			return $rotate;
		}


		/**
		 * Process an image
		 *
		 * @param $source
		 * @param $destination
		 * @param int $quality
		 *
		 * @return array
		 */
		function create_and_copy_image($source, $destination, $quality = 100) {

			$info = @getimagesize($source);

			if ($info['mime'] == 'image/jpeg'){

				$image = imagecreatefromjpeg( $source );

			} else if ($info['mime'] == 'image/gif'){

				$image = imagecreatefromgif( $source );

			} else if ($info['mime'] == 'image/png'){

				$image = imagecreatefrompng( $source );
				imagealphablending( $image, false );
				imagesavealpha( $image, true );

			}

			list($w, $h) = @getimagesize( $source );
			if ( $w > UM()->options()->get('image_max_width') ) {

				$ratio = round( $w / $h, 2 );
				$new_w = UM()->options()->get('image_max_width');
				$new_h = round( $new_w / $ratio, 2 );

				if ( $info['mime'] == 'image/jpeg' ||  $info['mime'] == 'image/gif' ){

					$image_p = imagecreatetruecolor( $new_w, $new_h );
					imagecopyresampled( $image_p, $image, 0, 0, 0, 0, $new_w, $new_h, $w, $h );
					$image_p = $this->fix_image_orientation( $image_p, $source );

				}else if( $info['mime'] == 'image/png' ){

					$srcImage = $image;
					$targetImage = imagecreatetruecolor( $new_w, $new_h );
					imagealphablending( $targetImage, false );
					imagesavealpha( $targetImage, true );
					imagecopyresampled( $targetImage, $srcImage,   0, 0, 0, 0, $new_w, $new_h, $w, $h );

				}

				if ( $info['mime'] == 'image/jpeg' ){
					$has_copied = imagejpeg( $image_p, $destination, $quality );
				}else if ( $info['mime'] == 'image/gif' ){
					$has_copied = imagegif( $image_p, $destination );
				}else if ( $info['mime'] == 'image/png' ){
					$has_copied = imagepng( $targetImage, $destination, 0 ,PNG_ALL_FILTERS);
				}

				$info['um_has_max_width'] = 'custom';
				$info['um_has_copied'] = $has_copied ? 'yes':'no';

			} else {

				$image = $this->fix_image_orientation( $image, $source );

				if ( $info['mime'] == 'image/jpeg' ){
					$has_copied = imagejpeg( $image, $destination, $quality );
				}else if ( $info['mime'] == 'image/gif' ){
					$has_copied = imagegif( $image, $destination );
				}else if ( $info['mime'] == 'image/png' ){
					$has_copied = imagepng( $image , $destination , 0 ,PNG_ALL_FILTERS);
				}

				$info['um_has_max_width'] = 'default';
				$info['um_has_copied'] = $has_copied ? 'yes':'no';
			}

			return $info;
		}


		/**
		 * Process a file
		 *
		 * @param $source
		 * @param $destination
		 */
		function upload_temp_file( $source, $destination ) {

			move_uploaded_file( $source, $destination );
		}


		/**
		 * Process a temp upload
		 *
		 * @param $source
		 * @param $destination
		 * @param int $quality
		 *
		 * @return string
		 */
		function new_image_upload_temp( $source, $destination, $quality = 100 ){

			$unique_dir = $this->unique_dir();

			$this->make_dir( $unique_dir['dir'] );

			$info = $this->create_and_copy_image( $source, $unique_dir['dir'] . $destination, $quality );

			$url = $unique_dir['url'] . $destination ;

			return $url;

		}


		/**
		 * Process a temp upload for files
		 *
		 * @param $source
		 * @param $destination
		 *
		 * @return string
		 */
		function new_file_upload_temp( $source, $destination ){

			$unique_dir = $this->unique_dir();

			$this->make_dir( $unique_dir['dir'] );

			$this->upload_temp_file( $source, $unique_dir['dir'] . $destination );

			$url = $unique_dir['url'] . $destination;

			return $url;

		}


		/**
		 * Make a Folder
		 *
		 * @param $dir
		 */
		function make_dir( $dir ) {
			$old = umask(0);
			@mkdir( $dir, 0755, true);
			umask( $old );
		}


		/**
		 * Get extension by mime type
		 *
		 * @param $mime
		 *
		 * @return mixed
		 */
		function get_extension_by_mime_type( $mime ) {
			$split = explode('/', $mime );
			return $split[1];
		}


		/**
		 * Get file data
		 *
		 * @param $file
		 *
		 * @return mixed
		 */
		function get_file_data( $file ) {
			$array['size'] = filesize( $file );
			return $array;
		}


		/**
		 * Get image data
		 *
		 * @param $file
		 *
		 * @return mixed
		 */
		function get_image_data( $file ) {

			$finfo = finfo_open( FILEINFO_MIME_TYPE );

			$mime_type = finfo_file( $finfo, $file );

			if( function_exists('exif_imagetype') ){

				$array_exif_image_mimes = array( IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG );

				$allowed_types = apply_filters('um_image_upload_allowed_exif_mimes', $array_exif_image_mimes );

				if( ! in_array( @exif_imagetype( $file ), $allowed_types ) ) {

					$array['invalid_image'] = true;

					return $array;
				}

			}else{

				$array_image_mimes = array('image/jpeg','image/png','image/gif');

				$allowed_types = apply_filters('um_image_upload_allowed_mimes', $array_image_mimes );

				if ( ! in_array( $mime_type, $allowed_types ) ) {

					$array['invalid_image'] = true;

					return $array;
				}

			}

			$array['size'] = filesize( $file );

			$image_data = @getimagesize( $file );

			$array['image'] = $image_data;

			$array['invalid_image'] = false;

			list($width, $height, $type, $attr) = $image_data;

			$array['width'] = $width;

			$array['height'] = $height;

			$array['ratio'] = $width / $height;

			$array['extension'] = $this->get_extension_by_mime_type( $mime_type );


			return $array;
		}


		/**
		 * If a value exists in comma seperated list
		 *
		 * @param $value
		 * @param $array
		 *
		 * @return bool
		 */
		function in_array( $value, $array ) {

			if ( in_array( $value, explode(',', $array ) ) ){
				return true;
			}

			return false;
		}

		/**
		 * Delete a main user photo
		 *
		 * @param $user_id
		 * @param $type
		 */
		function delete_core_user_photo( $user_id, $type ) {

			delete_user_meta( $user_id, $type );

			/**
			 * UM hook
			 *
			 * @type action
			 * @title um_after_remove_{$type}
			 * @description Make some actions after remove file
			 * @input_vars
			 * [{"var":"$user_id","type":"int","desc":"User ID"}]
			 * @change_log
			 * ["Since: 2.0"]
			 * @usage add_action( 'um_after_remove_{$type}', 'function_name', 10, 1 );
			 * @example
			 * <?php
			 * add_action( 'um_after_remove_{$type}', 'my_after_remove_file', 10, 1 );
			 * function my_after_remove_file( $user_id ) {
			 *     // your code here
			 * }
			 * ?>
			 */
			do_action( "um_after_remove_{$type}", $user_id );

			$dir = $this->upload_basedir . $user_id . DIRECTORY_SEPARATOR;
			$prefix = $type;
			chdir($dir);
			$matches = glob($prefix.'*',GLOB_MARK);

			if( is_array($matches) && !empty($matches)) {
				foreach($matches as $match) {
					if( is_file($dir.$match) ) unlink($dir.$match);
				}
			}

			if ( count(glob("$dir/*")) === 0) {
				rmdir( $dir );
			}

			UM()->user()->remove_cache( $user_id );
		}


		/**
		 * Resize a local image
		 *
		 * @param $file
		 * @param $crop
		 *
		 * @return string
		 */
		function resize_image( $file, $crop ) {

			$targ_x1 = $crop[0];
			$targ_y1 = $crop[1];
			$targ_x2 = $crop[2];
			$targ_y2 = $crop[3];

			$info = @getimagesize( $file );

			if ( $info['mime'] == 'image/gif' ) {

				$img_r = imagecreatefromgif( $file );
				$dst_r = imagecreatetruecolor( $targ_x2, $targ_y2 );
				imagecopy( $dst_r, $img_r, 0, 0, $targ_x1, $targ_y1, $targ_x2, $targ_y2 );
				imagegif( $dst_r, $this->path_only( $file ) . basename( $file ) );

			} elseif ( $info['mime'] == 'image/png' ) {

				$img_r = imagecreatefrompng( $file );
				$dst_r = imagecreatetruecolor( $targ_x2, $targ_y2 );
				imagealphablending( $dst_r, false);
				imagesavealpha( $dst_r, true);
				imagecopy( $dst_r, $img_r, 0, 0, $targ_x1, $targ_y1, $targ_x2, $targ_y2 );
				imagepng( $dst_r, $this->path_only( $file ) . basename( $file ) );

			} else {

				$img_r = imagecreatefromjpeg( $file );
				$dst_r = imagecreatetruecolor( $targ_x2, $targ_y2 );
				imagecopy( $dst_r, $img_r, 0, 0, $targ_x1, $targ_y1, $targ_x2, $targ_y2 );
				imagejpeg( $dst_r, $this->path_only( $file ) . basename( $file ), 100 );

			}

			$split = explode('/ultimatemember/temp/', $file );
			return $this->upload_temp_url . $split[1];
		}


		/**
		 * Make a user folder for uploads
		 *
		 * @param $user_id
		 */
		function new_user( $user_id ) {
			if ( !file_exists( $this->upload_basedir . $user_id . '/' ) ) {
				$old = umask(0);
				@mkdir( $this->upload_basedir . $user_id . '/' , 0755, true);
				umask($old);
			}
		}

		/**
		 * Remove a directory
		 *
		 * @param $dir
		 */
		function remove_dir( $dir ) {
			if ( file_exists( $dir ) ) {
				foreach ( glob($dir . '/*') as $file ) {
					if ( is_dir( $file ) ) {
						$this->remove_dir( $file );
					} else {
						unlink( $file );
					}
				}

				rmdir( $dir );
			}
		}


		/**
		 * Remove old files
		 * @param string $dir							Path to directoty.
		 * @param int|string $timestamp		Unix timestamp or PHP relative time. All older files will be removed.
		 */
		function remove_old_files( $dir, $timestamp = NULL ) {

			$removed_files = array();

			if ( empty( $timestamp ) ) {
				$timestamp = strtotime( '-1 day' );
			}
			elseif ( is_string( $timestamp ) && !is_numeric( $timestamp ) ) {
				$timestamp = strtotime( $timestamp );
			}

			if ( $timestamp && is_dir( $dir ) ) {

				$files = glob( $dir . '/*' );

				foreach ( (array) $files as $file ) {
					if ( in_array( wp_basename( $file ), array('.', '..') ) ) {
						continue;
					}
					elseif ( is_dir( $file ) ) {
						$this->remove_old_files( $file, $timestamp );
					}
					elseif ( is_file( $file ) ) {
						$fileatime = fileatime( $file );
						if ( $fileatime && $fileatime < (int) $timestamp ) {
							unlink( $file );
							$removed_files[] = $file;
						}
					}
				}
			}

			return $removed_files;
		}

		/**
		 * Get the list of profile/cover sizes
		 *
		 * @param string $type
		 *
		 * @return array
		 */
		function get_profile_photo_size( $type ) {
			$sizes = UM()->options()->get( $type );

			if ( ! empty( $sizes ) && is_array( $sizes ) ) {
				$sizes = array_combine( $sizes, $sizes );

				if ( $type == 'cover_thumb_sizes' ) {
					foreach ( $sizes as $key => $value ) {
						$sizes[ $key ] = $value . 'px';
					}
				} elseif ( $type == 'photo_thumb_sizes' ) {
					foreach ( $sizes as $key => $value ) {
						$sizes[ $key ] = $value . 'x' . $value . 'px';
					}
				}
			} else {
				$sizes = array();
				$sizes['original'] = __( 'Original size', 'ultimate-member' );
			}

			return $sizes;
		}

		/**
		 * Get the "Image Quality" setting (Settings > General > Uploads) for the uploaded photos and their thumbnails.
		 *
		 * @since 2.15.0
		 *
		 * @return int|null Quality from 1 to 100. Null if the setting is empty or out of range: the image editor keeps
		 *                  the WordPress default then.
		 */
		public function get_image_quality() {
			$quality = absint( UM()->options()->get( 'image_compression' ) );
			if ( $quality < 1 || $quality > 100 ) {
				return null;
			}

			return $quality;
		}

		/**
		 * Create the thumbnails of a profile or cover photo at the "Image Quality" setting.
		 *
		 * WP_Image_Editor::resize() resets the quality to the filtered default for each size (WordPress 6.8+), so a
		 * WP_Image_Editor::set_quality() call doesn't reach the thumbnails. The setting is passed through the
		 * `wp_editor_set_quality` filter while the thumbnails are created. For JPEG images, a `jpeg_quality` filter
		 * of the site still applies after it.
		 *
		 * @since 2.15.0
		 *
		 * @param string $file_path Absolute path of the photo. The thumbnails are saved next to it.
		 * @param int[]  $widths    Thumbnail widths in px, e.g. the `photo_thumb_sizes` or `cover_thumb_sizes` setting.
		 *
		 * @return array|false Data of the created thumbnails, see WP_Image_Editor::multi_resize(). False if the photo
		 *                     can't be opened.
		 */
		public function create_photo_thumbnails( $file_path, $widths ) {
			$image = wp_get_image_editor( $file_path );
			if ( is_wp_error( $image ) ) {
				return false;
			}

			$sizes = array();
			foreach ( (array) $widths as $width ) {
				$sizes[] = array( 'width' => $width );
			}

			$quality = $this->get_image_quality();
			if ( null === $quality ) {
				return $image->multi_resize( $sizes );
			}

			$set_quality = static function () use ( $quality ) {
				return $quality;
			};
			add_filter( 'wp_editor_set_quality', $set_quality );
			$thumbnails = $image->multi_resize( $sizes );
			remove_filter( 'wp_editor_set_quality', $set_quality );

			return $thumbnails;
		}

		/**
		 * New user upload
		 *
		 * @param $user_id
		 * @param $source
		 * @param $key
		 *
		 * @deprecated 2.1.0
		 *
		 * @return string
		 */
		public function new_user_upload( $user_id, $source, $key ) {
			_deprecated_function( __METHOD__, '2.1.0' );
			return '';
		}

		/**
		 * Format Bytes
		 *
		 * @deprecated 2.8.7
		 * @param $size
		 * @param int $precision
		 *
		 * @return string
		 */
		public function format_bytes( $size, $precision = 1 ) {
			_deprecated_function( __METHOD__, '2.8.7', '\um\common\Filesystem::format_bytes()' );
			return \um\common\Filesystem::format_bytes( $size, $precision );
		}

		/**
		 * This function will delete file upload from server
		 *
		 * @deprecated 2.15.0
		 *
		 * @param string $src
		 *
		 * @return bool
		 */
		public function delete_file( $src ) {
			_deprecated_function( __METHOD__, '2.15.0', 'wp_delete_file()' );

			if ( strstr( $src, '?' ) ) {
				$splitted = explode( '?', $src );
				$src = $splitted[0];
			}

			$is_temp = um_is_temp_upload( $src );
			if ( $is_temp ) {
				unlink( $is_temp );
				return true;
			} else {
				return false;
			}
		}
	}
}
