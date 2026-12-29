<?php
/**
 * Settings: one option holding an array, a strict schema and its sanitizer.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'mxast_settings';

	/** Page types a phrase set or the loading rule can name (see Context::page_type()). */
	const PAGE_TYPES = [ 'front', 'blog', 'shop', 'product', 'product_cat', 'product_tag', 'product_brand', 'search', 'page', 'post', 'archive', '404' ];

	const TAXONOMIES = [ 'product_cat', 'product_tag', 'product_brand' ];

	const REPEATS = [ 0, 1, 2, 3, 5 ]; // 0 = endless.

	const MAX_PHRASES = 50;
	const MAX_PHRASE  = 120;
	const MAX_SETS    = 50;
	const MAX_RULE_VALUES = 500; // Categories, tags, brands or pages in one condition.

	/**
	 * Fields each admin tab submits. A field of the submitted tab that is missing from the form is empty (an
	 * unticked checkbox, all set rows removed); fields of the other tabs keep their stored values.
	 */
	const TAB_FIELDS = [
		'phrases'   => [ 'phrases', 'empty_phrases', 'shuffle' ],
		'animation' => [ 'typing_speed', 'deleting_speed', 'pause_delay', 'start_delay', 'loop_delay', 'repeat', 'reset_mode', 'pause_on_hover', 'cursor', 'text_size', 'blink', 'custom_class', 'accept', 'accept_submit', 'accept_live' ],
		'field'     => [ 'selector', 'mobile_width', 'disable_mobile', 'load', 'load_types', 'load_when' ],
		'sets'      => [ 'sets' ],
		'analytics' => [ 'analytics', 'skip_roles', 'skip_bots', 'skip_junk', 'min_chars', 'blocked_words', 'send_ga', 'retention', 'keep_data' ],
	];

	/** Integer fields: [ default, min, max ]. */
	const INTS = [
		'typing_speed'   => [ 110, 20, 1000 ],
		'deleting_speed' => [ 50, 10, 1000 ],
		'pause_delay'    => [ 1800, 0, 20000 ],
		'start_delay'    => [ 600, 0, 20000 ],
		'loop_delay'     => [ 1000, 0, 60000 ],
		'mobile_width'   => [ 768, 320, 2000 ],
		'retention'      => [ 90, 1, 730 ],
		'min_chars'      => [ 2, 0, 10 ], // Shorter searches are not recorded.
	];

	const BOOLS = [
		'shuffle'        => false,
		'pause_on_hover' => true,
		'blink'          => true,
		'disable_mobile' => false,
		'analytics'      => false,
		'skip_bots'      => true,
		'skip_junk'      => true,
		'send_ga'        => false,
		'keep_data'      => false,
		'accept'         => true,
		'accept_submit'  => true,
		'accept_live'    => true,
	];

	const ENUMS = [
		'reset_mode' => [ 'daily', 'none', 'save' ],
		'cursor'     => [ 'bar', 'block', 'underline', 'none' ],
		'text_size'  => [ 'theme', '90', '80' ], // Of the typed phrases, in % of the field's own size.
		'load'       => [ 'all', 'types' ],
		'load_when'  => [ 'form', 'always' ],
	];

	/** Who may change the settings and see the statistics. */
	public static function cap() : string {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	public static function defaults() : array {
		$d = [
			'phrases'       => [],
			'empty_phrases' => [],
			'repeat'        => 3,
			'custom_class'  => '',
			'selector'      => '',
			'load_types'    => [],
			'sets'          => [],
			'top_approved'  => [], // Searches the shop let {{top_search}} show (lower case).
			'skip_roles'    => [ 'administrator', 'editor', 'shop_manager' ], // Their searches are not recorded.
			'blocked_words' => '', // Comma-separated; searches containing one are not recorded.
			'saved_at'      => 0,
		];
		foreach ( self::INTS as $key => $rule ) {
			$d[ $key ] = $rule[0];
		}
		foreach ( self::ENUMS as $key => $allowed ) {
			$d[ $key ] = $allowed[0];
		}
		return $d + self::BOOLS;
	}

	/**
	 * Example content in the current language: general phrases, phrases after no results and phrase sets. Every
	 * product phrase uses tokens, so it fits any shop, and a phrase whose token has no value is simply not shown.
	 */
	public static function examples() : array {
		/* translators: {{top_search_1}} is a token, keep it as it is. */
		$top = __( 'Often searched: {{top_search_1}}', 'mx-autosearchtyper' );
		$try = [ __( 'Try a shorter word…', 'mx-autosearchtyper' ), __( 'Check the spelling…', 'mx-autosearchtyper' ) ];
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return [
				'phrases'       => [ __( 'Search the site…', 'mx-autosearchtyper' ), __( 'What are you looking for today?', 'mx-autosearchtyper' ), $top ],
				'empty_phrases' => $try,
				'sets'          => [ self::example_set( __( 'Blog', 'mx-autosearchtyper' ), [ 'blog', 'post', 'archive' ], [ __( 'Search the articles…', 'mx-autosearchtyper' ), $top ] ) ],
			];
		}
		/* translators: {{best_seller_1}} is a token, keep it as it is. */
		$best = __( 'Bestseller: {{best_seller_1}}', 'mx-autosearchtyper' );
		/* translators: {{best_seller_1}} is a token, keep it as it is. */
		$miss = __( 'Don’t miss our best sellers, like {{best_seller_1}}', 'mx-autosearchtyper' );
		/* translators: {{category_name}} is a token, keep it as it is. */
		$explore = __( 'Explore our {{category_name}} collection', 'mx-autosearchtyper' );
		/* translators: {{brand_name}} is a token, keep it as it is. */
		$brand = __( 'Find your favourite product from {{brand_name}}', 'mx-autosearchtyper' );
		/* translators: {{category_name}} is a token, keep it as it is. */
		$more = __( 'Explore more from {{category_name}}', 'mx-autosearchtyper' );
		/* translators: {{new_product_1}} is a token, keep it as it is. */
		$new = __( 'New: {{new_product_1}}', 'mx-autosearchtyper' );
		/* translators: {{on_sale_1}} is a token, keep it as it is. */
		$sale = __( 'On sale: {{on_sale_1}}', 'mx-autosearchtyper' );
		/* translators: {{best_seller_1}} is a token, keep it as it is. */
		$like = __( 'You might like: {{best_seller_1}}', 'mx-autosearchtyper' );
		$sets = [
			self::example_set( __( 'Front page', 'mx-autosearchtyper' ), [ 'front' ], [ __( 'Find your product here…', 'mx-autosearchtyper' ), __( 'Search for products or brands…', 'mx-autosearchtyper' ), $best ] ),
			self::example_set( __( 'Shop', 'mx-autosearchtyper' ), [ 'shop' ], [ __( 'Search by category or keyword…', 'mx-autosearchtyper' ), $miss ] ),
			self::example_set( __( 'Category pages', 'mx-autosearchtyper' ), [ 'product_cat' ], [ $explore, '{{best_seller_1}}', '{{best_seller_2}}', '{{best_seller_3}}' ] ),
		];
		if ( taxonomy_exists( 'product_brand' ) ) {
			$sets[] = self::example_set( __( 'Brand pages', 'mx-autosearchtyper' ), [ 'product_brand' ], [ $brand, '{{best_seller_1}}', '{{best_seller_2}}' ] );
		}
		$sets[] = self::example_set( __( 'Product pages', 'mx-autosearchtyper' ), [ 'product' ], [ $more, $best ] );
		return [
			'phrases'       => [ __( 'Search products…', 'mx-autosearchtyper' ), __( 'What are you looking for today?', 'mx-autosearchtyper' ), $best, $new, $sale, $top ],
			'empty_phrases' => array_merge( $try, [ $like ] ),
			'sets'          => $sets,
		];
	}

	private static function example_set( string $title, array $types, array $phrases ) : array {
		return [ 'title' => $title, 'phrases' => $phrases, 'rules' => [ 'page_types' => $types ] ];
	}

	/** First run on a site (no settings yet): the example content, in the site's language, so the field types something useful at once. */
	public static function install_examples() : void {
		if ( null !== get_option( self::OPTION, null ) ) {
			return;
		}
		$switched = switch_to_locale( get_locale() );
		$examples = self::examples();
		if ( $switched ) {
			restore_previous_locale();
		}
		add_option( self::OPTION, self::sanitize( $examples ) );
	}

	/** The stored settings, completed with defaults. Autoloaded: no query. */
	public static function get() : array {
		$stored = get_option( self::OPTION, [] );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : [] );
	}

	/**
	 * register_setting() sanitize callback: the submitted tab over the stored settings.
	 *
	 * @param mixed $input Submitted values.
	 */
	public static function sanitize_input( $input ) : array {
		$input   = is_array( $input ) ? $input : [];
		$current = self::get();
		$tab     = is_string( $input['_tab'] ?? null ) ? $input['_tab'] : '';
		// A form the server cut short (more fields than PHP's max_input_vars) would save only part of the sets.
		if ( '' !== $tab && '1' !== ( $input['_complete'] ?? null ) ) {
			add_settings_error( self::OPTION, 'mxast_incomplete', __( 'The server received only part of the form, so nothing was saved. Ask your host to raise max_input_vars, or save fewer conditions at once.', 'mx-autosearchtyper' ) );
			return $current;
		}
		unset( $input['_tab'], $input['_complete'] );
		foreach ( self::TAB_FIELDS[ $tab ] ?? [] as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				$input[ $field ] = isset( self::BOOLS[ $field ] ) ? false : [];
			}
		}
		$out             = self::sanitize( array_merge( $current, $input ) );
		$out['saved_at'] = time();
		return $out;
	}

	/**
	 * Every value checked against the schema; unknown keys are dropped.
	 *
	 * @param array $in Raw settings.
	 */
	public static function sanitize( array $in ) : array {
		$d   = self::defaults();
		$out = [];

		$out['phrases']       = self::phrase_list( $in['phrases'] ?? [] );
		$out['empty_phrases'] = self::phrase_list( $in['empty_phrases'] ?? [] );

		foreach ( self::INTS as $key => [ $default, $min, $max ] ) {
			$out[ $key ] = self::int_in( $in[ $key ] ?? $default, $min, $max, $default );
		}
		foreach ( self::BOOLS as $key => $default ) {
			$out[ $key ] = self::bool( $in[ $key ] ?? $default );
		}
		foreach ( self::ENUMS as $key => $allowed ) {
			$value       = is_scalar( $in[ $key ] ?? null ) ? (string) $in[ $key ] : '';
			$out[ $key ] = in_array( $value, $allowed, true ) ? $value : $allowed[0];
		}

		$repeat        = is_numeric( $in['repeat'] ?? null ) ? (int) $in['repeat'] : $d['repeat'];
		$out['repeat'] = in_array( $repeat, self::REPEATS, true ) ? $repeat : $d['repeat'];

		$out['custom_class'] = sanitize_html_class( is_string( $in['custom_class'] ?? null ) ? $in['custom_class'] : '' );
		$out['selector']     = self::selector( $in['selector'] ?? '' );
		$out['load_types']   = self::enum_list( $in['load_types'] ?? [], self::PAGE_TYPES );
		$out['skip_roles']   = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_key', is_array( $in['skip_roles'] ?? $d['skip_roles'] ) ? array_filter( $in['skip_roles'] ?? $d['skip_roles'], 'is_string' ) : [] ) ) ) ), 0, 50 );
		$out['blocked_words'] = mb_substr( sanitize_text_field( is_string( $in['blocked_words'] ?? null ) ? $in['blocked_words'] : '' ), 0, 500 );

		$out['sets'] = [];
		foreach ( array_slice( is_array( $in['sets'] ?? null ) ? array_values( $in['sets'] ) : [], 0, self::MAX_SETS ) as $set ) {
			$set = self::set( $set );
			if ( null !== $set ) {
				$out['sets'][] = $set;
			}
		}

		$out['top_approved'] = array_values( array_unique( array_map( [ Tokens::class, 'lower' ], self::phrase_list( $in['top_approved'] ?? [] ) ) ) );

		$out['saved_at'] = self::int_in( $in['saved_at'] ?? 0, 0, PHP_INT_MAX, 0 );

		return $out + $d;
	}

	/**
	 * One phrase set. Rules are lists of allowed values only: nothing in them is ever called or evaluated.
	 *
	 * @param mixed $set Raw set.
	 */
	public static function set( $set ) : ?array {
		if ( ! is_array( $set ) ) {
			return null;
		}
		$rules = is_array( $set['rules'] ?? null ) ? $set['rules'] : [];
		$id    = is_string( $set['id'] ?? null ) ? strtolower( $set['id'] ) : '';
		$out   = [
			'id'       => preg_match( '/^[a-z0-9]{1,16}$/', $id ) ? $id : bin2hex( random_bytes( 4 ) ),
			'title'    => self::text( $set['title'] ?? '', 80 ),
			'phrases'  => self::phrase_list( $set['phrases'] ?? [] ),
			'priority' => self::int_in( $set['priority'] ?? 0, -100, 100, 0 ),
			'rules'    => [
				'page_types' => self::enum_list( $rules['page_types'] ?? [], self::PAGE_TYPES ),
				'pages'      => self::id_list( $rules['pages'] ?? [] ),
				'languages'  => self::lang_list( $rules['languages'] ?? [] ),
			],
		];
		foreach ( self::TAXONOMIES as $tax ) {
			$out['rules'][ $tax ] = self::id_list( $rules[ $tax ] ?? [] );
		}
		if ( '' === $out['title'] && [] === $out['phrases'] && [] === array_filter( $out['rules'] ) ) {
			return null; // An untouched new row.
		}
		return $out;
	}

	/**
	 * Lines of a textarea or a list: plain text, trimmed (CR/LF included), no empties, no duplicates.
	 *
	 * @param mixed $value String with one phrase per line, or a list.
	 */
	public static function phrase_list( $value ) : array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/\R/u', $value );
		}
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $phrase ) {
			$phrase = self::text( $phrase, self::MAX_PHRASE );
			if ( '' !== $phrase && ! in_array( $phrase, $out, true ) ) {
				$out[] = $phrase;
			}
		}
		return array_slice( $out, 0, self::MAX_PHRASES );
	}

	/**
	 * A CSS selector for querySelector(): no markup or style-block characters, at most 300 characters.
	 *
	 * @param mixed $value Raw selector.
	 */
	public static function selector( $value ) : string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = preg_replace( '/[<>{};\\\\\x00-\x1f]/', '', wp_strip_all_tags( $value ) );
		return mb_substr( trim( preg_replace( '/\s+/', ' ', $value ) ), 0, 300 );
	}

	/** @param mixed $value */
	private static function text( $value, int $max ) : string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $max ) : '';
	}

	/** @param mixed $value */
	private static function int_in( $value, int $min, int $max, int $default ) : int {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/** @param mixed $value */
	private static function bool( $value ) : bool {
		return in_array( $value, [ true, 1, '1', 'yes', 'on', 'true' ], true );
	}

	/** @param mixed $value */
	private static function enum_list( $value, array $allowed ) : array {
		$value = is_array( $value ) ? array_filter( $value, 'is_string' ) : [];
		return array_values( array_intersect( $allowed, $value ) ); // In the schema's order, no duplicates.
	}

	/** @param mixed $value */
	private static function id_list( $value ) : array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$out[] = (int) $id;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_RULE_VALUES );
	}

	/** @param mixed $value */
	private static function lang_list( $value ) : array {
		$out = [];
		foreach ( is_array( $value ) ? $value : [] as $lang ) {
			if ( is_string( $lang ) && preg_match( '/^[a-z]{2,3}(?:[_-][a-z0-9]{2,8})?$/i', $lang ) ) {
				$out[] = strtolower( $lang );
			}
		}
		return array_values( array_unique( $out ) );
	}
}
