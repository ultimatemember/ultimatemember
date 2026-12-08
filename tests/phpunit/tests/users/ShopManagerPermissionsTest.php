<?php
/**
 * What a WooCommerce Shop Manager can do with other users through Ultimate Member: edit, delete and
 * moderate (change the account status), on a single site and on multisite.
 *
 * WooCommerce is emulated with the same filters it adds (wc-user-functions.php):
 * - `user_has_cap` (`wc_shop_manager_has_capability()`): a shop manager gets `edit_users` on the fly; the role
 *   itself doesn't have it, and has no `delete_users`;
 * - `map_meta_cap` (`wc_modify_map_meta_cap()`): `edit_user`, `remove_user`, `promote_user`, `delete_user`
 *   are denied for administrators, and for a shop manager they are allowed only for users whose roles are all
 *   in `woocommerce_shop_manager_editable_roles` (default: `customer`).
 * The shop_manager role gets the capabilities WooCommerce installs (WC_Install::create_roles()).
 *
 * Run the multisite cases with `WP_MULTISITE=1`.
 *
 * @package UM\Tests
 */

require_once __DIR__ . '/class-um-users-permissionstestcase.php';

/**
 * Class UM_Users_ShopManagerPermissionsTest
 *
 * @group users
 * @group security
 * @group woocommerce
 * @covers \um\common\Users::can_current_user_edit_user
 * @covers \um\common\Users::can_current_user_delete_user
 * @covers \um\common\Users::can_current_user_moderate_user
 * @covers \um\common\Users::can_current_user_moderate_users
 */
class UM_Users_ShopManagerPermissionsTest extends UM_Users_PermissionsTestCase {

	/**
	 * Capabilities of the shop_manager role as WooCommerce installs them (no `edit_users`, no `delete_users`).
	 *
	 * @return bool[]
	 */
	private static function shop_manager_caps() {
		$caps = array();
		foreach ( array( 'level_9', 'level_8', 'level_7', 'level_6', 'level_5', 'level_4', 'level_3', 'level_2', 'level_1', 'level_0', 'read', 'read_private_pages', 'read_private_posts', 'edit_posts', 'edit_pages', 'edit_published_posts', 'edit_published_pages', 'edit_private_pages', 'edit_private_posts', 'edit_others_posts', 'edit_others_pages', 'publish_posts', 'publish_pages', 'delete_posts', 'delete_pages', 'delete_private_pages', 'delete_private_posts', 'delete_published_pages', 'delete_published_posts', 'delete_others_posts', 'delete_others_pages', 'manage_categories', 'manage_links', 'moderate_comments', 'upload_files', 'export', 'import', 'list_users', 'edit_theme_options', 'manage_woocommerce', 'create_customers', 'view_woocommerce_reports' ) as $cap ) {
			$caps[ $cap ] = true;
		}
		return $caps;
	}

	public function set_up() {
		parent::set_up();

		add_filter( 'user_has_cap', array( __CLASS__, 'wc_shop_manager_has_capability' ), 10, 4 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'wc_modify_map_meta_cap' ), 10, 4 );
	}

	public function tear_down() {
		remove_filter( 'user_has_cap', array( __CLASS__, 'wc_shop_manager_has_capability' ), 10 );
		remove_filter( 'map_meta_cap', array( __CLASS__, 'wc_modify_map_meta_cap' ), 10 );

		parent::tear_down();
	}

	/**
	 * Copy of `wc_user_has_role()`.
	 *
	 * @param WP_User|int $user User.
	 * @param string      $role Role.
	 *
	 * @return bool
	 */
	private static function wc_user_has_role( $user, $role ) {
		if ( ! is_object( $user ) ) {
			$user = get_userdata( $user );
		}
		return $user && ! empty( $user->roles ) && in_array( $role, $user->roles, true );
	}

	/**
	 * Copy of `wc_shop_manager_has_capability()`.
	 *
	 * @param bool[]  $allcaps All capabilities.
	 * @param array   $caps    Required capabilities.
	 * @param array   $args    Arguments.
	 * @param WP_User $user    User.
	 *
	 * @return bool[]
	 */
	public static function wc_shop_manager_has_capability( $allcaps, $caps, $args, $user ) {
		if ( self::wc_user_has_role( $user, 'shop_manager' ) ) {
			$allcaps['edit_users'] = true;
		}
		return $allcaps;
	}

	/**
	 * Copy of `wc_modify_map_meta_cap()`.
	 *
	 * @param array  $caps    Capabilities.
	 * @param string $cap     Capability.
	 * @param int    $user_id User ID.
	 * @param array  $args    Arguments.
	 *
	 * @return array
	 */
	public static function wc_modify_map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( is_multisite() && is_super_admin() ) {
			return $caps;
		}
		switch ( $cap ) {
			case 'edit_user':
			case 'remove_user':
			case 'promote_user':
			case 'delete_user':
				if ( ! isset( $args[0] ) || $args[0] === $user_id ) {
					break;
				} elseif ( ! self::wc_user_has_role( get_current_user_id(), 'administrator' ) ) {
					if ( self::wc_user_has_role( $args[0], 'administrator' ) ) {
						$caps[] = 'do_not_allow';
					} elseif ( self::wc_user_has_role( get_current_user_id(), 'shop_manager' ) ) {
						$userdata = get_userdata( $args[0] );
						if ( ! $userdata instanceof WP_User ) {
							break;
						}
						$editable_roles  = apply_filters( 'woocommerce_shop_manager_editable_roles', array( 'customer' ) );
						$can_manage_user = ! empty( $userdata->roles ) && empty( array_diff( $userdata->roles, array_unique( $editable_roles ) ) );
						if ( ! $can_manage_user ) {
							$caps[] = 'do_not_allow';
						}
					}
				}
				break;
		}
		return $caps;
	}

	/**
	 * Add the WooCommerce roles on the current site. UM has no settings for them until they are saved in
	 * Ultimate Member > User Roles.
	 */
	private function add_woocommerce_roles() {
		add_role( 'customer', 'Customer', array( 'read' => true ) );
		add_role( 'shop_manager', 'Shop manager', self::shop_manager_caps() );
		$this->reload_roles();
	}

	/**
	 * Single site: the shared fixture + WooCommerce roles and users.
	 *
	 * Extra users: shop_manager, shop_manager2, customer, customer_subscriber (customer + subscriber).
	 */
	private function create_shop_fixture() {
		$this->skipWithMultisite();
		$this->add_woocommerce_roles();
		$this->create_single_site_fixture();

		$users = array(
			'shop_manager'        => array( 'shop_manager' ),
			'shop_manager2'       => array( 'shop_manager' ),
			'customer'            => array( 'customer' ),
			'customer_subscriber' => array( 'customer', 'subscriber' ),
		);
		foreach ( $users as $key => $roles ) {
			$this->users[ $key ] = $this->create_user_with_roles( $roles );
			UM()->common()->users()->set_status( $this->users[ $key ], 'approved' );
		}
	}

	/**
	 * Multisite: the shared network fixture + WooCommerce roles on site2 and users.
	 *
	 * Extra users: site2_shop_manager (shop_manager of site2 only), site2_customer (customer of site2 only),
	 * shared_customer (customer of site2 and site3).
	 */
	private function create_shop_network_fixture() {
		$this->skipWithoutMultisite();
		$this->create_network_fixture();

		foreach ( array( 'site2', 'site3' ) as $site ) {
			switch_to_blog( $this->sites[ $site ] );
			$this->add_woocommerce_roles();
			restore_current_blog();
		}

		$memberships = array(
			'site2_shop_manager' => array( 'site2' => 'shop_manager' ),
			'site2_customer'     => array( 'site2' => 'customer' ),
			'shared_customer'    => array(
				'site2' => 'customer',
				'site3' => 'customer',
			),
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
		$this->reload_roles();
	}

	/**
	 * Assert all checks for one target.
	 *
	 * @param string $target   Target user.
	 * @param array  $expected Expected results: edit, wp_edit, delete, wp_delete, moderate.
	 */
	private function assert_permissions( $target, array $expected ) {
		$target_id = $this->user( $target );
		$users     = UM()->common()->users();

		$actual = array(
			'edit'      => $users->can_current_user_edit_user( $target_id ),
			'wp_edit'   => current_user_can( 'edit_user', $target_id ),
			'delete'    => $users->can_current_user_delete_user( $target_id ),
			'wp_delete' => current_user_can( 'delete_user', $target_id ),
			'moderate'  => $users->can_current_user_moderate_user( $target_id ),
		);

		$this->assertSame( $expected, array_intersect_key( $actual, $expected ) );
	}

	/**
	 * What the shop manager can do on a single site where WooCommerce rules and UM agree.
	 *
	 * @dataProvider data_single_site
	 * @group ms-excluded
	 *
	 * @param string $target   Target user.
	 * @param array  $expected Expected results: edit, wp_edit, delete, wp_delete, moderate.
	 */
	public function test_single_site( $target, array $expected ) {
		$this->create_shop_fixture();
		$this->act_as_user( 'shop_manager' );

		$this->assert_permissions( $target, $expected );
	}

	/**
	 * @return array[]
	 */
	public static function data_single_site() {
		$all = static function ( $edit, $delete, $moderate ) {
			return array(
				'edit'      => $edit,
				'wp_edit'   => $edit,
				'delete'    => $delete,
				'wp_delete' => $delete,
				'moderate'  => $moderate,
			);
		};

		return array(
			'customer: edit and moderate, no delete (no delete_users)' => array( 'customer', $all( true, false, true ) ),
			'administrator: nothing'                  => array( 'admin', $all( false, false, false ) ),
			'administrator behind subscriber primary role: nothing' => array( 'sub_plus_admin', $all( false, false, false ) ),
			'user manager with delete_users: nothing' => array( 'usermanager', $all( false, false, false ) ),
			'promoter with promote_users: nothing'    => array( 'promoter', $all( false, false, false ) ),
		);
	}

	/**
	 * WooCommerce lets a shop manager edit only users whose roles are all in
	 * `woocommerce_shop_manager_editable_roles` (customers by default). wp-admin follows it; UM must too.
	 *
	 * Known bug: `can_current_user_edit_user()` returns true as soon as `current_user_can( 'edit_users' )`
	 * passes (WooCommerce grants it to shop managers), before the per-user `edit_user` check where WooCommerce
	 * applies its restriction. So through UM a shop manager edits and moderates subscribers, editors and other
	 * shop managers (e.g. changes their email or password in the Profile form). In 2.14.3 UM used the UM role
	 * settings of the shop manager here, so without them it couldn't edit anyone.
	 *
	 * @dataProvider data_woocommerce_restriction
	 * @group ms-excluded
	 * @group known-bug
	 *
	 * @param string $target Target user that WooCommerce doesn't let the shop manager edit.
	 */
	public function test_woocommerce_restriction_is_respected( $target ) {
		$this->create_shop_fixture();
		$this->act_as_user( 'shop_manager' );

		$this->assert_permissions(
			$target,
			array(
				'edit'     => false,
				'wp_edit'  => false,
				'moderate' => false,
			)
		);
	}

	/**
	 * @return array[]
	 */
	public static function data_woocommerce_restriction() {
		return array(
			'subscriber'                  => array( 'subscriber' ),
			'customer with a second role' => array( 'customer_subscriber' ),
			'editor'                      => array( 'editor' ),
			'another shop manager'        => array( 'shop_manager2' ),
			'UM member'                   => array( 'member' ),
		);
	}

	/**
	 * `woocommerce_shop_manager_editable_roles` extends what a shop manager may edit and moderate.
	 *
	 * @group ms-excluded
	 */
	public function test_editable_roles_filter() {
		$this->create_shop_fixture();

		$filter = static function ( $roles ) {
			$roles[] = 'subscriber';
			return $roles;
		};
		add_filter( 'woocommerce_shop_manager_editable_roles', $filter );

		$this->act_as_user( 'shop_manager' );
		$this->assert_permissions(
			'customer_subscriber',
			array(
				'edit'     => true,
				'wp_edit'  => true,
				'delete'   => false,
				'moderate' => true,
			)
		);

		remove_filter( 'woocommerce_shop_manager_editable_roles', $filter );
	}

	/**
	 * Deleting needs `delete_users`, which shop managers don't have. UM role settings ("Can delete other
	 * members?") grant it, and WooCommerce still limits it to customers.
	 *
	 * @dataProvider data_delete_by_um_settings
	 * @group ms-excluded
	 *
	 * @param string $target   Target user.
	 * @param bool   $expected Expected `can_current_user_delete_user()` and `current_user_can( 'delete_user' )`.
	 */
	public function test_delete_by_um_role_settings( $target, $expected ) {
		$this->create_shop_fixture();
		$this->update_role_meta( 'shop_manager', self::manage_users_settings() );
		$this->act_as_user( 'shop_manager' );

		$this->assert_permissions(
			$target,
			array(
				'delete'    => $expected,
				'wp_delete' => $expected,
			)
		);
	}

	/**
	 * @return array[]
	 */
	public static function data_delete_by_um_settings() {
		return array(
			'customer'      => array( 'customer', true ),
			'subscriber'    => array( 'subscriber', false ),
			'administrator' => array( 'admin', false ),
		);
	}

	/**
	 * The own profile: decided by the UM setting "Can edit their profile?" of the role. Roles added by other
	 * plugins have no UM settings until they are saved in Ultimate Member > User Roles, as in 2.14.3.
	 *
	 * @dataProvider data_own_profile
	 * @group ms-excluded
	 *
	 * @param string     $actor    Shop manager or customer.
	 * @param array|null $settings UM settings of the role, null = not saved.
	 * @param bool       $expected Expected `can_current_user_edit_user()` for the own profile.
	 */
	public function test_own_profile( $actor, $settings, $expected ) {
		$this->create_shop_fixture();
		if ( null !== $settings ) {
			$this->update_role_meta( $actor, $settings );
		}
		$this->act_as_user( $actor );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_edit_user( $this->user( $actor ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_own_profile() {
		$saved = array( '_um_can_edit_profile' => 1 );
		return array(
			'shop manager, UM role settings not saved' => array( 'shop_manager', null, false ),
			'shop manager, UM role settings saved'     => array( 'shop_manager', $saved, true ),
			'customer, UM role settings not saved'     => array( 'customer', null, false ),
			'customer, UM role settings saved'         => array( 'customer', $saved, true ),
		);
	}

	/**
	 * The shop manager passes the general gate of the wp-admin status actions and approves a customer on the
	 * front end; an administrator stays untouched.
	 *
	 * @group ms-excluded
	 */
	public function test_moderation_handlers() {
		$this->create_shop_fixture();
		add_filter( 'um_disable_email_notification_sending', '__return_true' );
		$this->act_as_user( 'shop_manager' );

		$this->assertTrue( UM()->common()->users()->can_current_user_moderate_users(), 'wp-admin gate' );

		foreach ( array(
			'customer' => 'approved',
			'admin2'   => 'awaiting_admin_review',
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

			UM()->user()->remove_cache( $target_id );
			$this->assertSame( $expected, UM()->common()->users()->get_status( $target_id ), $target );
		}
	}

	/**
	 * Multisite: WordPress maps `edit_user` / `delete_user` to `manage_network_users`, and the subsite moderation
	 * rule needs `edit_users` in the role itself (WooCommerce only grants it on the fly). So a shop manager of a
	 * subsite manages nobody through UM; Super Admins still manage the shop users.
	 *
	 * @dataProvider data_multisite
	 * @group ms-required
	 *
	 * @param string $actor    Acting user.
	 * @param string $target   Target user.
	 * @param bool   $expected Expected edit, delete and moderate.
	 */
	public function test_multisite( $actor, $target, $expected ) {
		$this->create_shop_network_fixture();
		$this->act_as_user( $actor, 'site2' );

		$this->assert_permissions(
			$target,
			array(
				'edit'      => $expected,
				'wp_edit'   => $expected,
				'delete'    => $expected,
				'wp_delete' => $expected,
				'moderate'  => $expected,
			)
		);
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite() {
		return array(
			'site2 shop manager: site2 customer'        => array( 'site2_shop_manager', 'site2_customer', false ),
			'site2 shop manager: customer of two sites' => array( 'site2_shop_manager', 'shared_customer', false ),
			'site2 shop manager: site2 member'          => array( 'site2_shop_manager', 'site2_member', false ),
			'site2 shop manager: site2 admin'           => array( 'site2_shop_manager', 'site2_admin', false ),
			'site2 shop manager: site3 member'          => array( 'site2_shop_manager', 'site3_member', false ),
			'super admin: site2 shop manager'           => array( 'super', 'site2_shop_manager', true ),
			'super admin: customer of two sites'        => array( 'super', 'shared_customer', true ),
		);
	}

	/**
	 * Multisite: a subsite administrator moderates customers and shop managers of the own site only.
	 *
	 * @dataProvider data_multisite_subsite_admin
	 * @group ms-required
	 *
	 * @param string $target   Target user.
	 * @param bool   $expected Expected `can_current_user_moderate_user()`.
	 */
	public function test_multisite_subsite_admin_moderates_shop_users( $target, $expected ) {
		$this->create_shop_network_fixture();
		$this->act_as_user( 'site2_admin', 'site2' );

		$this->assertSame( $expected, UM()->common()->users()->can_current_user_moderate_user( $this->user( $target ) ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_multisite_subsite_admin() {
		return array(
			'site2 customer'        => array( 'site2_customer', true ),
			'site2 shop manager'    => array( 'site2_shop_manager', true ),
			'customer of two sites' => array( 'shared_customer', false ),
		);
	}

	/**
	 * Multisite: the shop manager doesn't pass the general gate of the wp-admin status actions.
	 *
	 * @group ms-required
	 */
	public function test_multisite_gate() {
		$this->create_shop_network_fixture();
		$this->act_as_user( 'site2_shop_manager', 'site2' );

		$this->assertFalse( UM()->common()->users()->can_current_user_moderate_users() );
	}
}
