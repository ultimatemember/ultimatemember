<?php
/**
 * "Global Site Access > Site accessible to Logged In Users" for the REST API requests (CVE-2026-157105, 2.14.4).
 *
 * @package UM\Tests
 */

/**
 * Class UM_Access_RestGlobalAccessTest
 *
 * @group access
 * @group security
 * @group restapi
 * @covers \um\core\Access::init_rest_global_access
 * @covers \um\core\Access::restrict_rest_global_access
 */
class UM_Access_RestGlobalAccessTest extends UM_UnitTestCase {

	const SECRET = 'Members only content';

	/**
	 * @var int
	 */
	private $post_id;

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'login' );
		UM()->options()->update( 'accessible', 2 );

		register_post_type(
			'umt_book',
			array(
				'public'         => true,
				'show_in_rest'   => true,
				'rest_base'      => 'books',
				'rest_namespace' => 'umt/v1',
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- fresh REST server of the test.
		do_action( 'rest_api_init', $wp_rest_server );

		register_rest_route(
			'umt/v1',
			'/webhook',
			array(
				'methods'             => 'GET,POST',
				'callback'            => static function () {
					return array( 'received' => true );
				},
				'permission_callback' => '__return_true',
			)
		);

		$this->post_id = self::factory()->post->create( array( 'post_content' => self::SECRET ) );
		self::factory()->post->create(
			array(
				'post_content' => self::SECRET,
				'post_type'    => 'umt_book',
			)
		);
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		unregister_post_type( 'umt_book' );

		parent::tear_down();
	}

	/**
	 * Dispatch a request the way WP_REST_Server::serve_request() does: authentication first.
	 *
	 * @param string $route  Route. `{post}` is replaced with the post ID.
	 * @param string $method HTTP method.
	 * @param array  $params Request params.
	 *
	 * @return WP_REST_Response
	 */
	private function serve( $route, $method = 'GET', array $params = array() ) {
		$this->assertNotWPError( apply_filters( 'rest_authentication_errors', null ) );

		$request = new WP_REST_Request( $method, str_replace( '{post}', $this->post_id, $route ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * @return array[]
	 */
	public static function data_content_routes() {
		return array(
			'posts'                 => array( '/wp/v2/posts' ),
			'single post'           => array( '/wp/v2/posts/{post}' ),
			'another letter case'   => array( '/WP/V2/Posts/{post}' ),
			'pages'                 => array( '/wp/v2/pages' ),
			'media'                 => array( '/wp/v2/media' ),
			'comments'              => array( '/wp/v2/comments' ),
			'users'                 => array( '/wp/v2/users' ),
			'categories'            => array( '/wp/v2/categories' ),
			'search'                => array( '/wp/v2/search' ),
			'custom REST namespace' => array( '/umt/v1/books' ),
		);
	}

	/**
	 * @dataProvider data_content_routes
	 *
	 * @param string $route Route.
	 */
	public function test_guest_has_no_access_to_the_content( $route ) {
		$this->act_as( 0 );

		$response = $this->serve( $route );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'um_rest_site_restricted', $response->get_data()['code'] );
		$this->assertStringNotContainsString( self::SECRET, wp_json_encode( $response->get_data() ) );
	}

	/**
	 * @dataProvider data_content_routes
	 *
	 * @param string $route Route.
	 */
	public function test_member_has_access_to_the_content( $route ) {
		$this->act_as( $this->create_user_with_roles( 'subscriber' ) );

		$this->assertSame( 200, $this->serve( $route )->get_status() );
	}

	/**
	 * @dataProvider data_content_routes
	 *
	 * @param string $route Route.
	 */
	public function test_guest_has_access_when_the_site_is_accessible_to_everyone( $route ) {
		UM()->options()->update( 'accessible', 0 );
		$this->act_as( 0 );

		$this->assertSame( 200, $this->serve( $route )->get_status() );
	}

	public function test_oembed_is_restricted_for_guests() {
		$this->act_as( 0 );

		$this->assertSame( 401, $this->serve( '/oembed/1.0/embed', 'GET', array( 'url' => get_permalink( $this->post_id ) ) )->get_status() );
	}

	/**
	 * WordPress matches the routes with the `$` regex anchor, which also matches before a trailing newline.
	 *
	 * @dataProvider data_routes_with_trailing_newline
	 *
	 * @param string $route Route.
	 */
	public function test_trailing_newline_does_not_bypass_the_restriction( $route ) {
		$this->act_as( 0 );

		$response = $this->serve( $route . "\n", 'GET', array( 'url' => get_permalink( $this->post_id ) ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'um_rest_site_restricted', $response->get_data()['code'] );
	}

	/**
	 * @return array[]
	 */
	public static function data_routes_with_trailing_newline() {
		return array(
			'oEmbed'                => array( '/oembed/1.0/embed' ),
			'posts'                 => array( '/wp/v2/posts' ),
			'single post'           => array( '/wp/v2/posts/{post}' ),
			'namespace index'       => array( '/wp/v2' ),
			'custom REST namespace' => array( '/umt/v1/books' ),
		);
	}

	public function test_batch_requests_are_restricted_for_guests() {
		$this->act_as( 0 );

		$response = $this->serve(
			'/batch/v1',
			'POST',
			array(
				'requests' => array(
					array(
						'method' => 'PUT',
						'path'   => '/wp/v2/posts/' . $this->post_id,
						'body'   => array( 'title' => 'New title' ),
					),
				),
			)
		);

		$this->assertSame( 207, $response->get_status() );
		$this->assertSame( 401, $response->get_data()['responses'][0]['status'] );
		$this->assertSame( 'um_rest_site_restricted', $response->get_data()['responses'][0]['body']['code'] );
	}

	/**
	 * Routes of other plugins, the index and the CORS preflight keep working for guests.
	 */
	public function test_other_requests_are_not_restricted() {
		$this->act_as( 0 );

		$this->assertSame( 200, $this->serve( '/umt/v1/webhook', 'POST' )->get_status() );
		$this->assertSame( 200, $this->serve( '/' )->get_status() );
		$this->assertSame( 200, $this->serve( '/wp/v2/posts', 'OPTIONS' )->get_status() );
	}

	/**
	 * Internal requests (without the REST API authentication step), e.g. on the accessible pages or in WP Cron.
	 */
	public function test_internal_request_is_not_restricted() {
		$this->act_as( 0 );

		$this->assertSame( 200, rest_do_request( '/wp/v2/posts' )->get_status() );
	}

	public function test_filter_can_open_a_route() {
		$this->act_as( 0 );
		add_filter(
			'um_rest_global_access_is_restricted',
			static function ( $is_restricted, $request ) {
				return '/wp/v2/categories' === $request->get_route() ? false : $is_restricted;
			},
			10,
			2
		);

		$this->assertSame( 200, $this->serve( '/wp/v2/categories' )->get_status() );
		$this->assertSame( 401, $this->serve( '/wp/v2/posts' )->get_status() );
	}
}
