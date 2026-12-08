<?php
namespace um\common;

use Random\RandomException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'um\common\Guest' ) ) {

	/**
	 * Class Guest
	 *
	 * @package um\common
	 */
	class Guest {

		/**
		 * @var string
		 */
		private static $key = 'um_guest_token';

		/**
		 * @var float|int
		 */
		private static $expiration = DAY_IN_SECONDS;

		/**
		 * Guard flag to ensure cookie regeneration only happens once per request cycle.
		 *
		 * @var bool
		 */
		private static $regenerated = false;

		/**
		 * Guest token validated or created in the current request.
		 *
		 * The cookie created in the current request isn't available in `$_COOKIE` until the next request,
		 * so the token is cached here to make all the following calls in the same request use the same token.
		 *
		 * @var string|null
		 */
		private static $current_token = null;

		/**
		 * Guest constructor.
		 */
		public function __construct() {
			// The guest token isn't created on page load anymore. It's created lazily on the first file upload
			// by a guest, see `get_guest_token( true )`. So bots and visitors who never upload files don't get
			// the cookie, DB row and no-cache headers, and full-page caching keeps working.
			add_action( 'wp_logout', array( &$this, 'flush_cookies' ) );
			add_action( 'wp_login', array( &$this, 'flush_cookies' ) );
		}

		/**
		 * Created the guest token on every page load for not logged-in users.
		 *
		 * @deprecated 2.15.0 The token is created only when a guest uploads a file. Use `get_guest_token( true )`.
		 *
		 * @return void
		 * @throws RandomException
		 */
		public function set_guest_token() {
			_deprecated_function( __METHOD__, '2.15.0', 'UM()->common()->guest()->get_guest_token( true )' );

			if ( wp_doing_cron() || UM()->is_ajax() ) {
				return;
			}

			if ( is_user_logged_in() ) {
				if ( isset( $_COOKIE[ self::$key ] ) ) {
					// flush cookies after login
					$this->flush_cookies();
				}
			} elseif ( ! isset( $_COOKIE[ self::$key ] ) ) {
				self::generate_token();
			}
		}

		/**
		 * @return string
		 * @throws RandomException
		 */
		private static function generate_token() {
			$guest_token = bin2hex( random_bytes( 32 ) ); // More secure than uniqid()

			self::insert_token( $guest_token );

			// Set HTTP-only cookie
			UM()::setcookie( self::$key, $guest_token, time() + self::$expiration, '/' ); // 1-day expiry, `Secure` flag on HTTPS

			self::$current_token = $guest_token;

			return $guest_token;
		}

		/**
		 * Get the current guest token.
		 *
		 * By default, it only reads and validates the existing token. The token is created only when `$create` is true,
		 * that should be used only in places where a guest really needs it (file upload handlers).
		 *
		 * @since 2.15.0 Added `$create` argument.
		 *
		 * @param bool $create Whether to create a new token if there isn't a valid one. Default false.
		 *
		 * @return string|null Guest token or null if the user is logged in or there isn't a valid token.
		 * @throws RandomException
		 */
		public function get_guest_token( $create = false ) {
			global $wpdb;

			if ( is_user_logged_in() ) {
				return null;
			}

			if ( ! is_null( self::$current_token ) ) {
				return self::$current_token;
			}

			if ( ! isset( $_COOKIE[ self::$key ] ) ) {
				return $create ? self::generate_token() : null;
			}

			$guest_token = sanitize_text_field( $_COOKIE[ self::$key ] );
			$guest_data  = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT *
					FROM {$wpdb->prefix}um_guest_tokens
					WHERE token = %s",
					$guest_token
				)
			);

			// Extra Security: Verify IP and User-Agent
			wp_fix_server_vars();

			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0'; // Capture IP
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : 'undefined'; // Capture browser details

			$is_invalid = ! $guest_data || $guest_data->ip_address !== $ip_address || $guest_data->user_agent !== $user_agent;

			if ( $is_invalid ) {
				if ( ! $create ) {
					return null;
				}

				// If we haven't already attempted recovery in this request, reset cookie and issue a fresh token.
				if ( ! self::$regenerated ) {
					self::$regenerated = true;
					$this->flush_cookies();
					return self::generate_token();
				}

				// Prevent infinite loops or continuous regeneration in the same request, because possible hijacking attempt.
				return null;
			}

			self::$current_token = $guest_token;

			return $guest_token;
		}

		/**
		 * @return void
		 */
		public static function set_download_attempts() {
			global $wpdb;

			$guest_token = UM()->common()->guest()->get_guest_token();
			if ( empty( $guest_token ) ) {
				return;
			}

			wp_fix_server_vars();
			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0'; // Capture IP

			// Log this download attempt
			$wpdb->insert(
				"{$wpdb->prefix}um_guest_download_attempts",
				array(
					'token'      => $guest_token,
					'ip_address' => $ip_address,
				),
				array(
					'%s',
					'%s',
				)
			);
		}

		/**
		 * @return bool|null
		 */
		public static function check_excessive_downloads() {
			global $wpdb;

			$guest_token = UM()->common()->guest()->get_guest_token();
			if ( empty( $guest_token ) ) {
				return null;
			}

			wp_fix_server_vars();
			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0'; // Capture IP
			$interval   = apply_filters( 'um_guest_download_attempts_limit_interval', 5 );
			$limit      = apply_filters( 'um_guest_download_attempts_limit', 5 );

			// Check for excessive downloads (e.g., max 5 downloads per 5 minutes)
			$download_count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*)
					FROM {$wpdb->prefix}um_guest_download_attempts
					WHERE token = %s AND
						  ip_address = %s AND
						  request_time > NOW() - INTERVAL %d MINUTE",
					$guest_token,
					$ip_address,
					$interval
				)
			);

			return $download_count >= $limit;
		}

		/**
		 * Flush cookies for secure access to temp uploaded files.
		 * @return void
		 */
		public function flush_cookies() {
			self::$current_token = null;

			if ( ! isset( $_COOKIE[ self::$key ] ) ) {
				return;
			}

			UM()::setcookie( self::$key, false, 0, '/' );
		}

		private static function insert_token( $guest_token ) {
			global $wpdb;

			wp_fix_server_vars();

			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0'; // Capture IP
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : 'undefined'; // Capture browser details

			// Store token in the database
			$wpdb->insert(
				"{$wpdb->prefix}um_guest_tokens",
				array(
					'token'      => $guest_token,
					'ip_address' => $ip_address,
					'user_agent' => $user_agent,
				),
				array(
					'%s',
					'%s',
					'%s',
				)
			);
		}

		/**
		 * @return bool
		 * @throws RandomException
		 */
		public function verify_guest_token( $token ) {
			return $this->get_guest_token() === $token;
		}
	}
}
