<?php
/**
 * Step 1 of the introduction: start the site scan, show its result and what it recommends.
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_intro().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_last = $data['scan'];
$cspp_rec  = $data['recommend'];
?>
<?php if ( $data['scan_ready'] ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-scan-start">
		<input type="hidden" name="action" value="cspp_run_scan" />
		<input type="hidden" name="cspp_back" value="intro" />
		<?php wp_nonce_field( 'cspp_run_scan' ); ?>
		<p class="cspp-actions">
			<button type="submit" name="scan_target" value="home" class="button button-primary button-hero"><?php echo esc_html( null === $cspp_last ? __( 'Scan my home page now', 'csp-pilot' ) : __( 'Scan the home page again', 'csp-pilot' ) ); ?></button>
			<button type="submit" name="scan_target" value="latest" class="button"><?php esc_html_e( 'Scan the 20 latest pages (takes a minute)', 'csp-pilot' ); ?></button>
		</p>
		<p class="description">
			<?php esc_html_e( 'The scan reads your own pages like a visitor who is not logged in. It contacts only your own site, stores no page content and changes nothing. You can choose single pages on the Site scan tab.', 'csp-pilot' ); ?>
			<a href="<?php echo esc_url( Admin_Page::url( 'scan' ) ); ?>"><?php esc_html_e( 'What the scan does and does not do', 'csp-pilot' ); ?></a>
		</p>
	</form>
<?php endif; ?>

<?php if ( null !== $cspp_last ) : ?>
	<?php
	$cspp_ok = 0;
	foreach ( $cspp_last['pages'] as $cspp_page ) {
		if ( isset( $cspp_page['status'] ) && 'ok' === $cspp_page['status'] ) {
			++$cspp_ok;
		}
	}
	?>
	<h3 class="cspp-result-title">
		<?php
		printf(
			/* translators: %s: date and time */
			esc_html__( 'Result of the scan from %s', 'csp-pilot' ),
			esc_html( Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $cspp_last['time'] ) ) )
		);
		?>
	</h3>

	<ul class="cspp-tiles">
		<li class="cspp-tile<?php echo count( $cspp_last['pages'] ) === $cspp_ok ? ' cspp-tile-ok' : ' cspp-tile-warn'; ?>">
			<span class="cspp-tile-number"><?php echo esc_html( $cspp_ok . ' / ' . count( $cspp_last['pages'] ) ); ?></span>
			<span class="cspp-tile-label"><?php esc_html_e( 'pages read', 'csp-pilot' ); ?></span>
		</li>
		<li class="cspp-tile cspp-tile-ok">
			<span class="cspp-tile-number"><?php echo esc_html( number_format_i18n( isset( $cspp_last['covered'] ) ? (int) $cspp_last['covered'] : 0 ) ); ?></span>
			<span class="cspp-tile-label"><?php esc_html_e( 'addresses already allowed', 'csp-pilot' ); ?></span>
		</li>
		<?php $cspp_missing = (int) Admin_Page::scan_state( $cspp_last )['last']['findings']; ?>
		<li class="cspp-tile<?php echo 0 === $cspp_missing ? ' cspp-tile-ok' : ' cspp-tile-open'; ?>">
			<span class="cspp-tile-number"><?php echo esc_html( number_format_i18n( $cspp_missing ) ); ?></span>
			<span class="cspp-tile-label"><?php esc_html_e( 'sources not allowed yet', 'csp-pilot' ); ?></span>
		</li>
	</ul>

	<?php if ( empty( $cspp_last['complete'] ) ) : ?>
		<p class="cspp-warning"><strong><?php esc_html_e( 'This result is incomplete.', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'At least one page could not be read completely, or a limit was reached. Missing findings do not mean that nothing is missing.', 'csp-pilot' ); ?> <a href="<?php echo esc_url( Admin_Page::url( 'scan' ) ); ?>"><?php esc_html_e( 'See the details', 'csp-pilot' ); ?></a></p>
	<?php endif; ?>

	<?php $this->view( 'partial-scan-advice', $data ); ?>

	<p><a href="<?php echo esc_url( Admin_Page::url( 'scan' ) ); ?>"><?php esc_html_e( 'Open the full result on the Site scan tab', 'csp-pilot' ); ?></a></p>
<?php endif; ?>

<?php
$cspp_manual_open = ! $data['scan_ready'] || ( null !== $cspp_rec && $cspp_rec['unreadable'] );
?>
<details class="cspp-explain"<?php echo $cspp_manual_open ? ' open' : ''; ?>>
	<summary><?php esc_html_e( 'What the scan cannot see: take stock by hand', 'csp-pilot' ); ?></summary>
	<ul class="cspp-checklist">
		<li><?php esc_html_e( 'Open your most important pages (home page, contact, shop, a blog post) in the browser and press F12 to open the developer tools. Select the “Network” tab and reload the page.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'Write down every domain that is not your own: fonts, analytics, maps, videos, chat, advertising.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'Remove what you no longer need. Every outside service you remove is one place less that can be attacked.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'For the rest, note whether it really has to run scripts or send data. You will need that when you evaluate the reports.', 'csp-pilot' ); ?></li>
	</ul>
</details>
