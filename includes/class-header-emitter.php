<?php
/**
 * Sends the Content-Security-Policy headers.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header emitter.
 */
final class Header_Emitter {

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'send_headers', array( $this, 'send' ) );
	}

	/**
	 * Reason why no header is sent, or null when it is.
	 *
	 * @return string|null Reason code: constant, mode_off, admin_area, login, ajax, rest, cron, xmlrpc, admin_user,
	 *                     builder, filter.
	 */
	public function skip_reason() {
		if ( Settings::is_disabled_by_constant() ) {
			return 'constant';
		}

		$settings = Settings::get();
		if ( Settings::MODE_OFF === $settings['mode'] ) {
			return 'mode_off';
		}

		if ( is_admin() ) {
			return 'admin_area';
		}
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return 'login';
		}
		if ( wp_doing_ajax() ) {
			return 'ajax';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return 'xmlrpc';
		}
		if ( $settings['skip_admins'] && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return 'admin_user';
		}
		if ( $settings['skip_builders'] && '' !== Builder_Detector::active_editor() ) {
			return 'builder';
		}

		/**
		 * Lets other code skip the header for a request (for example for a builder that is not
		 * recognised). Return true to send no policy.
		 *
		 * @param bool $skip Whether to skip; default false.
		 */
		if ( apply_filters( 'cspp_skip_request', false ) ) {
			return 'filter';
		}

		return null;
	}

	/**
	 * Absolute URL of the report endpoint.
	 *
	 * @return string
	 */
	public static function report_url() {
		$url = rest_url( Report_Endpoint::NAMESPACE_ . Report_Endpoint::ROUTE );

		// Behind a proxy or CDN that terminates https, WordPress may not notice that the request
		// was secure and build an http address. A report address with http on an https page is
		// blocked by the browser (mixed content), so follow the scheme of the site address.
		if ( 0 === strpos( home_url(), 'https://' ) && 0 === strpos( $url, 'http://' ) ) {
			$url = 'https://' . substr( $url, strlen( 'http://' ) );
		}
		return $url;
	}

	/**
	 * Is this request for an embed page (/post/embed/)? Those pages exist to be shown in a frame on
	 * other sites, so they get no frame-ancestors restriction.
	 *
	 * The main query has not run yet when headers are sent, so the query variable that the
	 * rewrite rules set is read from the request object.
	 *
	 * @return bool
	 */
	public static function is_embed_request() {
		global $wp;
		return is_object( $wp ) && isset( $wp->query_vars['embed'] );
	}

	/**
	 * Headers to send, as name => value. Empty when none.
	 *
	 * In Enforce mode with an open draft, the draft is sent as Report-Only next to the enforced
	 * policy (two different headers).
	 *
	 * @return array<string, string>
	 */
	public function get_headers() {
		if ( null !== $this->skip_reason() ) {
			return array();
		}

		$settings = Settings::get();
		$url      = self::report_url();
		$omit     = self::is_embed_request() ? array( 'frame-ancestors' ) : array();
		$policy   = Policy_Builder::build( Settings::effective_directives( $settings['directives'] ), $url, $omit );
		if ( '' === $policy ) {
			return array();
		}

		$name    = Settings::MODE_ENFORCE === $settings['mode'] ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
		$headers = array( $name => $policy );

		if ( Settings::MODE_ENFORCE === $settings['mode'] && null !== $settings['draft'] ) {
			$draft = Policy_Builder::build( Settings::effective_directives( $settings['draft'] ), $url, $omit );
			if ( '' !== $draft ) {
				$headers['Content-Security-Policy-Report-Only'] = $draft;
			}
		}

		$endpoints = Policy_Builder::reporting_endpoints_value( $url );
		if ( '' !== $endpoints ) {
			$headers['Reporting-Endpoints'] = $endpoints;
		}

		/**
		 * Filters the headers right before they are sent.
		 *
		 * @param array<string, string> $headers Header name => value.
		 */
		$filtered = apply_filters( 'cspp_headers', $headers );
		return is_array( $filtered ) ? $filtered : array();
	}

	/**
	 * Action callback for "send_headers".
	 *
	 * The headers are added, not replaced, on purpose: if another plugin or the server also sends
	 * a policy, the self-test shows the duplicate instead of one policy silently hiding the other.
	 *
	 * @return void
	 */
	public function send() {
		if ( headers_sent() ) {
			return;
		}
		foreach ( $this->get_headers() as $name => $value ) {
			// Defence in depth: header names and values never contain line breaks.
			if ( 1 === preg_match( '/[\r\n\0]/', $name . $value ) ) {
				continue;
			}
			header( $name . ': ' . $value, false );
		}
	}
}
