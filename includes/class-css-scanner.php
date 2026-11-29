<?php
/**
 * Reads the addresses a style sheet refers to (fonts, images, imports).
 *
 * Pure PHP, nothing is executed. It reads url(...) and @import; it does not interpret the rest of
 * the CSS. Only the style sheets of the own site are ever passed in here.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSS scanner.
 */
final class Css_Scanner {

	/**
	 * Addresses read per style sheet.
	 */
	const MAX_RESOURCES = 500;

	/**
	 * Resources of a style sheet.
	 *
	 * @param string $css            CSS text.
	 * @param string $stylesheet_url Absolute URL of the style sheet (relative addresses are relative to it).
	 * @return array<int, array{directive: string, url: string}>
	 */
	public static function scan( $css, $stylesheet_url ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$out = array();

		$push = static function ( $directive, $reference ) use ( &$out, $stylesheet_url ) {
			if ( count( $out ) >= Css_Scanner::MAX_RESOURCES ) {
				return;
			}
			$url = Page_Parser::resolve( trim( $reference, " \t\r\n\"'" ), $stylesheet_url );
			if ( '' !== $url ) {
				$out[] = array(
					'directive' => $directive,
					'url'       => $url,
				);
			}
		};

		// Imports of other style sheets (two notations).
		if ( preg_match_all( '/@import\s+(?:url\(\s*([^)]*?)\s*\)|("[^"]*"|\'[^\']*\'))/i', $css, $imports, PREG_SET_ORDER ) ) {
			foreach ( $imports as $import ) {
				$push( 'style-src', '' !== $import[1] ? $import[1] : $import[2] );
			}
		}
		$css = (string) preg_replace( '/@import[^;]*;/i', '', $css );

		// Font files in @font-face blocks.
		$without_fonts = $css;
		if ( preg_match_all( '/@font-face\s*\{([^}]*)\}/i', $css, $blocks ) ) {
			foreach ( $blocks[1] as $block ) {
				if ( preg_match_all( '/url\(\s*([^)]*?)\s*\)/i', $block, $urls ) ) {
					foreach ( $urls[1] as $reference ) {
						$push( 'font-src', $reference );
					}
				}
			}
			$without_fonts = (string) preg_replace( '/@font-face\s*\{[^}]*\}/i', '', $css );
		}

		// Everything else with url(...) is an image.
		if ( preg_match_all( '/url\(\s*([^)]*?)\s*\)/i', $without_fonts, $urls ) ) {
			foreach ( $urls[1] as $reference ) {
				$push( 'img-src', $reference );
			}
		}

		return $out;
	}
}
