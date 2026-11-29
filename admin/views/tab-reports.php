<?php
/**
 * Tab "Reports".
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_reports().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_preview = $data['preview'];
?>
<?php if ( null !== $data['cap_hit'] ) : ?>
	<div class="notice notice-warning inline">
		<p>
			<?php
			printf(
				/* translators: 1: date and time, 2: number of deleted reports */
				esc_html__( 'The list was full at times: since the last time all reports were deleted, %2$s older reports were removed to make room (last time: %1$s). A list without a report therefore does not prove that nothing was blocked. Raise the limit on the Configuration tab, or switch on “Do not store reports that come from browser extensions”.', 'csp-pilot' ),
				esc_html( Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', $data['cap_hit']['time'] ) ) ),
				esc_html( number_format_i18n( $data['cap_hit']['deleted'] ) )
			);
			?>
		</p>
	</div>
<?php endif; ?>

<?php if ( $data['capture']['days'] > 0 ) : ?>
	<div class="notice notice-<?php echo $data['capture']['active'] ? 'info' : 'warning'; ?> inline">
		<p>
			<?php
			if ( $data['capture']['active'] ) {
				printf(
					/* translators: %s: date and time when the collection ends */
					esc_html__( 'Reports are collected until %s, then the collection stops by itself.', 'csp-pilot' ),
					esc_html( Admin_Page::format_date( gmdate( 'Y-m-d H:i:s', $data['capture']['ends'] ) ) )
				);
			} else {
				esc_html_e( 'The collection period is over: new reports are no longer stored. Restart the collection to look at the reports again.', 'csp-pilot' );
			}
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cspp_restart_capture" />
			<?php wp_nonce_field( 'cspp_restart_capture' ); ?>
			<?php submit_button( __( 'Restart the collection', 'csp-pilot' ), 'secondary small', 'submit', false ); ?>
		</form>
	</div>
<?php endif; ?>

<?php if ( null !== $cspp_preview ) : ?>
	<div class="cspp-preview" id="cspp-preview">
		<?php if ( ! empty( $cspp_preview['ok'] ) ) : ?>
			<h2>
				<?php
				printf(
					/* translators: 1: source, 2: directive field */
					esc_html__( 'Preview: add %1$s to %2$s', 'csp-pilot' ),
					'<code>' . esc_html( $cspp_preview['source'] ) . '</code>',
					'<code>' . esc_html( $cspp_preview['field'] ) . '</code>'
				);
				?>
			</h2>
			<table class="cspp-diff">
				<tr>
					<th scope="row"><?php esc_html_e( 'Before', 'csp-pilot' ); ?></th>
					<td>
						<?php if ( array() === $cspp_preview['before'] ) : ?>
							<em><?php esc_html_e( '(empty, the directive is not sent)', 'csp-pilot' ); ?></em>
						<?php else : ?>
							<code><?php echo esc_html( $cspp_preview['field'] . ' ' . implode( ' ', $cspp_preview['before'] ) ); ?></code>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'After', 'csp-pilot' ); ?></th>
					<td><code><?php echo esc_html( $cspp_preview['field'] . ' ' . implode( ' ', $cspp_preview['after'] ) ); ?></code></td>
				</tr>
			</table>
			<?php foreach ( $cspp_preview['notes'] as $cspp_note ) : ?>
				<p class="cspp-warning"><?php echo esc_html( Admin_Page::adopt_note( $cspp_note ) ); ?></p>
			<?php endforeach; ?>
			<?php if ( Settings::MODE_ENFORCE === $cspp_preview['mode'] ) : ?>
				<p class="cspp-warning"><strong><?php esc_html_e( 'Enforce mode is active: the change takes effect for all visitors immediately.', 'csp-pilot' ); ?></strong></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Only add a source you know and trust. Every allowed host can load content into your pages or receive data from them.', 'csp-pilot' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cspp_adopt_source" />
				<input type="hidden" name="directive" value="<?php echo esc_attr( $cspp_preview['directive'] ); ?>" />
				<input type="hidden" name="blocked" value="<?php echo esc_attr( $cspp_preview['blocked'] ); ?>" />
				<input type="hidden" name="disposition" value="<?php echo esc_attr( $cspp_preview['disposition'] ); ?>" />
				<input type="hidden" name="origin" value="<?php echo esc_attr( isset( $cspp_preview['origin'] ) ? $cspp_preview['origin'] : 'report' ); ?>" />
				<input type="hidden" name="file" value="<?php echo esc_attr( isset( $cspp_preview['file'] ) ? $cspp_preview['file'] : '' ); ?>" />
				<?php wp_nonce_field( 'cspp_adopt_source' ); ?>
				<p>
					<label>
						<input type="checkbox" name="confirm" value="1" required />
						<?php esc_html_e( 'Yes, add this source to the policy.', 'csp-pilot' ); ?>
					</label>
				</p>
				<?php submit_button( __( 'Add source to the policy', 'csp-pilot' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( Admin_Page::url( ( isset( $cspp_preview['origin'] ) && 'scan' === $cspp_preview['origin'] ) ? 'scan' : 'reports' ) ); ?>"><?php esc_html_e( 'Cancel', 'csp-pilot' ); ?></a>
			</form>
		<?php else : ?>
			<h2><?php esc_html_e( 'This source cannot be added', 'csp-pilot' ); ?></h2>
			<p><?php echo esc_html( Admin_Page::adopt_error_text( $cspp_preview ) ); ?></p>
			<p><a class="button" href="<?php echo esc_url( Admin_Page::url( ( isset( $cspp_preview['origin'] ) && 'scan' === $cspp_preview['origin'] ) ? 'scan' : 'reports' ) ); ?>"><?php esc_html_e( 'Back', 'csp-pilot' ); ?></a></p>
		<?php endif; ?>
	</div>
<?php endif; ?>

<details class="cspp-explain" <?php echo $data['any_rows'] ? '' : 'open'; ?>>
	<summary><?php esc_html_e( 'How to read these reports', 'csp-pilot' ); ?></summary>
	<p><?php esc_html_e( 'A report means: a visitor\'s browser found something on one of your pages that your policy would block (Report-Only) or has blocked (Enforce). The same report is counted, not listed again and again.', 'csp-pilot' ); ?></p>
	<ul>
		<li><strong><?php esc_html_e( 'Directive:', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'which rule was violated, for example script-src-elem (a script file) or connect-src (a connection).', 'csp-pilot' ); ?></li>
		<li><strong><?php esc_html_e( 'Blocked source:', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'the domain that was blocked, or a keyword: inline (code or style written into the page), eval (code made from text), data or blob.', 'csp-pilot' ); ?></li>
		<li><strong><?php esc_html_e( 'Noise:', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'reports with chrome-extension, moz-extension or similar come from browser extensions of single visitors. Ignore them and never allow them.', 'csp-pilot' ); ?></li>
		<li><strong><?php esc_html_e( 'How to decide:', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'Do you know the domain, do you use the service on purpose, and do you trust it? Then add it with “Adopt source”. If you do not know it, find out first. If you do not need it, remove the service from your site instead.', 'csp-pilot' ); ?></li>
	</ul>
</details>

<?php if ( ! $data['any_rows'] ) : ?>
	<div class="cspp-empty">
		<h2><?php esc_html_e( 'No reports yet', 'csp-pilot' ); ?></h2>
		<p><?php esc_html_e( 'Visit your pages in the browser (not logged in as administrator, or after switching off “Do not send the header to logged-in administrators”): home page, contact, shop, blog posts and pages with embedded content. Reports appear here within a few seconds.', 'csp-pilot' ); ?></p>
		<p><?php esc_html_e( 'If nothing appears at all, run the self-test: a cache or CDN may be removing the header.', 'csp-pilot' ); ?>
			<a href="<?php echo esc_url( Admin_Page::url( 'selftest' ) ); ?>"><?php esc_html_e( 'Open the self-test', 'csp-pilot' ); ?></a></p>
	</div>
	<?php return; ?>
<?php endif; ?>

<form method="get" class="cspp-filter">
	<input type="hidden" name="page" value="<?php echo esc_attr( Admin_Page::SLUG ); ?>" />
	<input type="hidden" name="tab" value="reports" />
	<label for="cspp-filter-directive"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></label>
	<select id="cspp-filter-directive" name="directive">
		<option value=""><?php esc_html_e( 'All', 'csp-pilot' ); ?></option>
		<?php foreach ( $data['directives'] as $cspp_option ) : ?>
			<option value="<?php echo esc_attr( $cspp_option ); ?>" <?php selected( $data['directive'], $cspp_option ); ?>><?php echo esc_html( $cspp_option ); ?></option>
		<?php endforeach; ?>
	</select>
	<label for="cspp-filter-mode"><?php esc_html_e( 'Mode', 'csp-pilot' ); ?></label>
	<select id="cspp-filter-mode" name="disposition">
		<option value=""><?php esc_html_e( 'All', 'csp-pilot' ); ?></option>
		<option value="report" <?php selected( $data['disposition'], 'report' ); ?>><?php esc_html_e( 'Report-Only (observed)', 'csp-pilot' ); ?></option>
		<option value="enforce" <?php selected( $data['disposition'], 'enforce' ); ?>><?php esc_html_e( 'Enforce (blocked)', 'csp-pilot' ); ?></option>
	</select>
	<label for="cspp-filter-source"><?php esc_html_e( 'Blocked source', 'csp-pilot' ); ?></label>
	<input type="search" id="cspp-filter-source" name="source" value="<?php echo esc_attr( $data['source'] ); ?>" class="regular-text" placeholder="example.net" />
	<button type="submit" class="button"><?php esc_html_e( 'Filter', 'csp-pilot' ); ?></button>
</form>

<p>
	<?php
	printf(
		/* translators: %d: number of different reports */
		esc_html( _n( '%d different report', '%d different reports', (int) $data['total'], 'csp-pilot' ) ),
		(int) $data['total']
	);
	?>
</p>

<?php if ( array() === $data['rows'] ) : ?>
	<p><em><?php esc_html_e( 'No reports match this filter.', 'csp-pilot' ); ?></em></p>
<?php else : ?>
	<div class="cspp-table-scroll">
	<table class="widefat striped cspp-reports">
		<thead>
			<tr>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Blocked source', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Mode', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Hits', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-date"><?php esc_html_e( 'First seen', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-date"><?php esc_html_e( 'Last seen', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-page"><?php esc_html_e( 'Example page', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-todo"><?php esc_html_e( 'What to do', 'csp-pilot' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $data['rows'] as $cspp_row ) : ?>
				<?php
				$cspp_kind  = Source_Adopter::classify_blocked( $cspp_row['blocked'] );
				$cspp_field = Source_Adopter::target_field( $cspp_row['directive'] );
				?>
				<tr>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_row['directive'] ); ?></code></td>
					<td>
						<span class="cspp-nowrap"><code><?php echo esc_html( $cspp_row['blocked'] ); ?></code></span>
						<?php if ( isset( $data['scan_keys'][ $cspp_field . '|' . $cspp_row['blocked'] ] ) ) : ?>
							<br /><span class="description"><?php esc_html_e( 'Also found by the site scan', 'csp-pilot' ); ?></span>
						<?php endif; ?>
					</td>
					<td class="cspp-nowrap"><?php echo esc_html( 'enforce' === $cspp_row['disposition'] ? __( 'Enforce', 'csp-pilot' ) : __( 'Report-Only', 'csp-pilot' ) ); ?></td>
					<td class="cspp-nowrap"><?php echo esc_html( number_format_i18n( (int) $cspp_row['hits'] ) ); ?></td>
					<td class="cspp-col-date"><?php echo wp_kses( Admin_Page::format_date_cell( $cspp_row['first_seen'] ), array( 'span' => array( 'class' => array() ) ) ); ?></td>
					<td class="cspp-col-date"><?php echo wp_kses( Admin_Page::format_date_cell( $cspp_row['last_seen'] ), array( 'span' => array( 'class' => array() ) ) ); ?></td>
					<td class="cspp-col-page">
						<code><?php echo esc_html( $cspp_row['sample_path'] ); ?></code>
						<?php if ( (int) $cspp_row['pages'] > 1 ) : ?>
							<br /><span class="description">
							<?php
							printf(
								/* translators: %d: number of pages */
								esc_html( _n( '+ %d more page', '+ %d more pages', (int) $cspp_row['pages'] - 1, 'csp-pilot' ) ),
								(int) $cspp_row['pages'] - 1
							);
							?>
							</span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( '' === $cspp_field ) : ?>
							<span class="description"><?php esc_html_e( 'This directive has no field in the editor.', 'csp-pilot' ); ?></span>
						<?php elseif ( Source_Adopter::is_adoptable( $cspp_row['directive'], $cspp_row['blocked'] ) ) : ?>
							<?php
							$cspp_link = add_query_arg(
								'_wpnonce',
								wp_create_nonce( 'cspp_adopt_preview' ),
								Admin_Page::url(
									'reports',
									array(
										'cspp_adopt'      => 1,
										'adopt_directive' => $cspp_row['directive'],
										'adopt_blocked'   => $cspp_row['blocked'],
										'adopt_disposition' => $cspp_row['disposition'],
									)
								)
							);
							?>
							<a class="button button-small" href="<?php echo esc_url( $cspp_link ); ?>"><?php esc_html_e( 'Adopt source', 'csp-pilot' ); ?></a>
						<?php else : ?>
							<span class="description"><?php echo esc_html( Admin_Page::not_adoptable_text( $cspp_kind ) ); ?></span>
							<?php if ( ! empty( $cspp_row['sample_source'] ) ) : ?>
								<br /><span class="description">
								<?php
								printf(
									/* translators: %s: address of the script file that caused the report (host and path), as sent by the browser */
									esc_html__( 'Caused by: %s', 'csp-pilot' ),
									'<code>' . esc_html( $cspp_row['sample_source'] ) . '</code>'
								);
								?>
								</span>
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<?php if ( $data['pages'] > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $data['paged'],
						'total'     => $data['pages'],
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			?>
		</div></div>
	<?php endif; ?>
<?php endif; ?>

<h2><?php esc_html_e( 'Delete all reports', 'csp-pilot' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-delete">
	<input type="hidden" name="action" value="cspp_delete_reports" />
	<?php wp_nonce_field( 'cspp_delete_reports' ); ?>
	<p>
		<label>
			<input type="checkbox" name="confirm" value="1" required />
			<?php esc_html_e( 'Yes, delete all reports. This cannot be undone.', 'csp-pilot' ); ?>
		</label>
	</p>
	<?php submit_button( __( 'Delete all reports', 'csp-pilot' ), 'delete', 'submit', false ); ?>
</form>
