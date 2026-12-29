<?php
/**
 * Phrases written by the shop owner, translatable with Polylang (Languages > Translations) or WPML (String
 * Translation, domain "MX AutoSearchTyper"). Sets limited to a language are the other way to vary phrases.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class I18n {

	const GROUP = 'MX AutoSearchTyper';

	public static function boot() : void {
		// Polylang keeps registered strings only for the request: they are registered on every admin page.
		add_action( 'admin_init', [ __CLASS__, 'register_polylang' ] );
		// WPML stores them: registered when the settings change.
		add_action( 'add_option_' . Settings::OPTION, [ __CLASS__, 'register_wpml' ] );
		add_action( 'update_option_' . Settings::OPTION, [ __CLASS__, 'register_wpml' ] );
	}

	/**
	 * Every translatable phrase with its label for the translators' list.
	 *
	 * @return array<int,array{0:string,1:string}> [ label, phrase ]
	 */
	public static function strings( array $s ) : array {
		$out = [];
		foreach ( $s['phrases'] as $p ) {
			$out[] = [ __( 'Phrase', 'mx-autosearchtyper' ), $p ];
		}
		foreach ( $s['empty_phrases'] as $p ) {
			$out[] = [ __( 'Phrase after a search without results', 'mx-autosearchtyper' ), $p ];
		}
		foreach ( $s['sets'] as $set ) {
			foreach ( $set['phrases'] as $p ) {
				/* translators: %s: phrase set name. */
				$out[] = [ sprintf( __( 'Phrase set: %s', 'mx-autosearchtyper' ), '' !== $set['title'] ? $set['title'] : $set['id'] ), $p ];
			}
		}
		return $out;
	}

	public static function register_polylang() : void {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		foreach ( self::strings( Settings::get() ) as [ $label, $phrase ] ) {
			pll_register_string( $label, $phrase, self::GROUP );
		}
	}

	public static function register_wpml() : void {
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}
		foreach ( self::strings( Settings::get() ) as [ , $phrase ] ) {
			do_action( 'wpml_register_single_string', self::GROUP, self::wpml_name( $phrase ), $phrase ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WPML hook.
		}
	}

	/** The phrases in the language of the page (unchanged without a translation plugin or translation). */
	public static function translate( array $phrases ) : array {
		if ( function_exists( 'pll__' ) ) {
			return array_map( 'pll__', $phrases );
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return array_map( static fn ( $p ) => (string) apply_filters( 'wpml_translate_single_string', $p, self::GROUP, self::wpml_name( $p ) ), $phrases );
		}
		return $phrases;
	}

	/** WPML's name for a phrase: stable as long as the original text is the same. */
	private static function wpml_name( string $phrase ) : string {
		return 'phrase-' . substr( md5( $phrase ), 0, 12 );
	}
}
