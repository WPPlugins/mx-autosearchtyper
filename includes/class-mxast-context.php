<?php
/**
 * Which phrase set fits the current page. Rules are lists of page types, term IDs, page IDs and languages that are
 * compared with the request; no rule is ever called or evaluated as code.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Context {

	/**
	 * The current request as the rules see it.
	 *
	 * @param bool $with_terms Whether to collect the product terms (only when a set has a term rule).
	 * @return array{type:string,terms:array<string,int[]>,page:int,lang:string}
	 */
	public static function current( bool $with_terms ) : array {
		$type = self::page_type();
		$ctx  = [
			'type'  => $type,
			'terms' => [],
			'page'  => in_array( $type, [ 'page', 'front', 'shop', 'blog' ], true ) ? (int) get_queried_object_id() : 0,
			'lang'  => self::language(),
		];
		if ( $with_terms ) {
			foreach ( Settings::TAXONOMIES as $tax ) {
				$ctx['terms'][ $tax ] = self::term_ids( $tax, $type );
			}
		}
		return $ctx;
	}

	/** The first type that applies, in the order a theme would ask. */
	public static function page_type() : string {
		$woo = function_exists( 'is_shop' );
		return match ( true ) {
			is_search()                                         => 'search',
			is_front_page()                                     => 'front',
			is_home()                                           => 'blog',
			$woo && is_shop()                                   => 'shop',
			$woo && is_product()                                => 'product',
			$woo && is_product_category()                       => 'product_cat',
			$woo && is_product_tag()                            => 'product_tag',
			taxonomy_exists( 'product_brand' ) && is_tax( 'product_brand' ) => 'product_brand',
			is_page()                                           => 'page',
			is_single()                                         => 'post',
			is_404()                                            => '404',
			is_archive()                                        => 'archive',
			default                                             => 'other',
		};
	}

	/** The site's languages (Polylang or WPML): code => name; none without a language plugin. */
	public static function languages() : array {
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( [ 'fields' => 'slug' ] );
			$names = pll_languages_list( [ 'fields' => 'name' ] );
			return array_combine( $slugs, $names ) ?: [];
		}
		$wpml = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WPML hook.
		$out  = [];
		foreach ( is_array( $wpml ) ? $wpml : [] as $code => $lang ) {
			$out[ $code ] = $lang['native_name'] ?? $code;
		}
		return $out;
	}

	public static function language() : string {
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language( 'slug' );
		}
		return (string) apply_filters( 'wpml_current_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WPML hook.
	}

	/**
	 * Terms of the archive or product shown, with their ancestors: a set for a parent category also covers its
	 * subcategories and their products.
	 */
	private static function term_ids( string $tax, string $type ) : array {
		if ( ! taxonomy_exists( $tax ) ) {
			return [];
		}
		$ids = [];
		if ( $type === $tax ) {
			$ids[] = (int) get_queried_object_id();
		} elseif ( 'product' === $type ) {
			$terms = get_the_terms( (int) get_queried_object_id(), $tax );
			$ids   = is_array( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : [];
		}
		$all = [];
		foreach ( $ids as $id ) {
			$all = array_merge( $all, [ (int) $id ], array_map( 'intval', get_ancestors( (int) $id, $tax, 'taxonomy' ) ) );
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * A set's rules against a context: every filled-in dimension must match (any of its values); a set without
	 * rules matches everywhere.
	 */
	public static function matches( array $rules, array $ctx ) : bool {
		if ( ! empty( $rules['page_types'] ) && ! in_array( $ctx['type'] ?? '', $rules['page_types'], true ) ) {
			return false;
		}
		if ( ! empty( $rules['pages'] ) && ! in_array( (int) ( $ctx['page'] ?? 0 ), $rules['pages'], true ) ) {
			return false;
		}
		if ( ! empty( $rules['languages'] ) && ! in_array( (string) ( $ctx['lang'] ?? '' ), $rules['languages'], true ) ) {
			return false;
		}
		foreach ( Settings::TAXONOMIES as $tax ) {
			if ( ! empty( $rules[ $tax ] ) && [] === array_intersect( $rules[ $tax ], $ctx['terms'][ $tax ] ?? [] ) ) {
				return false;
			}
		}
		return true;
	}

	/** The matching set with phrases and the highest priority; on a tie the one listed first. */
	public static function choose( array $sets, array $ctx ) : ?array {
		$best = null;
		foreach ( $sets as $set ) {
			if ( empty( $set['phrases'] ) || ! self::matches( $set['rules'] ?? [], $ctx ) ) {
				continue;
			}
			if ( null === $best || (int) $set['priority'] > (int) $best['priority'] ) {
				$best = $set;
			}
		}
		return $best;
	}

	/** Whether any set needs the product terms of the request. */
	public static function needs_terms( array $sets ) : bool {
		foreach ( $sets as $set ) {
			foreach ( Settings::TAXONOMIES as $tax ) {
				if ( ! empty( $set['rules'][ $tax ] ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
