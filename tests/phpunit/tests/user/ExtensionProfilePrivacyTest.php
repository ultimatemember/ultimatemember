<?php
/**
 * Profile Privacy values added by extensions (e.g. Followers "follower", Friends "friends") in the old UI checks
 * `UM()->user()->is_private_profile()` and `um_can_view_profile()`: the profile is private unless the visitor can
 * view it through the `um_can_view_private_user_profile` filter, the same as in the 2.13.0+ users API.
 *
 * @package UM\Tests
 */

/**
 * Class UM_User_ExtensionProfilePrivacyTest
 *
 * @group user
 * @group security
 */
class UM_User_ExtensionProfilePrivacyTest extends UM_UnitTestCase {

	/**
	 * Profile owner.
	 *
	 * @var int
	 */
	private $owner_id;

	/**
	 * Visitor allowed by the extension (e.g. a follower).
	 *
	 * @var int
	 */
	private $allowed_id;

	/**
	 * Visitor not allowed by the extension.
	 *
	 * @var int
	 */
	private $other_id;

	public function set_up() {
		parent::set_up();

		// Profile Privacy applies only to roles that can make their profile private.
		$this->update_role_meta( 'subscriber', array( '_um_can_make_private_profile' => 1 ) );

		$this->owner_id   = $this->create_member();
		$this->allowed_id = $this->create_member();
		$this->other_id   = $this->create_member();

		add_filter( 'um_can_view_private_user_profile', array( $this, 'extension_privacy' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'um_can_view_private_user_profile', array( $this, 'extension_privacy' ), 10 );
		parent::tear_down();
	}

	/**
	 * Emulates an extension privacy option: only `$allowed_id` can view a profile with the "follower" privacy.
	 *
	 * @param bool $can_view     Can view.
	 * @param int  $user_id      Profile owner.
	 * @param int  $current_user Visitor.
	 *
	 * @return bool
	 */
	public function extension_privacy( $can_view, $user_id, $current_user ) {
		$privacy = UM()->common()->users()->get_privacy_setting( $user_id );
		if ( 'follower' === $privacy && $this->allowed_id === absint( $current_user ) ) {
			return true;
		}
		return $can_view;
	}

	/**
	 * @return int User ID.
	 */
	private function create_member() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		UM()->common()->users()->set_status( $user_id, 'approved' );
		UM()->user()->remove_cache( $user_id );

		return $user_id;
	}

	/**
	 * @param string $privacy Profile Privacy of the owner.
	 */
	private function set_privacy( $privacy ) {
		if ( '' === $privacy ) {
			delete_user_meta( $this->owner_id, 'profile_privacy' );
		} else {
			update_user_meta( $this->owner_id, 'profile_privacy', $privacy );
		}
		UM()->user()->remove_cache( $this->owner_id );
	}

	/**
	 * @param string $visitor 'guest', 'allowed', 'other' or 'owner'.
	 */
	private function visit_as( $visitor ) {
		$ids = array(
			'guest'   => 0,
			'allowed' => $this->allowed_id,
			'other'   => $this->other_id,
			'owner'   => $this->owner_id,
		);
		wp_set_current_user( $ids[ $visitor ] );
	}

	/**
	 * @return array
	 */
	public function provider_privacy() {
		return array(
			'extension privacy, guest'           => array( 'follower', 'guest', true ),
			'extension privacy, not allowed'     => array( 'follower', 'other', true ),
			'extension privacy, allowed visitor' => array( 'follower', 'allowed', false ),
			'extension privacy, owner'           => array( 'follower', 'owner', false ),
			'Only me, allowed visitor'           => array( 'Only me', 'allowed', true ),
			'Everyone, guest'                    => array( 'Everyone', 'guest', false ),
			'no privacy saved, guest'            => array( '', 'guest', false ),
		);
	}

	/**
	 * @dataProvider provider_privacy
	 *
	 * @param string $privacy    Profile Privacy of the owner.
	 * @param string $visitor    Visitor.
	 * @param bool   $is_private Expected `is_private_profile()`.
	 */
	public function test_is_private_profile( $privacy, $visitor, $is_private ) {
		$this->set_privacy( $privacy );
		$this->visit_as( $visitor );

		$this->assertSame( $is_private, UM()->user()->is_private_profile( $this->owner_id ) );
	}

	/**
	 * @dataProvider provider_privacy
	 *
	 * @param string $privacy    Profile Privacy of the owner.
	 * @param string $visitor    Visitor.
	 * @param bool   $is_private Expected `is_private_profile()`.
	 */
	public function test_um_can_view_profile( $privacy, $visitor, $is_private ) {
		$this->set_privacy( $privacy );
		$this->visit_as( $visitor );

		$this->assertSame( ! $is_private, um_can_view_profile( $this->owner_id ) );
	}

	public function test_extension_privacy_profile_is_noindex_for_guests() {
		update_option( 'blog_public', 1 );
		$this->set_privacy( 'follower' );
		$this->visit_as( 'guest' );

		$this->assertTrue( UM()->user()->is_profile_noindex( $this->owner_id ) );
	}

	public function test_privacy_needs_the_role_setting() {
		$this->update_role_meta( 'subscriber', array( '_um_can_make_private_profile' => 0 ) );
		$this->set_privacy( 'follower' );
		$this->visit_as( 'other' );

		$this->assertFalse( UM()->user()->is_private_profile( $this->owner_id ) );
	}

	public function test_um_is_private_filter_hook_overrides_the_default() {
		$this->set_privacy( 'follower' );
		$this->visit_as( 'other' );

		add_filter( 'um_is_private_filter_hook', '__return_false' );
		$is_private = UM()->user()->is_private_profile( $this->owner_id );
		remove_filter( 'um_is_private_filter_hook', '__return_false' );

		$this->assertFalse( $is_private );
	}
}
