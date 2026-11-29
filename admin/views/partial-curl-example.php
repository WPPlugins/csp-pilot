<?php
/**
 * The command-line check with an example of the answer: what you should see, and what a problem
 * looks like. Built from the real settings of this site, so the example matches what appears.
 *
 * @package CspPilot
 *
 * @var array $data Key: example (see Admin_Page::example_view()).
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_ex      = $data['example'];
$cspp_header  = $cspp_ex['header'];
$cspp_date    = gmdate( 'D, d M Y H:i:s' ) . ' GMT';
$cspp_off     = Settings::MODE_OFF === $cspp_ex['mode'];
$cspp_policy  = $cspp_ex['policy'];
$cspp_hasline = ( '' !== $cspp_policy && ! $cspp_off );
$cspp_allowed = array( 'mark' => array( 'class' => array() ) );

/**
 * Terminal text: every line is escaped; a line with a CSS class is marked as the one to look at.
 *
 * @param array $lines Lines: array( text, class ).
 * @return string
 */
$cspp_terminal = static function ( array $lines ) {
	$out = array();
	foreach ( $lines as $line ) {
		$out[] = '' !== $line[1] ? '<mark class="' . esc_attr( $line[1] ) . '">' . esc_html( $line[0] ) . '</mark>' : esc_html( $line[0] );
	}
	return implode( "\n", $out );
};

$cspp_lines_host = '' !== $cspp_ex['host'] ? $cspp_ex['host'] : 'example.com';
$cspp_good       = array(
	array( '$ ' . $cspp_ex['command'], '' ),
	array( 'HTTP/2 200', '' ),
	array( 'date: ' . $cspp_date, '' ),
	array( '…', '' ),
	array( strtolower( $cspp_header ) . ': ' . $cspp_policy, 'cspp-hit' ),
);
if ( '' !== $cspp_ex['endpoints'] ) {
	$cspp_good[] = array( 'reporting-endpoints: ' . $cspp_ex['endpoints'], 'cspp-hit' );
}
$cspp_good[] = array( '…', '' );
$cspp_none   = array(
	array( 'HTTP/2 200', '' ),
	array( 'date: ' . $cspp_date, '' ),
	array( '…', '' ),
	array( 'link: <https://' . $cspp_lines_host . '/wp-json/>; rel="https://api.w.org/"', '' ),
	array( '…', '' ),
);
$cspp_twice  = array(
	array( '…', '' ),
	array( strtolower( $cspp_header ) . ': ' . ( '' !== $cspp_policy ? $cspp_policy : "default-src 'self'; …" ), 'cspp-hit cspp-hit-bad' ),
	array( strtolower( $cspp_header ) . ": default-src 'self'; …", 'cspp-hit cspp-hit-bad' ),
	array( '…', '' ),
);
?>
<div class="cspp-example">
	<h3 class="cspp-example-title"><span class="cspp-num" aria-hidden="true">A</span> <?php esc_html_e( 'Run this command', 'csp-pilot' ); ?></h3>
	<p><?php esc_html_e( 'Open a terminal (macOS: the app “Terminal”; Windows 10 or later: “PowerShell” or “Command Prompt”; Linux: your terminal), paste the line and press Enter. It only asks your own site for its headers, it changes nothing. The address is already filled in for this site.', 'csp-pilot' ); ?></p>
	<pre class="cspp-header cspp-copy" data-cspp-copy="<?php echo esc_attr( $cspp_ex['command'] ); ?>"><?php echo esc_html( $cspp_ex['command'] ); ?></pre>

	<h3 class="cspp-example-title"><span class="cspp-num" aria-hidden="true">B</span> <?php esc_html_e( 'What you should see', 'csp-pilot' ); ?></h3>
	<?php if ( $cspp_off ) : ?>
		<p class="cspp-warning"><?php esc_html_e( 'The mode is “Off”, so no line from CSP Pilot is expected right now. Switch to Report-Only on the Configuration tab first.', 'csp-pilot' ); ?></p>
	<?php elseif ( ! $cspp_hasline ) : ?>
		<p class="cspp-warning"><?php esc_html_e( 'The policy is empty, so no header is sent. Fill at least one directive on the Configuration tab first.', 'csp-pilot' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'The answer is a list of lines. Look for the two marked lines. The other lines differ from server to server and do not matter here.', 'csp-pilot' ); ?></p>
		<div class="cspp-terminal cspp-terminal-good" role="figure" aria-label="<?php esc_attr_e( 'Example of a correct answer', 'csp-pilot' ); ?>">
			<span class="cspp-terminal-label cspp-label-good"><?php esc_html_e( 'Correct', 'csp-pilot' ); ?></span>
			<pre><?php echo wp_kses( $cspp_terminal( $cspp_good ), $cspp_allowed ); ?></pre>
		</div>
		<ul class="cspp-legend">
			<li>
				<?php
				printf(
					/* translators: %s: header name */
					esc_html__( 'The first marked line must start with %s. Exactly one such line.', 'csp-pilot' ),
					'<code>' . esc_html( strtolower( $cspp_header ) ) . '</code>'
				);
				?>
			</li>
			<?php if ( '' !== $cspp_ex['endpoints'] ) : ?>
				<li>
					<?php
					printf(
						/* translators: %s: header name */
						esc_html__( 'The second marked line, %s, tells the browser where to send its reports.', 'csp-pilot' ),
						'<code>reporting-endpoints</code>'
					);
					?>
				</li>
			<?php endif; ?>
			<li><?php esc_html_e( 'The text after the header name is your policy. Your own fields on the Configuration tab are what appears there.', 'csp-pilot' ); ?></li>
		</ul>
	<?php endif; ?>

	<h3 class="cspp-example-title"><span class="cspp-num" aria-hidden="true">C</span> <?php esc_html_e( 'If it looks different', 'csp-pilot' ); ?></h3>
	<div class="cspp-problems">
		<div class="cspp-problem">
			<h4><?php esc_html_e( 'The marked lines are missing', 'csp-pilot' ); ?></h4>
			<div class="cspp-terminal cspp-terminal-bad" role="figure" aria-label="<?php esc_attr_e( 'Example of an answer without the header', 'csp-pilot' ); ?>">
				<span class="cspp-terminal-label cspp-label-bad"><?php esc_html_e( 'Problem', 'csp-pilot' ); ?></span>
				<pre><?php echo wp_kses( $cspp_terminal( $cspp_none ), $cspp_allowed ); ?></pre>
			</div>
			<p><?php esc_html_e( 'The browser would get no policy and report nothing. Likely causes: the mode is “Off”, a page cache or a CDN still serves an old copy of the page, or a security plugin removes the header. Empty the caches (also at the CDN) and run the command again.', 'csp-pilot' ); ?></p>
		</div>
		<div class="cspp-problem">
			<h4><?php esc_html_e( 'There are two policy lines', 'csp-pilot' ); ?></h4>
			<div class="cspp-terminal cspp-terminal-bad" role="figure" aria-label="<?php esc_attr_e( 'Example of an answer with two policies', 'csp-pilot' ); ?>">
				<span class="cspp-terminal-label cspp-label-bad"><?php esc_html_e( 'Problem', 'csp-pilot' ); ?></span>
				<pre><?php echo wp_kses( $cspp_terminal( $cspp_twice ), $cspp_allowed ); ?></pre>
			</div>
			<p><?php esc_html_e( 'Another plugin, your server or a CDN sends a policy as well. Browsers apply all of them at once, so the strictest combination wins and your own fields no longer decide alone. Use “Take over rules of another policy” on the Site scan tab, then remove the other policy.', 'csp-pilot' ); ?></p>
		</div>
	</div>

	<details class="cspp-explain">
		<summary><?php esc_html_e( 'No terminal at hand? Check in the browser', 'csp-pilot' ); ?></summary>
		<ol>
			<li><?php esc_html_e( 'Open your home page in a private window, so you are not logged in.', 'csp-pilot' ); ?></li>
			<li><?php esc_html_e( 'Press F12 (on a Mac: Option + Command + I) and open the tab “Network”.', 'csp-pilot' ); ?></li>
			<li><?php esc_html_e( 'Reload the page and click the first entry in the list (the page itself).', 'csp-pilot' ); ?></li>
			<li><?php esc_html_e( 'Look at “Response headers” on the right: the same marked lines must be there.', 'csp-pilot' ); ?></li>
		</ol>
	</details>
</div>
