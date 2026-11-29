<?php
/**
 * Network defaults for a multisite network: sources that every site of the network gets in its policy.
 *
 * Each site keeps its own policy, mode and reports. The network administrator adds hosts that all
 * sites need (a shared analytics host, a common font host); the sites cannot remove them. Network
 * defaults only add: 'none', 'strict-dynamic' and everything the guard refuses are not accepted.
 * A network default that creates a directive on a site first copies what the site inherited for it
 * from default-src, so adding one never blocks the site's own resources.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network defaults.
 */
final class Network_Defaults {

	/**
	 * Site option with the defaults (directive => sources).
	 */
	const OPTION = 'cspp_network_defaults';

	/**
	 * Slug of the page in the network admin.
	 */
	const SLUG = 'csp-pilot-network';

	/**
	 * Registers the hooks (multisite only).
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! is_multisite() ) {
			return;
		}
		add_filter( 'cspp_effective_directives', array( __CLASS__, 'merge' ) );
		add_action( 'network_admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'network_admin_edit_cspp_network_save', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * The stored defaults, always complete and type-safe.
	 *
	 * @return array<string, string[]>
	 */
	public static function get() {
		$stored   = get_site_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = array();
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			$values = isset( $stored[ $name ] ) && is_array( $stored[ $name ] ) ? array_values( array_filter( $stored[ $name ], 'is_string' ) ) : array();
			// Everything is validated again; nothing invalid reaches a header, whatever is stored.
			$defaults[ $name ] = array_values( array_diff( Source_Validator::filter_valid( $name, $values ), array( "'none'", "'strict-dynamic'" ) ) );
		}
		return $defaults;
	}

	/**
	 * Merges the network defaults into the directives of a site (filter "cspp_effective_directives").
	 *
	 * @param mixed $directives Directives of the site.
	 * @return mixed
	 */
	public static function merge( $directives ) {
		if ( ! is_array( $directives ) ) {
			return $directives;
		}
		return self::merge_into( $directives, self::get() );
	}

	/**
	 * Adds defaults to directives. default-src is handled first, so that directives created by a
	 * default inherit the already merged value of default-src.
	 *
	 * @param array<string, string[]> $directives Directives of the site.
	 * @param array<string, string[]> $defaults   Network defaults.
	 * @return array<string, string[]>
	 */
	public static function merge_into( array $directives, array $defaults ) {
		$order = array_merge( array( 'default-src' ), array_diff( Policy_Builder::DIRECTIVES, array( 'default-src' ) ) );
		foreach ( $order as $name ) {
			if ( empty( $defaults[ $name ] ) ) {
				continue;
			}
			foreach ( $defaults[ $name ] as $source ) {
				$added      = Source_Adopter::add_to_field( $directives, $name, $source );
				$directives = $added['directives'];
			}
		}
		return $directives;
	}

	/**
	 * Adds the page to the network admin.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'settings.php',
			__( 'CSP Pilot (network)', 'csp-pilot' ),
			__( 'CSP Pilot', 'csp-pilot' ),
			'manage_network_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'csp-pilot' ), '', array( 'response' => 403 ) );
		}
		$defaults = self::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of a whitelisted message code.
		$saved = isset( $_GET['cspp_saved'] ) ? sanitize_key( wp_unslash( $_GET['cspp_saved'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of a whitelisted value.
		$rejected = isset( $_GET['cspp_rejected'] ) ? preg_replace( '/[^a-z\-,]/', '', sanitize_text_field( wp_unslash( $_GET['cspp_rejected'] ) ) ) : '';

		echo '<div class="wrap cspp-wrap"><h1>' . esc_html__( 'CSP Pilot: network defaults', 'csp-pilot' ) . '</h1>';
		if ( '1' === $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The network defaults were saved.', 'csp-pilot' ) . '</p></div>';
		}
		if ( '' !== $rejected ) {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: %s: list of directive names */
					__( 'These fields were not saved because they contain invalid or not accepted sources: %s. The stored values are unchanged.', 'csp-pilot' ),
					$rejected
				)
			) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Each site of the network keeps its own policy, mode and reports, managed by its administrators. The sources below are added to the policy of every site, and site administrators cannot remove them. They only add: \'none\', \'strict-dynamic\' and values that practically switch a policy off (https:, data:, a whole top-level domain, a public CDN in scripts) are not accepted. A default that creates a directive on a site first copies what that site inherited from default-src, so adding one never blocks the site\'s own resources.', 'csp-pilot' ) . '</p>';
		echo '<form method="post" action="' . esc_url( network_admin_url( 'edit.php?action=cspp_network_save' ) ) . '">';
		wp_nonce_field( 'cspp_network_save' );
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			printf(
				'<p><label for="cspp-net-%1$s"><code>%1$s</code></label><br /><textarea id="cspp-net-%1$s" name="directives[%1$s]" rows="2" class="large-text code" spellcheck="false" autocomplete="off">%2$s</textarea></p>',
				esc_attr( $name ),
				esc_textarea( implode( "\n", $defaults[ $name ] ) )
			);
		}
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Saves the defaults (network admin form).
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'csp-pilot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cspp_network_save' );

		// Nonce was verified above.
		$input = array();
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			if ( isset( $_POST['directives'][ $name ] ) && is_string( $_POST['directives'][ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				// Sanitized by Source_Validator::sanitize_text(), then parsed and validated by Source_Validator::parse_list().
				$input[ $name ] = Source_Validator::sanitize_text( wp_unslash( $_POST['directives'][ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Source_Validator::sanitize_text().
			}
		}
		$result = self::sanitize( $input, self::get() );
		update_site_option( self::OPTION, $result['values'] );

		$args = array(
			'page'       => self::SLUG,
			'cspp_saved' => '1',
		);
		if ( array() !== $result['rejected'] ) {
			$args['cspp_rejected'] = implode( ',', $result['rejected'] );
		}
		wp_safe_redirect( add_query_arg( $args, network_admin_url( 'settings.php' ) ) );
		exit;
	}

	/**
	 * Validates submitted defaults. A field with an invalid value is not saved; the other fields are.
	 *
	 * @param array                   $input   Submitted texts by directive.
	 * @param array<string, string[]> $current Stored defaults.
	 * @return array{values: array<string, string[]>, rejected: string[]}
	 */
	public static function sanitize( array $input, array $current ) {
		$values   = $current;
		$rejected = array();
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			if ( ! isset( $input[ $name ] ) || ! is_string( $input[ $name ] ) ) {
				continue;
			}
			$parsed = Source_Validator::parse_list( $input[ $name ], $name, true );
			$bad    = array() !== $parsed['errors'] || array() !== array_intersect( $parsed['values'], array( "'none'", "'strict-dynamic'" ) );
			if ( $bad ) {
				$rejected[] = $name;
				continue;
			}
			$values[ $name ] = $parsed['values'];
		}
		return array(
			'values'   => $values,
			'rejected' => $rejected,
		);
	}
}
