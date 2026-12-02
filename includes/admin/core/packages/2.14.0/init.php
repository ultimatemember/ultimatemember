<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<script type="text/javascript">
	jQuery( document ).ready( function() {

		um_add_upgrade_log( '<?php echo esc_js( __( 'Start settings upgrading...', 'ultimate-member' ) ); ?>' );

		jQuery.ajax({
			url: wp.ajax.settings.url,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'um_update_settings_2140',
				_wpnonce: um_inside_package_nonce
			},
			success: function( response ) {
				if ( typeof response.data !== 'undefined' ) {
					um_add_upgrade_log( response.data.message );
					um_run_upgrade();
				} else {
					um_wrong_ajax();
				}
			},
			error: function() {
				um_something_wrong();
			}
		});
	});
</script>
