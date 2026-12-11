<?php
/**
 * Who may edit which user: `um\common\Users::can_current_user_edit_user()` (UM front-end profile edit,
 * actions, uploads) and the `edit_user` meta capability (wp-admin `user-edit.php`).
 *
 * Rules covered:
 * - WP capabilities grant the right (`edit_users`). UM role settings ("Can edit other member accounts?")
 *   grant it to roles without it too, e.g. roles not created by UM; for roles without `manage_options` they
 *   also narrow it (roles list, private profiles).
 * - Nobody can edit a more privileged user (see `Users::is_more_privileged()`), whatever role is primary.
 * - The own profile is decided by the UM setting "Can edit their profile?" of the priority role.
 * - Multisite: WordPress maps `edit_users` / `edit_user` to `manage_network_users`, so only Super Admins
 *   edit other users in wp-admin. In UM (front-end profile, actions, uploads) a subsite administrator also
 *   edits the users who belong to their site only, the same users whose account status they can change
 *   (see `ModerateUserPermissionsTest`). UM role settings apply to roles without `manage_options`.
 *
 * Run the multisite cases with `WP_MULTISITE=1`.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-users-permissionstestcase.php';

/**
 * Class UM_Users_EditUserPermissionsTest
 *
 * @group users
 * @group security
 * @covers \um\common\Users::can_current_user_edit_user
 * @covers \um\common\Users::is_more_privileged
 * @covers \um\common\Users::map_caps_by_role
 */
class UM_Users_EditUserPermissionsTest extends UM_Users_PermissionsTestCase {

	/**
	 * @dataProvider data_single_site
	 * @group ms-excluded
	 *
	 * @param string $actor            Acting user.
	 * @param string $target           Edited user.
	 * @param bool   $expected_um      Expected `can_current_user_edit_user()`.
	 * @param bool   $expected_wpadmin Expected `current_user_can( 'edit_user' )`.
	 */
	public function test_single_site( $actor, $target, $expected_um, $expected_wpadmin ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( $actor );

		$target_id = $this->user( $target );

		$this->assertSame( $expected_um, UM()->common()->users()->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertSame( $expected_wpadmin, current_user_can( 'edit_user', $target_id ), 'current_user_can( edit_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_single_site() {
		return array(
			// Administrators.
			'admin edits subscriber'                       => array( 'admin', 'subscriber', true, true ),
			'admin edits another admin'                    => array( 'admin', 'admin2', true, true ),
			'admin edits user manager'                     => array( 'admin', 'usermanager', true, true ),
			'admin edits admin hidden behind subscriber primary role' => array( 'admin', 'sub_plus_admin', true, true ),
			// WordPress doesn't check that the user exists for `edit_user`; UM does.
			'admin edits not existing user'                => array( 'admin', 'missing', false, true ),

			// Not privileged role with edit_users (e.g. Shop Manager).
			'user manager edits subscriber'                => array( 'usermanager', 'subscriber', true, true ),
			'user manager edits UM member'                 => array( 'usermanager', 'member', true, true ),
			'user manager edits editor (content roles not protected)' => array( 'usermanager', 'editor', true, true ),
			'user manager edits same level user manager'   => array( 'usermanager', 'usermanager2', true, true ),
			'user manager edits UM moderator'              => array( 'usermanager', 'moderator', true, true ),
			'user manager cannot edit admin'               => array( 'usermanager', 'admin', false, false ),
			'user manager cannot edit admin with subscriber primary' => array( 'usermanager', 'sub_plus_admin', false, false ),
			'user manager cannot edit promoter (has promote_users)' => array( 'usermanager', 'promoter', false, false ),

			// Different privileged capabilities: neither of them is "higher".
			'promoter cannot edit user manager (has delete_users)' => array( 'promoter', 'usermanager', false, false ),
			'promoter edits subscriber'                    => array( 'promoter', 'subscriber', true, true ),

			// User management via a secondary role.
			'subscriber + user manager edits subscriber'   => array( 'sub_plus_manager', 'subscriber', true, true ),
			'subscriber + user manager edits user manager' => array( 'sub_plus_manager', 'usermanager', true, true ),
			'subscriber + user manager cannot edit admin'  => array( 'sub_plus_manager', 'admin', false, false ),

			// No WP capability to manage users.
			'editor cannot edit subscriber'                => array( 'editor', 'subscriber', false, false ),
			'subscriber cannot edit UM member'             => array( 'subscriber', 'member', false, false ),
			'UM member cannot edit subscriber'             => array( 'member', 'subscriber', false, false ),
			'subscriber cannot edit admin'                 => array( 'subscriber', 'admin', false, false ),
			'guest cannot edit subscriber'                 => array( 'guest', 'subscriber', false, false ),

			// Own profile.
			'subscriber edits own profile'                 => array( 'subscriber', 'subscriber', true, true ),
			'admin edits own profile'                      => array( 'admin', 'admin', true, true ),
			'role without "Can edit their profile" cannot edit itself' => array( 'locked', 'locked', false, true ),
		);
	}

	/**
	 * @dataProvider data_um_role_settings
	 *
	 * @param string      $actor    Acting user.
	 * @param string      $role     Role of the acting user that gets the UM settings.
	 * @param array|false $limit    Roles the settings are limited to; false keeps the role settings.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Edited user.
	 * @param bool        $expected Expected `can_current_user_edit_user()` and `current_user_can( 'edit_user' )`.
	 */
	public function test_um_role_settings( $actor, $role, $limit, $site, $target, $expected ) {
		$this->prepare_um_role_settings_case( $actor, $role, $limit, $site );

		$target_id = $this->user( $target );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertSame( $expected, current_user_can( 'edit_user', $target_id ), 'current_user_can( edit_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_um_role_settings() {
		return self::um_role_settings_cases();
	}

	/**
	 * With several roles, the UM settings of the role with the highest priority apply.
	 *
	 * @dataProvider data_role_priority
	 * @group ms-excluded
	 *
	 * @param int  $member_priority Priority of um_member (um_locked has 10).
	 * @param bool $expected        Whether the user can edit their own profile.
	 */
	public function test_own_profile_follows_priority_role( $member_priority, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->update_role_meta( 'um_member', array( '_um_priority' => $member_priority ) );

		$this->act_as_user( 'locked' );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_edit_user( $this->user( 'locked' ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_role_priority() {
		return array(
			'locked role has higher priority' => array( 1, false ),
			'member role has higher priority' => array( 20, true ),
		);
	}

	/**
	 * UM role settings of the priority role narrow editing other users the same way in UM and in wp-admin:
	 * UM checks the per-user `edit_user` only, so the plural `edit_users` of a secondary role doesn't bypass them.
	 *
	 * @dataProvider data_priority_narrows_edit
	 * @group ms-excluded
	 *
	 * @param int  $manager_priority Priority of um_usermanager (subscriber has 0).
	 * @param bool $expected         Expected result of both checks.
	 */
	public function test_priority_role_settings_narrow_edit( $manager_priority, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->update_role_meta( 'um_usermanager', array( '_um_priority' => $manager_priority ) );
		$this->update_role_meta( 'subscriber', array( '_um_priority' => 3 ) );

		$this->act_as_user( 'sub_plus_manager' );
		$target_id = $this->user( 'member' );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertSame( $expected, current_user_can( 'edit_user', $target_id ), 'current_user_can( edit_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_priority_narrows_edit() {
		return array(
			'user manager role is the priority role' => array( 5, true ),
			'subscriber role is the priority role'   => array( 1, false ),
		);
	}

	/**
	 * The privileged capabilities list is filterable.
	 *
	 * @group ms-excluded
	 */
	public function test_privileged_capabilities_are_filterable() {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();

		$editor_id = $this->user( 'editor' );
		$this->act_as_user( 'usermanager' );
		$this->assertTrue( UM()->common()->users()->can_current_user_edit_user( $editor_id ) );

		$filter = static function ( $capabilities ) {
			$capabilities[] = 'edit_others_posts';
			return $capabilities;
		};
		add_filter( 'um_user_privileged_capabilities', $filter );

		$this->assertFalse( UM()->common()->users()->can_current_user_edit_user( $editor_id ), 'can_current_user_edit_user()' );
		$this->assertFalse( current_user_can( 'edit_user', $editor_id ), 'current_user_can( edit_user )' );

		remove_filter( 'um_user_privileged_capabilities', $filter );
	}

	/**
	 * @dataProvider data_multisite
	 * @group ms-required
	 *
	 * @param string $actor            Acting user.
	 * @param string $site             Site of the request.
	 * @param string $target           Edited user.
	 * @param bool   $expected_um      Expected `can_current_user_edit_user()`.
	 * @param bool   $expected_wpadmin Expected `current_user_can( 'edit_user' )` (wp-admin), Super Admins only.
	 */
	public function test_multisite( $actor, $site, $target, $expected_um, $expected_wpadmin ) {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();
		$this->act_as_user( $actor, $site );

		$target_id = $this->user( $target );

		$this->assertSame( $expected_um, UM()->common()->users()->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertSame( $expected_wpadmin, current_user_can( 'edit_user', $target_id ), 'current_user_can( edit_user )' );
		$this->assertSame( $expected_um, UM()->common()->users()->can_current_user_moderate_user( $target_id ), 'editing and moderation follow the same rule' );
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite() {
		return array(
			// Super Admin edits everyone, on any site.
			'super admin edits site2 member on site2'     => array( 'super', 'site2', 'site2_member', true, true ),
			'super admin edits member of two sites'       => array( 'super', 'site2', 'shared_member', true, true ),
			'super admin edits site3 member on site2'     => array( 'super', 'site2', 'site3_member', true, true ),
			'super admin edits main site admin'           => array( 'super', 'main', 'main_admin', true, true ),
			'super admin edits site2 admin'               => array( 'super', 'site2', 'site2_admin', true, true ),
			'super admin edits user without sites'        => array( 'super', 'main', 'orphan', true, true ),
			'super admin edits another super admin'       => array( 'super', 'main', 'super2', true, true ),

			// Subsite administrators: in UM the users who belong to their site only; wp-admin is for network admins.
			'site2 admin edits site2 member'              => array( 'site2_admin', 'site2', 'site2_member', true, false ),
			'site2 admin edits another site2 admin (same level)' => array( 'site2_admin', 'site2', 'site2_admin2', true, false ),
			'site2 admin cannot edit member of two sites' => array( 'site2_admin', 'site2', 'shared_member', false, false ),
			'site2 admin cannot edit site3 admin via site2' => array( 'site2_admin', 'site2', 'site2_member_site3_admin', false, false ),
			'site2 admin cannot edit site3 member'        => array( 'site2_admin', 'site2', 'site3_member', false, false ),
			'site2 admin cannot edit main site member'    => array( 'site2_admin', 'site2', 'main_member', false, false ),
			'site2 admin cannot edit user without sites'  => array( 'site2_admin', 'site2', 'orphan', false, false ),
			'site2 admin cannot edit super admin'         => array( 'site2_admin', 'site2', 'super', false, false ),
			'site2 admin cannot edit own site member from site3' => array( 'site2_admin', 'site3', 'site2_member', false, false ),
			'main site admin edits main site member'      => array( 'main_admin', 'main', 'main_member', true, false ),
			'main site admin cannot edit site2 member'    => array( 'main_admin', 'main', 'site2_member', false, false ),

			// A custom role with `edit_users` of site2 (UM settings: can edit everyone).
			'site2 user manager edits site2 member'       => array( 'site2_manager', 'site2', 'site2_member', true, false ),
			'site2 user manager cannot edit site2 admin'  => array( 'site2_manager', 'site2', 'site2_admin', false, false ),
			'site2 user manager cannot edit member of two sites' => array( 'site2_manager', 'site2', 'shared_member', false, false ),

			// Members.
			'site2 member cannot edit another site2 user' => array( 'site2_member', 'site2', 'site2_admin', false, false ),
			'guest cannot edit site2 member'              => array( 'guest', 'site2', 'site2_member', false, false ),
		);
	}

	/**
	 * On multisite, the UM role settings of a role without `manage_options` narrow the subsite rule, the same as on
	 * a single site: "Can edit other member accounts?" off → no editing and no moderation.
	 *
	 * @group ms-required
	 */
	public function test_multisite_um_role_settings_narrow_subsite_rule() {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();

		switch_to_blog( $this->sites['site2'] );
		$this->update_role_meta( 'um_usermanager', array( '_um_can_edit_everyone' => 0 ) );
		restore_current_blog();

		$this->act_as_user( 'site2_manager', 'site2' );
		$target_id = $this->user( 'site2_member' );

		$this->assertFalse( UM()->common()->users()->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertFalse( UM()->common()->users()->can_current_user_moderate_user( $target_id ), 'can_current_user_moderate_user()' );
	}

	/**
	 * The own profile on multisite is still decided by the UM role setting.
	 *
	 * @group ms-required
	 */
	public function test_multisite_subsite_admin_edits_own_profile() {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();
		$this->act_as_user( 'site2_admin', 'site2' );

		$this->assertTrue( UM()->common()->users()->can_current_user_edit_user( $this->user( 'site2_admin' ) ) );
	}

	/**
	 * The UM Profile form saves another user's profile only when the check allows it.
	 *
	 * @dataProvider data_profile_form
	 * @group ms-excluded
	 *
	 * @param string $actor    Acting user.
	 * @param string $target   Edited user.
	 * @param bool   $expected Whether the profile is saved.
	 */
	public function test_profile_form_submission( $actor, $target, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();

		$this->create_core_page( 'user' );
		$_SERVER['REQUEST_URI'] = '/user/';

		$form_id = $this->create_um_form(
			'profile',
			array(),
			array(
				'favorite_color' => array(
					'type'       => 'text',
					'metakey'    => 'favorite_color',
					'title'      => 'Favorite color',
					'label'      => 'Favorite color',
					'public'     => 1,
					'editable'   => true,
					'required'   => 0,
					'position'   => '1',
					'in_row'     => '_um_row_1',
					'in_sub_row' => '0',
					'in_column'  => '1',
					'in_group'   => '',
				),
			)
		);

		$target_id = $this->user( $target );
		update_user_meta( $target_id, 'favorite_color', 'red' );

		$this->act_as_user( $actor );

		$submit = function () use ( $form_id, $target_id ) {
			$this->submit_um_form(
				$form_id,
				array( 'favorite_color' => 'blue' ),
				array(
					'user_id'       => (string) $target_id,
					'profile_nonce' => wp_create_nonce( 'um-profile-nonce' . $form_id . $target_id ),
				)
			);
		};

		if ( $expected ) {
			$this->capture_redirect( $submit );
		} else {
			try {
				$submit();
				$this->fail( 'wp_die() was expected.' );
			} catch ( WPDieException $e ) {
				$this->assertSame( 'You are not allowed to edit this user.', $e->getMessage() );
			} catch ( UM_Test_Redirect_Exception $e ) {
				$this->fail( 'wp_die() was expected, got a redirect to ' . $e->location );
			}
		}

		$this->assertSame( $expected ? 'blue' : 'red', get_user_meta( $target_id, 'favorite_color', true ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_profile_form() {
		return array(
			'admin saves subscriber profile'            => array( 'admin', 'subscriber', true ),
			'user manager saves subscriber profile'     => array( 'usermanager', 'subscriber', true ),
			'user manager cannot save admin profile'    => array( 'usermanager', 'admin', false ),
			'user manager cannot save hidden admin profile' => array( 'usermanager', 'sub_plus_admin', false ),
			'promoter cannot save user manager profile' => array( 'promoter', 'usermanager', false ),
			'subscriber cannot save another member profile' => array( 'subscriber', 'member', false ),
		);
	}
}
