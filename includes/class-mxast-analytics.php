<?php
/**
 * Built-in search analytics: a public REST endpoint without a nonce (cached pages keep working however old they
 * are), strict validation, limits per minute and per day, and two tables. No cookie, IP address, user agent or user
 * ID is stored; with a persistent object cache the IP address is read, hashed, for a per-visitor limit of a minute.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Analytics {

	const DB_VERSION = '2';
	const DB_OPTION  = 'mxast_db_version';
	const CRON       = 'mxast_daily';
	const TYPES      = [ 'focus', 'submit', 'search', 'phrase_click' ];
	const PER_DAY    = 20000; // Events kept in full per day (filter mxast_events_per_day); past it only the tiles count.

	public static function boot() : void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_route' ] );
		add_action( self::CRON, [ __CLASS__, 'prune' ] );
		add_action( 'template_redirect', [ __CLASS__, 'single_result_search' ], 0 );
		add_filter( 'wpmu_drop_tables', [ __CLASS__, 'drop_tables' ], 10, 2 );
	}

	/**
	 * WooCommerce sends a product search with exactly one result straight to the product, so the results page and
	 * its event never come: the search is recorded here, before that redirect (same condition as WooCommerce).
	 */
	public static function single_result_search() : void {
		global $wp_query;
		if ( ! is_search() || ! is_post_type_archive( 'product' ) || is_paged() || 1 !== (int) $wp_query->found_posts
			|| ! apply_filters( 'woocommerce_redirect_single_search_result', true ) || ! Settings::get()['analytics'] || self::skipped( Settings::get(), 'search', (string) get_search_query( false ) ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce hook, same condition as its redirect.
			return;
		}
		$event = self::normalize(
			[
				'type' => 'search',
				'term' => (string) get_search_query( false ),
				'hits' => '1',
				'lang' => Context::language(),
				'page' => (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Validated in normalize().
			]
		);
		if ( null !== $event && self::allow() ) {
			self::store( $event );
		}
	}

	/** One validated event into the table, and into the day's totals the reports read. */
	private static function store( array $event ) : void {
		global $wpdb;
		$day   = wp_date( 'Y-m-d' );
		$daily = self::daily_table();
		// Past the day's limit the tiles and the words and pages already counted that day go on, but no record and no new
		// word or page is kept: the tables cannot grow without end however many events are sent.
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Own table (constant name), value prepared.
		$full = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(n), 0) FROM {$daily} WHERE dim = 'a' AND day = %s", $day ) ) >= (int) apply_filters( 'mxast_events_per_day', self::PER_DAY );
		if ( ! $full ) {
			$event['created'] = gmdate( 'Y-m-d H:i:s' );
			// A null hits is written as NULL.
			$wpdb->insert( self::table(), $event, [ '%s', '%s', '%d', '%s', '%s', '%s', '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table, one insert per event.
		}

		// Totals per day (the site's date): 'a' per type and language (tiles, languages; key 'hidden' for a search
		// recorded without its text), 't' per term (phrases, searches), 'p' per page (pages). One upsert, so a report
		// reads days × terms, not every event.
		$hits = null === $event['hits'] ? 0 : (int) $event['hits'];
		$zero = 'search' === $event['type'] && 0 === $hits ? 1 : 0;
		$rows = [ [ 'a', 'search' === $event['type'] && '' === $event['term'] ? 'hidden' : '' ] ];
		if ( '' !== $event['term'] ) {
			$rows[] = [ 't', $event['term'] ];
		}
		if ( '' !== $event['page'] && in_array( $event['type'], [ 'focus', 'submit' ], true ) ) {
			$rows[] = [ 'p', $event['page'] ];
		}
		$values = [];
		foreach ( $rows as $i => [ $dim, $key ] ) {
			if ( $full && $i > 0 ) {
				// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Own table (constant name), values prepared.
				$wpdb->query( $wpdb->prepare( "UPDATE {$daily} SET n = n + 1, zero = zero + %d, hits = hits + %d WHERE dim = %s AND type = %s AND day = %s AND lang = %s AND k = %s", $zero, $hits, $dim, $event['type'], $day, $event['lang'], $key ) );
				continue;
			}
			$values[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, 1, %d, %d)', $dim, $event['type'], $day, $event['lang'], $key, $zero, $hits );
		}
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Own table (constant name), values prepared above.
		$wpdb->query( "INSERT INTO {$daily} (dim, type, day, lang, k, n, zero, hits) VALUES " . implode( ', ', $values ) . ' ON DUPLICATE KEY UPDATE n = n + 1, zero = zero + VALUES(zero), hits = hits + VALUES(hits)' );
	}

	public static function table() : string {
		global $wpdb;
		return $wpdb->prefix . 'mxast_events';
	}

	/** Totals per day: what the reports and the {{top_search}} token read. */
	public static function daily_table() : string {
		global $wpdb;
		return $wpdb->prefix . 'mxast_daily';
	}

	/**
	 * The day totals again from the events (after an update that added them, and in tests). Days in the site's
	 * current UTC offset.
	 */
	public static function rebuild() : void {
		global $wpdb;
		$t      = self::table();
		$daily  = self::daily_table();
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$day    = $wpdb->prepare( 'DATE(created + INTERVAL %d SECOND)', $offset );
		$sum    = "COUNT(*), COALESCE(SUM(type = 'search' AND hits = 0), 0), COALESCE(SUM(hits), 0)";
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB -- Own tables (constant names), offset prepared.
		$wpdb->query( "TRUNCATE TABLE {$daily}" );
		$wpdb->query( "INSERT INTO {$daily} (dim, type, day, lang, k, n, zero, hits) SELECT 'a', type, {$day} AS d, lang, IF(type = 'search' AND term = '', 'hidden', '') AS h, {$sum} FROM {$t} GROUP BY type, d, lang, h" );
		$wpdb->query( "INSERT INTO {$daily} (dim, type, day, lang, k, n, zero, hits) SELECT 't', type, {$day} AS d, lang, term, {$sum} FROM {$t} WHERE term <> '' GROUP BY type, d, lang, term" );
		$wpdb->query( "INSERT INTO {$daily} (dim, type, day, lang, k, n, zero, hits) SELECT 'p', type, {$day} AS d, lang, page, {$sum} FROM {$t} WHERE type IN ('focus', 'submit') AND page <> '' GROUP BY type, d, lang, page" );
		// phpcs:enable
	}

	public static function install() : void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(20) NOT NULL,
			term varchar(100) NOT NULL DEFAULT '',
			hits int(10) unsigned NULL,
			set_id varchar(16) NOT NULL DEFAULT '',
			lang varchar(12) NOT NULL DEFAULT '',
			page varchar(191) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY type_created (type,created),
			KEY created (created)
			) " . $wpdb->get_charset_collate() . ';'
		);
		dbDelta(
			'CREATE TABLE ' . self::daily_table() . " (
			dim char(1) NOT NULL,
			type varchar(20) NOT NULL,
			day date NOT NULL,
			lang varchar(12) NOT NULL DEFAULT '',
			k varchar(191) NOT NULL DEFAULT '',
			n int(10) unsigned NOT NULL DEFAULT 0,
			zero int(10) unsigned NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (dim,type,day,lang,k)
			) " . $wpdb->get_charset_collate() . ';'
		);
		foreach ( [ self::table(), self::daily_table() ] as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check right after dbDelta, must not be cached.
			if ( 0 !== strcasecmp( $table, (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) ) { // MySQL may report it in lower case.
				return; // Not created (no rights, full disk): tried again on the next request, the version stays old.
			}
		}
		if ( '1' === get_option( self::DB_OPTION ) ) {
			self::rebuild(); // Events recorded before the day totals existed.
		}
		update_option( self::DB_OPTION, self::DB_VERSION, true );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** Each site of a network, and updates without reactivation, get the table on their first request. */
	public static function maybe_install() : void {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		} elseif ( ! wp_next_scheduled( self::CRON ) ) { // A network reactivation installs only the main site.
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * A deleted network site's statistics tables go with it.
	 *
	 * @param array $tables  Tables WordPress drops.
	 * @param int   $site_id Site being deleted.
	 */
	public static function drop_tables( $tables, $site_id ) : array {
		global $wpdb;
		$prefix = $wpdb->get_blog_prefix( (int) $site_id );
		return array_merge( (array) $tables, [ $prefix . 'mxast_events', $prefix . 'mxast_daily' ] );
	}

	public static function deactivate() : void {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function register_route() : void {
		register_rest_route(
			'mxast/v1',
			'/event',
			[
				'methods'             => 'POST',
				'callback'            => [ __CLASS__, 'handle' ],
				'permission_callback' => '__return_true', // Public by design: visitors' events, validated in normalize().
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public static function handle( $request ) : \WP_REST_Response {
		$settings = Settings::get();
		$params   = (array) $request->get_body_params() + (array) $request->get_json_params();
		$event    = self::normalize( $params );
		if ( ! $settings['analytics'] || null === $event || self::skipped( $settings, $event['type'], (string) ( $params['term'] ?? '' ) ) ) {
			return new \WP_REST_Response( null, null === $event ? 400 : 204 );
		}
		// A search counts only as the results page signed it: visitors' searches become {{top_search}} text shown to
		// everyone, so an invented one must not get in through this public endpoint. A signed search can be sent again
		// (a cached results page must keep counting); the limits per minute and per day bound that.
		$sig = $request->get_param( 'sig' );
		if ( 'search' === $event['type'] && ! ( is_string( $sig ) && hash_equals( self::sign( (string) $request->get_param( 'term' ), (int) $event['hits'], (string) $request->get_param( 'lang' ) ), $sig ) ) ) {
			return new \WP_REST_Response( null, 400 );
		}
		if ( ! self::allow() ) {
			return new \WP_REST_Response( null, 429 );
		}
		self::store( $event );
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * A visitor's event as it may be stored, or null when it is not one. Unknown fields are ignored; every kept value
	 * has a type, a length and a character set it must fit.
	 *
	 * @param array $p Request parameters.
	 * @return array{type:string,term:string,hits:?int,set_id:string,lang:string,page:string}|null
	 */
	public static function normalize( array $p ) : ?array {
		$type = $p['type'] ?? null;
		if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		foreach ( [ 'term', 'hits', 'set', 'lang', 'page' ] as $key ) {
			if ( isset( $p[ $key ] ) && ! is_scalar( $p[ $key ] ) ) {
				return null;
			}
		}

		$term = isset( $p['term'] ) ? (string) $p['term'] : '';
		if ( mb_strlen( $term ) > 200 ) {
			return null;
		}
		$term = sanitize_text_field( $term );
		$term = '' === self::redact( $term ) ? '' : mb_substr( $term, 0, 100 );

		$hits = null;
		if ( 'search' === $type ) {
			$raw = $p['hits'] ?? null;
			if ( ! is_numeric( $raw ) || (int) $raw < 0 || (int) $raw > 1000000 || (string) (int) $raw !== (string) $raw ) {
				return null;
			}
			$hits = (int) $raw;
		}
		if ( 'phrase_click' === $type && '' === $term ) {
			return null;
		}

		$set  = isset( $p['set'] ) ? strtolower( (string) $p['set'] ) : '';
		$lang = isset( $p['lang'] ) ? strtolower( (string) $p['lang'] ) : '';
		$page = isset( $p['page'] ) ? (string) $p['page'] : '';

		return [
			'type'   => $type,
			'term'   => $term,
			'hits'   => $hits,
			'set_id' => preg_match( '/^[a-z0-9]{1,16}$/', $set ) ? $set : '',
			'lang'   => in_array( $lang, array_map( 'strtolower', array_keys( Context::languages() ) ), true ) ? $lang : '', // Only the site's own: no row per invented code.
			'page'   => self::path( $page ),
		];
	}

	/** The results page's signature of a search (its words and number of results); without a time limit, so a cached page still counts. */
	public static function sign( string $term, int $hits, string $lang = '' ) : string {
		return substr( hash_hmac( 'sha256', $term . '|' . $hits . '|' . $lang, wp_salt( 'auth' ) . 'mxast-search' ), 0, 20 );
	}

	/** A search for an e-mail address is counted without its text. */
	public static function redact( string $term ) : string {
		if ( preg_match( '/\S@\S+\.\S/u', $term ) ) {
			return '';
		}
		return $term;
	}

	/** A link, markup or a search of more than 100 characters: almost always spam or a probe, not a shopper's search. */
	public static function junk( string $term, bool $search = true ) : bool {
		return ( $search && mb_strlen( $term ) > 100 ) || (bool) preg_match( '#://|www\.|<[a-z/!]#i', $term );
	}

	/** A logged-in user with a role whose searches are not recorded (the shop's staff by default). */
	public static function skipped_user( array $s ) : bool {
		return [] !== array_intersect( (array) wp_get_current_user()->roles, $s['skip_roles'] ); // A guest has none.
	}

	/**
	 * Whether an event is left out of the statistics (block "Not recorded"): the user's role, a bot, or its words.
	 *
	 * @param array  $s    Settings.
	 * @param string $type Event type.
	 * @param string $term The words as sent, before they are cleaned.
	 */
	public static function skipped( array $s, string $type, string $term ) : bool {
		return self::skipped_user( $s ) || ( $s['skip_bots'] && self::is_bot() ) || self::unwanted( $s, $type, $term );
	}

	/** Junk, and a visitor's search words (results page) too short or with a blocked word. */
	public static function unwanted( array $s, string $type, string $term ) : bool {
		if ( $s['skip_junk'] && self::junk( $term, 'search' === $type ) ) { // A phrase of the shop may be up to 120 characters.
			return true;
		}
		if ( 'search' !== $type ) {
			return false;
		}
		$words = Tokens::lower( trim( $term ) );
		if ( mb_strlen( $words ) < $s['min_chars'] ) {
			return true;
		}
		foreach ( explode( ',', Tokens::lower( $s['blocked_words'] ) ) as $blocked ) {
			if ( '' !== trim( $blocked ) && false !== strpos( $words, trim( $blocked ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Crawlers, link previews, monitors and scripts, by their user agent (read, never stored). Only where an event is
	 * received: a page the script is on may come from a cache that a crawler filled.
	 */
	public static function is_bot() : bool {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only matched, never stored or shown.
		return '' === $ua || (bool) preg_match( '/(?<!cu)bot|crawl|spider|slurp|preview|externalhit|whatsapp|lighthouse|pingdom|uptime|monitor|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|scrapy/i', $ua );
	}

	/** Only a path on this site (as location.pathname sends it), without query string or fragment. */
	public static function path( string $page ) : string {
		$path = (string) strtok( $page, '?#' );
		if ( ! preg_match( '#^/(?!/)[A-Za-z0-9\-._~%/]*$#', $path ) || '' === self::redact( rawurldecode( $path ) ) ) {
			return '';
		}
		global $wp_rewrite;
		$base  = empty( $wp_rewrite->search_base ) ? 'search' : (string) $wp_rewrite->search_base; // The site's own (Settings > Permalinks, a translation).
		$bases = array_map( static fn ( $b ) => preg_quote( $b, '#' ), array_unique( [ 'search', $base, rawurlencode( $base ) ] ) );
		return substr( (string) preg_replace( '#(/(?:' . implode( '|', $bases ) . ')/).*#i', '$1', $path ), 0, 191 );
	}

	/**
	 * Site-wide events per minute (filter mxast_events_per_minute, default 300), counted in a row of the day totals
	 * (dim 'r', removed by the daily task).
	 * Per visitor only with a persistent object cache, keyed by a salted hash that lives for one minute in memory.
	 */
	private static function allow() : bool {
		$limit  = (int) apply_filters( 'mxast_events_per_minute', 300 );
		$minute = (int) floor( time() / 60 );
		if ( wp_using_ext_object_cache() ) {
			$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Hashed, never stored.
			$key = 'v' . $minute . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 16 );
			wp_cache_add( $key, 0, 'mxast', 120 );
			if ( wp_cache_incr( $key, 1, 'mxast' ) > (int) apply_filters( 'mxast_events_per_minute_visitor', 30 ) ) {
				return false;
			}
			wp_cache_add( 'all' . $minute, 0, 'mxast', 120 );
			return wp_cache_incr( 'all' . $minute, 1, 'mxast' ) <= $limit;
		}
		// One atomic upsert (a read and a later write would let parallel requests past the limit); the count comes back
		// through LAST_INSERT_ID (0 for a new minute's first event).
		global $wpdb;
		$daily = self::daily_table();
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB -- Own table (constant name), values prepared.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$daily} (dim, type, day, lang, k, n) VALUES ('r', 'minute', %s, '', %s, 1) ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(n + 1)", wp_date( 'Y-m-d' ), (string) $minute ) );
		return max( 1, (int) $wpdb->insert_id ) <= $limit;
	}

	/** Daily: events older than the retention period are deleted, in batches. */
	public static function prune() : void {
		global $wpdb;
		Tokens::forget(); // {{top_search}} is worked out again from the records kept.
		$days   = Settings::get()['retention'];
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table  = self::table();
		$daily  = self::daily_table();
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB -- Own tables (constant names), values prepared.
		do {
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s LIMIT 5000", $cutoff ) );
		} while ( $deleted >= 5000 );
		do {
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$daily} WHERE day < %s LIMIT 5000", wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
		} while ( $deleted >= 5000 );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$daily} WHERE dim = 'r' AND day < %s", wp_date( 'Y-m-d' ) ) );
		// phpcs:enable
	}
}
