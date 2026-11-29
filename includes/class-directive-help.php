<?php
/**
 * Explanations for each directive in the editor.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Directive help texts.
 */
final class Directive_Help {

	/**
	 * Help for one directive.
	 *
	 * @param string $directive Directive name.
	 * @return array{what: string, when: string, risk: string}
	 */
	public static function get( $directive ) {
		$all = self::all();
		return isset( $all[ $directive ] ) ? $all[ $directive ] : array(
			'what' => '',
			'when' => '',
			'risk' => '',
		);
	}

	/**
	 * All help texts.
	 *
	 * @return array<string, array{what: string, when: string, risk: string}>
	 */
	public static function all() {
		return array(
			'default-src'     => array(
				'what' => __( 'The fallback for all content types that have no directive of their own (scripts, styles, images, fonts, connections, frames, media, objects). It does not apply to base-uri, form-action and frame-ancestors.', 'csp-pilot' ),
				'when' => __( 'Rarely. Keep \'self\' here and add sources only in the more specific directives, so that every allowance stays as narrow as possible.', 'csp-pilot' ),
				'risk' => __( 'Every host you add here is allowed for everything that falls back to it. A very broad value (for example https:) makes the whole policy almost meaningless.', 'csp-pilot' ),
			),
			'script-src'      => array(
				'what' => __( 'Where JavaScript may be loaded from, and whether scripts written directly into the page (inline scripts) are allowed.', 'csp-pilot' ),
				'when' => __( 'When a report shows a script from a third party that you want to keep, for example analytics, chat or maps.', 'csp-pilot' ),
				'risk' => __( 'Every host you add can run code on your pages with full access to them. \'unsafe-inline\' lets any inline script run, including injected ones. Most WordPress themes and plugins still print inline scripts, so many sites need it for now; getting rid of it would need nonces or hashes (one-time tokens or fingerprints that mark single inline scripts as allowed), which this plugin does not offer.', 'csp-pilot' ),
			),
			'style-src'       => array(
				'what' => __( 'Where stylesheets may be loaded from, and whether styles written directly into the page (style tags and style attributes) are allowed.', 'csp-pilot' ),
				'when' => __( 'When a stylesheet of a font or widget service is blocked.', 'csp-pilot' ),
				'risk' => __( '\'unsafe-inline\' for styles is a smaller risk than for scripts, but not none. Many themes and page builders do not work without it.', 'csp-pilot' ),
			),
			'img-src'         => array(
				'what' => __( 'Where images may be loaded from. data: allows small images that are embedded in the page code itself.', 'csp-pilot' ),
				'when' => __( 'When images from a third party are blocked, for example avatars, maps or a tracking pixel.', 'csp-pilot' ),
				'risk' => __( 'An image request can carry data in its address (a tracking pixel is a tiny image used to count visits). The template “Basis” allows https: because WordPress sites load images from many places (for example Gravatar). That also lets a script send data to any https server through an image request. For a stricter policy, replace https: by named hosts.', 'csp-pilot' ),
			),
			'font-src'        => array(
				'what' => __( 'Where web fonts may be loaded from.', 'csp-pilot' ),
				'when' => __( 'When fonts from a font service or a CDN are blocked.', 'csp-pilot' ),
				'risk' => __( 'Low. If you can, host fonts on your own site instead of allowing a third party.', 'csp-pilot' ),
			),
			'connect-src'     => array(
				'what' => __( 'Where the page may send requests to with JavaScript (fetch, XMLHttpRequest, WebSocket, sendBeacon). This is the directive that limits where data can leave your page through scripts.', 'csp-pilot' ),
				'when' => __( 'When analytics, a form service or an API of a third party is blocked.', 'csp-pilot' ),
				'risk' => __( 'The most important directive against data leaks by compromised third-party scripts: every host you add is a place data can be sent to. Add only hosts you need and trust.', 'csp-pilot' ),
			),
			'frame-src'       => array(
				'what' => __( 'Which pages may be shown inside your pages in a frame (iframe), for example videos, maps or booking widgets.', 'csp-pilot' ),
				'when' => __( 'When embedded content is blocked.', 'csp-pilot' ),
				'risk' => __( 'Embedded pages run in their own context, but a very broad value lets any page be embedded.', 'csp-pilot' ),
			),
			'media-src'       => array(
				'what' => __( 'Where audio and video files may be loaded from.', 'csp-pilot' ),
				'when' => __( 'When audio or video from a third party is blocked.', 'csp-pilot' ),
				'risk' => __( 'Low.', 'csp-pilot' ),
			),
			'worker-src'      => array(
				'what' => __( 'Where background workers (JavaScript that runs in a separate thread, also shared workers and service workers) may be loaded from. WordPress itself starts a worker from a blob: address to test emoji support, which is why the template allows blob: here.', 'csp-pilot' ),
				'when' => __( 'When a report names worker-src, for example for blob (the emoji test of WordPress) or for a chat or map service.', 'csp-pilot' ),
				'risk' => __( 'A worker runs code, so a broad value here is as risky as in script-src. blob: is accepted because a blob: address can only be created by code that already runs on your page.', 'csp-pilot' ),
			),
			'object-src'      => array(
				'what' => __( 'Where plugins and <object> or <embed> content may be loaded from. Browsers no longer ship the old plugins.', 'csp-pilot' ),
				'when' => __( 'Almost never. \'none\' is the recommended value.', 'csp-pilot' ),
				'risk' => __( 'Allowing sources here only enlarges the attack surface.', 'csp-pilot' ),
			),
			'base-uri'        => array(
				'what' => __( 'Which addresses the <base> tag may set. This directive does not fall back to default-src.', 'csp-pilot' ),
				'when' => __( 'Almost never; \'self\' is the usual value.', 'csp-pilot' ),
				'risk' => __( 'If it is empty, an injected <base> tag could redirect all relative links and scripts to a foreign server.', 'csp-pilot' ),
			),
			'form-action'     => array(
				'what' => __( 'Where forms may be sent to. This directive does not fall back to default-src.', 'csp-pilot' ),
				'when' => __( 'When a form sends its data to an external service, for example a newsletter or payment provider.', 'csp-pilot' ),
				'risk' => __( 'If it is empty, an injected form could send what visitors type to any server.', 'csp-pilot' ),
			),
			'frame-ancestors' => array(
				'what' => __( 'Which pages may show your site inside a frame. This protects against clickjacking (tricking visitors into clicking on something hidden in a frame), replaces X-Frame-Options in modern browsers and does not fall back to default-src.', 'csp-pilot' ),
				'when' => __( 'When your site is meant to be shown inside another site (for example a customer\'s site or a preview tool).', 'csp-pilot' ),
				'risk' => __( '\'self\' or \'none\' also stops legitimate foreign embedding. Browsers handle this directive differently in Report-Only mode (Safari ignores it there).', 'csp-pilot' ),
			),
		);
	}

	/**
	 * Warning for risky keywords in a list of sources.
	 *
	 * @param string[] $values    Sources of a directive.
	 * @param string   $directive Directive name (to recognise broad values in guarded directives).
	 * @return string[] Warning texts.
	 */
	public static function warnings( array $values, $directive = '' ) {
		$warnings = array();
		if ( '' !== $directive ) {
			foreach ( $values as $value ) {
				$risk = Source_Validator::risk( $directive, Source_Validator::normalize( (string) $value ) );
				if ( '' !== $risk ) {
					/* translators: %s: the stored source */
					$warnings[] = sprintf( __( '%s is very broad for this directive and practically switches the policy off here. It was saved earlier or confirmed knowingly. Name the hosts you need instead.', 'csp-pilot' ), $value );
				}
			}
		}
		if ( in_array( "'unsafe-inline'", $values, true ) ) {
			$warnings[] = __( '\'unsafe-inline\' allows every inline script or style, including injected ones. It is a compromise because many themes and plugins need it. It weakens protection against injected code, but it does not affect the limit on where data can be sent (connect-src).', 'csp-pilot' );
		}
		if ( in_array( "'unsafe-eval'", $values, true ) ) {
			$warnings[] = __( '\'unsafe-eval\' allows code to be created from text (eval and similar). Some libraries need it, but it makes injected code easier to run. Use it only if a report shows that something really needs it.', 'csp-pilot' );
		}
		if ( in_array( "'strict-dynamic'", $values, true ) ) {
			$warnings[] = __( '\'strict-dynamic\' only makes sense together with nonces or hashes, which this plugin does not create. Browsers that know it ignore all host names and \'unsafe-inline\' in the same directive. In Enforce mode this would most likely block your scripts.', 'csp-pilot' );
		}
		return $warnings;
	}
}
