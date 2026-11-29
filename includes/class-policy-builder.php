<?php
/**
 * Builds the Content-Security-Policy header value from the settings.
 *
 * Pure PHP, no WordPress dependency.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy builder.
 */
final class Policy_Builder {

	/**
	 * Directives that can be edited, in output order.
	 *
	 * @var string[]
	 */
	const DIRECTIVES = array(
		'default-src',
		'script-src',
		'style-src',
		'img-src',
		'font-src',
		'connect-src',
		'frame-src',
		'media-src',
		'worker-src',
		'object-src',
		'base-uri',
		'form-action',
		'frame-ancestors',
	);

	/**
	 * Name of the reporting endpoint in the "Reporting-Endpoints" header.
	 */
	const ENDPOINT_NAME = 'cspp';

	/**
	 * Template "Basis": restrictive, with 'unsafe-inline' for scripts and styles as the usual
	 * WordPress compromise, but a narrow connect-src (where exfiltration by third-party scripts happens).
	 * img-src allows https: on purpose (WordPress sites load images from many places, for example
	 * Gravatar); the help text names the tracking-pixel risk. worker-src allows blob: because the
	 * emoji test of WordPress core starts a worker from a blob: address (seen in a real browser test).
	 *
	 * @var array<string, string[]>
	 */
	const TEMPLATE_BASIS = array(
		'default-src'     => array( "'self'" ),
		'script-src'      => array( "'self'", "'unsafe-inline'" ),
		'style-src'       => array( "'self'", "'unsafe-inline'" ),
		'img-src'         => array( "'self'", 'data:', 'https:' ),
		'font-src'        => array( "'self'", 'data:' ),
		'connect-src'     => array( "'self'" ),
		'frame-src'       => array( "'self'" ),
		'media-src'       => array( "'self'" ),
		'worker-src'      => array( "'self'", 'blob:' ),
		'object-src'      => array( "'none'" ),
		'base-uri'        => array( "'self'" ),
		'form-action'     => array( "'self'" ),
		'frame-ancestors' => array( "'self'" ),
	);

	/**
	 * Names of the available templates.
	 *
	 * @var string[]
	 */
	const TEMPLATES = array( 'basis', 'basis_analytics' );

	/**
	 * Returns the directive map of a template.
	 *
	 * "basis_analytics" additionally allows one analytics host in script-src and connect-src.
	 *
	 * @param string $name           Template name.
	 * @param string $analytics_host Host source for the analytics template.
	 * @return array<string, string[]>
	 */
	public static function template( $name, $analytics_host = '' ) {
		$directives = self::TEMPLATE_BASIS;

		if ( 'basis_analytics' === $name ) {
			$host = Source_Validator::normalize( $analytics_host );
			if ( '' !== $host && Source_Validator::is_host_source( $host ) ) {
				$directives['script-src'][]  = $host;
				$directives['connect-src'][] = $host;
			}
		}

		return $directives;
	}

	/**
	 * Is the URL safe to put into a header (reporting endpoint)?
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public static function is_safe_report_url( $url ) {
		return is_string( $url )
			&& strlen( $url ) <= 2000
			&& 1 === preg_match( '#^https?://[A-Za-z0-9\-._~:/?\#\[\]@!$&*+=%]+$#', $url );
	}

	/**
	 * Builds the policy string.
	 *
	 * Every value is validated again here, so nothing invalid can reach a header even if the
	 * stored option was edited by hand.
	 *
	 * @param array<string, string[]> $directives Directive => list of sources.
	 * @param string                  $report_url Absolute URL of the report endpoint (optional).
	 * @param string[]                $omit       Directive names to leave out (for example frame-ancestors
	 *                                            on embed pages).
	 * @return string Policy; empty when no directive remains.
	 */
	public static function build( array $directives, $report_url = '', array $omit = array() ) {
		$parts = array();

		foreach ( self::DIRECTIVES as $name ) {
			if ( in_array( $name, $omit, true ) ) {
				continue;
			}
			if ( empty( $directives[ $name ] ) || ! is_array( $directives[ $name ] ) ) {
				continue;
			}
			$values = Source_Validator::filter_valid( $name, $directives[ $name ] );
			if ( array() === $values ) {
				continue;
			}
			$parts[] = $name . ' ' . implode( ' ', $values );
		}

		if ( array() === $parts ) {
			return '';
		}

		if ( self::is_safe_report_url( $report_url ) ) {
			// report-uri: fallback for browsers without Reporting API. Browsers that know
			// report-to ignore report-uri.
			$parts[] = 'report-uri ' . $report_url;
			if ( 0 === strpos( $report_url, 'https://' ) ) {
				$parts[] = 'report-to ' . self::ENDPOINT_NAME;
			}
		}

		return implode( '; ', $parts );
	}

	/**
	 * Value of the "Reporting-Endpoints" header. Browsers ignore insecure endpoints, so this is
	 * only produced for https URLs.
	 *
	 * @param string $report_url Absolute URL.
	 * @return string Empty when not applicable.
	 */
	public static function reporting_endpoints_value( $report_url ) {
		if ( self::is_safe_report_url( $report_url ) && 0 === strpos( $report_url, 'https://' ) ) {
			return self::ENDPOINT_NAME . '="' . $report_url . '"';
		}
		return '';
	}
}
