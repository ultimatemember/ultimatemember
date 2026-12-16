<?php
/**
 * wp-admin > Ultimate Member > Settings: the list the settings search looks through.
 *
 * The Settings screen only renders the current tab/section, so the search box gets every tab, section,
 * option and email notification from `UM()->admin_settings()->get_search_index()`, and goes to an option
 * through the `data-line_id` attribute of its settings row.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Admin_SettingsSearchIndexTest
 *
 * @group admin
 */
class UM_Admin_SettingsSearchIndexTest extends UM_UnitTestCase {

	/**
	 * Title of the extension section added by the test.
	 */
	const SECTION_TITLE = 'Search Test Extension';

	public function set_up() {
		parent::set_up();

		add_filter( 'um_settings_structure', array( $this, 'add_test_section' ) );
		UM()->admin_settings()->init_variables();
	}

	public function tear_down() {
		parent::tear_down(); // Removes the filter.

		// Don't leave the test section in the settings structure for the next tests.
		UM()->admin_settings()->init_variables();
	}

	/**
	 * Adds an extension section with every kind of field the index handles.
	 *
	 * @param array $settings Settings structure.
	 *
	 * @return array
	 */
	public function add_test_section( $settings ) {
		$settings['extensions']['sections']['um_search_test'] = array(
			'title'  => self::SECTION_TITLE,
			'fields' => array(
				array(
					'id'          => 'um_search_test_select',
					'type'        => 'select',
					'label'       => '<strong>Colour</strong> &amp; size',
					'description' => 'Pick a <a href="https://example.com">colour</a>   for
						the profile.',
					'options'     => array(
						'red'  => 'Crimson red',
						'blue' => 'Ocean blue',
					),
					'keywords'    => array( 'palette', 'theme' ),
				),
				array(
					'id'             => 'um_search_test_checkbox',
					'type'           => 'checkbox',
					'checkbox_label' => 'Enable the test feature',
				),
				array(
					'id'          => 'um_search_test_child',
					'type'        => 'text',
					'label'       => 'Shown for red',
					'conditional' => array( 'um_search_test_select', '=', 'red' ),
				),
				array(
					'id'          => 'um_search_test_multi_condition',
					'type'        => 'text',
					'label'       => 'Shown for one of two options',
					'conditional' => array( 'um_search_test_select||um_search_test_checkbox', '=', 'red' ),
				),
				array(
					'id'      => 'um_search_test_long_list',
					'type'    => 'select',
					'label'   => 'Long list',
					'options' => array_fill( 0, 51, 'Long list choice' ),
				),
				array(
					'id'    => 'um_search_test_hidden',
					'type'  => 'hidden',
					'label' => 'Hidden field',
				),
				array(
					'id'        => 'um_search_test_not_option',
					'type'      => 'text',
					'label'     => 'Not an option',
					'is_option' => false,
				),
				array(
					'id'   => 'um_search_test_no_label',
					'type' => 'text',
				),
			),
		);

		return $settings;
	}

	/**
	 * The index entry of an option.
	 *
	 * @param string $id Option key.
	 *
	 * @return array|null
	 */
	private function find_option( $id ) {
		foreach ( UM()->admin_settings()->get_search_index() as $entry ) {
			if ( $id === $entry['id'] ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * URL of the test extension section. Its slug may have been changed to '' (first extension section),
	 * see `Admin_Settings::sorting_licenses_options()`.
	 *
	 * @return string
	 */
	private function test_section_url() {
		$args = array(
			'page' => 'um_options',
			'tab'  => 'extensions',
		);
		foreach ( UM()->admin_settings()->settings_structure['extensions']['sections'] as $slug => $section ) {
			if ( self::SECTION_TITLE === $section['title'] && '' !== $slug ) {
				$args['section'] = $slug;
			}
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	public function test_core_option_has_its_screen_and_location() {
		$entry = $this->find_option( 'register_role' );

		$this->assertNotNull( $entry, 'register_role is not in the index.' );
		$this->assertSame( 'option', $entry['kind'] );
		$this->assertSame( 'Registration Default Role', $entry['label'] );
		// General > Users > Users: the form section title that repeats the section's is dropped.
		$this->assertSame( array( 'General', 'Users' ), $entry['path'] );
		$this->assertSame(
			add_query_arg(
				array(
					'page'    => 'um_options',
					'section' => 'users',
				),
				admin_url( 'admin.php' )
			),
			$entry['url']
		);
	}

	public function test_conditional_core_option_knows_the_option_it_depends_on() {
		$entry = $this->find_option( 'use_um_gravatar_default_builtin_image' );

		$this->assertNotNull( $entry );
		$this->assertSame( 'use_gravatars', $entry['cond'] );
	}

	public function test_extension_option_is_plain_text_with_choices_and_keywords() {
		$entry = $this->find_option( 'um_search_test_select' );

		$this->assertNotNull( $entry );
		$this->assertSame( 'option', $entry['kind'] );
		$this->assertSame( 'Colour & size', $entry['label'] );
		$this->assertSame( 'Pick a colour for the profile.', $entry['desc'] );
		$this->assertSame( 'Crimson red Ocean blue palette theme', $entry['terms'] );
		$this->assertSame( array( 'Extensions', self::SECTION_TITLE ), $entry['path'] );
		$this->assertSame( $this->test_section_url(), $entry['url'] );
		$this->assertSame( '', $entry['cond'] );
	}

	public function test_extension_section_is_in_the_index() {
		$sections = wp_list_filter(
			UM()->admin_settings()->get_search_index(),
			array(
				'kind'  => 'section',
				'label' => self::SECTION_TITLE,
			)
		);

		$this->assertCount( 1, $sections );
		$section = reset( $sections );
		$this->assertSame( array( 'Extensions' ), $section['path'] );
		$this->assertSame( $this->test_section_url(), $section['url'] );
	}

	public function test_checkbox_without_label_is_named_by_its_checkbox_label() {
		$entry = $this->find_option( 'um_search_test_checkbox' );

		$this->assertNotNull( $entry );
		$this->assertSame( 'Enable the test feature', $entry['label'] );
		$this->assertSame( '', $entry['terms'] );
	}

	/**
	 * @dataProvider data_condition
	 *
	 * @param string $id            Option key.
	 * @param string $expected_cond Expected `cond`.
	 */
	public function test_condition_is_kept_only_for_a_single_option( $id, $expected_cond ) {
		$entry = $this->find_option( $id );

		$this->assertNotNull( $entry );
		$this->assertSame( $expected_cond, $entry['cond'] );
	}

	public function data_condition() {
		return array(
			'depends on one option'         => array( 'um_search_test_child', 'um_search_test_select' ),
			'depends on one of two options' => array( 'um_search_test_multi_condition', '' ),
		);
	}

	public function test_choices_of_a_long_list_are_not_indexed() {
		$entry = $this->find_option( 'um_search_test_long_list' );

		$this->assertNotNull( $entry );
		$this->assertSame( '', $entry['terms'] );
	}

	/**
	 * @dataProvider data_skipped_fields
	 *
	 * @param string $id Option key.
	 */
	public function test_field_is_skipped( $id ) {
		$this->assertNull( $this->find_option( $id ) );
	}

	public function data_skipped_fields() {
		return array(
			'hidden field'      => array( 'um_search_test_hidden' ),
			'not an option'     => array( 'um_search_test_not_option' ),
			'without a name'    => array( 'um_search_test_no_label' ),
			'hidden core field' => array( 'pages_settings' ),
		);
	}

	public function test_email_notifications_link_to_their_screen() {
		$emails = wp_list_filter(
			UM()->admin_settings()->get_search_index(),
			array(
				'kind'  => 'email',
				'label' => UM()->config()->email_notifications['welcome_email']['title'],
			)
		);

		$this->assertCount( 1, $emails );
		$email = reset( $emails );
		$this->assertSame( array( 'Emails' ), $email['path'] );
		$this->assertSame(
			add_query_arg(
				array(
					'page'  => 'um_options',
					'tab'   => 'email',
					'email' => 'welcome_email',
				),
				admin_url( 'admin.php' )
			),
			$email['url']
		);
	}

	public function test_tab_that_links_to_another_screen_keeps_its_link() {
		$tabs = wp_list_filter(
			UM()->admin_settings()->get_search_index(),
			array(
				'kind'  => 'tab',
				'label' => 'System info',
			)
		);

		$this->assertCount( 1, $tabs );
		$tab = reset( $tabs );
		$this->assertSame( add_query_arg( array( 'tab' => 'debug' ), admin_url( 'site-health.php' ) ), $tab['url'] );
	}

	public function test_index_can_be_filtered() {
		add_filter(
			'um_settings_search_index',
			function ( $index ) {
				foreach ( $index as $i => $entry ) {
					if ( 'um_search_test_select' === $entry['id'] ) {
						$index[ $i ]['terms'] .= ' extra';
					}
				}
				return $index;
			}
		);

		$this->assertStringEndsWith( ' extra', $this->find_option( 'um_search_test_select' )['terms'] );
	}

	public function test_settings_row_has_the_option_key() {
		$html = UM()->admin_forms_settings(
			array(
				'class'     => 'um_options-search-test',
				'prefix_id' => 'um_options',
				'fields'    => array(
					array(
						'id'    => 'um_search_test_row',
						'type'  => 'text',
						'label' => 'Row',
					),
				),
			)
		)->render_form( false );

		$this->assertStringContainsString( 'data-line_id="um_search_test_row"', $html );
	}
}
