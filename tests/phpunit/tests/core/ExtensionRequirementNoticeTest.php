<?php
/**
 * Extension requirement notices keep a space between sentences (issue #2014).
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_ExtensionRequirementNoticeTest
 */
class UM_Core_ExtensionRequirementNoticeTest extends UM_UnitTestCase {

	/**
	 * @return array Required core version, extension version, expected text.
	 */
	public function notice_provider() {
		return array(
			'core is too old'      => array( '999.0', '999.0', 'or higher. Please update' ),
			'extension is too old' => array( '1.0', '0.1', 'version. Please update' ),
			'wrong folder name'    => array( '1.0', '999.0', 'folder name. Correct folder name' ),
		);
	}

	/**
	 * Some extensions escape the message with an allowlist that has no `br`.
	 *
	 * @dataProvider notice_provider
	 *
	 * @param string $required_version  Core version the extension requires.
	 * @param string $extension_version Extension version.
	 * @param string $expected          Text expected after `br` is stripped.
	 */
	public function test_sentences_stay_separated_without_br( $required_version, $extension_version, $expected ) {
		$message = UM()->dependencies()->compare_versions( $required_version, $extension_version, 'stripe', 'Stripe' );

		$this->assertStringContainsString( $expected, wp_strip_all_tags( $message ) );
	}
}
