<?php
/**
 * Cached users counts (`um_count_users_{status}` and `um_count_users_pending_dot` transients) kept up to date
 * by `um\core\User::flush_um_count_users_transient_*()` on `account_status` changes.
 *
 * Rules covered:
 * - An existing cached count is changed by ±1, never below 0.
 * - A missing cached count stays missing (it was set to 1 before), so the next request counts the users by
 *   the query, including the users added by the `um_admin_pending_queue_filter` filter (e.g. Verified Users
 *   requests in the pending counter near wp-admin > Users).
 * - A not numeric cached count is deleted.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Users_UsersCountTransientTest
 *
 * @group users
 * @covers \um\core\User::flush_um_count_users_transient_add
 * @covers \um\core\User::flush_um_count_users_transient_update
 * @covers \um\core\User::flush_um_count_users_transient_delete
 * @covers \um\core\Query::get_pending_users_count
 * @covers \um\core\Query::count_users_by_status
 */
class UM_Users_UsersCountTransientTest extends UM_UnitTestCase {

	/**
	 * Pending statuses counted in the pending counter.
	 *
	 * @var string[]
	 */
	const PENDING_STATUSES = array( 'awaiting_email_confirmation', 'awaiting_admin_review' );

	/**
	 * Create a user with the account status, then forget all cached counts.
	 *
	 * @param string $status Account status.
	 *
	 * @return int User ID.
	 */
	private function create_user_with_status( $status ) {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		update_user_meta( $user_id, 'account_status', $status );

		return $user_id;
	}

	/**
	 * Delete all cached users counts.
	 */
	private function delete_count_transients() {
		foreach ( array( 'approved', 'awaiting_admin_review', 'awaiting_email_confirmation', 'inactive', 'rejected', 'pending_dot' ) as $key ) {
			delete_transient( "um_count_users_{$key}" );
		}
	}

	/**
	 * Count users with the account statuses in the database.
	 *
	 * @param string[] $statuses Account statuses.
	 *
	 * @return int
	 */
	private function db_count( $statuses ) {
		$users = get_users(
			array(
				'fields'     => 'ids',
				'meta_query' => array(
					array(
						'key'     => 'account_status',
						'value'   => $statuses,
						'compare' => 'IN',
					),
				),
			)
		);

		return count( $users );
	}

	/**
	 * Missing pending count stays missing after a new pending user, and the next count includes all pending users.
	 */
	public function test_missing_pending_count_is_counted_by_query() {
		$this->create_user_with_status( 'awaiting_admin_review' );
		$this->create_user_with_status( 'awaiting_email_confirmation' );
		$this->delete_count_transients();

		$this->create_user_with_status( 'awaiting_admin_review' );

		$this->assertFalse( get_transient( 'um_count_users_pending_dot' ), 'Missing pending count must stay missing.' );
		$this->assertSame( $this->db_count( self::PENDING_STATUSES ), (int) UM()->query()->get_pending_users_count() );
		$this->assertGreaterThanOrEqual( 3, (int) UM()->query()->get_pending_users_count() );
	}

	/**
	 * Users added to the pending count by `um_admin_pending_queue_filter` aren't lost when the cache is missing.
	 */
	public function test_missing_pending_count_keeps_filtered_users() {
		$extra_user_id = $this->create_user_with_status( 'approved' );
		update_user_meta( $extra_user_id, 'um_test_pending_request', 'pending' );

		$filter = static function ( $args ) {
			$args['meta_query'][] = array(
				'key'   => 'um_test_pending_request',
				'value' => 'pending',
			);
			return $args;
		};
		add_filter( 'um_admin_pending_queue_filter', $filter );

		$this->delete_count_transients();
		$this->create_user_with_status( 'awaiting_admin_review' );

		$expected = $this->db_count( self::PENDING_STATUSES ) + 1;
		$this->assertSame( $expected, (int) UM()->query()->get_pending_users_count() );

		remove_filter( 'um_admin_pending_queue_filter', $filter );
	}

	/**
	 * Missing count by status stays missing and is counted by the query.
	 */
	public function test_missing_status_count_is_counted_by_query() {
		$this->create_user_with_status( 'inactive' );
		$this->delete_count_transients();

		$this->create_user_with_status( 'inactive' );

		$this->assertFalse( get_transient( 'um_count_users_inactive' ), 'Missing status count must stay missing.' );
		$this->assertSame( $this->db_count( array( 'inactive' ) ), (int) UM()->query()->count_users_by_status( 'inactive' ) );
	}

	/**
	 * Existing cached counts are changed by ±1 on add, update and delete.
	 *
	 * @dataProvider data_existing_counts
	 *
	 * @param string $old_status        Status before the change ('' — the meta is added).
	 * @param string $new_status        Status after the change ('' — the meta is deleted).
	 * @param array  $expected_changes  Transient key => expected difference.
	 */
	public function test_existing_counts_change( $old_status, $new_status, $expected_changes ) {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		delete_user_meta( $user_id, 'account_status' );
		if ( '' !== $old_status ) {
			update_user_meta( $user_id, 'account_status', $old_status );
		}

		foreach ( array_keys( $expected_changes ) as $key ) {
			set_transient( "um_count_users_{$key}", 5 );
		}

		if ( '' === $new_status ) {
			delete_user_meta( $user_id, 'account_status' );
		} else {
			update_user_meta( $user_id, 'account_status', $new_status );
		}

		foreach ( $expected_changes as $key => $diff ) {
			$this->assertSame( 5 + $diff, (int) get_transient( "um_count_users_{$key}" ), "um_count_users_{$key}" );
		}
	}

	/**
	 * @return array[]
	 */
	public static function data_existing_counts() {
		return array(
			'added pending'               => array(
				'',
				'awaiting_admin_review',
				array(
					'awaiting_admin_review' => 1,
					'pending_dot'           => 1,
				),
			),
			'added approved'              => array(
				'',
				'approved',
				array(
					'approved'    => 1,
					'pending_dot' => 0,
				),
			),
			'approved after admin review' => array(
				'awaiting_admin_review',
				'approved',
				array(
					'awaiting_admin_review' => -1,
					'approved'              => 1,
					'pending_dot'           => -1,
				),
			),
			'between pending statuses'    => array(
				'awaiting_email_confirmation',
				'awaiting_admin_review',
				array(
					'awaiting_email_confirmation' => -1,
					'awaiting_admin_review'       => 1,
					'pending_dot'                 => 0,
				),
			),
			'deactivated'                 => array(
				'approved',
				'inactive',
				array(
					'approved'    => -1,
					'inactive'    => 1,
					'pending_dot' => 0,
				),
			),
			'deleted pending status'      => array(
				'awaiting_admin_review',
				'',
				array(
					'awaiting_admin_review' => -1,
					'pending_dot'           => -1,
				),
			),
		);
	}

	/**
	 * The count isn't decreased below 0.
	 */
	public function test_count_not_below_zero() {
		$user_id = $this->create_user_with_status( 'awaiting_admin_review' );
		set_transient( 'um_count_users_pending_dot', 0 );
		set_transient( 'um_count_users_awaiting_admin_review', 0 );

		update_user_meta( $user_id, 'account_status', 'approved' );

		$this->assertSame( 0, (int) get_transient( 'um_count_users_pending_dot' ) );
		$this->assertSame( 0, (int) get_transient( 'um_count_users_awaiting_admin_review' ) );
	}

	/**
	 * A not numeric cached count is deleted.
	 */
	public function test_not_numeric_count_is_deleted() {
		$this->delete_count_transients();
		set_transient( 'um_count_users_pending_dot', 'broken' );
		set_transient( 'um_count_users_awaiting_admin_review', 'broken' );

		$this->create_user_with_status( 'awaiting_admin_review' );

		$this->assertFalse( get_transient( 'um_count_users_pending_dot' ) );
		$this->assertFalse( get_transient( 'um_count_users_awaiting_admin_review' ) );
	}
}
