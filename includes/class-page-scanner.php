<?php
/**
 * Site scan: reads chosen pages of the own site and shows which sources the policy does not cover.
 *
 * Started by the operator (never in the background), one request per chosen page, and nothing
 * leaves the own site. The limits are part of the design:
 *
 * - Only pages of the own WordPress installation are requested. The pages are chosen from
 *   WordPress content (home page, a post by ID, login page, latest pages); there is no field for an
 *   address. Before every request the host is compared with the home address.
 * - No automatic redirects. A redirect is followed by hand, at most three times, and only to the same
 *   host; a redirect to another host ends the scan of that page.
 * - The request carries no cookies and no authorisation: the scan sees what a visitor sees.
 * - Time limit per request, size limit per response, runtime limit per run, one run at a time and a
 *   pause between runs.
 * - Every error is reported as "could not be checked", never as a clean result.
 * - Only reduced data is stored: directive, host or keyword, page path, counter. No HTML.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page scanner.
 */
final class Page_Scanner {

	/**
	 * Style sheets read in this scan, by URL: resources found and the limit that was hit ('' if none).
	 *
	 * @var array<string, array{resources: array, limit: string}>
	 */
	private $css_cache = array();

	/**
	 * Own style sheets that could not be read in this scan.
	 *
	 * @var array<int, array{path: string, error: string, status: int, redirected: bool}>
	 */
	private $failed_css = array();

	/**
	 * Notes how far the running scan is.
	 *
	 * @param int    $done  Pages done.
	 * @param int    $total Pages in this scan.
	 * @param string $path  Page being read now.
	 * @return void
	 */
	private static function set_progress( $done, $total, $path ) {
		set_transient(
			self::PROGRESS,
			array(
				'done'  => (int) $done,
				'total' => (int) $total,
				'path'  => (string) $path,
			),
			2 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Progress of the running scan, or null if none runs.
	 *
	 * @return array{done: int, total: int, path: string}|null
	 */
	public static function progress() {
		$progress = get_transient( self::PROGRESS );
		if ( ! is_array( $progress ) || ! isset( $progress['done'], $progress['total'], $progress['path'] ) ) {
			return null;
		}
		return array(
			'done'  => (int) $progress['done'],
			'total' => (int) $progress['total'],
			'path'  => (string) $progress['path'],
		);
	}

	/**
	 * Option with the last result.
	 */
	const OPTION = 'cspp_scan';

	/**
	 * Transient that marks a run in progress.
	 */
	const LOCK = 'cspp_scan_lock';

	/**
	 * Transient that marks the pause after a run.
	 */
	const COOLDOWN = 'cspp_scan_cooldown';

	const TIMEOUT       = 10;
	const MAX_PAGE_SIZE = 2097152;
	const MAX_CSS_SIZE  = 524288;
	/**
	 * Different own style sheets read in one scan. Each one is read once per scan and its result is
	 * reused on every page that links it (themes and page builders link 20 to 40 per page).
	 */
	const MAX_CSS_FILES = 150;

	/**
	 * Transient with the progress of the running scan (for the progress bar).
	 */
	const PROGRESS = 'cspp_scan_progress';

	/**
	 * Style sheets that could not be read and are listed in the result.
	 */
	const MAX_FAILED_CSS = 10;

	const MAX_RUNTIME   = 60;
	const MAX_PAGES     = 20;
	const MAX_REDIRECTS = 3;
	const MAX_FINDINGS  = 200;
	const COOLDOWN_SECS = 60;

	/**
	 * Has the scan been switched off with CSPP_NO_SCAN in wp-config.php?
	 *
	 * @return bool
	 */
	public static function is_disabled() {
		return defined( 'CSPP_NO_SCAN' ) && CSPP_NO_SCAN;
	}

	/**
	 * Is the URL a page of this site (same host, http or https)?
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		$parts = wp_parse_url( (string) $url );
		$home  = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $home['host'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return false;
		}
		if ( strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return false;
		}
		$own_port = isset( $home['port'] ) ? (int) $home['port'] : 0;
		$port     = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		return 0 === $port || $port === $own_port || ( 0 === $own_port && in_array( $port, array( 80, 443 ), true ) );
	}

	/**
	 * Pages to scan for a choice of the operator.
	 *
	 * @param string $kind    "home", "login", "post" or "latest".
	 * @param int    $post_id Post ID for "post".
	 * @return string[] Absolute URLs of the own site.
	 */
	public static function targets( $kind, $post_id = 0 ) {
		$urls = array();
		switch ( $kind ) {
			case 'home':
				$urls[] = home_url( '/' );
				break;
			case 'login':
				$urls[] = wp_login_url();
				break;
			case 'post':
				$post = get_post( (int) $post_id );
				if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) && '' === $post->post_password ) {
					$link = get_permalink( $post );
					if ( is_string( $link ) ) {
						$urls[] = $link;
					}
				}
				break;
			case 'latest':
				$ids = get_posts(
					array(
						'post_type'      => array_values( get_post_types( array( 'public' => true ) ) ),
						'post_status'    => 'publish',
						'has_password'   => false,
						'orderby'        => 'modified',
						'order'          => 'DESC',
						'posts_per_page' => self::MAX_PAGES,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
				// With pretty permalinks, a link with a query string belongs to content without an own
				// address (templates of page builders and the like): it would only show the home page again.
				$pretty = '' !== (string) get_option( 'permalink_structure' );
				$paths  = array();
				foreach ( $ids as $id ) {
					$link = get_permalink( $id );
					if ( ! is_string( $link ) || ! is_post_type_viewable( (string) get_post_type( $id ) ) ) {
						continue;
					}
					if ( $pretty && false !== strpos( $link, '?' ) ) {
						continue;
					}
					$path = Report_Parser::reduce_path( $link );
					if ( isset( $paths[ $path ] ) ) {
						continue;
					}
					$paths[ $path ] = true;
					$urls[]         = $link;
				}
				break;
		}
		return array_slice( array_values( array_unique( array_filter( $urls, array( __CLASS__, 'is_own_url' ) ) ) ), 0, self::MAX_PAGES );
	}

	/**
	 * Requests one address of the own site (as a visitor), following same-host redirects by hand.
	 *
	 * @param string $url       Absolute URL of the own site.
	 * @param string $accept    Accept header.
	 * @param int    $max_bytes Size limit of the response body.
	 * @return array{ok: bool, error: string, status: int, headers: mixed, body: string, truncated: bool, url: string}
	 *         Error codes: foreign, request, status, redirect_foreign, redirect_loop, type.
	 */
	public static function fetch( $url, $accept, $max_bytes ) {
		$result = array(
			'ok'        => false,
			'error'     => '',
			'status'    => 0,
			'headers'   => array(),
			'body'      => '',
			'truncated' => false,
			'url'       => $url,
		);

		for ( $step = 0; $step <= self::MAX_REDIRECTS; $step++ ) {
			if ( ! self::is_own_url( $url ) ) {
				$result['error'] = $step > 0 ? 'redirect_foreign' : 'foreign';
				return $result;
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => $max_bytes,
					'user-agent'          => 'CSP-Pilot-Scan/' . CSPP_VERSION,
					'sslverify'           => (bool) apply_filters( 'cspp_scan_sslverify', true ),
					'cookies'             => array(),
					'headers'             => array( 'Accept' => $accept ),
				)
			);
			if ( is_wp_error( $response ) ) {
				$result['error']   = 'request';
				$result['message'] = $response->get_error_message();
				return $result;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				$next     = Page_Parser::resolve( $location, $url );
				if ( '' === $next ) {
					$result['error']  = 'status';
					$result['status'] = $status;
					return $result;
				}
				$url = $next;
				continue;
			}

			$result['url']     = $url;
			$result['status']  = $status;
			$result['headers'] = wp_remote_retrieve_headers( $response );
			if ( $status < 200 || $status >= 300 ) {
				$result['error'] = 'status';
				return $result;
			}

			$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
			$want = ( false !== strpos( $accept, 'css' ) ) ? 'text/css' : 'text/html';
			if ( 0 !== strpos( $type, $want ) ) {
				$result['error'] = 'type';
				return $result;
			}

			$body                = (string) wp_remote_retrieve_body( $response );
			$result['truncated'] = strlen( $body ) >= $max_bytes;
			$result['body']      = substr( $body, 0, $max_bytes );
			$result['ok']        = true;
			return $result;
		}

		$result['error'] = 'redirect_loop';
		return $result;
	}

	/**
	 * Runs a scan of the given pages and stores the result.
	 *
	 * @param string[] $urls Pages of the own site.
	 * @return array Result (also stored). With a global problem: only "error".
	 *               Error codes: disabled, no_dom, no_targets, busy, wait.
	 */
	public function run( array $urls ) {
		if ( self::is_disabled() ) {
			return array( 'error' => 'disabled' );
		}
		if ( ! Page_Parser::is_available() ) {
			return array( 'error' => 'no_dom' );
		}
		$urls = array_slice( array_values( array_filter( $urls, array( __CLASS__, 'is_own_url' ) ) ), 0, self::MAX_PAGES );
		if ( array() === $urls ) {
			return array( 'error' => 'no_targets' );
		}
		if ( false !== get_transient( self::LOCK ) ) {
			return array( 'error' => 'busy' );
		}
		if ( false !== get_transient( self::COOLDOWN ) ) {
			return array( 'error' => 'wait' );
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );

		$started  = time();
		$settings = Settings::get();
		$active   = Settings::effective_directives( $settings['directives'] );
		$draft    = null !== $settings['draft'] ? Settings::effective_directives( $settings['draft'] ) : null;

		$result = array(
			'time'                => $started,
			'complete'            => true,
			'pages'               => array(),
			'findings'            => array(),
			'truncated_findings'  => false,
			'covered'             => 0,
			'inline'              => array(
				'scripts'     => 0,
				'styles'      => 0,
				'handlers'    => 0,
				'style_attrs' => 0,
			),
			'foreign_stylesheets' => 0,
			'failed_stylesheets'  => array(),
			'checks'              => array(),
			'policies'            => array(),
			'meta_policies'       => array(),
			'cached'              => false,
		);
		$index  = array();

		foreach ( $urls as $position => $url ) {
			self::set_progress( $position, count( $urls ), Report_Parser::reduce_path( $url ) );
			if ( time() - $started > self::MAX_RUNTIME ) {
				$result['complete'] = false;
				$result['pages'][]  = array(
					'path'   => Report_Parser::reduce_path( $url ),
					'status' => 'skipped',
					'error'  => 'runtime',
				);
				continue;
			}
			if ( $position > 0 ) {
				// A short pause between pages keeps a small server from being hit in a burst.
				usleep( (int) apply_filters( 'cspp_scan_pause_microseconds', 300000 ) );
			}

			$page = $this->scan_page( $url, $active, $draft, $result, $index );
			if ( 0 === $position ) {
				$result['checks'] = $page['checks'];
			}
			unset( $page['checks'] );
			$result['pages'][] = $page;
			if ( 'ok' !== $page['status'] || ! empty( $page['truncated'] ) ) {
				$result['complete'] = false;
			}
		}

		self::set_progress( count( $urls ), count( $urls ), '' );
		$result['findings'] = array_values( $index );
		usort(
			$result['findings'],
			static function ( $a, $b ) {
				return $b['hits'] <=> $a['hits'];
			}
		);
		if ( count( $result['findings'] ) > self::MAX_FINDINGS ) {
			$result['findings']           = array_slice( $result['findings'], 0, self::MAX_FINDINGS );
			$result['truncated_findings'] = true;
			$result['complete']           = false;
		}

		$result['failed_stylesheets'] = array_slice( $this->failed_css, 0, self::MAX_FAILED_CSS );

		update_option( self::OPTION, $result, false );
		delete_transient( self::PROGRESS );
		delete_transient( self::LOCK );
		set_transient( self::COOLDOWN, 1, self::COOLDOWN_SECS );
		return $result;
	}

	/**
	 * Reads one own style sheet, at most once per scan.
	 *
	 * @param string $url Style sheet URL.
	 * @return array{resources: array, limit: string} Limit codes: css_count, css_failed, css_size.
	 */
	private function stylesheet( $url ) {
		if ( isset( $this->css_cache[ $url ] ) ) {
			return $this->css_cache[ $url ];
		}
		if ( count( $this->css_cache ) >= self::MAX_CSS_FILES ) {
			return array(
				'resources' => array(),
				'limit'     => 'css_count',
			);
		}
		$css = self::fetch( $url, 'text/css', self::MAX_CSS_SIZE );
		if ( ! $css['ok'] ) {
			$this->failed_css[] = array(
				'path'       => Report_Parser::reduce_path( $url ),
				'error'      => $css['error'],
				'status'     => (int) $css['status'],
				'redirected' => $css['url'] !== $url,
			);
		}
		$entry = array(
			'resources' => $css['ok'] ? Css_Scanner::scan( $css['body'], $css['url'] ) : array(),
			'limit'     => $css['ok'] ? ( $css['truncated'] ? 'css_size' : '' ) : 'css_failed',
		);

		$this->css_cache[ $url ] = $entry;
		return $entry;
	}

	/**
	 * Scans one page and adds what it finds to the result.
	 *
	 * @param string     $url    Page URL.
	 * @param array      $active Effective directives of the policy.
	 * @param array|null $draft  Effective directives of the draft.
	 * @param array      $result Result being built (modified).
	 * @param array      $index  Findings by key (modified).
	 * @return array Page entry (with "checks" for the caller).
	 */
	private function scan_page( $url, array $active, $draft, array &$result, array &$index ) {
		$path  = Report_Parser::reduce_path( $url );
		$entry = array(
			'path'      => $path,
			'status'    => 'ok',
			'error'     => '',
			'resources' => 0,
			'truncated' => false,
			'limits'    => array(),
			'checks'    => array(),
		);

		$page = self::fetch( $url, 'text/html', self::MAX_PAGE_SIZE );
		if ( ! $page['ok'] ) {
			$entry['status'] = 'error';
			$entry['error']  = $page['error'];
			if ( 'status' === $page['error'] ) {
				$entry['http'] = $page['status'];
			}
			return $entry;
		}
		if ( $page['truncated'] ) {
			$entry['limits'][] = 'page_size';
		}

		$settings        = Settings::get();
		$entry['checks'] = Self_Test::analyze_headers(
			$page['headers'],
			$settings['mode'],
			Settings::is_disabled_by_constant(),
			0 === strpos( home_url(), 'https://' ),
			null !== $settings['draft']
		);
		$this->collect_policies( $page['headers'], $result );
		$headers = is_object( $page['headers'] ) && method_exists( $page['headers'], 'getAll' ) ? $page['headers']->getAll() : (array) $page['headers'];
		foreach ( array( 'age', 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-varnish' ) as $cache_header ) {
			if ( ! empty( $headers[ $cache_header ] ) ) {
				$result['cached'] = true;
			}
		}

		$parsed = Page_Parser::parse( $page['body'], $page['url'] );
		if ( '' !== $parsed['error'] ) {
			$entry['status'] = 'error';
			$entry['error']  = $parsed['error'];
			return $entry;
		}
		if ( $parsed['truncated'] ) {
			$entry['limits'][] = 'elements';
		}

		foreach ( $parsed['inline'] as $kind => $number ) {
			$result['inline'][ $kind ] += $number;
		}
		foreach ( $parsed['meta_policies'] as $policy ) {
			if ( count( $result['meta_policies'] ) < 5 && ! in_array( $policy, $result['meta_policies'], true ) ) {
				$result['meta_policies'][] = $policy;
			}
		}

		$resources = $parsed['resources'];

		// Style sheets of the own site: fonts and images inside them. Style sheets of other sites are never loaded.
		foreach ( $parsed['stylesheets'] as $stylesheet ) {
			if ( ! self::is_own_url( $stylesheet ) ) {
				++$result['foreign_stylesheets'];
				continue;
			}
			$css = $this->stylesheet( $stylesheet );
			if ( '' !== $css['limit'] ) {
				$entry['limits'][] = $css['limit'];
			}
			foreach ( $css['resources'] as $found ) {
				$resources[] = $found;
			}
		}

		$entry['limits']    = array_values( array_unique( $entry['limits'] ) );
		$entry['truncated'] = array() !== $entry['limits'];

		$entry['resources'] = count( $resources );
		foreach ( $resources as $found_item ) {
			$this->classify( $found_item, $page['url'], $path, $active, $draft, $result, $index );
		}
		return $entry;
	}

	/**
	 * Remembers policies in the response headers that do not come from CSP Pilot (for the import).
	 *
	 * @param mixed $headers Response headers.
	 * @param array $result  Result (modified).
	 * @return void
	 */
	private function collect_policies( $headers, array &$result ) {
		$marker = Report_Endpoint::NAMESPACE_ . Report_Endpoint::ROUTE;
		foreach ( array( 'content-security-policy', 'content-security-policy-report-only' ) as $name ) {
			foreach ( Self_Test::policies( $headers, $name ) as $policy ) {
				if ( false === strpos( $policy, $marker ) && count( $result['policies'] ) < 5 && ! in_array( $policy, $result['policies'], true ) ) {
					$result['policies'][] = substr( $policy, 0, 8000 );
				}
			}
		}
	}

	/**
	 * Checks one resource against the policy (and the draft) and records what is not covered.
	 *
	 * @param array      $item     Directive and URL of the resource.
	 * @param string     $page_url Page URL.
	 * @param string     $path     Page path.
	 * @param array      $active   Directives.
	 * @param array|null $draft    Directives of the draft.
	 * @param array      $result   Result (modified).
	 * @param array      $index    Findings by key (modified).
	 * @return void
	 */
	private function classify( array $item, $page_url, $path, array $active, $draft, array &$result, array &$index ) {
		$directive = $item['directive'];
		$url       = $item['url'];

		$allowed_now   = $this->is_allowed( $active, $directive, $url, $page_url );
		$allowed_draft = null === $draft ? true : $this->is_allowed( $draft, $directive, $url, $page_url );
		if ( $allowed_now && $allowed_draft ) {
			++$result['covered'];
			return;
		}

		$blocked = Report_Parser::reduce_blocked( $url );
		$key     = $directive . '|' . $blocked . '|' . ( $allowed_now ? 'draft' : 'policy' );
		if ( ! isset( $index[ $key ] ) ) {
			if ( count( $index ) >= self::MAX_FINDINGS + 1 ) {
				return;
			}
			$parts = Source_Matcher::parse_url_parts( $url );
			$file  = '';
			if ( null !== $parts && in_array( $parts['scheme'], array( 'http', 'https' ), true ) && '' !== $parts['path'] && '/' !== substr( $parts['path'], -1 ) ) {
				$file = substr( $parts['path'], 0, 200 );
			}
			$index[ $key ] = array(
				'directive' => $directive,
				'blocked'   => $blocked,
				'scope'     => $allowed_now ? 'draft' : 'policy',
				'hits'      => 0,
				'pages'     => array(),
				'file'      => $file,
			);
		}
		++$index[ $key ]['hits'];
		if ( count( $index[ $key ]['pages'] ) < 5 && ! in_array( $path, $index[ $key ]['pages'], true ) ) {
			$index[ $key ]['pages'][] = $path;
		}
		if ( $index[ $key ]['file'] !== $this->file_of( $url ) ) {
			// Several different files of the same host: no single file to suggest.
			$index[ $key ]['file'] = '';
		}
	}

	/**
	 * Path of a URL when it is a file address (no trailing slash).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function file_of( $url ) {
		$parts = Source_Matcher::parse_url_parts( $url );
		if ( null !== $parts && in_array( $parts['scheme'], array( 'http', 'https' ), true ) && '' !== $parts['path'] && '/' !== substr( $parts['path'], -1 ) ) {
			return substr( $parts['path'], 0, 200 );
		}
		return '';
	}

	/**
	 * Does the policy allow the resource?
	 *
	 * @param array  $directives Effective directives.
	 * @param string $directive  Directive of the resource.
	 * @param string $url        Resource URL.
	 * @param string $page_url   Page URL.
	 * @return bool
	 */
	private function is_allowed( array $directives, $directive, $url, $page_url ) {
		$sources = Source_Matcher::effective_sources( $directives, $directive );
		if ( null === $sources ) {
			return true;
		}
		return Source_Matcher::allows( $sources, $url, $page_url );
	}

	/**
	 * The last stored result.
	 *
	 * @return array|null
	 */
	public static function last() {
		$result = get_option( self::OPTION, null );
		return ( is_array( $result ) && isset( $result['time'], $result['findings'], $result['pages'] ) ) ? $result : null;
	}

	/**
	 * Deletes the stored result.
	 *
	 * @return void
	 */
	public static function delete() {
		delete_option( self::OPTION );
	}

	/**
	 * Was the combination found by the last scan?
	 *
	 * @param string $directive Directive field (script-src ...).
	 * @param string $blocked   Reduced blocked value.
	 * @return array|null The finding.
	 */
	public static function find( $directive, $blocked ) {
		$last = self::last();
		if ( null === $last ) {
			return null;
		}
		$field = Source_Adopter::target_field( (string) $directive );
		foreach ( $last['findings'] as $finding ) {
			if ( $finding['directive'] === $field && $finding['blocked'] === $blocked ) {
				return $finding;
			}
		}
		return null;
	}

	/**
	 * Keys "field|blocked" of everything the last scan found (to mark matching reports).
	 *
	 * @return array<string, bool>
	 */
	public static function found_keys() {
		$keys = array();
		$last = self::last();
		if ( null !== $last ) {
			foreach ( $last['findings'] as $finding ) {
				$keys[ $finding['directive'] . '|' . $finding['blocked'] ] = true;
			}
		}
		return $keys;
	}
}
