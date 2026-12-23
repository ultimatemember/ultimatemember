<?php
/**
 * UM block restriction attributes on blocks of other plugins (GitHub issue #1935, #1758).
 *
 * The editor adds `um_is_restrict` and the other UM attributes to every block (JS `blocks.registerBlockType`).
 * The REST block-renderer endpoint validates the attributes against the server-side schema with
 * `additionalProperties: false`, so the server-side block type must know the UM attributes too, also when the
 * block is registered without block.json (e.g. Simply Schedule Appointments, Gravity Forms).
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_BlocksTest
 *
 * @group blocks
 * @group restapi
 * @covers \um\core\Blocks::add_restriction_attributes
 */
class UM_Core_BlocksTest extends UM_UnitTestCase {

	const BLOCK = 'um-test/server-rendered';

	const UM_ATTRIBUTES = array( 'um_is_restrict', 'um_who_access', 'um_roles_access', 'um_message_type', 'um_message_content' );

	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- fresh REST server of the test.
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down() {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			unregister_block_type( self::BLOCK );
		}

		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reset the REST server of the test.

		parent::tear_down();
	}

	/**
	 * Registers a dynamic block the way plugins without block.json do it.
	 *
	 * @param string $how 'args' or 'instance'.
	 */
	private function register_test_block( $how ) {
		$args = array(
			'attributes'      => array(
				'title' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => static function ( $attributes ) {
				return 'RENDERED:' . $attributes['title'];
			},
		);

		if ( 'instance' === $how ) {
			register_block_type( new WP_Block_Type( self::BLOCK, $args ) );
		} else {
			register_block_type( self::BLOCK, $args );
		}
	}

	/**
	 * Attributes the editor sends for a block with the UM restriction panel left untouched.
	 *
	 * @return array
	 */
	private function editor_attributes() {
		return array(
			'title'              => 'Booking',
			'um_is_restrict'     => false,
			'um_who_access'      => '0',
			'um_roles_access'    => array(),
			'um_message_type'    => '0',
			'um_message_content' => '',
		);
	}

	/**
	 * @param array $attributes Block attributes.
	 *
	 * @return WP_REST_Response
	 */
	private function render_in_editor( array $attributes ) {
		$this->act_as( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/' . self::BLOCK );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', $attributes );

		return rest_do_request( $request );
	}

	/**
	 * @return array[]
	 */
	public function data_registration() {
		return array(
			'register_block_type() with args' => array( 'args' ),
			'WP_Block_Type instance'          => array( 'instance' ),
		);
	}

	/**
	 * @dataProvider data_registration
	 *
	 * @param string $how Registration way.
	 */
	public function test_block_without_metadata_gets_um_attributes( $how ) {
		UM()->options()->update( 'restricted_blocks', true );
		$this->register_test_block( $how );

		$attributes = WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK )->get_attributes();

		foreach ( self::UM_ATTRIBUTES as $attribute ) {
			$this->assertArrayHasKey( $attribute, $attributes );
		}
		$this->assertArrayHasKey( 'title', $attributes, 'Own block attributes are kept.' );
	}

	/**
	 * @dataProvider data_registration
	 *
	 * @param string $how Registration way.
	 */
	public function test_block_renderer_accepts_um_attributes( $how ) {
		UM()->options()->update( 'restricted_blocks', true );
		$this->register_test_block( $how );

		$response = $this->render_in_editor( $this->editor_attributes() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'RENDERED:Booking', $response->get_data()['rendered'] );
	}

	public function test_block_type_keeps_own_um_attribute_definition() {
		UM()->options()->update( 'restricted_blocks', true );
		register_block_type(
			self::BLOCK,
			array(
				'attributes' => array(
					'um_message_content' => array(
						'type'    => 'string',
						'default' => 'Own default',
					),
				),
			)
		);

		$attributes = WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK )->get_attributes();

		$this->assertSame( 'Own default', $attributes['um_message_content']['default'] );
	}

	public function test_no_um_attributes_unless_restricted_blocks_enabled() {
		UM()->options()->update( 'restricted_blocks', false );
		$this->register_test_block( 'args' );

		$attributes = WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK )->get_attributes();

		$this->assertArrayNotHasKey( 'um_is_restrict', $attributes );
	}
}
