<?php
/**
 * Recognises front-end editors (Customizer preview, page builders).
 *
 * An enforced policy blocks the inline code these editors inject, so the editor would break. The
 * header is therefore not sent inside an editor, and only for users who may edit (a visitor who
 * adds a parameter to the address still gets the header).
 *
 * The detection uses the parameters and functions the builders use for their editor view. It has
 * been checked with test doubles only, not with the real builders (see docs/ARCHITECTURE.md).
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builder detector.
 */
final class Builder_Detector {

	/**
	 * Query parameter => value that marks the editor view ("" means: any value).
	 *
	 * @var array<string, array{0: string, 1: string}> Parameter => array( builder, expected value ).
	 */
	const PARAMETERS = array(
		'elementor-preview' => array( 'Elementor', '' ),
		'et_fb'             => array( 'Divi', '1' ),
		'fl_builder'        => array( 'Beaver Builder', '' ),
		'bricks'            => array( 'Bricks', 'run' ),
		'ct_builder'        => array( 'Oxygen', 'true' ),
		'vc_editable'       => array( 'WPBakery', 'true' ),
		'tve'               => array( 'Thrive', 'true' ),
		'brizy-edit'        => array( 'Brizy', '' ),
		'brizy-edit-iframe' => array( 'Brizy', '' ),
		'fb-edit'           => array( 'Avada', '1' ),
	);

	/**
	 * Name of the editor the current request belongs to, or an empty string.
	 *
	 * @param array<string, mixed>|null $query Query parameters; null reads $_GET.
	 * @return string "Customizer", a builder name or "".
	 */
	public static function active_editor( $query = null ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}

		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return 'Customizer';
		}

		if ( null === $query ) {
			$query = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only detection, nothing is stored or output.
		}
		foreach ( self::PARAMETERS as $parameter => $rule ) {
			if ( ! isset( $query[ $parameter ] ) ) {
				continue;
			}
			$value = is_scalar( $query[ $parameter ] ) ? (string) $query[ $parameter ] : '';
			if ( '' === $rule[1] || $value === $rule[1] ) {
				return $rule[0];
			}
		}

		// Functions of the builders themselves (only called when the builder is installed).
		if ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
			return 'Divi';
		}
		if ( class_exists( '\FLBuilderModel' ) && is_callable( array( '\FLBuilderModel', 'is_builder_active' ) ) && \FLBuilderModel::is_builder_active() ) {
			return 'Beaver Builder';
		}
		if ( function_exists( 'vc_is_page_editable' ) && vc_is_page_editable() ) {
			return 'WPBakery';
		}

		return '';
	}
}
