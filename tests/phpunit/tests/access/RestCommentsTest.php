<?php
/**
 * REST API comments of restricted posts (2.15.0 security fix): `GET /wp/v2/comments` must not disclose the
 * comments of posts that UM restricts for the visitor.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Access_RestCommentsTest
 *
 * @group access
 * @group security
 * @group restapi
 * @covers \um\core\Access::filter_rest_prepare_comment
 */
class UM_Access_RestCommentsTest extends UM_UnitTestCase {

	const SECRET = 'Secret comment text';

	/**
	 * @var int
	 */
	private $comment_id;

	/**
	 * @var int
	 */
	private $open_comment_id;

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'login' );
		UM()->options()->update( 'restricted_access_post_metabox', array( 'post' => 1 ) );

		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- fresh REST server of the test.
		do_action( 'rest_api_init', $wp_rest_server );

		$restricted = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta(
			$restricted,
			'um_content_restriction',
			array(
				'_um_custom_access_settings' => '1',
				'_um_accessible'             => '2', // Logged-in users only.
			)
		);
		$this->comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $restricted,
				'comment_content'  => self::SECRET,
				'comment_approved' => 1,
			)
		);

		$open                  = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->open_comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $open,
				'comment_content'  => 'Open comment text',
				'comment_approved' => 1,
			)
		);
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		parent::tear_down();
	}

	/**
	 * @param string $route Route.
	 *
	 * @return WP_REST_Response
	 */
	private function get( $route ) {
		return rest_do_request( new WP_REST_Request( 'GET', $route ) );
	}

	public function test_guest_cannot_read_a_comment_of_a_restricted_post() {
		$this->act_as( 0 );

		$response = $this->get( '/wp/v2/comments/' . $this->comment_id );

		$this->assertSame( 404, $response->get_status() );
		$this->assertStringNotContainsString( self::SECRET, wp_json_encode( $response->get_data() ) );
	}

	public function test_guest_cannot_find_the_comment_in_the_collection() {
		$this->act_as( 0 );

		$response = $this->get( '/wp/v2/comments' );

		$this->assertStringNotContainsString( self::SECRET, wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( 'Open comment text', wp_json_encode( $response->get_data() ), 'Other comments are listed.' );
	}

	public function test_guest_reads_a_comment_of_an_open_post() {
		$this->act_as( 0 );

		$response = $this->get( '/wp/v2/comments/' . $this->open_comment_id );

		$this->assertSame( 200, $response->get_status() );
	}

	public function test_member_reads_a_comment_of_a_post_for_logged_in_users() {
		$this->act_as( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$response = $this->get( '/wp/v2/comments/' . $this->comment_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( self::SECRET, wp_json_encode( $response->get_data() ) );
	}
}
