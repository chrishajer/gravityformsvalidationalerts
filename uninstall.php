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

foreach ( array( 'email', 'webhook' ) as $channel ) {
	delete_option( Throttle::rate_limit_option( $channel ) );
	delete_option( Throttle::immediate_budget_option( $channel ) );
	delete_option( Throttle::digest_queue_option( $channel ) );
}

wp_clear_scheduled_hook( Throttle::EMAIL_CRON_HOOK );
wp_clear_scheduled_hook( Throttle::WEBHOOK_CRON_HOOK );

// wp_clear_scheduled_hook() with no $args only matches events scheduled with an empty
// args array; every real webhook-send/retry event carries args, so it would never
// actually clear anything here. wp_unschedule_hook() clears all events regardless of args.
wp_unschedule_hook( Throttle::WEBHOOK_SEND_HOOK );

// Mirrors what GFAddOn::uninstall_addon() removes when reached via the add-on's own
// "Uninstall" link, so a native Plugins → Delete doesn't leave global settings behind.
delete_option( 'gravityformsaddon_gravityformsvalidationalerts_settings' );
delete_option( 'gravityformsaddon_gravityformsvalidationalerts_version' );
