<?php
/**
 * What to do with one finding of the site scan: the matching button, or the reason there is none.
 *
 * @package CspPilot
 *
 * @var array $data Keys: finding (a finding of the scan), dirs (directives of the policy).
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cspp_finding = $data['finding'];
$cspp_kind    = Source_Adopter::classify_blocked( $cspp_finding['blocked'] );
$cspp_preview = Source_Adopter::preview( $data['dirs'], $cspp_finding['directive'], $cspp_finding['blocked'] );
$cspp_args    = array(
	'cspp_adopt'        => 1,
	'adopt_directive'   => $cspp_finding['directive'],
	'adopt_blocked'     => $cspp_finding['blocked'],
	'adopt_disposition' => '',
	'adopt_origin'      => 'scan',
);
?>
<?php if ( isset( $cspp_finding['scope'] ) && 'draft' === $cspp_finding['scope'] ) : ?>
	<span class="description"><?php esc_html_e( 'Only the draft would block this. Decide when you adopt the draft.', 'csp-pilot' ); ?></span>
<?php elseif ( Source_Adopter::is_adoptable( $cspp_finding['directive'], $cspp_finding['blocked'] ) && 'risky_source' !== $cspp_preview['error'] ) : ?>
	<a class="button button-small" href="<?php echo esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'cspp_adopt_preview' ), Admin_Page::url( 'reports', $cspp_args ) ) ); ?>"><?php esc_html_e( 'Adopt source', 'csp-pilot' ); ?></a>
<?php elseif ( 'risky_source' === $cspp_preview['error'] && '' !== $cspp_finding['file'] ) : ?>
	<a class="button button-small" href="<?php echo esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'cspp_adopt_preview' ), Admin_Page::url( 'reports', array_merge( $cspp_args, array( 'adopt_file' => $cspp_finding['file'] ) ) ) ) ); ?>"><?php esc_html_e( 'Adopt the exact file', 'csp-pilot' ); ?></a>
	<br /><span class="description"><?php echo esc_html( Admin_Page::adopt_error_text( $cspp_preview ) ); ?></span>
<?php elseif ( 'risky_source' === $cspp_preview['error'] ) : ?>
	<span class="description"><?php echo esc_html( Admin_Page::adopt_error_text( $cspp_preview ) ); ?></span>
<?php elseif ( 'already_present' === $cspp_preview['error'] || 'already_covered' === $cspp_preview['error'] ) : ?>
	<span class="description"><?php esc_html_e( 'Your policy has this source already; the scan found a case that it does not match (for example the path or the port). Look at the address in the page source.', 'csp-pilot' ); ?></span>
<?php elseif ( 'host' !== $cspp_kind ) : ?>
	<span class="description"><?php echo esc_html( Admin_Page::not_adoptable_text( $cspp_kind ) ); ?></span>
<?php else : ?>
	<span class="description"><?php echo esc_html( Admin_Page::adopt_error_text( $cspp_preview ) ); ?></span>
<?php endif; ?>
