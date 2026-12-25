<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function um_country_name_replacements2150() {
	// Old country names are kept here to update the data saved before the official renames.
	return array(
		'Turkey'                                     => 'Türkiye',
		'Macedonia, the former Yugoslav Republic of' => 'North Macedonia',
	);
}


function um_country_name_replace_value2150( $value, $replacements, &$changed ) {
	if ( is_array( $value ) ) {
		$new_value = array();
		foreach ( $value as $key => $item ) {
			$item = um_country_name_replace_value2150( $item, $replacements, $changed );

			// Select option values can be stored as array keys when the options pair mode is enabled.
			// If both names already exist, keep both keys and values to avoid data loss; the existing
			// replacement key remains authoritative while the stale key is left for manual cleanup.
			if ( is_string( $key ) && isset( $replacements[ $key ] )
				&& ! array_key_exists( $replacements[ $key ], $value )
				&& ! array_key_exists( $replacements[ $key ], $new_value ) ) {
				$changed                            = true;
				$new_value[ $replacements[ $key ] ] = $item;
			} else {
				$new_value[ $key ] = $item;
			}
		}
		return $new_value;
	}

	if ( is_string( $value ) && isset( $replacements[ $value ] ) ) {
		$changed = true;
		return $replacements[ $value ];
	}

	return $value;
}


function um_country_field_replace_names2150( &$field, $replacements ) {
	$changed = false;

	$choice_types    = array( 'select', 'multiselect', 'radio', 'checkbox' );
	$is_choice_field = ! empty( $field['type'] ) && in_array( $field['type'], $choice_types, true );

	// Only the config keys that can hold a selectable country value are walked here, so
	// labels, placeholders and other display text are never rewritten. options/default are
	// only meaningful as selectable values on choice-type fields.
	if ( $is_choice_field ) {
		if ( array_key_exists( 'options', $field ) ) {
			$field['options'] = um_country_name_replace_value2150( $field['options'], $replacements, $changed );
		}

		if ( array_key_exists( 'default', $field ) ) {
			$field['default'] = um_country_name_replace_value2150( $field['default'], $replacements, $changed );
		}
	}

	$conditional_value_keys = array( 'conditional_value', 'conditional_value1', 'conditional_value2', 'conditional_value3', 'conditional_value4' );
	foreach ( $conditional_value_keys as $conditional_value_key ) {
		if ( array_key_exists( $conditional_value_key, $field ) ) {
			$field[ $conditional_value_key ] = um_country_name_replace_value2150( $field[ $conditional_value_key ], $replacements, $changed );
		}
	}

	// Conditional logic can be set on any field that references the country field's answer
	// (e.g. a text field shown only when country = Turkey), so this is intentionally not
	// limited to choice-type fields the way options/default are above.
	if ( ! empty( $field['conditions'] ) && is_array( $field['conditions'] ) ) {
		foreach ( $field['conditions'] as $condition_key => $condition ) {
			if ( is_array( $condition ) && array_key_exists( 3, $condition ) ) {
				$field['conditions'][ $condition_key ][3] = um_country_name_replace_value2150( $condition[3], $replacements, $changed );
			}
		}
	}

	return $changed;
}


function um_country_fields_replace_names2150( &$fields, $replacements ) {
	$metakeys = array();

	if ( empty( $fields ) || ! is_array( $fields ) ) {
		return $metakeys;
	}

	foreach ( $fields as $key => &$field ) {
		if ( ! is_array( $field ) || empty( $field['metakey'] ) ) {
			continue;
		}

		$changed = um_country_field_replace_names2150( $field, $replacements );

		// custom_dropdown_options_source is a generic callback setting that can power any dynamic
		// select/multiselect, so it does not identify country fields. Callback-driven fields also
		// skip the strict option-match validation (um_profile_field_filter_xss_validation), so their
		// saved values are not blanked after the official renames and do not need rewriting here.
		// Only fields that matched an old name in their stored config are queued for usermeta.
		if ( $changed ) {
			$metakeys[] = $field['metakey'];
		}
	}
	unset( $field );

	return $metakeys;
}


function um_upgrade_country_fields2150() {
	check_ajax_referer( 'um_run_package_2.15.0' );

	um_maybe_unset_time_limit();

	$replacements = um_country_name_replacements2150();

	// The predefined country field keeps user metadata even when form options are not persisted.
	$fields_for_upgrade = array( 'country' );

	$forms_query = new WP_Query;
	$forms = $forms_query->query( array(
		'post_type'      => 'um_form',
		'posts_per_page' => -1,
		'post_status'    => 'any',
		'no_found_rows'  => true,
		'fields'         => 'ids',
	) );

	foreach ( $forms as $form_id ) {
		$forms_fields = get_post_meta( $form_id, '_um_custom_fields', true );

		$changed_metakeys = um_country_fields_replace_names2150( $forms_fields, $replacements );
		if ( ! empty( $changed_metakeys ) ) {
			update_post_meta( $form_id, '_um_custom_fields', $forms_fields );
			$fields_for_upgrade = array_merge( $fields_for_upgrade, $changed_metakeys );
		}
	}

	$custom_fields = get_option( 'um_fields', array() );

	$changed_metakeys = um_country_fields_replace_names2150( $custom_fields, $replacements );
	if ( ! empty( $changed_metakeys ) ) {
		update_option( 'um_fields', $custom_fields );
		$fields_for_upgrade = array_merge( $fields_for_upgrade, $changed_metakeys );
	}

	// Update the default filters of member directories limited by the old country names.
	$directories_query = new WP_Query;
	$directories = $directories_query->query( array(
		'post_type'      => 'um_directory',
		'posts_per_page' => -1,
		'post_status'    => 'any',
		'no_found_rows'  => true,
		'fields'         => 'ids',
	) );

	foreach ( $directories as $directory_id ) {
		$search_filters = get_post_meta( $directory_id, '_um_search_filters', true );
		if ( empty( $search_filters ) || ! is_array( $search_filters ) ) {
			continue;
		}

		$changed        = false;
		$search_filters = um_country_name_replace_value2150( $search_filters, $replacements, $changed );
		if ( $changed ) {
			update_post_meta( $directory_id, '_um_search_filters', $search_filters );
		}
	}

	$fields_for_upgrade = array_values( array_unique( $fields_for_upgrade ) );

	update_option( 'um_upgrade_2150_country_fields_for_upgrade', $fields_for_upgrade );

	wp_send_json_success( array( 'message' => __( 'Country fields have been updated successfully', 'ultimate-member' ), 'count' => count( $fields_for_upgrade ) ) );
}


function um_upgrade_usermeta_count2150() {
	check_ajax_referer( 'um_run_package_2.15.0' );

	um_maybe_unset_time_limit();

	$fields_for_upgrade = get_option( 'um_upgrade_2150_country_fields_for_upgrade', array() );
	if ( ! is_array( $fields_for_upgrade ) ) {
		$fields_for_upgrade = array();
	}

	$meta_keys     = array_merge( $fields_for_upgrade, array( 'submitted' ) );
	$placeholders  = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );

	global $wpdb;

	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*)
			FROM {$wpdb->usermeta}
			WHERE meta_key IN ( $placeholders )",
			$meta_keys
		)
	);

	wp_send_json_success( array( 'count' => $count ) );
}


function um_upgrade_usermeta_part2150() {
	check_ajax_referer( 'um_run_package_2.15.0' );

	um_maybe_unset_time_limit();

	if ( empty( $_POST['page'] ) ) {
		wp_send_json_error( __( 'Wrong data', 'ultimate-member' ) );
	}

	$fields_for_upgrade = get_option( 'um_upgrade_2150_country_fields_for_upgrade', array() );
	if ( empty( $fields_for_upgrade ) || ! is_array( $fields_for_upgrade ) ) {
		wp_send_json_success( array( 'message' => __( 'Database has been updated successfully', 'ultimate-member' ) ) );
	}

	$replacements = um_country_name_replacements2150();

	$per_page = 100;

	$meta_keys    = array_merge( $fields_for_upgrade, array( 'submitted' ) );
	$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );

	global $wpdb;

	$usermetas = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT umeta_id,
				  user_id,
				  meta_key,
				  meta_value
			FROM {$wpdb->usermeta}
			WHERE meta_key IN ( $placeholders )
			ORDER BY umeta_id
			LIMIT %d, %d",
			array_merge( $meta_keys, array(
				( absint( $_POST['page'] ) - 1 ) * $per_page,
				$per_page,
			) )
		),
		ARRAY_A
	);

	if ( ! empty( $usermetas ) ) {
		foreach ( $usermetas as $usermeta ) {
			$updated_meta = null;

			if ( 'submitted' === $usermeta['meta_key'] ) {
				$unserialized_meta = um_maybe_unserialize( $usermeta['meta_value'] );
				if ( is_array( $unserialized_meta ) ) {
					$meta_changed = false;
					foreach ( $fields_for_upgrade as $field_metakey ) {
						if ( ! isset( $unserialized_meta[ $field_metakey ] ) ) {
							continue;
						}
						$unserialized_meta[ $field_metakey ] = um_country_name_replace_value2150( $unserialized_meta[ $field_metakey ], $replacements, $meta_changed );
					}
					if ( $meta_changed ) {
						$updated_meta = $unserialized_meta;
					}
				}
			} else {
				$unserialized_meta = um_maybe_unserialize( $usermeta['meta_value'] );
				$meta_changed      = false;
				$new_value         = um_country_name_replace_value2150( $unserialized_meta, $replacements, $meta_changed );
				if ( $meta_changed ) {
					$updated_meta = $new_value;
				}
			}

			if ( isset( $updated_meta ) ) {
				update_metadata_by_mid( 'user', absint( $usermeta['umeta_id'] ), $updated_meta, $usermeta['meta_key'] );
				delete_option( "um_cache_userdata_{$usermeta['user_id']}" );
			}
		}
	}

	$from = ( absint( $_POST['page'] ) * $per_page ) - $per_page + 1;
	$to   = absint( $_POST['page'] ) * $per_page;

	// translators: %1$s is a from; %2$s is a to.
	wp_send_json_success( array( 'message' => sprintf( __( 'Metadata from %1$s to %2$s were upgraded successfully...', 'ultimate-member' ), $from, $to ) ) );
}


function um_upgrade_update_options2150() {
	check_ajax_referer( 'um_run_package_2.15.0' );

	um_maybe_unset_time_limit();

	// delete temporarily option for fields upgrade
	delete_option( 'um_upgrade_2150_country_fields_for_upgrade' );

	update_option( 'um_last_version_upgrade', '2.15.0' );

	wp_send_json_success( array( 'message' => __( 'Database has been updated successfully', 'ultimate-member' ) ) );
}
