<?php
/**
 * Shared fixtures for the edit / delete / moderate permission tests of `um\common\Users`.
 *
 * The same users and roles are used by all three test classes, so the matrices can be compared
 * side by side. The file name doesn't end with `Test.php`, so PHPUnit doesn't collect it.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Users_PermissionsTestCase
 */
abstract class UM_Users_PermissionsTestCase extends UM_UnitTestCase {

	/**
	 * Fixture user IDs by key.
	 *
	 * @var int[]
	 */
	protected $users = array();

	/**
	 * Fixture site IDs by key (multisite only).
	 *
	 * @var int[]
	 */
	protected $sites = array();

	/**
	 * Custom roles of the single site fixture.
	 *
	 * WP capabilities decide who may manage users; UM role settings only narrow that. Priorities matter
	 * for users with several roles: the role with the highest `_um_priority` provides the UM settings.
	 *
	 * @return array[] Role key => [ UM role settings, WP capabilities ].
	 */
	protected static function single_site_roles() {
		return array(
			// Like WooCommerce Shop Manager: manages users, but isn't an administrator.
			'usermanager' => array(
				array(
					'_um_priority'            => 5,
					'_um_can_edit_everyone'   => 1,
					'_um_can_delete_everyone' => 1,
					'_um_can_access_wpadmin'  => 1,
				),
				array(
					'read'         => true,
					'list_users'   => true,
					'edit_users'   => true,
					'delete_users' => true,
				),
			),
			// Edits users and changes roles, but can't delete users.
			'promoter'    => array(
				array(
					'_um_priority'           => 5,
					'_um_can_edit_everyone'  => 1,
					'_um_can_access_wpadmin' => 1,
				),
				array(
					'read'          => true,
					'list_users'    => true,
					'edit_users'    => true,
					'promote_users' => true,
				),
			),
			// UM settings allow everything, but the role has no WP capabilities to manage users.
			'moderator'   => array(
				array(
					'_um_priority'            => 3,
					'_um_can_edit_everyone'   => 1,
					'_um_can_delete_everyone' => 1,
				),
				array( 'read' => true ),
			),
			'member'      => array(
				array(
					'_um_priority'         => 1,
					'_um_can_edit_profile' => 1,
				),
				array( 'read' => true ),
			),
			// Can't edit the own profile; higher priority than "member".
			'locked'      => array(
				array(
					'_um_priority'         => 10,
					'_um_can_edit_profile' => 0,
				),
				array( 'read' => true ),
			),
		);
	}

	/**
	 * Create the single site fixture: roles and users.
	 *
	 * Users (key => roles, the first role is the primary one):
	 * - admin, admin2: administrator;
	 * - editor: editor (content role, no user management);
	 * - contributor: contributor (a role not created by UM; tests give it UM settings to manage users);
	 * - subscriber: subscriber;
	 * - member: um_member;
	 * - locked: um_member + um_locked (um_locked has the higher priority);
	 * - usermanager, usermanager2: um_usermanager;
	 * - promoter: um_promoter;
	 * - moderator: um_moderator;
	 * - sub_plus_admin: subscriber + administrator (an administrator with a "harmless" primary role);
	 * - sub_plus_manager: subscriber + um_usermanager (user management via a secondary role).
	 */
	protected function create_single_site_fixture() {
		foreach ( self::single_site_roles() as $key => $role ) {
			$this->create_um_role( $key, $role[0], $role[1] );
		}

		$users = array(
			'admin'            => array( 'administrator' ),
			'admin2'           => array( 'administrator' ),
			'editor'           => array( 'editor' ),
			'contributor'      => array( 'contributor' ),
			'subscriber'       => array( 'subscriber' ),
			'member'           => array( 'um_member' ),
			'locked'           => array( 'um_member', 'um_locked' ),
			'usermanager'      => array( 'um_usermanager' ),
			'usermanager2'     => array( 'um_usermanager' ),
			'promoter'         => array( 'um_promoter' ),
			'moderator'        => array( 'um_moderator' ),
			'sub_plus_admin'   => array( 'subscriber', 'administrator' ),
			'sub_plus_manager' => array( 'subscriber', 'um_usermanager' ),
		);

		foreach ( $users as $key => $roles ) {
			$this->users[ $key ] = $this->create_user_with_roles( $roles );
			UM()->common()->users()->set_status( $this->users[ $key ], 'approved' );
		}
	}

	/**
	 * Create the multisite fixture: the main site + `site2` + `site3`, and users with different
	 * memberships. Users created by the factory are added to the main site, so the users of other
	 * sites are removed from it.
	 *
	 * Users (key => memberships):
	 * - super, super2: Super Admins, administrators of the main site;
	 * - main_admin: administrator of the main site only;
	 * - site2_admin, site2_admin2: administrators of site2 only;
	 * - site3_admin: administrator of site3 only;
	 * - site2_manager: um_usermanager (edit_users, delete_users) of site2 only;
	 * - site2_contributor: contributor of site2 only (tests give it UM settings to manage users);
	 * - site2_member: subscriber of site2 only;
	 * - site3_member: subscriber of site3 only;
	 * - main_member: subscriber of the main site only;
	 * - shared_member: subscriber of site2 and site3;
	 * - site2_member_site3_admin: subscriber of site2 and administrator of site3;
	 * - orphan: a network user without any site.
	 */
	protected function create_network_fixture() {
		// UM sets up every new site (`Multisite::create_new_blog()`). It is also hooked to the deprecated
		// `wpmu_new_blog`, and the setup queues Action Scheduler actions, whose tables don't exist on sites
		// created inside the test transaction.
		$this->setExpectedDeprecated( 'wpmu_new_blog' );
		add_filter( 'pre_as_enqueue_async_action', '__return_zero' );
		add_filter( 'pre_as_schedule_single_action', '__return_zero' );
		add_filter( 'pre_as_schedule_recurring_action', '__return_zero' );

		$this->sites = array(
			'main'  => get_current_blog_id(),
			'site2' => self::factory()->blog->create( array( 'path' => '/site2/' ) ),
			'site3' => self::factory()->blog->create( array( 'path' => '/site3/' ) ),
		);

		remove_filter( 'pre_as_enqueue_async_action', '__return_zero' );
		remove_filter( 'pre_as_schedule_single_action', '__return_zero' );
		remove_filter( 'pre_as_schedule_recurring_action', '__return_zero' );

		// Custom UM role of site2. UM roles are stored per site.
		switch_to_blog( $this->sites['site2'] );
		$roles = self::single_site_roles();
		$this->create_um_role( 'usermanager', $roles['usermanager'][0], $roles['usermanager'][1] );
		restore_current_blog();
		$this->reload_roles();

		$memberships = array(
			'super'                    => array( 'main' => 'administrator' ),
			'super2'                   => array( 'main' => 'administrator' ),
			'main_admin'               => array( 'main' => 'administrator' ),
			'site2_admin'              => array( 'site2' => 'administrator' ),
			'site2_admin2'             => array( 'site2' => 'administrator' ),
			'site3_admin'              => array( 'site3' => 'administrator' ),
			'site2_manager'            => array( 'site2' => 'um_usermanager' ),
			'site2_contributor'        => array( 'site2' => 'contributor' ),
			'site2_member'             => array( 'site2' => 'subscriber' ),
			'site3_member'             => array( 'site3' => 'subscriber' ),
			'main_member'              => array( 'main' => 'subscriber' ),
			'shared_member'            => array(
				'site2' => 'subscriber',
				'site3' => 'subscriber',
			),
			'site2_member_site3_admin' => array(
				'site2' => 'subscriber',
				'site3' => 'administrator',
			),
			'orphan'                   => array(),
		);

		foreach ( $memberships as $key => $sites ) {
			$user_id = self::factory()->user->create();
			remove_user_from_blog( $user_id, $this->sites['main'] );

			foreach ( $sites as $site => $role ) {
				add_user_to_blog( $this->sites[ $site ], $user_id, $role );
			}

			UM()->common()->users()->set_status( $user_id, 'approved' );
			$this->users[ $key ] = $user_id;
		}

		grant_super_admin( $this->users['super'] );
		grant_super_admin( $this->users['super2'] );
	}

	/**
	 * UM settings that let a role manage other users without WP capabilities, e.g. for a role that
	 * isn't created by UM ("Can edit other member accounts?", "Can delete other members?").
	 *
	 * @param array $roles Roles the settings are limited to (`_um_can_edit_roles` / `_um_can_delete_roles`).
	 *
	 * @return array
	 */
	protected static function manage_users_settings( array $roles = array() ) {
		return array(
			'_um_priority'            => 3,
			'_um_can_edit_everyone'   => 1,
			'_um_can_edit_roles'      => $roles,
			'_um_can_delete_everyone' => 1,
			'_um_can_delete_roles'    => $roles,
		);
	}

	/**
	 * Cases for roles that manage users through UM role settings only, without WP user capabilities.
	 *
	 * UM settings ("Can edit other member accounts?", "Can delete other members?") let such a role, e.g. a role
	 * not created by UM, edit / delete / moderate other users. They are limited by the roles list of the setting
	 * and never allow a more privileged user. On multisite WordPress maps `edit_user` / `delete_user` to
	 * `manage_network_users`, so the UM settings don't apply there.
	 *
	 * @return array[] [ actor, role of the actor, roles limit (false = keep the role settings), site, target, expected ].
	 */
	protected static function um_role_settings_cases() {
		return array(
			'contributor with UM settings: subscriber'    => array( 'contributor', 'contributor', array(), null, 'subscriber', true ),
			'contributor with UM settings: UM member'     => array( 'contributor', 'contributor', array(), null, 'member', true ),
			'contributor with UM settings: editor (content roles not protected)' => array( 'contributor', 'contributor', array(), null, 'editor', true ),
			'contributor with UM settings: not an admin'  => array( 'contributor', 'contributor', array(), null, 'admin', false ),
			'contributor with UM settings: not an admin behind subscriber' => array( 'contributor', 'contributor', array(), null, 'sub_plus_admin', false ),
			'contributor with UM settings: not a user manager' => array( 'contributor', 'contributor', array(), null, 'usermanager', false ),
			'contributor limited to subscribers: subscriber' => array( 'contributor', 'contributor', array( 'subscriber' ), null, 'subscriber', true ),
			'contributor limited to subscribers: not a UM member' => array( 'contributor', 'contributor', array( 'subscriber' ), null, 'member', false ),
			'contributor without UM settings: not a subscriber' => array( 'contributor', 'contributor', false, null, 'subscriber', false ),
			'UM custom role with UM settings: subscriber' => array( 'moderator', 'um_moderator', false, null, 'subscriber', true ),
			'UM custom role with UM settings: not an admin' => array( 'moderator', 'um_moderator', false, null, 'admin', false ),
			'multisite: site2 contributor with UM settings: not site2 member' => array( 'site2_contributor', 'contributor', array(), 'site2', 'site2_member', false ),
		);
	}

	/**
	 * Prepare a case of um_role_settings_cases(): fixture, UM settings of the actor's role on the site of the
	 * request, and the current user.
	 *
	 * @param string      $actor Acting user.
	 * @param string      $role  Role of the acting user that gets the settings.
	 * @param array|false $limit Roles the settings are limited to; false keeps the role settings as they are.
	 * @param string|null $site  Site of the request (multisite) or null.
	 */
	protected function prepare_um_role_settings_case( $actor, $role, $limit, $site ) {
		if ( null === $site ) {
			$this->skipWithMultisite();
			$this->create_single_site_fixture();
		} else {
			$this->skipWithoutMultisite();
			$this->create_network_fixture();
		}

		// Change the role settings before the user is loaded: UM keeps the loaded profile with the permissions.
		if ( false !== $limit ) {
			// UM role settings are stored per site.
			if ( null !== $site ) {
				switch_to_blog( $this->sites[ $site ] );
			}
			$this->update_role_meta( $role, self::manage_users_settings( $limit ) );
			if ( null !== $site ) {
				restore_current_blog();
			}
		}

		$this->act_as_user( $actor, $site );
	}

	/**
	 * Get a fixture user ID. `guest` is a logged-out visitor (0), `missing` a not existing user.
	 *
	 * @param string $key Fixture user key.
	 *
	 * @return int
	 */
	protected function user( $key ) {
		if ( 'guest' === $key ) {
			return 0;
		}
		if ( 'missing' === $key ) {
			return PHP_INT_MAX;
		}

		$this->assertArrayHasKey( $key, $this->users, "Unknown fixture user {$key}." );
		return $this->users[ $key ];
	}

	/**
	 * Act as a fixture user on a fixture site (multisite) or on the current site.
	 *
	 * The site is switched with switch_to_blog(), the same way WordPress loads the site of the request.
	 * It is restored in tear_down().
	 *
	 * @param string      $actor Fixture user key.
	 * @param string|null $site  Fixture site key, multisite only.
	 */
	protected function act_as_user( $actor, $site = null ) {
		if ( null !== $site ) {
			switch_to_blog( $this->sites[ $site ] );
			$this->reload_roles();
		}

		$this->act_as( $this->user( $actor ) );
	}

	/**
	 * Restore the site switched by act_as_user().
	 */
	public function tear_down() {
		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
		}

		parent::tear_down();
	}
}
