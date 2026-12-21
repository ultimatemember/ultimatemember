<?php
/**
 * Extension compatibility (2.15.0): extension versions that must not run with this core version are asked
 * to be updated.
 *
 * - ForumWP before 2.2.0 and JobBoardWP before 1.1.0 contain the integrations with other extensions, which were
 *   moved to these extensions (Real-time Notifications 2.4.0, Profile Completeness 2.4.0, Social Activity 2.5.0,
 *   Private Messages 2.5.0, User Bookmarks 2.2.0, Verified Users 2.3.0). Old ForumWP/JobBoardWP with the new
 *   extensions register the same features twice, new ForumWP/JobBoardWP with the old extensions silently lose
 *   them (e.g. the "complete profile to create ForumWP topics/replies" restriction of Profile Completeness, the
 *   JobBoardWP bookmarks button and the "only verified users can apply for jobs" restriction).
 * - Real-time Notifications before 2.4.0 store the profile photo URL from `get_avatar()`, which is a secure
 *   download link with a nonce since 2.15.0.
 * - bbPress before 2.2.0 use the legacy structure (`UM()->bbPress_API()`), while the bbPress integrations
 *   of Real-time Notifications, Social Activity, myCRED and Profile Completeness require the `UM_bbPress`
 *   class introduced in 2.2.0.
 * - Online before 2.3.0 use the legacy structure (`UM()->Online()->is_online()`, `UM()->Online()->common()`
 *   without `user()`), while the Online integrations of Messaging and Friends call
 *   `UM()->Online()->common()->user()` introduced in 2.3.0 when the `UM_Online` class exists.
 * - Private Messages before 2.5.0 and Friends before 2.4.0 rely on Online before 2.3.0 for the online
 *   status in conversations and the `[ultimatemember_friends_online]` shortcode (the hooks were removed
 *   from Online 2.3.0, the integrations were moved to these extensions).
 * - Terms & Conditions before 2.3.0 save the registration form settings without sanitizing (bypassing the
 *   `um_form_meta_map` filter) and output them unescaped; 2.3.0 is the version aligned with this core.
 * - reCAPTCHA before 2.4.0 use the legacy structure (`UM()->ReCAPTCHA()` without `common()`), while the
 *   reCAPTCHA integration of Private Messages 2.5.0 calls `UM()->ReCAPTCHA()->common()->um_forms()`
 *   introduced in 2.4.0 when the `UM_ReCAPTCHA` class exists.
 * - User Photos before 2.3.0 contain the Social Activity integration, which was moved to Social Activity 2.5.0.
 *   Old User Photos with the new Social Activity hook the same `um_user_photos_*` actions twice (duplicated
 *   activity posts for albums), new User Photos with the old Social Activity silently lose the album activity.
 * - User Notes before 1.2.0 use the legacy structure (`UM_Notes`, `UM()->Notes()`), while the User Notes
 *   integrations of Social Activity 2.5.0, Friends 2.4.0 and Followers 2.4.0 are loaded only when the
 *   `UM_User_Notes` class introduced in 1.2.0 exists. With User Notes 1.1.6 the friends/followers privacy
 *   filters are not hooked (notes visible to friends only become visible to everyone) and the "New note"
 *   activity posts silently stop (User Notes 1.1.6 requires the removed `UM_Activity_API` class).
 * - Followers before 2.4.0 use the legacy structure (`UM()->Followers_API()`), while the Followers integration
 *   of Groups calls `UM()->Followers()->common()->user()` (fatal error when inviting followers to a group), and
 *   the User Notes / User Photos privacy hooks of Followers 2.3.5 don't match User Notes 1.2.0 / User Photos 2.3.0.
 * - User Reviews before 2.3.0 use the legacy structure (`UM()->Reviews()->api()`) and render the review edit
 *   form with one global nonce, so any logged-in user can edit any review.
 * - Private Content before 2.2.0 use the legacy structure (`UM()->Private_Content()->shortcode()`) and loop
 *   endlessly on `[um_private_content for="user"]` for a user without a private content post.
 * - User Tags before 2.4.0, Notices before 2.2.0 and User Locations before 1.3.0 use the legacy structure
 *   (`includes/core/*`, the old extension upgrader without Action Scheduler) and were restructured without
 *   backward compatible wrappers; 2.4.0 / 2.2.0 / 1.3.0 are the versions aligned with this core (User Locations
 *   1.3.0 also checks the profile privacy for the member directory map data).
 * - Groups, MailChimp, myCRED, Social Login, Stripe, Zapier, Unsplash, WooCommerce and User Exporter require the
 *   versions released together with this core (Groups 2.7.0, MailChimp 2.8.0, myCRED 3.0.0, Social Login 2.7.2,
 *   Stripe 1.7.8, Zapier 1.2.9, Unsplash 2.2.0, WooCommerce 2.5.0, User Exporter 1.1.3), the same as all other
 *   extensions: every extension requires its latest version, audited for this release or not.
 * - Videos checks the `videos` key, which was missing: the extension refused to load with any version.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Core_ExtensionDependenciesTest
 *
 * @group core
 * @covers \um\Dependencies::compare_versions
 */
class UM_Core_ExtensionDependenciesTest extends UM_UnitTestCase {

	/**
	 * @dataProvider data_extension_versions
	 *
	 * @param string $ext_key     Extension key in `UM()->dependencies()->ext_required_version`.
	 * @param string $ext_title   Extension title.
	 * @param string $ext_version Extension version.
	 * @param bool   $is_outdated Whether the core asks to update the extension.
	 */
	public function test_extension_required_version( $ext_key, $ext_title, $ext_version, $is_outdated ) {
		$message = UM()->dependencies()->compare_versions( '2.15.0', $ext_version, $ext_key, $ext_title );

		if ( $is_outdated ) {
			$this->assertIsString( $message );
			$this->assertStringContainsString( 'does not work with extension', $message );
		} else {
			// The extension isn't installed in the tests environment, so only the "outdated" message is checked.
			$this->assertFalse( is_string( $message ) && false !== strpos( $message, 'does not work with extension' ) );
		}
	}

	/**
	 * @return array
	 */
	public function data_extension_versions() {
		$forumwp       = 'Ultimate Member - ForumWP';
		$jobboardwp    = 'Ultimate Member - JobBoardWP';
		$profilec      = 'Ultimate Member - Profile Completeness';
		$activity      = 'Ultimate Member - Social Activity';
		$bookmarks     = 'Ultimate Member - User Bookmarks';
		$verified      = 'Ultimate Member - Verified Users';
		$notifications = 'Ultimate Member - Real-time Notifications';
		$bbpress       = 'Ultimate Member - bbPress';
		$online        = 'Ultimate Member - Online';
		$messaging     = 'Ultimate Member - Private Messages';
		$friends       = 'Ultimate Member - Friends';
		$terms         = 'Ultimate Member - Terms & Conditions';
		$recaptcha     = 'Ultimate Member - reCAPTCHA';
		$photos        = 'Ultimate Member - User Photos';
		$notes         = 'Ultimate Member - User Notes';
		$followers     = 'Ultimate Member - Followers';
		$reviews       = 'Ultimate Member - User Reviews';
		$private       = 'Ultimate Member - Private Content';
		$tags          = 'Ultimate Member - User Tags';
		$notices       = 'Ultimate Member - Notices';
		$locations     = 'Ultimate Member - User Locations';
		$tabs          = 'Ultimate Member - Profile Tabs';
		$groups        = 'Ultimate Member - Groups';
		$mailchimp     = 'Ultimate Member - MailChimp';
		$mycred        = 'Ultimate Member - myCRED';
		$social_login  = 'Ultimate Member - Social Login';
		$stripe        = 'Ultimate Member - Stripe';
		$zapier        = 'Ultimate Member - Zapier';
		$unsplash      = 'Ultimate Member - Unsplash';
		$woocommerce   = 'Ultimate Member - WooCommerce';
		$exporter      = 'Ultimate Member - User Exporter';
		$videos        = 'Ultimate Member - Videos';

		return array(
			'forumwp 2.1.9 is outdated'         => array( 'forumwp', $forumwp, '2.1.9', true ),
			'forumwp 2.2.0 is compatible'       => array( 'forumwp', $forumwp, '2.2.0', false ),
			'jobboardwp 1.0.9 is outdated'      => array( 'jobboardwp', $jobboardwp, '1.0.9', true ),
			'jobboardwp 1.1.0 is compatible'    => array( 'jobboardwp', $jobboardwp, '1.1.0', false ),
			'profilec 2.3.2 is outdated'        => array( 'profile-completeness', $profilec, '2.3.2', true ),
			'profilec 2.4.0 is compatible'      => array( 'profile-completeness', $profilec, '2.4.0', false ),
			'activity 2.4.0 is outdated'        => array( 'social-activity', $activity, '2.4.0', true ),
			'activity 2.5.0 is compatible'      => array( 'social-activity', $activity, '2.5.0', false ),
			'bookmarks 2.1.6 is outdated'       => array( 'user-bookmarks', $bookmarks, '2.1.6', true ),
			'bookmarks 2.2.0 is compatible'     => array( 'user-bookmarks', $bookmarks, '2.2.0', false ),
			'verified 2.2.6 is outdated'        => array( 'verified-users', $verified, '2.2.6', true ),
			'verified 2.3.0 is compatible'      => array( 'verified-users', $verified, '2.3.0', false ),
			'notifications 2.3.8 is outdated'   => array( 'notifications', $notifications, '2.3.8', true ),
			'notifications 2.3.9 is outdated'   => array( 'notifications', $notifications, '2.3.9', true ),
			'notifications 2.4.0 is compatible' => array( 'notifications', $notifications, '2.4.0', false ),
			'notifications 2.4.1 is compatible' => array( 'notifications', $notifications, '2.4.1', false ),
			'bbpress 2.1.9 is outdated'         => array( 'bbpress', $bbpress, '2.1.9', true ),
			'bbpress 2.2.0 is compatible'       => array( 'bbpress', $bbpress, '2.2.0', false ),
			'bbpress 2.2.1 is compatible'       => array( 'bbpress', $bbpress, '2.2.1', false ),
			'online 2.2.2 is outdated'          => array( 'online', $online, '2.2.2', true ),
			'online 2.3.0 is compatible'        => array( 'online', $online, '2.3.0', false ),
			'online 2.3.1 is compatible'        => array( 'online', $online, '2.3.1', false ),
			'messaging 2.4.2 is outdated'       => array( 'messaging', $messaging, '2.4.2', true ),
			'messaging 2.5.0 is compatible'     => array( 'messaging', $messaging, '2.5.0', false ),
			'friends 2.3.4 is outdated'         => array( 'friends', $friends, '2.3.4', true ),
			'friends 2.4.0 is compatible'       => array( 'friends', $friends, '2.4.0', false ),
			'terms 2.2.0 is outdated'           => array( 'terms-conditions', $terms, '2.2.0', true ),
			'terms 2.3.0 is compatible'         => array( 'terms-conditions', $terms, '2.3.0', false ),
			'terms 2.3.1 is compatible'         => array( 'terms-conditions', $terms, '2.3.1', false ),
			'recaptcha 2.3.8 is outdated'       => array( 'recaptcha', $recaptcha, '2.3.8', true ),
			'recaptcha 2.4.0 is compatible'     => array( 'recaptcha', $recaptcha, '2.4.0', false ),
			'recaptcha 2.4.1 is compatible'     => array( 'recaptcha', $recaptcha, '2.4.1', false ),
			'photos 2.2.0 is outdated'          => array( 'user-photos', $photos, '2.2.0', true ),
			'photos 2.3.0 is compatible'        => array( 'user-photos', $photos, '2.3.0', false ),
			'photos 2.3.1 is compatible'        => array( 'user-photos', $photos, '2.3.1', false ),
			'notes 1.1.6 is outdated'           => array( 'user-notes', $notes, '1.1.6', true ),
			'notes 1.2.0 is compatible'         => array( 'user-notes', $notes, '1.2.0', false ),
			'notes 1.2.1 is compatible'         => array( 'user-notes', $notes, '1.2.1', false ),
			'followers 2.3.5 is outdated'       => array( 'followers', $followers, '2.3.5', true ),
			'followers 2.4.0 is compatible'     => array( 'followers', $followers, '2.4.0', false ),
			'followers 2.4.1 is compatible'     => array( 'followers', $followers, '2.4.1', false ),
			'reviews 2.2.8 is outdated'         => array( 'reviews', $reviews, '2.2.8', true ),
			'reviews 2.3.0 is compatible'       => array( 'reviews', $reviews, '2.3.0', false ),
			'reviews 2.3.1 is compatible'       => array( 'reviews', $reviews, '2.3.1', false ),
			'private 2.1.5 is outdated'         => array( 'private-content', $private, '2.1.5', true ),
			'private 2.2.0 is compatible'       => array( 'private-content', $private, '2.2.0', false ),
			'private 2.2.1 is compatible'       => array( 'private-content', $private, '2.2.1', false ),
			'tags 2.3.1 is outdated'            => array( 'user-tags', $tags, '2.3.1', true ),
			'tags 2.4.0 is compatible'          => array( 'user-tags', $tags, '2.4.0', false ),
			'tags 2.4.1 is compatible'          => array( 'user-tags', $tags, '2.4.1', false ),
			'notices 2.1.9 is outdated'         => array( 'notices', $notices, '2.1.9', true ),
			'notices 2.2.0 is compatible'       => array( 'notices', $notices, '2.2.0', false ),
			'notices 2.2.1 is compatible'       => array( 'notices', $notices, '2.2.1', false ),
			'locations 1.2.0 is outdated'       => array( 'user-locations', $locations, '1.2.0', true ),
			'locations 1.3.0 is compatible'     => array( 'user-locations', $locations, '1.3.0', false ),
			'locations 1.3.1 is compatible'     => array( 'user-locations', $locations, '1.3.1', false ),
			'tabs 1.1.3 is outdated'            => array( 'profile-tabs', $tabs, '1.1.3', true ),
			'tabs 1.2.0 is compatible'          => array( 'profile-tabs', $tabs, '1.2.0', false ),
			'tabs 1.2.1 is compatible'          => array( 'profile-tabs', $tabs, '1.2.1', false ),
			'groups 2.6.0 is outdated'          => array( 'groups', $groups, '2.6.0', true ),
			'groups 2.7.0 is compatible'        => array( 'groups', $groups, '2.7.0', false ),
			'mailchimp 2.7.1 is outdated'       => array( 'mailchimp', $mailchimp, '2.7.1', true ),
			'mailchimp 2.8.0 is compatible'     => array( 'mailchimp', $mailchimp, '2.8.0', false ),
			'mycred 2.2.9 is outdated'          => array( 'mycred', $mycred, '2.2.9', true ),
			'mycred 3.0.0 is compatible'        => array( 'mycred', $mycred, '3.0.0', false ),
			'social login 2.7.1 is outdated'    => array( 'social-login', $social_login, '2.7.1', true ),
			'social login 2.7.2 is compatible'  => array( 'social-login', $social_login, '2.7.2', false ),
			'stripe 1.7.7 is outdated'          => array( 'stripe', $stripe, '1.7.7', true ),
			'stripe 1.7.8 is compatible'        => array( 'stripe', $stripe, '1.7.8', false ),
			'zapier 1.2.2 is outdated'          => array( 'zapier', $zapier, '1.2.2', true ),
			'zapier 1.2.9 is compatible'        => array( 'zapier', $zapier, '1.2.9', false ),
			'unsplash 2.1.4 is outdated'        => array( 'unsplash', $unsplash, '2.1.4', true ),
			'unsplash 2.2.0 is compatible'      => array( 'unsplash', $unsplash, '2.2.0', false ),
			'woocommerce 2.4.4 is outdated'     => array( 'woocommerce', $woocommerce, '2.4.4', true ),
			'woocommerce 2.5.0 is compatible'   => array( 'woocommerce', $woocommerce, '2.5.0', false ),
			'exporter 1.1.2 is outdated'        => array( 'user-exporter', $exporter, '1.1.2', true ),
			'exporter 1.1.3 is compatible'      => array( 'user-exporter', $exporter, '1.1.3', false ),
			'videos 1.0.0 is compatible'        => array( 'videos', $videos, '1.0.0', false ),
		);
	}

	/**
	 * Every extension released together with this core requires its 2.15.0-aligned version (the latest one), so a
	 * required version can't be lowered or left behind by accident.
	 *
	 * @dataProvider data_release_versions
	 *
	 * @param string $ext_key  Extension key in `UM()->dependencies()->ext_required_version`.
	 * @param string $expected Extension version released together with this core.
	 */
	public function test_required_version_is_release_version( $ext_key, $expected ) {
		$this->assertArrayHasKey( $ext_key, UM()->dependencies()->ext_required_version );
		$this->assertSame( $expected, UM()->dependencies()->ext_required_version[ $ext_key ] );
	}

	/**
	 * @return array
	 */
	public function data_release_versions() {
		$versions = array(
			'bbpress'              => '2.2.0',
			'followers'            => '2.4.0',
			'forumwp'              => '2.2.0',
			'friends'              => '2.4.0',
			'groups'               => '2.7.0',
			'jobboardwp'           => '1.1.0',
			'mailchimp'            => '2.8.0',
			'messaging'            => '2.5.0',
			'mycred'               => '3.0.0',
			'notices'              => '2.2.0',
			'notifications'        => '2.4.0',
			'online'               => '2.3.0',
			'private-content'      => '2.2.0',
			'profile-completeness' => '2.4.0',
			'profile-tabs'         => '1.2.0',
			'recaptcha'            => '2.4.0',
			'reviews'              => '2.3.0',
			'social-activity'      => '2.5.0',
			'social-login'         => '2.7.2',
			'stripe'               => '1.7.8',
			'terms-conditions'     => '2.3.0',
			'unsplash'             => '2.2.0',
			'user-bookmarks'       => '2.2.0',
			'user-exporter'        => '1.1.3',
			'user-locations'       => '1.3.0',
			'user-notes'           => '1.2.0',
			'user-photos'          => '2.3.0',
			'user-tags'            => '2.4.0',
			'verified-users'       => '2.3.0',
			'videos'               => '1.0.0',
			'woocommerce'          => '2.5.0',
			'zapier'               => '1.2.9',
		);

		$data = array();
		foreach ( $versions as $ext_key => $version ) {
			$data[ "{$ext_key} {$version}" ] = array( $ext_key, $version );
		}
		return $data;
	}
}
