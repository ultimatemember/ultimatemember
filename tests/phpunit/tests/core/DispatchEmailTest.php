<?php
/**
 * `um_dispatch_email` action: emails of the core and the extensions are sent by the core handler,
 * also when the extension that queued the email isn't active anymore.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_DispatchEmailTest
 *
 * @group core
 * @group email
 */
class UM_Core_DispatchEmailTest extends UM_UnitTestCase {

	const TEMPLATE = 'um_tests_extension_email';

	/**
	 * Extension email template file, created by a test.
	 *
	 * @var string
	 */
	private $template_file = '';

	public function set_up() {
		parent::set_up();

		reset_phpmailer_instance();

		foreach ( array( self::TEMPLATE, 'welcome_email' ) as $template ) {
			UM()->options()->update( $template . '_on', 1 );
			UM()->options()->update( $template . '_sub', 'Subject' );
		}
	}

	public function tear_down() {
		if ( $this->template_file ) {
			wp_delete_file( $this->template_file );
			$this->template_file = '';
		}
		reset_phpmailer_instance();

		parent::tear_down();
	}

	/**
	 * Run the action the same way as Action Scheduler does.
	 *
	 * @param string $template Email template key.
	 *
	 * @return object|false The sent email or false.
	 */
	private function dispatch( $template ) {
		do_action_ref_array( 'um_dispatch_email', array( 'user@example.org', $template, array() ) );

		return tests_retrieve_phpmailer_instance()->get_sent();
	}

	public function test_core_email_is_sent() {
		$sent = $this->dispatch( 'welcome_email' );

		$this->assertNotFalse( $sent );
		$this->assertSame( 'Subject', $sent->subject );
	}

	/**
	 * The options of the inactive extension are kept in the DB, but its template path isn't registered.
	 */
	public function test_email_of_inactive_extension_is_not_sent() {
		$this->assertFalse( $this->dispatch( self::TEMPLATE ), 'An email without a template must not be sent with the empty content.' );
	}

	public function test_email_of_active_extension_is_sent() {
		$this->template_file = get_temp_dir() . self::TEMPLATE . '.php';
		file_put_contents( $this->template_file, 'Extension email content' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.

		$file = $this->template_file;
		add_filter(
			'um_email_template_path',
			static function ( $located, $slug ) use ( $file ) {
				return self::TEMPLATE === $slug ? $file : $located;
			},
			10,
			2
		);

		$sent = $this->dispatch( self::TEMPLATE );

		$this->assertNotFalse( $sent );
		$this->assertStringContainsString( 'Extension email content', $sent->body );
	}
}
