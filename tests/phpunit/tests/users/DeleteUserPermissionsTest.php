<?php
/**
 * Who may delete which user: `um\common\Users::can_current_user_delete_user()` (UM front-end "Delete"
 * profile action) and the `delete_user` meta capability (wp-admin).
 *
 * Rules covered:
 * - WP capabilities grant the right (`delete_users`); `edit_users` doesn't imply deleting. UM role settings
 *   ("Can delete other members?") grant it to roles without it too, e.g. roles not created by UM.
 * - Nobody can delete a more privileged user (see `Users::is_more_privileged()`).
 * - Multisite: WordPress maps `delete_users` / `delete_user` to `manage_network_users`, so only Super Admins
 *   delete users; subsite administrators can't delete even the members of their own site.
 *
 * Run the multisite cases with `WP_MULTISITE=1`.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-users-permissionstestcase.php';

/**
 * Class UM_Users_DeleteUserPermissionsTest
 *
 * @group users
 * @group security
 * @covers \um\common\Users::can_current_user_delete_user
 * @covers \um\common\Users::is_more_privileged
 * @covers \um\common\Users::map_caps_by_role
 * @covers \um\frontend\Actions_Listener::actions_listener
 */
class UM_Users_DeleteUserPermissionsTest extends UM_Users_PermissionsTestCase {

	/**
	 * @dataProvider data_single_site
	 * @group ms-excluded
	 *
	 * @param string $actor            Acting user.
	 * @param string $target           Deleted user.
	 * @param bool   $expected_um      Expected `can_current_user_delete_user()`.
	 * @param bool   $expected_wpadmin Expected `current_user_can( 'delete_user' )`.
	 */
	public function test_single_site( $actor, $target, $expected_um, $expected_wpadmin ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( $actor );

		$target_id = $this->user( $target );

		$this->assertSame( $expected_um, UM()->common()->users()->can_current_user_delete_user( $target_id ), 'can_current_user_delete_user()' );
		$this->assertSame( $expected_wpadmin, current_user_can( 'delete_user', $target_id ), 'current_user_can( delete_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_single_site() {
		return array(
			// Administrators.
			'admin deletes subscriber'                     => array( 'admin', 'subscriber', true, true ),
			'admin deletes another admin'                  => array( 'admin', 'admin2', true, true ),
			'admin deletes user manager'                   => array( 'admin', 'usermanager', true, true ),
			'admin deletes admin hidden behind subscriber primary role' => array( 'admin', 'sub_plus_admin', true, true ),
			// WordPress doesn't check that the user exists for `delete_user`; UM does.
			'admin deletes not existing user'              => array( 'admin', 'missing', false, true ),

			// Not privileged role with delete_users.
			'user manager deletes subscriber'              => array( 'usermanager', 'subscriber', true, true ),
			'user manager deletes UM member'               => array( 'usermanager', 'member', true, true ),
			'user manager deletes same level user manager' => array( 'usermanager', 'usermanager2', true, true ),
			'user manager cannot delete admin'             => array( 'usermanager', 'admin', false, false ),
			'user manager cannot delete admin with subscriber primary' => array( 'usermanager', 'sub_plus_admin', false, false ),
			'user manager cannot delete promoter (has promote_users)' => array( 'usermanager', 'promoter', false, false ),

			// edit_users without delete_users.
			'promoter cannot delete subscriber'            => array( 'promoter', 'subscriber', false, false ),
			'promoter cannot delete user manager'          => array( 'promoter', 'usermanager', false, false ),

			// User management via a secondary role.
			'subscriber + user manager deletes subscriber' => array( 'sub_plus_manager', 'subscriber', true, true ),
			'subscriber + user manager cannot delete admin' => array( 'sub_plus_manager', 'admin', false, false ),

			// No WP capability to manage users.
			'editor cannot delete subscriber'              => array( 'editor', 'subscriber', false, false ),
			'subscriber cannot delete UM member'           => array( 'subscriber', 'member', false, false ),
			'UM member cannot delete subscriber'           => array( 'member', 'subscriber', false, false ),
			'subscriber cannot delete admin'               => array( 'subscriber', 'admin', false, false ),
			'guest cannot delete subscriber'               => array( 'guest', 'subscriber', false, false ),
		);
	}

	/**
	 * Deleting the own account through this check follows the UM setting "Can delete other members?"
	 * of the priority role (account deletion on the Account page has its own setting).
	 *
	 * @dataProvider data_own_account
	 * @group ms-excluded
	 *
	 * @param string $actor    Acting user.
	 * @param bool   $expected Expected `can_current_user_delete_user()` for the own account.
	 */
	public function test_own_account( $actor, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( $actor );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_delete_user( $this->user( $actor ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_own_account() {
		return array(
			'admin'        => array( 'admin', true ),
			'user manager' => array( 'usermanager', true ),
			'subscriber'   => array( 'subscriber', false ),
			'UM member'    => array( 'member', false ),
		);
	}

	/**
	 * @dataProvider data_um_role_settings
	 *
	 * @param string      $actor    Acting user.
	 * @param string      $role     Role of the acting user that gets the UM settings.
	 * @param array|false $limit    Roles the settings are limited to; false keeps the role settings.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Deleted user.
	 * @param bool        $expected Expected `can_current_user_delete_user()` and `current_user_can( 'delete_user' )`.
	 */
	public function test_um_role_settings( $actor, $role, $limit, $site, $target, $expected ) {
		$this->prepare_um_role_settings_case( $actor, $role, $limit, $site );

		$target_id = $this->user( $target );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_delete_user( $target_id ), 'can_current_user_delete_user()' );
		$this->assertSame( $expected, current_user_can( 'delete_user', $target_id ), 'current_user_can( delete_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_um_role_settings() {
		return self::um_role_settings_cases();
	}

	/**
	 * UM role settings of the priority role narrow `delete_user` for roles without `manage_options`.
	 *
	 * @dataProvider data_priority_role_settings
	 * @group ms-excluded
	 *
	 * @param array $settings UM settings of um_usermanager.
	 * @param bool  $expected Expected `current_user_can( 'delete_user' )` for a subscriber.
	 */
	public function test_priority_role_settings_narrow_wpadmin_delete( array $settings, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->update_role_meta( 'um_usermanager', $settings );
		$this->act_as_user( 'usermanager' );

		$this->assertSame( $expected, current_user_can( 'delete_user', $this->user( 'subscriber' ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_priority_role_settings() {
		return array(
			'can delete everyone'            => array( array( '_um_can_delete_everyone' => 1 ), true ),
			'cannot delete everyone'         => array( array( '_um_can_delete_everyone' => 0 ), false ),
			'limited to the subscriber role' => array(
				array(
					'_um_can_delete_everyone' => 1,
					'_um_can_delete_roles'    => array( 'subscriber' ),
				),
				true,
			),
			'limited to another role'        => array(
				array(
					'_um_can_delete_everyone' => 1,
					'_um_can_delete_roles'    => array( 'um_member' ),
				),
				false,
			),
		);
	}

	/**
	 * @dataProvider data_multisite
	 * @group ms-required
	 *
	 * @param string $actor    Acting user.
	 * @param string $site     Site of the request.
	 * @param string $target   Deleted user.
	 * @param bool   $expected Expected `can_current_user_delete_user()` and `current_user_can( 'delete_user' )`.
	 */
	public function test_multisite( $actor, $site, $target, $expected ) {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();
		$this->act_as_user( $actor, $site );

		$target_id = $this->user( $target );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_delete_user( $target_id ), 'can_current_user_delete_user()' );
		$this->assertSame( $expected, current_user_can( 'delete_user', $target_id ), 'current_user_can( delete_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite() {
		return array(
			// Super Admin deletes users of any site.
			'super admin deletes site2 member on site2'    => array( 'super', 'site2', 'site2_member', true ),
			'super admin deletes member of two sites'      => array( 'super', 'site2', 'shared_member', true ),
			'super admin deletes site2 admin on site2'     => array( 'super', 'site2', 'site2_admin', true ),
			'super admin deletes main site admin'          => array( 'super', 'main', 'main_admin', true ),
			'super admin deletes user without sites'       => array( 'super', 'main', 'orphan', true ),

			// Subsite administrators: deleting a network user needs manage_network_users.
			'site2 admin cannot delete site2 member'       => array( 'site2_admin', 'site2', 'site2_member', false ),
			'site2 admin cannot delete another site2 admin' => array( 'site2_admin', 'site2', 'site2_admin2', false ),
			'site2 admin cannot delete member of two sites' => array( 'site2_admin', 'site2', 'shared_member', false ),
			'site2 admin cannot delete site3 member'       => array( 'site2_admin', 'site2', 'site3_member', false ),
			'site2 admin cannot delete main site member'   => array( 'site2_admin', 'site2', 'main_member', false ),
			'site2 admin cannot delete user without sites' => array( 'site2_admin', 'site2', 'orphan', false ),
			'site2 admin cannot delete super admin'        => array( 'site2_admin', 'site2', 'super', false ),
			'main site admin cannot delete main site member' => array( 'main_admin', 'main', 'main_member', false ),
			'site2 user manager cannot delete site2 member' => array( 'site2_manager', 'site2', 'site2_member', false ),

			// Members.
			'site2 member cannot delete another site2 user' => array( 'site2_member', 'site2', 'site2_admin', false ),
			'guest cannot delete site2 member'             => array( 'guest', 'site2', 'site2_member', false ),
		);
	}

	/**
	 * The front-end "Delete" profile action deletes the user only when the check allows it.
	 *
	 * @dataProvider data_frontend_action
	 *
	 * @param string      $actor    Acting user.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   User to delete.
	 * @param bool        $expected Whether the user is deleted.
	 */
	public function test_frontend_delete_action( $actor, $site, $target, $expected ) {
		if ( null === $site ) {
			$this->skipWithMultisite();
			$this->create_single_site_fixture();
		} else {
			$this->skipWithoutMultisite();
			$this->create_network_fixture();
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( is_multisite() ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}

		$target_id = $this->user( $target );
		$this->act_as_user( $actor, $site );

		$_REQUEST = array(
			'um_action' => 'delete',
			'uid'       => (string) $target_id,
			'nonce'     => wp_create_nonce( 'delete' . $target_id ),
		);
		$_GET     = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request data.

		$location = $this->capture_redirect(
			static function () {
				( new um\frontend\Actions_Listener() )->actions_listener();
			}
		);

		clean_user_cache( $target_id );
		$this->assertSame( ! $expected, (bool) get_userdata( $target_id ), 'User exists after the action' );
		if ( ! $expected ) {
			$this->assertStringContainsString( 'um_action_error=', $location );
		}
	}

	/**
	 * @return array[]
	 */
	public static function data_frontend_action() {
		return array(
			'single site: admin deletes subscriber'        => array( 'admin', null, 'subscriber', true ),
			'single site: user manager deletes subscriber' => array( 'usermanager', null, 'subscriber', true ),
			'single site: user manager cannot delete admin' => array( 'usermanager', null, 'admin', false ),
			'single site: user manager cannot delete hidden admin' => array( 'usermanager', null, 'sub_plus_admin', false ),
			'single site: promoter cannot delete subscriber' => array( 'promoter', null, 'subscriber', false ),
			'single site: subscriber cannot delete UM member' => array( 'subscriber', null, 'member', false ),
			'multisite: super admin deletes site2 member'  => array( 'super', 'site2', 'site2_member', true ),
			'multisite: site2 admin cannot delete site2 member' => array( 'site2_admin', 'site2', 'site2_member', false ),
			'multisite: site2 admin cannot delete site3 member' => array( 'site2_admin', 'site2', 'site3_member', false ),
		);
	}
}
