<?php
/**
 * Plugin Name:       CSP Pilot
 * Description:       Introduce a Content Security Policy step by step: guided rollout, built-in report endpoint, self-test for cache and CDN problems. Privacy-friendly, works on shared hosting.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Puschmann IT- und Websolutions
 * Author URI:        https://florian-puschmann.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       csp-pilot
 * Domain Path:       /languages
 *
 * @package CspPilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CSPP_VERSION', '1.0.0' );
define( 'CSPP_FILE', __FILE__ );
define( 'CSPP_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Autoloader: CspPilot\Policy_Builder => includes/class-policy-builder.php.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'CspPilot\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) );
		$file     = CSPP_DIR . 'includes/class-' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'CspPilot\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CspPilot\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		( new CspPilot\Plugin() )->init();
	}
);
