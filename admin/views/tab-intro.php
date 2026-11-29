<?php
/**
 * Tab "Introduction": the five steps of the rollout.
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_intro().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_titles = array(
	1 => __( 'Scan your site', 'csp-pilot' ),
	2 => __( 'Observe', 'csp-pilot' ),
	3 => __( 'Evaluate', 'csp-pilot' ),
	4 => __( 'Check', 'csp-pilot' ),
	5 => __( 'Enforce', 'csp-pilot' ),
);

$cspp_why = array(
	1 => __( 'A policy can only be right if you know which outside services your site really uses (analytics, fonts, maps, videos, chat, forms). Without that list you either block too much or allow too much. The site scan reads your pages the way a visitor sees them and builds that list for you; below it, you see what it recommends. What can go wrong: the scan does not see what scripts load later or pages that are rarely used, so the reports in the next steps still matter.', 'csp-pilot' ),
	2 => __( 'In Report-Only mode the browser only reports what the policy would block. Nothing is blocked and your site works as before. That is how you find forgotten services without breaking anything. What can go wrong: if the header does not reach the browser (cache, CDN), no reports arrive and everything looks fine. Step 4 checks this.', 'csp-pilot' ),
	3 => __( 'Every report says: the policy would block this. For each one decide: do I need it? Then adopt the source. If not, leave it. What can go wrong: reports from browser extensions are noise, and adopting them widens the policy for nothing. A quiet week with little traffic does not prove that nothing is left, so visit the rarely used pages yourself.', 'csp-pilot' ),
	4 => __( 'A page cache, a CDN or a second plugin can remove or double the header. The self-test checks that exactly one policy arrives and that a test report is stored. What can go wrong: if the server blocks requests to itself, the test is skipped and you have to check by hand once.', 'csp-pilot' ),
	5 => __( 'In Enforce mode the browser blocks what the policy does not allow. That is where the protection comes from, and also where mistakes show: a forgotten service stops working. What can go wrong: contact forms, search, consent banners or embedded content break. Test them right after switching, and know how to switch back (emergency switch or setting). Later changes that could block something go through a draft first, which runs as Report-Only next to the enforced policy.', 'csp-pilot' ),
);

$cspp_status_label = array(
	'done'   => __( 'Done', 'csp-pilot' ),
	'open'   => __( 'Open', 'csp-pilot' ),
	'notice' => __( 'Note', 'csp-pilot' ),
);

$cspp_step_names = array(
	1 => __( 'Scan your site', 'csp-pilot' ),
	2 => __( 'Observe', 'csp-pilot' ),
	3 => __( 'Evaluate', 'csp-pilot' ),
	4 => __( 'Check', 'csp-pilot' ),
);

/**
 * Detail line of a step, computed from real data.
 *
 * @param array $step       Step.
 * @param array $step_names Names of steps 2 to 4.
 * @return string
 */
$cspp_detail = static function ( array $step, array $step_names ) {
	$code = $step['code'];
	$info = $step['data'];
	switch ( $step['id'] . ':' . $code ) {
		case '1:manual':
			return __( 'This step is manual and is not checked automatically.', 'csp-pilot' );
		case '1:unavailable':
			return __( 'The site scan is not available on this server (switched off or the PHP extension “DOM” is missing). Take stock by hand, as described below.', 'csp-pilot' );
		case '1:none':
			return __( 'Your site has not been scanned yet. Start with the button below, it takes a few seconds.', 'csp-pilot' );
		case '1:unreadable':
			return __( 'The last scan could not read any page, so it says nothing about your site. Many servers block requests to themselves. Take stock by hand, as described below.', 'csp-pilot' );
		case '1:findings':
			return sprintf(
				/* translators: %d: number of sources */
				_n( 'The last scan found %d source that your policy does not allow yet. See the recommendations below.', 'The last scan found %d sources that your policy does not allow yet. See the recommendations below.', (int) $info['findings'], 'csp-pilot' ),
				(int) $info['findings']
			);
		case '1:incomplete':
			return __( 'The last scan found nothing missing, but it is incomplete (a page could not be read completely, or a limit was reached). That is not proof that nothing is missing.', 'csp-pilot' );
		case '1:clean':
			return __( 'The last scan found nothing that your policy does not allow. It does not see what scripts load later, so keep watching the reports.', 'csp-pilot' );
		case '2:report_only':
			return __( 'Report-Only mode is active.', 'csp-pilot' );
		case '2:enforce':
			return __( 'Enforce mode is active.', 'csp-pilot' );
		case '2:off':
			return __( 'The mode is “Off”. Switch to Report-Only.', 'csp-pilot' );
		case '2:disabled':
			return __( 'The emergency switch CSPP_DISABLE is set in wp-config.php, so no header is sent.', 'csp-pilot' );
		case '3:has_reports':
			return sprintf(
				/* translators: 1: number of different reports, 2: number of hits */
				_n( '%1$d different report in the last 7 days (%2$d hits in total).', '%1$d different reports in the last 7 days (%2$d hits in total).', (int) $info['groups'], 'csp-pilot' ),
				(int) $info['groups'],
				(int) $info['hits']
			) . ( ! empty( $info['cap_hit'] ) ? ' ' . __( 'The list was full at times, so older reports may be missing.', 'csp-pilot' ) : '' );
		case '3:capture_over':
			return __( 'The collection period is over, so new reports are not stored and a quiet list proves nothing. Restart the collection on the Reports tab.', 'csp-pilot' );
		case '3:cap_hit':
			return __( 'No reports in the last 7 days, but the list was full at times and older reports were deleted. Raise the limit on the Configuration tab and watch for a while longer.', 'csp-pilot' );
		case '3:waiting':
			return __( 'No reports yet, and Report-Only has been running for less than 7 days. Visit your pages yourself and wait a few days.', 'csp-pilot' );
		case '3:clean':
			return __( 'No reports in the last 7 days.', 'csp-pilot' );
		case '3:inactive':
			return __( 'Needs Report-Only or Enforce mode.', 'csp-pilot' );
		case '4:none':
			return __( 'The self-test has not been run yet.', 'csp-pilot' );
		case '4:passed':
			return sprintf(
				/* translators: %s: date and time */
				__( 'The last self-test passed (%s).', 'csp-pilot' ),
				Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $info['time'] ) )
			);
		case '4:warn':
			return sprintf(
				/* translators: %s: date and time */
				__( 'The last self-test (%s) ended with warnings. Read them on the self-test tab.', 'csp-pilot' ),
				Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $info['time'] ) )
			);
		case '4:failed':
			return sprintf(
				/* translators: %s: date and time */
				__( 'The last self-test (%s) failed. Read the reasons on the self-test tab.', 'csp-pilot' ),
				Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $info['time'] ) )
			);
		case '4:skipped':
			return sprintf(
				/* translators: %s: date and time */
				__( 'The last self-test (%s) could not check anything from the server. Do the manual test described on the self-test tab.', 'csp-pilot' ),
				Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $info['time'] ) )
			);
		case '5:enforced':
			return __( 'Enforce mode is active.', 'csp-pilot' );
		case '5:enforced_draft':
			return __( 'Enforce mode is active, and a draft for a stricter policy is open. Watch its Report-Only reports, then adopt or discard it on the Configuration tab.', 'csp-pilot' );
		case '5:ready':
			return __( 'The steps before are done. Switching to Enforce is recommended now.', 'csp-pilot' );
		case '5:not_ready':
			$names = array();
			foreach ( $info['blockers'] as $blocker ) {
				$names[] = isset( $step_names[ $blocker ] ) ? $step_names[ $blocker ] : '';
			}
			return sprintf(
				/* translators: %s: list of step names */
				__( 'Recommended once the steps before are done. Still open or with a note: %s. You may switch anyway; the decision is yours.', 'csp-pilot' ),
				implode( ', ', array_filter( $names ) )
			);
	}
	return '';
};

$cspp_links = array(
	2 => array( Admin_Page::url( 'config' ) . '#cspp-mode', __( 'Open the configuration', 'csp-pilot' ) ),
	3 => array( Admin_Page::url( 'reports' ), __( 'Open the reports', 'csp-pilot' ) ),
	4 => array( Admin_Page::url( 'selftest' ), __( 'Open the self-test', 'csp-pilot' ) ),
	5 => array( Admin_Page::url( 'config' ) . '#cspp-mode', __( 'Open the mode setting', 'csp-pilot' ) ),
);
?>
<p class="cspp-lead">
	<?php esc_html_e( 'A Content Security Policy (CSP) is a rule set that your website sends to the browser. It states where a page may load scripts, images and other content from. Done carefully, it limits the damage when a third-party script is compromised. Done carelessly, it breaks your site. That is why you go in five small steps, and why nothing is ever switched to “Enforce” automatically.', 'csp-pilot' ); ?>
</p>

<?php
$cspp_done = 0;
foreach ( $data['steps'] as $cspp_s ) {
	if ( 'done' === $cspp_s['status'] ) {
		++$cspp_done;
	}
}
?>
<nav class="cspp-stepper-wrap" aria-label="<?php esc_attr_e( 'Your progress', 'csp-pilot' ); ?>">
	<ol class="cspp-stepper">
		<?php foreach ( $data['steps'] as $cspp_s ) : ?>
			<li class="cspp-stepper-item cspp-status-<?php echo esc_attr( $cspp_s['status'] ); ?><?php echo $cspp_s['current'] ? ' cspp-current' : ''; ?>">
				<a href="#cspp-step-<?php echo esc_attr( (string) $cspp_s['id'] ); ?>"<?php echo $cspp_s['current'] ? ' aria-current="step"' : ''; ?>>
					<span class="cspp-stepper-dot" aria-hidden="true"><?php echo esc_html( 'done' === $cspp_s['status'] ? '✓' : ( 'notice' === $cspp_s['status'] ? '!' : (string) $cspp_s['id'] ) ); ?></span>
					<span class="cspp-stepper-label"><?php echo esc_html( $cspp_titles[ $cspp_s['id'] ] ); ?></span>
					<span class="cspp-stepper-state"><?php echo esc_html( $cspp_status_label[ $cspp_s['status'] ] ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ol>
	<p class="cspp-progress-text description">
		<?php
		printf(
			/* translators: %d: number of finished steps out of 5 */
			esc_html__( '%d of 5 steps done. The status is calculated from your settings, the scan, the reports and the self-test; nothing is ticked off by hand.', 'csp-pilot' ),
			(int) $cspp_done
		);
		?>
	</p>
</nav>

<ol class="cspp-steps">
	<?php foreach ( $data['steps'] as $cspp_step ) : ?>
		<?php
		$cspp_id      = $cspp_step['id'];
		$cspp_classes = 'cspp-step cspp-status-' . $cspp_step['status'] . ( $cspp_step['current'] ? ' cspp-current' : '' );
		$cspp_open    = $cspp_step['current'] || $data['focus'] === $cspp_id;
		?>
		<li class="<?php echo esc_attr( $cspp_classes ); ?>" id="cspp-step-<?php echo esc_attr( (string) $cspp_id ); ?>">
			<details class="cspp-step-details"<?php echo $cspp_open ? ' open' : ''; ?>>
				<summary>
					<span class="cspp-step-title">
						<?php
						printf(
							/* translators: 1: step number, 2: step title */
							esc_html__( 'Step %1$d: %2$s', 'csp-pilot' ),
							(int) $cspp_id,
							esc_html( $cspp_titles[ $cspp_id ] )
						);
						?>
					</span>
					<span class="cspp-badge cspp-badge-<?php echo esc_attr( $cspp_step['status'] ); ?>"><?php echo esc_html( $cspp_status_label[ $cspp_step['status'] ] ); ?></span>
					<?php if ( $cspp_step['current'] ) : ?>
						<span class="cspp-badge cspp-badge-current"><?php esc_html_e( 'Start here', 'csp-pilot' ); ?></span>
					<?php endif; ?>
					<span class="cspp-step-sub"><?php echo esc_html( $cspp_detail( $cspp_step, $cspp_step_names ) ); ?></span>
				</summary>

				<div class="cspp-step-body">
					<p class="cspp-why"><?php echo esc_html( $cspp_why[ $cspp_id ] ); ?></p>

					<?php if ( 1 === $cspp_id ) : ?>
						<?php $this->view( 'partial-step-scan', $data ); ?>
					<?php endif; ?>

					<?php if ( 2 === $cspp_id ) : ?>
						<?php $this->view( 'partial-step-settings', $data ); ?>
					<?php endif; ?>

					<?php if ( 4 === $cspp_id ) : ?>
						<?php $this->view( 'partial-curl-example', $data ); ?>
					<?php endif; ?>

					<?php if ( isset( $cspp_links[ $cspp_id ] ) ) : ?>
						<p><a class="button<?php echo ( 'open' === $cspp_step['status'] || $cspp_step['current'] ) ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $cspp_links[ $cspp_id ][0] ); ?>"><?php echo esc_html( $cspp_links[ $cspp_id ][1] ); ?></a></p>
					<?php endif; ?>
				</div>
			</details>
		</li>
	<?php endforeach; ?>
</ol>
