<?php
/**
 * Plugin deactivation: the core scheduled actions must not stay in the Action Scheduler queue.
 *
 * @package UM\Tests
 */

use um\common\actions\Files;
use um\common\actions\Guests;
use um\common\actions\Users;
use um\common\Upload_Security;

/**
 * Class UM_Core_DeactivationTest
 *
 * @group core
 * @group action-scheduler
 */
class UM_Core_DeactivationTest extends UM_UnitTestCase {

	/**
	 * @dataProvider data_recurring_actions
	 *
	 * @param string $hook Recurring action hook.
	 */
	public function test_recurring_action_is_canceled( $hook ) {
		$scheduler = UM()->maybe_action_scheduler();
		if ( ! $scheduler->is_enabled() ) {
			$this->markTestSkipped( 'Action Scheduler library is not installed (run `composer install --no-dev`).' );
		}

		$scheduler->schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, $hook );
		$this->assertTrue( $scheduler->has_scheduled_action( $hook ) );

		UM()->deactivation();

		$this->assertFalse( $scheduler->has_scheduled_action( $hook ) );
	}

	/**
	 * @return array[]
	 */
	public function data_recurring_actions() {
		return array(
			'account status check'  => array( Users::SCHEDULE_ACTION ),
			'temp folder cleanup'   => array( Files::FLUSH_ACTION ),
			'guest tokens cleanup'  => array( Guests::FLUSH_ACTION ),
			'upload security check' => array( Upload_Security::EVENT ),
		);
	}
}
