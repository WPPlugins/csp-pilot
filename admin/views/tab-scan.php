<?php
/**
 * Tab "Site scan".
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_scan().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_last   = $data['last'];
$cspp_import = $data['import'];
$cspp_dirs   = Settings::get()['directives'];
?>
<h2><?php esc_html_e( 'Site scan', 'csp-pilot' ); ?></h2>
<p><?php esc_html_e( 'The scan reads pages of your own site, like a visitor who is not logged in, and shows which sources they use that your policy does not cover. For every source you can see what adopting it would change. It helps before you switch to Enforce, and it complements the reports: the reports come from real browsers, the scan comes from the page source.', 'csp-pilot' ); ?></p>

<details class="cspp-explain">
	<summary><?php esc_html_e( 'What the scan does and does not do', 'csp-pilot' ); ?></summary>
	<ul>
		<li><?php esc_html_e( 'It only requests pages of your own site. You choose them from your own content; there is no field for an address. A redirect to another site is not followed.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'The request carries no cookies and no login: it sees what a visitor sees. It runs only when you press the button, one scan at a time, with a time limit and a size limit.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'It reads scripts, style sheets, images, fonts, frames, media, forms and the base address from the page, and fonts and images inside the style sheets of your own site. Style sheets of other sites are never downloaded.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'It stores only the source (domain or keyword), the page path and a counter, no page content. The result is kept until you delete it.', 'csp-pilot' ); ?></li>
		<li><strong><?php esc_html_e( 'Limits:', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'It sees only what is in the delivered page and in your own style sheets. It does not see what scripts load later (tag managers, chat windows, consent banners), content only for logged-in users or only after consent, or every variant of a cached page. The reports of real browsers cover that. A scan without findings is not proof that nothing is missing.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'Many servers block requests to themselves. Then the scan says so; it never shows a clean result for a page it could not read.', 'csp-pilot' ); ?></li>
		<li><?php esc_html_e( 'To switch the scan off completely, add this line to wp-config.php:', 'csp-pilot' ); ?> <code>define( 'CSPP_NO_SCAN', true );</code></li>
	</ul>
</details>

<?php if ( $data['disabled'] ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'The scan is switched off with CSPP_NO_SCAN in wp-config.php.', 'csp-pilot' ); ?></p></div>
<?php elseif ( $data['no_dom'] ) : ?>
	<div class="notice notice-error inline"><p><?php esc_html_e( 'The scan needs the PHP extension “DOM”, which this server does not have.', 'csp-pilot' ); ?></p></div>
<?php else : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-scan-form">
		<input type="hidden" name="action" value="cspp_run_scan" />
		<?php wp_nonce_field( 'cspp_run_scan' ); ?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Pages to scan', 'csp-pilot' ); ?></legend>
			<p><label><input type="radio" name="scan_target" value="home" checked="checked" /> <?php esc_html_e( 'The home page', 'csp-pilot' ); ?></label></p>
			<p>
				<label><input type="radio" name="scan_target" value="post" /> <?php esc_html_e( 'One page or post:', 'csp-pilot' ); ?></label>
				<label for="cspp-scan-post" class="screen-reader-text"><?php esc_html_e( 'Page or post', 'csp-pilot' ); ?></label>
				<select id="cspp-scan-post" name="scan_post">
					<?php foreach ( $data['posts'] as $cspp_post ) : ?>
						<option value="<?php echo esc_attr( (string) $cspp_post->ID ); ?>"><?php echo esc_html( wp_trim_words( get_the_title( $cspp_post ), 10, '…' ) . ' (' . $cspp_post->post_type . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p><label><input type="radio" name="scan_target" value="login" /> <?php esc_html_e( 'The login page', 'csp-pilot' ); ?></label></p>
			<p><label><input type="radio" name="scan_target" value="latest" /> <?php esc_html_e( 'The 20 most recently changed pages (one after the other, this takes a while)', 'csp-pilot' ); ?></label></p>
		</fieldset>
		<?php if ( $data['draft'] ) : ?>
			<p class="description"><?php esc_html_e( 'A draft is open: the scan checks both the enforced policy and the draft.', 'csp-pilot' ); ?></p>
		<?php endif; ?>
		<?php submit_button( __( 'Scan now', 'csp-pilot' ), 'primary', 'submit', false ); ?>
	</form>
<?php endif; ?>

<?php if ( null !== $cspp_last ) : ?>
	<h3>
		<?php
		printf(
			/* translators: %s: date and time */
			esc_html__( 'Last scan: %s', 'csp-pilot' ),
			esc_html( Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', (int) $cspp_last['time'] ) ) )
		);
		?>
	</h3>

	<?php if ( empty( $cspp_last['complete'] ) ) : ?>
		<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'This result is incomplete.', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'At least one page could not be read completely (see below), or a limit was reached. Missing findings do not mean that nothing is missing.', 'csp-pilot' ); ?></p></div>
	<?php endif; ?>

	<table class="widefat striped cspp-scan-pages">
		<thead><tr>
			<th scope="col" class="cspp-col-fit"><?php esc_html_e( 'Page', 'csp-pilot' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Result', 'csp-pilot' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $cspp_last['pages'] as $cspp_page ) : ?>
			<tr>
				<td class="cspp-col-fit"><code><?php echo esc_html( $cspp_page['path'] ); ?></code></td>
				<td>
					<?php if ( 'ok' === $cspp_page['status'] ) : ?>
						<?php
						printf(
							/* translators: %d: number of addresses found on the page */
							esc_html( _n( 'Read, %d address found.', 'Read, %d addresses found.', (int) $cspp_page['resources'], 'csp-pilot' ) ),
							(int) $cspp_page['resources']
						);
						?>
						<?php if ( ! empty( $cspp_page['truncated'] ) ) : ?>
							<?php if ( empty( $cspp_page['limits'] ) ) : ?>
								<strong><?php esc_html_e( 'Not read completely (size or number limit).', 'csp-pilot' ); ?></strong>
							<?php else : ?>
								<strong><?php esc_html_e( 'Not read completely:', 'csp-pilot' ); ?></strong>
								<?php echo esc_html( implode( ' ', array_map( array( Admin_Page::class, 'scan_limit_text' ), $cspp_page['limits'] ) ) ); ?>
							<?php endif; ?>
						<?php endif; ?>
					<?php else : ?>
						<strong><?php esc_html_e( 'Could not be checked:', 'csp-pilot' ); ?></strong> <?php echo esc_html( Admin_Page::scan_error_text( $cspp_page['error'], isset( $cspp_page['http'] ) ? (int) $cspp_page['http'] : 0 ) ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( ! empty( $cspp_last['failed_stylesheets'] ) ) : ?>
		<div class="cspp-advice cspp-advice-warn">
			<h4><?php esc_html_e( 'Style sheets of your site that could not be read', 'csp-pilot' ); ?></h4>
			<p class="description"><?php esc_html_e( 'Fonts and images inside these files were not checked. Often the file itself is broken, which is worth fixing independently of the policy.', 'csp-pilot' ); ?></p>
			<ul>
				<?php foreach ( $cspp_last['failed_stylesheets'] as $cspp_failed ) : ?>
					<li><code><?php echo esc_html( $cspp_failed['path'] ); ?></code>: <?php echo esc_html( Admin_Page::failed_stylesheet_text( $cspp_failed ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<p>
		<?php
		printf(
			/* translators: 1: number of addresses covered by the policy, 2: number of different sources not covered */
			esc_html__( 'Covered by the policy: %1$s addresses. Not covered: %2$s different sources.', 'csp-pilot' ),
			esc_html( number_format_i18n( (int) $cspp_last['covered'] ) ),
			esc_html( number_format_i18n( count( $cspp_last['findings'] ) ) )
		);
		?>
		<?php
		printf(
			/* translators: 1: inline scripts, 2: inline style elements, 3: event handler attributes, 4: style attributes */
			esc_html__( 'Inline code on the scanned pages: %1$d scripts, %2$d style elements, %3$d event handler attributes, %4$d style attributes. All of it needs \'unsafe-inline\' in the policy.', 'csp-pilot' ),
			(int) $cspp_last['inline']['scripts'],
			(int) $cspp_last['inline']['styles'],
			(int) $cspp_last['inline']['handlers'],
			(int) $cspp_last['inline']['style_attrs']
		);
		?>
		<?php if ( (int) $cspp_last['foreign_stylesheets'] > 0 ) : ?>
			<?php
			printf(
				/* translators: %d: number of style sheets */
				esc_html( _n( '%d style sheet of another site was not read; fonts and images inside it will show up in the reports.', '%d style sheets of other sites were not read; fonts and images inside them will show up in the reports.', (int) $cspp_last['foreign_stylesheets'], 'csp-pilot' ) ),
				(int) $cspp_last['foreign_stylesheets']
			);
			?>
		<?php endif; ?>
	</p>
	<?php if ( ! empty( $cspp_last['cached'] ) ) : ?>
		<p class="description"><?php esc_html_e( 'The answer carries cache headers, so it may be a stored copy of the page. The scan shows what the visitors get, which is what matters; after changing the policy, empty the cache.', 'csp-pilot' ); ?></p>
	<?php endif; ?>

	<?php if ( array() !== $cspp_last['checks'] ) : ?>
		<h4><?php esc_html_e( 'Headers of the first page', 'csp-pilot' ); ?></h4>
		<ul class="cspp-checks">
			<?php foreach ( $cspp_last['checks'] as $cspp_check ) : ?>
				<li class="cspp-check cspp-check-<?php echo esc_attr( $cspp_check['status'] ); ?>"><?php echo esc_html( $cspp_check['message'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( array() === $cspp_last['findings'] ) : ?>
		<p><em><?php esc_html_e( 'Every address found on the scanned pages is covered by your policy. See the limits above: that does not cover what scripts load later.', 'csp-pilot' ); ?></em></p>
	<?php else : ?>
		<div class="cspp-table-scroll">
		<table class="widefat striped cspp-scan-findings">
			<thead><tr>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Source not covered', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Not covered by', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Found', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-page"><?php esc_html_e( 'Pages', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-todo"><?php esc_html_e( 'What to do', 'csp-pilot' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $cspp_last['findings'] as $cspp_finding ) : ?>
				<tr>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_finding['directive'] ); ?></code></td>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_finding['blocked'] ); ?></code></td>
					<td class="cspp-nowrap"><?php echo esc_html( 'draft' === $cspp_finding['scope'] ? __( 'the draft only', 'csp-pilot' ) : __( 'the policy', 'csp-pilot' ) ); ?></td>
					<td class="cspp-nowrap"><?php echo esc_html( number_format_i18n( (int) $cspp_finding['hits'] ) ); ?></td>
					<td class="cspp-col-page"><code><?php echo esc_html( implode( ' ', $cspp_finding['pages'] ) ); ?></code></td>
					<td>
						<?php
						$this->view(
							'partial-adopt-action',
							array(
								'finding' => $cspp_finding,
								'dirs'    => $cspp_dirs,
							)
						);
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php if ( ! empty( $cspp_last['truncated_findings'] ) ) : ?>
			<p class="description"><?php esc_html_e( 'Only the most frequent findings are listed.', 'csp-pilot' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-delete">
		<input type="hidden" name="action" value="cspp_delete_scan" />
		<?php wp_nonce_field( 'cspp_delete_scan' ); ?>
		<?php submit_button( __( 'Delete the scan result', 'csp-pilot' ), 'delete', 'submit', false ); ?>
	</form>
<?php endif; ?>

<h2 id="cspp-import"><?php esc_html_e( 'Take over rules of another policy', 'csp-pilot' ); ?></h2>
<p><?php esc_html_e( 'If your server, a CDN or another plugin already sends a policy, you can take its rules over. Every rule is checked first. Safe rules are ticked, risky ones need your decision, unsafe ones (nonces, hashes, rules that allow every host) are refused. Nothing is removed from your policy and nothing is added twice. Afterwards remove the other policy, because browsers apply all policies at once.', 'csp-pilot' ); ?></p>

<?php if ( null !== $cspp_import && ! empty( $cspp_import['ok'] ) ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-import-review">
		<input type="hidden" name="action" value="cspp_import_apply" />
		<?php wp_nonce_field( 'cspp_import_apply' ); ?>
		<div class="cspp-table-scroll">
		<table class="widefat striped cspp-import-rules">
			<thead><tr>
				<th scope="col"></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Rule', 'csp-pilot' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Assessment', 'csp-pilot' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $cspp_import['rules'] as $cspp_rule ) : ?>
				<?php
				$cspp_choosable = in_array( $cspp_rule['class'], array( 'safe', 'risky' ), true );
				$cspp_labels    = array(
					'safe'    => __( 'Safe', 'csp-pilot' ),
					'risky'   => __( 'Risky', 'csp-pilot' ),
					'unsafe'  => __( 'Refused', 'csp-pilot' ),
					'present' => __( 'Already there', 'csp-pilot' ),
					'skipped' => __( 'Not imported', 'csp-pilot' ),
				);
				?>
				<tr>
					<td>
						<?php if ( $cspp_choosable ) : ?>
							<input type="checkbox" name="chosen[]" value="<?php echo esc_attr( $cspp_rule['directive'] . '|' . $cspp_rule['source'] ); ?>" <?php checked( 'safe', $cspp_rule['class'] ); ?> aria-label="<?php esc_attr_e( 'Import this rule', 'csp-pilot' ); ?>" />
						<?php endif; ?>
					</td>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_rule['directive'] ); ?></code></td>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_rule['source'] ); ?></code></td>
					<td><strong><?php echo esc_html( $cspp_labels[ $cspp_rule['class'] ] ); ?></strong> <?php echo esc_html( Admin_Page::import_reason_text( $cspp_rule['class'], $cspp_rule['reason'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php if ( array() !== $cspp_import['ignored'] ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %s: list of directive names */
					esc_html__( 'Ignored (no field in CSP Pilot, or handled by the plugin itself): %s', 'csp-pilot' ),
					'<code>' . esc_html( implode( ', ', $cspp_import['ignored'] ) ) . '</code>'
				);
				?>
			</p>
		<?php endif; ?>
		<?php if ( Settings::MODE_ENFORCE === $data['mode'] ) : ?>
			<p class="cspp-warning"><strong><?php esc_html_e( 'Enforce mode is active: adding rules takes effect at once. Adding can only allow more.', 'csp-pilot' ); ?></strong></p>
		<?php endif; ?>
		<p><label><input type="checkbox" name="confirm_risky" value="1" /> <?php esc_html_e( 'I also want to import the risky rules I ticked, and I understand what they allow.', 'csp-pilot' ); ?></label></p>
		<p><label><input type="checkbox" name="confirm" value="1" required /> <?php esc_html_e( 'Yes, add the ticked rules to the policy.', 'csp-pilot' ); ?></label></p>
		<?php submit_button( __( 'Add the ticked rules', 'csp-pilot' ), 'primary', 'submit', false ); ?>
		<a class="button" href="<?php echo esc_url( Admin_Page::url( 'scan' ) ); ?>"><?php esc_html_e( 'Cancel', 'csp-pilot' ); ?></a>
	</form>
<?php elseif ( null !== $cspp_import ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'The review has expired or the link is invalid. Please paste the policy again.', 'csp-pilot' ); ?></p></div>
<?php endif; ?>

<?php
$cspp_found_policies = array();
if ( null !== $cspp_last ) {
	$cspp_found_policies = array_merge( (array) $cspp_last['policies'], (array) $cspp_last['meta_policies'] );
}
?>
<?php if ( array() !== $cspp_found_policies ) : ?>
	<h3><?php esc_html_e( 'Policies found by the scan that do not come from CSP Pilot', 'csp-pilot' ); ?></h3>
	<?php foreach ( $cspp_found_policies as $cspp_found ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cspp_import_review" />
			<input type="hidden" name="policy_text" value="<?php echo esc_attr( $cspp_found ); ?>" />
			<?php wp_nonce_field( 'cspp_import_review' ); ?>
			<pre class="cspp-header"><?php echo esc_html( $cspp_found ); ?></pre>
			<?php submit_button( __( 'Review these rules', 'csp-pilot' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endforeach; ?>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-import-form">
	<input type="hidden" name="action" value="cspp_import_review" />
	<?php wp_nonce_field( 'cspp_import_review' ); ?>
	<p>
		<label for="cspp-policy-text"><?php esc_html_e( 'Or paste a policy (the value of a Content-Security-Policy header):', 'csp-pilot' ); ?></label><br />
		<textarea id="cspp-policy-text" name="policy_text" rows="4" class="large-text code" spellcheck="false" autocomplete="off" maxlength="<?php echo esc_attr( (string) Policy_Importer::MAX_LENGTH ); ?>"></textarea>
	</p>
	<?php submit_button( __( 'Review the rules', 'csp-pilot' ), 'secondary', 'submit', false ); ?>
</form>
