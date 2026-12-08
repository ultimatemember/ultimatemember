<?php
/**
 * Predefined page helpers (2.15.0): `um_get_predefined_page_id()` returns an integer page ID or false, also
 * for page IDs stored as strings, so strict comparisons in `um_is_predefined_page()` work.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_PredefinedPagesTest
 *
 * @group core
 * @covers ::um_get_predefined_page_id
 * @covers ::um_is_predefined_page
 */
class UM_Core_PredefinedPagesTest extends UM_UnitTestCase {

	public function test_page_id_stored_as_string_is_returned_as_integer() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		UM()->options()->update( UM()->options()->get_predefined_page_option_key( 'account' ), (string) $page_id );

		$this->assertSame( $page_id, um_get_predefined_page_id( 'account' ) );
		$this->assertTrue( um_is_predefined_page( 'account', $page_id ) );
		$this->assertFalse( um_is_predefined_page( 'account', self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );
	}

	/**
	 * @dataProvider data_not_set
	 *
	 * @param string     $slug  Page slug.
	 * @param string|int $value Stored option value.
	 */
	public function test_not_set_or_unknown_page_is_false( $slug, $value ) {
		if ( 'unknown_page' !== $slug ) {
			UM()->options()->update( UM()->options()->get_predefined_page_option_key( $slug ), $value );
		}

		$this->assertFalse( um_get_predefined_page_id( $slug ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_not_set() {
		return array(
			'empty option' => array( 'account', '' ),
			'zero'         => array( 'account', 0 ),
			'unknown slug' => array( 'unknown_page', '' ),
		);
	}
}
