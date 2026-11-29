<?php
/**
 * Step 2 of the introduction: the recommended start settings and whether they are set.
 *
 * @package CspPilot
 *
 * @var array $data Data from Admin_Page::render_intro() (uses "advice").
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h3 class="cspp-result-title"><?php esc_html_e( 'Recommended settings for the start', 'csp-pilot' ); ?></h3>
<table class="widefat striped cspp-advice-table">
	<thead><tr>
		<th scope="col"><?php esc_html_e( 'Setting', 'csp-pilot' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Now', 'csp-pilot' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Recommended', 'csp-pilot' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Why', 'csp-pilot' ); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ( $data['advice'] as $cspp_item ) : ?>
		<tr>
			<td><a href="<?php echo esc_url( $cspp_item['link'] ); ?>"><?php echo esc_html( $cspp_item['label'] ); ?></a></td>
			<td>
				<span class="cspp-badge cspp-badge-<?php echo $cspp_item['ok'] ? 'done' : 'notice'; ?>"><?php echo $cspp_item['ok'] ? esc_html__( 'OK', 'csp-pilot' ) : esc_html__( 'Differs', 'csp-pilot' ); ?></span>
				<?php echo esc_html( $cspp_item['current'] ); ?>
			</td>
			<td><?php echo esc_html( $cspp_item['recommended'] ); ?></td>
			<td><?php echo esc_html( $cspp_item['why'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<p class="description"><?php esc_html_e( 'These are suggestions for the start. “Differs” is not an error: you may have good reasons. Nothing is changed for you; use the links to open the setting.', 'csp-pilot' ); ?></p>
