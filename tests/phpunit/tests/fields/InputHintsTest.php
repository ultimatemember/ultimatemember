<?php
/**
 * Input hints on form fields: `autocomplete`, `inputmode`, `autocapitalize` and `spellcheck`, so phones show the
 * matching keyboard and browsers and password managers can fill in and save logins.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Fields_InputHintsTest
 *
 * @group fields
 */
class UM_Fields_InputHintsTest extends UM_UnitTestCase {

	const PASSWORD = 'Corr3ct-Horse!';

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'user' );
		$this->create_core_page( 'login' );
		$this->create_core_page( 'register' );
	}

	public function tear_down() {
		$this->reset_account_state();
		parent::tear_down();
	}

	/**
	 * `UM()->account()` caches rendered tabs and displayed fields in memory.
	 */
	private function reset_account_state() {
		$account                   = UM()->account();
		$account->tab_output       = array();
		$account->displayed_fields = array();
		$account->current_tab      = 'general';
		$account->tabs             = null;

		$exist = new ReflectionProperty( $account, 'account_exist' );
		if ( PHP_VERSION_ID < 80100 ) {
			$exist->setAccessible( true );
		}
		$exist->setValue( $account, array() );
	}

	/**
	 * @param string $html HTML.
	 * @param string $name Input name without the `-{form_id}` suffix.
	 *
	 * @return string The `<input>` tag.
	 */
	private function input_tag( $html, $name ) {
		$found = preg_match( '/<input\b[^>]*\sname="' . preg_quote( $name, '/' ) . '(?:-\d+)?"[^>]*>/', $html, $m );
		$this->assertSame( 1, $found, "Input {$name} not rendered." );
		return $m[0];
	}

	/**
	 * @param string $html HTML.
	 * @param string $id   Input ID.
	 *
	 * @return string[] Every `<input>` tag with this ID.
	 */
	private function input_tags_by_id( $html, $id ) {
		preg_match_all( '/<input\b[^>]*\sid="' . preg_quote( $id, '/' ) . '"[^>]*>/', $html, $m );
		$this->assertNotEmpty( $m[0], "Input #{$id} not rendered." );
		return $m[0];
	}

	/**
	 * @param array  $expected Attribute values by attribute name.
	 * @param string $tag      `<input>` tag.
	 */
	private function assert_attributes( array $expected, $tag ) {
		foreach ( $expected as $attribute => $value ) {
			$this->assertMatchesRegularExpression( '/\s' . $attribute . '="' . preg_quote( $value, '/' ) . '"/', $tag, "{$attribute}=\"{$value}\" expected in {$tag}" );
		}
	}

	/**
	 * @param string[] $attributes Attribute names.
	 * @param string   $tag        `<input>` tag.
	 */
	private function assert_no_attributes( array $attributes, $tag ) {
		foreach ( $attributes as $attribute ) {
			$this->assertDoesNotMatchRegularExpression( '/\s' . $attribute . '=/', $tag, "No {$attribute} expected in {$tag}" );
		}
	}

	/**
	 * @dataProvider data_toggle_password
	 *
	 * @param bool $toggle_password Setting "Toggle Password Visibility".
	 */
	public function test_login_form_marks_the_username_and_the_current_password( $toggle_password ) {
		UM()->options()->update( 'toggle_password', $toggle_password );
		$_SERVER['REQUEST_URI'] = '/login/';
		$form_id                = $this->create_um_form( 'login' );

		$html = do_shortcode( '[ultimatemember form_id="' . $form_id . '"]' );
		$this->assertSame( $toggle_password, (bool) substr_count( $html, 'um-toggle-password' ), 'Precondition: the password markup matches the setting.' );

		$this->assert_attributes(
			array(
				'type'           => 'text',
				'autocomplete'   => 'username',
				'autocapitalize' => 'off',
				'spellcheck'     => 'false',
			),
			$this->input_tag( $html, 'username' )
		);
		$this->assert_attributes(
			array(
				'type'         => 'password',
				'autocomplete' => 'current-password',
				'spellcheck'   => 'false',
			),
			$this->input_tag( $html, 'user_password' )
		);
		$this->assertStringNotContainsString( 'confirm_user_password', $html, 'The login form has no password confirmation.' );
	}

	public function test_registration_form_marks_the_new_account_fields() {
		$_SERVER['REQUEST_URI'] = '/register/';
		$form_id                = $this->create_um_form( 'register' );

		$html = do_shortcode( '[ultimatemember form_id="' . $form_id . '"]' );

		$this->assert_attributes(
			array(
				'autocomplete'   => 'username',
				'autocapitalize' => 'off',
			),
			$this->input_tag( $html, 'user_login' )
		);
		$email = $this->input_tag( $html, 'user_email' );
		$this->assert_attributes(
			array(
				'type'           => 'text', // Not `email`: keeps theme CSS for text inputs and UM's own validation messages.
				'autocomplete'   => 'email',
				'inputmode'      => 'email',
				'autocapitalize' => 'off',
				'spellcheck'     => 'false',
			),
			$email
		);
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'user_password' ) );
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'confirm_user_password' ) );
		$this->assert_attributes( array( 'autocomplete' => 'given-name' ), $this->input_tag( $html, 'first_name' ) );
		$this->assert_attributes( array( 'autocomplete' => 'family-name' ), $this->input_tag( $html, 'last_name' ) );
		$this->assert_no_attributes( array( 'autocapitalize', 'inputmode' ), $this->input_tag( $html, 'first_name' ) );
	}

	/**
	 * @dataProvider data_toggle_password
	 *
	 * @param bool $toggle_password Setting "Toggle Password Visibility".
	 */
	public function test_account_page_marks_the_current_and_the_new_password( $toggle_password ) {
		UM()->options()->update( 'toggle_password', $toggle_password );
		$account_page_id = $this->create_core_page( 'account' );
		$this->set_current_page( $account_page_id );
		UM()->options()->update( 'account_email', true );

		$user_id = self::factory()->user->create(
			array(
				'user_email' => 'member@example.org',
				'user_pass'  => self::PASSWORD,
				'role'       => 'subscriber',
			)
		);
		UM()->common()->users()->set_status( $user_id, 'approved' );
		$this->reset_account_state();
		$this->act_as( $user_id );

		$html = do_shortcode( '[ultimatemember_account]' );
		$this->assertSame( $toggle_password, (bool) substr_count( $html, 'um-toggle-password' ), 'Precondition: the password markup matches the setting.' );

		$this->assert_attributes( array( 'autocomplete' => 'email' ), $this->input_tag( $html, 'user_email' ) );
		$this->assert_attributes( array( 'autocomplete' => 'current-password' ), $this->input_tag( $html, 'current_user_password' ) );
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'user_password' ) );
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'confirm_user_password' ) );
		// Delete account tab.
		$this->assert_attributes(
			array(
				'autocomplete' => 'current-password',
				'spellcheck'   => 'false',
			),
			$this->input_tag( $html, 'single_user_password' )
		);
	}

	/**
	 * @dataProvider data_toggle_password
	 *
	 * @param bool $toggle_password Setting "Toggle Password Visibility".
	 */
	public function test_export_and_erase_data_ask_for_the_current_password( $toggle_password ) {
		UM()->options()->update( 'toggle_password', $toggle_password );
		$this->act_as( self::factory()->user->create() );

		ob_start();
		um_after_account_privacy( array() );
		$html = ob_get_clean();

		foreach ( array( 'um-export-data', 'um-erase-data' ) as $id ) {
			foreach ( $this->input_tags_by_id( $html, $id ) as $tag ) {
				$this->assert_attributes(
					array(
						'type'         => 'password',
						'autocomplete' => 'current-password',
						'spellcheck'   => 'false',
					),
					$tag
				);
			}
		}
	}

	/**
	 * @return array
	 */
	public function data_toggle_password() {
		return array(
			'show-password toggle off' => array( false ),
			'show-password toggle on'  => array( true ),
		);
	}

	public function test_password_reset_request_marks_the_username() {
		$this->create_core_page( 'password-reset' );

		$html = UM()->password()->ultimatemember_password();

		$this->assert_attributes(
			array(
				'autocomplete'   => 'username',
				'autocapitalize' => 'off',
			),
			$this->input_tag( $html, 'username_b' )
		);
	}

	public function test_change_password_form_marks_the_new_password() {
		$page_id = $this->create_core_page( 'password-reset' );
		$user    = get_userdata( self::factory()->user->create( array( 'user_login' => 'resetter' ) ) );
		$key     = get_password_reset_key( $user );

		$this->go_to( get_permalink( $page_id ) );
		$query                                   = array( 'act' => 'reset_password' );
		$_GET                                    = $query;
		$_REQUEST                                = $query;
		$_SERVER['REQUEST_URI']                  = add_query_arg( $query, '/password-reset/' );
		$_COOKIE[ 'wp-resetpass-' . COOKIEHASH ] = 'resetter:' . $key;

		UM()->password()->set_password_mode();
		$html = UM()->password()->ultimatemember_password();

		$this->assertStringContainsString( 'name="_um_password_change"', $html, 'Precondition: the Change Password form is shown.' );
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'user_password' ) );
		$this->assert_attributes( array( 'autocomplete' => 'new-password' ), $this->input_tag( $html, 'confirm_user_password' ) );
	}

	/**
	 * @dataProvider data_field_hints
	 *
	 * @param string   $key      Field key.
	 * @param array    $data     Field data; empty for a predefined field as it is.
	 * @param array    $expected Expected attribute values by attribute name.
	 * @param string[] $absent   Attributes that must not be present.
	 */
	public function test_field_hints( $key, array $data, array $expected, array $absent ) {
		UM()->fields()->set_mode = 'register';

		$tag = $this->input_tag( UM()->fields()->edit_field( $key, $data ), $key );

		$this->assert_attributes( $expected, $tag );
		$this->assert_no_attributes( $absent, $tag );
	}

	/**
	 * @param string $metakey Meta key.
	 * @param string $type    Field type.
	 * @param array  $extra   More field settings.
	 *
	 * @return array Custom field data the way the form builder saves it.
	 */
	private static function custom_field( $metakey, $type, array $extra = array() ) {
		return array_merge(
			array(
				'type'     => $type,
				'metakey'  => $metakey,
				'label'    => 'Custom',
				'public'   => 1,
				'editable' => 1,
				'classes'  => '',
			),
			$extra
		);
	}

	/**
	 * @return array
	 */
	public function data_field_hints() {
		return array(
			'phone number'                                 => array(
				'phone_number',
				array(),
				array(
					'autocomplete' => 'tel',
					'inputmode'    => 'tel',
				),
				array(),
			),
			'mobile number'                                => array(
				'mobile_number',
				array(),
				array(
					'autocomplete' => 'tel',
					'inputmode'    => 'tel',
				),
				array(),
			),
			'custom phone field: phone keyboard only'      => array(
				'um_test_work_phone',
				self::custom_field( 'um_test_work_phone', 'tel' ),
				array(
					'autocomplete' => 'off',
					'inputmode'    => 'tel',
				),
				array(),
			),
			'WhatsApp number (phone validation)'           => array(
				'whatsapp',
				array(),
				array(
					'autocomplete' => 'off',
					'inputmode'    => 'tel',
				),
				array(),
			),
			'custom email field: email keyboard only'      => array(
				'um_test_contact_email',
				self::custom_field( 'um_test_contact_email', 'text', array( 'validate' => 'email' ) ),
				array(
					'type'           => 'text',
					'autocomplete'   => 'off',
					'inputmode'      => 'email',
					'autocapitalize' => 'off',
					'spellcheck'     => 'false',
				),
				array(),
			),
			'secondary email: not filled with the main email' => array(
				'secondary_user_email',
				array(),
				array(
					'autocomplete' => 'off',
					'inputmode'    => 'email',
				),
				array(),
			),
			'main email stored with the old "off" default' => array(
				'user_email',
				array( 'autocomplete' => 'off' ),
				array(
					'autocomplete' => 'email',
					'inputmode'    => 'email',
				),
				array(),
			),
			'nickname'                                     => array(
				'nickname',
				array(),
				array( 'autocomplete' => 'nickname' ),
				array( 'inputmode' ),
			),
			'website URL'                                  => array(
				'user_url',
				array(),
				array(
					'autocomplete'   => 'url',
					'inputmode'      => 'url',
					'autocapitalize' => 'off',
				),
				array(),
			),
			'custom URL field: URL keyboard only'          => array(
				'um_test_portfolio',
				self::custom_field( 'um_test_portfolio', 'url', array( 'validate' => 'url' ) ),
				array(
					'inputmode'      => 'url',
					'autocapitalize' => 'off',
				),
				array( 'autocomplete' ),
			),
			'custom text field: unchanged'                 => array(
				'um_test_company',
				self::custom_field( 'um_test_company', 'text' ),
				array( 'autocomplete' => 'off' ),
				array( 'inputmode', 'autocapitalize', 'spellcheck' ),
			),
			'custom text field with its own autocomplete'  => array(
				'um_test_company',
				self::custom_field( 'um_test_company', 'text', array( 'autocomplete' => 'organization' ) ),
				array( 'autocomplete' => 'organization' ),
				array(),
			),
		);
	}

	public function test_hints_are_filterable_and_escaped() {
		UM()->fields()->set_mode = 'register';
		$filter                  = static function ( $hints, $key ) {
			if ( 'um_test_code' === $key ) {
				$hints['autocomplete'] = 'one-time-code" onfocus="alert(1)';
				$hints['inputmode']    = 'numeric';
			}
			return $hints;
		};
		add_filter( 'um_field_input_hints', $filter, 10, 2 );

		$tag = $this->input_tag( UM()->fields()->edit_field( 'um_test_code', self::custom_field( 'um_test_code', 'text' ) ), 'um_test_code' );

		remove_filter( 'um_field_input_hints', $filter, 10 );

		$this->assertStringNotContainsString( 'onfocus="alert', $tag );
		$this->assert_attributes(
			array(
				'autocomplete' => esc_attr( 'one-time-code" onfocus="alert(1)' ),
				'inputmode'    => 'numeric',
			),
			$tag
		);
	}
}
