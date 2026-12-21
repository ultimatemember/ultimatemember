<?php
/**
 * Role setting "Can view default homepage?" (`_um_default_homepage`) and "Custom Homepage Redirect"
 * (`_um_redirect_homepage`): a logged-in user opening the site's front page either sees it or is
 * redirected (to the custom URL or to the User page).
 *
 * The check runs in UM()->access()->template_redirect() → um_access_check_global_settings(). The access
 * service keeps its redirect state in properties of the singleton, so set_up() resets them.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Access_HomepageAccessTest
 *
 * @group access
 */
class UM_Access_HomepageAccessTest extends UM_UnitTestCase {

	/**
	 * Role added by another plugin (e.g. User Role Editor), not by Ultimate Member.
	 */
	const THIRD_PARTY_ROLE = 'student';

	/**
	 * Front page ID.
	 *
	 * @var int
	 */
	private $front_page_id;

	public function set_up() {
		parent::set_up();

		$this->reset_access_state();

		$this->create_core_page( 'user' );

		$this->front_page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Home',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $this->front_page_id );

		// The role exists in WordPress only: no `um_role_student_meta` option.
		add_role( self::THIRD_PARTY_ROLE, 'Student', array( 'read' => true ) );
		delete_option( 'um_role_' . self::THIRD_PARTY_ROLE . '_meta' );
		$this->reload_roles();
	}

	public function tear_down() {
		remove_role( self::THIRD_PARTY_ROLE );
		$this->reset_access_state();

		parent::tear_down();
	}

	/**
	 * Reset the per-request state of UM()->access().
	 */
	private function reset_access_state() {
		foreach ( array( 'redirect_handler', 'allow_access', 'singular_page' ) as $name ) {
			$property = new ReflectionProperty( UM()->access(), $name );
			$property->setAccessible( true );
			$property->setValue( UM()->access(), false );
		}
	}

	/**
	 * Open the front page as the given user and return the redirect URL, or null when the page is shown.
	 *
	 * @param int $user_id User ID.
	 *
	 * @return string|null
	 */
	private function open_front_page_as( $user_id ) {
		$this->act_as( $user_id );
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( is_front_page(), 'The request must resolve to the front page.' );

		$location = null;
		$catcher  = static function ( $url ) use ( &$location ) {
			$location = $url;
			throw new UM_Test_Stop_Exception();
		};

		add_filter( 'wp_redirect', $catcher, PHP_INT_MAX );
		set_error_handler(
			static function ( $errno, $errstr ) {
				return E_WARNING === $errno && 0 === strpos( $errstr, 'Cannot modify header information' );
			}
		);
		try {
			UM()->access()->template_redirect();
		} catch ( UM_Test_Stop_Exception $e ) {
			unset( $e ); // Redirected: $location is set.
		} finally {
			remove_filter( 'wp_redirect', $catcher, PHP_INT_MAX );
			restore_error_handler();
		}

		return $location;
	}

	/**
	 * Role settings × expected result.
	 *
	 * Role meta `null` means that the role has no UM settings saved: the role settings screen shows
	 * "Can view default homepage?" checked for it, so the homepage must be accessible.
	 *
	 * @return array
	 */
	public function data_homepage_access() {
		return array(
			'third-party role without UM settings (#1757)' => array( self::THIRD_PARTY_ROLE, null, null ),
			'third-party role, homepage allowed'           => array( self::THIRD_PARTY_ROLE, array( '_um_default_homepage' => 1 ), null ),
			'third-party role, homepage denied'            => array( self::THIRD_PARTY_ROLE, array( '_um_default_homepage' => 0 ), 'user' ),
			'built-in role, homepage allowed'              => array( 'subscriber', array( '_um_default_homepage' => 1 ), null ),
			'built-in role, homepage denied'               => array( 'subscriber', array( '_um_default_homepage' => 0 ), 'user' ),
			'built-in role, denied with custom redirect'   => array(
				'subscriber',
				array(
					'_um_default_homepage'  => 0,
					'_um_redirect_homepage' => home_url( '/members-home/' ), // Same host: wp_safe_redirect() refuses others.
				),
				home_url( '/members-home/' ),
			),
		);
	}

	/**
	 * @dataProvider data_homepage_access
	 *
	 * @param string      $role     Role ID.
	 * @param array|null  $meta     UM role settings to save, null for none.
	 * @param string|null $expected Null when the homepage is shown, 'user' for the User page, or a URL.
	 */
	public function test_homepage_access_by_role_settings( $role, $meta, $expected ) {
		if ( null !== $meta ) {
			$this->update_role_meta( $role, $meta );
		}

		$location = $this->open_front_page_as( $this->create_user_with_roles( $role ) );

		if ( null === $expected ) {
			$this->assertNull( $location, 'The homepage must be shown, not redirected.' );
			return;
		}

		$this->assertNotNull( $location, 'A redirect was expected.' );
		$expected_url = 'user' === $expected ? um_get_core_page( 'user' ) : $expected;
		$this->assertStringStartsWith( $expected_url, $location );
		$this->assertStringContainsString( 'redirect_to=', $location );
	}
}
