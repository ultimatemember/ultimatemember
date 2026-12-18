<?php
/**
 * Sync after a plugin update (2.15.0): WordPress doesn't run the activation hook on update, so
 * `UM()->maybe_version_upgrade()` compares the stored `um_version` with `UM_VERSION` and, once, syncs the DB
 * tables (new `um_guest_tokens` / `um_guest_download_attempts`) and schedules the rewrite rules flush
 * (new `um-download` / `um-temp` routes).
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_VersionUpgradeTest
 *
 * @group core
 * @covers \UM::maybe_version_upgrade
 */
class UM_Core_VersionUpgradeTest extends UM_UnitTestCase {

	/**
	 * @var string[] Queries run during the upgrade.
	 */
	private $queries = array();

	/**
	 * @var array[] Arguments of `um_version_upgraded`.
	 */
	private $upgraded = array();

	public function set_up() {
		parent::set_up();

		delete_option( 'um_flush_rewrite_rules' );
		delete_transient( 'um_version_upgrade_lock' );

		add_filter( 'query', array( $this, 'log_query' ) );
		add_action( 'um_version_upgraded', array( $this, 'log_upgrade' ), 10, 2 );
	}

	public function tear_down() {
		remove_filter( 'query', array( $this, 'log_query' ) );
		remove_action( 'um_version_upgraded', array( $this, 'log_upgrade' ), 10 );
		update_option( 'um_version', UM_VERSION );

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
	 * @param string $old_version Old version.
	 * @param string $new_version New version.
	 */
	public function log_upgrade( $old_version, $new_version ) {
		$this->upgraded[] = array( $old_version, $new_version );
	}

	/**
	 * @return bool Whether the upgrade checked the UM guest tables (dbDelta).
	 */
	private function tables_synced() {
		global $wpdb;
		foreach ( $this->queries as $query ) {
			if ( false !== stripos( $query, "DESCRIBE {$wpdb->prefix}um_guest_tokens" ) ) {
				return true;
			}
		}
		return false;
	}

	public function test_update_from_older_version_syncs_tables_and_rewrite_rules_once() {
		update_option( 'um_version', '2.14.3' );

		UM()->maybe_version_upgrade();

		$this->assertSame( UM_VERSION, get_option( 'um_version' ) );
		$this->assertTrue( $this->tables_synced(), 'DB tables are synced (dbDelta).' );
		$this->assertSame( '1', (string) get_option( 'um_flush_rewrite_rules' ), 'Rewrite rules flush is scheduled.' );
		$this->assertSame( array( array( '2.14.3', UM_VERSION ) ), $this->upgraded );
		$this->assertFalse( get_transient( 'um_version_upgrade_lock' ), 'The lock is released.' );

		$this->queries = array();
		UM()->maybe_version_upgrade();

		$this->assertCount( 1, $this->upgraded, 'The next request does nothing.' );
		$this->assertFalse( $this->tables_synced() );
	}

	/**
	 * @dataProvider data_no_upgrade
	 *
	 * @param string|false $stored Stored `um_version`, false for none.
	 */
	public function test_no_upgrade( $stored ) {
		if ( false === $stored ) {
			delete_option( 'um_version' );
		} else {
			update_option( 'um_version', 'current' === $stored ? UM_VERSION : $stored );
		}

		UM()->maybe_version_upgrade();

		$this->assertSame( array(), $this->upgraded );
		$this->assertFalse( get_option( 'um_flush_rewrite_rules' ) );
	}

	/**
	 * @return array[]
	 */
	public static function data_no_upgrade() {
		return array(
			'same version'                          => array( 'current' ),
			'fresh install (activation handles it)' => array( false ),
		);
	}

	public function test_parallel_request_waits_for_the_lock() {
		update_option( 'um_version', '2.14.3' );
		set_transient( 'um_version_upgrade_lock', 1, MINUTE_IN_SECONDS );

		UM()->maybe_version_upgrade();

		$this->assertSame( '2.14.3', get_option( 'um_version' ) );
		$this->assertSame( array(), $this->upgraded );
	}

	public function test_scheduled_rewrite_flush_registers_the_download_routes() {
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		update_option( 'um_version', '2.14.3' );

		UM()->maybe_version_upgrade();
		UM()->rewrite()->maybe_flush_rewrite_rules();

		$rules = implode( "\n", array_keys( (array) get_option( 'rewrite_rules' ) ) );
		$this->assertStringContainsString( 'um-download/', $rules );
		$this->assertStringContainsString( 'um-temp/', $rules );
		$this->assertEmpty( get_option( 'um_flush_rewrite_rules' ), 'Flushed once.' );
	}

	/**
	 * Options read on every request are stored after an update, so they are autoloaded instead of queried.
	 */
	public function test_update_stores_the_options_read_on_every_request() {
		delete_option( 'um_roles' );
		delete_option( 'um_api_key_option_ids' );
		update_option( 'um_version', '2.14.3' );

		UM()->maybe_version_upgrade();

		$this->assertSame( array(), get_option( 'um_roles', false ) );
		$this->assertSame( array(), get_option( 'um_api_key_option_ids', false ) );
	}
}
