<?php
/**
 * Front end: picks the phrases for the page and loads the small deferred script with its configuration.
 * For shop managers the admin bar shows what was chosen on the page and why.
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	/** What config() chose on this request, for the admin bar. */
	private static array $preview = [];

	/** Whether a search form was rendered on this page (WordPress, WooCommerce, blocks, live-search plugins, Woodmart). */
	private static bool $form = false;

	/** Whether config() has run on this request. */
	private static bool $configured = false;

	/** Filters through which search forms pass: each only marks that the page has one. */
	const FORM_FILTERS = [ 'get_search_form', 'get_product_search_form', 'render_block_core/search', 'render_block_woocommerce/product-search', 'dgwt/wcas/form/html', 'aws_searchbox_markup', 'render_block_yith/search-block' ];

	/** Shortcodes of live-search plugins whose forms pass through no filter of their own. */
	const FORM_SHORTCODES = [ 'yith_woocommerce_ajax_search', 'wpdreams_ajaxsearchlite' ];

	/** Fields of live-search plugins (FiboSearch, Advanced Woo Search, YITH, Ajax Search Lite) and the items of their dropdowns. */
	const LIVE_FIELDS = 'input.dgwt-wcas-search-input, input.aws-search-field, .ywcas-input-field input, .asl_w input.orig';
	const LIVE_PICKS  = 'a.dgwt-wcas-suggestion:not(.dgwt-wcas-suggestion-more), .aws_result_item, .search-result-item, .wpdreams_asl_results .item';

	public static function boot() : void {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'wp_footer', [ __CLASS__, 'enqueue_late' ], 1 );
		add_action( 'admin_bar_menu', [ __CLASS__, 'admin_bar' ], 100 );
		foreach ( self::FORM_FILTERS as $filter ) {
			add_filter( $filter, [ __CLASS__, 'form_seen' ], 999 );
		}
		add_filter( 'do_shortcode_tag', [ __CLASS__, 'shortcode_seen' ], 999, 2 );
	}

	/** @param mixed $html Form markup, unchanged. */
	public static function form_seen( $html ) {
		self::$form = true;
		return $html;
	}

	/**
	 * @param mixed  $html Shortcode output, unchanged.
	 * @param string $tag  Shortcode name.
	 */
	public static function shortcode_seen( $html, $tag ) {
		if ( in_array( $tag, self::FORM_SHORTCODES, true ) ) {
			self::$form = true;
		}
		return $html;
	}

	/** "Always": in the head. Otherwise decided in the footer, once the page has shown whether it has a search form. */
	public static function enqueue() : void {
		if ( 'always' === Settings::get()['load_when'] ) {
			self::load();
		}
	}

	public static function enqueue_late() : void {
		if ( 'always' === Settings::get()['load_when'] ) {
			return;
		}
		$bar_early = self::$preview && ! self::$configured;
		self::load();
		// The admin bar was drawn at the top of the page, before it was known that no search form follows.
		if ( $bar_early && ! self::$form && is_admin_bar_showing() && current_user_can( Settings::cap() ) ) {
			wp_print_inline_script_tag(
				sprintf(
					'(function(e){if(e){e.textContent=%s;}}(document.querySelector("#wp-admin-bar-mxast > .ab-item")));',
					wp_json_encode( self::bar_title( 'noform', null ), JSON_HEX_TAG | JSON_HEX_AMP )
				)
			);
		}
	}

	private static function load() : void {
		if ( is_admin() || is_feed() || is_embed() ) {
			return;
		}
		$s      = Settings::get();
		$config = self::config( $s );
		if ( null === $config ) {
			return;
		}
		wp_enqueue_script( 'mxast', MXAST_URL . 'assets/js/mxast.js', [], MXAST_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
		wp_add_inline_script( 'mxast', 'window.mxastConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
		// One line of style, no stylesheet file. Themes and search plugins that fade a focused field's placeholder (Storefront)
		// or make it transparent (Advanced Woo Search) would hide the phrase offered to accept, and the phrases typed into a
		// search the theme opened itself. --mxast-ph is the field's own placeholder colour (mxast.js).
		$css = 'input[data-mxast]:focus::placeholder{opacity:1!important;color:var(--mxast-ph,GrayText)!important;transition:none!important}';
		if ( 'theme' !== $s['text_size'] ) {
			$css .= 'input[data-mxast]::placeholder{font-size:' . ( (int) $s['text_size'] / 100 ) . 'em}'; // Only the typed phrases, in proportion to the field.
		}
		wp_register_style( 'mxast', false, [], MXAST_VERSION );
		wp_enqueue_style( 'mxast' );
		wp_add_inline_style( 'mxast', $css );
	}

	/**
	 * The script's configuration for this request, or null when nothing would run here.
	 *
	 * @param array $s Settings.
	 */
	public static function config( array $s ) : ?array {
		$noform = 'always' !== $s['load_when'] && ! self::$form;
		$ctx    = Context::current( ! $noform && Context::needs_terms( $s['sets'] ) );
		$record = $s['analytics'] && ! Analytics::skipped_user( $s ); // Logged-in pages are not cached, so this may differ per user.
		$track  = $record || $s['send_ga'];
		$search = null;
		$q      = (string) get_search_query( false );
		if ( 'search' === $ctx['type'] && ! is_paged() ) { // Page 2 of the results is the same search.
			global $wp_query;
			$hits   = (int) $wp_query->found_posts;
			$search = [ 'q' => $q, 'hits' => $hits, 'sig' => Analytics::sign( $q, $hits, (string) $ctx['lang'] ) ];
		}
		$counted = null !== $search && ! Analytics::unwanted( $s, 'search', $q ) ? $search : null;

		self::$configured = true;
		// No search form on this page: no phrases (and no token queries); at most a search is counted.
		[ $phrases, $set, $source, $terms ] = $noform ? [ [], null, 'noform', [] ] : self::phrases( $s, $ctx, $search );
		self::$preview              = [ 'source' => $source, 'set' => $set, 'phrases' => $phrases, 'type' => $ctx['type'] ];

		// The script also runs without phrases on a results page, to count the search.
		if ( [] === $phrases && ! ( $track && null !== $counted ) ) {
			return null;
		}

		return [
			'phrases'  => $phrases,
			'terms'    => $terms,
			'set'      => null !== $set ? $set['id'] : '',
			'sel'      => '' !== $s['selector'] ? $s['selector'] : 'input[type="search"], input[name="s"]',
			'label'    => __( 'Search', 'mx-autosearchtyper' ),
			'lang'     => $ctx['lang'],
			'ga'       => $s['send_ga'],
			'track'    => $record,
			'endpoint' => $record ? rest_url( 'mxast/v1/event' ) : '',
			'search'   => $counted,
		] + self::script_settings( $s );
	}

	/** How the script animates and where it looks for the field (also used by the settings preview). */
	public static function script_settings( array $s ) : array {
		return [
			'shuffle'       => $s['shuffle'],
			'mobileWidth'   => $s['mobile_width'],
			'disableMobile' => $s['disable_mobile'],
			'typing'        => $s['typing_speed'],
			'deleting'      => $s['deleting_speed'],
			'pause'         => $s['pause_delay'],
			'start'         => $s['start_delay'],
			'loop'          => $s['loop_delay'],
			'repeat'        => $s['repeat'],
			'reset'         => $s['reset_mode'],
			'savedAt'       => $s['saved_at'],
			'hover'         => $s['pause_on_hover'],
			'cursor'        => $s['cursor'],
			'blink'         => $s['blink'],
			'cls'           => $s['custom_class'],
			'accept'        => $s['accept'],
			'acceptSubmit'  => $s['accept_submit'],
			'acceptLive'    => $s['accept_live'],
			'live'          => [ 'field' => self::LIVE_FIELDS, 'pick' => self::LIVE_PICKS ],
		];
	}

	/**
	 * The phrases for the page: after a search without results its own phrases, else the matching set, else the
	 * general phrases; translated, then tokens filled (a phrase whose token is empty here is left out).
	 *
	 * @return array{0:string[],1:?array,2:string,3:string[]} [ phrases, set, source, what accepting each searches ]
	 */
	private static function phrases( array $s, array $ctx, ?array $search ) : array {
		if ( 'all' !== $s['load'] && ! in_array( $ctx['type'], $s['load_types'], true ) ) {
			return [ [], null, 'off', [] ];
		}
		$fill = static fn ( array $list ) => Tokens::fill( I18n::translate( $list ), Tokens::resolver( $ctx ) );

		if ( null !== $search && 0 === $search['hits'] && [] !== $s['empty_phrases'] ) {
			$list = $fill( $s['empty_phrases'] );
			if ( $list ) {
				return self::found( $list, null, 'empty' );
			}
		}
		$set = Context::choose( $s['sets'], $ctx );
		if ( null !== $set ) {
			$list = $fill( $set['phrases'] );
			if ( $list ) {
				return self::found( $list, $set, 'set' );
			}
		}
		$list = $fill( $s['phrases'] );
		if ( $list ) {
			return self::found( $list, null, 'phrases' );
		}
		// No general phrases, or none with values here (e.g. only {{on_sale_1}} and nothing on sale): the starter
		// phrases, unless the owner deliberately left the general phrases empty to type only on the sets' pages.
		$starter = [] === $s['sets'] || [] !== $s['phrases'] ? Tokens::starter() : [];
		return [ $starter, null, 'starter', array_map( [ Tokens::class, 'term' ], $starter ) ];
	}

	/** phrases() result from Tokens::fill() pairs. */
	private static function found( array $list, ?array $set, string $source ) : array {
		return [ array_column( $list, 0 ), $set, $source, array_column( $list, 1 ) ];
	}

	/**
	 * Admin bar on the front end (shop managers only): which phrases this page types, and from where.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) : void {
		if ( is_admin() || ! current_user_can( Settings::cap() ) ) {
			return;
		}
		if ( ! self::$preview ) {
			// Drawn before the footer decided (themes with wp_body_open): the phrases this page would type.
			$s   = Settings::get();
			$ctx = Context::current( Context::needs_terms( $s['sets'] ) );
			[ $phrases, $set, $source ] = self::phrases( $s, $ctx, null );
			self::$preview = [ 'source' => $source, 'set' => $set, 'phrases' => $phrases, 'type' => $ctx['type'] ];
		}
		$p = self::$preview;
		$bar->add_node(
			[
				'id'    => 'mxast',
				'title' => esc_html( self::bar_title( $p['source'], $p['set'] ) ),
				'href'  => esc_url( add_query_arg( [ 'page' => 'mxast', 'tab' => 'set' === $p['source'] ? 'sets' : 'phrases' ], admin_url( 'options-general.php' ) ) ),
			]
		);
		/* translators: %s: page type key, e.g. product_cat. */
		$bar->add_node( [ 'parent' => 'mxast', 'id' => 'mxast-type', 'title' => esc_html( sprintf( __( 'Page type: %s', 'mx-autosearchtyper' ), $p['type'] ) ) ] );
		foreach ( array_slice( $p['phrases'], 0, 10 ) as $i => $phrase ) {
			$bar->add_node( [ 'parent' => 'mxast', 'id' => 'mxast-p' . $i, 'title' => '“' . esc_html( $phrase ) . '”' ] );
		}
		if ( [] === $p['phrases'] && ! in_array( $p['source'], [ 'off', 'noform' ], true ) ) {
			$bar->add_node( [ 'parent' => 'mxast', 'id' => 'mxast-none', 'title' => esc_html__( 'No phrase has a value on this page (tokens empty).', 'mx-autosearchtyper' ) ] );
		}
	}

	/** The admin bar label: where this page's phrases come from. */
	private static function bar_title( string $source, ?array $set ) : string {
		$labels = [
			/* translators: %s: phrase set name. */
			'set'     => sprintf( __( 'set "%s"', 'mx-autosearchtyper' ), $set['title'] ?? '' ),
			'phrases' => __( 'general phrases', 'mx-autosearchtyper' ),
			'empty'   => __( 'phrases after a search without results', 'mx-autosearchtyper' ),
			'starter' => __( 'starter phrases (none written yet)', 'mx-autosearchtyper' ),
			'off'     => __( 'not on this page type', 'mx-autosearchtyper' ),
			'noform'  => __( 'no search form found on this page', 'mx-autosearchtyper' ),
		];
		/* translators: %s: where the phrases come from, e.g. set "Shoes". */
		return sprintf( __( 'Search phrases: %s', 'mx-autosearchtyper' ), $labels[ $source ] ?? '' );
	}
}
