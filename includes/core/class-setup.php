<?php
namespace um\core;

use WP_User_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'um\core\Setup' ) ) {

	/**
	 * Class Setup
	 *
	 * @package um\core
	 */
	class Setup {

		/**
		 * Run setup.
		 */
		public function run_setup() {
			$this->create_db();
			$this->install_basics();
			$this->install_default_forms();
			$this->set_default_settings();
			$this->set_default_options();
			$this->set_default_role_meta();
			$this->set_default_user_status();
		}

		/**
		 * Store the options that are read on every request with their default values.
		 *
		 * A stored option is autoloaded, while a missing one costs a database query on every request. Existing values
		 * are kept. Runs on activation and after an update (see `UM::maybe_version_upgrade()`).
		 *
		 * @since 2.15.1
		 */
		public function set_default_options() {
			$defaults = array(
				'um_roles'               => array(),
				'um_api_key_option_ids'  => array(),
				'um_flush_rewrite_rules' => 0,
			);

			foreach ( $defaults as $option => $value ) {
				add_option( $option, $value, '', true );
			}
		}

		/**
		 * Create custom DB tables.
		 */
		public function create_db() {
			global $wpdb;

			$charset_collate = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE {$wpdb->prefix}um_metadata (
umeta_id bigint(20) unsigned NOT NULL auto_increment,
user_id bigint(20) unsigned NOT NULL default '0',
um_key varchar(255) default NULL,
um_value longtext default NULL,
PRIMARY KEY  (umeta_id),
KEY user_id_indx (user_id),
KEY meta_key_indx (um_key),
KEY meta_value_indx (um_value(191))
) $charset_collate;
CREATE TABLE {$wpdb->prefix}um_guest_tokens (
id bigint(20) unsigned NOT NULL auto_increment,
token varchar(64) NOT NULL UNIQUE,
ip_address varchar(45),
user_agent text,
created_at timestamp DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY  (id)
) $charset_collate;
CREATE TABLE {$wpdb->prefix}um_guest_download_attempts (
id bigint(20) unsigned NOT NULL auto_increment,
token varchar(64) NOT NULL,
ip_address varchar(45),
request_time timestamp DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY  (id)
) $charset_collate;";

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
		}

		/**
		 * Basics.
		 */
		public function install_basics() {
			if ( ! get_option( '__ultimatemember_sitekey' ) ) {
				update_option( '__ultimatemember_sitekey', str_replace( array( 'http://', 'https://' ), '', sanitize_user( get_bloginfo( 'url' ) ) ) . '-' . wp_generate_password( 20, false ) );
			}
		}

		/**
		 * Default Forms.
		 */
		public function install_default_forms() {
			if ( current_user_can( 'manage_options' ) && ! get_option( 'um_is_installed' ) ) {
				$options = get_option( 'um_options', array() );

				update_option( 'um_is_installed', 1 );

				//Install default options
				foreach ( UM()->config()->settings_defaults as $key => $value ) {
					$options[ $key ] = $value;
				}

				// Install Core Forms.
				foreach ( UM()->config()->core_forms as $id ) {
					// If page does not exist - create it.
					$page_exists = UM()->query()->find_post_id( 'um_form', '_um_core', $id );
					if ( ! $page_exists ) {

						if ( 'register' === $id ) {
							$title = 'Default Registration';
						} elseif ( 'login' === $id ) {
							$title = 'Default Login';
						} else {
							$title = 'Default Profile';
						}

						$form = array(
							'post_type'   => 'um_form',
							'post_title'  => $title,
							'post_status' => 'publish',
							'post_author' => get_current_user_id(),
						);

						$form_id = wp_insert_post( $form );

						foreach ( UM()->config()->core_form_meta[ $id ] as $meta_key => $meta_value ) {
							update_post_meta( $form_id, $meta_key, $meta_value );
						}

						$core_forms[ $id ] = $form_id;
					}
					/** DONE **/
				}

				if ( isset( $core_forms ) ) {
					update_option( 'um_core_forms', $core_forms );
				}

				// Install Core Directories.
				foreach ( UM()->config()->core_directories as $id ) {
					// If page does not exist - create it.
					$page_exists = UM()->query()->find_post_id( 'um_directory', '_um_core', $id );
					if ( ! $page_exists ) {

						$title = 'Members';

						$form = array(
							'post_type'   => 'um_directory',
							'post_title'  => $title,
							'post_status' => 'publish',
							'post_author' => get_current_user_id(),
						);

						$form_id = wp_insert_post( $form );

						foreach ( UM()->config()->core_directory_meta[ $id ] as $meta_key => $meta_value ) {
							update_post_meta( $form_id, $meta_key, $meta_value );
						}

						$core_directories[ $id ] = $form_id;
					}
					/** DONE **/
				}

				if ( isset( $core_directories ) ) {
					update_option( 'um_core_directories', $core_directories );
				}

				update_option( 'um_options', $options );
			}
		}

		/**
		 * Install Pre-defined pages with shortcodes.
		 */
		public function install_default_pages() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$core_forms       = get_option( 'um_core_forms', array() );
			$core_directories = get_option( 'um_core_directories', array() );

			$setup_shortcodes = array_merge( $core_forms, $core_directories );

			// Install Core Pages.
			$core_pages = array();
			foreach ( UM()->config()->core_pages as $slug => $array ) {

				$page_exists = UM()->query()->find_post_id( 'page', '_um_core', $slug );
				if ( $page_exists ) {
					$core_pages[ $slug ] = $page_exists;
					continue;
				}

				// If page does not exist - create it.
				$content = '';
				if ( 'logout' === $slug ) {
					$content = '';
				} elseif ( 'account' === $slug ) {
					$content = '[ultimatemember_account]';
				} elseif ( 'password-reset' === $slug ) {
					$content = '[ultimatemember_password]';
				} elseif ( 'user' === $slug ) {
					$content = '[ultimatemember form_id="' . $setup_shortcodes['profile'] . '"]';
				} elseif ( ! empty( $setup_shortcodes[ $slug ] ) ) {
					$content = '[ultimatemember form_id="' . $setup_shortcodes[ $slug ] . '"]';
				}

				/** This filter is documented in includes/core/class-setup.php */
				$content = apply_filters( 'um_setup_predefined_page_content', $content, $slug );

				$user_page = array(
					'post_title'     => $array['title'],
					'post_content'   => $content,
					'post_name'      => $slug,
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_author'    => get_current_user_id(),
					'comment_status' => 'closed',
				);

				$post_id = wp_insert_post( $user_page );
				update_post_meta( $post_id, '_um_core', $slug );

				$core_pages[ $slug ] = $post_id;
			}

			$options = get_option( 'um_options', array() );

			foreach ( $core_pages as $slug => $page_id ) {
				$key             = UM()->options()->get_predefined_page_option_key( $slug );
				$options[ $key ] = $page_id;
			}

			update_option( 'um_options', $options );

			// reset rewrite rules after first install of core pages
			UM()->rewrite()->reset_rules();
		}

		public function predefined_page( $slug, $with_rewrite = true ) {
			$page_exists = UM()->query()->find_post_id( 'page', '_um_core', $slug );
			if ( $page_exists ) {
				return;
			}

			$predefined_pages = UM()->config()->get( 'predefined_pages' );
			if ( empty( $predefined_pages ) || ! array_key_exists( $slug, $predefined_pages ) ) {
				return;
			}

			$data = $predefined_pages[ $slug ];

			if ( empty( $data['title'] ) ) {
				return;
			}

			$content = ! empty( $data['content'] ) ? $data['content'] : '';
			/**
			 * Filters Ultimate Member predefined pages content when set up the predefined page.
			 *
			 * @param {string} $content Predefined page content.
			 * @param {string} $slug    Predefined page slug (key).
			 *
			 * @return {string} Predefined page content.
			 *
			 * @since 2.1.0
			 * @hook um_setup_predefined_page_content
			 *
			 * @example <caption>Set Ultimate Member predefined pages content with key = 'my_page_key'.</caption>
			 * function my_um_setup_predefined_page_content( $content, $slug ) {
			 *     // your code here
			 *     if ( 'my_page_key' === $slug ) {
			 *         $content = __( 'My Page content', 'my-translate-key' );
			 *     }
			 *     return $pages;
			 * }
			 * add_filter( 'um_setup_predefined_page_content', 'my_um_setup_predefined_page_content' );
			 */
			$content = apply_filters( 'um_setup_predefined_page_content', $content, $slug );

			$user_page = array(
				'post_title'     => $data['title'],
				'post_content'   => $content,
				'post_name'      => $slug,
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_author'    => get_current_user_id(),
				'comment_status' => 'closed',
			);

			$post_id = wp_insert_post( $user_page );
			if ( empty( $post_id ) || is_wp_error( $post_id ) ) {
				return;
			}

			update_post_meta( $post_id, '_um_core', $slug );

			UM()->options()->update( UM()->options()->get_predefined_page_option_key( $slug ), $post_id );

			if ( $with_rewrite ) {
				// Reset rewrite rules after page creation and option upgrade.
				UM()->rewrite()->reset_rules();
			}
		}

		/**
		 * Set default UM settings.
		 */
		public function set_default_settings() {
			$options = get_option( 'um_options', array() );

			foreach ( UM()->config()->settings_defaults as $key => $value ) {
				//set new options to default
				if ( ! isset( $options[ $key ] ) ) {
					$options[ $key ] = $value;
				}
			}

			update_option( 'um_options', $options );
		}

		/**
		 * Set UM roles meta to Default WP roles.
		 */
		public function set_default_role_meta() {
			foreach ( UM()->config()->default_roles_metadata as $role => $meta ) {
				add_option( "um_role_{$role}_meta", $meta );
			}
		}

		/**
		 * Set accounts without account_status meta to 'approved' status.
		 *
		 * @since 2.4.2
		 */
		public function set_default_user_status() {
			$total_users = UM()->common()->users()::get_empty_status_users();
			if ( empty( $total_users ) ) {
				return;
			}

			// If there are some users without `account_status` then run the first async batch for update.
			$batch_size = 50; // See the class constant value `\um\common\actions\Users::BATCH_SIZE`.
			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_set_default_account_status', // See the class constant value `\um\common\actions\Users::BATCH_ACTION`.
				array(
					'page'  => 1,
					'total' => $total_users,
					'pages' => ceil( $total_users / $batch_size ),
				)
			);
		}

		/**
		 * Build the Font Awesome icons list and store it in the `um_icons_list` option when it's missing or outdated.
		 *
		 * @since 2.8.6
		 * @since 2.14.1 uses `build_icons_list()` to operate with the fontawesome files.
		 *
		 * @return array The icons list. Always an array, even if the option couldn't be stored.
		 */
		public function set_icons_options() {
			$fa_version    = get_option( 'um_fa_version' );
			$um_icons_list = get_option( 'um_icons_list' );

			if ( empty( $um_icons_list ) || ! is_array( $um_icons_list ) || UM()->admin()->enqueue()::$fa_version !== $fa_version ) {
				update_option( 'um_fa_version', UM()->admin()->enqueue()::$fa_version, false );

				$um_icons_list = $this->build_icons_list();

				update_option( 'um_icons_list', $um_icons_list, false );
			}

			return $um_icons_list;
		}

		/**
		 * Get the Font Awesome icons list.
		 *
		 * Falls back to the list built in memory when the `um_icons_list` option can't be stored or read back
		 * (e.g. `option_value` column too small, DB write error, broken object cache).
		 *
		 * @since 2.14.1
		 *
		 * @return array
		 */
		public function get_icons_list() {
			static $um_icons_list = null;

			if ( null === $um_icons_list ) {
				$um_icons_list = $this->set_icons_options();
				if ( ! is_array( $um_icons_list ) ) {
					$um_icons_list = array();
				}
			}

			return $um_icons_list;
		}

		/**
		 * Build the icons list from the Font Awesome metadata.
		 *
		 * @since 2.14.1
		 *
		 * @return array
		 */
		private function build_icons_list() {
			$common_icons = array();

			$icons = file_get_contents( UM_PATH . 'assets/libs/fontawesome/metadata/icons.json' );
			$icons = false !== $icons ? json_decode( $icons ) : null;
			if ( ! is_object( $icons ) ) {
				return $common_icons;
			}

			foreach ( $icons as $key => $data ) {
				if ( ! isset( $data->styles ) ) {
					continue;
				}

				foreach ( $data->styles as $style ) {
					$style_class = '';
					if ( 'solid' === $style ) {
						$style_class = 'fas fa-';
					} elseif ( 'regular' === $style ) {
						$style_class = 'far fa-';
					} elseif ( 'brands' === $style ) {
						$style_class = 'fab fa-';
					}

					$label  = count( $data->styles ) > 1 ? $data->label . ' (' . $style . ')' : $data->label;
					$search = array_unique( array_merge( $data->search->terms, array( $key, strtolower( $data->label ) ) ) );

					$common_icons[ $style_class . $key ] = array(
						'label'  => $label,
						'search' => $search,
					);
				}
			}

			return $common_icons;
		}
	}
}
