<?php
namespace um\common;

use WP_Error;
use WP_Session_Tokens;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Users
 *
 * @package um\common
 */
class Users {

	public function hooks() {
		add_filter( 'illegal_user_logins', array( &$this, 'filter_illegal_user_logins' ) );
		add_filter( 'user_has_cap', array( &$this, 'map_caps_by_role' ), 10, 3 );
		add_filter( 'editable_roles', array( &$this, 'restrict_roles' ) );
	}

	/**
	 * Integrates the "Blacklist Words" setting with the native WordPress functionality.
	 *
	 * @since 2.13.0
	 *
	 * @param array $usernames Array of disallowed usernames.
	 * @return array
	 */
	public function filter_illegal_user_logins( $usernames ) {
		$blocked_words = (string) UM()->options()->get( 'blocked_words' );
		if ( $blocked_words ) {
			$um_usernames = array_map( 'trim', explode( "\n", strtolower( $blocked_words ) ) );

			if ( is_user_logged_in() ) {
				// Exclude the current user's login from the list of blocked usernames. Because it blocks the current user edit profile.
				$current_userdata = get_userdata( get_current_user_id() );
				$current_login    = $current_userdata->user_login;

				$um_usernames = array_diff( $um_usernames, array( $current_login, strtolower( $current_login ) ) );
			}

			$usernames = array_unique( array_merge( $usernames, $um_usernames ) );
		}
		return $usernames;
	}

	/**
	 * Restrict the edit/delete users via wp-admin screen due UM role capabilities
	 *
	 * @param bool[]   $allcaps Array of key/value pairs where keys represent a capability name
	 *                          and boolean values represent whether the user has that capability.
	 * @param string[] $caps    Required primitive capabilities for the requested capability.
	 * @param array    $args    {
	 *     Arguments that accompany the requested capability check.
	 *
	 *     @type string $0 Requested capability.
	 *     @type int    $1 Concerned user ID.
	 *     @type mixed  ...$2 Optional second and further parameters, typically object ID.
	 * }
	 *
	 * @return bool[]
	 */
	public function map_caps_by_role( $allcaps, $caps, $args ) {
		if ( ! isset( $caps[0], $args[0], $args[1] ) ) {
			return $allcaps;
		}

		if ( ! in_array( $caps[0], array( 'edit_users', 'delete_users', 'list_users' ), true ) ) {
			return $allcaps;
		}

		// Nobody can edit or delete a user with higher privileges, e.g. a shop manager with `edit_users` can't edit an administrator.
		if ( in_array( $args[0], array( 'edit_user', 'delete_user' ), true ) && isset( $args[2] ) && self::is_more_privileged( $args[2], $args[1] ) ) {
			$allcaps[ $caps[0] ] = false;
			return $allcaps;
		}

		if ( user_can( $args[1], 'manage_options' ) ) {
			return $allcaps;
		}

		if ( 'edit_users' === $caps[0] && 'edit_user' === $args[0] ) {
			if ( isset( $args[2] ) ) {
				$allcaps[ $caps[0] ] = (bool) UM()->roles()->um_current_user_can( 'edit', $args[2] );
			}
		} elseif ( 'delete_users' === $caps[0] && 'delete_user' === $args[0] ) {
			if ( isset( $args[2] ) ) {
				$allcaps[ $caps[0] ] = (bool) UM()->roles()->um_current_user_can( 'delete', $args[2] );
			}
		} elseif ( 'list_users' === $caps[0] ) {
			if ( 'list_users' === $args[0] && ! um_user( 'can_view_all' ) ) {
				$allcaps[ $caps[0] ] = false;
			}
		}

		return $allcaps;
	}

	/**
	 * Hide role filters with not accessible roles
	 *
	 * @param array $roles
	 * @return array
	 */
	public function restrict_roles( $roles ) {
		if ( current_user_can( 'manage_options' ) ) {
			return $roles;
		}

		$can_view_roles = UM()->roles()->um_user_can( 'can_view_roles' );
		if ( UM()->roles()->um_user_can( 'can_view_all' ) && empty( $can_view_roles ) ) {
			return $roles;
		}

		if ( ! empty( $can_view_roles ) ) {
			$wp_roles = wp_roles();
			foreach ( $wp_roles->get_names() as $this_role => $name ) {
				if ( ! in_array( $this_role, $can_view_roles, true ) ) {
					unset( $roles[ $this_role ] );
				}
			}
		}

		return $roles;
	}

	/**
	 * Get the user statuses list.
	 *
	 * @return array
	 */
	public function statuses_list() {
		$statuses = array(
			'approved'                    => __( 'Approved', 'ultimate-member' ),
			'awaiting_admin_review'       => __( 'Pending administrator review', 'ultimate-member' ),
			'awaiting_email_confirmation' => __( 'Waiting email confirmation', 'ultimate-member' ),
			'inactive'                    => __( 'Membership inactive', 'ultimate-member' ),
			'rejected'                    => __( 'Membership rejected', 'ultimate-member' ),
		);
		/**
		 * Filters the user statuses added via Ultimate Member plugin.
		 *
		 * Note: Statuses format is 'key' => 'title'
		 *
		 * @since 2.8.7
		 * @hook  um_user_statuses
		 *
		 * @param {array} $statuses User statuses in Ultimate Member environment.
		 *
		 * @return {array} User statuses.
		 */
		return apply_filters( 'um_user_statuses', $statuses );
	}

	/**
	 * Set user's account status.
	 *
	 * @param int    $user_id User ID.
	 * @param string $status  Status key.
	 *
	 * @return bool
	 */
	public function set_status( $user_id, $status ) {
		$old_status = $this->get_status( $user_id );

		/**
		 * Fires before User status is set.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_status_is_set
		 *
		 * @param {string} $status     New status key.
		 * @param {int}    $user_id    User ID.
		 * @param {string} $old_status Old status key.
		 */
		do_action( 'um_before_user_status_is_set', $status, $user_id, $old_status );

		$result = update_user_meta( $user_id, 'account_status', $status );

		// false on failure or if the value passed to the function is the same as the one that is already in the database.
		if ( false !== $result ) {
			// backward compatibility. @todo maybe uncomment it after some testing.
			// UM()->user()->profile['account_status'] = $status;

			// Reset cache.
			$this->remove_cache( $user_id );

			/**
			 * Fires just after User status is changed.
			 *
			 * @since 1.3.x
			 * @since 2.0   Added $user_id
			 * @since 2.8.7 Added $old_status
			 *
			 * @hook um_after_user_status_is_changed
			 *
			 * @param {string} $status     Status key.
			 * @param {int}    $user_id    User ID. Since 2.0
			 * @param {string} $old_status Old status key. Since 2.8.7
			 */
			do_action( 'um_after_user_status_is_changed', $status, $user_id, $old_status );

			return true;
		}

		return false;
	}

	/**
	 * Get user account status.
	 *
	 * @param int $user_id User ID
	 *
	 * @return string
	 */
	public function get_status( $user_id, $format = 'raw' ) {
		$status = get_user_meta( $user_id, 'account_status', true );
		if ( 'raw' === $format ) {
			return $status;
		}

		$all_statuses = $this->statuses_list();
		if ( array_key_exists( $status, $all_statuses ) ) {
			return $all_statuses[ $status ];
		}

		return __( 'Undefined', 'ultimate-member' );
	}

	/**
	 * Check if user has selected account status.
	 *
	 * @since 2.8.7
	 *
	 * @param int    $user_id        User ID.
	 * @param string $status_control Status key.
	 *
	 * @return bool
	 */
	public function has_status( $user_id, $status_control ) {
		$status = $this->get_status( $user_id );
		return $status === $status_control;
	}

	/**
	 * Reset User cache
	 *
	 * @since 2.8.7
	 *
	 * @param int $user_id User ID.
	 */
	public function remove_cache( $user_id ) {
		delete_option( "um_cache_userdata_{$user_id}" );
	}

	/**
	 * Reset Activation link hash.
	 *
	 * @param int $user_id User ID.
	 */
	public function reset_activation_link( $user_id ) {
		delete_user_meta( $user_id, 'account_secret_hash' );
		delete_user_meta( $user_id, 'account_secret_hash_expiry' );
	}

	/**
	 * Set user's activation link hash
	 *
	 * @param int $user_id User ID.
	 */
	public function assign_secretkey( $user_id ) {
		if ( ! $this->has_status( $user_id, 'awaiting_email_confirmation' ) ) {
			return;
		}

		/**
		 * Fires before user activation link hash is generated.
		 *
		 * @since 1.3.x
		 * @since 2.8.7 Added $user_id
		 * @hook um_before_user_hash_is_changed
		 *
		 * @param {int} $user_id User ID. Since 2.8.7
		 */
		do_action( 'um_before_user_hash_is_changed', $user_id );

		$hash = UM()->validation()->generate();
		update_user_meta( $user_id, 'account_secret_hash', $hash );
		// backward compatibility. @todo maybe uncomment it after some testing.
		// UM()->user()->profile['account_secret_hash'] = $hash;

		$expiration  = '';
		$expiry_time = UM()->options()->get( 'activation_link_expiry_time' );
		if ( ! empty( $expiry_time ) && is_numeric( $expiry_time ) ) {
			$expiration = time() + $expiry_time * DAY_IN_SECONDS;
			update_user_meta( $user_id, 'account_secret_hash_expiry', $expiration );
			// backward compatibility. @todo maybe uncomment it after some testing.
			// UM()->user()->profile['account_secret_hash_expiry'] = $expiration;
		}

		/**
		 * Fires after user activation link hash is changed.
		 *
		 * @since 1.3.x
		 * @since 2.8.7 Added $user_id, $hash, $expiration
		 * @hook um_before_user_hash_is_changed
		 *
		 * @param {int}    $user_id    User ID. Since 2.8.7.
		 * @param {string} $hash       Activation link hash. Since 2.8.7.
		 * @param {int}    $expiration Expiration timestamp. Since 2.8.7.
		 */
		do_action( 'um_after_user_hash_is_changed', $user_id, $hash, $expiration );

		$this->remove_cache( $user_id ); // Don't remove this line. It's required removing cache duplicate for the force case when re-send activation email.
	}

	/**
	 * @param WP_User $userdata
	 *
	 * @return string|WP_Error
	 */
	public function maybe_generate_password_reset_key( $userdata ) {
		return get_password_reset_key( $userdata );
	}

	/**
	 * Checks whether a user has higher privileges than another user.
	 *
	 * A user is more privileged when they are a Super Admin and the other user isn't, or when they have at least one
	 * of the privileged capabilities (see `um_user_privileged_capabilities`) that the other user doesn't have.
	 * It's used to prevent users with `edit_users`/`delete_users` but without administrator capabilities
	 * (e.g. WooCommerce Shop Manager) from editing or deleting administrators, while an administrator still
	 * can edit another administrator.
	 *
	 * Capabilities are read from the roles and the user's own capabilities (`WP_User::$allcaps`), without
	 * `map_meta_cap` and `user_has_cap`, to avoid recursion from the `user_has_cap` filter.
	 *
	 * @since 2.15.0
	 *
	 * @param int $user_id      The user to check.
	 * @param int $than_user_id The user to compare with, usually the current user.
	 *
	 * @return bool
	 */
	public static function is_more_privileged( $user_id, $than_user_id ) {
		$user_id      = absint( $user_id );
		$than_user_id = absint( $than_user_id );
		if ( ! $user_id || $user_id === $than_user_id ) {
			return false;
		}

		if ( is_multisite() ) {
			if ( is_super_admin( $user_id ) && ! is_super_admin( $than_user_id ) ) {
				return true;
			}

			// A Super Admin has all capabilities on every site, even where they have no role (empty `allcaps`).
			if ( is_super_admin( $than_user_id ) ) {
				return false;
			}
		}

		$user      = get_userdata( $user_id );
		$than_user = get_userdata( $than_user_id );
		if ( ! $user || ! $than_user ) {
			return false;
		}

		/**
		 * Filters the capabilities that make a user more privileged than another user.
		 *
		 * A user who doesn't have one of these capabilities can't edit or delete a user who has it,
		 * even with `edit_users` or `delete_users` capability.
		 *
		 * @param {array} $capabilities Privileged capabilities.
		 *
		 * @return {array} Privileged capabilities.
		 *
		 * @since 2.15.0
		 * @hook um_user_privileged_capabilities
		 *
		 * @example <caption>Also protect users who can manage WooCommerce.</caption>
		 * function my_um_user_privileged_capabilities( $capabilities ) {
		 *     $capabilities[] = 'manage_woocommerce';
		 *     return $capabilities;
		 * }
		 * add_filter( 'um_user_privileged_capabilities', 'my_um_user_privileged_capabilities' );
		 */
		$capabilities = apply_filters(
			'um_user_privileged_capabilities',
			array(
				'manage_options',
				'promote_users',
				'create_users',
				'edit_users',
				'delete_users',
				'remove_users',
				'activate_plugins',
				'install_plugins',
				'edit_plugins',
				'update_core',
			)
		);

		foreach ( (array) $capabilities as $capability ) {
			if ( ! empty( $user->allcaps[ $capability ] ) && empty( $than_user->allcaps[ $capability ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks whether the current user can change Ultimate Member account statuses at all.
	 *
	 * Used as a general gate for the status actions (approve, reject, reactivate, put as pending, resend activation,
	 * deactivate) in wp-admin. On multisite, WordPress maps `edit_users` to `manage_network_users`, so a subsite
	 * administrator doesn't pass `current_user_can( 'edit_users' )`. Their role still has `edit_users` on the
	 * current site, and they can moderate the users who are members of this site only, see
	 * `can_current_user_moderate_user()`.
	 *
	 * @since 2.15.0
	 *
	 * @return bool
	 */
	public function can_current_user_moderate_users() {
		if ( current_user_can( 'edit_users' ) ) {
			return true;
		}

		if ( ! is_multisite() || ! is_user_logged_in() ) {
			return false;
		}

		$current_user = wp_get_current_user();
		return ! empty( $current_user->allcaps['edit_users'] );
	}

	/**
	 * Checks whether the current user can change the Ultimate Member account status of the user.
	 *
	 * Status actions: approve, reject, reactivate, put as pending, resend activation, deactivate.
	 * Everyone who can edit the user (see `can_current_user_edit_user()`) can change their status, including
	 * subsite administrators on multisite (see `can_current_subsite_admin_manage_user()`).
	 *
	 * @since 2.15.0
	 *
	 * @param int $user_id User ID.
	 *
	 * @return bool
	 */
	public function can_current_user_moderate_user( $user_id ) {
		$can_moderate = $this->can_current_user_edit_user( absint( $user_id ) );

		/**
		 * Filters whether the current user can change the Ultimate Member account status of the user.
		 *
		 * @param {bool} $can_moderate Whether the current user can change the account status.
		 * @param {int}  $user_id      User ID.
		 *
		 * @return {bool} Whether the current user can change the account status.
		 *
		 * @since 2.15.0
		 * @hook um_can_current_user_moderate_user
		 *
		 * @example <caption>Allow subsite administrators to moderate users who are members of several sites.</caption>
		 * function my_um_can_current_user_moderate_user( $can_moderate, $user_id ) {
		 *     if ( ! $can_moderate && is_multisite() && is_user_member_of_blog( $user_id ) && current_user_can( 'promote_user', $user_id ) ) {
		 *         $can_moderate = true;
		 *     }
		 *     return $can_moderate;
		 * }
		 * add_filter( 'um_can_current_user_moderate_user', 'my_um_can_current_user_moderate_user', 10, 2 );
		 */
		return (bool) apply_filters( 'um_can_current_user_moderate_user', $can_moderate, $user_id );
	}

	/**
	 * Multisite rule for subsite administrators, used by `can_current_user_edit_user()` and so by
	 * `can_current_user_moderate_user()`.
	 *
	 * WordPress maps `edit_users` / `edit_user` to `manage_network_users` on multisite, so only Super Admins pass
	 * `current_user_can( 'edit_user', $user_id )`. A subsite administrator (role with `edit_users` on the current
	 * site) can still edit and change the status of a user who:
	 * - is a member of the current site and of no other site in the network, because the profile and the account
	 *   status are network-wide and affect all sites;
	 * - isn't a Super Admin and doesn't have higher privileges than the current user (see `is_more_privileged()`);
	 * - is allowed by the UM role settings ("Can edit other member accounts?"), for roles without `manage_options`,
	 *   the same as on a single site (see `map_caps_by_role()`).
	 *
	 * @since 2.15.0
	 *
	 * @param int $user_id User ID.
	 *
	 * @return bool
	 */
	private function can_current_subsite_admin_manage_user( $user_id ) {
		if ( ! is_multisite() || ! $this->can_current_user_moderate_users() ) {
			return false;
		}

		$current_user_id = get_current_user_id();
		if ( ! $user_id || $current_user_id === $user_id || ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( is_super_admin( $user_id ) || self::is_more_privileged( $user_id, $current_user_id ) ) {
			return false;
		}

		$blog_id = get_current_blog_id();
		if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
			return false;
		}

		// The profile and the account status are network-wide, so only the users who belong to this site only.
		$blogs = get_blogs_of_user( $user_id );
		if ( 1 !== count( $blogs ) || ! isset( $blogs[ $blog_id ] ) ) {
			return false;
		}

		return current_user_can( 'manage_options' ) || (bool) UM()->roles()->um_current_user_can( 'edit', $user_id );
	}

	/**
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function can_current_user_edit_user( $user_id ) {
		$current_user_id = get_current_user_id();
		if ( ! $current_user_id ) {
			return false;
		}

		$user_id = absint( $user_id );
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( $current_user_id === $user_id ) {
			return (bool) UM()->roles()->um_current_user_can( 'edit', $user_id );
		}

		// A user with `edit_users` still can't edit a user with higher privileges (e.g. shop manager → administrator).
		if ( self::is_more_privileged( $user_id, $current_user_id ) ) {
			return false;
		}

		/*
		 * Only the per-user meta capability, the same check as wp-admin `user-edit.php`. It applies the UM role
		 * settings ("Can edit other member accounts?", see `map_caps_by_role()`) and the restrictions of other
		 * plugins for this user (e.g. WooCommerce lets shop managers edit customers only). The plural
		 * `edit_users` isn't checked on its own, because plugins grant it on the fly and restrict per user.
		 */
		if ( current_user_can( 'edit_user', $user_id ) ) {
			return true;
		}

		// Multisite: subsite administrators edit the users who belong to their site only.
		return $this->can_current_subsite_admin_manage_user( $user_id );
	}

	/**
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function can_current_user_delete_user( $user_id ) {
		$current_user_id = get_current_user_id();
		if ( ! $current_user_id ) {
			return false;
		}

		$user_id = absint( $user_id );
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( $current_user_id === $user_id ) {
			return (bool) UM()->roles()->um_current_user_can( 'delete', $user_id );
		}

		// A user with `delete_users` still can't delete a user with higher privileges.
		if ( self::is_more_privileged( $user_id, $current_user_id ) ) {
			return false;
		}

		// Only the per-user meta capability, as in `can_current_user_edit_user()`: UM role settings ("Can delete
		// other members?") and the per-user restrictions of other plugins apply.
		return current_user_can( 'delete_user', $user_id );
	}

	/**
	 * Checks whether the current user is allowed to switch to (log in as) another user.
	 *
	 * Switching gives the current user the target user's whole session, so this check is
	 * stricter than "can edit the user". The rules run in this order:
	 *
	 * 1. The current user must have `manage_options` on the current site. `edit_user` is not
	 *    used because plugins often grant it to non-admin roles (e.g. WooCommerce `shop_manager`),
	 *    and on multisite core limits it to super admins.
	 * 2. The target user must exist and must not be the current user.
	 * 3. Super admins can never be switched to, so nobody can gain network-level access.
	 * 4. On multisite, a non-super-admin can only switch to members of the current site.
	 * 5. Administrators cannot be switched to. A target counts as an administrator if they have
	 *    `manage_options` on the current site or, on multisite, on any other site they belong to.
	 *    This stops one admin from taking over another admin's account and, on multisite, stops
	 *    a subsite admin from reaching sites they don't administer through a shared member.
	 *    Only super admins skip this rule, because they already control every site.
	 *
	 * @since 2.15.0
	 *
	 * @param int $user_id ID of the user the current user wants to switch to.
	 *
	 * @return bool True if switching is allowed, false otherwise.
	 */
	public function can_current_user_switch_to_user( $user_id ) {
		// Rule 1: only site administrators can switch at all. Checked first because it is cheap and
		// it rejects most users (including logged-out visitors) before any lookups about the target.
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$user_id = absint( $user_id );

		// Rule 2: the target must exist.
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		// Rule 2: switching to yourself does nothing and could leave the "switched from" state broken.
		if ( get_current_user_id() === $user_id ) {
			return false;
		}

		// Super admins only exist on multisite. On a single site `is_super_admin()` just means
		// "can delete_users", so these checks only apply on multisite.
		if ( is_multisite() ) {
			// Rule 3: super admins can never be switched to.
			if ( is_super_admin( $user_id ) ) {
				return false;
			}

			// Super admins already control the whole network, so they may switch to any
			// remaining user, including subsite administrators. Rules 4 and 5 don't apply to them.
			if ( is_super_admin() ) {
				return true;
			}

			// Rule 4: subsite administrators can only switch to members of their own site.
			if ( ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
				return false;
			}
		}

		// Rule 5: never switch to another administrator.
		if ( $this->is_user_administrator_anywhere( $user_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Checks whether a user has administrator access (`manage_options`) on any site they belong to.
	 *
	 * On a single site this only checks the current site. On multisite it also checks every other
	 * site the user is a member of, because admin rights on another site are just as sensitive
	 * when switching accounts: if another admin's session can be taken over, so can every site
	 * that admin manages.
	 *
	 * `switch_to_blog()` is used instead of `user_can_for_site()` because that function was
	 * added in WordPress 6.7 and the plugin supports older versions.
	 *
	 * @since 2.15.0
	 *
	 * @param int $user_id User ID to check.
	 *
	 * @return bool True if the user can `manage_options` on at least one of their sites.
	 */
	private function is_user_administrator_anywhere( $user_id ) {
		// Current site first: it covers single site installs and is the most common match on multisite.
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		if ( ! is_multisite() ) {
			return false;
		}

		$current_blog_id = get_current_blog_id();

		foreach ( array_keys( get_blogs_of_user( $user_id ) ) as $blog_id ) {
			$blog_id = (int) $blog_id;

			// Already checked above.
			if ( $current_blog_id === $blog_id ) {
				continue;
			}

			// user_can() builds a fresh WP_User, so its roles are loaded for the site we switch to.
			switch_to_blog( $blog_id );
			$is_admin = user_can( $user_id, 'manage_options' );
			restore_current_blog();

			if ( $is_admin ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Activation can be sent everytime for every user. Even force for current user.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 *
	 * @return bool
	 */
	public function can_activation_send( $user_id, $force = false ) {
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( ! $force ) {
			$current_user_id = get_current_user_id();
			if ( $current_user_id === $user_id ) {
				return false;
			}
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		return true;
	}

	/**
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 *
	 * @return bool
	 */
	public function send_activation( $user_id, $force = false ) {
		if ( ! $this->can_activation_send( $user_id, $force ) ) {
			return false;
		}

		/**
		 * Fires before User has been set as pending email confirmation.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_set_as_awaiting_email_confirmation
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_set_as_awaiting_email_confirmation', $user_id );

		$result = $this->set_status( $user_id, 'awaiting_email_confirmation' );

		// It's `false` on failure or if `$force` and the user already has `awaiting_email_confirmation` status.
		if ( false !== $result || ( $force && $this->has_status( $user_id, 'awaiting_email_confirmation' ) ) ) {
			// Clear all sessions for email confirmation pending users
			self::destroy_all_sessions( $user_id );

			// Set activation link hash.
			$this->assign_secretkey( $user_id );

			$userdata = get_userdata( $user_id );

			$temp_id = null;
			if ( um_user( 'ID' ) !== $user_id ) {
				$temp_id = um_user( 'ID' );
				um_fetch_user( $user_id );
			}

			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_dispatch_email',
				array(
					$userdata->user_email,
					'checkmail_email',
					array(
						'fetch_user_id' => $user_id,
						'tags'          => array(
							'{account_activation_link}',
						),
						'tags_replace'  => array(
							esc_url( UM()->permalinks()->activate_url( $user_id ) ),
						),
					),
				)
			);

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}

			/**
			 * Fires after User has been set as pending email confirmation.
			 *
			 * @since 2.8.7
			 * @hook um_after_user_is_set_as_awaiting_email_confirmation
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_set_as_awaiting_email_confirmation', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * @param int  $user_id User ID.
	 *
	 * @return bool
	 */
	public function can_be_deactivated( $user_id ) {
		$current_user_id = get_current_user_id();
		if ( $current_user_id === $user_id || ! self::user_exists( $user_id ) ) {
			return false;
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		$status = $this->get_status( $user_id );
		// Break only if the user already approved
		return 'inactive' !== $status;
	}

	/**
	 * @param int  $user_id User ID.
	 *
	 * @return bool
	 */
	public function deactivate( $user_id ) {
		if ( ! $this->can_be_deactivated( $user_id ) ) {
			return false;
		}

		/**
		 * Fires before User has been deactivated.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_deactivated
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_deactivated', $user_id );

		$result = $this->set_status( $user_id, 'inactive' );

		// It's `false` on failure or if the user already has approved status.
		if ( false !== $result ) {
			// Clear all sessions for inactive users
			self::destroy_all_sessions( $user_id );

			$this->reset_activation_link( $user_id );

			$userdata = get_userdata( $user_id );

			$temp_id = null;
			if ( um_user( 'ID' ) !== $user_id ) {
				$temp_id = um_user( 'ID' );
				um_fetch_user( $user_id );
			}

			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_dispatch_email',
				array(
					$userdata->user_email,
					'inactive_email',
					array( 'fetch_user_id' => $user_id ),
				)
			);

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}

			/**
			 * Fires after User has been deactivated.
			 *
			 * @since 1.3.x
			 * @hook um_after_user_is_inactive
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_inactive', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * User can be rejected only after awaiting admin review status.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return bool
	 */
	public function can_be_rejected( $user_id ) {
		$current_user_id = get_current_user_id();
		if ( $current_user_id === $user_id || ! self::user_exists( $user_id ) ) {
			return false;
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		$status = $this->get_status( $user_id );

		// User can be rejected only after awaiting admin review status
		return 'awaiting_admin_review' === $status;
	}

	/**
	 * Reject user membership.
	 *
	 * @param int  $user_id User ID.
	 *
	 * @return bool
	 */
	public function reject( $user_id ) {
		if ( ! $this->can_be_rejected( $user_id ) ) {
			return false;
		}

		/**
		 * Fires before User has been rejected.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_rejected
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_rejected', $user_id );

		$result = $this->set_status( $user_id, 'rejected' );

		// It's `false` on failure or if the user already has rejected status.
		if ( false !== $result ) {
			// Clear all sessions for rejected users
			self::destroy_all_sessions( $user_id );

			$this->reset_activation_link( $user_id );

			$userdata = get_userdata( $user_id );

			$temp_id = null;
			if ( um_user( 'ID' ) !== $user_id ) {
				$temp_id = um_user( 'ID' );
				um_fetch_user( $user_id );
			}

			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_dispatch_email',
				array(
					$userdata->user_email,
					'rejected_email',
					array( 'fetch_user_id' => $user_id ),
				)
			);

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}

			/**
			 * Fires after User has been rejected.
			 *
			 * @since 2.8.7
			 * @hook um_after_user_is_rejected
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_rejected', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * Check if the user can be set as pending admin review. Cannot set the same status but any user can be set to pending admin review.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 *
	 * @return bool
	 */
	public function can_be_set_as_pending( $user_id, $force = false ) {
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( ! $force ) {
			$current_user_id = get_current_user_id();
			if ( $current_user_id === $user_id ) {
				return false;
			}
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		$status = $this->get_status( $user_id );
		return 'awaiting_admin_review' !== $status;
	}

	/**
	 * Set user as pending admin review.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 *
	 * @return bool
	 */
	public function set_as_pending( $user_id, $force = false ) {
		if ( ! $this->can_be_set_as_pending( $user_id, $force ) ) {
			return false;
		}

		/**
		 * Fires before User has been set as pending admin review.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_set_as_pending
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_set_as_pending', $user_id );

		$result = $this->set_status( $user_id, 'awaiting_admin_review' );

		// It's `false` on failure or if the user already has rejected status.
		if ( false !== $result ) {
			// Clear all sessions for awaiting admin confirmation users
			self::destroy_all_sessions( $user_id );

			$this->reset_activation_link( $user_id );

			$userdata = get_userdata( $user_id );

			$temp_id = null;
			if ( um_user( 'ID' ) !== $user_id ) {
				$temp_id = um_user( 'ID' );
				um_fetch_user( $user_id );
			}

			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_dispatch_email',
				array(
					$userdata->user_email,
					'pending_email',
					array( 'fetch_user_id' => $user_id ),
				)
			);

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}

			/**
			 * Fires after User has been set as pending admin review.
			 *
			 * @since 2.8.7
			 * @hook um_after_user_is_set_as_pending
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_set_as_pending', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * Check if the user can be approved. Any user with status that isn't equal to `approved` can be approved.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 *
	 * @return bool
	 */
	public function can_be_approved( $user_id, $force = false ) {
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( ! $force ) {
			$current_user_id = get_current_user_id();
			if ( $current_user_id === $user_id ) {
				return false;
			}
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		$status = $this->get_status( $user_id );
		return 'approved' !== $status && 'inactive' !== $status; // inactive can be only reactivated
	}

	/**
	 * Approve user.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $force   If true - ignore current user condition.
	 * @param bool $silent  If true - don't send email notification. E.g. case when user already exists, but doesn't have a status.
	 *
	 * @return bool `true` if the user has been approved
	 *              `false` on failure or if the user already has approved status.
	 */
	public function approve( $user_id, $force = false, $silent = false ) {
		if ( ! $this->can_be_approved( $user_id, $force ) ) {
			return false;
		}

		/**
		 * Fires before User has been approved.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_approved
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_approved', $user_id );

		$old_status = $this->get_status( $user_id );

		$result = $this->set_status( $user_id, 'approved' );

		// It's `false` on failure or if the user already has approved status.
		if ( false !== $result ) {
			if ( false === $silent ) {
				$userdata = get_userdata( $user_id );

				$this->reset_activation_link( $user_id );

				$email_slug = 'awaiting_admin_review' === $old_status ? 'approved_email' : 'welcome_email';

				$reset_pw_link = UM()->password()->reset_url( $user_id );

				$tags         = array(
					'{password_reset_link}',
					'{password}',
				);
				$tags_replace = array(
					esc_url( $reset_pw_link ),
					esc_html__( 'Your set password', 'ultimate-member' ),
				);

				if ( 'welcome_email' === $email_slug ) {
					$tags[] = '{action_url}';
					$tags[] = '{action_title}';

					$set_password_required = get_user_meta( $user_id, 'um_set_password_required', true );
					if ( empty( $set_password_required ) || $this->has_status( $user_id, 'pending' ) ) {
						$tags_replace[] = esc_url( um_get_core_page( 'login' ) );
						$tags_replace[] = esc_html__( 'Login to our site', 'ultimate-member' );
					} else {
						$tags_replace[] = esc_url( $reset_pw_link );
						$tags_replace[] = esc_html__( 'Set your password', 'ultimate-member' );
					}
				}

				$temp_id = null;
				if ( um_user( 'ID' ) !== $user_id ) {
					$temp_id = um_user( 'ID' );
					um_fetch_user( $user_id );
				}

				UM()->maybe_action_scheduler()->enqueue_async_action(
					'um_dispatch_email',
					array(
						$userdata->user_email,
						$email_slug,
						array(
							'fetch_user_id' => $user_id,
							'tags'          => $tags,
							'tags_replace'  => $tags_replace,
						),
					)
				);

				if ( $temp_id ) {
					um_fetch_user( $temp_id );
				}
			}
			/**
			 * Fires after User has been approved.
			 *
			 * @since 1.3.x
			 * @hook um_after_user_is_approved
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_approved', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * Reactivated can be only `inactive` user.
	 *
	 * @param int  $user_id User ID.
	 *
	 * @return bool
	 */
	public function can_be_reactivated( $user_id ) {
		$current_user_id = get_current_user_id();
		if ( $current_user_id === $user_id || ! self::user_exists( $user_id ) ) {
			return false;
		}

		/*if ( ! $this->can_current_user_edit_user( $user_id ) ) {
			return false;
		}*/

		$status = $this->get_status( $user_id );
		return 'inactive' === $status;
	}

	/**
	 * Reactivate user.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return bool `true` if the user has been reactivated
	 *              `false` on failure or if the user already has approved status.
	 */
	public function reactivate( $user_id ) {
		if ( ! $this->can_be_reactivated( $user_id ) ) {
			return false;
		}

		/**
		 * Fires before User has been reactivated.
		 *
		 * @since 2.8.7
		 * @hook um_before_user_is_reactivated
		 *
		 * @param {int} $user_id User ID.
		 */
		do_action( 'um_before_user_is_reactivated', $user_id );

		$result = $this->set_status( $user_id, 'approved' );

		// It's `false` on failure or if the user already has approved status.
		if ( false !== $result ) {
			// Reset activation link hash.
			$this->reset_activation_link( $user_id );

			$userdata = get_userdata( $user_id );

			$temp_id = null;
			if ( um_user( 'ID' ) !== $user_id ) {
				$temp_id = um_user( 'ID' );
				um_fetch_user( $user_id );
			}

			$reset_pw_link = UM()->password()->reset_url( $user_id );

			$tags_replace = array(
				esc_url( $reset_pw_link ),
				esc_html__( 'Your set password', 'ultimate-member' ),
			);

			$set_password_required = get_user_meta( $user_id, 'um_set_password_required', true );
			if ( empty( $set_password_required ) || $this->has_status( $user_id, 'pending' ) ) {
				$tags_replace[] = esc_url( um_get_core_page( 'login' ) );
				$tags_replace[] = esc_html__( 'Login to our site', 'ultimate-member' );
			} else {
				$tags_replace[] = esc_url( $reset_pw_link );
				$tags_replace[] = esc_html__( 'Set your password', 'ultimate-member' );
			}

			UM()->maybe_action_scheduler()->enqueue_async_action(
				'um_dispatch_email',
				array(
					$userdata->user_email,
					'welcome_email',
					array(
						'fetch_user_id' => $user_id,
						'tags'          => array(
							'{password_reset_link}',
							'{password}',
							'{action_url}',
							'{action_title}',
						),
						'tags_replace'  => $tags_replace,
					),
				)
			);

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}

			/**
			 * Fires after User has been reactivated.
			 *
			 * @since 2.8.7
			 * @hook um_after_user_is_reactivated
			 *
			 * @param {int} $user_id User ID.
			 */
			do_action( 'um_after_user_is_reactivated', $user_id );
			return true;
		}

		return false;
	}

	/**
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public static function user_exists( $user_id ) {
		/**
		 * @var bool[] $search_results
		 */
		static $search_results = array();

		if ( array_key_exists( $user_id, $search_results ) ) {
			return $search_results[ $user_id ];
		}

		$user = get_userdata( $user_id );

		$search_results[ $user_id ] = false !== $user;
		return $search_results[ $user_id ];
	}

	/**
	 * Clear all sessions for user ID.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return void
	 */
	public static function destroy_all_sessions( $user_id ) {
		$user = WP_Session_Tokens::get_instance( $user_id );
		$user->destroy_all();
	}

	/**
	 * Retrieve the number of users with empty `account_status` usermeta.
	 *
	 * @return int
	 */
	public static function get_empty_status_users() {
		global $wpdb;

		/**
		 * Filters whitelisted usermeta keys that can be stored inside DB after UM Form submission.
		 *
		 * @param {int} $total_users Count of the users with empty status. Query result, by default is null.
		 *
		 * @return {int} Count of the users with empty status. Or null.
		 *
		 * @since 2.10.6
		 * @hook um_get_empty_status_users_query_result
		 *
		 * @example <caption>Customize the empty status users query.</caption>
		 * function my_get_empty_status_users_query( $total_users ) {
		 *     $total_users = $wpdb->get_var( "your custom DB query here" );
		 *     return $total_users;
		 * }
		 * add_filter( 'um_get_empty_status_users_query_result', 'my_get_empty_status_users_query' );
		 */
		$total_users = apply_filters( 'um_get_empty_status_users_query_result', null );
		if ( is_null( $total_users ) ) {
			$total_users = $wpdb->get_var(
				"SELECT COUNT(DISTINCT u.ID)
				FROM {$wpdb->users} u
				LEFT JOIN {$wpdb->usermeta} um ON u.ID = um.user_id AND um.meta_key = 'account_status'
				LEFT JOIN {$wpdb->usermeta} um2 ON u.ID = um2.user_id AND um2.meta_key = '_um_registration_in_progress'
				WHERE ( um.meta_value IS NULL OR um.meta_value = '' ) AND
					  ( um2.meta_value IS NULL OR um2.meta_value != '1' )"
			);
		}

		$total_users = absint( $total_users );
		if ( $total_users > 0 ) {
			// In WordPress, an underscore prefix before the option name (e.g., _my_option_name) is commonly used to indicate that the option is private.
			// This option has a format: {updated_users}/{total_users_for_update}.
			update_option( '_um_log_empty_status_users', array( 0, $total_users ) );
		} else {
			// Delete option for the cases when there aren't empty `account_status` users. But admin notice is still displayed.
			delete_option( '_um_log_empty_status_users' );
		}

		return $total_users;
	}

	/**
	 * Set last login timestamp.
	 *
	 * @param int $user_id User ID.
	 */
	public function set_last_login( $user_id ) {
		update_user_meta( $user_id, '_um_last_login', current_time( 'mysql', true ) );
		// Flush user cache after updating last_login timestamp.
		UM()->user()->remove_cache( $user_id );
	}

	/**
	 * Check if the current user can view a specific user.
	 *
	 * @param int      $user_id      The user ID to check if you can view
	 * @param int|null $current_user The ID of the current user. Default is null.
	 *
	 * @return bool True if the user can be viewed, false otherwise
	 *
	 * @since 2.13.0
	 */
	public function can_view_user( $user_id, $current_user = null ) {
		if ( is_null( $current_user ) ) {
			$current_user = get_current_user_id();
		}

		$user_id      = absint( $user_id );
		$current_user = absint( $current_user );

		$user_id = absint( $user_id );
		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( $user_id === $current_user ) {
			return true;
		}

		/**
		 * Filters the marker for user capabilities to view other users on the website
		 *
		 * @param {null|bool} $can_view     Can view user marker.
		 * @param {int}       $user_id      User ID requested to check capabilities for.
		 * @param {int}       $current_user Current user.
		 *
		 * @return {null|bool} Can view user marker. By default, it's null for using UM native logic.
		 *
		 * @since 2.13.0
		 * @hook um_can_view_user
		 *
		 * @example <caption>Set that only user with ID=5 can be viewed on Profile page.</caption>
		 * function my_um_can_view_user( $can_view_user, $user_id, $current_user ) {
		 *     $can_view_user = 5 === $user_id;
		 *     return $can_view_user;
		 * }
		 * add_filter( 'um_can_view_user', 'my_um_can_view_user', 10, 3 );
		 */
		$can_view_user = apply_filters( 'um_can_view_user', null, $user_id, $current_user );
		if ( ! is_null( $can_view_user ) ) {
			return $can_view_user;
		}

		// Check if the current visit is from the guest.
		if ( ! is_user_logged_in() ) {
			if ( ! $this->has_status( $user_id, 'approved' ) ) {
				return false;
			}

			$hidden_roles_for_guest = UM()->options()->get( 'hidden_roles_for_guest' );
			$hidden_roles_for_guest = ! empty( $hidden_roles_for_guest ) && is_string( $hidden_roles_for_guest ) ? array( $hidden_roles_for_guest ) : $hidden_roles_for_guest;

			// Check what user roles can be visible for the guests.
			if ( ! empty( $hidden_roles_for_guest ) && is_array( $hidden_roles_for_guest ) ) {
				foreach ( $hidden_roles_for_guest as $role ) {
					if ( user_can( $user_id, $role ) ) {
						return false;
					}
				}
			}

			return true;
		}

		// Check the user account status
		if ( ! $this->has_status( $user_id, 'approved' ) && ! $this->can_current_user_edit_user( $user_id ) && ! $this->can_current_user_moderate_user( $user_id ) ) {
			return false;
		}

		$can_view_user = true;

		$temp_id = um_user( 'ID' );
		um_fetch_user( $current_user );

		$can_view_all = um_user( 'can_view_all' );
		if ( empty( $can_view_all ) ) {
			$can_view_user = false;
		} else {
			$can_view_roles = um_user( 'can_view_roles' );
			if ( ! is_array( $can_view_roles ) ) {
				$can_view_roles = array();
			}

			$all_roles = UM()->roles()->get_all_user_roles( $user_id );
			if ( empty( $all_roles ) || ( count( $can_view_roles ) && count( array_intersect( $all_roles, $can_view_roles ) ) <= 0 ) ) {
				$can_view_user = false;
			}
		}

		if ( $temp_id ) {
			um_fetch_user( $temp_id );
		}

		return $can_view_user;
	}

	/**
	 * Retrieve the privacy setting for a user's profile.
	 *
	 * @param int $user_id The ID of the user whose privacy setting is to be retrieved.
	 *
	 * @return string|false The privacy setting of the user's profile, or false if the user cannot access private profile functionality.
	 */
	public function get_privacy_setting( $user_id ) {
		$user_id = absint( $user_id );

		$temp_id = um_user( 'ID' );
		um_fetch_user( $user_id );

		$can_access_private_profile = um_user( 'can_make_private_profile' );

		if ( $temp_id ) {
			um_fetch_user( $temp_id );
		}

		if ( empty( $can_access_private_profile ) ) {
			return false;
		}

		$privacy = get_user_meta( $user_id, 'profile_privacy', true );
		if ( empty( $privacy ) ) {
			$privacy = 'Everyone';
		}

		return $privacy;
	}

	/**
	 * Check if user profile is private based on privacy settings.
	 * We don't handle 'account_tab_privacy' option in this function. Privacy cannot be related to the account tab visibility.
	 *
	 * @param int $user_id
	 *
	 * @return bool
	 *
	 * @since 2.13.0
	 */
	public function is_user_profile_private( $user_id ) {
		$user_id = absint( $user_id );

		$privacy = $this->get_privacy_setting( $user_id );
		if ( false === $privacy ) {
			$private = false;
		} else {
			$private = 'Everyone' !== $privacy && __( 'Everyone', 'ultimate-member' ) !== $privacy; // backward compatibility when using textdomain.
		}

		/**
		 * Filters the marker for User Profile named as private.
		 *
		 * @param {bool}   $private Profile is private.
		 * @param {int}    $user_id User ID requested to check privacy for.
		 * @param {string} $privacy Profile Privacy value.
		 *
		 * @return {bool} Profile is private or not. By default, all user profiles that privacy isn't equal to 'Everyone' are defined as private.
		 *
		 * @since 2.13.0
		 * @hook um_user_profile_is_private
		 *
		 * @example <caption>Set that only users with 'Only me' === $privacy can be marked as private on Profile page.</caption>
		 * function my_um_user_profile_is_private( $private, $user_id, $privacy ) {
		 *     $private = 'Only me' === $privacy;
		 *     return $private;
		 * }
		 * add_filter( 'um_user_profile_is_private', 'my_um_user_profile_is_private', 10, 3 );
		 */
		return apply_filters( 'um_user_profile_is_private', $private, $user_id, $privacy );
	}

	/**
	 * Retrieves the restricted privacy notice for a user's profile based on their privacy settings.
	 *
	 * @param int $user_id The ID of the user whose profile privacy is being checked.
	 *
	 * @return string|null Returns the restricted privacy notice text if the profile is private, or `null` if the profile is not private.
	 */
	public function get_restricted_privacy_notice( $user_id ) {
		$user_id    = absint( $user_id );
		$is_private = $this->is_user_profile_private( $user_id );
		if ( ! $is_private ) {
			return null;
		}

		if ( $this->can_view_private_user_profile( $user_id ) ) {
			return null;
		}

		$notice  = null;
		$privacy = $this->get_privacy_setting( $user_id );
		if ( ! is_user_logged_in() ) {
			$notice = sprintf( __( 'This profile is private. You must be logged in and have permission to view this profile.', 'ultimate-member' ) );
		} elseif ( 'Only me' === $privacy || __( 'Only me', 'ultimate-member' ) === $privacy ) {
			$notice = sprintf( __( 'This profile is private. You do not have permission to view this profile.', 'ultimate-member' ) );
		}

		/**
		 * Filters the notice shown when a user profile is restricted by its privacy settings.
		 *
		 * @param {string|null} $notice  Restricted privacy notice text. `null` when the profile isn't private.
		 * @param {int}         $user_id User ID whose profile privacy is being checked.
		 * @param {string}      $privacy Profile Privacy value.
		 *
		 * @return {string|null} Restricted privacy notice text, or `null` to show no notice.
		 *
		 * @since 2.13.0
		 * @hook um_get_restricted_privacy_notice
		 *
		 * @example <caption>Customize the restricted privacy notice text.</caption>
		 * function my_um_get_restricted_privacy_notice( $notice, $privacy, $user_id ) {
		 *     $notice = __( 'Sorry, this profile is private.', 'ultimate-member' );
		 *     return $notice;
		 * }
		 * add_filter( 'um_get_restricted_privacy_notice', 'my_um_get_restricted_privacy_notice', 10, 3 );
		 */
		return apply_filters( 'um_get_restricted_privacy_notice', $notice, $privacy, $user_id );
	}

	/**
	 * Check if the current user can view a private user profile
	 *
	 * @param int      $user_id      The ID of the user profile to check
	 * @param int|null $current_user Optional current user ID, defaults to current logged-in user
	 *
	 * @return bool Whether the current user can view the private user profile
	 *
	 * @since 2.13.0
	 */
	public function can_view_private_user_profile( $user_id, $current_user = null ) {
		if ( is_null( $current_user ) ) {
			$current_user = get_current_user_id();
		}

		$user_id      = absint( $user_id );
		$current_user = absint( $current_user );

		if ( $user_id === $current_user ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			$can_access_private_profile = false;
		} else {
			$temp_id = um_user( 'ID' );
			um_fetch_user( $current_user );

			$can_access_private_profile = um_user( 'can_access_private_profile' );

			if ( $temp_id ) {
				um_fetch_user( $temp_id );
			}
		}

		if ( ! empty( $can_access_private_profile ) ) {
			return true;
		}

		/**
		 * Filters whether a current user can view the private profile of another user. Controls the visibility of a private user profile.
		 *
		 * @param {bool}  $can_view_private_user_profile Default value is `false`. If `true`, it means the current user can view the other user's private profile.
		 * @param {int}   $user_id                       ID of the user whose private profile is being accessed.
		 * @param {int}   $current_user                  ID of the current user accessing the private profile.
		 *
		 * @return {bool} Whether the current user can view the private profile of the specified user.
		 *
		 * @since 2.13.0
		 * @hook um_can_view_private_user_profile
		 *
		 * @example <caption>User with ID=5 can see the private profiles.</caption>
		 * function my_um_can_view_private_user_profile( $can_view_private_user_profile, $user_id, $current_user ) {
		 *     $can_view_private_user_profile = 5 === $current_user;
		 *     return $can_view_private_user_profile;
		 * }
		 * add_filter( 'um_can_view_private_user_profile', 'my_um_can_view_private_user_profile', 10, 3 );
		 */
		return apply_filters( 'um_can_view_private_user_profile', false, $user_id, $current_user );
	}

	/**
	 * Determine if the current user can view a specific user's profile.
	 *
	 * @param int $user_id User ID of the profile being viewed.
	 * @param int|null $current_user ID of the current user viewing the profile.
	 *
	 * @return bool Whether the current user can view the user's profile.
	 *
	 * @since 2.13.0
	 */
	public function can_view_user_profile( $user_id, $current_user = null ) {
		if ( is_null( $current_user ) ) {
			$current_user = get_current_user_id();
		}

		$current_user = absint( $current_user );
		$user_id      = absint( $user_id );

		if ( ! self::user_exists( $user_id ) ) {
			return false;
		}

		if ( $user_id === $current_user ) {
			return true;
		}

		$can_view_user = $this->can_view_user( $user_id, $current_user );
		if ( empty( $can_view_user ) ) {
			return false;
		}

		/**
		 * Filters the marker for user capabilities to view other user profiles on the website
		 *
		 * @param {null|bool} $can_view_user Can view user profile marker.
		 * @param {int}       $user_id       User ID requested to check capabilities for.
		 * @param {int}       $current_user  Current user.
		 *
		 * @return {null|bool} Can view user profile marker. By default, it's null for using UM native logic.
		 *
		 * @since 2.13.0
		 * @hook um_can_view_user_profile
		 *
		 * @example <caption>Set that only user with ID=5 can be viewed on Profile page.</caption>
		 * function my_um_can_view_user_profile( $can_view_user, $user_id, $current_user ) {
		 *     $can_view_user = 5 === $user_id;
		 *     return $can_view_user;
		 * }
		 * add_filter( 'um_can_view_user_profile', 'my_um_can_view_user_profile', 10, 3 );
		 */
		$can_view_user_profile = apply_filters( 'um_can_view_user_profile', null, $user_id, $current_user );
		if ( ! is_null( $can_view_user_profile ) ) {
			return $can_view_user_profile;
		}

		$can_view_user_profile = true;
		if ( $this->is_user_profile_private( $user_id ) ) {
			if ( ! is_user_logged_in() ) {
				$can_view_user_profile = false;
			} else {
				$can_view_user_profile = $this->can_view_private_user_profile( $user_id, $current_user );
			}
		}

		return $can_view_user_profile;
	}
}
