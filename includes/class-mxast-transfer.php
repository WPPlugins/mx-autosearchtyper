<?php
/**
 * Export and import of the phrases and phrase sets as JSON. Rules travel as slugs (category, tag, brand and page
 * IDs differ between sites) and are matched again on import; anything the schema does not describe is refused.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Transfer {

	const SCHEMA    = 1;
	const MAX_BYTES = 8388608; // Above the largest usual export: 52 lists of 50 phrases and 100,000 slugs.

	/** The largest file the import takes: MAX_BYTES, or the server's upload limit when that is lower. */
	public static function max_bytes() : int {
		return min( self::MAX_BYTES, (int) wp_max_upload_size() ?: self::MAX_BYTES ); // 0 = no limit.
	}

	public static function too_large() : string {
		/* translators: %s: file size, such as 8 MB. */
		return sprintf( __( 'The file is larger than %s.', 'mx-autosearchtyper' ), size_format( self::max_bytes() ) );
	}

	/** The export document for the stored settings. */
	public static function export( array $s ) : array {
		$sets = [];
		foreach ( $s['sets'] as $set ) {
			$rules = [
				'page_types' => $set['rules']['page_types'],
				'languages'  => $set['rules']['languages'],
				'pages'      => array_map( static fn ( $id ) => get_page_uri( $id ) ?: 'missing-page-' . $id, $set['rules']['pages'] ),
			];
			foreach ( Settings::TAXONOMIES as $tax ) {
				$rules[ $tax ] = [];
				foreach ( $set['rules'][ $tax ] as $id ) {
					$term = get_term( $id, $tax );
					$rules[ $tax ][] = $term instanceof \WP_Term ? $term->slug : 'missing-' . $id;
				}
			}
			$sets[] = [
				'title'    => $set['title'],
				'priority' => $set['priority'],
				'phrases'  => $set['phrases'],
				'rules'    => $rules,
			];
		}
		return [
			'plugin'        => 'mx-autosearchtyper',
			'schema'        => self::SCHEMA,
			'phrases'       => $s['phrases'],
			'empty_phrases' => $s['empty_phrases'],
			'sets'          => $sets,
		];
	}

	/**
	 * Checks an import document against the schema. Returns the document, or an error message.
	 *
	 * @return array|string
	 */
	public static function validate( string $json ) {
		if ( '' === trim( $json ) ) {
			return __( 'The file is empty.', 'mx-autosearchtyper' );
		}
		if ( strlen( $json ) > self::max_bytes() ) {
			return self::too_large();
		}
		$doc = json_decode( $json, true, 8 );
		$raw = json_decode( $json, false, 8 ); // Tells a list from an object: both decode to an array above.
		if ( ! is_array( $doc ) ) {
			return __( 'The file is not valid JSON.', 'mx-autosearchtyper' );
		}
		if ( 'mx-autosearchtyper' !== ( $doc['plugin'] ?? null ) || self::SCHEMA !== ( $doc['schema'] ?? null ) ) {
			return __( 'The file is not an AutoSearchTyper export (or comes from a newer version).', 'mx-autosearchtyper' );
		}
		$unknown = array_diff( array_keys( $doc ), [ 'plugin', 'schema', 'phrases', 'empty_phrases', 'sets' ] );
		if ( $unknown ) {
			/* translators: %s: field names. */
			return sprintf( __( 'Unknown fields in the file: %s.', 'mx-autosearchtyper' ), implode( ', ', array_map( 'sanitize_key', $unknown ) ) );
		}
		foreach ( [ 'phrases', 'empty_phrases', 'sets' ] as $key ) {
			if ( ! isset( $doc[ $key ] ) || ! is_array( $raw->$key ?? null ) ) {
				return __( 'The file is incomplete: it has no phrases, phrases after no results or phrase sets, so nothing was imported.', 'mx-autosearchtyper' );
			}
		}
		foreach ( [ 'phrases', 'empty_phrases' ] as $key ) {
			if ( ! self::is_string_list( $doc[ $key ] ) ) {
				/* translators: %s: field name. */
				return sprintf( __( '"%s" must be a list of texts.', 'mx-autosearchtyper' ), $key );
			}
		}
		if ( isset( $doc['sets'] ) && ( ! is_array( $doc['sets'] ) || array_values( $doc['sets'] ) !== $doc['sets'] || count( $doc['sets'] ) > Settings::MAX_SETS ) ) {
			/* translators: %d: maximum number of sets. */
			return sprintf( __( '"sets" must be a list of at most %d sets.', 'mx-autosearchtyper' ), Settings::MAX_SETS );
		}
		foreach ( $doc['sets'] ?? [] as $n => $set ) {
			$rules = $set['rules'] ?? [];
			$r     = $raw->sets[ $n ]; // Lists inside a set must be lists too, not objects.
			$ok    = $r instanceof \stdClass && ( ! property_exists( $r, 'phrases' ) || is_array( $r->phrases ) ) // null too.
				&& ( ! property_exists( $r, 'rules' ) || [] === $r->rules || ( $r->rules instanceof \stdClass && ! array_filter( (array) $r->rules, static fn ( $list ) => ! is_array( $list ) ) ) )
				&& is_array( $set ) && ! array_diff( array_keys( $set ), [ 'title', 'priority', 'phrases', 'rules' ] )
				&& ( ! isset( $set['title'] ) || ( is_string( $set['title'] ) && mb_strlen( $set['title'] ) <= 80 ) )
				&& ( ! isset( $set['priority'] ) || ( is_int( $set['priority'] ) && abs( $set['priority'] ) <= 100 ) )
				&& ( ! isset( $set['phrases'] ) || self::is_string_list( $set['phrases'] ) )
				&& is_array( $rules ) && ! array_diff( array_keys( $rules ), array_merge( [ 'page_types', 'languages', 'pages' ], Settings::TAXONOMIES ) );
			foreach ( is_array( $rules ) ? $rules : [] as $list ) {
				$ok = $ok && self::is_string_list( $list );
			}
			$ok = $ok && self::fits( $set['phrases'] ?? [] ) && ! array_filter( is_array( $rules ) ? $rules : [], static fn ( $list ) => count( $list ) > Settings::MAX_RULE_VALUES );
			if ( ! $ok ) {
				/* translators: %d: set number, counted from 1. */
				return sprintf( __( 'Set %d does not match the expected format.', 'mx-autosearchtyper' ), $n + 1 );
			}
		}
		if ( ! self::fits( $doc['phrases'] ) || ! self::fits( $doc['empty_phrases'] ) ) {
			/* translators: 1: phrases per list, 2: characters per phrase. */
			return sprintf( __( 'The file has more than %1$d phrases in a list, or a phrase longer than %2$d characters; nothing was imported.', 'mx-autosearchtyper' ), Settings::MAX_PHRASES, Settings::MAX_PHRASE );
		}
		return $doc;
	}

	/** A phrase list the settings keep whole (at most MAX_PHRASES phrases of at most MAX_PHRASE characters). */
	private static function fits( array $phrases ) : bool {
		return count( $phrases ) <= Settings::MAX_PHRASES && ! array_filter( $phrases, static fn ( $p ) => mb_strlen( $p ) > Settings::MAX_PHRASE );
	}

	/**
	 * Settings values from a valid document, with slugs matched to this site's IDs.
	 *
	 * A set that keeps none of a condition's categories, tags, brands or pages is left out: without them it would apply
	 * to every page.
	 *
	 * @return array{0:array,1:int,2:int} The values to save, the slugs not found on this site, the sets left out.
	 */
	public static function to_settings( array $doc ) : array {
		$missing = 0;
		$skipped = 0;
		$sets    = [];
		foreach ( $doc['sets'] ?? [] as $set ) {
			$rules = $set['rules'] ?? [];
			$ids   = [ 'pages' => [] ];
			foreach ( $rules['pages'] ?? [] as $path ) {
				$page            = get_page_by_path( $path );
				$ids['pages'][]  = $page ? $page->ID : 0;
				$missing        += $page ? 0 : 1;
			}
			foreach ( Settings::TAXONOMIES as $tax ) {
				$ids[ $tax ] = [];
				foreach ( $rules[ $tax ] ?? [] as $slug ) {
					$term          = taxonomy_exists( $tax ) ? get_term_by( 'slug', $slug, $tax ) : false;
					$ids[ $tax ][] = $term ? $term->term_id : 0;
					$missing      += $term ? 0 : 1;
				}
			}
			$ids['page_types'] = array_intersect( $rules['page_types'] ?? [], Settings::PAGE_TYPES );
			$ids['languages']  = array_filter( $rules['languages'] ?? [], static fn ( $lang ) => (bool) preg_match( '/^[a-z]{2,3}(?:[_-][a-z0-9]{2,8})?$/i', $lang ) );
			foreach ( $ids as $key => $found ) {
				if ( ! empty( $rules[ $key ] ) && ! array_filter( $found ) ) {
					++$skipped;
					continue 2;
				}
			}
			$set['rules'] = array_merge( $rules, $ids );
			$sets[]       = $set;
		}
		return [
			[
				'phrases'       => $doc['phrases'] ?? [],
				'empty_phrases' => $doc['empty_phrases'] ?? [],
				'sets'          => $sets,
			],
			$missing,
			$skipped,
		];
	}

	/** @param mixed $value */
	private static function is_string_list( $value ) : bool {
		return is_array( $value ) && array_values( $value ) === $value && count( $value ) <= 1000 && count( array_filter( $value, 'is_string' ) ) === count( $value );
	}
}
