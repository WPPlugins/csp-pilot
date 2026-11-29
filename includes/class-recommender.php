<?php
/**
 * Turns the result of the site scan into a short list of recommendations.
 *
 * Pure PHP, no WordPress dependency. It only reads: it decides what is worth showing and which of
 * the existing, confirmed actions fits (add a service preset, adopt one source, note inline code).
 * It never changes a setting.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recommender.
 */
final class Recommender {

	/**
	 * Most single sources shown as individual recommendations.
	 */
	const MAX_SOURCES = 8;

	/**
	 * Builds the recommendations.
	 *
	 * @param array                   $scan       Stored scan result (see Page_Scanner::last()).
	 * @param array<string, string[]> $directives Directives of the policy that is sent now.
	 * @return array{
	 *     presets: array<int, array{id: string, findings: array<int, array{directive: string, blocked: string}>}>, one entry per service that would allow something the scan found; a service that shares an address with another one appears next to it,
	 *     sources: array<int, array{directive: string, blocked: string, hits: int, pages: string[], file: string, kind: string, adoptable: bool}>,
	 *     more_sources: int,
	 *     inline: array{scripts: int, styles: int, handlers: int, style_attrs: int, scripts_blocked: bool, styles_blocked: bool},
	 *     foreign_policies: int,
	 *     unreadable: bool
	 * }
	 */
	public static function build( array $scan, array $directives ) {
		$result = array(
			'presets'          => array(),
			'sources'          => array(),
			'more_sources'     => 0,
			'inline'           => array(
				'scripts'         => 0,
				'styles'          => 0,
				'handlers'        => 0,
				'style_attrs'     => 0,
				'scripts_blocked' => false,
				'styles_blocked'  => false,
			),
			'foreign_policies' => 0,
			'unreadable'       => false,
		);

		$pages_ok = 0;
		foreach ( isset( $scan['pages'] ) && is_array( $scan['pages'] ) ? $scan['pages'] : array() as $page ) {
			if ( isset( $page['status'] ) && 'ok' === $page['status'] ) {
				++$pages_ok;
			}
		}
		$result['unreadable'] = 0 === $pages_ok;

		// Only what the policy that is sent now would block; the draft has its own decision.
		$findings = array();
		foreach ( isset( $scan['findings'] ) && is_array( $scan['findings'] ) ? $scan['findings'] : array() as $finding ) {
			if ( isset( $finding['scope'] ) && 'policy' === $finding['scope'] ) {
				$findings[] = $finding;
			}
		}

		// A service is recommended when it would allow something the scan found. Several services can
		// use the same address (Google Analytics and Tag Manager share one), so a finding may belong
		// to more than one of them; the operator knows which one the site really uses.
		$claimed = array();
		foreach ( Presets::all() as $id => $preset ) {
			$matched = array();
			foreach ( $findings as $index => $finding ) {
				if ( self::preset_covers( $preset, $finding ) ) {
					$matched[ $index ] = array(
						'directive' => $finding['directive'],
						'blocked'   => $finding['blocked'],
					);
				}
			}
			// Only when applying it would really change something.
			if ( array() === $matched || ! Presets::preview( $directives, $id )['ok'] ) {
				continue;
			}
			foreach ( array_keys( $matched ) as $index ) {
				$claimed[ $index ] = true;
			}
			$result['presets'][] = array(
				'id'       => $id,
				'findings' => array_values( $matched ),
			);
		}

		$sources = array();
		foreach ( $findings as $index => $finding ) {
			if ( isset( $claimed[ $index ] ) ) {
				continue;
			}
			$sources[] = array(
				'directive' => $finding['directive'],
				'blocked'   => $finding['blocked'],
				'hits'      => (int) $finding['hits'],
				'pages'     => isset( $finding['pages'] ) ? (array) $finding['pages'] : array(),
				'file'      => isset( $finding['file'] ) ? (string) $finding['file'] : '',
				'kind'      => Source_Adopter::classify_blocked( $finding['blocked'] ),
				'adoptable' => Source_Adopter::is_adoptable( $finding['directive'], $finding['blocked'] ),
			);
		}
		if ( count( $sources ) > self::MAX_SOURCES ) {
			$result['more_sources'] = count( $sources ) - self::MAX_SOURCES;
			$sources                = array_slice( $sources, 0, self::MAX_SOURCES );
		}
		$result['sources'] = $sources;

		if ( isset( $scan['inline'] ) && is_array( $scan['inline'] ) ) {
			foreach ( array( 'scripts', 'styles', 'handlers', 'style_attrs' ) as $key ) {
				$result['inline'][ $key ] = isset( $scan['inline'][ $key ] ) ? (int) $scan['inline'][ $key ] : 0;
			}
		}
		$result['inline']['scripts_blocked'] = ( $result['inline']['scripts'] + $result['inline']['handlers'] ) > 0 && ! self::allows_inline( $directives, 'script-src' );
		$result['inline']['styles_blocked']  = ( $result['inline']['styles'] + $result['inline']['style_attrs'] ) > 0 && ! self::allows_inline( $directives, 'style-src' );

		$foreign = array_merge(
			isset( $scan['policies'] ) ? (array) $scan['policies'] : array(),
			isset( $scan['meta_policies'] ) ? (array) $scan['meta_policies'] : array()
		);

		$result['foreign_policies'] = count( $foreign );
		return $result;
	}

	/**
	 * The settings that matter at the start, each with the recommended value and whether the
	 * current value already matches.
	 *
	 * Nothing here pushes to Enforce: that decision stays with the operator (step 5).
	 *
	 * @param array $settings Settings (see Settings::get()).
	 * @return array<int, array{key: string, ok: bool, recommended: string, current: string}>
	 *         Values are codes the view turns into words: "report-only" / "enforce" / "off" and "on" / "off".
	 */
	public static function settings_advice( array $settings ) {
		$mode = isset( $settings['mode'] ) ? (string) $settings['mode'] : Settings::MODE_REPORT_ONLY;
		$flag = static function ( $key ) use ( $settings ) {
			return ! empty( $settings[ $key ] ) ? 'on' : 'off';
		};

		$advice   = array();
		$advice[] = array(
			'key'         => 'mode',
			'ok'          => Settings::MODE_OFF !== $mode,
			'recommended' => Settings::MODE_REPORT_ONLY,
			'current'     => $mode,
		);
		foreach ( array( 'skip_admins', 'skip_builders', 'drop_extensions' ) as $key ) {
			$advice[] = array(
				'key'         => $key,
				'ok'          => 'on' === $flag( $key ),
				'recommended' => 'on',
				'current'     => $flag( $key ),
			);
		}
		return $advice;
	}

	/**
	 * Does one entry of a preset allow what the scan found?
	 *
	 * @param array $preset  Preset.
	 * @param array $finding Finding (directive, blocked, file).
	 * @return bool
	 */
	private static function preset_covers( array $preset, array $finding ) {
		if ( ! isset( $preset['directives'][ $finding['directive'] ] ) ) {
			return false;
		}
		$base = Source_Adopter::build_source( $finding['blocked'] );
		if ( '' === $base ) {
			return false;
		}
		$file = isset( $finding['file'] ) ? (string) $finding['file'] : '';
		$url  = $base . ( '' !== $file ? $file : '/' );
		// The document address only matters for 'self' and scheme-less sources; presets have neither.
		return Source_Matcher::allows( $preset['directives'][ $finding['directive'] ], $url, 'https://document.invalid/' );
	}

	/**
	 * Does the directive (with its fallback) allow inline code?
	 *
	 * @param array<string, string[]> $directives Directives.
	 * @param string                  $directive  script-src or style-src.
	 * @return bool
	 */
	private static function allows_inline( array $directives, $directive ) {
		$sources = Source_Matcher::effective_sources( $directives, $directive );
		return null === $sources || in_array( "'unsafe-inline'", $sources, true );
	}
}
