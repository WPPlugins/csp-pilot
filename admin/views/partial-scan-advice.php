<?php
/**
 * What the site scan recommends: services, single sources, inline code, other policies.
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_intro() (uses "recommend", "directives", "mode").
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_rec     = $data['recommend'];
$cspp_dirs    = $data['directives'];
$cspp_nothing = array() === $cspp_rec['presets'] && array() === $cspp_rec['sources'] && 0 === (int) $cspp_rec['more_sources'];

// Findings that more than one service would allow (for example Google Analytics and Tag Manager).
$cspp_shared = array();
foreach ( $cspp_rec['presets'] as $cspp_entry ) {
	foreach ( $cspp_entry['findings'] as $cspp_f ) {
		$cspp_key                   = $cspp_f['directive'] . '|' . $cspp_f['blocked'];
		$cspp_shared[ $cspp_key ][] = $cspp_entry['id'];
	}
}
?>
<h3 class="cspp-result-title"><?php esc_html_e( 'What I recommend', 'csp-pilot' ); ?></h3>

<?php if ( $cspp_rec['unreadable'] ) : ?>
	<div class="cspp-advice cspp-advice-warn">
		<h4><?php esc_html_e( 'The scan could not read your pages', 'csp-pilot' ); ?></h4>
		<p><?php esc_html_e( 'Many servers block requests to themselves, or a security plugin or firewall answers the scan instead of your page. Then the scan can say nothing about your site; it never shows a clean result for a page it could not read. Take stock by hand (see below) and let the reports tell you what is missing.', 'csp-pilot' ); ?> <a href="<?php echo esc_url( Admin_Page::url( 'scan' ) ); ?>"><?php esc_html_e( 'See why on the Site scan tab', 'csp-pilot' ); ?></a></p>
	</div>
<?php elseif ( $cspp_nothing ) : ?>
	<div class="cspp-advice cspp-advice-ok">
		<h4><?php esc_html_e( 'Nothing to add', 'csp-pilot' ); ?></h4>
		<p><?php esc_html_e( 'Every address the scan found on the pages it read is already allowed by your policy. That does not cover what scripts load later (tag managers, chat windows, consent banners) or pages nobody scanned: the reports of real browsers in the next steps do.', 'csp-pilot' ); ?></p>
	</div>
<?php endif; ?>

<?php foreach ( $cspp_rec['presets'] as $cspp_entry ) : ?>
	<?php
	$cspp_preset  = Presets::get( $cspp_entry['id'] );
	$cspp_preview = Presets::preview( $cspp_dirs, $cspp_entry['id'] );
	if ( null === $cspp_preset ) {
		continue;
	}
	?>
	<div class="cspp-advice cspp-advice-service">
		<h4>
			<?php
			printf(
				/* translators: %s: name of the service */
				esc_html__( 'Looks like: %s', 'csp-pilot' ),
				esc_html( $cspp_preset['name'] )
			);
			?>
		</h4>
		<p><?php echo esc_html( Admin_Page::preset_description( $cspp_entry['id'] ) ); ?></p>
		<p>
			<?php esc_html_e( 'The scan found:', 'csp-pilot' ); ?>
			<?php foreach ( $cspp_entry['findings'] as $cspp_f ) : ?>
				<code><?php echo esc_html( $cspp_f['blocked'] ); ?></code>
				<span class="description">(<?php echo esc_html( Admin_Page::directive_label( $cspp_f['directive'] ) ); ?>)</span>
			<?php endforeach; ?>
		</p>
		<?php
		$cspp_others = array();
		foreach ( $cspp_entry['findings'] as $cspp_f ) {
			foreach ( $cspp_shared[ $cspp_f['directive'] . '|' . $cspp_f['blocked'] ] as $cspp_other ) {
				$cspp_other_preset = Presets::get( $cspp_other );
				if ( $cspp_other !== $cspp_entry['id'] && null !== $cspp_other_preset ) {
					$cspp_others[ $cspp_other ] = $cspp_other_preset['name'];
				}
			}
		}
		?>
		<?php if ( array() !== $cspp_others ) : ?>
			<p class="cspp-warning">
				<?php
				printf(
					/* translators: %s: names of other services */
					esc_html__( 'The same address is also used by: %s. Choose the service your site really uses.', 'csp-pilot' ),
					esc_html( implode( ', ', $cspp_others ) )
				);
				?>
			</p>
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'What would change in your configuration:', 'csp-pilot' ); ?></strong></p>
		<ul class="cspp-change">
			<?php foreach ( $cspp_preview['added'] as $cspp_dir => $cspp_new ) : ?>
				<li><code><?php echo esc_html( $cspp_dir ); ?></code> <span class="cspp-plus">+</span> <code><?php echo esc_html( implode( ' ', $cspp_new ) ); ?></code></li>
			<?php endforeach; ?>
		</ul>
		<p>
			<a class="button" href="<?php echo esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'cspp_preset_preview' ), Admin_Page::url( 'config', array( 'cspp_preset' => $cspp_entry['id'] ) ) ) . '#cspp-preset-preview' ); ?>"><?php esc_html_e( 'Look at it and add it', 'csp-pilot' ); ?></a>
			<span class="description"><?php esc_html_e( 'You see the exact change and confirm it first. Nothing is added without your confirmation.', 'csp-pilot' ); ?></span>
		</p>
	</div>
<?php endforeach; ?>

<?php if ( array() !== $cspp_rec['sources'] ) : ?>
	<div class="cspp-advice cspp-advice-sources">
		<h4><?php esc_html_e( 'Other sources your pages use', 'csp-pilot' ); ?></h4>
		<p class="description"><?php esc_html_e( 'Allow a source only if you know it and need it. Every allowed host can load content into your pages. If you do not need it, remove the cause (the plugin or theme setting that loads it) instead.', 'csp-pilot' ); ?></p>
		<div class="cspp-table-scroll">
		<table class="widefat striped cspp-advice-table">
			<thead><tr>
				<th scope="col" class="cspp-nowrap"><?php esc_html_e( 'Source', 'csp-pilot' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Used for', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-page"><?php esc_html_e( 'Found on', 'csp-pilot' ); ?></th>
				<th scope="col" class="cspp-col-todo"><?php esc_html_e( 'What to do', 'csp-pilot' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $cspp_rec['sources'] as $cspp_src ) : ?>
				<tr>
					<td class="cspp-nowrap"><code><?php echo esc_html( $cspp_src['blocked'] ); ?></code></td>
					<td><?php echo esc_html( Admin_Page::directive_label( $cspp_src['directive'] ) ); ?> <span class="description">(<code><?php echo esc_html( $cspp_src['directive'] ); ?></code>)</span></td>
					<td><code><?php echo esc_html( implode( ' ', $cspp_src['pages'] ) ); ?></code></td>
					<td>
					<?php
					$this->view(
						'partial-adopt-action',
						array(
							'finding' => $cspp_src,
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
		<?php if ( $cspp_rec['more_sources'] > 0 ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %d: number of further sources */
					esc_html( _n( 'And %d more source. See the Site scan tab.', 'And %d more sources. See the Site scan tab.', (int) $cspp_rec['more_sources'], 'csp-pilot' ) ),
					(int) $cspp_rec['more_sources']
				);
				?>
			</p>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php
$cspp_inline = $cspp_rec['inline'];
$cspp_any    = ( $cspp_inline['scripts'] + $cspp_inline['handlers'] + $cspp_inline['styles'] + $cspp_inline['style_attrs'] ) > 0;
?>
<?php if ( $cspp_inline['scripts_blocked'] || $cspp_inline['styles_blocked'] ) : ?>
	<div class="cspp-advice cspp-advice-warn">
		<h4><?php esc_html_e( 'Inline code would be blocked', 'csp-pilot' ); ?></h4>
		<p>
			<?php
			printf(
				/* translators: 1: inline scripts, 2: event handler attributes, 3: inline style elements, 4: style attributes */
				esc_html__( 'The scanned pages contain %1$d inline scripts, %2$d event handler attributes, %3$d inline style elements and %4$d style attributes. Your policy does not allow inline code for at least one of them, so Enforce mode would stop it and parts of the page could break.', 'csp-pilot' ),
				(int) $cspp_inline['scripts'],
				(int) $cspp_inline['handlers'],
				(int) $cspp_inline['styles'],
				(int) $cspp_inline['style_attrs']
			);
			?>
		</p>
		<p><?php esc_html_e( 'Most WordPress sites need inline code. The template “Basis” allows it with \'unsafe-inline\' in script-src and style-src; that is the usual compromise, with the weaker protection described under “Good to know” on the Self-test tab. Allowing it is your decision; the plugin does not change it for you.', 'csp-pilot' ); ?> <a href="<?php echo esc_url( Admin_Page::url( 'config' ) . '#cspp-directives' ); ?>"><?php esc_html_e( 'Open the directives', 'csp-pilot' ); ?></a></p>
	</div>
<?php elseif ( $cspp_any ) : ?>
	<p class="description"><?php esc_html_e( 'The scanned pages contain inline scripts or styles. Your policy allows them with \'unsafe-inline\', so they keep working, but injected inline code would not be stopped either.', 'csp-pilot' ); ?></p>
<?php endif; ?>

<?php if ( $cspp_rec['foreign_policies'] > 0 ) : ?>
	<div class="cspp-advice cspp-advice-warn">
		<h4><?php esc_html_e( 'Another policy is already sent', 'csp-pilot' ); ?></h4>
		<p>
			<?php esc_html_e( 'The scan found a policy that does not come from CSP Pilot (your server, a CDN or another plugin). Browsers apply all policies at once, so both would work against each other.', 'csp-pilot' ); ?>
			<a href="<?php echo esc_url( Admin_Page::url( 'scan' ) . '#cspp-import' ); ?>"><?php esc_html_e( 'Review its rules and take them over', 'csp-pilot' ); ?></a>
		</p>
	</div>
<?php endif; ?>
