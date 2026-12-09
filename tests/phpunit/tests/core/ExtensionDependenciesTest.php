<?php
/**
 * Extension compatibility (2.15.0): Real-time Notifications before 2.4.0 store the profile photo URL from
 * `get_avatar()`, which is a secure download link with a nonce since 2.15.0, so they must not run with this
 * core version and are asked to be updated.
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
	 * @dataProvider data_notifications_versions
	 *
	 * @param string $ext_version Notifications extension version.
	 * @param bool   $is_outdated Whether the core asks to update the extension.
	 */
	public function test_notifications_required_version( $ext_version, $is_outdated ) {
		$message = UM()->dependencies()->compare_versions( '2.15.0', $ext_version, 'notifications', 'Ultimate Member - Real-time Notifications' );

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
	public function data_notifications_versions() {
		return array(
			'2.3.8 is outdated'   => array( '2.3.8', true ),
			'2.3.9 is outdated'   => array( '2.3.9', true ),
			'2.4.0 is compatible' => array( '2.4.0', false ),
			'2.4.1 is compatible' => array( '2.4.1', false ),
		);
	}
}
