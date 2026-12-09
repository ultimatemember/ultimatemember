<?php
/**
 * Extension compatibility (2.15.0): extension versions that must not run with this core version are asked
 * to be updated.
 *
 * - Real-time Notifications before 2.4.0 store the profile photo URL from `get_avatar()`, which is a secure
 *   download link with a nonce since 2.15.0.
 * - bbPress before 2.2.0 use the legacy structure (`UM()->bbPress_API()`), while the bbPress integrations
 *   of Real-time Notifications, Social Activity, myCRED and Profile Completeness require the `UM_bbPress`
 *   class introduced in 2.2.0.
 * - Online before 2.3.0 use the legacy structure (`UM()->Online()->is_online()`, `UM()->Online()->common()`
 *   without `user()`), while the Online integrations of Messaging and Friends call
 *   `UM()->Online()->common()->user()` introduced in 2.3.0 when the `UM_Online` class exists.
 * - Private Messages before 2.5.0 and Friends before 2.4.0 rely on Online before 2.3.0 for the online
 *   status in conversations and the `[ultimatemember_friends_online]` shortcode (the hooks were removed
 *   from Online 2.3.0, the integrations were moved to these extensions).
 * - Terms & Conditions before 2.3.0 save the registration form settings without sanitizing (bypassing the
 *   `um_form_meta_map` filter) and output them unescaped; 2.3.0 is the version aligned with this core.
 * - reCAPTCHA before 2.4.0 use the legacy structure (`UM()->ReCAPTCHA()` without `common()`), while the
 *   reCAPTCHA integration of Private Messages 2.5.0 calls `UM()->ReCAPTCHA()->common()->um_forms()`
 *   introduced in 2.4.0 when the `UM_ReCAPTCHA` class exists.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_ExtensionDependenciesTest
 *
 * @group core
 * @covers \um\Dependencies::compare_versions
 */
class UM_Core_ExtensionDependenciesTest extends UM_UnitTestCase {

	/**
	 * @dataProvider data_extension_versions
	 *
	 * @param string $ext_key     Extension key in `UM()->dependencies()->ext_required_version`.
	 * @param string $ext_title   Extension title.
	 * @param string $ext_version Extension version.
	 * @param bool   $is_outdated Whether the core asks to update the extension.
	 */
	public function test_extension_required_version( $ext_key, $ext_title, $ext_version, $is_outdated ) {
		$message = UM()->dependencies()->compare_versions( '2.15.0', $ext_version, $ext_key, $ext_title );

		if ( $is_outdated ) {
			$this->assertIsString( $message );
			$this->assertStringContainsString( 'does not work with extension', $message );
		} else {
			// The extension isn't installed in the tests environment, so only the "outdated" message is checked.
			$this->assertFalse( is_string( $message ) && false !== strpos( $message, 'does not work with extension' ) );
		}
	}

	/**
	 * @return array
	 */
	public function data_extension_versions() {
		$notifications = 'Ultimate Member - Real-time Notifications';
		$bbpress       = 'Ultimate Member - bbPress';
		$online        = 'Ultimate Member - Online';
		$messaging     = 'Ultimate Member - Private Messages';
		$friends       = 'Ultimate Member - Friends';
		$terms         = 'Ultimate Member - Terms & Conditions';
		$recaptcha     = 'Ultimate Member - reCAPTCHA';

		return array(
			'notifications 2.3.8 is outdated'   => array( 'notifications', $notifications, '2.3.8', true ),
			'notifications 2.3.9 is outdated'   => array( 'notifications', $notifications, '2.3.9', true ),
			'notifications 2.4.0 is compatible' => array( 'notifications', $notifications, '2.4.0', false ),
			'notifications 2.4.1 is compatible' => array( 'notifications', $notifications, '2.4.1', false ),
			'bbpress 2.1.9 is outdated'         => array( 'bbpress', $bbpress, '2.1.9', true ),
			'bbpress 2.2.0 is compatible'       => array( 'bbpress', $bbpress, '2.2.0', false ),
			'bbpress 2.2.1 is compatible'       => array( 'bbpress', $bbpress, '2.2.1', false ),
			'online 2.2.2 is outdated'          => array( 'online', $online, '2.2.2', true ),
			'online 2.3.0 is compatible'        => array( 'online', $online, '2.3.0', false ),
			'online 2.3.1 is compatible'        => array( 'online', $online, '2.3.1', false ),
			'messaging 2.4.2 is outdated'       => array( 'messaging', $messaging, '2.4.2', true ),
			'messaging 2.5.0 is compatible'     => array( 'messaging', $messaging, '2.5.0', false ),
			'friends 2.3.4 is outdated'         => array( 'friends', $friends, '2.3.4', true ),
			'friends 2.4.0 is compatible'       => array( 'friends', $friends, '2.4.0', false ),
			'terms 2.2.0 is outdated'           => array( 'terms-conditions', $terms, '2.2.0', true ),
			'terms 2.3.0 is compatible'         => array( 'terms-conditions', $terms, '2.3.0', false ),
			'terms 2.3.1 is compatible'         => array( 'terms-conditions', $terms, '2.3.1', false ),
			'recaptcha 2.3.8 is outdated'       => array( 'recaptcha', $recaptcha, '2.3.8', true ),
			'recaptcha 2.4.0 is compatible'     => array( 'recaptcha', $recaptcha, '2.4.0', false ),
			'recaptcha 2.4.1 is compatible'     => array( 'recaptcha', $recaptcha, '2.4.1', false ),
		);
	}
}
