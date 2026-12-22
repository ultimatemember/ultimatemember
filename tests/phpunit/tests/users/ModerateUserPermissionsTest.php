<?php
/**
 * Who may change which user's account status (approve, reject, reactivate, put as pending, resend
 * activation, deactivate): `um\common\Users::can_current_user_moderate_user()` and the general gate
 * `can_current_user_moderate_users()`, and the handlers that use them: wp-admin row actions, wp-admin bulk
 * actions and the front-end profile actions.
 *
 * Rules covered:
 * - Everyone who can edit a user can change their status (see UM_Users_EditUserPermissionsTest), including
 *   roles that edit users through UM role settings only (front-end actions).
 * - Multisite: a subsite administrator (role with `edit_users` on the current site) can change the status
 *   of a user who is a member of the current site only (the status is network-wide), isn't a Super Admin
 *   and isn't more privileged. Super Admins moderate everyone.
 *
 * Run the multisite cases with `WP_MULTISITE=1`.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-users-permissionstestcase.php';

/**
 * Class UM_Users_ModerateUserPermissionsTest
 *
 * @group users
 * @group security
 * @covers \um\common\Users::can_current_user_moderate_user
 * @covers \um\common\Users::can_current_user_moderate_users
 * @covers \um\admin\Actions_Listener::actions_listener
 * @covers \um\admin\Users_Columns::handle_bulk_actions
 * @covers \um\frontend\Actions_Listener::actions_listener
 */
class UM_Users_ModerateUserPermissionsTest extends UM_Users_PermissionsTestCase {

	/**
	 * @dataProvider data_single_site
	 * @group ms-excluded
	 *
	 * @param string $actor    Acting user.
	 * @param string $target   Moderated user.
	 * @param bool   $expected Expected `can_current_user_moderate_user()`.
	 */
	public function test_single_site( $actor, $target, $expected ) {
		$this->skipWithMultisite();
		$this->create_single_site_fixture();
		$this->act_as_user( $actor );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_moderate_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_single_site() {
		return array(
			'admin moderates subscriber'                => array( 'admin', 'subscriber', true ),
			'admin moderates another admin'             => array( 'admin', 'admin2', true ),
			'admin moderates admin hidden behind subscriber primary role' => array( 'admin', 'sub_plus_admin', true ),
			'admin cannot moderate not existing user'   => array( 'admin', 'missing', false ),
			'user manager moderates subscriber'         => array( 'usermanager', 'subscriber', true ),
			'user manager moderates same level user manager' => array( 'usermanager', 'usermanager2', true ),
			'user manager cannot moderate admin'        => array( 'usermanager', 'admin', false ),
			'user manager cannot moderate hidden admin' => array( 'usermanager', 'sub_plus_admin', false ),
			'user manager cannot moderate promoter (has promote_users)' => array( 'usermanager', 'promoter', false ),
			'promoter moderates subscriber'             => array( 'promoter', 'subscriber', true ),
			'promoter cannot moderate user manager (has delete_users)' => array( 'promoter', 'usermanager', false ),
			'subscriber + user manager moderates subscriber' => array( 'sub_plus_manager', 'subscriber', true ),
			'subscriber + user manager cannot moderate admin' => array( 'sub_plus_manager', 'admin', false ),
			'editor cannot moderate subscriber'         => array( 'editor', 'subscriber', false ),
			'subscriber cannot moderate UM member'      => array( 'subscriber', 'member', false ),
			'UM member cannot moderate subscriber'      => array( 'member', 'subscriber', false ),
			'subscriber cannot moderate admin'          => array( 'subscriber', 'admin', false ),
			'guest cannot moderate subscriber'          => array( 'guest', 'subscriber', false ),
		);
	}

	/**
	 * @dataProvider data_um_role_settings
	 *
	 * @param string      $actor    Acting user.
	 * @param string      $role     Role of the acting user that gets the UM settings.
	 * @param array|false $limit    Roles the settings are limited to; false keeps the role settings.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Moderated user.
	 * @param bool        $expected Expected `can_current_user_moderate_user()`.
	 */
	public function test_um_role_settings( $actor, $role, $limit, $site, $target, $expected ) {
		$this->prepare_um_role_settings_case( $actor, $role, $limit, $site );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_moderate_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_um_role_settings() {
		return self::um_role_settings_cases();
	}

	/**
	 * A role that moderates through UM settings only uses the front-end profile actions. The wp-admin status
	 * actions need `edit_users` (and users.php needs `list_users`).
	 *
	 * @group ms-excluded
	 */
	public function test_um_role_settings_moderate_on_front_end_only() {
		$this->prepare_um_role_settings_case( 'contributor', 'contributor', array( 'subscriber' ), null );
		add_filter( 'um_disable_email_notification_sending', '__return_true' );

		$this->assertFalse( UM()->common()->users()->can_current_user_moderate_users(), 'wp-admin gate' );

		foreach ( array(
			'subscriber' => 'approved',
			'member'     => 'awaiting_admin_review',
			'admin2'     => 'awaiting_admin_review',
		) as $target => $expected ) {
			$target_id = $this->user( $target );
			UM()->common()->users()->set_status( $target_id, 'awaiting_admin_review' );

			$_REQUEST = array(
				'um_action' => 'approve_user',
				'uid'       => (string) $target_id,
				'nonce'     => wp_create_nonce( 'approve_user' . $target_id ),
			);
			$_GET     = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request data.

			$this->capture_redirect(
				static function () {
					( new um\frontend\Actions_Listener() )->actions_listener();
				}
			);

			$this->assert_status( $target_id, $expected );
		}
	}

	/**
	 * @dataProvider data_multisite
	 * @group ms-required
	 *
	 * @param string $actor    Acting user.
	 * @param string $site     Site of the request.
	 * @param string $target   Moderated user.
	 * @param bool   $expected Expected `can_current_user_moderate_user()`.
	 */
	public function test_multisite( $actor, $site, $target, $expected ) {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();
		$this->act_as_user( $actor, $site );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_moderate_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite() {
		return array(
			// Super Admin moderates everyone, on any site.
			'super admin moderates site2 member'           => array( 'super', 'site2', 'site2_member', true ),
			'super admin moderates member of two sites'    => array( 'super', 'site2', 'shared_member', true ),
			'super admin moderates site3 member on site2'  => array( 'super', 'site2', 'site3_member', true ),
			'super admin moderates site2 admin'            => array( 'super', 'site2', 'site2_admin', true ),
			'super admin moderates user without sites'     => array( 'super', 'main', 'orphan', true ),

			// Subsite administrator: members of the own site only.
			'site2 admin moderates site2 member'           => array( 'site2_admin', 'site2', 'site2_member', true ),
			'site2 admin moderates another site2 admin (same level)' => array( 'site2_admin', 'site2', 'site2_admin2', true ),
			'site2 admin cannot moderate member of two sites' => array( 'site2_admin', 'site2', 'shared_member', false ),
			'site2 admin cannot moderate site3 admin via site2' => array( 'site2_admin', 'site2', 'site2_member_site3_admin', false ),
			'site2 admin cannot moderate site3 member'     => array( 'site2_admin', 'site2', 'site3_member', false ),
			'site2 admin cannot moderate main site member' => array( 'site2_admin', 'site2', 'main_member', false ),
			'site2 admin cannot moderate user without sites' => array( 'site2_admin', 'site2', 'orphan', false ),
			'site2 admin cannot moderate super admin'      => array( 'site2_admin', 'site2', 'super', false ),
			'site2 admin cannot moderate own site member from site3' => array( 'site2_admin', 'site3', 'site2_member', false ),
			'site2 admin cannot moderate site3 member on site3' => array( 'site2_admin', 'site3', 'site3_member', false ),
			'main site admin moderates main site member'   => array( 'main_admin', 'main', 'main_member', true ),
			'main site admin cannot moderate site2 member' => array( 'main_admin', 'main', 'site2_member', false ),

			// Not privileged role with edit_users on site2.
			'site2 user manager moderates site2 member'    => array( 'site2_manager', 'site2', 'site2_member', true ),
			'site2 user manager cannot moderate site2 admin' => array( 'site2_manager', 'site2', 'site2_admin', false ),
			'site2 user manager cannot moderate member of two sites' => array( 'site2_manager', 'site2', 'shared_member', false ),

			// Members.
			'site2 member cannot moderate another site2 member' => array( 'site2_member', 'site2', 'site2_admin', false ),
			'member of two sites cannot moderate site2 member' => array( 'shared_member', 'site2', 'site2_member', false ),
			'guest cannot moderate site2 member'           => array( 'guest', 'site2', 'site2_member', false ),
		);
	}

	/**
	 * The general gate of the wp-admin status actions.
	 *
	 * @dataProvider data_gate
	 *
	 * @param string      $actor    Acting user.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param bool        $expected Expected `can_current_user_moderate_users()`.
	 */
	public function test_gate( $actor, $site, $expected ) {
		if ( null === $site ) {
			$this->skipWithMultisite();
			$this->create_single_site_fixture();
		} else {
			$this->skipWithoutMultisite();
			$this->create_network_fixture();
		}
		$this->act_as_user( $actor, $site );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_moderate_users() );
	}

	/**
	 * @return array[]
	 */
	public static function data_gate() {
		return array(
			'single site: admin'                     => array( 'admin', null, true ),
			'single site: user manager'              => array( 'usermanager', null, true ),
			'single site: promoter'                  => array( 'promoter', null, true ),
			'single site: subscriber + manager'      => array( 'sub_plus_manager', null, true ),
			'single site: editor'                    => array( 'editor', null, false ),
			'single site: subscriber'                => array( 'subscriber', null, false ),
			'single site: guest'                     => array( 'guest', null, false ),
			'multisite: super admin on site2'        => array( 'super', 'site2', true ),
			'multisite: site2 admin on site2'        => array( 'site2_admin', 'site2', true ),
			'multisite: site2 admin on site3'        => array( 'site2_admin', 'site3', false ),
			'multisite: site2 user manager on site2' => array( 'site2_manager', 'site2', true ),
			'multisite: site2 member on site2'       => array( 'site2_member', 'site2', false ),
			'multisite: guest on site2'              => array( 'guest', 'site2', false ),
		);
	}

	/**
	 * wp-admin > Users row action "Approve" (`um_adm_action=approve_user`).
	 *
	 * @dataProvider data_handlers
	 *
	 * @param string      $actor    Acting user.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Pending user.
	 * @param bool        $expected Whether the user is approved.
	 */
	public function test_wpadmin_row_action( $actor, $site, $target, $expected ) {
		$target_id = $this->prepare_handler_test( $actor, $site, $target );

		$_REQUEST = array(
			'um_adm_action'    => 'approve_user',
			'uid'              => (string) $target_id,
			'_wpnonce'         => wp_create_nonce( 'approve_user' . $target_id ),
			'_wp_http_referer' => '/wp-admin/users.php',
		);
		$_GET     = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request data.

		$run = static function () {
			( new um\admin\Actions_Listener() )->actions_listener();
		};

		if ( UM()->common()->users()->can_current_user_moderate_users() ) {
			$this->capture_redirect( $run );
		} else {
			// Not allowed at all: the listener returns without a redirect.
			$run();
		}

		$this->assert_status( $target_id, $expected ? 'approved' : 'awaiting_admin_review' );
	}

	/**
	 * wp-admin > Users bulk action "Approve Membership" for the target and a user of another site.
	 *
	 * @dataProvider data_handlers
	 *
	 * @param string      $actor    Acting user.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Pending user.
	 * @param bool        $expected Whether the user is approved.
	 */
	public function test_wpadmin_bulk_action( $actor, $site, $target, $expected ) {
		$target_id = $this->prepare_handler_test( $actor, $site, $target );

		$_REQUEST = array(
			'_um_wpnonce'      => wp_create_nonce( 'um-bulk-users' ),
			'_wp_http_referer' => '/wp-admin/users.php',
		);

		$columns = ( new ReflectionClass( 'um\admin\Users_Columns' ) )->newInstanceWithoutConstructor();

		try {
			$columns->handle_bulk_actions( '/wp-admin/users.php', 'um_approve_membership', array( $target_id ) );
		} catch ( WPDieException $e ) {
			// Roles without `edit_users` are stopped before any user is processed.
			$this->assertFalse( $expected, 'wp_die(): ' . $e->getMessage() );
		}

		$this->assert_status( $target_id, $expected ? 'approved' : 'awaiting_admin_review' );
	}

	/**
	 * Front-end profile action "Approve Membership" (`um_action=approve_user`).
	 *
	 * @dataProvider data_handlers
	 *
	 * @param string      $actor    Acting user.
	 * @param string|null $site     Site of the request (multisite) or null.
	 * @param string      $target   Pending user.
	 * @param bool        $expected Whether the user is approved.
	 */
	public function test_frontend_action( $actor, $site, $target, $expected ) {
		$target_id = $this->prepare_handler_test( $actor, $site, $target );

		$_REQUEST = array(
			'um_action' => 'approve_user',
			'uid'       => (string) $target_id,
			'nonce'     => wp_create_nonce( 'approve_user' . $target_id ),
		);
		$_GET     = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test request data.

		$location = $this->capture_redirect(
			static function () {
				( new um\frontend\Actions_Listener() )->actions_listener();
			}
		);

		$this->assert_status( $target_id, $expected ? 'approved' : 'awaiting_admin_review' );
		if ( ! $expected ) {
			$this->assertStringContainsString( 'um_action_error=', $location );
		}
	}

	/**
	 * Cases for the three handlers.
	 *
	 * @return array[]
	 */
	public static function data_handlers() {
		return array(
			'single site: admin approves subscriber'       => array( 'admin', null, 'subscriber', true ),
			'single site: user manager approves subscriber' => array( 'usermanager', null, 'subscriber', true ),
			'single site: user manager cannot approve admin' => array( 'usermanager', null, 'admin2', false ),
			'single site: user manager cannot approve hidden admin' => array( 'usermanager', null, 'sub_plus_admin', false ),
			'single site: editor cannot approve subscriber' => array( 'editor', null, 'subscriber', false ),
			'single site: subscriber cannot approve UM member' => array( 'subscriber', null, 'member', false ),
			'multisite: super admin approves member of two sites' => array( 'super', 'site2', 'shared_member', true ),
			'multisite: site2 admin approves site2 member' => array( 'site2_admin', 'site2', 'site2_member', true ),
			'multisite: site2 user manager approves site2 member' => array( 'site2_manager', 'site2', 'site2_member', true ),
			'multisite: site2 admin cannot approve member of two sites' => array( 'site2_admin', 'site2', 'shared_member', false ),
			'multisite: site2 admin cannot approve site3 member' => array( 'site2_admin', 'site2', 'site3_member', false ),
			'multisite: site2 admin cannot approve site3 admin' => array( 'site2_admin', 'site2', 'site2_member_site3_admin', false ),
			'multisite: site2 user manager cannot approve site2 admin' => array( 'site2_manager', 'site2', 'site2_admin2', false ),
			'multisite: site2 member cannot approve site2 member' => array( 'shared_member', 'site2', 'site2_member', false ),
		);
	}

	/**
	 * Create the fixture of the case, put the target on manual review and act as the actor.
	 *
	 * @param string      $actor  Acting user.
	 * @param string|null $site   Site of the request (multisite) or null.
	 * @param string      $target Moderated user.
	 *
	 * @return int Target user ID.
	 */
	private function prepare_handler_test( $actor, $site, $target ) {
		if ( null === $site ) {
			$this->skipWithMultisite();
			$this->create_single_site_fixture();
		} else {
			$this->skipWithoutMultisite();
			$this->create_network_fixture();
		}

		$target_id = $this->user( $target );
		UM()->common()->users()->set_status( $target_id, 'awaiting_admin_review' );

		// Approval sends an email; no mail in tests.
		add_filter( 'um_disable_email_notification_sending', '__return_true' );

		$this->act_as_user( $actor, $site );

		return $target_id;
	}

	/**
	 * @param int    $user_id  User ID.
	 * @param string $expected Expected UM account status.
	 */
	private function assert_status( $user_id, $expected ) {
		UM()->user()->remove_cache( $user_id );
		$this->assertSame( $expected, UM()->common()->users()->get_status( $user_id ) );
	}
}
