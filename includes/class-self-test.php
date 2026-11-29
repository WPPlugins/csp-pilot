<?php
/**
 * Self-test: does the header really arrive, and does the report address work?
 *
 * Only the site's own address is requested. No external service is contacted.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-test.
 */
final class Self_Test {

	/**
	 * Option with the last result.
	 */
	const OPTION = 'cspp_selftest';

	/**
	 * Host used in the sample report. The ".invalid" top-level domain can never exist.
	 */
	const SAMPLE_HOST = 'cspp-selftest.invalid';

	/**
	 * Result of the last run.
	 *
	 * @return array|null Array with "time", "overall" and "checks", or null.
	 */
	public static function last() {
		$last = get_option( self::OPTION );
		return ( is_array( $last ) && ! empty( $last['time'] ) ) ? $last : null;
	}

	/**
	 * Runs all checks and stores the result.
	 *
	 * @return array{time: int, overall: string, checks: array}
	 *         Overall: ok, warn, fail or skipped. Check status: ok, warn, fail or skip.
	 */
	public function run() {
		$checks = array();

		$url  = add_query_arg( 'cspp_selftest', substr( wp_generate_password( 12, false ), 0, 12 ), home_url( '/' ) );
		$args = array(
			'timeout'     => 8,
			'redirection' => 3,
			'sslverify'   => true,
			'user-agent'  => 'CSP-Pilot-Self-Test',
			'headers'     => array(
				'Cache-Control' => 'no-cache',
				'Pragma'        => 'no-cache',
			),
		);

		$response = wp_remote_head( $url, $args );
		if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 405, 501 ), true ) ) {
			// A few servers reject HEAD.
			$response = wp_remote_get( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			$checks[] = self::check(
				'reachable',
				'skip',
				sprintf(
					/* translators: %s: technical error message from WordPress */
					__( 'The self-test could not request your own home page (%s). That is common when the server blocks requests to itself, or with a self-signed certificate. Use the manual test below instead.', 'csp-pilot' ),
					$response->get_error_message()
				)
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 401 === $code || 403 === $code || $code >= 500 ) {
				$checks[] = self::check(
					'reachable',
					'skip',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Your home page answered with status %d (access protection, firewall or maintenance mode?), so the headers cannot be checked from here. Use the manual test below instead.', 'csp-pilot' ),
						$code
					)
				);
			} else {
				$checks = array_merge(
					$checks,
					self::analyze_headers(
						wp_remote_retrieve_headers( $response ),
						Settings::get()['mode'],
						Settings::is_disabled_by_constant(),
						0 === strpos( home_url(), 'https://' ),
						null !== Settings::get()['draft']
					)
				);
			}
		}

		$checks[] = $this->roundtrip();

		$result = array(
			'time'    => time(),
			'overall' => self::overall( $checks ),
			'checks'  => $checks,
		);
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Overall result of the checks.
	 *
	 * @param array $checks Checks.
	 * @return string ok, warn, fail or skipped.
	 */
	public static function overall( array $checks ) {
		$statuses = wp_list_pluck( $checks, 'status' );
		if ( in_array( 'fail', $statuses, true ) ) {
			return 'fail';
		}
		if ( in_array( 'warn', $statuses, true ) ) {
			return 'warn';
		}
		if ( in_array( 'ok', $statuses, true ) ) {
			return 'ok';
		}
		return 'skipped';
	}

	/**
	 * Evaluates the response headers of the home page.
	 *
	 * @param array|\ArrayAccess $headers  Response headers.
	 * @param string             $mode     Configured mode.
	 * @param bool               $disabled Emergency switch active.
	 * @param bool               $https    Whether the site is served over https.
	 * @param bool               $draft    Whether a draft is open (then a Report-Only policy of CSP
	 *                                     Pilot next to the enforced one is expected, not a duplicate).
	 * @return array Checks.
	 */
	public static function analyze_headers( $headers, $mode, $disabled, $https, $draft = false ) {
		$enforced = self::policies( $headers, 'content-security-policy' );
		$report   = self::policies( $headers, 'content-security-policy-report-only' );
		$checks   = array();

		$expect_none = $disabled || Settings::MODE_OFF === $mode;
		$expected    = Settings::MODE_ENFORCE === $mode ? $enforced : $report;
		$other       = Settings::MODE_ENFORCE === $mode ? $report : $enforced;
		$marker      = Report_Endpoint::NAMESPACE_ . Report_Endpoint::ROUTE;
		$draft_seen  = false;

		if ( $draft && Settings::MODE_ENFORCE === $mode ) {
			// With an open draft, exactly one Report-Only policy from CSP Pilot is wanted.
			$foreign = array();
			foreach ( $other as $policy ) {
				if ( false !== strpos( $policy, $marker ) && ! $draft_seen ) {
					$draft_seen = true;
				} else {
					$foreign[] = $policy;
				}
			}
			$other = $foreign;
		}

		if ( $expect_none ) {
			$ours = array_filter(
				array_merge( $enforced, $report ),
				static function ( $policy ) use ( $marker ) {
					return false !== strpos( $policy, $marker );
				}
			);
			if ( array() !== $ours ) {
				$checks[] = self::check(
					'header',
					'warn',
					__( 'CSP Pilot is switched off, but a policy from CSP Pilot still arrives. A page cache or CDN probably delivers an old copy. Empty the cache.', 'csp-pilot' )
				);
			} else {
				$checks[] = self::check(
					'header',
					'ok',
					$disabled
						? __( 'The emergency switch (CSPP_DISABLE) is active and no policy from CSP Pilot arrives, as expected.', 'csp-pilot' )
						: __( 'The mode is “Off” and no policy from CSP Pilot arrives, as expected.', 'csp-pilot' )
				);
			}
			return $checks;
		}

		$header_name = Settings::MODE_ENFORCE === $mode ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';

		if ( array() === $expected ) {
			$checks[] = self::check(
				'header',
				'fail',
				sprintf(
					/* translators: %s: header name */
					__( 'The header %s does not arrive. Possible causes: a page cache or CDN delivers an old copy or removes the header, a rule in .htaccess or the server configuration, another plugin, or all directive fields are empty.', 'csp-pilot' ),
					$header_name
				)
			);
		} else {
			$from_us = array_filter(
				$expected,
				static function ( $policy ) use ( $marker ) {
					return false !== strpos( $policy, $marker );
				}
			);
			if ( array() === $from_us ) {
				$checks[] = self::check(
					'header',
					'warn',
					sprintf(
						/* translators: %s: header name */
						__( 'A %s header arrives, but it does not look like the one from CSP Pilot (it does not contain the report address). It probably comes from the server, a CDN or another plugin.', 'csp-pilot' ),
						$header_name
					)
				);
			} else {
				$checks[] = self::check(
					'header',
					'ok',
					sprintf(
						/* translators: %s: header name */
						__( 'The header %s arrives.', 'csp-pilot' ),
						$header_name
					)
				);
			}

			$problems = array();
			if ( count( $expected ) > 1 ) {
				$problems[] = sprintf(
					/* translators: 1: header name, 2: number of policies */
					__( '%1$s contains %2$d policies. The browser applies all of them at once, so the strictest combination counts. Find out where the second one comes from (another plugin, server, CDN).', 'csp-pilot' ),
					$header_name,
					count( $expected )
				);
			}
			if ( array() !== $other ) {
				$problems[] = sprintf(
					/* translators: %s: name of the other header */
					__( 'There is also a %s header that does not come from CSP Pilot. Both are applied at the same time.', 'csp-pilot' ),
					Settings::MODE_ENFORCE === $mode ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy'
				);
			}
			if ( $draft && Settings::MODE_ENFORCE === $mode && ! $draft_seen ) {
				$problems[] = __( 'A draft is open, but its Report-Only policy does not arrive. A page cache or CDN may deliver an older copy of the page. Empty it.', 'csp-pilot' );
			}
			if ( array() === $problems ) {
				if ( $draft_seen ) {
					$checks[] = self::check( 'duplicate', 'ok', __( 'The enforced policy and the Report-Only policy of the draft arrive, one each, as intended. No unwanted duplicate.', 'csp-pilot' ) );
				} else {
					$checks[] = self::check( 'duplicate', 'ok', __( 'There is exactly one policy. No duplicate header.', 'csp-pilot' ) );
				}
			} else {
				$checks[] = self::check( 'duplicate', 'warn', implode( ' ', $problems ) );
			}
		}

		if ( ! $https ) {
			$checks[] = self::check(
				'endpoints',
				'skip',
				__( 'Your site is not served over https. Browsers only use the Reporting API (the newer way browsers send reports) over https; reports are sent with the older report-uri method instead.', 'csp-pilot' )
			);
		} else {
			$endpoints = self::policies( $headers, 'reporting-endpoints' );
			if ( false !== strpos( implode( ',', $endpoints ), Policy_Builder::ENDPOINT_NAME . '=' ) ) {
				$checks[] = self::check( 'endpoints', 'ok', __( 'The report address (Reporting-Endpoints) arrives.', 'csp-pilot' ) );
			} else {
				$checks[] = self::check(
					'endpoints',
					'warn',
					__( 'The Reporting-Endpoints header does not arrive. Browsers that only know the Reporting API will not send reports. A cache or CDN may remove the header.', 'csp-pilot' )
				);
			}
		}

		return $checks;
	}

	/**
	 * Values of a header as a list of single policies. Several header lines and comma-separated
	 * values both mean several policies.
	 *
	 * @param array|\ArrayAccess|\Traversable $headers Headers.
	 * @param string                          $name    Lowercase header name.
	 * @return string[]
	 */
	public static function policies( $headers, $name ) {
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		} elseif ( $headers instanceof \Traversable ) {
			$headers = iterator_to_array( $headers );
		}
		if ( ! is_array( $headers ) ) {
			return array();
		}

		$list = array();
		foreach ( $headers as $key => $value ) {
			if ( strtolower( (string) $key ) !== $name ) {
				continue;
			}
			foreach ( (array) $value as $line ) {
				foreach ( explode( ',', (string) $line ) as $policy ) {
					$policy = trim( $policy );
					if ( '' !== $policy ) {
						$list[] = $policy;
					}
				}
			}
		}
		return $list;
	}

	/**
	 * Sends a sample report to the own endpoint and checks that it was stored.
	 *
	 * @return array Check.
	 */
	private function roundtrip() {
		$directive = 'script-src-elem';

		Report_Store::delete_blocked( self::SAMPLE_HOST );

		$response = wp_remote_post(
			Header_Emitter::report_url(),
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'sslverify'   => true,
				'user-agent'  => 'CSP-Pilot-Self-Test',
				'headers'     => array( 'Content-Type' => 'application/csp-report' ),
				'body'        => wp_json_encode(
					array(
						'csp-report' => array(
							'document-uri'        => home_url( '/cspp-selftest/' ),
							'blocked-uri'         => 'https://' . self::SAMPLE_HOST . '/test.js',
							'effective-directive' => $directive,
							'disposition'         => 'report',
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::check(
				'roundtrip',
				'skip',
				sprintf(
					/* translators: %s: technical error message from WordPress */
					__( 'The test report could not be sent to your own report address (%s). Use the manual test below instead.', 'csp-pilot' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			return self::check( 'roundtrip', 'warn', __( 'The report address answered “too many requests”. Wait a minute and run the test again.', 'csp-pilot' ) );
		}
		if ( 204 !== $code ) {
			return self::check(
				'roundtrip',
				'fail',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'The report address answered with status %d instead of 204. Possible causes: the REST API (the interface WordPress uses for such requests) is disabled or blocked for visitors who are not logged in (security plugin, firewall), or the address is redirected.', 'csp-pilot' ),
					$code
				)
			);
		}

		$stored = null !== Report_Store::find_group( $directive, self::SAMPLE_HOST );
		Report_Store::delete_blocked( self::SAMPLE_HOST );

		if ( ! $stored ) {
			return self::check( 'roundtrip', 'fail', __( 'The report address accepted the test report (204), but nothing was stored. Check the database table.', 'csp-pilot' ) );
		}
		return self::check( 'roundtrip', 'ok', __( 'A test report was sent to the report address, accepted and stored. (It was deleted again.)', 'csp-pilot' ) );
	}

	/**
	 * One check entry.
	 *
	 * @param string $id      Check id.
	 * @param string $status  ok, warn, fail or skip.
	 * @param string $message Message.
	 * @return array
	 */
	private static function check( $id, $status, $message ) {
		return array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
		);
	}
}
