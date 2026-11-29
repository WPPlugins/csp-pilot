<?php
/**
 * Presets for common services: the hosts a service needs, in the right directives.
 *
 * Pure PHP, no WordPress dependency.
 *
 * Every entry names its source (the official documentation of the service) and the date it was
 * checked. There is no entry without a source: hosts come from documentation, not from memory.
 * Hosts change, so a preset is a starting point; the reports show what is still missing.
 *
 * Services whose own documentation does not name the hosts per directive, or that need a whole
 * public domain for scripts, are deliberately not included (see docs/ARCHITECTURE.md).
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Presets.
 */
final class Presets {

	/**
	 * The presets.
	 *
	 * @return array<string, array{name: string, directives: array<string, string[]>, source: string, checked: string}>
	 */
	public static function all() {
		// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Host names for a Content Security Policy allow-list and the documentation pages they come from. The plugin never loads or fetches anything from these addresses; it only writes the host names into the policy header when the operator confirms.
		return array(
			'google-analytics'     => array(
				'name'       => 'Google Analytics 4 (via Google tag)',
				'directives' => array(
					'script-src'  => array( 'https://www.googletagmanager.com' ),
					'img-src'     => array( 'https://www.googletagmanager.com', 'https://*.google-analytics.com' ),
					'connect-src' => array( 'https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.google.com' ),
				),
				'source'     => 'https://developers.google.com/tag-platform/security/guides/csp (section "Google Analytics")',
				'checked'    => '2026-11-18',
			),
			'google-tag-manager'   => array(
				'name'       => 'Google Tag Manager (container tag)',
				'directives' => array(
					'script-src'  => array( 'https://www.googletagmanager.com' ),
					'img-src'     => array( 'https://www.googletagmanager.com' ),
					'connect-src' => array( 'https://www.googletagmanager.com', 'https://www.google.com' ),
				),
				'source'     => 'https://developers.google.com/tag-platform/security/guides/csp (section "Enable the container tag")',
				'checked'    => '2026-11-18',
			),
			'google-recaptcha'     => array(
				'name'       => 'Google reCAPTCHA',
				'directives' => array(
					'script-src'  => array( 'https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/' ),
					'frame-src'   => array( 'https://www.google.com/recaptcha/', 'https://recaptcha.google.com/recaptcha/' ),
					'connect-src' => array( 'https://www.google.com/recaptcha/' ),
				),
				'source'     => 'https://developers.google.com/recaptcha/docs/faq (question "I\'m using Content-Security-Policy (CSP)")',
				'checked'    => '2026-11-18',
			),
			'cloudflare-analytics' => array(
				'name'       => 'Cloudflare Web Analytics',
				'directives' => array(
					'script-src'  => array( 'https://static.cloudflareinsights.com' ),
					'connect-src' => array( 'https://cloudflareinsights.com' ),
				),
				'source'     => 'https://developers.cloudflare.com/web-analytics/faq/ (question "What do I need to add to my Content Security Policy (CSP)?"). The page names the file https://static.cloudflareinsights.com/beacon.min.js; the whole host is allowed here because the address of an automatically injected beacon can carry a version suffix after the file name, which a path source would not match. The host serves the Cloudflare beacon.',
				'checked'    => '2026-11-18',
			),
			'google-fonts'         => array(
				'name'       => 'Google Fonts',
				'directives' => array(
					'style-src' => array( 'https://fonts.googleapis.com' ),
					'font-src'  => array( 'https://fonts.gstatic.com' ),
				),
				'source'     => 'https://developers.google.com/maps/documentation/javascript/content-security-policy (example policy with style-src fonts.googleapis.com and font-src fonts.gstatic.com); the same hosts appear in https://developers.google.com/tag-platform/security/guides/csp (section "Preview Mode")',
				'checked'    => '2026-11-18',
			),
			'youtube'              => array(
				'name'       => 'YouTube (embedded videos)',
				'directives' => array(
					'frame-src' => array( 'https://www.youtube.com' ),
				),
				'source'     => 'https://developers.google.com/youtube/iframe_api_reference (the embed code loads https://www.youtube.com/embed/ in an iframe)',
				'checked'    => '2026-11-18',
			),
			'vimeo'                => array(
				'name'       => 'Vimeo (embedded videos)',
				'directives' => array(
					'frame-src' => array( 'https://player.vimeo.com' ),
				),
				'source'     => 'https://vimeo.zendesk.com/hc/en-us/articles/115004485728 (the embed code loads https://player.vimeo.com/video/ in an iframe)',
				'checked'    => '2026-11-18',
			),
		);
		// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
	}

	/**
	 * One preset.
	 *
	 * @param string $id Preset id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Preview of applying a preset. Only adds, never removes (except that a lone 'none' is replaced).
	 *
	 * @param array<string, string[]> $directives Current directives.
	 * @param string                  $id         Preset id.
	 * @return array{ok: bool, error: string, added: array<string, string[]>, present: array<string, string[]>, notes: array<string, string[]>, directives: array<string, string[]>}
	 *         Error codes: unknown, invalid_entry, nothing_to_add.
	 */
	public static function preview( array $directives, $id ) {
		$result = array(
			'ok'         => false,
			'error'      => '',
			'added'      => array(),
			'present'    => array(),
			'notes'      => array(),
			'directives' => $directives,
		);

		$preset = self::get( (string) $id );
		if ( null === $preset ) {
			$result['error'] = 'unknown';
			return $result;
		}

		$after = $directives;
		foreach ( $preset['directives'] as $name => $sources ) {
			$current = isset( $after[ $name ] ) && is_array( $after[ $name ] ) ? array_values( $after[ $name ] ) : array();
			$base    = $current;
			$new     = array();

			foreach ( $sources as $source ) {
				$source = Source_Validator::normalize( $source );
				if ( '' !== Source_Validator::check( $name, $source, true ) ) {
					$result['error'] = 'invalid_entry';
					return $result;
				}
				if ( in_array( $source, $current, true ) || ( in_array( 'https:', $current, true ) && 0 === strpos( $source, 'https://' ) ) ) {
					$result['present'][ $name ][] = $source;
					continue;
				}
				$new[] = $source;
			}
			if ( array() === $new ) {
				continue;
			}

			if ( array() === $base && in_array( $name, Source_Adopter::INHERITING_FIELDS, true ) ) {
				$default                    = isset( $after['default-src'] ) && is_array( $after['default-src'] ) ? array_values( $after['default-src'] ) : array();
				$base                       = array() !== $default ? $default : array( "'self'" );
				$result['notes'][ $name ][] = array() !== $default ? 'inherited_default' : 'was_unrestricted';
			}
			if ( array( "'none'" ) === $base ) {
				$base                       = array();
				$result['notes'][ $name ][] = 'replaced_none';
			}

			$after[ $name ]           = array_merge( $base, $new );
			$result['added'][ $name ] = $new;
		}

		if ( array() === $result['added'] ) {
			$result['error']      = 'nothing_to_add';
			$result['directives'] = $directives;
			return $result;
		}

		$result['directives'] = $after;
		$result['ok']         = true;
		return $result;
	}
}
