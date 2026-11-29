<?php
/**
 * Tab "Configuration".
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_config().
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_settings = $data['settings'];
$cspp_name     = Settings::OPTION;
?>
<p class="cspp-jump" aria-label="<?php esc_attr_e( 'Jump to', 'csp-pilot' ); ?>">
	<?php esc_html_e( 'Jump to:', 'csp-pilot' ); ?>
	<a href="#cspp-services"><?php esc_html_e( 'Services', 'csp-pilot' ); ?></a> ·
	<a href="#cspp-mode"><?php esc_html_e( 'Mode', 'csp-pilot' ); ?></a> ·
	<a href="#cspp-who"><?php esc_html_e( 'Who gets the header', 'csp-pilot' ); ?></a> ·
	<a href="#cspp-directives"><?php esc_html_e( 'Directives', 'csp-pilot' ); ?></a> ·
	<a href="#cspp-reports-settings"><?php esc_html_e( 'Reports', 'csp-pilot' ); ?></a> ·
	<a href="#cspp-header-now"><?php esc_html_e( 'The header', 'csp-pilot' ); ?></a>
</p>

<?php if ( $data['scan_missing'] > 0 ) : ?>
	<div class="notice notice-info inline">
		<p>
			<?php
			printf(
				/* translators: %d: number of sources the last scan found that are not allowed yet */
				esc_html( _n( 'The last site scan found %d source that your policy does not allow yet.', 'The last site scan found %d sources that your policy does not allow yet.', (int) $data['scan_missing'], 'csp-pilot' ) ),
				(int) $data['scan_missing']
			);
			?>
			<a href="<?php echo esc_url( Admin_Page::url( 'intro' ) . '#cspp-step-1' ); ?>"><?php esc_html_e( 'See the recommendations', 'csp-pilot' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<?php if ( null !== $data['preset_preview'] ) : ?>
	<?php $cspp_pp = $data['preset_preview']; ?>
	<div class="cspp-preview" id="cspp-preset-preview">
		<?php if ( ! empty( $cspp_pp['ok'] ) ) : ?>
			<h2>
				<?php
				printf(
					/* translators: %s: name of the service */
					esc_html__( 'Preview: add %s', 'csp-pilot' ),
					esc_html( $cspp_pp['preset']['name'] )
				);
				?>
			</h2>
			<table class="widefat striped cspp-diff-table">
				<thead><tr>
					<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Will be added', 'csp-pilot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Already allowed', 'csp-pilot' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $cspp_pp['preset']['directives'] as $cspp_pd => $cspp_unused ) : ?>
					<tr>
						<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_pd ); ?></code></td>
						<td><?php echo isset( $cspp_pp['added'][ $cspp_pd ] ) ? '<code>' . esc_html( implode( ' ', $cspp_pp['added'][ $cspp_pd ] ) ) . '</code>' : '–'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></td>
						<td><?php echo isset( $cspp_pp['present'][ $cspp_pd ] ) ? '<code>' . esc_html( implode( ' ', $cspp_pp['present'][ $cspp_pd ] ) ) . '</code>' : '–'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php foreach ( $cspp_pp['notes'] as $cspp_pd => $cspp_codes ) : ?>
				<?php foreach ( $cspp_codes as $cspp_code ) : ?>
					<p class="cspp-warning"><code><?php echo esc_html( $cspp_pd ); ?></code>: <?php echo esc_html( Admin_Page::preset_note( $cspp_code ) ); ?></p>
				<?php endforeach; ?>
			<?php endforeach; ?>
			<?php if ( Settings::MODE_ENFORCE === $cspp_pp['mode'] ) : ?>
				<p class="cspp-warning"><strong><?php esc_html_e( 'Enforce mode is active: the change takes effect for all visitors immediately. Adding sources can only allow more.', 'csp-pilot' ); ?></strong></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Only entries are added; nothing is removed. Every allowed host can load content into your pages or receive data from them.', 'csp-pilot' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cspp_apply_preset" />
				<input type="hidden" name="preset" value="<?php echo esc_attr( $cspp_pp['id'] ); ?>" />
				<?php wp_nonce_field( 'cspp_apply_preset' ); ?>
				<p>
					<label>
						<input type="checkbox" name="confirm" value="1" required />
						<?php esc_html_e( 'Yes, add these sources to the policy.', 'csp-pilot' ); ?>
					</label>
				</p>
				<?php submit_button( __( 'Add to the policy', 'csp-pilot' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( Admin_Page::url( 'config' ) ); ?>"><?php esc_html_e( 'Cancel', 'csp-pilot' ); ?></a>
			</form>
		<?php elseif ( isset( $cspp_pp['error'] ) && 'nothing_to_add' === $cspp_pp['error'] ) : ?>
			<h2><?php esc_html_e( 'Nothing to add', 'csp-pilot' ); ?></h2>
			<p><?php esc_html_e( 'All sources of this service are already allowed by your policy.', 'csp-pilot' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( Admin_Page::url( 'config' ) ); ?>"><?php esc_html_e( 'Back', 'csp-pilot' ); ?></a></p>
		<?php else : ?>
			<h2><?php esc_html_e( 'This service cannot be added', 'csp-pilot' ); ?></h2>
			<p><?php esc_html_e( 'The link has expired or the service is unknown. Please open the preview again from the list.', 'csp-pilot' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( Admin_Page::url( 'config' ) ); ?>"><?php esc_html_e( 'Back', 'csp-pilot' ); ?></a></p>
		<?php endif; ?>
	</div>
<?php endif; ?>

<details class="cspp-explain" id="cspp-services" <?php echo ( null !== $data['preset_preview'] ) ? 'open' : ''; ?>>
	<summary><?php esc_html_e( 'Add a service (presets)', 'csp-pilot' ); ?></summary>
	<p><?php esc_html_e( 'A service usually needs several rules at once. Choose one to see exactly what would be added, then confirm. Only entries are added, nothing is removed. Every entry comes from the official documentation of the service and was checked on the date shown; hosts can change, so keep an eye on the reports afterwards.', 'csp-pilot' ); ?></p>
	<table class="widefat striped cspp-services">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Service', 'csp-pilot' ); ?></th>
			<th scope="col"><?php esc_html_e( 'What it is for', 'csp-pilot' ); ?></th>
			<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Checked', 'csp-pilot' ); ?></th>
			<th scope="col"></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $data['presets'] as $cspp_id => $cspp_preset ) : ?>
			<tr>
				<td><strong><?php echo esc_html( $cspp_preset['name'] ); ?></strong></td>
				<td>
					<?php echo esc_html( Admin_Page::preset_description( $cspp_id ) ); ?>
					<br /><span class="description"><?php esc_html_e( 'Source:', 'csp-pilot' ); ?> <?php echo esc_html( $cspp_preset['source'] ); ?></span>
				</td>
				<td class="cspp-nowrap"><?php echo esc_html( $cspp_preset['checked'] ); ?></td>
				<td>
					<?php
					$cspp_link = add_query_arg(
						'_wpnonce',
						wp_create_nonce( 'cspp_preset_preview' ),
						Admin_Page::url( 'config', array( 'cspp_preset' => $cspp_id ) )
					);
					?>
					<a class="button button-small" href="<?php echo esc_url( $cspp_link ); ?>"><?php esc_html_e( 'Preview', 'csp-pilot' ); ?></a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</details>

<form method="post" action="options.php" class="cspp-form">
	<?php settings_fields( Settings::GROUP ); ?>

	<h2 id="cspp-mode"><?php esc_html_e( 'Mode', 'csp-pilot' ); ?></h2>
	<?php if ( '' !== $data['mode_set'] ) : ?>
		<p class="cspp-warning">
			<?php
			printf(
				/* translators: %s: mode set in wp-config.php, for example enforce */
				esc_html__( 'The mode is set in wp-config.php with the constant CSPP_MODE (%s) and cannot be changed here. Remove the line to change it in this form.', 'csp-pilot' ),
				'<code>' . esc_html( $data['mode_set'] ) . '</code>'
			);
			?>
		</p>
	<?php endif; ?>
	<p><?php esc_html_e( 'The mode decides what the browser does with the policy. Report-Only is the safe way to start: nothing is blocked, violations are only reported.', 'csp-pilot' ); ?></p>
	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Mode', 'csp-pilot' ); ?></legend>
		<?php
		$cspp_modes = array(
			Settings::MODE_OFF         => array(
				__( 'Off', 'csp-pilot' ),
				__( 'No header is sent. The site behaves as if the plugin were not there.', 'csp-pilot' ),
			),
			Settings::MODE_REPORT_ONLY => array(
				__( 'Report-Only', 'csp-pilot' ),
				__( 'Nothing is blocked. The browser reports what the policy would block. Recommended while you are testing.', 'csp-pilot' ),
			),
			Settings::MODE_ENFORCE     => array(
				__( 'Enforce', 'csp-pilot' ),
				__( 'The browser blocks everything the policy does not allow. A forgotten source stops working.', 'csp-pilot' ),
			),
		);
		foreach ( $cspp_modes as $cspp_value => $cspp_texts ) :
			?>
			<p>
				<label>
					<input type="radio" name="<?php echo esc_attr( $cspp_name ); ?>[mode]" value="<?php echo esc_attr( $cspp_value ); ?>" <?php checked( $cspp_settings['mode'], $cspp_value ); ?> <?php disabled( '' !== $data['mode_set'] ); ?> />
					<strong><?php echo esc_html( $cspp_texts[0] ); ?></strong>
					<span class="description"> – <?php echo esc_html( $cspp_texts[1] ); ?></span>
				</label>
			</p>
		<?php endforeach; ?>
	</fieldset>

	<div class="cspp-confirm" id="cspp-confirm-enforce">
		<p>
			<?php
			printf(
				/* translators: 1: number of different reports, 2: number of hits */
				esc_html__( 'Reports of the last 7 days: %1$d different (%2$d hits in total).', 'csp-pilot' ),
				(int) $data['stats']['groups'],
				(int) $data['stats']['hits']
			);
			?>
			<?php if ( $data['stats']['groups'] > 0 ) : ?>
				<a href="<?php echo esc_url( Admin_Page::url( 'reports' ) ); ?>"><?php esc_html_e( 'Look at them first', 'csp-pilot' ); ?></a>
			<?php endif; ?>
		</p>
		<p>
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $cspp_name ); ?>[confirm_enforce]" value="1" />
				<?php esc_html_e( 'I understand that Enforce mode blocks everything the policy does not allow, and I have looked at the reports and run the self-test.', 'csp-pilot' ); ?>
			</label>
		</p>
		<p class="description">
			<?php esc_html_e( 'This box is only needed when you switch to Enforce.', 'csp-pilot' ); ?>
			<?php esc_html_e( 'If something breaks, switch back in this form, or add this line to wp-config.php to stop the header at once, even if you cannot log in:', 'csp-pilot' ); ?>
			<code>define( 'CSPP_DISABLE', true );</code>
		</p>
	</div>

	<h2 id="cspp-who"><?php esc_html_e( 'Who gets the header', 'csp-pilot' ); ?></h2>
	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $cspp_name ); ?>[skip_admins]" value="1" <?php checked( 1, $cspp_settings['skip_admins'] ); ?> />
			<?php esc_html_e( 'Do not send the header to logged-in administrators', 'csp-pilot' ); ?>
		</label>
	</p>
	<p class="description"><?php esc_html_e( 'Recommended at the start. Front-end editors load many scripts that a policy would block, so the editor would break. Other visitors still get the header, and reports from other visitors keep arriving. The admin area and the login page never get the header. Consider switching this off once the policy is enforced: logged-in users are the ones an attack on the front end usually targets, because their browser holds an administrator session. Expect a few extra reports from the admin bar then.', 'csp-pilot' ); ?></p>
	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $cspp_name ); ?>[skip_builders]" value="1" <?php checked( 1, $cspp_settings['skip_builders'] ); ?> />
			<?php esc_html_e( 'Do not send the header inside page builders and the Customizer preview (for users who can edit)', 'csp-pilot' ); ?>
		</label>
	</p>
	<p class="description"><?php esc_html_e( 'Recognised: the Customizer preview, Elementor, Divi, Beaver Builder, Bricks, Oxygen, WPBakery, Thrive, Brizy and Avada. The detection uses the parameters these builders use in their editor view. For a builder that is not recognised, return true from the filter cspp_skip_request.', 'csp-pilot' ); ?></p>

	<h2><?php esc_html_e( 'Template', 'csp-pilot' ); ?></h2>
	<p class="description"><?php esc_html_e( 'A template fills all fields below at once. It replaces what is there now, so use it at the start or when you want to start over.', 'csp-pilot' ); ?></p>
	<p>
		<label for="cspp-template"><?php esc_html_e( 'Apply template when saving:', 'csp-pilot' ); ?></label>
		<select id="cspp-template" name="<?php echo esc_attr( $cspp_name ); ?>[template]">
			<option value="keep"><?php esc_html_e( 'Keep my current fields', 'csp-pilot' ); ?></option>
			<option value="basis"><?php esc_html_e( 'Basis (restrictive, with \'unsafe-inline\' for scripts and styles)', 'csp-pilot' ); ?></option>
			<option value="basis_analytics"><?php esc_html_e( 'Basis + web analytics', 'csp-pilot' ); ?></option>
		</select>
	</p>
	<p id="cspp-analytics-row">
		<label for="cspp-analytics-host"><?php esc_html_e( 'Analytics host:', 'csp-pilot' ); ?></label>
		<input type="text" id="cspp-analytics-host" class="regular-text" name="<?php echo esc_attr( $cspp_name ); ?>[analytics_host]" value="<?php echo esc_attr( $cspp_settings['analytics_host'] ); ?>" placeholder="https://stats.example.de" />
		<span class="description"><?php esc_html_e( 'Only for the template “Basis + web analytics”. The host is allowed in script-src and connect-src.', 'csp-pilot' ); ?></span>
	</p>
	<p class="description"><?php esc_html_e( 'Basis: everything only from your own site; images from your own site, as data: and from any https address; fonts also as data:; no plugins (object-src \'none\'); forms only to your own site; framing only by your own site; connections (connect-src) only to your own site. Scripts and styles may also be inline, which is the usual WordPress compromise.', 'csp-pilot' ); ?></p>

	<h2 id="cspp-directives"><?php esc_html_e( 'Directives', 'csp-pilot' ); ?></h2>
	<p><?php esc_html_e( 'A directive is one rule of the policy, for one kind of content. One source per line. Allowed are the keywords \'self\', \'none\', \'unsafe-inline\', \'unsafe-eval\', \'strict-dynamic\', the schemes data:, blob: and https:, and host names such as https://example.de or *.example.de, optionally with the path of one file (https://example.de/lib/app.js). In script-src, default-src, object-src, base-uri and worker-src, values that practically switch the policy off (https:, data:, blob:, a whole top-level domain, a public CDN) are refused unless you confirm below. An empty field means: the directive is not sent (the browser then uses default-src, or allows everything if that is empty too).', 'csp-pilot' ); ?></p>

	<?php
	$cspp_network = is_multisite() ? array_filter( Network_Defaults::get() ) : array();
	?>
	<?php if ( array() !== $cspp_network ) : ?>
		<div class="notice notice-info inline">
			<p><strong><?php esc_html_e( 'Network defaults', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'The network administrator adds these sources to the policy of every site. They are part of the header below, you cannot remove them here.', 'csp-pilot' ); ?></p>
			<ul>
				<?php foreach ( $cspp_network as $cspp_net_directive => $cspp_net_sources ) : ?>
					<li><code><?php echo esc_html( $cspp_net_directive . ' ' . implode( ' ', $cspp_net_sources ) ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
	<?php
	// While a draft is open, the fields show the draft: all changes go there.
	$cspp_shown = ( null !== $data['draft'] ) ? $cspp_settings['draft'] : $cspp_settings['directives'];
	?>
	<?php if ( null !== $data['draft'] ) : ?>
		<p class="cspp-warning"><strong><?php esc_html_e( 'A draft is open.', 'csp-pilot' ); ?></strong> <?php esc_html_e( 'The fields below show the draft. All changes you save now go into the draft, the enforced policy stays as it is until you adopt the draft (see “Draft” further down).', 'csp-pilot' ); ?></p>
	<?php elseif ( Settings::MODE_ENFORCE === $cspp_settings['mode'] ) : ?>
		<p class="description"><?php esc_html_e( 'Enforce mode: adding a source applies at once, because it can only allow more. A change that could block something (removing a source, filling an empty directive) is saved as a draft instead and runs as Report-Only next to the enforced policy.', 'csp-pilot' ); ?></p>
	<?php endif; ?>

	<?php
	// The usual ones first; the rest stays one click away. A group opens by itself when one of its
	// fields has a problem, so nothing that needs attention is hidden.
	$cspp_common         = array( 'script-src', 'style-src', 'img-src', 'font-src', 'connect-src' );
	$cspp_groups         = array(
		'common' => array_values( array_intersect( Policy_Builder::DIRECTIVES, $cspp_common ) ),
		'more'   => array_values( array_diff( Policy_Builder::DIRECTIVES, $cspp_common ) ),
	);
	$cspp_more_attention = false;
	foreach ( $cspp_groups['more'] as $cspp_check_directive ) {
		if ( isset( $data['rejected'][ $cspp_check_directive ] ) || array() !== Directive_Help::warnings( $cspp_shown[ $cspp_check_directive ], $cspp_check_directive ) ) {
			$cspp_more_attention = true;
		}
	}
	?>
	<p class="description"><?php esc_html_e( 'The five rules on top cover what most sites change. The other eight protect against other things and usually stay as they are.', 'csp-pilot' ); ?></p>
	<?php foreach ( $cspp_groups as $cspp_group => $cspp_group_directives ) : ?>
		<?php if ( 'more' === $cspp_group ) : ?>
			<details class="cspp-explain cspp-more-directives"<?php echo ( $cspp_more_attention || null !== $data['draft'] ) ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'More rules (usually left as they are)', 'csp-pilot' ); ?></summary>
		<?php endif; ?>
		<?php foreach ( $cspp_group_directives as $cspp_directive ) : ?>
			<?php
			$cspp_help    = Directive_Help::get( $cspp_directive );
			$cspp_field   = 'cspp-dir-' . $cspp_directive;
			$cspp_invalid = isset( $data['rejected'][ $cspp_directive ] );
			$cspp_value   = $cspp_invalid ? $data['rejected'][ $cspp_directive ] : implode( "\n", $cspp_shown[ $cspp_directive ] );
			$cspp_warn    = Directive_Help::warnings( $cspp_shown[ $cspp_directive ], $cspp_directive );
			?>
		<div class="cspp-directive<?php echo $cspp_invalid ? ' cspp-invalid' : ''; ?>">
			<label for="<?php echo esc_attr( $cspp_field ); ?>"><code><?php echo esc_html( $cspp_directive ); ?></code></label>
			<textarea id="<?php echo esc_attr( $cspp_field ); ?>" name="<?php echo esc_attr( $cspp_name ); ?>[directives][<?php echo esc_attr( $cspp_directive ); ?>]" rows="3" class="large-text code" spellcheck="false" autocomplete="off"><?php echo esc_textarea( $cspp_value ); ?></textarea>
			<?php if ( $cspp_invalid ) : ?>
				<p class="cspp-error"><?php esc_html_e( 'This text was not saved because it contains invalid sources. The stored value is unchanged.', 'csp-pilot' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $cspp_warn as $cspp_warning ) : ?>
				<p class="cspp-warning"><strong><?php esc_html_e( 'Warning:', 'csp-pilot' ); ?></strong> <?php echo esc_html( $cspp_warning ); ?></p>
			<?php endforeach; ?>
			<details>
				<summary><?php esc_html_e( 'What does this do?', 'csp-pilot' ); ?></summary>
				<p><strong><?php esc_html_e( 'What it controls:', 'csp-pilot' ); ?></strong> <?php echo esc_html( $cspp_help['what'] ); ?></p>
				<p><strong><?php esc_html_e( 'When to change it:', 'csp-pilot' ); ?></strong> <?php echo esc_html( $cspp_help['when'] ); ?></p>
				<p><strong><?php esc_html_e( 'Risk:', 'csp-pilot' ); ?></strong> <?php echo esc_html( $cspp_help['risk'] ); ?></p>
			</details>
		</div>
	<?php endforeach; ?>
		<?php if ( 'more' === $cspp_group ) : ?>
			</details>
		<?php endif; ?>
	<?php endforeach; ?>

	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $cspp_name ); ?>[confirm_risky]" value="1" />
			<?php esc_html_e( 'I know that this practically switches the policy off (only needed to save a value that was refused above).', 'csp-pilot' ); ?>
		</label>
	</p>

	<h2 id="cspp-reports-settings"><?php esc_html_e( 'Reports', 'csp-pilot' ); ?></h2>
	<p>
		<label for="cspp-retention"><?php esc_html_e( 'Keep reports for (days):', 'csp-pilot' ); ?></label>
		<input type="number" id="cspp-retention" name="<?php echo esc_attr( $cspp_name ); ?>[retention_days]" min="<?php echo esc_attr( (string) Settings::RETENTION_MIN ); ?>" max="<?php echo esc_attr( (string) Settings::RETENTION_MAX ); ?>" value="<?php echo esc_attr( (string) $cspp_settings['retention_days'] ); ?>" class="small-text" />
	</p>
	<p class="description">
		<?php
		printf(
			/* translators: 1: minimum days, 2: maximum days */
			esc_html__( 'Between %1$d and %2$d days. Older reports are deleted once a day.', 'csp-pilot' ),
			(int) Settings::RETENTION_MIN,
			(int) Settings::RETENTION_MAX
		);
		?>
	</p>
	<p>
		<label for="cspp-max-rows"><?php esc_html_e( 'Keep at most this many different reports:', 'csp-pilot' ); ?></label>
		<input type="number" id="cspp-max-rows" name="<?php echo esc_attr( $cspp_name ); ?>[max_rows]" min="<?php echo esc_attr( (string) Settings::MAX_ROWS_MIN ); ?>" max="<?php echo esc_attr( (string) Settings::MAX_ROWS_MAX ); ?>" step="500" value="<?php echo esc_attr( (string) $cspp_settings['max_rows'] ); ?>" class="small-text" />
	</p>
	<p class="description">
		<?php
		printf(
			/* translators: 1: minimum, 2: maximum */
			esc_html__( 'Between %1$s and %2$s. When the list is full, the oldest reports are deleted first, and the Reports tab tells you that the list may be incomplete.', 'csp-pilot' ),
			esc_html( number_format_i18n( Settings::MAX_ROWS_MIN ) ),
			esc_html( number_format_i18n( Settings::MAX_ROWS_MAX ) )
		);
		?>
	</p>
	<p>
		<label for="cspp-capture-days"><?php esc_html_e( 'Collect reports for:', 'csp-pilot' ); ?></label>
		<select id="cspp-capture-days" name="<?php echo esc_attr( $cspp_name ); ?>[capture_days]">
			<?php
			$cspp_capture_labels = array(
				0  => __( 'without limit', 'csp-pilot' ),
				1  => __( '1 day', 'csp-pilot' ),
				7  => __( '7 days', 'csp-pilot' ),
				30 => __( '30 days', 'csp-pilot' ),
			);
			foreach ( Settings::CAPTURE_CHOICES as $cspp_days ) :
				?>
				<option value="<?php echo esc_attr( (string) $cspp_days ); ?>" <?php selected( $cspp_settings['capture_days'], $cspp_days ); ?>><?php echo esc_html( $cspp_capture_labels[ $cspp_days ] ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p class="description"><?php esc_html_e( 'After this period the report address still answers, but stores nothing, which saves load and data once the policy is settled. You can restart the collection on the Reports tab. Changing this value starts a new period.', 'csp-pilot' ); ?></p>
	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $cspp_name ); ?>[drop_extensions]" value="1" <?php checked( 1, $cspp_settings['drop_extensions'] ); ?> />
			<?php esc_html_e( 'Do not store reports that come from browser extensions', 'csp-pilot' ); ?>
		</label>
	</p>
	<p class="description"><?php esc_html_e( 'Recommended. Extensions of single visitors inject content that violates every policy. These reports say nothing about your site and fill the list.', 'csp-pilot' ); ?></p>

	<?php submit_button(); ?>
</form>

<?php if ( null !== $data['draft'] ) : ?>
	<h2 id="cspp-draft"><?php esc_html_e( 'Draft', 'csp-pilot' ); ?></h2>
	<p><?php esc_html_e( 'The draft is the next, stricter version of the policy. Browsers get it as a Report-Only policy next to the enforced one: it blocks nothing, but reports what it would block. When the reports are clean, adopt the draft.', 'csp-pilot' ); ?></p>
	<?php if ( array() === $data['draft']['changes'] ) : ?>
		<p><em><?php esc_html_e( 'The draft does not differ from the enforced policy.', 'csp-pilot' ); ?></em></p>
	<?php else : ?>
		<table class="widefat striped cspp-diff-table">
			<thead><tr>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Directive', 'csp-pilot' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Removed in the draft', 'csp-pilot' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Added in the draft', 'csp-pilot' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $data['draft']['changes'] as $cspp_name_changed => $cspp_change ) : ?>
				<tr>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_name_changed ); ?></code></td>
					<td><?php echo array() === $cspp_change['removed'] ? '–' : '<code>' . esc_html( implode( ' ', $cspp_change['removed'] ) ) . '</code>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></td>
					<td><?php echo array() === $cspp_change['added'] ? '–' : '<code>' . esc_html( implode( ' ', $cspp_change['added'] ) ) . '</code>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<p>
		<?php
		printf(
			/* translators: 1: number of different reports, 2: number of hits */
			esc_html__( 'Reports of the last 7 days, all Report-Only reports together (the draft, and older observation): %1$d different (%2$d hits). Filter the Reports tab by “Report-Only” to see them.', 'csp-pilot' ),
			(int) $data['draft']['stats']['groups'],
			(int) $data['draft']['stats']['hits']
		);
		?>
		<a href="<?php echo esc_url( Admin_Page::url( 'reports', array( 'disposition' => 'report' ) ) ); ?>"><?php esc_html_e( 'Open the reports', 'csp-pilot' ); ?></a>
	</p>
	<pre class="cspp-header"><?php echo esc_html( $data['draft']['header'] ); ?></pre>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-draft-form">
		<input type="hidden" name="action" value="cspp_promote_draft" />
		<?php wp_nonce_field( 'cspp_promote_draft' ); ?>
		<p>
			<label>
				<input type="checkbox" name="confirm" value="1" required />
				<?php esc_html_e( 'Yes, the draft becomes the enforced policy now. It can block what is not allowed in it.', 'csp-pilot' ); ?>
			</label>
		</p>
		<?php submit_button( __( 'Adopt the draft', 'csp-pilot' ), 'primary', 'submit', false ); ?>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cspp-draft-form">
		<input type="hidden" name="action" value="cspp_discard_draft" />
		<?php wp_nonce_field( 'cspp_discard_draft' ); ?>
		<?php submit_button( __( 'Discard the draft', 'csp-pilot' ), 'secondary', 'submit', false ); ?>
	</form>
<?php endif; ?>

<h2 id="cspp-header-now"><?php esc_html_e( 'The header as it is sent now', 'csp-pilot' ); ?></h2>
<p class="description"><?php esc_html_e( 'This is the current stored policy including the report address. Changes appear here after saving. On a multisite network, network defaults are included.', 'csp-pilot' ); ?></p>
<p class="description"><?php esc_html_e( 'When you save, the caches of WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache are emptied if they are installed. A CDN (for example Cloudflare), a server cache or any other cache is not emptied: do that yourself, or hook into the action cspp_policy_changed.', 'csp-pilot' ); ?></p>
<?php if ( '' === $data['header'] ) : ?>
	<p><em><?php esc_html_e( 'The policy is empty, so no header is sent. Fill at least one directive.', 'csp-pilot' ); ?></em></p>
<?php else : ?>
	<pre class="cspp-header"><?php echo esc_html( $data['header'] ); ?></pre>
	<?php $cspp_size = strlen( $data['header'] ); ?>
	<p class="description">
		<?php
		printf(
			/* translators: %d: size in bytes */
			esc_html__( 'Size of the header: %d bytes.', 'csp-pilot' ),
			(int) $cspp_size
		);
		?>
	</p>
	<?php if ( $cspp_size > 4096 ) : ?>
		<p class="cspp-warning"><?php esc_html_e( 'The header is larger than 4,096 bytes. Some servers (for example NGINX with the default FastCGI buffers) then answer with a server error (502). Remove sources you do not need; a wildcard such as *.example.de can replace several hosts.', 'csp-pilot' ); ?></p>
	<?php endif; ?>
<?php endif; ?>
