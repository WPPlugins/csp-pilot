<?php
/**
 * Simple rate limit for the public report endpoint, based on transients.
 *
 * Keys are salted hashes: neither the address nor any other identifier is stored in clear text.
 * Without a persistent object cache, transients live in the options table and counting is not
 * atomic; that is good enough to blunt floods and is documented as a known limit.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate limiter.
 */
final class Rate_Limiter {

	/**
	 * Requests per source and minute.
	 */
	const PER_SOURCE = 30;

	/**
	 * Requests per minute for the whole site.
	 */
	const GLOBAL_LIMIT = 300;

	/**
	 * Counts a request and tells whether it is allowed.
	 *
	 * @param string $client Identifier of the source (REMOTE_ADDR).
	 * @param int    $now    Timestamp (for tests); 0 means now.
	 * @return bool True when the request may pass.
	 */
	public static function allow( $client, $now = 0 ) {
		$window = gmdate( 'YmdHi', $now > 0 ? (int) $now : time() );

		/**
		 * Filters the limit per source and minute.
		 *
		 * @param int $limit Limit.
		 */
		$per_source = (int) apply_filters( 'cspp_rate_limit_per_source', self::PER_SOURCE );
		/**
		 * Filters the limit per minute for the whole site.
		 *
		 * @param int $limit Limit.
		 */
		$global = (int) apply_filters( 'cspp_rate_limit_global', self::GLOBAL_LIMIT );

		$source_key = 'cspp_rl_' . substr( hash_hmac( 'sha256', $client . '|' . $window, wp_salt( 'auth' ) ), 0, 32 );
		$global_key = 'cspp_rl_g_' . $window;

		// Count the global bucket first: a flood from many sources is stopped as well.
		if ( self::hit( $global_key ) > $global ) {
			return false;
		}
		return self::hit( $source_key ) <= $per_source;
	}

	/**
	 * Raises a counter.
	 *
	 * @param string $key Transient name.
	 * @return int New value.
	 */
	private static function hit( $key ) {
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 120 );
		return $count;
	}

	/**
	 * Identifier of the requesting client. Deliberately REMOTE_ADDR only: forwarded headers
	 * can be forged by the sender. Behind a proxy, sites can adjust this with the filter.
	 *
	 * @return string
	 */
	public static function client_id() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the identifier used for the per-source rate limit.
		 *
		 * @param string $address Address of the client.
		 */
		return (string) apply_filters( 'cspp_rate_limit_client', $address );
	}
}
