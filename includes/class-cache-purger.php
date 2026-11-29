<?php
/**
 * Empties page caches when the policy changes.
 *
 * A page cache stores the response headers together with the page, so visitors would keep getting
 * the old policy. Only well-known cache plugins are handled, each through its documented function
 * or action and only when it is installed. A CDN (for example Cloudflare) is not emptied: the
 * admin page says so. Everything else can hook into the action "cspp_policy_changed".
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache purger.
 */
final class Cache_Purger {

	/**
	 * Policy relevant keys of the settings. A change of any other key (retention, ...) does not
	 * touch the header.
	 *
	 * @var string[]
	 */
	const POLICY_KEYS = array( 'mode', 'directives', 'draft', 'skip_admins', 'skip_builders' );

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'on_settings_updated' ), 10, 2 );
	}

	/**
	 * Callback of "update_option_cspp_settings".
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public static function on_settings_updated( $old_value, $new_value ) {
		if ( ! is_array( $old_value ) || ! is_array( $new_value ) ) {
			return;
		}
		$old_mode = isset( $old_value['mode'] ) ? $old_value['mode'] : '';
		$new_mode = isset( $new_value['mode'] ) ? $new_value['mode'] : '';
		if ( $old_mode !== $new_mode ) {
			/**
			 * Fires when the mode changes (Off, Report-Only, Enforce).
			 *
			 * @param string $new_mode New mode.
			 * @param string $old_mode Old mode.
			 */
			do_action( 'cspp_mode_changed', $new_mode, $old_mode );
		}
		foreach ( self::POLICY_KEYS as $key ) {
			$before = array_key_exists( $key, $old_value ) ? $old_value[ $key ] : null;
			$after  = array_key_exists( $key, $new_value ) ? $new_value[ $key ] : null;
			if ( $before !== $after ) {
				self::purge();
				return;
			}
		}
	}

	/**
	 * Empties the caches of the supported plugins that are installed.
	 *
	 * @return string[] Names of the plugins that were asked to empty their cache.
	 */
	public static function purge() {
		$purged = array();

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$purged[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			// Documented API of LiteSpeed Cache.
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of another plugin.
			$purged[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'w3tc_pgcache_flush' ) ) {
			w3tc_pgcache_flush();
			$purged[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$purged[] = 'WP Super Cache';
		}

		/**
		 * Fires after the policy changed (and the supported caches were emptied). Hook in to empty a
		 * cache or CDN that CSP Pilot does not know.
		 *
		 * @param string[] $purged Names of the plugins whose cache was emptied.
		 */
		do_action( 'cspp_policy_changed', $purged );

		return $purged;
	}
}
