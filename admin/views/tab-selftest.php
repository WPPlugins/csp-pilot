<?php
/**
 * Tab "Self-test & help".
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_selftest().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_status_text = array(
	'ok'   => __( 'OK', 'csp-pilot' ),
	'warn' => __( 'Warning', 'csp-pilot' ),
	'fail' => __( 'Problem', 'csp-pilot' ),
	'skip' => __( 'Skipped', 'csp-pilot' ),
);
$cspp_overall     = array(
	'ok'      => __( 'Passed', 'csp-pilot' ),
	'warn'    => __( 'Passed with warnings', 'csp-pilot' ),
	'fail'    => __( 'Problem found', 'csp-pilot' ),
	'skipped' => __( 'Could not be checked from here', 'csp-pilot' ),
);
$cspp_last        = $data['last'];
?>
<h2><?php esc_html_e( 'Self-test', 'csp-pilot' ); ?></h2>
<p><?php esc_html_e( 'A policy only helps if the browser really receives it. A page cache, a CDN or a second plugin can remove the header or send it twice. The self-test requests your own home page and checks which headers arrive, then sends a sample report to your report address and checks that it is stored. It contacts only your own site, nothing outside.', 'csp-pilot' ); ?></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="cspp_run_selftest" />
	<?php wp_nonce_field( 'cspp_run_selftest' ); ?>
	<?php submit_button( __( 'Check now', 'csp-pilot' ), 'primary', 'submit', false ); ?>
</form>

<?php if ( null !== $cspp_last ) : ?>
	<h3>
		<?php
		printf(
			/* translators: 1: result, 2: date and time */
			esc_html__( 'Last result: %1$s (%2$s)', 'csp-pilot' ),
			esc_html( isset( $cspp_overall[ $cspp_last['overall'] ] ) ? $cspp_overall[ $cspp_last['overall'] ] : '' ),
			esc_html( Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $cspp_last['time'] ) ) )
		);
		?>
	</h3>
	<ul class="cspp-checks">
		<?php foreach ( (array) $cspp_last['checks'] as $cspp_check ) : ?>
			<?php $cspp_status = isset( $cspp_check['status'] ) ? $cspp_check['status'] : 'skip'; ?>
			<li class="cspp-check cspp-check-<?php echo esc_attr( $cspp_status ); ?>">
				<span class="cspp-badge cspp-badge-<?php echo esc_attr( $cspp_status ); ?>"><?php echo esc_html( isset( $cspp_status_text[ $cspp_status ] ) ? $cspp_status_text[ $cspp_status ] : '' ); ?></span>
				<?php echo esc_html( isset( $cspp_check['message'] ) ? $cspp_check['message'] : '' ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<h2><?php esc_html_e( 'Manual test', 'csp-pilot' ); ?></h2>
<p><?php esc_html_e( 'If the self-test is skipped (many servers block requests to themselves), check by hand, once. This is also the safest way to see what a visitor really gets, because it goes through your cache and CDN like any visitor.', 'csp-pilot' ); ?></p>
<?php $this->view( 'partial-curl-example', $data ); ?>
<p><?php esc_html_e( 'In the “Console” tab of the developer tools, the browser prints a message for every violation, marked “[Report Only]” in Report-Only mode.', 'csp-pilot' ); ?></p>

<h2><?php esc_html_e( 'Your report address', 'csp-pilot' ); ?></h2>
<p><code><?php echo esc_html( $data['url'] ); ?></code></p>
<p class="description"><?php esc_html_e( 'Browsers send their reports here. The address is public on purpose, because browsers send reports without logging in. It accepts only small reports, limits how many it takes and stores only reduced data. If a security plugin or firewall blocks the REST API for visitors, reports cannot arrive.', 'csp-pilot' ); ?></p>

<h2><?php esc_html_e( 'Emergency switch', 'csp-pilot' ); ?></h2>
<p><?php esc_html_e( 'If a policy breaks your site and you cannot reach this page, add this line to your wp-config.php (above the line “That\'s all, stop editing!”). CSP Pilot then sends no header at all:', 'csp-pilot' ); ?></p>
<pre class="cspp-header">define( 'CSPP_DISABLE', true );</pre>
<p class="description"><?php esc_html_e( 'Remove the line again to switch the plugin on. If a page cache or CDN has stored pages with the header, empty it as well.', 'csp-pilot' ); ?></p>

<h2><?php esc_html_e( 'Text for your privacy statement', 'csp-pilot' ); ?></h2>
<p class="description"><?php esc_html_e( 'A suggestion that matches what the plugin does. It is not legal advice; check it and adapt it to your privacy statement. WordPress also shows it under Settings → Privacy → Policy Guide.', 'csp-pilot' ); ?></p>
<textarea readonly rows="8" class="large-text"><?php echo esc_textarea( $data['privacy'] ); ?></textarea>

<h2><?php esc_html_e( 'Good to know', 'csp-pilot' ); ?></h2>
<ul class="cspp-checklist">
	<li><?php esc_html_e( 'A CSP is one layer of protection, not a guarantee. It reduces what a compromised third-party script can do, mainly by limiting where data can be sent (connect-src), and it makes violations visible.', 'csp-pilot' ); ?></li>
	<li><?php esc_html_e( 'With \'unsafe-inline\' (the compromise of the “Basis” template), injected inline code is not stopped. This plugin does not offer nonces or hashes (one-time tokens that mark single inline scripts as allowed), because they do not work with page caching.', 'csp-pilot' ); ?></li>
	<li><?php esc_html_e( 'After you change the policy, empty page caches so that visitors receive the new header.', 'csp-pilot' ); ?></li>
	<li><?php esc_html_e( 'If your site can be reached under more than one address (for example with and without www), reports from the other address may not arrive. Use one address and redirect the other.', 'csp-pilot' ); ?></li>
</ul>
