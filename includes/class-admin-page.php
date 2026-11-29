<?php
/**
 * Admin page: Settings -> CSP Pilot, with the tabs Introduction, Configuration, Reports,
 * Self-test & help.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page.
 */
final class Admin_Page {

	/**
	 * Menu slug.
	 */
	const SLUG = 'csp-pilot';

	/**
	 * Tabs.
	 *
	 * @var string[]
	 */
	const TABS = array( 'intro', 'config', 'reports', 'scan', 'selftest' );

	/**
	 * Reports per page.
	 */
	const PER_PAGE = 25;

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_content' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_cspp_run_selftest', array( $this, 'handle_selftest' ) );
		add_action( 'admin_post_cspp_delete_reports', array( $this, 'handle_delete_reports' ) );
		add_action( 'admin_post_cspp_adopt_source', array( $this, 'handle_adopt_source' ) );
		add_action( 'admin_post_cspp_apply_preset', array( $this, 'handle_apply_preset' ) );
		add_action( 'admin_post_cspp_run_scan', array( $this, 'handle_run_scan' ) );
		add_action( 'wp_ajax_cspp_scan_progress', array( $this, 'ajax_scan_progress' ) );
		add_action( 'admin_post_cspp_delete_scan', array( $this, 'handle_delete_scan' ) );
		add_action( 'admin_post_cspp_import_review', array( $this, 'handle_import_review' ) );
		add_action( 'admin_post_cspp_import_apply', array( $this, 'handle_import_apply' ) );
		add_action( 'admin_post_cspp_promote_draft', array( $this, 'handle_promote_draft' ) );
		add_action( 'admin_post_cspp_discard_draft', array( $this, 'handle_discard_draft' ) );
		add_action( 'admin_post_cspp_restart_capture', array( $this, 'handle_restart_capture' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CSPP_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the page under Settings.
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->hook = (string) add_options_page(
			__( 'CSP Pilot', 'csp-pilot' ),
			__( 'CSP Pilot', 'csp-pilot' ),
			Settings::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the option with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			Settings::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Loads the small stylesheet and script on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'cspp-admin', plugins_url( 'admin/css/admin.css', CSPP_FILE ), array(), self::asset_version( 'admin/css/admin.css' ) );
		wp_enqueue_script( 'cspp-admin', plugins_url( 'admin/js/admin.js', CSPP_FILE ), array(), self::asset_version( 'admin/js/admin.js' ), true );
		wp_localize_script(
			'cspp-admin',
			'csppAdmin',
			array(
				'copy'         => __( 'Copy', 'csp-pilot' ),
				'copied'       => __( 'Copied', 'csp-pilot' ),
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'scanNonce'    => wp_create_nonce( 'cspp_scan_progress' ),
				'scanRunning'  => __( 'The scan is running. Please keep this page open; with many pages it takes up to a minute.', 'csp-pilot' ),
				/* translators: 1: pages done, 2: pages in total, 3: path of the page being read now */
				'scanProgress' => __( '%1$d of %2$d pages done. Now reading: %3$s', 'csp-pilot' ),
				'scanFinish'   => __( 'All pages read, the result is being prepared …', 'csp-pilot' ),
			)
		);
	}

	/**
	 * "Settings" link in the plugin list.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url( 'intro' ) ) . '">' . esc_html__( 'Settings', 'csp-pilot' ) . '</a>'
		);
		return $links;
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $tab = 'intro', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation, whitelisted value.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'intro';
		return in_array( $tab, self::TABS, true ) ? $tab : 'intro';
	}

	/**
	 * Tab titles.
	 *
	 * @return array<string, string>
	 */
	private function tab_titles() {
		return array(
			'intro'    => __( 'Introduction', 'csp-pilot' ),
			'config'   => __( 'Configuration', 'csp-pilot' ),
			'reports'  => __( 'Reports', 'csp-pilot' ),
			'scan'     => __( 'Site scan', 'csp-pilot' ),
			'selftest' => __( 'Self-test & help', 'csp-pilot' ),
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'csp-pilot' ), '', array( 'response' => 403 ) );
		}
		$tab    = $this->current_tab();
		$titles = $this->tab_titles();
		$notice = $this->notice_message();

		echo '<div class="wrap cspp-wrap">';
		echo '<h1>' . esc_html__( 'CSP Pilot', 'csp-pilot' ) . '</h1>';

		if ( '' !== $notice['text'] ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['text'] )
			);
		}
		// Notices of the Settings API are printed by WordPress itself for pages under Settings
		// (options-head.php); printing them here as well would show every message twice.

		if ( Settings::is_disabled_by_constant() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The emergency switch is active: CSPP_DISABLE is set in wp-config.php, so CSP Pilot sends no header at all. Remove that line to switch it on again.', 'csp-pilot' ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'CSP Pilot sections', 'csp-pilot' ) . '">';
		foreach ( $titles as $slug => $title ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				$slug === $tab ? ' aria-current="page"' : '',
				esc_html( $title )
			);
		}
		echo '</nav>';

		echo '<div class="cspp-tab cspp-tab-' . esc_attr( $tab ) . '">';
		switch ( $tab ) {
			case 'config':
				$this->render_config();
				break;
			case 'reports':
				$this->render_reports();
				break;
			case 'scan':
				$this->render_scan();
				break;
			case 'selftest':
				$this->render_selftest();
				break;
			default:
				$this->render_intro();
		}
		echo '</div></div>';
	}

	/**
	 * Message for the "cspp_notice" query argument (whitelisted codes only).
	 *
	 * @return array{text: string, type: string}
	 */
	private function notice_message() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of a whitelisted message code.
		$code = isset( $_GET['cspp_notice'] ) ? sanitize_key( wp_unslash( $_GET['cspp_notice'] ) ) : '';
		$map  = array(
			'selftest_done'      => array( __( 'The self-test has finished. The result is shown below.', 'csp-pilot' ), 'info' ),
			'reports_deleted'    => array( __( 'All reports were deleted.', 'csp-pilot' ), 'success' ),
			'delete_unconfirmed' => array( __( 'Nothing was deleted: please tick the confirmation box.', 'csp-pilot' ), 'warning' ),
			'adopted'            => array( __( 'The source was added to the policy.', 'csp-pilot' ), 'success' ),
			'adopt_unconfirmed'  => array( __( 'Nothing was changed: please tick the confirmation box.', 'csp-pilot' ), 'warning' ),
			'adopt_failed'       => array( __( 'The source could not be added. Nothing was changed.', 'csp-pilot' ), 'error' ),
			'scan_done'          => array( __( 'The scan has finished. The result is shown below.', 'csp-pilot' ), 'info' ),
			'scan_busy'          => array( __( 'A scan is already running. Please wait a moment.', 'csp-pilot' ), 'warning' ),
			'scan_wait'          => array( __( 'The last scan has just finished. Please wait a minute before you start the next one.', 'csp-pilot' ), 'warning' ),
			'scan_disabled'      => array( __( 'The site scan is switched off with CSPP_NO_SCAN in wp-config.php.', 'csp-pilot' ), 'warning' ),
			'scan_no_dom'        => array( __( 'The scan needs the PHP extension “DOM”, which this server does not have. Nothing was checked.', 'csp-pilot' ), 'error' ),
			'scan_no_targets'    => array( __( 'There is no page to scan for this choice (it must be a published page of this site). Nothing was checked.', 'csp-pilot' ), 'warning' ),
			'scan_deleted'       => array( __( 'The scan result was deleted.', 'csp-pilot' ), 'success' ),
			'import_empty'       => array( __( 'There is nothing to import: the text contains no rule.', 'csp-pilot' ), 'warning' ),
			'import_expired'     => array( __( 'The review has expired. Please paste the policy again.', 'csp-pilot' ), 'warning' ),
			'import_unconfirmed' => array( __( 'Nothing was imported: please tick the confirmation box.', 'csp-pilot' ), 'warning' ),
			'import_none'        => array( __( 'Nothing was imported: no rule was chosen, or the chosen rules cannot be imported.', 'csp-pilot' ), 'warning' ),
			'import_done'        => array( __( 'The chosen rules were added to the policy. Nothing was removed.', 'csp-pilot' ), 'success' ),
			'preset_applied'     => array( __( 'The service was added to the policy.', 'csp-pilot' ), 'success' ),
			'preset_unconfirmed' => array( __( 'Nothing was changed: please tick the confirmation box.', 'csp-pilot' ), 'warning' ),
			'preset_failed'      => array( __( 'The service could not be added. Nothing was changed.', 'csp-pilot' ), 'error' ),
			'draft_promoted'     => array( __( 'The draft is now the enforced policy. The caches of supported cache plugins were emptied; empty a CDN cache yourself.', 'csp-pilot' ), 'success' ),
			'draft_discarded'    => array( __( 'The draft was discarded. The enforced policy was not changed.', 'csp-pilot' ), 'success' ),
			'draft_unconfirmed'  => array( __( 'Nothing was changed: please tick the confirmation box.', 'csp-pilot' ), 'warning' ),
			'draft_missing'      => array( __( 'There is no draft.', 'csp-pilot' ), 'warning' ),
			'capture_restarted'  => array( __( 'The collection of reports was restarted.', 'csp-pilot' ), 'success' ),
		);
		if ( ! isset( $map[ $code ] ) ) {
			return array(
				'text' => '',
				'type' => 'info',
			);
		}
		return array(
			'text' => $map[ $code ][0],
			'type' => $map[ $code ][1],
		);
	}

	/**
	 * Redirects back to a tab with a message.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Message code.
	 * @param array  $args     Extra arguments.
	 * @param string $fragment Anchor on the page (without #).
	 * @return void
	 */
	private function redirect( $tab, $notice, array $args = array(), $fragment = '' ) {
		$url = self::url( $tab, array_merge( array( 'cspp_notice' => $notice ), $args ) );
		wp_safe_redirect( '' !== $fragment ? $url . '#' . $fragment : $url );
		exit;
	}

	/**
	 * Capability and nonce check for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard( $action ) {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'csp-pilot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Action: run the self-test.
	 *
	 * @return void
	 */
	public function handle_selftest() {
		$this->guard( 'cspp_run_selftest' );
		( new Self_Test() )->run();
		$this->redirect( 'selftest', 'selftest_done' );
	}

	/**
	 * Action: delete all reports (with confirmation).
	 *
	 * @return void
	 */
	public function handle_delete_reports() {
		$this->guard( 'cspp_delete_reports' );
		// Nonce was verified in guard().
		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->redirect( 'reports', 'delete_unconfirmed' );
		}
		Report_Store::delete_all();
		$this->redirect( 'reports', 'reports_deleted' );
	}

	/**
	 * Action: adopt a reported source into the policy (after preview and confirmation).
	 *
	 * @return void
	 */
	public function handle_adopt_source() {
		$this->guard( 'cspp_adopt_source' );

		// Nonce was verified in guard().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$directive   = isset( $_POST['directive'] ) ? sanitize_text_field( wp_unslash( $_POST['directive'] ) ) : '';
		$blocked     = isset( $_POST['blocked'] ) ? sanitize_text_field( wp_unslash( $_POST['blocked'] ) ) : '';
		$disposition = isset( $_POST['disposition'] ) ? sanitize_key( wp_unslash( $_POST['disposition'] ) ) : '';
		$origin      = ( isset( $_POST['origin'] ) && 'scan' === sanitize_key( wp_unslash( $_POST['origin'] ) ) ) ? 'scan' : 'report';
		$file        = isset( $_POST['file'] ) ? self::clean_file( sanitize_text_field( wp_unslash( $_POST['file'] ) ) ) : '';
		$confirmed   = ! empty( $_POST['confirm'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $confirmed ) {
			$this->redirect( 'reports', 'adopt_unconfirmed' );
		}

		$settings = Settings::get();
		// The change is computed again here from the stored state; nothing the browser sends
		// about the result is trusted. The source must come from a stored report or a stored scan.
		if ( 'scan' === $origin ) {
			$finding = Page_Scanner::find( $directive, $blocked );
			$exists  = null !== $finding;
			// An exact file is only taken when the scan found exactly this file.
			$file = ( $exists && '' !== $file && $file === $finding['file'] ) ? $file : '';
		} else {
			$exists = null !== Report_Store::find_group( $directive, $blocked, $disposition );
			$file   = '';
		}
		$preview = Source_Adopter::preview( $settings['directives'], $directive, $blocked, $file );
		if ( ! $preview['ok'] || ! $exists ) {
			$this->redirect( 'reports', 'adopt_failed' );
		}

		$settings['directives'] = $preview['directives'];
		if ( null !== $settings['draft'] ) {
			// An open draft must stay a superset of what is allowed now, so the source is added there too.
			$draft_preview = Source_Adopter::preview( $settings['draft'], $directive, $blocked, $file );
			if ( $draft_preview['ok'] ) {
				$settings['draft'] = $draft_preview['directives'];
			}
		}
		Settings::save( $settings );
		$this->redirect( 'reports', 'adopted' );
	}

	/**
	 * Path of one file, reduced to the characters the validator accepts.
	 *
	 * @param string $file Raw value.
	 * @return string
	 */
	private static function clean_file( $file ) {
		$file = (string) preg_replace( '/[^A-Za-z0-9\-._~%+=@:\/]/', '', (string) $file );
		return ( '' !== $file && '/' === $file[0] ) ? substr( $file, 0, 200 ) : '';
	}

	/**
	 * Action: run the site scan for a choice of pages.
	 *
	 * @return void
	 */
	public function handle_run_scan() {
		$this->guard( 'cspp_run_scan' );
		// Nonce was verified in guard().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$kind    = isset( $_POST['scan_target'] ) ? sanitize_key( wp_unslash( $_POST['scan_target'] ) ) : '';
		$post_id = isset( $_POST['scan_post'] ) ? absint( $_POST['scan_post'] ) : 0;
		// The introduction starts the scan too; the result is shown where the button was.
		$from_intro = isset( $_POST['cspp_back'] ) && 'intro' === sanitize_key( wp_unslash( $_POST['cspp_back'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$tab      = $from_intro ? 'intro' : 'scan';
		$fragment = $from_intro ? 'cspp-step-1' : '';
		if ( ! in_array( $kind, array( 'home', 'login', 'post', 'latest' ), true ) ) {
			$this->redirect( $tab, 'scan_no_targets', array(), $fragment );
		}

		$result = ( new Page_Scanner() )->run( Page_Scanner::targets( $kind, $post_id ) );
		if ( isset( $result['error'] ) ) {
			$this->redirect( $tab, 'scan_' . $result['error'], array(), $fragment );
		}
		$this->redirect( $tab, 'scan_done', array(), $fragment );
	}

	/**
	 * Ajax: progress of the running scan (polled by the progress bar while the scan request runs).
	 *
	 * @return void
	 */
	public function ajax_scan_progress() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'cspp_scan_progress' );
		wp_send_json_success( Page_Scanner::progress() );
	}

	/**
	 * Action: delete the stored scan result.
	 *
	 * @return void
	 */
	public function handle_delete_scan() {
		$this->guard( 'cspp_delete_scan' );
		Page_Scanner::delete();
		$this->redirect( 'scan', 'scan_deleted' );
	}

	/**
	 * Action: remember a pasted policy for the review (nothing is changed yet).
	 *
	 * @return void
	 */
	public function handle_import_review() {
		$this->guard( 'cspp_import_review' );
		// Nonce was verified in guard(). Policy_Importer::sanitize() rebuilds the text from its parts and keeps
		// only directive names and printable ASCII source expressions (sanitize_textarea_field() would remove
		// percent-encoded octets in paths). Only the sanitized text is stored.
		$text = isset( $_POST['policy_text'] ) ? Policy_Importer::sanitize( wp_unslash( $_POST['policy_text'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Policy_Importer::sanitize().
		if ( '' === $text || array() === Policy_Importer::review( $text, Settings::get()['directives'] )['rules'] ) {
			$this->redirect( 'scan', 'import_empty' );
		}
		set_transient( 'cspp_import_' . get_current_user_id(), $text, 15 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( '_wpnonce', wp_create_nonce( 'cspp_import_preview' ), self::url( 'scan', array( 'cspp_import' => 1 ) ) ) . '#cspp-import' );
		exit;
	}

	/**
	 * Action: add the chosen rules of the reviewed policy (after confirmation).
	 *
	 * @return void
	 */
	public function handle_import_apply() {
		$this->guard( 'cspp_import_apply' );
		$text = Policy_Importer::sanitize( get_transient( 'cspp_import_' . get_current_user_id() ) );
		if ( '' === $text ) {
			$this->redirect( 'scan', 'import_expired' );
		}
		// Nonce was verified in guard().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// Each chosen key is sanitized by Source_Validator::sanitize_text() and only selects a rule of the review.
		$chosen = ( isset( $_POST['chosen'] ) && is_array( $_POST['chosen'] ) ) ? array_map( array( Source_Validator::class, 'sanitize_text' ), wp_unslash( $_POST['chosen'] ) ) : array();
		$risky  = ! empty( $_POST['confirm_risky'] );
		$sure   = ! empty( $_POST['confirm'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $sure ) {
			$this->redirect( 'scan', 'import_unconfirmed' );
		}

		$settings = Settings::get();
		// The review is worked out again from the stored text; the chosen keys only select from it.
		$import = Policy_Importer::apply( $settings['directives'], $text, $chosen, $risky );
		if ( 0 === $import['added'] ) {
			$this->redirect( 'scan', 'import_none' );
		}
		$settings['directives'] = $import['directives'];
		if ( null !== $settings['draft'] ) {
			$draft = Policy_Importer::apply( $settings['draft'], $text, $chosen, $risky );
			if ( $draft['added'] > 0 ) {
				$settings['draft'] = $draft['directives'];
			}
		}
		Settings::save( $settings );
		delete_transient( 'cspp_import_' . get_current_user_id() );
		$this->redirect( 'scan', 'import_done' );
	}

	/**
	 * Action: add a service preset to the policy (after preview and confirmation).
	 *
	 * @return void
	 */
	public function handle_apply_preset() {
		$this->guard( 'cspp_apply_preset' );

		// Nonce was verified in guard().
		$id        = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$confirmed = ! empty( $_POST['confirm'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $confirmed ) {
			$this->redirect( 'config', 'preset_unconfirmed' );
		}

		$settings = Settings::get();
		// Computed again from the stored state; nothing the browser sends about the result is trusted.
		$preview = Presets::preview( $settings['directives'], $id );
		if ( ! $preview['ok'] ) {
			$this->redirect( 'config', 'preset_failed' );
		}
		$settings['directives'] = $preview['directives'];
		if ( null !== $settings['draft'] ) {
			$draft_preview = Presets::preview( $settings['draft'], $id );
			if ( $draft_preview['ok'] ) {
				$settings['draft'] = $draft_preview['directives'];
			}
		}
		Settings::save( $settings );
		$this->redirect( 'config', 'preset_applied' );
	}

	/**
	 * Action: the draft becomes the enforced policy (after confirmation).
	 *
	 * @return void
	 */
	public function handle_promote_draft() {
		$this->guard( 'cspp_promote_draft' );
		$settings = Settings::get();
		if ( null === $settings['draft'] ) {
			$this->redirect( 'config', 'draft_missing' );
		}
		// Nonce was verified in guard().
		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->redirect( 'config', 'draft_unconfirmed' );
		}
		$settings['directives'] = $settings['draft'];
		$settings['draft']      = null;
		Settings::save( $settings );
		$this->redirect( 'config', 'draft_promoted' );
	}

	/**
	 * Action: discard the draft.
	 *
	 * @return void
	 */
	public function handle_discard_draft() {
		$this->guard( 'cspp_discard_draft' );
		$settings = Settings::get();
		if ( null === $settings['draft'] ) {
			$this->redirect( 'config', 'draft_missing' );
		}
		$settings['draft'] = null;
		Settings::save( $settings );
		$this->redirect( 'config', 'draft_discarded' );
	}

	/**
	 * Action: restart the collection period of the reports.
	 *
	 * @return void
	 */
	public function handle_restart_capture() {
		$this->guard( 'cspp_restart_capture' );
		$settings                  = Settings::get();
		$settings['capture_since'] = time();
		Settings::save( $settings );
		$this->redirect( 'reports', 'capture_restarted' );
	}

	/**
	 * Text suggestion for the privacy policy, also registered with WordPress.
	 *
	 * @return string
	 */
	public static function privacy_text() {
		$days = Settings::get()['retention_days'];
		return sprintf(
			/* translators: %d: number of days */
			__( 'This website uses a Content Security Policy (CSP). It tells your browser which sources a page may load content from. If something violates the policy, your browser may send a short report to this website. We store only: the name of the affected rule, the blocked source (only its domain or a keyword such as “inline”), the path of the page without parameters, whether the policy was only observed or enforced, the time, and a counter. We do not store IP addresses, browser identifiers (user agent), cookies or complete addresses. To fend off misuse, your IP address is used for at most two minutes, only as a salted hash value inside a counter, and is not stored together with the reports. Reports are deleted automatically after %d days. The purpose is the security and stability of this website (legitimate interest, Art. 6 (1) (f) GDPR).', 'csp-pilot' ),
			$days
		);
	}

	/**
	 * Registers the text suggestion in the WordPress privacy tools.
	 *
	 * @return void
	 */
	public function add_privacy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'CSP Pilot', 'csp-pilot' ),
			wp_kses_post( wpautop( self::privacy_text(), false ) )
		);
	}

	/**
	 * Includes a view. The view runs inside this object ($this) and gets $data.
	 *
	 * @param string $view View name.
	 * @param array  $data Data.
	 * @return void
	 */
	private function view( $view, array $data = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $data is read by the included view file.
		$file = CSPP_DIR . 'admin/views/' . $view . '.php';
		if ( is_readable( $file ) ) {
			include $file;
		}
	}

	/**
	 * Shows a date stored in UTC in the site's format and time zone.
	 *
	 * @param string $utc Date "Y-m-d H:i:s" in UTC.
	 * @return string
	 */
	public static function format_date( $utc ) {
		$timestamp = strtotime( $utc . ' UTC' );
		if ( false === $timestamp ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Same date for a narrow table column: date and time each stay in one piece, the line may
	 * only break between them.
	 *
	 * @param string $utc Date "Y-m-d H:i:s" in UTC.
	 * @return string HTML, already escaped.
	 */
	public static function format_date_cell( $utc ) {
		$timestamp = strtotime( $utc . ' UTC' );
		if ( false === $timestamp ) {
			return '';
		}
		return sprintf(
			'<span class="cspp-nowrap">%s</span> <span class="cspp-nowrap">%s</span>',
			esc_html( wp_date( get_option( 'date_format' ), $timestamp ) ),
			esc_html( wp_date( get_option( 'time_format' ), $timestamp ) )
		);
	}

	/**
	 * Tab "Introduction".
	 *
	 * @return void
	 */
	private function render_intro() {
		$settings = Settings::get();
		$stats    = Report_Store::recent_stats( 7 );
		$last     = Page_Scanner::last();
		$steps    = Assistant::steps(
			array(
				'mode'          => $settings['mode'],
				'disabled'      => Settings::is_disabled_by_constant(),
				'recent_groups' => $stats['groups'],
				'recent_hits'   => $stats['hits'],
				'total_rows'    => Report_Store::total_rows(),
				'mode_since'    => $settings['mode_since'],
				'selftest'      => Self_Test::last(),
				'now'           => time(),
				'draft'         => null !== $settings['draft'],
				'cap_hit'       => null !== Report_Store::cap_hit(),
				'capture_over'  => ! Settings::capture_active( $settings ),
				'scan'          => self::scan_state( $last ),
			)
		);

		$effective = Settings::effective_directives( $settings['directives'] );
		$this->view(
			'tab-intro',
			array(
				'steps'      => $steps,
				'scan'       => $last,
				'scan_ready' => ! Page_Scanner::is_disabled() && Page_Parser::is_available(),
				'advice'     => $this->advice_view( $settings ),
				'recommend'  => ( null !== $last ) ? Recommender::build( $last, $effective ) : null,
				'directives' => $settings['directives'],
				'mode'       => $settings['mode'],
				'example'    => $this->example_view( $settings ),
				'focus'      => $this->focused_step(),
			)
		);
	}

	/**
	 * The step to keep open after an action that started there (the scan).
	 *
	 * @return int Step number, or 0.
	 */
	private function focused_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; only decides which section is open.
		$code = isset( $_GET['cspp_notice'] ) ? sanitize_key( wp_unslash( $_GET['cspp_notice'] ) ) : '';
		return 0 === strpos( $code, 'scan_' ) ? 1 : 0;
	}

	/**
	 * State of the site scan for the assistant.
	 *
	 * @param array|null $last Stored result.
	 * @return array{available: bool, last: array|null}
	 */
	public static function scan_state( $last ) {
		$summary = null;
		if ( is_array( $last ) ) {
			$ok       = 0;
			$findings = 0;
			foreach ( $last['pages'] as $page ) {
				if ( isset( $page['status'] ) && 'ok' === $page['status'] ) {
					++$ok;
				}
			}
			foreach ( $last['findings'] as $finding ) {
				if ( isset( $finding['scope'] ) && 'policy' === $finding['scope'] ) {
					++$findings;
				}
			}
			$summary = array(
				'time'     => (int) $last['time'],
				'pages'    => count( $last['pages'] ),
				'pages_ok' => $ok,
				'findings' => $findings,
				'complete' => ! empty( $last['complete'] ),
			);
		}
		return array(
			'available' => ! Page_Scanner::is_disabled() && Page_Parser::is_available(),
			'last'      => $summary,
		);
	}

	/**
	 * Recommended start settings, with the words for the view.
	 *
	 * @param array $settings Settings.
	 * @return array<int, array{key: string, ok: bool, label: string, current: string, recommended: string, why: string, link: string}>
	 */
	private function advice_view( array $settings ) {
		$mode_words = array(
			Settings::MODE_OFF         => __( 'Off', 'csp-pilot' ),
			Settings::MODE_REPORT_ONLY => __( 'Report-Only', 'csp-pilot' ),
			Settings::MODE_ENFORCE     => __( 'Enforce', 'csp-pilot' ),
		);
		$flag_words = array(
			'on'  => __( 'on', 'csp-pilot' ),
			'off' => __( 'off', 'csp-pilot' ),
		);
		$texts      = array(
			'mode'            => array(
				__( 'Mode', 'csp-pilot' ),
				__( 'Report-Only first: nothing is blocked, you only see what would be.', 'csp-pilot' ),
				'#cspp-mode',
			),
			'skip_admins'     => array(
				__( 'Do not send the header to logged-in administrators', 'csp-pilot' ),
				__( 'Keeps page builders and the editor working while you test.', 'csp-pilot' ),
				'#cspp-who',
			),
			'skip_builders'   => array(
				__( 'Do not send the header inside page builders', 'csp-pilot' ),
				__( 'The editor view of builders loads scripts a policy would block.', 'csp-pilot' ),
				'#cspp-who',
			),
			'drop_extensions' => array(
				__( 'Do not store reports from browser extensions', 'csp-pilot' ),
				__( 'Extensions of single visitors only add noise to the report list.', 'csp-pilot' ),
				'#cspp-reports-settings',
			),
		);

		$view = array();
		foreach ( Recommender::settings_advice( $settings ) as $item ) {
			$text  = $texts[ $item['key'] ];
			$words = 'mode' === $item['key'] ? $mode_words : $flag_words;
			// Whoever already enforces is not told to go back to Report-Only.
			$recommended = ( 'mode' === $item['key'] && Settings::MODE_ENFORCE === $item['current'] ) ? Settings::MODE_ENFORCE : $item['recommended'];
			$view[]      = array(
				'key'         => $item['key'],
				'ok'          => $item['ok'],
				'label'       => $text[0],
				'why'         => $text[1],
				'current'     => $words[ $item['current'] ],
				'recommended' => $words[ $recommended ],
				'link'        => self::url( 'config' ) . $text[2],
			);
		}
		return $view;
	}

	/**
	 * Data for the example of the command-line answer (what the person should see).
	 *
	 * @param array $settings Settings.
	 * @return array{command: string, mode: string, header: string, policy: string, endpoints: string, host: string}
	 */
	private function example_view( array $settings ) {
		$url    = Header_Emitter::report_url();
		$policy = Policy_Builder::build( Settings::effective_directives( $settings['directives'] ), $url );
		$host   = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return array(
			'command'   => self::curl_command( home_url( '/' ) ),
			'mode'      => $settings['mode'],
			'header'    => Settings::MODE_ENFORCE === $settings['mode'] ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only',
			'policy'    => $policy,
			'endpoints' => Policy_Builder::reporting_endpoints_value( $url ),
			'host'      => is_string( $host ) ? $host : '',
		);
	}

	/**
	 * Tab "Configuration".
	 *
	 * @return void
	 */
	private function render_config() {
		$settings = Settings::get();
		$stats    = Report_Store::recent_stats( 7 );

		// Values that were rejected on the last save: show what was typed, not the stored value.
		$rejected = get_transient( 'cspp_form_' . get_current_user_id() );
		if ( is_array( $rejected ) ) {
			delete_transient( 'cspp_form_' . get_current_user_id() );
		} else {
			$rejected = array();
		}

		$this->view(
			'tab-config',
			array(
				'settings'       => $settings,
				'stats'          => $stats,
				'rejected'       => $rejected,
				'header'         => Policy_Builder::build( Settings::effective_directives( $settings['directives'] ), Header_Emitter::report_url() ),
				'draft'          => $this->draft_view( $settings ),
				'mode_set'       => Settings::mode_constant(),
				'presets'        => Presets::all(),
				'preset_preview' => $this->preset_preview( $settings ),
				'scan_missing'   => (int) ( self::scan_state( Page_Scanner::last() )['last']['findings'] ?? 0 ),
			)
		);
	}

	/**
	 * State of the collection period for the Reports tab.
	 *
	 * @return array{days: int, active: bool, ends: int}
	 */
	private function capture_view() {
		$settings = Settings::get();
		$ends     = ( $settings['capture_days'] > 0 && $settings['capture_since'] > 0 ) ? $settings['capture_since'] + $settings['capture_days'] * DAY_IN_SECONDS : 0;
		return array(
			'days'   => $settings['capture_days'],
			'active' => Settings::capture_active( $settings ),
			'ends'   => $ends,
		);
	}

	/**
	 * Preview of a service preset (read-only, protected by a nonce anyway).
	 *
	 * @param array $settings Settings.
	 * @return array|null Null when no preview was requested.
	 */
	private function preset_preview( array $settings ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified right below.
		if ( ! isset( $_GET['cspp_preset'] ) ) {
			return null;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cspp_preset_preview' ) ) {
			return array(
				'ok'    => false,
				'error' => 'nonce',
				'id'    => '',
			);
		}
		$id      = sanitize_key( wp_unslash( $_GET['cspp_preset'] ) );
		$preview = Presets::preview( $settings['directives'], $id );
		return array_merge(
			$preview,
			array(
				'id'     => $id,
				'preset' => Presets::get( $id ),
				'mode'   => $settings['mode'],
			)
		);
	}

	/**
	 * Description of a preset (what the service does, what the entry allows).
	 *
	 * @param string $id Preset id.
	 * @return string
	 */
	public static function preset_description( $id ) {
		switch ( $id ) {
			case 'google-analytics':
				return __( 'Visit statistics with Google Analytics 4 through the Google tag. Allows scripts, images and connections of Google Analytics and Google Tag Manager. Check the privacy rules (consent) for this service separately.', 'csp-pilot' );
			case 'google-tag-manager':
				return __( 'The Google Tag Manager container script. Tags that the container loads (analytics, advertising) need more entries; add them from the reports. Custom JavaScript variables need \'unsafe-eval\', which is not added here.', 'csp-pilot' );
			case 'google-recaptcha':
				return __( 'The reCAPTCHA spam protection of Google (script, frame and connection, limited to the reCAPTCHA paths).', 'csp-pilot' );
			case 'cloudflare-analytics':
				return __( 'The visit statistics of Cloudflare (Web Analytics): the beacon script and the address it reports to. When Cloudflare inserts the beacon automatically, reports go to your own site, which the template already allows.', 'csp-pilot' );
			case 'google-fonts':
				return __( 'Fonts loaded from Google (style sheet and font files). Hosting fonts on your own site avoids this connection.', 'csp-pilot' );
			case 'youtube':
				return __( 'Videos embedded from YouTube (frames). The privacy-enhanced domain youtube-nocookie.com is not included: add it from a report if you use it.', 'csp-pilot' );
			case 'vimeo':
				return __( 'Videos embedded from Vimeo (frames).', 'csp-pilot' );
			default:
				return '';
		}
	}

	/**
	 * Explanation for a notice code of a preset preview (per directive).
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function preset_note( $code ) {
		switch ( $code ) {
			case 'inherited_default':
				return __( 'This directive is empty, so the browser uses default-src. Its values are copied first, so nothing that works now stops working.', 'csp-pilot' );
			case 'was_unrestricted':
				return __( 'Nothing was restricted for this type of content so far. A new directive restricts everything else, so \'self\' is added next to the new sources. Check the result.', 'csp-pilot' );
			case 'replaced_none':
				return __( 'The directive was \'none\'. It cannot be combined with other sources, so it is replaced.', 'csp-pilot' );
			default:
				return '';
		}
	}

	/**
	 * Data about the open draft for the Configuration tab.
	 *
	 * @param array $settings Settings.
	 * @return array|null Null when there is no draft.
	 */
	private function draft_view( array $settings ) {
		if ( null === $settings['draft'] ) {
			return null;
		}
		return array(
			'changes' => Policy_Diff::changes( $settings['directives'], $settings['draft'] ),
			'header'  => Policy_Builder::build( Settings::effective_directives( $settings['draft'] ), Header_Emitter::report_url() ),
			'stats'   => Report_Store::recent_stats( 7 ),
		);
	}

	/**
	 * Tab "Reports".
	 *
	 * @return void
	 */
	private function render_reports() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters, all values are whitelisted or sanitized.
		$directive   = isset( $_GET['directive'] ) ? sanitize_text_field( wp_unslash( $_GET['directive'] ) ) : '';
		$disposition = isset( $_GET['disposition'] ) ? sanitize_key( wp_unslash( $_GET['disposition'] ) ) : '';
		$paged       = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$source      = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Only characters that can occur in a reduced source (host, port, scheme name).
		$source = substr( (string) preg_replace( '/[^A-Za-z0-9.:_\-]/', '', $source ), 0, 100 );

		if ( ! in_array( $directive, Report_Parser::KNOWN_DIRECTIVES, true ) ) {
			$directive = '';
		}
		if ( ! in_array( $disposition, array( 'report', 'enforce' ), true ) ) {
			$disposition = '';
		}

		$result = Report_Store::groups(
			array(
				'directive'   => $directive,
				'disposition' => $disposition,
				'blocked'     => $source,
				'page'        => $paged,
				'per_page'    => self::PER_PAGE,
			)
		);

		$data = array(
			'rows'        => $result['rows'],
			'total'       => $result['total'],
			'directive'   => $directive,
			'disposition' => $disposition,
			'source'      => $source,
			'paged'       => $paged,
			'pages'       => (int) ceil( $result['total'] / self::PER_PAGE ),
			'directives'  => Report_Store::directives_present(),
			'any_rows'    => Report_Store::total_rows() > 0,
			'preview'     => null,
			'cap_hit'     => Report_Store::cap_hit(),
			'scan_keys'   => Page_Scanner::found_keys(),
			'capture'     => $this->capture_view(),
		);

		// Preview of "adopt source" (read-only, protected by a nonce anyway).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified right below.
		if ( isset( $_GET['cspp_adopt'] ) ) {
			if ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cspp_adopt_preview' ) ) {
				// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified above.
				$adopt_directive   = isset( $_GET['adopt_directive'] ) ? sanitize_text_field( wp_unslash( $_GET['adopt_directive'] ) ) : '';
				$adopt_blocked     = isset( $_GET['adopt_blocked'] ) ? sanitize_text_field( wp_unslash( $_GET['adopt_blocked'] ) ) : '';
				$adopt_disposition = isset( $_GET['adopt_disposition'] ) ? sanitize_key( wp_unslash( $_GET['adopt_disposition'] ) ) : '';
				$adopt_origin      = ( isset( $_GET['adopt_origin'] ) && 'scan' === sanitize_key( wp_unslash( $_GET['adopt_origin'] ) ) ) ? 'scan' : 'report';
				$adopt_file        = isset( $_GET['adopt_file'] ) ? self::clean_file( sanitize_text_field( wp_unslash( $_GET['adopt_file'] ) ) ) : '';
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				if ( 'scan' === $adopt_origin ) {
					$finding    = Page_Scanner::find( $adopt_directive, $adopt_blocked );
					$exists     = null !== $finding;
					$adopt_file = ( $exists && '' !== $adopt_file && $adopt_file === $finding['file'] ) ? $adopt_file : '';
				} else {
					$exists     = null !== Report_Store::find_group( $adopt_directive, $adopt_blocked, $adopt_disposition );
					$adopt_file = '';
				}
				$preview = Source_Adopter::preview( Settings::get()['directives'], $adopt_directive, $adopt_blocked, $adopt_file );
				if ( $preview['ok'] && ! $exists ) {
					$preview['ok']    = false;
					$preview['error'] = 'unknown_report';
				}
				$data['preview'] = array_merge(
					$preview,
					array(
						'directive'   => $adopt_directive,
						'blocked'     => $adopt_blocked,
						'disposition' => $adopt_disposition,
						'origin'      => $adopt_origin,
						'file'        => $adopt_file,
						'mode'        => Settings::get()['mode'],
					)
				);
			} else {
				$data['preview'] = array(
					'ok'    => false,
					'error' => 'nonce',
				);
			}
		}

		$this->view( 'tab-reports', $data );
	}

	/**
	 * Command line that shows the response headers of the given address, ready to copy.
	 *
	 * The address is quoted only when it contains characters a shell would treat specially, so the
	 * usual case stays plain and works in every shell, including the Windows command prompt.
	 *
	 * @param string $url Absolute URL (the home page).
	 * @return string
	 */
	public static function curl_command( $url ) {
		$url = (string) $url;
		if ( 1 !== preg_match( '#^[A-Za-z0-9\-._~:/]+$#', $url ) ) {
			$url = "'" . str_replace( "'", "'\\''", $url ) . "'";
		}
		return 'curl -I ' . $url;
	}

	/**
	 * Tab "Site scan".
	 *
	 * @return void
	 */
	private function render_scan() {
		$settings = Settings::get();
		$posts    = get_posts(
			array(
				'post_type'      => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'    => 'publish',
				'has_password'   => false,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);

		// Review of a pasted policy (read-only, protected by a nonce anyway).
		$import = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified right below.
		if ( isset( $_GET['cspp_import'] ) ) {
			if ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cspp_import_preview' ) ) {
				$text = Policy_Importer::sanitize( get_transient( 'cspp_import_' . get_current_user_id() ) );
				if ( '' !== $text ) {
					$import = array_merge( Policy_Importer::review( $text, $settings['directives'] ), array( 'ok' => true ) );
				}
			}
			if ( null === $import ) {
				$import = array( 'ok' => false );
			}
		}

		$this->view(
			'tab-scan',
			array(
				'last'     => Page_Scanner::last(),
				'disabled' => Page_Scanner::is_disabled(),
				'no_dom'   => ! Page_Parser::is_available(),
				'posts'    => $posts,
				'mode'     => $settings['mode'],
				'draft'    => null !== $settings['draft'],
				'import'   => $import,
			)
		);
	}

	/**
	 * Why a page could not be scanned.
	 *
	 * @param string $code Error code of a page entry.
	 * @param int    $http HTTP status, when relevant.
	 * @return string
	 */
	public static function scan_error_text( $code, $http = 0 ) {
		switch ( $code ) {
			case 'foreign':
				return __( 'The address does not belong to this site.', 'csp-pilot' );
			case 'redirect_foreign':
				return __( 'The page redirects to another site. That is not followed.', 'csp-pilot' );
			case 'redirect_loop':
				return __( 'Too many redirects.', 'csp-pilot' );
			case 'request':
				return __( 'The request failed (many servers block requests to themselves; try the manual check on the self-test tab).', 'csp-pilot' );
			case 'status':
				/* translators: %d: HTTP status code */
				return sprintf( __( 'The page answered with status %d (access protection, maintenance mode or a firewall?).', 'csp-pilot' ), (int) $http );
			case 'type':
				return __( 'The answer is not an HTML page.', 'csp-pilot' );
			case 'runtime':
				return __( 'Skipped: the time limit of one scan was reached.', 'csp-pilot' );
			case 'dom_missing':
				return __( 'The PHP extension “DOM” is missing.', 'csp-pilot' );
			default:
				return __( 'The page could not be checked.', 'csp-pilot' );
		}
	}

	/**
	 * Explanation of the class of a rule in the import review.
	 *
	 * @param string $rule_class Class: safe, risky, unsafe, present, skipped.
	 * @param string $reason     Reason code.
	 * @return string
	 */
	public static function import_reason_text( $rule_class, $reason ) {
		switch ( $reason ) {
			case 'nonce_hash':
				return __( 'A nonce or hash. CSP Pilot does not create or manage these.', 'csp-pilot' );
			case 'unsupported_keyword':
				return __( 'A keyword that CSP Pilot does not support.', 'csp-pilot' );
			case 'any_host':
				return __( 'Allows every host. Not imported.', 'csp-pilot' );
			case 'invalid':
				return __( 'Not valid in the editor of CSP Pilot.', 'csp-pilot' );
			case 'keyword_not_allowed':
				return __( 'This keyword is not allowed in this directive.', 'csp-pilot' );
			case 'unsafe_keyword':
				return __( 'Allows inline code or code made from text. Only add it knowingly.', 'csp-pilot' );
			case 'risky_scheme':
			case 'too_broad':
				return __( 'Very broad for this directive: it practically switches the policy off here.', 'csp-pilot' );
			case 'public_host':
				return __( 'A public host or shared domain where anybody can publish files.', 'csp-pilot' );
			case 'none':
				return __( '\'none\' restricts. Import only adds.', 'csp-pilot' );
		}
		if ( 'present' === $rule_class ) {
			return __( 'Already in your policy.', 'csp-pilot' );
		}
		return '';
	}

	/**
	 * Tab "Self-test & help".
	 *
	 * @return void
	 */
	private function render_selftest() {
		$this->view(
			'tab-selftest',
			array(
				'last'    => Self_Test::last(),
				'privacy' => self::privacy_text(),
				'url'     => Header_Emitter::report_url(),
				'curl'    => self::curl_command( home_url( '/' ) ),
				'example' => $this->example_view( Settings::get() ),
			)
		);
	}

	/**
	 * Plain-language name of the kind of content a directive controls.
	 *
	 * @param string $directive Directive field.
	 * @return string
	 */
	public static function directive_label( $directive ) {
		$labels = array(
			'default-src'     => __( 'anything not named elsewhere', 'csp-pilot' ),
			'script-src'      => __( 'scripts', 'csp-pilot' ),
			'style-src'       => __( 'style sheets', 'csp-pilot' ),
			'img-src'         => __( 'images', 'csp-pilot' ),
			'font-src'        => __( 'fonts', 'csp-pilot' ),
			'connect-src'     => __( 'connections (where data is sent)', 'csp-pilot' ),
			'frame-src'       => __( 'embedded frames', 'csp-pilot' ),
			'media-src'       => __( 'audio and video', 'csp-pilot' ),
			'worker-src'      => __( 'background workers', 'csp-pilot' ),
			'object-src'      => __( 'plugins and objects', 'csp-pilot' ),
			'base-uri'        => __( 'the base address', 'csp-pilot' ),
			'form-action'     => __( 'form targets', 'csp-pilot' ),
			'frame-ancestors' => __( 'who may embed your site', 'csp-pilot' ),
		);
		return isset( $labels[ $directive ] ) ? $labels[ $directive ] : $directive;
	}

	/**
	 * Explanation of a notice code from the adopt preview.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function adopt_note( $code ) {
		switch ( $code ) {
			case 'inherited_default':
				return __( 'This directive is empty, so the browser currently uses default-src. The values of default-src were copied and the new source was added, so nothing that works now stops working.', 'csp-pilot' );
			case 'was_unrestricted':
				return __( 'Nothing was restricted for this type of content so far. A new directive restricts everything else, so \'self\' was added next to the new source. Check the result carefully.', 'csp-pilot' );
			case 'replaced_none':
				return __( 'The directive was \'none\'. \'none\' cannot be combined with other sources, so it is replaced by the new source.', 'csp-pilot' );
			default:
				return '';
		}
	}

	/**
	 * Version string of an admin asset: plugin version plus the file's modification time, so that
	 * browsers and CDNs load a changed file even when the plugin version stays the same.
	 *
	 * @param string $path Path relative to the plugin folder.
	 * @return string
	 */
	public static function asset_version( $path ) {
		$mtime = @filemtime( CSPP_DIR . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing file only means no time suffix.
		return false === $mtime ? CSPP_VERSION : CSPP_VERSION . '.' . $mtime;
	}

	/**
	 * Why an own style sheet could not be read by the site scan.
	 *
	 * @param array $failed Entry of "failed_stylesheets".
	 * @return string
	 */
	public static function failed_stylesheet_text( array $failed ) {
		$error = isset( $failed['error'] ) ? (string) $failed['error'] : '';
		if ( 'type' === $error && ! empty( $failed['redirected'] ) ) {
			return __( 'The address redirects to a normal page instead of a style sheet. The file probably no longer exists (for page builders such as Elementor: regenerate the CSS files). Browsers cannot load it either.', 'csp-pilot' );
		}
		if ( 'type' === $error ) {
			return __( 'The answer is not a style sheet (wrong content type). Browsers ignore it as well.', 'csp-pilot' );
		}
		if ( 'status' === $error ) {
			/* translators: %d: HTTP status code */
			return sprintf( __( 'The server answers with status %d. If the file is missing, browsers cannot load it either.', 'csp-pilot' ), isset( $failed['status'] ) ? (int) $failed['status'] : 0 );
		}
		if ( 'redirect_foreign' === $error ) {
			return __( 'The address redirects to another site, which the scan does not follow.', 'csp-pilot' );
		}
		return __( 'The request failed (time limit, firewall or CDN).', 'csp-pilot' );
	}

	/**
	 * Which limit of the site scan was reached on a page.
	 *
	 * @param string $code Limit code from Page_Scanner.
	 * @return string
	 */
	public static function scan_limit_text( $code ) {
		switch ( $code ) {
			case 'page_size':
				return __( 'The page is larger than 2 MB; only the first 2 MB were read.', 'csp-pilot' );
			case 'elements':
				return __( 'The page has more than 5,000 elements, 1,000 addresses or 100 style sheets; the rest was not read.', 'csp-pilot' );
			case 'css_count':
				/* translators: %d: maximum number of style sheets */
				return sprintf( __( 'More than %d different style sheets of your site in this scan; the others were not read.', 'csp-pilot' ), Page_Scanner::MAX_CSS_FILES );
			case 'css_size':
				return __( 'A style sheet is larger than 512 KB; only its beginning was read.', 'csp-pilot' );
			case 'css_failed':
				return __( 'A style sheet of your site could not be read (see the list below the table).', 'csp-pilot' );
			default:
				return '';
		}
	}

	/**
	 * Why a source cannot be adopted with a button.
	 *
	 * @param string $kind Kind from Source_Adopter::classify_blocked().
	 * @return string
	 */
	public static function not_adoptable_text( $kind ) {
		switch ( $kind ) {
			case 'inline':
				return __( 'Inline code or styles. Fix the cause (move it into a file) or, knowingly, allow \'unsafe-inline\' in the directive and understand the risk.', 'csp-pilot' );
			case 'eval':
				return __( 'Code created from text (eval). Fix the cause (find the script that does it) or, knowingly, allow \'unsafe-eval\' and understand the risk. Only a few hits on a single page often come from a browser extension or translation tool of one visitor.', 'csp-pilot' );
			case 'data':
				return __( 'A data: address. A button is offered only for images, fonts and media. In other directives, add data: yourself only if you must; it allows a whole class of content.', 'csp-pilot' );
			case 'blob':
				return __( 'A blob: address. A button is offered only for workers, images and media. In other directives, add blob: yourself only if you must; it allows a whole class of content.', 'csp-pilot' );
			case 'extension':
				return __( 'A browser extension of one visitor. This is noise: do not allow it.', 'csp-pilot' );
			default:
				return __( 'This source cannot be adopted with a button.', 'csp-pilot' );
		}
	}

	/**
	 * Explanation for an error code of the adopt preview.
	 *
	 * @param array $preview Preview.
	 * @return string
	 */
	public static function adopt_error_text( array $preview ) {
		$error = isset( $preview['error'] ) ? $preview['error'] : '';
		switch ( $error ) {
			case 'nonce':
				return __( 'The link has expired. Please open the preview again from the list.', 'csp-pilot' );
			case 'no_field':
				return __( 'This directive has no field in the editor.', 'csp-pilot' );
			case 'not_adoptable':
				return self::not_adoptable_text( isset( $preview['kind'] ) ? $preview['kind'] : '' );
			case 'already_present':
				return __( 'This source is already in the policy. If the report still appears, it may come from an older page copy in a cache.', 'csp-pilot' );
			case 'already_covered':
				return __( 'This source is already allowed, because the directive contains https:.', 'csp-pilot' );
			case 'unknown_report':
				return __( 'This report no longer exists.', 'csp-pilot' );
			case 'risky_source':
				$reason = isset( $preview['kind'] ) ? $preview['kind'] : '';
				if ( 'public_host' === $reason ) {
					return __( 'This is a public host or shared domain where anybody can publish files. Allowing all of it for scripts would let an attacker run their own code. If you need one file from it, add the exact file address in the directive yourself (for example https://cdn.example.net/lib/file.js).', 'csp-pilot' );
				}
				return __( 'This source is so broad that it would practically switch the policy off in this directive, so it is not offered as a button. Name the exact hosts you need in the directive yourself.', 'csp-pilot' );
			default:
				return __( 'This source is not valid and cannot be added.', 'csp-pilot' );
		}
	}
}
