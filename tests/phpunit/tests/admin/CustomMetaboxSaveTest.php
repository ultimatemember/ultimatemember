<?php
/**
 * wp-admin: saving the custom metaboxes rendered via `UM()->metabox()->load_metabox_custom()`.
 *
 * Extensions (e.g. bbPress, ForumWP) save their custom metabox data on the `um_admin_save_custom_metabox`
 * action, so it must be fired together with the legacy `um_admin_custom_restrict_content_metaboxes`.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Admin_CustomMetaboxSaveTest
 *
 * @group admin
 */
class UM_Admin_CustomMetaboxSaveTest extends UM_UnitTestCase {

	/**
	 * Arguments the actions were fired with, keyed by the hook name.
	 *
	 * @var array
	 */
	private $calls = array();

	public function set_up() {
		parent::set_up();

		$this->calls = array();
		foreach ( array( 'um_admin_save_custom_metabox', 'um_admin_custom_restrict_content_metaboxes' ) as $hook ) {
			add_action(
				$hook,
				function ( $post_id = false, $post = false ) use ( $hook ) {
					$this->calls[ $hook ][] = array( $post_id, $post );
				},
				10,
				2
			);
		}
	}

	/**
	 * Create a post and save it through the custom metabox handler.
	 *
	 * @param bool $with_nonce Whether to submit the metabox nonce.
	 *
	 * @return WP_Post
	 */
	private function save_post_with_custom_metabox( $with_nonce ) {
		$this->act_as( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$post = get_post( self::factory()->post->create() );

		if ( $with_nonce ) {
			// The nonce action is the basename of the metabox class file.
			$_POST['um_admin_save_metabox_custom_nonce'] = wp_create_nonce( 'class-admin-metabox.php' );
		}

		UM()->metabox()->save_metabox_custom( $post->ID, $post );

		return $post;
	}

	public function test_save_fires_both_actions_with_post_data() {
		$post = $this->save_post_with_custom_metabox( true );

		foreach ( array( 'um_admin_save_custom_metabox', 'um_admin_custom_restrict_content_metaboxes' ) as $hook ) {
			$this->assertArrayHasKey( $hook, $this->calls, "{$hook} is not fired." );
			$this->assertCount( 1, $this->calls[ $hook ] );
			$this->assertSame( $post->ID, $this->calls[ $hook ][0][0] );
			$this->assertSame( $post, $this->calls[ $hook ][0][1] );
		}
	}

	public function test_save_without_nonce_fires_nothing() {
		$this->save_post_with_custom_metabox( false );

		$this->assertSame( array(), $this->calls );
	}
}
