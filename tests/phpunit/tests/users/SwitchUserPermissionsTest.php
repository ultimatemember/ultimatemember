<?php
/**
 * Who may log in as ("switch to") another user: `um\common\Users::can_current_user_switch_to_user()`
 * (profile menu "Login as this user" and the `switch_user` front-end action).
 *
 * 2.15.0 security fixes:
 * - an administrator could log in as another administrator;
 * - a subsite administrator could log in as any network user on multisite.
 *
 * Rules: only users with `manage_options`; never the own account, a Super Admin or an administrator of any
 * site; on multisite subsite administrators switch to members of their site only, Super Admins to any other
 * user including subsite administrators.
 *
 * Run the multisite cases with `WP_MULTISITE=1`.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-users-permissionstestcase.php';

/**
 * Class UM_Users_SwitchUserPermissionsTest
 *
 * @group users
 * @group security
 * @covers \um\common\Users::can_current_user_switch_to_user
 */
class UM_Users_SwitchUserPermissionsTest extends UM_Users_PermissionsTestCase {

	/**
	 * @dataProvider data_single_site
	 * @group ms-excluded
	 *
	 * @param string $actor    Acting user.
	 * @param string $target   Target user.
	 * @param bool   $expected Whether the actor may switch to the target.
	 */
	public function test_single_site( $actor, $target, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( $actor );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_switch_to_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_single_site() {
		return array(
			'admin switches to subscriber'         => array( 'admin', 'subscriber', true ),
			'admin switches to user manager'       => array( 'admin', 'usermanager', true ),
			'admin switches to editor'             => array( 'admin', 'editor', true ),
			'admin cannot switch to another admin' => array( 'admin', 'admin2', false ),
			'admin cannot switch to admin behind subscriber' => array( 'admin', 'sub_plus_admin', false ),
			'admin cannot switch to self'          => array( 'admin', 'admin', false ),
			'admin cannot switch to missing user'  => array( 'admin', 'missing', false ),
			'user manager cannot switch'           => array( 'usermanager', 'subscriber', false ),
			'editor cannot switch'                 => array( 'editor', 'subscriber', false ),
			'subscriber cannot switch'             => array( 'subscriber', 'member', false ),
			'guest cannot switch'                  => array( 'guest', 'subscriber', false ),
		);
	}

	/**
	 * @dataProvider data_multisite
	 * @group ms-required
	 *
	 * @param string $actor    Acting user.
	 * @param string $site     Site of the request.
	 * @param string $target   Target user.
	 * @param bool   $expected Whether the actor may switch to the target.
	 */
	public function test_multisite( $actor, $site, $target, $expected ) {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();
		$this->act_as_user( $actor, $site );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_switch_to_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite() {
		return array(
			// Super Admin.
			'super admin switches to site2 member'        => array( 'super', 'site2', 'site2_member', true ),
			'super admin switches to site3 member via site2' => array( 'super', 'site2', 'site3_member', true ),
			'super admin switches to site2 admin'         => array( 'super', 'site2', 'site2_admin', true ),
			'super admin cannot switch to another super admin' => array( 'super', 'main', 'super2', false ),

			// Subsite administrators.
			'site2 admin switches to site2 member'        => array( 'site2_admin', 'site2', 'site2_member', true ),
			'site2 admin switches to member of two sites' => array( 'site2_admin', 'site2', 'shared_member', true ),
			'site2 admin cannot switch to site3 member'   => array( 'site2_admin', 'site2', 'site3_member', false ),
			'site2 admin cannot switch to main site member' => array( 'site2_admin', 'site2', 'main_member', false ),
			'site2 admin cannot switch to user without sites' => array( 'site2_admin', 'site2', 'orphan', false ),
			'site2 admin cannot switch to another site2 admin' => array( 'site2_admin', 'site2', 'site2_admin2', false ),
			'site2 admin cannot switch to site3 admin via shared site' => array( 'site2_admin', 'site2', 'site2_member_site3_admin', false ),
			'site2 admin cannot switch to super admin'    => array( 'site2_admin', 'site2', 'super', false ),
			'site2 admin cannot switch on another site'   => array( 'site2_admin', 'site3', 'site3_member', false ),

			// Without `manage_options`.
			'site2 user manager cannot switch'            => array( 'site2_manager', 'site2', 'site2_member', false ),
			'site2 member cannot switch'                  => array( 'site2_member', 'site2', 'shared_member', false ),
		);
	}

	/**
	 * The profile menu offers "Login as this user" only when switching is allowed.
	 *
	 * @group ms-excluded
	 */
	public function test_profile_menu_offers_switch_only_when_allowed() {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( 'admin' );

		$allowed = UM()->frontend()->users()->get_actions_list( $this->user( 'subscriber' ) );
		$denied  = UM()->frontend()->users()->get_actions_list( $this->user( 'admin2' ) );

		$this->assertArrayHasKey( 'switch_user', $allowed );
		$this->assertArrayNotHasKey( 'switch_user', $denied );
	}
}
