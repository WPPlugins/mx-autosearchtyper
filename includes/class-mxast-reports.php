<?php
/**
 * Statistics reports over the day totals (Analytics::daily_table()): overview, phrases, searches, pages and
 * languages, filtered by date (the site's date) and language. All queries are prepared; only fixed SQL fragments
 * are put together.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

// Queries on this plugin's own tables: the table names and the SQL fragments are constants of this class; every
// value from a request goes through $wpdb->prepare() (see where()).
// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB

final class Reports {

	const PER_PAGE = 20;

	/** Report key => [ totals ('a' per type, 't' per term, 'p' per page), SELECT columns, WHERE, GROUP BY, ORDER BY ]. */
	const REPORTS = [
		'phrases'   => [ 't', "k AS term, SUM(IF(type='focus', n, 0)) AS focus, SUM(IF(type='submit', n, 0)) AS submit, SUM(IF(type='phrase_click', n, 0)) AS clicks", "type IN ('focus','submit','phrase_click')", 'k', 'submit DESC, focus DESC, clicks DESC' ],
		'searches'  => [ 't', 'k AS term, SUM(n) AS searches, SUM(zero) AS zero, ROUND(SUM(hits) / SUM(n)) AS avg_hits', "type = 'search'", 'k', 'searches DESC, term' ],
		'zero'      => [ 't', 'k AS term, SUM(zero) AS searches, MAX(day) AS last', "type = 'search' AND zero > 0", 'k', 'searches DESC, last DESC' ],
		'pages'     => [ 'p', "k AS page, SUM(IF(type='focus', n, 0)) AS focus, SUM(IF(type='submit', n, 0)) AS submit", "type IN ('focus','submit')", 'k', 'submit DESC, focus DESC' ],
		'languages' => [ 'a', "lang, SUM(IF(type='focus', n, 0)) AS focus, SUM(IF(type='submit', n, 0)) AS submit, SUM(IF(type='search', n, 0)) AS searches, SUM(zero) AS zero", '1=1', 'lang', 'searches DESC' ],
	];

	/**
	 * The filter from the request: dates in the site's time zone (default: the last 30 days) and a language.
	 *
	 * @param array $get Query arguments.
	 * @return array{from:string,to:string,lang:string}
	 */
	public static function filter( array $get ) : array {
		$today = current_time( 'Y-m-d' );
		$date  = static fn ( $v, $d ) => is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ) ) ? $v : $d;
		$from  = $date( $get['from'] ?? null, wp_date( 'Y-m-d', strtotime( '-29 days' ) ) );
		$to    = $date( $get['to'] ?? null, $today );
		if ( $from > $to ) {
			[ $from, $to ] = [ $to, $from ];
		}
		$lang = is_string( $get['lang'] ?? null ) && preg_match( '/^[a-z]{2,3}(?:[_-][a-z0-9]{2,8})?$/', $get['lang'] ) ? $get['lang'] : '';
		return [ 'from' => $from, 'to' => $to, 'lang' => $lang ];
	}

	/** WHERE for the totals and the filter, already prepared. */
	private static function where( string $dim, array $f ) : string {
		global $wpdb;
		$sql = $wpdb->prepare( 'dim = %s AND day BETWEEN %s AND %s', $dim, $f['from'], $f['to'] );
		if ( '' !== $f['lang'] ) {
			$sql .= $wpdb->prepare( ' AND lang = %s', $f['lang'] );
		}
		return $sql;
	}

	/** Counts per event type, searches without results, and searches recorded without text. */
	public static function overview( array $f ) : array {
		global $wpdb;
		$t   = Analytics::daily_table();
		$row = $wpdb->get_row(
			"SELECT SUM(IF(type='focus', n, 0)) AS focus, SUM(IF(type='submit', n, 0)) AS submit, SUM(IF(type='search', n, 0)) AS searches,
				SUM(zero) AS zero, SUM(IF(k='hidden', n, 0)) AS hidden, SUM(IF(type='phrase_click', n, 0)) AS clicks
			FROM {$t} WHERE " . self::where( 'a', $f ),
			ARRAY_A
		);
		return array_map( 'intval', is_array( $row ) ? $row : [] ) + [ 'focus' => 0, 'submit' => 0, 'searches' => 0, 'zero' => 0, 'hidden' => 0, 'clicks' => 0 ];
	}

	/**
	 * One page of a report.
	 *
	 * @return array{rows:array,total:int}
	 */
	public static function rows( string $report, array $f, int $page ) : array {
		global $wpdb;
		if ( ! isset( self::REPORTS[ $report ] ) ) {
			return [ 'rows' => [], 'total' => 0 ];
		}
		[ $dim, , $cond, $group ] = self::REPORTS[ $report ];
		$t     = Analytics::daily_table();
		$where = self::where( $dim, $f ) . ' AND ' . $cond;
		$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT {$group}) FROM {$t} WHERE {$where}" );
		return [ 'rows' => self::top( $report, $f, self::PER_PAGE, max( 0, $page - 1 ) * self::PER_PAGE ), 'total' => $total ];
	}

	/** The first rows of a report, without counting them all (the overview's short lists). */
	public static function top( string $report, array $f, int $limit, int $offset = 0 ) : array {
		global $wpdb;
		if ( ! isset( self::REPORTS[ $report ] ) ) {
			return [];
		}
		[ $dim, $cols, $cond, $group, $order ] = self::REPORTS[ $report ];
		$t     = Analytics::daily_table();
		$where = self::where( $dim, $f ) . ' AND ' . $cond;
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$t} WHERE {$where} GROUP BY {$group} ORDER BY {$order} LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
		return is_array( $rows ) ? $rows : [];
	}

	/** Whether anything has been recorded at all. */
	public static function any() : bool {
		global $wpdb;
		$t = Analytics::table();
		return null !== $wpdb->get_var( "SELECT 1 FROM {$t} LIMIT 1" );
	}

	/** Languages that have records (for the filter). */
	public static function languages() : array {
		global $wpdb;
		$t = Analytics::daily_table();
		return $wpdb->get_col( "SELECT DISTINCT lang FROM {$t} WHERE dim = 'a' AND lang <> '' ORDER BY lang" );
	}

	/** Deletes records older than $days days (0: all), events and day totals. Returns the number of events deleted. */
	public static function delete( int $days ) : int {
		global $wpdb;
		Tokens::forget(); // {{top_search}} is not shown from deleted records.
		$t     = Analytics::table();
		$daily = Analytics::daily_table();
		if ( $days <= 0 ) {
			$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
			$wpdb->query( "TRUNCATE TABLE {$t}" );
			$wpdb->query( "TRUNCATE TABLE {$daily}" );
			return $n;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$daily} WHERE day < %s", wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
}
