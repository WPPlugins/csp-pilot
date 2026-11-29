<?php
/**
 * Review and import of the rules of another policy (found in a header or pasted by the operator).
 *
 * Pure PHP, no WordPress dependency. Only rules that fit the editor of CSP Pilot are taken, and only
 * added: nothing is removed from the own policy and nothing is added twice. Every rule is sorted
 * first:
 *
 * - safe:    valid and not broad; offered ticked.
 * - risky:   valid but broad or needs 'unsafe-inline' / 'unsafe-eval'; offered unticked, with an
 *            explanation, and only imported with an explicit confirmation.
 * - unsafe:  cannot be imported (nonces, hashes, 'strict-dynamic', syntax the plugin does not
 *            accept); refused.
 * - present: already in the own policy; ignored.
 * - skipped: 'none' (it restricts, import only adds).
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy importer.
 */
final class Policy_Importer {

	/**
	 * Upper bound of the text that is read.
	 */
	const MAX_LENGTH = 16000;

	/**
	 * Upper bound of rules that are listed.
	 */
	const MAX_RULES = 300;

	/**
	 * Keywords the plugin does not support.
	 *
	 * @var string[]
	 */
	const UNSUPPORTED_KEYWORDS = array( "'strict-dynamic'", "'unsafe-hashes'", "'report-sample'", "'wasm-unsafe-eval'", "'trusted-types-eval'", "'inline-speculation-rules'" );

	/**
	 * Sanitizes a pasted policy text before it is stored or reviewed.
	 *
	 * The text is rebuilt from its parts: directive names may only contain a-z, 0-9 and "-",
	 * source expressions only printable ASCII without quotes other than the single quote, angle
	 * brackets or backslashes. Everything else (control characters, non-ASCII, markup) is dropped.
	 * Percent-encoded octets in paths are kept, which is why sanitize_textarea_field() is not used.
	 *
	 * @param mixed $text Raw text.
	 * @return string Sanitized text such as "script-src 'self' https://a.example; img-src data:".
	 */
	public static function sanitize( $text ) {
		if ( ! is_string( $text ) ) {
			return '';
		}
		$text     = substr( $text, 0, self::MAX_LENGTH );
		$policies = array();
		foreach ( explode( ',', $text ) as $policy ) {
			$parts = array();
			foreach ( explode( ';', $policy ) as $part ) {
				$tokens = preg_split( '/\s+/', trim( $part ), -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $tokens ) || array() === $tokens ) {
					continue;
				}
				$directive = strtolower( (string) array_shift( $tokens ) );
				if ( 1 !== preg_match( '/^[a-z][a-z0-9\-]{0,40}$/', $directive ) ) {
					continue;
				}
				$sources = array();
				foreach ( $tokens as $token ) {
					if ( strlen( $token ) <= 2048 && 1 === preg_match( '/^[\x21-\x7E]+$/', $token ) && 1 !== preg_match( '/["<>\\\\`]/', $token ) ) {
						$sources[] = $token;
					}
				}
				$parts[] = trim( $directive . ' ' . implode( ' ', $sources ) );
			}
			if ( array() !== $parts ) {
				$policies[] = implode( '; ', $parts );
			}
		}
		return implode( ', ', $policies );
	}

	/**
	 * Sorts the rules of a policy text.
	 *
	 * @param string                  $text       Policy text (header value; several policies may be separated by commas).
	 * @param array<string, string[]> $directives Own directives.
	 * @return array{rules: array<int, array{directive: string, source: string, class: string, reason: string}>, ignored: string[], truncated: bool}
	 */
	public static function review( $text, array $directives ) {
		$result = array(
			'rules'     => array(),
			'ignored'   => array(),
			'truncated' => false,
		);
		$text   = substr( (string) $text, 0, self::MAX_LENGTH );
		$seen   = array();

		foreach ( explode( ',', $text ) as $policy ) {
			foreach ( explode( ';', $policy ) as $part ) {
				$tokens = preg_split( '/\s+/', trim( $part ), -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $tokens ) || array() === $tokens ) {
					continue;
				}
				$directive = strtolower( (string) array_shift( $tokens ) );
				if ( ! in_array( $directive, Policy_Builder::DIRECTIVES, true ) ) {
					if ( ! in_array( $directive, $result['ignored'], true ) && count( $result['ignored'] ) < 30 ) {
						$result['ignored'][] = preg_replace( '/[^a-z0-9\-]/', '', $directive );
					}
					continue;
				}
				foreach ( $tokens as $token ) {
					$key = $directive . '|' . $token;
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = true;
					if ( count( $result['rules'] ) >= self::MAX_RULES ) {
						$result['truncated'] = true;
						break 3;
					}
					$classified        = self::classify( $directive, $token, $directives );
					$result['rules'][] = array(
						'directive' => $directive,
						'source'    => self::display( $token ),
						'class'     => $classified[0],
						'reason'    => $classified[1],
					);
				}
			}
		}

		return $result;
	}

	/**
	 * A token that is safe to show (printable ASCII, shortened).
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function display( $token ) {
		return substr( (string) preg_replace( '/[^\x21-\x7E]/', '?', (string) $token ), 0, 120 );
	}

	/**
	 * Class and reason of one rule.
	 *
	 * @param string                  $directive  Directive.
	 * @param string                  $token      Source expression.
	 * @param array<string, string[]> $directives Own directives.
	 * @return array{0: string, 1: string}
	 */
	public static function classify( $directive, $token, array $directives ) {
		$lower = strtolower( (string) $token );

		if ( 1 === preg_match( "/^'(?:nonce-|sha256-|sha384-|sha512-)/", $lower ) ) {
			return array( 'unsafe', 'nonce_hash' );
		}
		if ( in_array( $lower, self::UNSUPPORTED_KEYWORDS, true ) ) {
			return array( 'unsafe', 'unsupported_keyword' );
		}
		if ( "'none'" === $lower ) {
			return array( 'skipped', 'none' );
		}
		if ( '*' === $lower ) {
			return array( 'unsafe', 'any_host' );
		}

		$source = Source_Validator::normalize( $token );
		$code   = Source_Validator::check( $directive, $source, true );
		if ( 'invalid' === $code || 'unquoted_keyword' === $code ) {
			return array( 'unsafe', 'invalid' );
		}
		if ( 'keyword_not_allowed' === $code ) {
			return array( 'unsafe', 'keyword_not_allowed' );
		}

		$current = isset( $directives[ $directive ] ) && is_array( $directives[ $directive ] ) ? $directives[ $directive ] : array();
		if ( in_array( $source, $current, true ) ) {
			return array( 'present', '' );
		}
		if ( "'unsafe-inline'" === $source || "'unsafe-eval'" === $source ) {
			return array( 'risky', 'unsafe_keyword' );
		}
		if ( '' !== $code ) {
			return array( 'risky', $code );
		}
		return array( 'safe', '' );
	}

	/**
	 * Imports chosen rules. The class is worked out again here; nothing the browser says about it is
	 * trusted. Rules that are not safe (or risky with confirmation) are skipped.
	 *
	 * @param array<string, string[]> $directives  Own directives.
	 * @param string                  $text        Policy text that was reviewed.
	 * @param string[]                $chosen      Chosen rules as "directive|source".
	 * @param bool                    $allow_risky Whether risky rules may be imported.
	 * @return array{directives: array<string, string[]>, added: int, skipped: int, notes: array<string, string[]>}
	 */
	public static function apply( array $directives, $text, array $chosen, $allow_risky ) {
		$review  = self::review( $text, $directives );
		$added   = 0;
		$skipped = 0;
		$notes   = array();
		$allowed = array();
		foreach ( $review['rules'] as $rule ) {
			if ( 'safe' === $rule['class'] || ( $allow_risky && 'risky' === $rule['class'] ) ) {
				$allowed[ $rule['directive'] . '|' . $rule['source'] ] = $rule;
			}
		}

		foreach ( $chosen as $key ) {
			if ( ! is_string( $key ) || ! isset( $allowed[ $key ] ) ) {
				++$skipped;
				continue;
			}
			$rule   = $allowed[ $key ];
			$source = Source_Validator::normalize( $rule['source'] );
			// A rule that became present through an earlier rule of the same import is skipped by add_to_field().
			$result     = Source_Adopter::add_to_field( $directives, $rule['directive'], $source );
			$directives = $result['directives'];
			if ( array() !== $result['notes'] ) {
				$notes[ $rule['directive'] ] = $result['notes'];
			}
			++$added;
		}

		return array(
			'directives' => $directives,
			'added'      => $added,
			'skipped'    => $skipped,
			'notes'      => $notes,
		);
	}
}
