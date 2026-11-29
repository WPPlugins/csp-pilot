<?php
/**
 * Validation of CSP source expressions.
 *
 * Pure PHP, no WordPress dependency. Everything that ends up in a response header goes through
 * this class, which is what prevents header injection: a value that passes can contain no
 * whitespace, no ";" and no ",".
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalises the source lists of CSP directives.
 */
final class Source_Validator {

	/**
	 * Keyword and scheme sources that may be used.
	 *
	 * @var string[]
	 */
	const KEYWORDS = array(
		"'self'",
		"'none'",
		"'unsafe-inline'",
		"'unsafe-eval'",
		"'strict-dynamic'",
		'data:',
		'blob:',
		'https:',
	);

	/**
	 * Keywords that are valid only when written with single quotes (a frequent typo).
	 *
	 * @var string[]
	 */
	const UNQUOTED_KEYWORDS = array( 'self', 'none', 'unsafe-inline', 'unsafe-eval', 'strict-dynamic' );

	/**
	 * Upper bound of sources per directive (keeps the header small).
	 */
	const MAX_SOURCES = 60;

	/**
	 * Upper bound for a single source.
	 */
	const MAX_LENGTH = 255;

	/**
	 * Host source: optional scheme, optional "*." wildcard, host name, optional port.
	 * Group 1 is the port, group 2 an optional path (see PATH_PATTERN).
	 */
	const HOST_PATTERN = '/^(?:(?:https?|wss?):\/\/)?(?:\*\.)?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?::(\d{1,5}|\*))?(\/[A-Za-z0-9\-._~%+=@:\/]*)?$/';

	/**
	 * Directives in which a broad source practically switches the policy off. Broad values are
	 * refused there unless the operator confirms knowingly.
	 *
	 * @var string[]
	 */
	const GUARDED_DIRECTIVES = array( 'default-src', 'script-src', 'object-src', 'base-uri', 'worker-src' );

	// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- These are host names the plugin REFUSES to allow in a policy (public hosts where anybody can publish files). Nothing is loaded from them.
	/**
	 * Public hosts and shared domains on which anybody can publish content or that serve libraries
	 * known to allow a policy bypass. Allowing the whole host for scripts defeats the policy; a single
	 * file (path source) is fine.
	 *
	 * Source: Google CSP Evaluator, file allowlist_bypasses/angular.ts (the list of "angular libraries
	 * on commonly allowlisted origins"), retrieved 2026-11-18,
	 * https://github.com/google/csp-evaluator/blob/master/allowlist_bypasses/angular.ts
	 * A pattern "*.example.com" matches example.com subdomains and the subdomains of subdomains.
	 *
	 * @var string[]
	 */
	const PUBLIC_HOSTS = array(
		'cdn.jsdelivr.net',
		'cdnjs.cloudflare.com',
		'ajax.googleapis.com',
		'raw.githubusercontent.com',
		'*.github.io',
		'*.amazonaws.com',
		'*.appspot.com',
		'*.blob.core.windows.net',
		'*.rackcdn.com',
		'*.akamaihd.net',
		'*.shopify.com',
	);
	// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent

	/**
	 * Sanitizes submitted source text: keeps printable ASCII, line breaks and tabs, and removes double
	 * quotes, angle brackets, backslashes and backticks (none of them is valid in a source expression).
	 * Percent-encoded octets in paths are kept, which sanitize_textarea_field() would remove.
	 *
	 * @param mixed $text Raw text.
	 * @return string
	 */
	public static function sanitize_text( $text ) {
		if ( ! is_string( $text ) ) {
			return '';
		}
		return (string) preg_replace( '/[^\x20-\x7E\n\t]|["<>\\\\`]/', '', $text );
	}

	/**
	 * Is the value a valid host source such as "https://example.de" or "*.example.de"?
	 *
	 * @param string $source     Normalised source.
	 * @param bool   $allow_path Whether a path ("https://example.de/lib/app.js") is accepted.
	 * @return bool
	 */
	public static function is_host_source( $source, $allow_path = false ) {
		if ( ! is_string( $source ) || '' === $source || strlen( $source ) > self::MAX_LENGTH ) {
			return false;
		}
		if ( 1 !== preg_match( self::HOST_PATTERN, $source, $matches ) ) {
			return false;
		}
		if ( isset( $matches[2] ) && '' !== $matches[2] ) {
			if ( ! $allow_path || 1 === preg_match( '/%(?![0-9A-Fa-f]{2})/', $matches[2] ) ) {
				return false;
			}
		}
		if ( isset( $matches[1] ) && '' !== $matches[1] && '*' !== $matches[1] ) {
			$port = (int) $matches[1];
			if ( $port < 1 || $port > 65535 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Trims a source and lowercases everything except the path (paths are case-sensitive). A
	 * trailing slash on a bare origin is dropped because it would change the meaning (exact path).
	 *
	 * @param string $source Raw source.
	 * @return string
	 */
	public static function normalize( $source ) {
		$source = trim( (string) $source );
		if ( 1 === preg_match( '#^((?:[A-Za-z][A-Za-z0-9+.\-]*://)?[^/\s]*)(/.*)?$#', $source, $matches ) ) {
			$path = isset( $matches[2] ) ? $matches[2] : '';
			if ( '/' === $path && 1 === preg_match( '#^(?:https?|wss?)://#i', $matches[1] ) ) {
				$path = '';
			}
			return strtolower( $matches[1] ) . $path;
		}
		return strtolower( $source );
	}

	/**
	 * Is the keyword allowed in this directive?
	 *
	 * @param string $directive Directive name.
	 * @param string $keyword   Quoted keyword.
	 * @return bool
	 */
	public static function keyword_allowed( $directive, $keyword ) {
		switch ( $keyword ) {
			case "'unsafe-inline'":
			case "'unsafe-eval'":
				return in_array( $directive, array( 'default-src', 'script-src', 'style-src' ), true );
			case "'strict-dynamic'":
				return in_array( $directive, array( 'default-src', 'script-src' ), true );
			default:
				return true;
		}
	}

	/**
	 * Splits a host source into its host part (without scheme, port and path).
	 *
	 * @param string $source Normalised host source.
	 * @return string Host, possibly starting with "*.".
	 */
	private static function host_of( $source ) {
		$source = (string) preg_replace( '#^[a-z]+://#', '', $source );
		$source = (string) preg_replace( '#/.*$#', '', $source );
		return (string) preg_replace( '#:(?:\d{1,5}|\*)$#', '', $source );
	}

	/**
	 * Does the host belong to a public host or shared domain (PUBLIC_HOSTS)?
	 *
	 * @param string $source Normalised host source.
	 * @return bool
	 */
	public static function is_public_host( $source ) {
		$host = self::host_of( $source );
		$bare = 0 === strpos( $host, '*.' ) ? substr( $host, 2 ) : $host;
		foreach ( self::PUBLIC_HOSTS as $public ) {
			if ( 0 === strpos( $public, '*.' ) ) {
				$domain = substr( $public, 2 );
				if ( $bare === $domain || self::ends_with( $bare, '.' . $domain ) ) {
					return true;
				}
			} elseif ( $bare === $public ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ends the string with the suffix?
	 *
	 * @param string $value  Value.
	 * @param string $suffix Suffix.
	 * @return bool
	 */
	private static function ends_with( $value, $suffix ) {
		return strlen( $value ) >= strlen( $suffix ) && substr( $value, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Is the source so broad that it practically switches the policy off in this directive?
	 *
	 * @param string $directive Directive name.
	 * @param string $source    Normalised, otherwise valid source.
	 * @return string Empty when not risky, otherwise: risky_scheme, too_broad or public_host.
	 */
	public static function risk( $directive, $source ) {
		if ( ! in_array( $directive, self::GUARDED_DIRECTIVES, true ) ) {
			return '';
		}
		if ( 'https:' === $source || 'data:' === $source ) {
			return 'risky_scheme';
		}
		if ( 'blob:' === $source ) {
			return 'worker-src' === $directive ? '' : 'risky_scheme';
		}
		if ( 0 === strpos( $source, "'" ) || ! self::is_host_source( $source, true ) ) {
			return '';
		}
		$host = self::host_of( $source );
		if ( 0 === strpos( $host, '*.' ) && false === strpos( substr( $host, 2 ), '.' ) ) {
			return 'too_broad';
		}
		if ( self::is_public_host( $source ) ) {
			// A single file on a public host is fine; the whole host (or a directory) is not.
			$path = 1 === preg_match( '#^(?:[a-z]+://)?[^/]*(/.*)?$#', $source, $parts ) && isset( $parts[1] ) ? $parts[1] : '';
			if ( '' === $path || '/' === substr( $path, -1 ) ) {
				return 'public_host';
			}
		}
		return '';
	}

	/**
	 * Checks one normalised source.
	 *
	 * @param string $directive Directive name.
	 * @param string $source    Normalised source.
	 * @param bool   $guard     Also refuse broad sources in the guarded directives (input only;
	 *                          output must still print values the operator confirmed knowingly).
	 * @return string Empty string when valid, otherwise an error code:
	 *                invalid, unquoted_keyword, keyword_not_allowed, risky_scheme, too_broad, public_host.
	 */
	public static function check( $directive, $source, $guard = false ) {
		if ( '' === $source || strlen( $source ) > self::MAX_LENGTH ) {
			return 'invalid';
		}
		if ( in_array( $source, self::UNQUOTED_KEYWORDS, true ) ) {
			return 'unquoted_keyword';
		}
		if ( in_array( $source, self::KEYWORDS, true ) ) {
			if ( ! self::keyword_allowed( $directive, $source ) ) {
				return 'keyword_not_allowed';
			}
			return $guard ? self::risk( $directive, $source ) : '';
		}
		if ( ! self::is_host_source( $source, true ) ) {
			return 'invalid';
		}
		return $guard ? self::risk( $directive, $source ) : '';
	}

	/**
	 * Parses the text of an editor field (one source per line, whitespace also separates).
	 *
	 * @param string $text      Raw text.
	 * @param string $directive Directive name.
	 * @param bool   $guard     Refuse broad sources in the guarded directives (default). Pass false
	 *                          when the operator confirmed knowingly.
	 * @return array{values: string[], errors: array<int, array{source: string, code: string}>}
	 */
	public static function parse_list( $text, $directive, $guard = true ) {
		$values = array();
		$errors = array();
		$tokens = preg_split( '/\s+/', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $tokens ) {
			$tokens = array();
		}

		foreach ( $tokens as $token ) {
			$source = self::normalize( $token );
			$code   = self::check( $directive, $source, $guard );
			if ( '' !== $code ) {
				$errors[] = array(
					// Never echo unbounded input back.
					'source' => substr( preg_replace( '/[^\x20-\x7E]/', '?', $token ), 0, 60 ),
					'code'   => $code,
				);
				continue;
			}
			if ( ! in_array( $source, $values, true ) ) {
				$values[] = $source;
			}
		}

		if ( count( $values ) > self::MAX_SOURCES ) {
			$errors[] = array(
				'source' => '',
				'code'   => 'too_many',
			);
		}
		if ( count( $values ) > 1 && in_array( "'none'", $values, true ) ) {
			$errors[] = array(
				'source' => "'none'",
				'code'   => 'none_combined',
			);
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Defensive filter used right before output: silently drops everything that is not valid.
	 *
	 * @param string   $directive Directive name.
	 * @param string[] $values    Stored values.
	 * @return string[]
	 */
	public static function filter_valid( $directive, array $values ) {
		$clean = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}
			$source = self::normalize( $value );
			if ( $source !== $value || '' !== self::check( $directive, $source ) ) {
				continue;
			}
			if ( ! in_array( $source, $clean, true ) ) {
				$clean[] = $source;
			}
		}
		$clean = array_slice( $clean, 0, self::MAX_SOURCES );
		if ( count( $clean ) > 1 ) {
			$clean = array_values( array_diff( $clean, array( "'none'" ) ) );
		}
		return $clean;
	}
}
