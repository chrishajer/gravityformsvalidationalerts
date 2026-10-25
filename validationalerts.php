<?php
/**
 * Plugin Name: Gravity Forms Validation Alerts Add-On
 * Plugin URI: https://labs.gravity.com/validation-alerts
 * Description: Sends email and/or webhook alerts when form submissions fail Gravity Forms validation.
 * Version: 0.1.2-alpha.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: gravityforms
 * Author: Gravity Forms
 * Author URI: https://gravityforms.com
 * License: GPL-3.0+
 * Text Domain: gravityformsvalidationalerts
 * Domain Path: /languages
 *
 * ------------------------------------------------------------------------
 * Copyright 2026 Rocketgenius Inc.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see http://www.gnu.org/licenses.
 */

defined( 'ABSPATH' ) || die();

use Gravity_Forms\Gravity_Forms_Validation_Alerts\GF_Validation_Alerts;

define( 'GF_VALIDATION_ALERTS_VERSION', '0.1.2-alpha.1' );
define( 'GF_VALIDATION_ALERTS_MIN_GF_VERSION', '2.9' );

add_action( 'gform_loaded', array( 'GF_Validation_Alerts_Bootstrap', 'load_addon' ), 5 );

/**
 * Loads the Gravity Forms Validation Alerts Add-On.
 *
 * @since 1.0.0
 */
class GF_Validation_Alerts_Bootstrap {

	/**
	 * Loads the required files and registers the add-on.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function load_addon() {
		if ( ! method_exists( 'GFForms', 'include_addon_framework' ) ) {
			return;
		}

		require_once plugin_dir_path( __FILE__ ) . '/class-gf-validationalerts.php';

		\GFAddOn::register( 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\GF_Validation_Alerts' );
	}
}

/**
 * Returns an instance of the GF_Validation_Alerts class.
 *
 * @since 1.0.0
 *
 * @return GF_Validation_Alerts|false
 */
function gf_validationalerts() {
	return class_exists( 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\GF_Validation_Alerts' ) ? GF_Validation_Alerts::get_instance() : false;
}
