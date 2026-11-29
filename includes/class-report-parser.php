<?php
/**
 * Parses CSP violation reports of both formats into minimal internal records.
 *
 * Pure PHP, no WordPress dependency.
 *
 * Privacy by design: only what is needed is kept. The blocked source is reduced to host or
 * keyword, the page to its path without query string and fragment. Nothing identifying a visitor
 * (IP address, user agent, cookies, full URLs) is ever read from a report.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report parser.
 */
final class Report_Parser {

	/**
	 * Maximum number of reports taken from one request.
	 */
	const MAX_REPORTS = 20;

	/**
	 * Maximum length of every stored string.
	 */
	const FIELD_MAX = 255;

	/**
	 * Directive names that are accepted (everything else is discarded).
	 *
	 * @var string[]
	 */
	const KNOWN_DIRECTIVES = array(
		'default-src',
		'script-src',
		'script-src-elem',
		'script-src-attr',
		'style-src',
		'style-src-elem',
		'style-src-attr',
		'img-src',
		'font-src',
		'connect-src',
		'frame-src',
		'child-src',
		'worker-src',
		'media-src',
		'object-src',
		'manifest-src',
		'prefetch-src',
		'base-uri',
		'form-action',
		'frame-ancestors',
		'navigate-to',
		'fenced-frame-src',
		'require-trusted-types-for',
		'trusted-types',
		'sandbox',
	);

	/**
	 * Keywords a browser reports instead of a URL.
	 *
	 * @var string[]
	 */
	const BLOCKED_KEYWORDS = array(
		'inline',
		'eval',
		'wasm-eval',
		'data',
		'blob',
		'about',
		'self',
		'filesystem',
		'trusted-types-policy',
		'trusted-types-sink',
	);

	/**
	 * Parses a request body.
	 *
	 * @param string $body Raw JSON body.
	 * @return array<int, array{directive: string, blocked: string, page_path: string, source_file: string, disposition: string}>
	 *         Disposition may be empty when the browser did not say.
	 */
	public static function parse( $body ) {
		$data = json_decode( (string) $body, true, 8 );
		if ( ! is_array( $data ) ) {
			return array();
		}

		$records = array();

		// Legacy format (report-uri): one object with the key "csp-report".
		if ( isset( $data['csp-report'] ) ) {
			if ( is_array( $data['csp-report'] ) ) {
				$record = self::from_legacy( $data['csp-report'] );
				if ( null !== $record ) {
					$records[] = $record;
				}
			}
			return $records;
		}

		// Reporting API: a list of reports (tolerated: a single report object).
		$reports = isset( $data['type'] ) ? array( $data ) : $data;
		foreach ( $reports as $report ) {
			if ( count( $records ) >= self::MAX_REPORTS ) {
				break;
			}
			if ( ! is_array( $report ) || ! isset( $report['type'], $report['body'] ) || ! is_array( $report['body'] ) ) {
				continue;
			}
			// Other types (deprecation, intervention, ...) are not ours.
			if ( 'csp-violation' !== $report['type'] ) {
				continue;
			}
			$record = self::from_reporting_api( $report );
			if ( null !== $record ) {
				$records[] = $record;
			}
		}

		return $records;
	}

	/**
	 * Legacy report body.
	 *
	 * @param array $report Decoded "csp-report" object.
	 * @return array|null
	 */
	private static function from_legacy( array $report ) {
		$directive = self::str( $report, 'effective-directive' );
		if ( '' === $directive ) {
			$directive = self::str( $report, 'violated-directive' );
		}
		return self::build_record(
			self::str( $report, 'document-uri' ),
			self::str( $report, 'blocked-uri' ),
			$directive,
			self::str( $report, 'disposition' ),
			self::str( $report, 'source-file' )
		);
	}

	/**
	 * Reporting API report.
	 *
	 * @param array $report Decoded report with "type", "url" and "body".
	 * @return array|null
	 */
	private static function from_reporting_api( array $report ) {
		$body     = $report['body'];
		$document = self::str( $body, 'documentURL' );
		if ( '' === $document ) {
			$document = self::str( $report, 'url' );
		}
		$directive = self::str( $body, 'effectiveDirective' );
		if ( '' === $directive ) {
			$directive = self::str( $body, 'violatedDirective' );
		}
		return self::build_record(
			$document,
			self::str( $body, 'blockedURL' ),
			$directive,
			self::str( $body, 'disposition' ),
			self::str( $body, 'sourceFile' )
		);
	}

	/**
	 * Creates the internal record from raw (untrusted) values.
	 *
	 * @param string $document    Document URL.
	 * @param string $blocked     Blocked URL or keyword.
	 * @param string $directive   Directive.
	 * @param string $disposition Disposition.
	 * @param string $source_file Source file URL.
	 * @return array|null Null when the directive is unusable.
	 */
	private static function build_record( $document, $blocked, $directive, $disposition, $source_file ) {
		$directive = self::reduce_directive( $directive );
		if ( '' === $directive ) {
			return null;
		}

		$blocked_reduced = self::reduce_blocked( $blocked );
		if ( 'other' === $blocked_reduced && '' === trim( $blocked ) && 0 === strpos( $directive, 'script-src' ) ) {
			// Some browsers report an empty blocked-uri for inline scripts.
			$blocked_reduced = 'inline';
		}

		return array(
			'directive'   => $directive,
			'blocked'     => $blocked_reduced,
			'page_path'   => self::reduce_path( $document ),
			'source_file' => self::reduce_source_file( $source_file ),
			'disposition' => self::reduce_disposition( $disposition ),
		);
	}

	/**
	 * Takes a string value from an array (anything else counts as empty).
	 *
	 * @param array  $data Data.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function str( array $data, $key ) {
		if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
			return substr( $data[ $key ], 0, 2048 );
		}
		return '';
	}

	/**
	 * Strips everything except printable ASCII (no spaces) and truncates.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function clean( $value ) {
		$value = (string) preg_replace( '/[^\x21-\x7E]/', '', (string) $value );
		return substr( $value, 0, self::FIELD_MAX );
	}

	/**
	 * Directive: first word, lowercase, must be a known directive.
	 *
	 * @param string $directive Raw value (the legacy "violated-directive" may be a whole policy fragment).
	 * @return string Empty when unknown.
	 */
	public static function reduce_directive( $directive ) {
		$parts     = preg_split( '/\s+/', strtolower( trim( (string) $directive ) ), 2, PREG_SPLIT_NO_EMPTY );
		$directive = isset( $parts[0] ) ? $parts[0] : '';
		return in_array( $directive, self::KNOWN_DIRECTIVES, true ) ? $directive : '';
	}

	/**
	 * Disposition.
	 *
	 * @param string $disposition Raw value.
	 * @return string "report", "enforce" or empty.
	 */
	public static function reduce_disposition( $disposition ) {
		$disposition = strtolower( trim( (string) $disposition ) );
		return in_array( $disposition, array( 'report', 'enforce' ), true ) ? $disposition : '';
	}

	/**
	 * Does the report come from a browser extension (noise, never about the site itself)?
	 *
	 * @param array $record Record with blocked and source_file.
	 * @return bool
	 */
	public static function is_extension_noise( array $record ) {
		foreach ( array( 'blocked', 'source_file' ) as $key ) {
			$value = isset( $record[ $key ] ) ? (string) $record[ $key ] : '';
			if ( 1 === preg_match( '/^(?:[a-z0-9]+-)*extension$/', $value ) || in_array( $value, array( 'chrome', 'resource' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reduces a blocked URL to a host or a keyword.
	 *
	 * - inline, eval, data, blob ... stay keywords.
	 * - http(s) URLs become "host" (with a non-default port); ws(s) becomes "wss://host".
	 * - Other schemes (chrome-extension, moz-extension ...) become the scheme name only.
	 * - Everything else becomes "other".
	 *
	 * @param string $blocked Raw value.
	 * @return string
	 */
	public static function reduce_blocked( $blocked ) {
		$blocked = trim( (string) $blocked );
		if ( '' === $blocked ) {
			return 'other';
		}

		$lower = strtolower( $blocked );
		if ( in_array( $lower, self::BLOCKED_KEYWORDS, true ) ) {
			return $lower;
		}

		if ( 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):/', $lower, $matches ) ) {
			$scheme = $matches[1];
			if ( 'data' === $scheme || 'blob' === $scheme || 'about' === $scheme || 'filesystem' === $scheme ) {
				return $scheme;
			}
			if ( in_array( $scheme, array( 'http', 'https', 'ws', 'wss' ), true ) ) {
				return self::reduce_http_host( $blocked, $scheme );
			}
			// Browser extensions and other schemes: keep only the scheme name.
			return self::clean( $scheme );
		}

		// Bare host name (a few browsers omit the scheme).
		if ( Source_Validator::is_host_source( $lower ) && false === strpos( $lower, '*' ) ) {
			return self::clean( $lower );
		}

		return 'other';
	}

	/**
	 * Host (and port) of an http(s)/ws(s) URL.
	 *
	 * @param string $url    URL.
	 * @param string $scheme Lowercase scheme.
	 * @return string
	 */
	private static function reduce_http_host( $url, $scheme ) {
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure PHP class without WordPress, only host and port are used.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return 'other';
		}
		$host = strtolower( $parts['host'] );
		if ( 1 !== preg_match( '/^[a-z0-9.\-\[\]:]+$/', $host ) ) {
			return 'other';
		}
		if ( isset( $parts['port'] ) ) {
			$default = ( 'https' === $scheme || 'wss' === $scheme ) ? 443 : 80;
			if ( (int) $parts['port'] !== $default ) {
				$host .= ':' . (int) $parts['port'];
			}
		}
		if ( 'ws' === $scheme || 'wss' === $scheme ) {
			$host = $scheme . '://' . $host;
		}
		return self::clean( $host );
	}

	/**
	 * Reduces a document URL to its path (no host, no query string, no fragment).
	 *
	 * @param string $url Raw URL.
	 * @return string Path starting with "/".
	 */
	public static function reduce_path( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '/';
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure PHP class without WordPress, only the path is used.
		$path  = ( is_array( $parts ) && isset( $parts['path'] ) ) ? $parts['path'] : '/';
		$path  = self::clean( $path );
		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		return $path;
	}

	/**
	 * Reduces a source file URL to host and path (no scheme, query string, fragment).
	 * Browser-extension URLs keep only the scheme name.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function reduce_source_file( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure PHP class without WordPress, only host and path are used.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return 1 === preg_match( '/^[a-z][a-z0-9+.\-]*$/', $scheme ) ? self::clean( $scheme ) : '';
		}
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$value = strtolower( $parts['host'] ) . ( isset( $parts['path'] ) ? $parts['path'] : '' );
		return self::clean( $value );
	}
}
