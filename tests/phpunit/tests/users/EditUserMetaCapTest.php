<?php
/**
 * `can_current_user_edit_user()` / `can_current_user_delete_user()` decide by the per-user meta capability
 * (`edit_user` / `delete_user`) only, the same check as wp-admin. The plural `edit_users` / `delete_users` alone
 * isn't enough, because plugins grant it on the fly and restrict per user (WooCommerce shop managers may manage
 * customers only).
 *
 * Also covers `UM()->roles()->get_default_role_meta_from_caps()`, which prefills the role screen for roles
 * without UM settings.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Users_EditUserMetaCapTest
 *
 * @group users
 * @group roles
 * @group security
 * @group ms-excluded
 * @covers \um\common\Users::can_current_user_edit_user
 * @covers \um\common\Users::can_current_user_delete_user
 * @covers \um\core\Roles_Capabilities::get_default_role_meta_from_caps
 */
class UM_Users_EditUserMetaCapTest extends UM_UnitTestCase {

	/**
	 * @var int[]
	 */
	private $users = array();

	public function set_up() {
		parent::set_up();

		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site: on multisite WordPress maps edit_user to manage_network_users.' );
		}

		// WooCommerce: the role doesn't have edit_users; it's granted on the fly and limited to customers.
		add_filter( 'user_has_cap', array( __CLASS__, 'wc_shop_manager_has_capability' ), 10, 4 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'wc_modify_map_meta_cap' ), 10, 4 );
		add_role( 'customer', 'Customer', array( 'read' => true ) );
		add_role(
			'shop_manager',
			'Shop manager',
			array(
				'read'               => true,
				'list_users'         => true,
				'edit_others_posts'  => true,
				'manage_woocommerce' => true,
			)
		);

		// A role created by a role editor plugin, without UM settings.
		add_role(
			'ure_manager',
			'URE manager',
			array(
				'read'         => true,
				'list_users'   => true,
				'edit_users'   => true,
				'delete_users' => true,
			)
		);
		$this->reload_roles();

		foreach ( array( 'administrator', 'subscriber', 'editor', 'customer', 'shop_manager', 'ure_manager' ) as $role ) {
			$this->users[ $role ]      = $this->create_user_with_roles( $role );
			$this->users[ "{$role}2" ] = $this->create_user_with_roles( $role );
		}
	}

	public function tear_down() {
		remove_filter( 'user_has_cap', array( __CLASS__, 'wc_shop_manager_has_capability' ), 10 );
		remove_filter( 'map_meta_cap', array( __CLASS__, 'wc_modify_map_meta_cap' ), 10 );

		parent::tear_down();
	}

	/**
	 * Copy of WooCommerce `wc_shop_manager_has_capability()`.
	 *
	 * @param bool[]  $allcaps All capabilities.
	 * @param array   $caps    Required capabilities.
	 * @param array   $args    Arguments.
	 * @param WP_User $user    User.
	 *
	 * @return bool[]
	 */
	public static function wc_shop_manager_has_capability( $allcaps, $caps, $args, $user ) {
		if ( in_array( 'shop_manager', (array) $user->roles, true ) ) {
			$allcaps['edit_users'] = true;
		}
		return $allcaps;
	}

	/**
	 * Copy of WooCommerce `wc_modify_map_meta_cap()` with the default editable roles (customer).
	 *
	 * @param array  $caps    Capabilities.
	 * @param string $cap     Capability.
	 * @param int    $user_id User ID.
	 * @param array  $args    Arguments.
	 *
	 * @return array
	 */
	public static function wc_modify_map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_user', 'remove_user', 'promote_user', 'delete_user' ), true ) || ! isset( $args[0] ) || (int) $args[0] === (int) $user_id ) {
			return $caps;
		}

		$current = wp_get_current_user();
		if ( in_array( 'administrator', (array) $current->roles, true ) ) {
			return $caps;
		}

		$target = get_userdata( $args[0] );
		if ( ! $target ) {
			return $caps;
		}

		if ( in_array( 'administrator', (array) $target->roles, true ) ) {
			$caps[] = 'do_not_allow';
		} elseif ( in_array( 'shop_manager', (array) $current->roles, true ) && ( empty( $target->roles ) || array_diff( $target->roles, array( 'customer' ) ) ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * The UM checks and the wp-admin meta capabilities agree.
	 *
	 * @dataProvider data_matrix
	 *
	 * @param string     $actor    Acting user key.
	 * @param array|null $settings UM settings saved for the actor's role, null = none.
	 * @param string     $target   Target user key.
	 * @param bool       $edit     Expected edit.
	 * @param bool       $delete   Expected delete.
	 */
	public function test_um_checks_follow_meta_capabilities( $actor, $settings, $target, $edit, $delete ) {
		if ( null !== $settings ) {
			$this->update_role_meta( $actor, $settings );
		}
		$this->act_as( $this->users[ $actor ] );

		$target_id = $this->users[ $target ];
		$users     = UM()->common()->users();

		$this->assertSame( $edit, $users->can_current_user_edit_user( $target_id ), 'can_current_user_edit_user()' );
		$this->assertSame( $edit, current_user_can( 'edit_user', $target_id ), 'current_user_can( edit_user )' );
		$this->assertSame( $delete, $users->can_current_user_delete_user( $target_id ), 'can_current_user_delete_user()' );
		$this->assertSame( $delete, current_user_can( 'delete_user', $target_id ), 'current_user_can( delete_user )' );
	}

	/**
	 * @return array[]
	 */
	public static function data_matrix() {
		$manage = array(
			'_um_can_edit_everyone'   => 1,
			'_um_can_delete_everyone' => 1,
		);
		$none   = array(
			'_um_can_edit_everyone'   => 0,
			'_um_can_delete_everyone' => 0,
		);

		return array(
			// WooCommerce restricts shop managers to customers; UM follows it.
			'shop manager: customer'               => array( 'shop_manager', null, 'customer', true, false ),
			'shop manager: subscriber'             => array( 'shop_manager', null, 'subscriber', false, false ),
			'shop manager: editor'                 => array( 'shop_manager', null, 'editor', false, false ),
			'shop manager: another shop manager'   => array( 'shop_manager', null, 'shop_manager2', false, false ),
			'shop manager: administrator'          => array( 'shop_manager', null, 'administrator', false, false ),
			'shop manager with UM delete setting: customer' => array( 'shop_manager', $manage, 'customer', true, true ),
			'shop manager with UM delete setting: subscriber' => array( 'shop_manager', $manage, 'subscriber', false, false ),

			// A role editor role with edit_users / delete_users: UM settings of the role decide.
			'role editor role without UM settings: subscriber' => array( 'ure_manager', null, 'subscriber', false, false ),
			'role editor role with UM settings from its caps: subscriber' => array( 'ure_manager', $manage, 'subscriber', true, true ),
			'role editor role with UM settings from its caps: administrator' => array( 'ure_manager', $manage, 'administrator', false, false ),
			'role editor role with UM settings turned off: subscriber' => array( 'ure_manager', $none, 'subscriber', false, false ),

			// Administrators are not narrowed by UM settings.
			'administrator: subscriber'            => array( 'administrator', null, 'subscriber', true, true ),
			'administrator: another administrator' => array( 'administrator', null, 'administrator2', true, true ),

			// No user management at all.
			'subscriber: customer'                 => array( 'subscriber', null, 'customer', false, false ),
		);
	}

	/**
	 * @dataProvider data_default_role_meta_from_caps
	 *
	 * @param string $role_id Role ID.
	 * @param int    $edit    Expected `_um_can_edit_everyone`.
	 * @param int    $delete  Expected `_um_can_delete_everyone`.
	 */
	public function test_default_role_meta_from_caps( $role_id, $edit, $delete ) {
		$this->assertSame(
			array(
				'_um_can_edit_everyone'   => $edit,
				'_um_can_delete_everyone' => $delete,
			),
			UM()->roles()->get_default_role_meta_from_caps( $role_id )
		);
	}

	/**
	 * @return array[]
	 */
	public static function data_default_role_meta_from_caps() {
		return array(
			'administrator'                                => array( 'administrator', 1, 1 ),
			'editor'                                       => array( 'editor', 0, 0 ),
			'role editor role with edit and delete'        => array( 'ure_manager', 1, 1 ),
			'shop manager (edit_users granted on the fly)' => array( 'shop_manager', 0, 0 ),
			'not existing role'                            => array( 'not_a_role', 0, 0 ),
		);
	}

	public function test_default_role_meta_from_caps_is_filterable() {
		$filter = static function ( $meta, $role_id ) {
			if ( 'shop_manager' === $role_id ) {
				$meta['_um_can_edit_everyone'] = 1;
			}
			return $meta;
		};
		add_filter( 'um_default_role_meta_from_caps', $filter, 10, 2 );

		$meta = UM()->roles()->get_default_role_meta_from_caps( 'shop_manager' );

		remove_filter( 'um_default_role_meta_from_caps', $filter, 10 );

		$this->assertSame( 1, $meta['_um_can_edit_everyone'] );
	}

	/**
	 * Saving a role with the prefilled settings keeps the user management rights it has in WordPress.
	 */
	public function test_saving_prefilled_settings_keeps_wordpress_rights() {
		$this->assertFalse( get_option( 'um_role_ure_manager_meta', false ), 'No UM settings yet.' );

		$this->update_role_meta( 'ure_manager', UM()->roles()->get_default_role_meta_from_caps( 'ure_manager' ) );
		$this->act_as( $this->users['ure_manager'] );

		$this->assertTrue( UM()->common()->users()->can_current_user_edit_user( $this->users['subscriber'] ) );
		$this->assertTrue( current_user_can( 'edit_user', $this->users['subscriber'] ) );
	}
}
