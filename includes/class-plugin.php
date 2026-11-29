<?php
/**
 * Wires everything together.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Cron hook of the daily cleanup.
	 */
	const CRON_HOOK = 'cspp_daily_cleanup';

	/**
	 * Registers all hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Creates the table on first run on sites that were network-activated, and on updates.
		Report_Store::maybe_upgrade();

		( new Header_Emitter() )->register();
		( new Report_Endpoint() )->register();
		Cache_Purger::register();
		Network_Defaults::register();
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cleanup' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'ensure_cron' ) );
			( new Admin_Page() )->register();
		}
	}

	/**
	 * Activation: default settings (Report-Only, template "Basis"), table, cleanup job.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( Settings::OPTION ) ) {
			$defaults               = Settings::defaults();
			$defaults['mode_since'] = time();
			add_option( Settings::OPTION, $defaults );
		}
		Report_Store::install();
		self::ensure_cron();
	}

	/**
	 * Deactivation: only the cleanup job goes; data stays until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Schedules the daily cleanup when missing.
	 *
	 * @return void
	 */
	public static function ensure_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function run_cleanup() {
		$settings = Settings::get();
		Report_Store::cleanup( $settings['retention_days'], $settings['max_rows'] );
	}
}
