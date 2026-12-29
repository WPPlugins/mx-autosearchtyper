<?php
/**
 * Tokens in phrases ({{category_name}}, {{best_seller_1}} …), filled on the server for the page shown. A phrase whose
 * token has no value on this page (or is unknown) is left out, never shown half empty.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Tokens {

	const PATTERN   = '/\{\{([^{}]*)\}\}/'; // Any {{…}}: what is not a known token drops its phrase.
	const NUMBERED  = [ 'best_seller', 'on_sale', 'new_product', 'top_search' ];
	const SIMPLE    = [ 'category_name', 'tag_name', 'brand_name', 'product_count' ];
	const TRANSIENT = 'mxast_products';

	/**
	 * Forgets the cached lists (tests, benchmarks). Sales and product changes do not: on a busy shop or with an ERP
	 * sync every order or update would recompute them; an hour old is fine for best sellers (filter mxast_tokens_ttl).
	 */
	public static function forget() : void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * The token inside {{ }}: [ name, number|null ], or null when it is not one this plugin fills.
	 *
	 * @return array{0:string,1:?int}|null
	 */
	public static function parse( string $inner ) : ?array {
		if ( ! preg_match( '/^\s*([a-z_]+?)(?:_(\d+))?\s*$/i', $inner, $m ) ) {
			return null;
		}
		$name = strtolower( $m[1] );
		if ( isset( $m[2] ) && '' !== $m[2] ) {
			$n = (int) $m[2];
			return in_array( $name, self::NUMBERED, true ) && $n >= 1 && $n <= 5 ? [ $name, $n ] : null;
		}
		return in_array( $name, self::SIMPLE, true ) ? [ $name, null ] : null;
	}

	/**
	 * Phrases with their tokens filled; a phrase with an empty or unknown token is dropped.
	 *
	 * @param string[] $phrases Phrases.
	 * @param callable $value   ( string $token, ?int $number ) : string, asked once per token.
	 */
	public static function apply( array $phrases, callable $value ) : array {
		return array_column( self::fill( $phrases, $value ), 0 );
	}

	/**
	 * Like apply(), each phrase with what accepting it searches (see term()).
	 *
	 * @return array<int,array{0:string,1:string}> [ phrase, term ]
	 */
	public static function fill( array $phrases, callable $value ) : array {
		$cache = [];
		$out   = [];
		foreach ( $phrases as $phrase ) {
			$empty  = false;
			$values = [];
			$text   = preg_replace_callback(
				self::PATTERN,
				static function ( array $m ) use ( $value, &$cache, &$empty, &$values ) : string {
					$token = self::parse( $m[1] );
					if ( null === $token ) {
						$empty = true;
						return '';
					}
					$key = $token[0] . '_' . $token[1];
					if ( ! isset( $cache[ $key ] ) ) {
						$cache[ $key ] = trim( (string) $value( $token[0], $token[1] ) );
					}
					$empty    = $empty || '' === $cache[ $key ];
					$values[] = 'product_count' === $token[0] ? '' : $cache[ $key ]; // A number is nothing to search.
					return $cache[ $key ];
				},
				$phrase
			);
			if ( ! $empty ) {
				// Accepting searches the token values ("Bestseller: {{best_seller_1}}" → the product, not the label).
				// A question or an open end (? …) is only shown, with or without tokens.
				$out[] = [ $text, '' === self::term( $phrase ) ? '' : ( $values ? trim( implode( ' ', array_filter( $values, 'strlen' ) ) ) : $text ) ];
			}
		}
		return $out;
	}

	/** What accepting a phrase without tokens searches: the phrase; '' for a prompt ending in … or ? (only shown). */
	public static function term( string $phrase ) : string {
		return preg_match( '/(\?|…|\.\.\.)\s*$/u', $phrase ) ? '' : $phrase;
	}

	/** Unknown tokens in a list of phrases (shown to the shop owner after saving). */
	public static function unknown( array $phrases ) : array {
		$bad = [];
		foreach ( $phrases as $phrase ) {
			preg_match_all( self::PATTERN, $phrase, $all, PREG_SET_ORDER );
			foreach ( $all as $m ) {
				if ( null === self::parse( $m[1] ) ) {
					$bad[] = $m[0];
				}
			}
		}
		return array_values( array_unique( $bad ) );
	}

	/**
	 * Token values for the current request.
	 *
	 * @param array $ctx Context::current().
	 */
	public static function resolver( array $ctx ) : callable {
		return static function ( string $name, ?int $number ) use ( $ctx ) : string {
			switch ( $name ) {
				case 'category_name':
					return self::term_name( 'product_cat', $ctx );
				case 'tag_name':
					return self::term_name( 'product_tag', $ctx );
				case 'brand_name':
					return self::term_name( 'product_brand', $ctx );
				case 'product_count':
					$n = self::product_count( $ctx );
					return $n > 0 ? number_format_i18n( $n ) : '';
				case 'top_search':
					return Settings::get()['analytics'] ? self::top_searches( (string) $ctx['lang'] )[ (int) $number - 1 ] ?? '' : '';
				default: // best_seller, on_sale, new_product.
					return self::products( $name, $ctx )[ (int) $number - 1 ] ?? '';
			}
		};
	}

	/**
	 * The term of an archive, or of the product shown: for categories the most specific one (most ancestors), for
	 * tags and brands the first.
	 */
	private static function term_name( string $tax, array $ctx ) : string {
		if ( ! taxonomy_exists( $tax ) ) {
			return '';
		}
		if ( $ctx['type'] === $tax ) {
			$term = get_queried_object();
			return $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : ''; // Stored as "&amp;".
		}
		if ( 'product' !== $ctx['type'] ) {
			return '';
		}
		$terms = get_the_terms( (int) get_queried_object_id(), $tax );
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		if ( 'product_cat' === $tax ) {
			usort( $terms, static fn ( $a, $b ) => count( get_ancestors( $b->term_id, $tax, 'taxonomy' ) ) <=> count( get_ancestors( $a->term_id, $tax, 'taxonomy' ) ) );
		}
		return html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' );
	}

	/** The category, tag or brand archive shown (0 elsewhere): product tokens are taken from it. */
	private static function archive_term( array $ctx ) : int {
		return in_array( $ctx['type'], Settings::TAXONOMIES, true ) ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Cached values, one transient for all lists, each value for an hour of its own (filter mxast_tokens_ttl): with one
	 * expiry for all, every newly visited category would push it back and the shop's best sellers would never renew.
	 */
	private static function cached( string $key, callable $compute ) {
		$ttl   = (int) apply_filters( 'mxast_tokens_ttl', HOUR_IN_SECONDS );
		$cache = get_transient( self::TRANSIENT );
		$cache = is_array( $cache ) ? $cache : [];
		$entry = $cache[ $key ] ?? null;
		if ( ! is_array( $entry ) || ! array_key_exists( 'v', $entry ) || (int) ( $entry['at'] ?? 0 ) <= time() - $ttl ) {
			unset( $cache[ $key ] ); // Added again at the end: the 300 most recently computed are kept.
			$cache[ $key ] = [ 'at' => time(), 'v' => $compute() ];
			set_transient( self::TRANSIENT, array_slice( $cache, -300, null, true ), max( DAY_IN_SECONDS, $ttl ) );
		}
		return $cache[ $key ]['v'];
	}

	/**
	 * Up to five products of the archive shown (else the whole shop) that a visitor can buy and find by searching:
	 * published without a password, not hidden from the catalogue or from search, not out of stock (on backorder is
	 * fine). best_seller = most sales (at least one), on_sale = newest on sale, new_product = newest.
	 */
	private static function products( string $kind, array $ctx ) : array {
		if ( ! function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			return [];
		}
		$term = self::archive_term( $ctx );
		return self::cached(
			$kind . ':' . ( $term ? $ctx['type'] . ':' . $term : 'all' ) . ':' . ( $ctx['lang'] ?? '' ), // A language plugin filters the query.
			static function () use ( $kind, $term, $ctx ) : array {
				$hidden = wc_get_product_visibility_term_ids();
				$args   = [
					'post_type'        => 'product',
					'post_status'      => 'publish',
					'has_password'     => false,
					'posts_per_page'   => 5,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => false,
					'orderby'          => [ 'date' => 'DESC', 'ID' => 'DESC' ],
					'tax_query'        => [ // phpcs:ignore WordPress.DB.SlowDBQuery -- Cached.
						[
							'taxonomy' => 'product_visibility',
							'field'    => 'term_taxonomy_id',
							'terms'    => array_filter( [ $hidden['exclude-from-catalog'] ?? 0, $hidden['exclude-from-search'] ?? 0, $hidden['outofstock'] ?? 0 ] ),
							'operator' => 'NOT IN',
						],
					],
				];
				if ( $term ) {
					$args['tax_query'][] = [ 'taxonomy' => $ctx['type'], 'terms' => [ $term ] ];
				}
				if ( 'on_sale' === $kind ) {
					$args['post__in'] = array_merge( [ 0 ], wc_get_product_ids_on_sale() );
				} else {
					$args['post__in'] = array_merge( [ 0 ], self::candidates( $kind, $term ? $ctx['type'] : '', $term ) );
					$args['orderby']  = 'post__in';
				}
				// Without typographic quotes (Men’s, 12″): the name becomes the search, which must find the product.
				$texturize = remove_filter( 'the_title', 'wptexturize' );
				$names     = array_map( static fn ( $id ) => wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ), get_posts( $args ) );
				if ( $texturize ) {
					add_filter( 'the_title', 'wptexturize' );
				}
				return $names;
			}
		);
	}

	/**
	 * The 100 likeliest products, in order: by sales from WooCommerce's lookup table (what its own "popularity"
	 * sorting reads), or newest first; with a term, of that term and its children. The full checks above run on these
	 * only, so a catalogue of 100,000 products is never sorted whole (by sales meta that took 12 s).
	 */
	private static function candidates( string $kind, string $tax, int $term ) : array {
		global $wpdb;
		$in = '';
		if ( $term ) {
			$tt = get_terms(
				[
					'taxonomy'   => $tax,
					'include'    => array_merge( [ $term ], is_taxonomy_hierarchical( $tax ) ? get_term_children( $term, $tax ) : [] ),
					'fields'     => 'tt_ids',
					'hide_empty' => false,
				]
			);
			$in = ' AND EXISTS (SELECT 1 FROM ' . $wpdb->term_relationships . ' tr WHERE tr.object_id = %s AND tr.term_taxonomy_id IN (' . implode( ',', array_map( 'intval', is_array( $tt ) ? $tt : [] ) ?: [ 0 ] ) . '))';
		}
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB -- WordPress and WooCommerce tables; only integers in the SQL; cached by the caller.
		if ( 'best_seller' === $kind ) {
			return array_map( 'intval', $wpdb->get_col( "SELECT l.product_id FROM {$wpdb->prefix}wc_product_meta_lookup l WHERE l.total_sales > 0 AND l.stock_status <> 'outofstock'" . sprintf( $in, 'l.product_id' ) . ' ORDER BY l.total_sales DESC, l.product_id DESC LIMIT 100' ) );
		}
		return array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.post_password = ''" . sprintf( $in, 'p.ID' ) . ' ORDER BY p.post_date DESC, p.ID DESC LIMIT 100' ) );
		// phpcs:enable
	}

	/** Visible products in the archive shown (its product count), else published products in the shop. */
	private static function product_count( array $ctx ) : int {
		if ( ! post_type_exists( 'product' ) ) {
			return 0;
		}
		$term = self::archive_term( $ctx );
		if ( $term ) {
			// WooCommerce's own count, as its archive lists them: subcategories included, products hidden from the
			// catalogue left out. WordPress's term count has neither (a parent category with products only in its
			// subcategories counts 0); it is the fallback where WooCommerce keeps none (brands).
			$wc = get_term_meta( $term, 'product_count_' . $ctx['type'], true );
			if ( is_numeric( $wc ) ) {
				return (int) $wc;
			}
			$t = get_term( $term, $ctx['type'] );
			return $t instanceof \WP_Term ? (int) $t->count : 0;
		}
		$lang = (string) ( $ctx['lang'] ?? '' );
		return self::cached(
			'product_count:' . $lang,
			static function () use ( $lang ) : int {
				if ( '' === $lang ) {
					return (int) ( wp_count_posts( 'product' )->publish ?? 0 ); // The whole catalogue: 0.1 s at 250,000 products.
				}
				// Every language counts its own: wp_count_posts() would count them all. The language plugin filters the query.
				$q = new \WP_Query( [ 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'suppress_filters' => false ] );
				return (int) $q->found_posts;
			}
		);
	}

	/**
	 * The searches the shop approved in the Searches report (visitors' words become text shown to everyone), most
	 * frequent with results in the last 30 days of the built-in statistics; on a page in one language, that language's.
	 */
	private static function top_searches( string $lang ) : array {
		$approved = Settings::get()['top_approved'];
		if ( ! $approved ) {
			return [];
		}
		return self::cached(
			'top_search:' . $lang,
			static function () use ( $approved, $lang ) : array {
				global $wpdb;
				$table = Analytics::daily_table();
				$in    = implode( ', ', array_fill( 0, count( $approved ), '%s' ) );
				$where = '' === $lang ? '' : $wpdb->prepare( " AND lang IN (%s, '')", $lang );
				// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB -- Own table (constant name), values prepared, result cached.
				$rows = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT LOWER(k) AS t FROM {$table} WHERE dim = 't' AND type = 'search' AND day > %s AND LOWER(k) IN ({$in}){$where} GROUP BY t HAVING SUM(n - zero) > 0 ORDER BY SUM(n - zero) DESC, t LIMIT 5",
						array_merge( [ wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ) ], $approved )
					)
				);
				// phpcs:enable
				$shown = array_filter( array_map( static fn ( $row ) => self::spelling( $approved, (string) $row ), is_array( $rows ) ? $rows : [] ), 'is_string' ); // "0" is a search too.
				return array_map( [ __CLASS__, 'capital' ], array_values( array_unique( $shown ) ) );
			}
		);
	}

	/** The approved spelling of a counted search: the same word, else the same without accents (the table's collation may join them). */
	private static function spelling( array $approved, string $row ) : ?string {
		$approved = array_map( [ __CLASS__, 'lower' ], $approved );
		if ( in_array( $row, $approved, true ) ) {
			return $row;
		}
		foreach ( $approved as $term ) {
			if ( remove_accents( $term ) === remove_accents( $row ) ) {
				return $term;
			}
		}
		return null;
	}

	/** Lower case (also without the mbstring extension). */
	public static function lower( string $text ) : string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
	}

	/** First letter capitalised (also without the mbstring extension, which WordPress does not replace). */
	public static function capital( string $text ) : string {
		if ( ! function_exists( 'mb_strtoupper' ) ) {
			return ucfirst( $text );
		}
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	/**
	 * Starter phrases until the shop owner writes their own: a general one, the three largest product categories and
	 * the two best sellers; without WooCommerce general ones.
	 */
	public static function starter() : array {
		$general = __( 'Search products…', 'mx-autosearchtyper' );
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return [ __( 'Search the site…', 'mx-autosearchtyper' ), __( 'What are you looking for today?', 'mx-autosearchtyper' ) ];
		}
		$lang  = Context::language();
		$names = self::cached(
			'starter:' . $lang,
			static function () : array {
				$terms = get_terms(
					[
						'taxonomy'   => 'product_cat',
						'hide_empty' => true,
						'orderby'    => 'count',
						'order'      => 'DESC',
						'number'     => 3,
						'exclude'    => [ (int) get_option( 'default_product_cat' ) ], // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams -- One term (Uncategorized), cached.
						'fields'     => 'names',
					]
				);
				return is_array( $terms ) ? array_values( $terms ) : [];
			}
		);
		$best = self::products( 'best_seller', [ 'type' => 'front', 'lang' => $lang ] );
		return array_values( array_unique( array_merge( [ $general ], $names, array_slice( $best, 0, 2 ) ) ) );
	}
}
