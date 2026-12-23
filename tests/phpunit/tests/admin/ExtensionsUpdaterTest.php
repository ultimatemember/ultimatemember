<?php
/**
 * Upgrade packages of the extensions: `um\admin\Extensions_Updater` runs them via Action Scheduler.
 * The upgrade must be resumed when the extension was deactivated in the middle of it.
 *
 * @package UM\Tests
 */

use um\admin\Extensions_Updater;

/**
 * Class UM_Admin_ExtensionsUpdaterTest
 *
 * @group admin
 * @group action-scheduler
 */
class UM_Admin_ExtensionsUpdaterTest extends UM_UnitTestCase {

	const SLUG = 'tests_ext';

	const START = 'um_tests_ext_package_start';

	const COMPLETE = 'um_tests_ext_package_complete';

	/**
	 * How many times the package file was executed.
	 *
	 * @var int
	 */
	public static $runs = 0;

	/**
	 * Fake extension directory.
	 *
	 * @var string
	 */
	private $dir = '';

	/**
	 * @var Extensions_Updater
	 */
	private $updater;

	public function set_up() {
		parent::set_up();

		if ( ! UM()->maybe_action_scheduler()->is_enabled() ) {
			$this->markTestSkipped( 'Action Scheduler library is not installed (run `composer install --no-dev`).' );
		}

		self::$runs = 0;
		$this->dir = trailingslashit( get_temp_dir() ) . uniqid( 'um-tests-ext-', false ) . '/';
		wp_mkdir_p( $this->dir . 'includes/updates' );

		update_option( 'um_' . self::SLUG . '_last_version_upgrade', '1.0.0' );
	}

	public function tear_down() {
		$this->deactivate_extension();
		if ( $this->dir ) {
			foreach ( (array) glob( $this->dir . 'includes/updates/*.php' ) as $file ) {
				wp_delete_file( $file );
			}
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- test fixture.
			rmdir( $this->dir . 'includes/updates' );
			rmdir( $this->dir . 'includes' );
			rmdir( $this->dir );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			$this->dir = '';
		}

		parent::tear_down();
	}

	/**
	 * Create the 2.0.0 upgrade package of the fake extension.
	 *
	 * @param string $code PHP code executed by the package.
	 */
	private function create_package( $code ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $this->dir . 'includes/updates/2.0.0.php', "<?php\nUM_Admin_ExtensionsUpdaterTest::\$runs++;\n" . $code );
	}

	/**
	 * Create the package that is completed after one run.
	 */
	private function create_simple_package() {
		$this->create_package( "UM()->maybe_action_scheduler()->schedule_single_action( time() + 1, \$hooks['complete'], array( 'version' => \$version ) );" );
	}

	/**
	 * Only the active extension registers the callbacks of the package actions.
	 */
	private function activate_extension() {
		$this->updater = new Extensions_Updater(
			array(
				'slug'    => self::SLUG,
				'version' => '2.0.0',
				'path'    => $this->dir,
			)
		);
	}

	private function deactivate_extension() {
		if ( $this->updater ) {
			remove_action( 'admin_init', array( $this->updater, 'maybe_run_updater' ) );
		}
		remove_all_actions( self::START );
		remove_all_actions( self::COMPLETE );
		$this->updater = null;
	}

	/**
	 * Open a wp-admin page, ignoring the 10 seconds "cold start" lock.
	 */
	private function open_admin_page() {
		delete_transient( 'um_' . self::SLUG . '_updater_init' );
		$this->updater->maybe_run_updater();
	}

	/**
	 * Run the pending action of the hook as the Action Scheduler queue does.
	 *
	 * @param string $hook Action hook.
	 *
	 * @return string Action status after the execution.
	 */
	private function run_action( $hook ) {
		$ids = $this->pending( $hook );
		$this->assertCount( 1, $ids, "One pending {$hook} action is expected." );

		$id = reset( $ids );
		ActionScheduler::runner()->process_action( $id );

		return ActionScheduler::store()->get_status( $id );
	}

	/**
	 * @param string $hook Action hook.
	 *
	 * @return int[] Pending actions IDs.
	 */
	private function pending( $hook ) {
		return UM()->maybe_action_scheduler()->get_scheduled_actions(
			array(
				'hook'     => $hook,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 10,
			),
			'ids'
		);
	}

	private function assert_upgraded() {
		$this->assertSame( '2.0.0', get_option( 'um_' . self::SLUG . '_last_version_upgrade' ) );
		$this->assertSame( '', get_option( 'um_' . self::SLUG . '_in_process_package_upgrade' ) );
	}

	public function test_package_runs_once() {
		$this->create_simple_package();
		$this->activate_extension();

		$this->open_admin_page();
		$this->open_admin_page();
		$this->assertSame( ActionScheduler_Store::STATUS_COMPLETE, $this->run_action( self::START ) );

		$this->open_admin_page();
		$this->assertCount( 0, $this->pending( self::START ), 'The package is not started again while its last action is pending.' );
		$this->assertSame( ActionScheduler_Store::STATUS_COMPLETE, $this->run_action( self::COMPLETE ) );

		$this->open_admin_page();
		$this->assertCount( 0, $this->pending( self::START ) );
		$this->assertSame( 1, self::$runs );
		$this->assert_upgraded();
	}

	/**
	 * Every batch of a paginated package schedules the next one. Action Scheduler can run several of them in one
	 * PHP process (e.g. `wp action-scheduler run`), so the package file must be executed every time.
	 */
	public function test_all_batches_run_in_one_process() {
		$this->create_package(
			"\$scheduler = UM()->maybe_action_scheduler();
			if ( UM_Admin_ExtensionsUpdaterTest::\$runs < 3 ) {
				\$scheduler->schedule_single_action( time() + \$delay, \$hooks['start'], array( 'version' => \$version, 'path' => __FILE__, 'delay' => \$delay, 'per_page' => \$per_page ) );
				return;
			}
			\$scheduler->schedule_single_action( time() + 1, \$hooks['complete'], array( 'version' => \$version ) );"
		);
		$this->activate_extension();
		$this->open_admin_page();

		$this->run_action( self::START );
		$this->run_action( self::START );
		$this->run_action( self::START );
		$this->run_action( self::COMPLETE );

		$this->assertSame( 3, self::$runs );
		$this->assert_upgraded();
	}

	public function test_upgrade_is_resumed_when_start_action_ran_without_the_extension() {
		$this->create_simple_package();
		$this->activate_extension();
		$this->open_admin_page();

		$this->deactivate_extension();
		$this->assertSame( ActionScheduler_Store::STATUS_FAILED, $this->run_action( self::START ) );
		$this->assertSame( 0, self::$runs );

		$this->activate_extension();
		$this->open_admin_page();
		$this->open_admin_page();
		$this->run_action( self::START );
		$this->run_action( self::COMPLETE );

		$this->assertSame( 1, self::$runs );
		$this->assert_upgraded();
	}

	/**
	 * The package has done its job already, so only the last action is repeated.
	 */
	public function test_package_is_not_repeated_when_complete_action_ran_without_the_extension() {
		$this->create_simple_package();
		$this->activate_extension();
		$this->open_admin_page();
		$this->run_action( self::START );

		$this->deactivate_extension();
		$this->assertSame( ActionScheduler_Store::STATUS_FAILED, $this->run_action( self::COMPLETE ) );

		$this->activate_extension();
		$this->open_admin_page();
		$this->assertCount( 0, $this->pending( self::START ) );
		$this->run_action( self::COMPLETE );

		$this->assertSame( 1, self::$runs );
		$this->assert_upgraded();
	}

	public function test_upgrade_is_resumed_when_action_does_not_exist() {
		$this->create_simple_package();
		$this->activate_extension();
		$this->open_admin_page();
		foreach ( $this->pending( self::START ) as $id ) {
			ActionScheduler::store()->delete_action( $id );
		}

		$this->open_admin_page();
		$this->run_action( self::START );
		$this->run_action( self::COMPLETE );

		$this->assert_upgraded();
	}

	/**
	 * Extension is deactivated and activated before the queue is processed.
	 */
	public function test_pending_action_is_not_duplicated_after_reactivation() {
		$this->create_simple_package();
		$this->activate_extension();
		$this->open_admin_page();

		$this->deactivate_extension();
		$this->activate_extension();
		$this->open_admin_page();

		$this->assertCount( 1, $this->pending( self::START ) );
	}

	/**
	 * A package with an error must not be started again and again on every wp-admin page.
	 */
	public function test_package_with_error_is_not_restarted() {
		$this->create_package( "throw new Exception( 'Package error' );" );
		$this->activate_extension();
		$this->open_admin_page();
		$this->assertSame( ActionScheduler_Store::STATUS_FAILED, $this->run_action( self::START ) );

		$this->open_admin_page();

		$this->assertCount( 0, $this->pending( self::START ) );
		$this->assertSame( 1, self::$runs );
	}

	/**
	 * A package can finish without scheduling the next action (e.g. an early `return`).
	 */
	public function test_package_without_next_action_is_not_restarted() {
		$this->create_package( 'return;' );
		$this->activate_extension();
		$this->open_admin_page();
		$this->assertSame( ActionScheduler_Store::STATUS_COMPLETE, $this->run_action( self::START ) );

		$this->open_admin_page();

		$this->assertCount( 0, $this->pending( self::START ) );
		$this->assertSame( 1, self::$runs );
	}
}
