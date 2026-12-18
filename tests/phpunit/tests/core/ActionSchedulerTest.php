<?php
/**
 * Action Scheduler wrapper: `UM()->maybe_action_scheduler()` must follow the defaults of the
 * Action Scheduler public API it wraps, and the bundled library must be the required version.
 *
 * @package UM\Tests
 */

use um\common\actions\Users;

/**
 * Class UM_Core_ActionSchedulerTest
 *
 * @group core
 * @group action-scheduler
 */
class UM_Core_ActionSchedulerTest extends UM_UnitTestCase {

	const HOOK = 'um_tests_action_scheduler_hook';

	/**
	 * Hooks scheduled by a test, unscheduled in tear_down().
	 *
	 * @var string[]
	 */
	private $scheduled_hooks = array();

	public function set_up() {
		parent::set_up();

		if ( ! UM()->maybe_action_scheduler()->is_enabled() ) {
			$this->markTestSkipped( 'Action Scheduler library is not installed (run `composer install --no-dev`).' );
		}
	}

	public function tear_down() {
		foreach ( $this->scheduled_hooks as $hook ) {
			UM()->maybe_action_scheduler()->unschedule_all_actions( $hook );
		}
		$this->scheduled_hooks = array();

		parent::tear_down();
	}

	/**
	 * Schedule a single action in the future through the wrapper.
	 *
	 * @param string $hook Hook name.
	 * @param array  $args Action arguments.
	 *
	 * @return int Action ID.
	 */
	private function schedule( $hook, $args ) {
		$this->scheduled_hooks[] = $hook;

		return UM()->maybe_action_scheduler()->schedule_single_action( time() + HOUR_IN_SECONDS, $hook, $args );
	}

	public function test_bundled_library_is_at_least_4_2() {
		$this->assertTrue( class_exists( 'ActionScheduler_Versions' ) );
		$this->assertTrue(
			version_compare( ActionScheduler_Versions::instance()->latest_version(), '4.2.0', '>=' ),
			'Action Scheduler 4.2.0 or newer is expected, loaded: ' . ActionScheduler_Versions::instance()->latest_version()
		);
	}

	/**
	 * Wrapper defaults must match the Action Scheduler public functions they call.
	 *
	 * @dataProvider data_wrapper_defaults
	 *
	 * @param string $method   Wrapper method.
	 * @param string $function Action Scheduler function.
	 */
	public function test_wrapper_defaults_match_action_scheduler( $method, $function ) {
		$wrapper  = new ReflectionMethod( UM()->maybe_action_scheduler(), $method );
		$upstream = new ReflectionFunction( $function );

		$defaults = static function ( $parameters ) {
			$result = array();
			foreach ( $parameters as $parameter ) {
				if ( $parameter->isDefaultValueAvailable() ) {
					$result[ $parameter->getName() ] = $parameter->getDefaultValue();
				}
			}
			return $result;
		};

		$this->assertSame( $defaults( $upstream->getParameters() ), $defaults( $wrapper->getParameters() ) );
	}

	public function data_wrapper_defaults() {
		return array(
			'enqueue_async_action'      => array( 'enqueue_async_action', 'as_enqueue_async_action' ),
			'schedule_single_action'    => array( 'schedule_single_action', 'as_schedule_single_action' ),
			'schedule_recurring_action' => array( 'schedule_recurring_action', 'as_schedule_recurring_action' ),
			'schedule_cron_action'      => array( 'schedule_cron_action', 'as_schedule_cron_action' ),
			'unschedule_action'         => array( 'unschedule_action', 'as_unschedule_action' ),
			'unschedule_all_actions'    => array( 'unschedule_all_actions', 'as_unschedule_all_actions' ),
			'next_scheduled_action'     => array( 'next_scheduled_action', 'as_next_scheduled_action' ),
			'has_scheduled_action'      => array( 'has_scheduled_action', 'as_has_scheduled_action' ),
			'get_scheduled_actions'     => array( 'get_scheduled_actions', 'as_get_scheduled_actions' ),
		);
	}

	public function test_has_scheduled_action_matches_any_args_by_default() {
		$scheduler = UM()->maybe_action_scheduler();
		$args      = array( 'page' => 1 );

		$this->assertFalse( $scheduler->has_scheduled_action( self::HOOK ) );

		$this->schedule( self::HOOK, $args );

		$this->assertTrue( $scheduler->has_scheduled_action( self::HOOK ), 'No args: an action with any args matches.' );
		$this->assertTrue( $scheduler->has_scheduled_action( self::HOOK, $args ), 'Exact args match.' );
		$this->assertFalse( $scheduler->has_scheduled_action( self::HOOK, array() ), 'array() matches only actions without args.' );
		$this->assertFalse( $scheduler->has_scheduled_action( self::HOOK, null, 'other_group' ), 'Another group does not match.' );
	}

	public function test_next_scheduled_action_matches_any_args_by_default() {
		$scheduler = UM()->maybe_action_scheduler();
		$args      = array( 'page' => 1 );

		$this->assertFalse( $scheduler->next_scheduled_action( self::HOOK ) );

		$this->schedule( self::HOOK, $args );

		$this->assertIsInt( $scheduler->next_scheduled_action( self::HOOK ) );
		$this->assertIsInt( $scheduler->next_scheduled_action( self::HOOK, $args ) );
		$this->assertFalse( $scheduler->next_scheduled_action( self::HOOK, array() ) );
	}

	/**
	 * The "empty account status" admin notice checks whether the status batch is already queued.
	 * Batch actions are scheduled with page/total/pages args, so the check must not compare args.
	 */
	public function test_status_batch_action_with_args_is_found() {
		$this->schedule(
			Users::BATCH_ACTION,
			array(
				'page'  => 1,
				'total' => 10,
				'pages' => 1,
			)
		);

		$this->assertTrue( UM()->maybe_action_scheduler()->has_scheduled_action( Users::BATCH_ACTION ) );
	}
}
