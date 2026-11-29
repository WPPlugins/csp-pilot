<?php
/**
 * Does a policy allow a URL? The matching rules of a source list.
 *
 * Pure PHP, no WordPress dependency. The rules follow the description of source expressions in the
 * MDN Content-Security-Policy reference (retrieved 2026-11-18) and the CSP Level 3 specification:
 *
 * - A host source without scheme uses the scheme of the document; secure upgrades are allowed
 *   (http matches https, ws matches wss).
 * - "*.example.com" matches any subdomain, not example.com itself.
 * - Without a port, only the default port of the scheme matches; ":*" matches every port.
 * - A path ending in "/" matches every path it is a prefix of; any other path matches exactly.
 * - "'self'" is the origin of the document (with the same secure upgrade).
 * - A scheme source ("https:") matches every URL with that scheme.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Source matcher.
 */
final class Source_Matcher {

	/**
	 * Default ports by scheme.
	 *
	 * @var array<string, int>
	 */
	const DEFAULT_PORTS = array(
		'http'  => 80,
		'https' => 443,
		'ws'    => 80,
		'wss'   => 443,
	);

	/**
	 * Parses an absolute URL into scheme, host, port and path (without query and fragment).
	 *
	 * @param string $url URL.
	 * @return array{scheme: string, host: string, port: int, path: string}|null Null when it is not a usable absolute URL.
	 */
	public static function parse_url_parts( $url ) {
		$url = (string) $url;
		if ( 1 !== preg_match( '#^([A-Za-z][A-Za-z0-9+.\-]*):(?://([^/?\#]*))?([^?\#]*)#', $url, $matches ) ) {
			return null;
		}
		$scheme    = strtolower( $matches[1] );
		$authority = isset( $matches[2] ) ? $matches[2] : '';
		$path      = isset( $matches[3] ) ? $matches[3] : '';
		$host      = '';
		$port      = 0;

		if ( '' !== $authority ) {
			// Drop credentials.
			$at = strrpos( $authority, '@' );
			if ( false !== $at ) {
				$authority = substr( $authority, $at + 1 );
			}
			if ( 1 === preg_match( '/^(\[[0-9a-fA-F:.]+\]|[^:]*)(?::(\d*))?$/', $authority, $parts ) ) {
				$host = strtolower( $parts[1] );
				if ( isset( $parts[2] ) && '' !== $parts[2] ) {
					$port = (int) $parts[2];
				}
			} else {
				return null;
			}
		}
		if ( 0 === $port && isset( self::DEFAULT_PORTS[ $scheme ] ) ) {
			$port = self::DEFAULT_PORTS[ $scheme ];
		}
		if ( '' === $path && '' !== $authority ) {
			$path = '/';
		}

		return array(
			'scheme' => $scheme,
			'host'   => $host,
			'port'   => $port,
			'path'   => $path,
		);
	}

	/**
	 * Scheme match including secure upgrades.
	 *
	 * @param string $source_scheme Scheme of the source expression.
	 * @param string $url_scheme    Scheme of the URL.
	 * @return bool
	 */
	private static function scheme_matches( $source_scheme, $url_scheme ) {
		if ( $source_scheme === $url_scheme ) {
			return true;
		}
		return ( 'http' === $source_scheme && 'https' === $url_scheme ) || ( 'ws' === $source_scheme && 'wss' === $url_scheme );
	}

	/**
	 * Does one source expression match the URL?
	 *
	 * @param string $source   Source expression (normalised).
	 * @param array  $url      Parts of the URL (see parse_url_parts()).
	 * @param array  $document Parts of the document URL.
	 * @return bool
	 */
	public static function source_matches( $source, array $url, array $document ) {
		$source = (string) $source;

		if ( "'self'" === $source ) {
			return $url['host'] === $document['host']
				&& self::scheme_matches( $document['scheme'], $url['scheme'] )
				&& ( $url['port'] === $document['port'] || ( 'https' === $url['scheme'] && 'http' === $document['scheme'] && 443 === $url['port'] && 80 === $document['port'] ) );
		}
		if ( 0 === strpos( $source, "'" ) ) {
			// 'none', 'unsafe-inline', hashes ... never match a URL.
			return false;
		}
		if ( 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):$/', $source, $scheme ) ) {
			return self::scheme_matches( $scheme[1], $url['scheme'] );
		}

		// Host source: [scheme://]host[:port][path].
		if ( 1 !== preg_match( '#^(?:([a-z][a-z0-9+.\-]*)://)?([^/:]+)(?::(\d+|\*))?(/.*)?$#', $source, $parts ) ) {
			return false;
		}
		$source_scheme = '' !== $parts[1] ? $parts[1] : $document['scheme'];
		$source_host   = $parts[2];
		$source_port   = isset( $parts[3] ) ? $parts[3] : '';
		$source_path   = isset( $parts[4] ) ? $parts[4] : '';

		if ( '' === $parts[1] ) {
			// Without a scheme the scheme of the document counts, https is always an allowed upgrade.
			$scheme_ok = self::scheme_matches( $source_scheme, $url['scheme'] ) || ( 'https' === $url['scheme'] && in_array( $source_scheme, array( 'http', 'https' ), true ) );
		} else {
			$scheme_ok = self::scheme_matches( $source_scheme, $url['scheme'] );
		}
		if ( ! $scheme_ok ) {
			return false;
		}

		if ( 0 === strpos( $source_host, '*.' ) ) {
			$suffix = substr( $source_host, 1 ); // ".example.com".
			if ( strlen( $url['host'] ) <= strlen( $suffix ) || substr( $url['host'], -strlen( $suffix ) ) !== $suffix ) {
				return false;
			}
		} elseif ( $source_host !== $url['host'] ) {
			return false;
		}

		if ( '*' !== $source_port ) {
			if ( '' === $source_port ) {
				$default = isset( self::DEFAULT_PORTS[ $url['scheme'] ] ) ? self::DEFAULT_PORTS[ $url['scheme'] ] : 0;
				if ( $url['port'] !== $default ) {
					return false;
				}
			} elseif ( (int) $source_port !== $url['port'] ) {
				// An explicit port of an upgraded source still matches the default port of the new scheme.
				$upgraded = self::scheme_matches( $source_scheme, $url['scheme'] ) && $source_scheme !== $url['scheme']
					&& isset( self::DEFAULT_PORTS[ $source_scheme ] ) && self::DEFAULT_PORTS[ $source_scheme ] === (int) $source_port
					&& isset( self::DEFAULT_PORTS[ $url['scheme'] ] ) && self::DEFAULT_PORTS[ $url['scheme'] ] === $url['port'];
				if ( ! $upgraded ) {
					return false;
				}
			}
		}

		if ( '' !== $source_path ) {
			$wanted = rawurldecode( $source_path );
			$actual = rawurldecode( $url['path'] );
			if ( '/' === substr( $wanted, -1 ) ) {
				return 0 === strpos( $actual, $wanted );
			}
			return $actual === $wanted;
		}
		return true;
	}

	/**
	 * Does the source list allow the URL?
	 *
	 * @param string[] $sources      Effective source list of the directive (already including the
	 *                               fallback to default-src).
	 * @param string   $url          Absolute URL of the resource.
	 * @param string   $document_url Absolute URL of the page.
	 * @return bool False when the URL is not allowed, or when it cannot be understood.
	 */
	public static function allows( array $sources, $url, $document_url ) {
		$parts    = self::parse_url_parts( $url );
		$document = self::parse_url_parts( $document_url );
		if ( null === $parts || null === $document ) {
			return false;
		}
		foreach ( $sources as $source ) {
			if ( self::source_matches( (string) $source, $parts, $document ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Effective source list of a directive: its own list, or default-src for the directives that
	 * fall back to it. Null means "no restriction at all" (the directive is not sent and there is no
	 * fallback).
	 *
	 * @param array<string, string[]> $directives Policy directives.
	 * @param string                  $directive  Directive name.
	 * @return string[]|null
	 */
	public static function effective_sources( array $directives, $directive ) {
		$own = isset( $directives[ $directive ] ) && is_array( $directives[ $directive ] ) ? array_values( $directives[ $directive ] ) : array();
		if ( array() !== $own ) {
			return $own;
		}
		if ( ! in_array( $directive, Source_Adopter::INHERITING_FIELDS, true ) ) {
			return null;
		}
		$default = isset( $directives['default-src'] ) && is_array( $directives['default-src'] ) ? array_values( $directives['default-src'] ) : array();
		return array() !== $default ? $default : null;
	}
}
