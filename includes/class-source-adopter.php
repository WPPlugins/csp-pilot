<?php
/**
 * "Adopt source": turns a report into a policy rule (with preview).
 *
 * Pure PHP, no WordPress dependency. Returns codes only; the admin layer translates them.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Source adopter.
 */
final class Source_Adopter {

	/**
	 * Reported (effective) directive => editor field.
	 *
	 * @var array<string, string>
	 */
	const FIELD_MAP = array(
		'script-src'      => 'script-src',
		'script-src-elem' => 'script-src',
		'script-src-attr' => 'script-src',
		'style-src'       => 'style-src',
		'style-src-elem'  => 'style-src',
		'style-src-attr'  => 'style-src',
		'img-src'         => 'img-src',
		'font-src'        => 'font-src',
		'connect-src'     => 'connect-src',
		'frame-src'       => 'frame-src',
		'media-src'       => 'media-src',
		'worker-src'      => 'worker-src',
		'object-src'      => 'object-src',
		'form-action'     => 'form-action',
	);

	/**
	 * Fields that fall back to default-src when they are empty.
	 *
	 * @var string[]
	 */
	const INHERITING_FIELDS = array( 'script-src', 'style-src', 'img-src', 'font-src', 'connect-src', 'frame-src', 'media-src', 'worker-src', 'object-src' );

	/**
	 * Scheme sources that can be adopted with a button, and the fields that may take them. They do not
	 * open the policy in these fields (blob: for workers and media, data: for images and fonts).
	 *
	 * @var array<string, string[]>
	 */
	const SCHEME_FIELDS = array(
		'blob' => array( 'worker-src', 'img-src', 'media-src' ),
		'data' => array( 'img-src', 'font-src', 'media-src' ),
	);

	/**
	 * Editor field for a reported directive.
	 *
	 * @param string $effective_directive Reported directive.
	 * @return string Empty when the directive has no field.
	 */
	public static function target_field( $effective_directive ) {
		return isset( self::FIELD_MAP[ $effective_directive ] ) ? self::FIELD_MAP[ $effective_directive ] : '';
	}

	/**
	 * Can the report be adopted with a button (a field exists and the kind of source fits)?
	 *
	 * @param string $effective_directive Reported directive.
	 * @param string $blocked             Reduced blocked value.
	 * @return bool
	 */
	public static function is_adoptable( $effective_directive, $blocked ) {
		$field = self::target_field( (string) $effective_directive );
		if ( '' === $field ) {
			return false;
		}
		$kind = self::classify_blocked( $blocked );
		if ( isset( self::SCHEME_FIELDS[ $kind ] ) ) {
			return in_array( $field, self::SCHEME_FIELDS[ $kind ], true );
		}
		return 'host' === $kind;
	}

	/**
	 * What kind of blocked value is this?
	 *
	 * @param string $blocked Reduced blocked value.
	 * @return string "host", "inline", "eval", "data", "blob", "extension" or "other".
	 */
	public static function classify_blocked( $blocked ) {
		$blocked = (string) $blocked;
		if ( in_array( $blocked, array( 'inline', 'eval', 'data', 'blob' ), true ) ) {
			return $blocked;
		}
		if ( 1 === preg_match( '/(?:^|-)extension$/', $blocked ) || in_array( $blocked, array( 'chrome', 'resource', 'safari-web-extension' ), true ) ) {
			return 'extension';
		}
		if ( 'other' === $blocked || in_array( $blocked, Report_Parser::BLOCKED_KEYWORDS, true ) ) {
			return 'other';
		}
		$source = self::build_source( $blocked );
		if ( '' !== $source && Source_Validator::is_host_source( $source ) ) {
			return 'host';
		}
		return 'other';
	}

	/**
	 * Source expression for a reduced blocked host.
	 *
	 * @param string $blocked Reduced blocked value ("host", "host:port" or "wss://host").
	 * @return string Empty when not usable.
	 */
	public static function build_source( $blocked ) {
		$blocked = strtolower( (string) $blocked );
		if ( '' === $blocked ) {
			return '';
		}
		if ( 1 === preg_match( '/^(?:ws|wss):\/\//', $blocked ) ) {
			return $blocked;
		}
		if ( false !== strpos( $blocked, '/' ) ) {
			return '';
		}
		if ( false !== strpos( $blocked, ':' ) && 1 !== preg_match( '/^[a-z0-9.\-]+:\d{1,5}$/', $blocked ) ) {
			return '';
		}
		return 'https://' . $blocked;
	}

	/**
	 * Adds one source to a directive, keeping everything that works today working.
	 *
	 * An empty directive that falls back to default-src first gets the values of default-src; a lone
	 * 'none' is replaced (it cannot be combined). Nothing is removed otherwise.
	 *
	 * @param array<string, string[]> $directives Current directives.
	 * @param string                  $field      Directive field.
	 * @param string                  $source     Valid source.
	 * @return array{directives: array<string, string[]>, notes: string[]} Notes: inherited_default, was_unrestricted, replaced_none.
	 */
	public static function add_to_field( array $directives, $field, $source ) {
		$notes   = array();
		$current = isset( $directives[ $field ] ) && is_array( $directives[ $field ] ) ? array_values( $directives[ $field ] ) : array();
		if ( in_array( $source, $current, true ) ) {
			return array(
				'directives' => $directives,
				'notes'      => $notes,
			);
		}
		$base = $current;

		if ( array() === $base && in_array( $field, self::INHERITING_FIELDS, true ) ) {
			$default = isset( $directives['default-src'] ) && is_array( $directives['default-src'] ) ? array_values( $directives['default-src'] ) : array();
			if ( array() !== $default ) {
				// The field is empty, so the browser uses default-src. Copy it, then add the source.
				$base    = $default;
				$notes[] = 'inherited_default';
			} else {
				// Nothing restricted so far. A new directive would restrict everything else.
				$base    = array( "'self'" );
				$notes[] = 'was_unrestricted';
			}
		}

		if ( array( "'none'" ) === $base ) {
			$base    = array();
			$notes[] = 'replaced_none';
		}

		$directives[ $field ] = array_merge( $base, array( $source ) );
		return array(
			'directives' => $directives,
			'notes'      => $notes,
		);
	}

	/**
	 * Builds a preview of adding the blocked source to the policy.
	 *
	 * @param array<string, string[]> $directives Current directives.
	 * @param string                  $effective  Reported (effective) directive.
	 * @param string                  $blocked    Reduced blocked value.
	 * @param string                  $file       Path of one file on the host (from a site scan); when given,
	 *                                            only this file is allowed instead of the whole host.
	 * @return array{ok: bool, error: string, field: string, source: string, before: string[], after: string[], notes: string[], directives: array<string, string[]>}
	 *         Error codes: no_field, not_adoptable (with kind in "kind"), risky_source (with the reason in "kind"), invalid_source, already_present, already_covered.
	 */
	public static function preview( array $directives, $effective, $blocked, $file = '' ) {
		$result = array(
			'ok'         => false,
			'error'      => '',
			'kind'       => '',
			'field'      => '',
			'source'     => '',
			'before'     => array(),
			'after'      => array(),
			'notes'      => array(),
			'directives' => $directives,
		);

		$field = self::target_field( (string) $effective );
		if ( '' === $field ) {
			$result['error'] = 'no_field';
			return $result;
		}
		$result['field'] = $field;

		$kind = self::classify_blocked( $blocked );
		if ( isset( self::SCHEME_FIELDS[ $kind ] ) && in_array( $field, self::SCHEME_FIELDS[ $kind ], true ) ) {
			$source = $kind . ':';
		} elseif ( 'host' !== $kind ) {
			$result['error'] = 'not_adoptable';
			$result['kind']  = $kind;
			return $result;
		} else {
			$source = Source_Validator::normalize( self::build_source( $blocked ) );
			if ( '' !== $source && '' !== (string) $file ) {
				// One exact file instead of the whole host (the path keeps its case).
				$source = Source_Validator::normalize( $source . $file );
			}
		}

		$code = Source_Validator::check( $field, $source, true );
		if ( '' !== $code ) {
			// Broad values in a guarded directive are refused (see Source_Validator::risk()).
			$result['error'] = in_array( $code, array( 'risky_scheme', 'too_broad', 'public_host' ), true ) ? 'risky_source' : 'invalid_source';
			$result['kind']  = $code;
			return $result;
		}
		$result['source'] = $source;

		$current = isset( $directives[ $field ] ) && is_array( $directives[ $field ] ) ? array_values( $directives[ $field ] ) : array();
		if ( in_array( $source, $current, true ) ) {
			$result['error']  = 'already_present';
			$result['before'] = $current;
			return $result;
		}

		$result['before'] = $current;
		if ( in_array( 'https:', $current, true ) && 0 === strpos( $source, 'https://' ) ) {
			// Every https address is allowed already, adding one host changes nothing.
			$result['error'] = 'already_covered';
			return $result;
		}
		$added           = self::add_to_field( $directives, $field, $source );
		$after           = $added['directives'][ $field ];
		$result['notes'] = $added['notes'];

		$result['after']                = $after;
		$result['directives'][ $field ] = $after;
		$result['ok']                   = true;
		return $result;
	}
}
