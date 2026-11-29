<?php
/**
 * Rollout assistant: computes the status of the five steps from real data.
 *
 * Pure PHP, no WordPress dependency. Nothing here is ticked off by hand.
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assistant.
 */
final class Assistant {

	/**
	 * Days without any new report before step 3 counts as done.
	 */
	const OBSERVATION_DAYS = 7;

	/**
	 * Computes the steps.
	 *
	 * Expected state keys: mode, disabled (bool), recent_groups, recent_hits, total_rows,
	 * mode_since (timestamp), selftest (array with "time" and "overall", or null), now (timestamp),
	 * draft (bool, a draft is open), cap_hit (bool, the report list was full at times),
	 * capture_over (bool, the collection period has ended),
	 * scan (null = not known, then step 1 stays a manual note; otherwise an array with "available"
	 * (bool, the scan can run here) and "last" (null, or "time", "pages", "pages_ok", "findings",
	 * "complete" of the stored result)).
	 *
	 * @param array $state State.
	 * @return array<int, array{id: int, status: string, code: string, data: array, current: bool}>
	 *         Status: done, open or notice.
	 */
	public static function steps( array $state ) {
		$state = array_merge(
			array(
				'mode'          => Settings::MODE_OFF,
				'disabled'      => false,
				'recent_groups' => 0,
				'recent_hits'   => 0,
				'total_rows'    => 0,
				'mode_since'    => 0,
				'selftest'      => null,
				'now'           => time(),
				'draft'         => false,
				'cap_hit'       => false,
				'capture_over'  => false,
				'scan'          => null,
			),
			$state
		);

		$active = ! $state['disabled'] && Settings::MODE_OFF !== $state['mode'];

		// 1: Take stock. The site scan does it when it can; the rest stays manual.
		$step1 = self::inventory_step( $state['scan'] );

		// 2: Observe.
		if ( $state['disabled'] ) {
			$step2 = self::step( 2, 'notice', 'disabled' );
		} elseif ( Settings::MODE_OFF === $state['mode'] ) {
			$step2 = self::step( 2, 'open', 'off' );
		} elseif ( Settings::MODE_ENFORCE === $state['mode'] ) {
			$step2 = self::step( 2, 'done', 'enforce' );
		} else {
			$step2 = self::step( 2, 'done', 'report_only' );
		}

		// 3: Evaluate.
		$observed_long_enough = $state['mode_since'] > 0 && ( $state['now'] - $state['mode_since'] ) >= self::OBSERVATION_DAYS * 86400;
		if ( ! $active ) {
			$step3 = self::step( 3, 'open', 'inactive' );
		} elseif ( $state['recent_groups'] > 0 ) {
			$step3 = self::step(
				3,
				'open',
				'has_reports',
				array(
					'groups'  => (int) $state['recent_groups'],
					'hits'    => (int) $state['recent_hits'],
					'cap_hit' => (bool) $state['cap_hit'],
				)
			);
		} elseif ( $state['capture_over'] ) {
			// No reports are stored any more, so a quiet list proves nothing.
			$step3 = self::step( 3, 'notice', 'capture_over' );
		} elseif ( $state['cap_hit'] ) {
			// The list was full at times, so a quiet list may hide reports.
			$step3 = self::step( 3, 'notice', 'cap_hit' );
		} elseif ( ! $observed_long_enough ) {
			$step3 = self::step( 3, 'notice', 'waiting' );
		} else {
			$step3 = self::step( 3, 'done', 'clean' );
		}

		// 4: Check (self-test).
		$selftest = is_array( $state['selftest'] ) ? $state['selftest'] : null;
		if ( null === $selftest || empty( $selftest['time'] ) ) {
			$step4 = self::step( 4, 'open', 'none' );
		} else {
			$data    = array( 'time' => (int) $selftest['time'] );
			$overall = isset( $selftest['overall'] ) ? $selftest['overall'] : '';
			if ( 'ok' === $overall ) {
				$step4 = self::step( 4, 'done', 'passed', $data );
			} elseif ( 'fail' === $overall ) {
				$step4 = self::step( 4, 'open', 'failed', $data );
			} elseif ( 'warn' === $overall ) {
				$step4 = self::step( 4, 'notice', 'warn', $data );
			} else {
				$step4 = self::step( 4, 'notice', 'skipped', $data );
			}
		}

		// 5: Enforce. Never a hard block: the operator decides, the warnings are shown.
		if ( Settings::MODE_ENFORCE === $state['mode'] && ! $state['disabled'] ) {
			if ( $state['draft'] ) {
				$step5 = self::step( 5, 'notice', 'enforced_draft' );
			} else {
				$step5 = self::step( 5, 'done', 'enforced' );
			}
		} else {
			$blockers = array();
			foreach ( array( $step1, $step2, $step3, $step4 ) as $previous ) {
				if ( 1 === $previous['id'] && 'findings' !== $previous['code'] ) {
					// A missing or unreadable scan never blocks: the inventory can be done by hand.
					continue;
				}
				if ( 'done' !== $previous['status'] ) {
					$blockers[] = $previous['id'];
				}
			}
			if ( array() === $blockers ) {
				$step5 = self::step( 5, 'open', 'ready' );
			} else {
				$step5 = self::step( 5, 'notice', 'not_ready', array( 'blockers' => $blockers ) );
			}
		}

		$steps = array( $step1, $step2, $step3, $step4, $step5 );

		// Current step: a fresh installation (no reports, no self-test yet) starts at step 1.
		$current = 1;
		if ( $state['total_rows'] > 0 || null !== $selftest ) {
			$current    = 5;
			$candidates = array( $step2, $step3, $step4, $step5 );
			if ( Settings::MODE_ENFORCE !== $state['mode'] && in_array( $step1['code'], array( 'none', 'findings' ), true ) ) {
				array_unshift( $candidates, $step1 );
			}
			foreach ( $candidates as $candidate ) {
				if ( 'done' !== $candidate['status'] ) {
					$current = $candidate['id'];
					break;
				}
			}
		}

		foreach ( $steps as $index => $step ) {
			$steps[ $index ]['current'] = ( $step['id'] === $current );
		}

		return $steps;
	}

	/**
	 * Step 1 from the state of the site scan.
	 *
	 * @param array|null $scan Scan state, or null when it is not known.
	 * @return array
	 */
	private static function inventory_step( $scan ) {
		if ( ! is_array( $scan ) ) {
			return self::step( 1, 'notice', 'manual' );
		}
		if ( empty( $scan['available'] ) ) {
			return self::step( 1, 'notice', 'unavailable' );
		}
		$last = isset( $scan['last'] ) && is_array( $scan['last'] ) ? $scan['last'] : null;
		if ( null === $last ) {
			return self::step( 1, 'open', 'none' );
		}
		$data = array(
			'time'     => (int) ( isset( $last['time'] ) ? $last['time'] : 0 ),
			'pages'    => (int) ( isset( $last['pages'] ) ? $last['pages'] : 0 ),
			'pages_ok' => (int) ( isset( $last['pages_ok'] ) ? $last['pages_ok'] : 0 ),
			'findings' => (int) ( isset( $last['findings'] ) ? $last['findings'] : 0 ),
		);
		if ( 0 === $data['pages_ok'] ) {
			// Nothing could be read, so the scan says nothing about the site.
			return self::step( 1, 'notice', 'unreadable', $data );
		}
		if ( $data['findings'] > 0 ) {
			return self::step( 1, 'open', 'findings', $data );
		}
		if ( empty( $last['complete'] ) ) {
			return self::step( 1, 'notice', 'incomplete', $data );
		}
		return self::step( 1, 'done', 'clean', $data );
	}

	/**
	 * Creates one step entry.
	 *
	 * @param int    $id     Step number.
	 * @param string $status done, open or notice.
	 * @param string $code   Detail code for the view.
	 * @param array  $data   Extra data for the view.
	 * @return array
	 */
	private static function step( $id, $status, $code, array $data = array() ) {
		return array(
			'id'      => $id,
			'status'  => $status,
			'code'    => $code,
			'data'    => $data,
			'current' => false,
		);
	}
}
