<?php
/**
 * REST endpoint that receives CSP violation reports from browsers.
 *
 * POST /wp-json/csp-pilot/v1/report
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report endpoint.
 */
final class Report_Endpoint {

	/**
	 * REST namespace.
	 */
	const NAMESPACE_ = 'csp-pilot/v1';

	/**
	 * Route.
	 */
	const ROUTE = '/report';

	/**
	 * Maximum body size in bytes.
	 */
	const MAX_BODY = 16384;

	/**
	 * Accepted content types.
	 *
	 * @var string[]
	 */
	const CONTENT_TYPES = array( 'application/csp-report', 'application/reports+json', 'application/json' );

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'tolerate_invalid_json' ), 10, 3 );
	}

	/**
	 * WordPress answers broken JSON with a 400 error before the callback runs, which would break
	 * the rule "always an empty, uninformative answer". For this route only, the error is removed
	 * so that the callback answers (and simply stores nothing).
	 *
	 * @param \WP_REST_Response|\WP_HTTP_Response|\WP_Error|mixed $response Result so far.
	 * @param array                                               $handler  Route handler.
	 * @param \WP_REST_Request                                    $request  Request.
	 * @return mixed
	 */
	public function tolerate_invalid_json( $response, $handler, $request ) {
		unset( $handler );
		if (
			is_wp_error( $response )
			&& 'rest_invalid_json' === $response->get_error_code()
			&& is_object( $request )
			&& '/' . self::NAMESPACE_ . self::ROUTE === $request->get_route()
		) {
			return null;
		}
		return $response;
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_route() {
		register_rest_route(
			self::NAMESPACE_,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),

				/*
				 * EN: Intentionally public, this is not a missing capability check. Browsers send CSP
				 * violation reports on their own, without a login, cookies or a nonce, so there is
				 * nothing to authenticate. The route accepts POST only, changes no setting and
				 * returns no data (the answer is always empty). Instead of a login, handle() limits
				 * what a caller can do: a rate limit per source and for the whole site, allowed
				 * content types, a maximum body size, unusable input is dropped, and only reduced
				 * data is stored (no IP address, user agent or cookies; page paths without query
				 * string). The source address is used only to count requests per minute, as a keyed
				 * hash in a short-lived transient. When the collection period is over, nothing is
				 * stored at all.
				 *
				 * DE: Absichtlich öffentlich, das ist keine fehlende Rechteprüfung. Browser senden
				 * CSP-Verstoßberichte von selbst, ohne Anmeldung, Cookies oder Nonce, es gibt also
				 * nichts zu authentifizieren. Die Route nimmt nur POST an, ändert keine Einstellung
				 * und liefert keine Daten (die Antwort ist immer leer). Statt einer Anmeldung
				 * begrenzt handle(), was ein Aufrufer tun kann: eine Ratenbegrenzung je Quelle und
				 * für die ganze Seite, erlaubte Content-Types, eine maximale Größe, unbrauchbare
				 * Eingaben werden verworfen, und es werden nur reduzierte Daten gespeichert (keine
				 * IP-Adresse, kein User-Agent, keine Cookies; Seitenpfade ohne Query-String). Die
				 * Quelladresse dient nur dazu, Anfragen pro Minute zu zählen, als Hash mit Schlüssel
				 * in einem kurzlebigen Transient. Ist die Erfassungsdauer vorbei, wird gar nichts
				 * gespeichert.
				 */
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handles a report request. Every outcome is an empty response without details.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle( $request ) {
		// 1. Rate limit (cheapest check first).
		if ( ! Rate_Limiter::allow( Rate_Limiter::client_id() ) ) {
			$response = new \WP_REST_Response( null, 429 );
			$response->header( 'Retry-After', '60' );
			return $response;
		}

		// 2. Content type.
		$content_type = $request->get_content_type();
		$type         = ( is_array( $content_type ) && isset( $content_type['value'] ) ) ? strtolower( (string) $content_type['value'] ) : '';
		if ( ! in_array( $type, self::CONTENT_TYPES, true ) ) {
			return new \WP_REST_Response( null, 415 );
		}

		// 3. Size: declared and actual.
		$declared = (int) $request->get_header( 'content_length' );
		$body     = (string) $request->get_body();
		if ( $declared > self::MAX_BODY || strlen( $body ) > self::MAX_BODY ) {
			return new \WP_REST_Response( null, 413 );
		}

		// 4. Parse and store. WordPress does not parse "application/csp-report", so we read the
		// body ourselves. Anything unusable is dropped silently.
		$settings = Settings::get();
		if ( ! Settings::capture_active( $settings ) ) {
			// Collection period is over: answer as usual, store nothing.
			return new \WP_REST_Response( null, 204 );
		}
		$default = Settings::MODE_ENFORCE === $settings['mode'] ? 'enforce' : 'report';
		foreach ( Report_Parser::parse( $body ) as $record ) {
			if ( $settings['drop_extensions'] && Report_Parser::is_extension_noise( $record ) ) {
				continue;
			}
			if ( '' === $record['disposition'] ) {
				$record['disposition'] = $default;
			}
			Report_Store::record( $record );
		}

		return new \WP_REST_Response( null, 204 );
	}
}
