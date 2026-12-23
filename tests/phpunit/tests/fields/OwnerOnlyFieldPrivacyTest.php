<?php
/**
 * Privacy of the owner-only profile fields outside of the profile page (CVE-2026-157106, 2.14.4).
 *
 * The file download route and the member directory cards don't set the requested user. There the viewer was
 * treated as the profile owner, so the owner-only privacy options didn't work for logged-in users.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Fields_OwnerOnlyFieldPrivacyTest
 *
 * @group fields
 * @group security
 * @covers ::um_can_view_field
 * @covers \um\core\Files::download_routing
 */
class UM_Fields_OwnerOnlyFieldPrivacyTest extends UM_UnitTestCase {

	/**
	 * @var int
	 */
	private $owner_id;

	public function set_up() {
		parent::set_up();

		$this->create_um_role( 'reviewer' );
		$this->owner_id = $this->create_user_with_roles( 'subscriber' );
		// Files and card fields of the profiles that the viewer can't view are hidden regardless of the field privacy.
		UM()->common()->users()->set_status( $this->owner_id, 'approved' );
		update_user_meta( $this->owner_id, 'passport', 'file_passport.pdf' );
	}

	public function tear_down() {
		um_set_requested_user( null );

		parent::tear_down();
	}

	/**
	 * @param string $viewer `guest`, `owner` or a role ID.
	 */
	private function view_as( $viewer ) {
		if ( 'guest' === $viewer ) {
			$this->act_as( 0 );
		} elseif ( 'owner' === $viewer ) {
			$this->act_as( $this->owner_id );
		} else {
			$viewer_id = $this->create_user_with_roles( $viewer );
			UM()->common()->users()->set_status( $viewer_id, 'approved' );
			$this->act_as( $viewer_id );
		}
	}

	/**
	 * Field settings as saved by the form builder.
	 *
	 * @param string $privacy Value of the "Privacy" field setting.
	 * @param array  $roles   Roles of the "Select member roles" field setting.
	 *
	 * @return array
	 */
	private function field( $privacy, array $roles = array() ) {
		return array(
			'type'    => 'file',
			'metakey' => 'passport',
			'title'   => 'Passport',
			'public'  => $privacy,
			'roles'   => $roles,
		);
	}

	/**
	 * @return array[]
	 */
	public static function data_privacy_matrix() {
		$roles = array( 'um_reviewer' );

		return array(
			'everyone, guest'               => array( '1', array(), 'guest', true ),
			'everyone, member'              => array( '1', array(), 'subscriber', true ),
			'members, guest'                => array( '2', array(), 'guest', false ),
			'members, member'               => array( '2', array(), 'subscriber', true ),
			'owner and editors, guest'      => array( '-1', array(), 'guest', false ),
			'owner and editors, owner'      => array( '-1', array(), 'owner', true ),
			'owner and editors, member'     => array( '-1', array(), 'subscriber', false ),
			'owner and editors, admin'      => array( '-1', array(), 'administrator', true ),
			'specific roles, other role'    => array( '-2', $roles, 'subscriber', false ),
			'specific roles, selected role' => array( '-2', $roles, 'um_reviewer', true ),
			'owner and roles, guest'        => array( '-3', $roles, 'guest', false ),
			'owner and roles, owner'        => array( '-3', $roles, 'owner', true ),
			'owner and roles, other role'   => array( '-3', $roles, 'subscriber', false ),
			'owner and roles, selected'     => array( '-3', $roles, 'um_reviewer', true ),
		);
	}

	/**
	 * Without the requested user, e.g. in the member directory cards.
	 *
	 * @dataProvider data_privacy_matrix
	 *
	 * @param string $privacy  Privacy setting.
	 * @param array  $roles    Roles setting.
	 * @param string $viewer   Viewer.
	 * @param bool   $expected Expected result.
	 */
	public function test_field_visibility_without_requested_user( $privacy, array $roles, $viewer, $expected ) {
		$this->view_as( $viewer );
		um_fetch_user( $this->owner_id );

		$this->assertSame( $expected, um_can_view_field( $this->field( $privacy, $roles ) ) );
	}

	/**
	 * On the profile page.
	 *
	 * @dataProvider data_privacy_matrix
	 *
	 * @param string $privacy  Privacy setting.
	 * @param array  $roles    Roles setting.
	 * @param string $viewer   Viewer.
	 * @param bool   $expected Expected result.
	 */
	public function test_field_visibility_on_the_profile_page( $privacy, array $roles, $viewer, $expected ) {
		$this->view_as( $viewer );
		um_set_requested_user( $this->owner_id );
		um_fetch_user( $this->owner_id );

		$this->assertSame( $expected, um_can_view_field( $this->field( $privacy, $roles ) ) );
	}

	/**
	 * The viewer's own data with no other user fetched, e.g. the member directory filters.
	 */
	public function test_field_visibility_in_the_viewer_context() {
		$this->view_as( 'subscriber' );

		$this->assertTrue( um_can_view_field( $this->field( '-1' ) ) );
	}

	/**
	 * @dataProvider data_directory_viewers
	 *
	 * @param string $viewer   Viewer.
	 * @param bool   $expected Whether the owner-only field is displayed in the owner's card.
	 */
	public function test_owner_only_field_in_the_member_directory_card( $viewer, $expected ) {
		$field = array(
			'type'    => 'text',
			'metakey' => 'phone_number',
			'title'   => 'Phone Number',
			'public'  => '-1',
		);
		$this->create_um_form( 'profile', array(), array( 'phone_number' => $field ) );
		update_user_meta( $this->owner_id, 'phone_number', '555-0100' );
		UM()->fields()->set_id = null;

		$this->view_as( $viewer );
		$card = UM()->member_directory()->build_user_card_data(
			$this->owner_id,
			array(
				'show_tagline'   => 1,
				'tagline_fields' => array( 'phone_number' ),
			)
		);

		$this->assertSame( $expected, false !== strpos( wp_json_encode( $card ), '555-0100' ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_directory_viewers() {
		return array(
			'guest'  => array( 'guest', false ),
			'member' => array( 'subscriber', false ),
			'owner'  => array( 'owner', true ),
			'admin'  => array( 'administrator', true ),
		);
	}

	/**
	 * The download route with a valid nonce of the viewer.
	 *
	 * @dataProvider data_privacy_matrix
	 *
	 * @param string $privacy  Privacy setting.
	 * @param array  $roles    Roles setting.
	 * @param string $viewer   Viewer.
	 * @param bool   $expected Whether the file is served.
	 */
	public function test_file_download( $privacy, array $roles, $viewer, $expected ) {
		$form_id = $this->create_um_form( 'profile', array(), array( 'passport' => $this->field( $privacy, $roles ) ) );
		$this->view_as( $viewer );

		$this->assertSame( $expected, $this->is_file_served( $form_id ) );
	}

	/**
	 * Requests the file and stops the handler when it reads the file info, right before the output and `exit`.
	 *
	 * @param int $form_id Profile form ID.
	 *
	 * @return bool
	 */
	private function is_file_served( $form_id ) {
		$query_vars = array(
			'um_action' => 'download',
			'um_form'   => $form_id,
			'um_field'  => 'passport',
			'um_user'   => $this->owner_id,
			'um_verify' => wp_create_nonce( "um-download-nonce-{$this->owner_id}-{$form_id}-passport" ),
		);
		foreach ( $query_vars as $query_var => $value ) {
			set_query_var( $query_var, $value );
		}

		$stop = static function ( $value, $object_id, $meta_key ) {
			if ( 'passport_metadata' === $meta_key ) {
				throw new UM_Test_Stop_Exception( 'served' );
			}
			return $value;
		};

		add_filter( 'get_user_metadata', $stop, 10, 3 );
		try {
			UM()->files()->download_routing();
		} catch ( UM_Test_Stop_Exception $e ) {
			return true;
		} finally {
			remove_filter( 'get_user_metadata', $stop, 10 );
		}

		return false;
	}
}
