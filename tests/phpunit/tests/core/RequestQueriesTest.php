<?php
/**
 * Queries UM runs on every request: the checks that the recurring scheduled actions exist, and the options read on
 * every request (a missing option costs a query each time, because only stored options are autoloaded).
 *
 * @package UM\Tests
 */

use um\common\actions\Files;
use um\common\actions\Guests;
use um\common\actions\Users;
use um\common\Upload_Security;

/**
 * Class UM_Core_RequestQueriesTest
 *
 * @group core
 */
class UM_Core_RequestQueriesTest extends UM_UnitTestCase {

	/**
	 * Recurring scheduled actions that UM adds when they are missing.
	 */
	const RECURRING_ACTIONS = array(
		Files::FLUSH_ACTION,
		Guests::FLUSH_ACTION,
		Users::SCHEDULE_ACTION,
		Upload_Security::EVENT,
	);

	/**
	 * @var string[] Queries run by the code under test.
	 */
	private $queries = array();

	/**
	 * @var string[] Roles added by a test.
	 */
	private $added_roles = array();

	public function tear_down() {
		remove_filter( 'query', array( $this, 'log_query' ) );
		remove_all_filters( 'wp_doing_cron' );
		remove_all_filters( 'wp_doing_ajax' );
		unset( $GLOBALS['current_screen'] );
		foreach ( $this->added_roles as $role ) {
			remove_role( $role );
		}

		parent::tear_down();
	}

	/**
	 * @param string $query SQL.
	 *
	 * @return string
	 */
	public function log_query( $query ) {
		$this->queries[] = $query;
		return $query;
	}

	/**
	 * @param callable $callback Code to run.
	 *
	 * @return string[] Queries it ran.
	 */
	private function queries_of( callable $callback ) {
		$this->queries = array();
		add_filter( 'query', array( $this, 'log_query' ) );
		$callback();
		remove_filter( 'query', array( $this, 'log_query' ) );

		return $this->queries;
	}

	/**
	 * Run the `init` callbacks that check the recurring scheduled actions.
	 */
	private function run_schedule_checks() {
		UM()->classes['um\common\actions\files']->maybe_add_scheduled_action();
		UM()->classes['um\common\actions\guests']->maybe_add_scheduled_action();
		UM()->classes['um\common\actions\users']->add_recurring_action();
		UM()->common()->upload_security()->maybe_schedule();
	}

	/**
	 * @return array[]
	 */
	public function data_request_types() {
		return array(
			'front end'      => array( '', false ),
			'front-end AJAX' => array( 'ajax', false ),
			'admin page'     => array( 'admin', true ),
			'admin AJAX'     => array( 'admin ajax', false ),
			'WP-Cron'        => array( 'cron', true ),
		);
	}

	/**
	 * The recurring actions run on WP-Cron, WP-CLI and admin requests only (Action Scheduler starts its async
	 * queue runner from admin pages), so they are checked there, and not on every page view.
	 *
	 * @dataProvider data_request_types
	 *
	 * @param string $request Request type: words `admin`, `ajax`, `cron`.
	 * @param bool   $checked Whether the scheduled actions are checked.
	 */
	public function test_scheduled_actions_are_checked_only_where_they_run( $request, $checked ) {
		if ( ! UM()->maybe_action_scheduler()->is_enabled() ) {
			$this->markTestSkipped( 'Action Scheduler library is not installed (run `composer install --no-dev`).' );
		}

		foreach ( self::RECURRING_ACTIONS as $hook ) {
			UM()->maybe_action_scheduler()->unschedule_all_actions( $hook );
		}

		if ( false !== strpos( $request, 'admin' ) ) {
			set_current_screen( 'dashboard' );
		}
		if ( false !== strpos( $request, 'ajax' ) ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}
		if ( false !== strpos( $request, 'cron' ) ) {
			add_filter( 'wp_doing_cron', '__return_true' );
		}

		$queries = $this->queries_of( array( $this, 'run_schedule_checks' ) );

		foreach ( self::RECURRING_ACTIONS as $hook ) {
			$this->assertSame( $checked, UM()->maybe_action_scheduler()->has_scheduled_action( $hook ), $hook );
		}
		if ( ! $checked ) {
			$this->assertSame( array(), preg_grep( '/actionscheduler_/', $queries ), 'No Action Scheduler queries.' );
		}
	}

	public function test_filter_turns_the_scheduled_action_checks_on() {
		UM()->maybe_action_scheduler()->unschedule_all_actions( Files::FLUSH_ACTION );
		add_filter( 'um_check_scheduled_actions', '__return_true' );

		UM()->classes['um\common\actions\files']->maybe_add_scheduled_action();

		remove_filter( 'um_check_scheduled_actions', '__return_true' );
		$this->assertTrue( UM()->maybe_action_scheduler()->has_scheduled_action( Files::FLUSH_ACTION ) );
	}

	/**
	 * The "flush rewrite rules" flag is turned off after the flush, not deleted, so it stays autoloaded.
	 */
	public function test_rewrite_flush_flag_stays_stored_after_the_flush() {
		// Rewrite rules are generated with pretty permalinks only.
		$this->set_permalink_structure( '/%postname%/' );
		$flushes = did_action( 'generate_rewrite_rules' );

		UM()->rewrite()->reset_rules();
		UM()->rewrite()->maybe_flush_rewrite_rules();
		UM()->rewrite()->maybe_flush_rewrite_rules();

		$this->assertSame( 1, did_action( 'generate_rewrite_rules' ) - $flushes, 'Flushed once.' );
		$this->assertStoredAndAutoloaded( 'um_flush_rewrite_rules' );
		$this->assertEmpty( get_option( 'um_flush_rewrite_rules' ) );
	}

	/**
	 * Roles of other plugins have no UM role meta. Their options are looked up in one query, not one per role.
	 */
	public function test_role_meta_of_all_roles_is_loaded_in_one_query() {
		foreach ( array( 'a', 'b', 'c' ) as $key ) {
			$role                = 'umt_plugin_role_' . $key;
			$this->added_roles[] = $role;
			add_role( $role, 'Plugin role ' . $key );
		}
		$this->create_um_role( 'student', array( '_um_priority' => 7 ) );
		// A new request: only the autoloaded options are cached.
		wp_cache_flush();

		$queries = $this->queries_of(
			static function () {
				UM()->roles()->um_roles_init( wp_roles() );
			}
		);

		$this->assertCount( 1, preg_grep( '/um_role_[a-z0-9_]+_meta/', $queries ) );
		// The UM meta is still added to the roles.
		$this->assertSame( 7, (int) wp_roles()->roles['um_student']['_um_priority'] );
		$this->assertArrayHasKey( '_um_can_access_wpadmin', wp_roles()->roles['subscriber'] );
		$this->assertArrayNotHasKey( '_um_can_access_wpadmin', wp_roles()->roles['umt_plugin_role_a'] );
	}

	/**
	 * @return array[]
	 */
	public function data_options_read_on_every_request() {
		return array(
			'custom roles'             => array( 'um_roles', array( 'student' ) ),
			'constant-backed API keys' => array( 'um_api_key_option_ids', array( 'stripe_secret_key' ) ),
			'flush rewrite rules flag' => array( 'um_flush_rewrite_rules', 1 ),
		);
	}

	/**
	 * @dataProvider data_options_read_on_every_request
	 *
	 * @param string $option Option name.
	 */
	public function test_default_options_are_stored( $option ) {
		delete_option( $option );

		UM()->setup()->set_default_options();

		$this->assertStoredAndAutoloaded( $option );
		$this->assertEmpty( get_option( $option ) );
	}

	/**
	 * @dataProvider data_options_read_on_every_request
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value set by the site.
	 */
	public function test_default_options_keep_existing_values( $option, $value ) {
		update_option( $option, $value );

		UM()->setup()->set_default_options();

		$this->assertEquals( $value, get_option( $option ) );
	}

	/**
	 * @param string $option Option name.
	 */
	private function assertStoredAndAutoloaded( $option ) {
		global $wpdb;

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) );

		$this->assertNotNull( $autoload, "{$option} is stored." );
		$this->assertContains( $autoload, wp_autoload_values_to_autoload(), "{$option} is autoloaded." );
	}
}
