<?php
/**
 * Uninstall handler for Gravity Forms Validation Alerts.
 *
 * Runs when the plugin is deleted from the WordPress admin (Plugins → Delete),
 * independent of the GFAddOn "Uninstall" link on the add-on's own settings page
 * (GF_Validation_Alerts::uninstall()). That link only runs if someone visits it
 * before deleting the plugin; WordPress's native delete path skips it entirely,
 * so this file has to perform the same cleanup on its own, without relying on
 * the main plugin file (and therefore the GFAddOn framework) having loaded.
 *
 * @package gravityformsvalidationalerts
 * @since   0.1.0-alpha.1
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die();
}

require_once __DIR__ . '/includes/class-throttle.php';

use Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle;

Throttle::purge_state();

// Mirrors what GFAddOn::uninstall_addon() removes when reached via the add-on's own
// "Uninstall" link, so a native Plugins → Delete doesn't leave global settings behind.
delete_option( 'gravityformsaddon_gravityformsvalidationalerts_settings' );
delete_option( 'gravityformsaddon_gravityformsvalidationalerts_app_settings' );
delete_option( 'gravityformsaddon_gravityformsvalidationalerts_version' );

// Also mirrors uninstall_addon()'s per-form cleanup: it strips this add-on's key out of
// every form's meta, not just the global options above. Guarded because Gravity Forms
// itself may already be gone (e.g. deleted before this add-on) by the time this runs.
if ( class_exists( 'GFFormsModel' ) && class_exists( 'GFFormDetail' ) ) {
	$form_ids = wp_list_pluck( GFFormsModel::get_forms(), 'id' );

	if ( ! empty( $form_ids ) ) {
		foreach ( GFFormsModel::get_form_meta_by_id( $form_ids ) as $form_meta ) {
			if ( isset( $form_meta['gravityformsvalidationalerts'] ) ) {
				unset( $form_meta['gravityformsvalidationalerts'] );
				GFFormDetail::save_form_info( $form_meta['id'], addslashes( wp_json_encode( $form_meta ) ) );
			}
		}
	}
}
