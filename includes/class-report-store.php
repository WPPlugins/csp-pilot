<?php
/**
 * Storage of violation reports in an own table.
 *
 * Only reduced data is stored (see Report_Parser): no IP address, no user agent, no full URLs.
 *
 * Direct database access is intended here: the data lives in a custom table, there is no
 * WordPress API for it, and the table name comes from $wpdb->prefix, never from user input.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report store.
 */
final class Report_Store {

	/**
	 * Schema version, stored in the option "cspp_db_version".
	 */
	const DB_VERSION = '1';

	/**
	 * Option with the installed schema version.
	 */
	const DB_VERSION_OPTION = 'cspp_db_version';

	/**
	 * Default hard upper limit of rows (adjustable in the settings).
	 */
	const MAX_ROWS = Settings::MAX_ROWS_DEFAULT;

	/**
	 * Option that remembers the last time rows were deleted because the table was full.
	 */
	const CAP_HIT_OPTION = 'cspp_cap_hit';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cspp_reports';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  fingerprint char(64) NOT NULL,
  directive varchar(40) NOT NULL,
  blocked varchar(255) NOT NULL,
  page_path varchar(255) NOT NULL,
  source_file varchar(255) NOT NULL DEFAULT '',
  disposition varchar(10) NOT NULL,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  `count` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY fingerprint (fingerprint),
  KEY last_seen (last_seen)
) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Creates the table when missing (also covers network activation and updates).
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Drops the table.
	 *
	 * @return void
	 */
	public static function drop_table() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() );
		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Identity of a report: hash of directive, blocked source, page path and mode.
	 *
	 * @param array $record Record with directive, blocked, page_path, disposition.
	 * @return string 64 hex characters.
	 */
	public static function fingerprint( array $record ) {
		return hash(
			'sha256',
			implode(
				"\n",
				array(
					isset( $record['directive'] ) ? $record['directive'] : '',
					isset( $record['blocked'] ) ? $record['blocked'] : '',
					isset( $record['page_path'] ) ? $record['page_path'] : '',
					isset( $record['disposition'] ) ? $record['disposition'] : '',
				)
			)
		);
	}

	/**
	 * Stores a report. A known fingerprint only raises the counter and updates "last_seen".
	 *
	 * @param array $record Record from Report_Parser, with a non-empty disposition.
	 * @param int   $now    Timestamp (for tests); 0 means now.
	 * @return bool True when stored.
	 */
	public static function record( array $record, $now = 0 ) {
		global $wpdb;

		$now = gmdate( 'Y-m-d H:i:s', $now > 0 ? (int) $now : time() );
		$sql = $wpdb->prepare(
			'INSERT INTO ' . self::table() . ' (fingerprint, directive, blocked, page_path, source_file, disposition, first_seen, last_seen, `count`)
			VALUES (%s, %s, %s, %s, %s, %s, %s, %s, 1)
			ON DUPLICATE KEY UPDATE `count` = `count` + 1, last_seen = %s',
			self::fingerprint( $record ),
			$record['directive'],
			$record['blocked'],
			$record['page_path'],
			$record['source_file'],
			$record['disposition'],
			$now,
			$now,
			$now
		);

		$rows = $wpdb->query( $sql );
		if ( false === $rows ) {
			return false;
		}

		// 1 = new row, 2 = existing row updated. Check the cap now and then, not on every insert.
		if ( 1 === (int) $rows && false === get_transient( 'cspp_cap_check' ) ) {
			set_transient( 'cspp_cap_check', 1, 60 );
			self::enforce_cap();
		}
		return true;
	}

	/**
	 * Deletes the oldest rows above the hard limit and remembers that the list was full, so the
	 * admin page can say that the list may be incomplete.
	 *
	 * @param int $max Maximum number of rows; 0 means the value from the settings.
	 * @return int Deleted rows.
	 */
	public static function enforce_cap( $max = 0 ) {
		global $wpdb;
		$max   = $max > 0 ? (int) $max : Settings::get()['max_rows'];
		$total = self::total_rows();
		if ( $total <= $max ) {
			return 0;
		}
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::table() . ' ORDER BY last_seen ASC, id ASC LIMIT %d',
				$total - $max
			)
		);
		if ( $deleted > 0 ) {
			update_option(
				self::CAP_HIT_OPTION,
				array(
					'time'    => time(),
					'deleted' => $deleted + (int) self::cap_hit_deleted(),
				),
				false
			);
		}
		return $deleted;
	}

	/**
	 * Rows deleted so far because the table was full (since the last "delete all").
	 *
	 * @return int
	 */
	private static function cap_hit_deleted() {
		$hit = self::cap_hit();
		return null === $hit ? 0 : $hit['deleted'];
	}

	/**
	 * Was the list ever full (rows deleted because of the upper limit)?
	 *
	 * @return array{time: int, deleted: int}|null
	 */
	public static function cap_hit() {
		$hit = get_option( self::CAP_HIT_OPTION, null );
		if ( ! is_array( $hit ) || empty( $hit['time'] ) ) {
			return null;
		}
		return array(
			'time'    => (int) $hit['time'],
			'deleted' => isset( $hit['deleted'] ) ? (int) $hit['deleted'] : 0,
		);
	}

	/**
	 * Daily cleanup: retention period and hard limit.
	 *
	 * @param int $retention_days Retention in days.
	 * @param int $max_rows       Maximum number of rows; 0 means the value from the settings.
	 * @param int $now            Timestamp (for tests); 0 means now.
	 * @return int Deleted rows.
	 */
	public static function cleanup( $retention_days, $max_rows = 0, $now = 0 ) {
		global $wpdb;

		$now    = $now > 0 ? (int) $now : time();
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - Settings::clamp_retention( $retention_days ) * 86400 );

		$deleted  = (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE last_seen < %s', $cutoff )
		);
		$deleted += self::enforce_cap( $max_rows );
		return $deleted;
	}

	/**
	 * Number of rows.
	 *
	 * @return int
	 */
	public static function total_rows() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}

	/**
	 * Statistics of the last days: number of distinct reports (directive + source + mode) and hits.
	 *
	 * @param int $days Days.
	 * @param int $now  Timestamp (for tests); 0 means now.
	 * @return array{groups: int, hits: int}
	 */
	public static function recent_stats( $days = 7, $now = 0 ) {
		global $wpdb;
		$now    = $now > 0 ? (int) $now : time();
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - (int) $days * 86400 );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT directive, blocked, disposition) AS grp, COALESCE(SUM(`count`), 0) AS hits FROM ' . self::table() . ' WHERE last_seen >= %s',
				$cutoff
			),
			ARRAY_A
		);

		return array(
			'groups' => $row ? (int) $row['grp'] : 0,
			'hits'   => $row ? (int) $row['hits'] : 0,
		);
	}

	/**
	 * Reports grouped by directive, blocked source and mode.
	 *
	 * @param array $args directive (string), disposition (string), blocked (string, part of the source), page (int), per_page (int).
	 * @return array{rows: array, total: int}
	 */
	public static function groups( array $args = array() ) {
		global $wpdb;

		$args     = array_merge(
			array(
				'directive'   => '',
				'disposition' => '',
				'blocked'     => '',
				'page'        => 1,
				'per_page'    => 25,
			),
			$args
		);
		$where    = array();
		$params   = array();
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;

		if ( '' !== $args['directive'] ) {
			$where[]  = 'directive = %s';
			$params[] = $args['directive'];
		}
		if ( '' !== $args['blocked'] ) {
			$where[]  = 'blocked LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $args['blocked'] ) . '%';
		}
		if ( in_array( $args['disposition'], array( 'report', 'enforce' ), true ) ) {
			$where[]  = 'disposition = %s';
			$params[] = $args['disposition'];
		}
		$where_sql = array() === $where ? '' : ' WHERE ' . implode( ' AND ', $where );

		$count_sql = 'SELECT COUNT(*) FROM (SELECT 1 FROM ' . self::table() . $where_sql . ' GROUP BY directive, blocked, disposition) AS g';
		if ( array() !== $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params );
		}
		$total = (int) $wpdb->get_var( $count_sql );

		$rows_sql = 'SELECT directive, blocked, disposition, SUM(`count`) AS hits, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen, COUNT(*) AS pages, MIN(page_path) AS sample_path, MAX(source_file) AS sample_source FROM '
			. self::table() . $where_sql . ' GROUP BY directive, blocked, disposition ORDER BY MAX(last_seen) DESC, SUM(`count`) DESC LIMIT %d OFFSET %d';
		$rows     = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Directive names that occur in the table (for the filter).
	 *
	 * @return string[]
	 */
	public static function directives_present() {
		global $wpdb;
		$list = $wpdb->get_col( 'SELECT DISTINCT directive FROM ' . self::table() . ' ORDER BY directive ASC' );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * One group (for "adopt source").
	 *
	 * @param string $directive   Directive.
	 * @param string $blocked     Blocked source.
	 * @param string $disposition Mode, or empty for any.
	 * @return array|null
	 */
	public static function find_group( $directive, $blocked, $disposition = '' ) {
		$args = array(
			'directive'   => $directive,
			'disposition' => $disposition,
			'per_page'    => 200,
		);
		foreach ( self::groups( $args )['rows'] as $row ) {
			if ( $row['blocked'] === $blocked ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Deletes all reports.
	 *
	 * @return int Deleted rows.
	 */
	public static function delete_all() {
		global $wpdb;
		delete_option( self::CAP_HIT_OPTION );
		return (int) $wpdb->query( 'DELETE FROM ' . self::table() );
	}

	/**
	 * Deletes all reports for one blocked source (used by the self-test to clean up).
	 *
	 * @param string $blocked Blocked source.
	 * @return int Deleted rows.
	 */
	public static function delete_blocked( $blocked ) {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE blocked = %s', $blocked ) );
	}
}
