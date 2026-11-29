<?php
/**
 * Compares two policies (directive maps).
 *
 * Pure PHP, no WordPress dependency. Used to decide whether a change to an enforced policy can
 * go live at once (it only allows more) or must go through a draft first (it could block
 * something that loads today).
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy diff.
 */
final class Policy_Diff {

	/**
	 * Per directive: sources that were removed and sources that were added.
	 *
	 * @param array<string, string[]> $current Current directives.
	 * @param array<string, string[]> $proposed Proposed directives.
	 * @return array<string, array{removed: string[], added: string[]}> Only directives that differ.
	 */
	public static function changes( array $current, array $proposed ) {
		$changes = array();
		foreach ( Policy_Builder::DIRECTIVES as $name ) {
			$before = isset( $current[ $name ] ) && is_array( $current[ $name ] ) ? array_values( $current[ $name ] ) : array();
			$after  = isset( $proposed[ $name ] ) && is_array( $proposed[ $name ] ) ? array_values( $proposed[ $name ] ) : array();
			$remove = array_values( array_diff( $before, $after ) );
			$add    = array_values( array_diff( $after, $before ) );
			if ( array() !== $remove || array() !== $add ) {
				$changes[ $name ] = array(
					'removed' => $remove,
					'added'   => $add,
				);
			}
		}
		return $changes;
	}

	/**
	 * Could the new policy block something the old one allows?
	 *
	 * Conservative on purpose: removing any source counts (except 'none', which only restricts while
	 * it stands alone), and so does filling a directive that was empty (an empty directive falls
	 * back to default-src or allows everything, a filled one restricts). Adding sources to a
	 * directive that already has some can only allow more.
	 *
	 * @param array<string, string[]> $current Current directives.
	 * @param array<string, string[]> $proposed Proposed directives.
	 * @return bool
	 */
	public static function is_tightening( array $current, array $proposed ) {
		foreach ( self::changes( $current, $proposed ) as $name => $change ) {
			$before = isset( $current[ $name ] ) && is_array( $current[ $name ] ) ? $current[ $name ] : array();
			// Replacing 'none' by something allows more; every other removed source allows less.
			if ( array() !== array_diff( $change['removed'], array( "'none'" ) ) ) {
				return true;
			}
			if ( array() === $before && array() !== $change['added'] ) {
				return true;
			}
		}
		return false;
	}
}
