<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Update legacy string values for the Pages settings.
 */
function um_upgrade_update_settings_2140() {
	check_ajax_referer( 'um_run_package_2.14.0' );

	um_maybe_unset_time_limit();

	$options = get_option( 'um_options', array() );
	foreach ( UM()->config()->get_core_pages() as $slug => $page_id ) {
		$key = UM()->options()->get_predefined_page_option_key( $slug );
		if ( is_string( $options[ $key ] ) ) {
			$options[ $key ] = (int) $page_id;
		}
	}
	update_option( 'um_options', $options );

	// delete temporarily option for fields upgrade.
	update_option( 'um_last_version_upgrade', '2.14.0' );

	$responce = array(
		'message' => __( 'Settings has been updated successfully', 'ultimate-member' ),
	);

	wp_send_json_success( $responce );
}
