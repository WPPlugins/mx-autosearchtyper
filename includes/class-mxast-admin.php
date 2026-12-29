<?php
/**
 * Settings screen: Settings > AutoSearchTyper (the plugin also works without WooCommerce).
 * Saving goes through options.php (Settings API): capability, nonce and Settings::sanitize_input().
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

require_once MXAST_DIR . 'includes/class-mxast-transfer.php';
require_once MXAST_DIR . 'includes/class-mxast-reports.php';

final class Admin {

	const PAGE = 'mxast';

	public static function boot() : void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 60 );
		add_action( 'admin_init', [ __CLASS__, 'register' ] );
		add_action( 'admin_init', [ Settings::class, 'install_examples' ] );
		add_filter( 'option_page_capability_' . self::PAGE, [ __CLASS__, 'cap' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ], 20 ); // After WooCommerce registers selectWoo.
		add_action( 'admin_post_mxast_export', [ __CLASS__, 'export' ] );
		add_action( 'admin_post_mxast_import', [ __CLASS__, 'import' ] );
		add_action( 'admin_post_mxast_delete', [ __CLASS__, 'delete' ] );
		add_action( 'admin_post_mxast_add_phrase', [ __CLASS__, 'add_phrase' ] );
		add_action( 'admin_post_mxast_top_search', [ __CLASS__, 'top_search' ] );
		add_action( 'wp_ajax_mxast_options', [ __CLASS__, 'search_options' ] );
		add_action( 'update_option_' . Settings::OPTION, [ __CLASS__, 'warn_unknown_tokens' ], 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MXAST_FILE ), [ __CLASS__, 'action_links' ] );
	}

	public static function cap() : string {
		return Settings::cap();
	}

	/** The Searches report, where searches are approved for {{top_search}}. */
	private static function searches_url() : string {
		return add_query_arg( 'report', 'searches', self::url( 'analytics' ) ) . '#mxast-reports';
	}

	public static function url( string $tab = '' ) : string {
		return add_query_arg( array_filter( [ 'page' => self::PAGE, 'tab' => $tab ] ), admin_url( 'options-general.php' ) );
	}

	/** Settings > AutoSearchTyper: the plugin also works without WooCommerce. */
	public static function menu() : void {
		$title = __( 'AutoSearchTyper', 'mx-autosearchtyper' );
		add_options_page( $title, $title, self::cap(), self::PAGE, [ __CLASS__, 'render' ] );
	}

	public static function register() : void {
		register_setting(
			self::PAGE,
			Settings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ Settings::class, 'sanitize_input' ],
				'show_in_rest'      => false,
			]
		);
	}

	public static function action_links( array $links ) : array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'mx-autosearchtyper' ) . '</a>' );
		return $links;
	}

	public static function assets( string $hook ) : void {
		if ( ! str_ends_with( $hook, '_page_' . self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'mxast-admin', MXAST_URL . 'assets/css/admin.css', [], MXAST_VERSION );
		wp_enqueue_script( 'mxast', MXAST_URL . 'assets/js/mxast.js', [], MXAST_VERSION, [ 'strategy' => 'defer' ] );
		$deps = [ 'mxast' ];
		// WooCommerce's searchable select (as for upsells on a product) for categories, tags, brands and pages.
		if ( self::select_woo() ) {
			$deps[] = 'selectWoo';
			wp_enqueue_style( 'mxast-select2', plugins_url( 'assets/css/select2.css', WC_PLUGIN_FILE ), [], defined( 'WC_VERSION' ) ? WC_VERSION : null );
		}
		wp_enqueue_script( 'mxast-admin', MXAST_URL . 'assets/js/admin.js', $deps, MXAST_VERSION, [ 'strategy' => 'defer' ] );
		wp_add_inline_script( 'mxast-admin', 'window.mxastTokens=' . wp_json_encode( self::tokens() ) . ';', 'before' ); // Suggested while typing {{.
	}

	/** Sections of the settings page: [ label, description, icon ]. */
	private static function tabs() : array {
		return [
			'phrases'   => [ __( 'Phrases', 'mx-autosearchtyper' ), __( 'What the search field types, also after no results', 'mx-autosearchtyper' ), 'type' ],
			'sets'      => [ __( 'Phrase sets', 'mx-autosearchtyper' ), __( 'Phrases per page, category, brand and language', 'mx-autosearchtyper' ), 'layers' ],
			'animation' => [ __( 'Animation', 'mx-autosearchtyper' ), __( 'Speed, rounds, cursor and accepting a phrase', 'mx-autosearchtyper' ), 'keyboard' ],
			'field'     => [ __( 'Search field', 'mx-autosearchtyper' ), __( 'Which field, on mobile, and where it loads', 'mx-autosearchtyper' ), 'search' ],
			'analytics' => [ __( 'Statistics', 'mx-autosearchtyper' ), __( 'Searches, phrases and Google Analytics', 'mx-autosearchtyper' ), 'chart' ],
			'tools'     => [ __( 'Import and export', 'mx-autosearchtyper' ), __( 'Phrases and sets as a JSON file', 'mx-autosearchtyper' ), 'transfer' ],
		];
	}

	/** Lucide icons (ISC licence, https://lucide.dev), drawn inline. */
	private static function icon( string $name, string $class = '' ) : string {
		$paths = [
			'type'     => '<polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/>',
			'layers'   => '<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
			'keyboard' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="M6 8h.01"/><path d="M10 8h.01"/><path d="M14 8h.01"/><path d="M18 8h.01"/><path d="M8 12h.01"/><path d="M12 12h.01"/><path d="M16 12h.01"/><path d="M7 16h10"/>',
			'search'   => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
			'chart'    => '<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
			'transfer' => '<path d="m21 16-4 4-4-4"/><path d="M17 20V4"/><path d="m3 8 4-4 4 4"/><path d="M7 4v16"/>',
			'chevron'  => '<path d="m9 18 6-6-6-6"/>',
			'save'     => '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/>',
			'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
			'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
			'ok'       => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
			'info'     => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
			'alert'    => '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
			'plus'     => '<path d="M5 12h14"/><path d="M12 5v14"/>',
		];
		return '<svg class="mxast-ico ' . esc_attr( $class ) . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	public static function render() : void {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- Tab choice only.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'phrases';
		$s    = Settings::get();
		$form = 'tools' !== $tab;

		echo '<div class="wrap mxast-admin"><header class="mxast-page-header">';
		printf( '<img class="mxast-header-icon" src="%s" width="56" height="56" alt="">', esc_url( MXAST_URL . 'assets/mx-badge.svg' ) );
		echo '<div class="mxast-heading-copy"><h1>' . esc_html__( 'MX AutoSearchTyper – Animated Search Placeholder', 'mx-autosearchtyper' ) . '</h1><p class="mxast-subtitle">' . esc_html__( 'Example searches typed into your search field, per page, category and language, with search statistics.', 'mx-autosearchtyper' ) . '</p></div>';
		if ( $form ) {
			echo '<div class="mxast-header-actions"><button type="submit" form="mxast-form" class="button button-primary mxast-primary-button" id="mxast-save-top">' . self::icon( 'save' ) . esc_html__( 'Save settings', 'mx-autosearchtyper' ) . '</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Icon markup is fixed.
		}
		echo '</header>';
		echo '<div class="mxast-notices"><hr class="wp-header-end">'; // WordPress prints the settings notices on Settings pages; its script moves them here.
		self::notice();
		echo '</div>';
		self::status_card( $s );

		echo '<div class="mxast-layout"><nav class="mxast-nav" aria-label="' . esc_attr__( 'Settings sections', 'mx-autosearchtyper' ) . '">';
		foreach ( $tabs as $key => [ $label, $desc, $icon ] ) {
			printf(
				'<a class="mxast-nav-item%s" href="%s"%s>%s<span class="mxast-nav-text"><span class="mxast-nav-label">%s</span><span class="mxast-nav-desc">%s</span></span>%s</a>',
				$key === $tab ? ' is-active' : '',
				esc_url( self::url( $key ) ),
				$key === $tab ? ' aria-current="page"' : '',
				self::icon( $icon ), // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed markup.
				esc_html( $label ),
				esc_html( $desc ),
				self::icon( 'chevron', 'mxast-nav-chevron' ) // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed markup.
			);
		}
		echo '</nav><div class="mxast-main">';

		if ( ! $form ) {
			self::render_tools();
		} else {
			// Statistics on: the reports first, that is what the owner comes for. Off: the switch first, and the reports
			// (with deleting) only while old records exist.
			$reports = 'analytics' === $tab && ( $s['analytics'] || Reports::any() );
			if ( $reports && $s['analytics'] ) {
				self::render_reports( $s );
			}
			echo '<form method="post" action="options.php" id="mxast-form">';
			settings_fields( self::PAGE );
			printf( '<input type="hidden" name="%s[_tab]" value="%s">', esc_attr( Settings::OPTION ), esc_attr( $tab ) );
			match ( $tab ) {
				'sets'      => self::render_sets( $s ),
				'animation' => self::fields_animation( $s ),
				'field'     => self::fields_field( $s ),
				'analytics' => self::fields_analytics( $s ),
				default     => self::fields_phrases( $s ),
			};
			printf( '<input type="hidden" name="%s[_complete]" value="1">', esc_attr( Settings::OPTION ) );
			echo '<div class="mxast-footer-actions">';
			submit_button( __( 'Save settings', 'mx-autosearchtyper' ), 'primary mxast-primary-button', 'submit', false );
			echo '</div></form>';
			if ( $reports && ! $s['analytics'] ) {
				self::render_reports( $s );
			}
			if ( $reports ) {
				self::render_delete( $s );
			}
		}
		echo '</div></div></div>';
	}

	/** What the shop shows now, at a glance. */
	private static function status_card( array $s ) : void {
		$phrases = count( $s['phrases'] );
		$sets    = count( $s['sets'] );
		$items   = [];
		if ( 0 === $phrases && 0 === $sets ) {
			$items[] = [ 'alert', __( 'You have not written phrases yet: the shop shows starter phrases made from its largest categories and best sellers.', 'mx-autosearchtyper' ) ];
		} else {
			/* translators: 1: number of phrases, 2: number of phrase sets. */
			$items[] = [ 'ok', sprintf( __( 'Phrases: %1$s; phrase sets: %2$s.', 'mx-autosearchtyper' ), number_format_i18n( $phrases ), number_format_i18n( $sets ) ) ];
		}
		$items[] = 'form' === $s['load_when']
			? [ 'ok', __( 'Loads only on pages with a search form; the admin bar on each page shows what it types there.', 'mx-autosearchtyper' ) ]
			: [ 'info', __( 'Loads on every page (option "Always").', 'mx-autosearchtyper' ) ];
		$items[] = $s['analytics']
			/* translators: %s: number of days. */
			? [ 'ok', sprintf( __( 'Built-in statistics are on; records are kept for %s days.', 'mx-autosearchtyper' ), number_format_i18n( $s['retention'] ) ) ]
			: [ 'info', __( 'Built-in statistics are off.', 'mx-autosearchtyper' ) ];
		// {{top_search}} shows only approved searches: without them its phrases stay silent, so say where to approve.
		$all  = array_merge( $s['phrases'], $s['empty_phrases'], ...array_map( static fn ( $set ) => (array) ( $set['phrases'] ?? [] ), $s['sets'] ) );
		$uses = (bool) preg_grep( '/\{\{\s*top_search/', $all );
		if ( $uses && ! $s['analytics'] ) {
			/* translators: %s: link to the Statistics tab. */
			$items[] = [ 'info', __( 'Phrases with {{top_search}} are not shown while the built-in statistics are off: switch them on in %s.', 'mx-autosearchtyper' ), __( 'Statistics', 'mx-autosearchtyper' ), self::url( 'analytics' ) ];
		} elseif ( $uses && ! $s['top_approved'] ) {
			/* translators: %s: link to the Searches report. */
			$items[] = [ 'info', __( 'Phrases with {{top_search}} are not shown until you approve searches in %s.', 'mx-autosearchtyper' ), __( 'Statistics → Searches', 'mx-autosearchtyper' ), self::searches_url() ];
		}
		// "Only on the page types below" with none chosen: the field types on no page.
		$nowhere = 'types' === $s['load'] && ! $s['load_types'];
		if ( $nowhere ) {
			/* translators: %s: link to the Search field tab. */
			array_unshift( $items, [ 'alert', __( '"Only on the page types below" is chosen without any page type, so the field types on no page: choose page types in %s.', 'mx-autosearchtyper' ), __( 'Search field', 'mx-autosearchtyper' ), self::url( 'field' ) ] );
		}
		$attention = 'alert' === $items[0][0];

		// Closed: only the verdict takes room at the top of every tab; the details open on request.
		echo '<details class="mxast-card mxast-status-card' . ( $attention ? ' is-attention' : '' ) . '"><summary class="mxast-status-head"><h2>' . esc_html__( 'Status', 'mx-autosearchtyper' ) . '</h2>';
		printf(
			'<span class="mxast-verdict mxast-verdict--%s">%s</span><span class="mxast-status-toggle"><span class="mxast-more">%s</span><span class="mxast-less">%s</span></span></summary><ul class="mxast-status-list">',
			$attention ? 'warning' : 'success',
			esc_html( $nowhere ? __( 'Not typing on any page', 'mx-autosearchtyper' ) : ( $attention ? __( 'Working, phrases recommended', 'mx-autosearchtyper' ) : __( 'Working', 'mx-autosearchtyper' ) ) ),
			esc_html__( 'Show details', 'mx-autosearchtyper' ),
			esc_html__( 'Hide details', 'mx-autosearchtyper' )
		);
		foreach ( $items as $item ) {
			[ $icon, $text ] = $item;
			$text = isset( $item[3] ) ? sprintf( esc_html( $text ), '<a href="' . esc_url( $item[3] ) . '">' . esc_html( $item[2] ) . '</a>' ) : esc_html( $text );
			echo '<li class="mxast-status-' . esc_attr( $icon ) . '">' . self::icon( $icon ) . '<span>' . $text . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed icon markup; text escaped above.
		}
		echo '</ul></details>';
	}

	/**
	 * A card with a header (title, importance, description) and a table of setting rows until card_end().
	 *
	 * @param string $importance required|recommended|optional|advanced or '' for none.
	 */
	private static function card( string $title, string $desc = '', string $importance = '', string $id = '', bool $table = true ) : void {
		$labels = [
			'required'    => __( 'Required', 'mx-autosearchtyper' ),
			'recommended' => __( 'Recommended', 'mx-autosearchtyper' ),
			'optional'    => __( 'Optional', 'mx-autosearchtyper' ),
			'advanced'    => __( 'Advanced', 'mx-autosearchtyper' ),
		];
		printf( '<section class="mxast-card"%s><header class="mxast-card-header"><h2>%s', '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '', esc_html( $title ) );
		if ( isset( $labels[ $importance ] ) ) {
			printf( ' <span class="mxast-importance mxast-importance--%s">%s</span>', esc_attr( $importance ), esc_html( $labels[ $importance ] ) );
		}
		echo '</h2>';
		if ( '' !== $desc ) {
			echo '<p>' . esc_html( $desc ) . '</p>';
		}
		echo '</header>';
		if ( $table ) {
			echo '<table class="form-table mxast-form-table" role="presentation"><tbody>';
		} else {
			echo '<div class="mxast-card-body">';
		}
	}

	private static function card_end( bool $table = true ) : void {
		echo $table ? '</tbody></table></section>' : '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed markup.
	}

	private static function fields_phrases( array $s ) : void {
		$examples = Settings::examples();
		self::card( __( 'Which phrases a page types', 'mx-autosearchtyper' ), '', '', '', false );
		echo '<ol class="mxast-order">';
		printf( '<li><strong>%s</strong> %s</li>', esc_html__( 'Search results without results:', 'mx-autosearchtyper' ), esc_html__( 'the phrases under "After a search without results".', 'mx-autosearchtyper' ) );
		printf(
			'<li><strong>%s</strong> %s</li>',
			esc_html__( 'Pages a phrase set covers:', 'mx-autosearchtyper' ),
			esc_html__( 'that set\'s phrases, e.g. the best sellers of the category shown on category pages.', 'mx-autosearchtyper' )
		);
		printf( '<li><strong>%s</strong> %s</li>', esc_html__( 'All other pages:', 'mx-autosearchtyper' ), esc_html__( 'the general phrases.', 'mx-autosearchtyper' ) );
		/* translators: {{on_sale_1}} is a token, keep it as it is. */
		echo '</ol><p class="description">' . esc_html__( 'A phrase whose token has no value on a page (e.g. {{on_sale_1}} when nothing is on sale) is skipped there. If no phrase is left, the starter phrases are typed.', 'mx-autosearchtyper' ) . '</p>';
		self::card_end( false );

		self::card( __( 'General phrases', 'mx-autosearchtyper' ), __( 'Typed on every page that no phrase set covers, one after another, into the search field\'s placeholder (the grey hint). Nothing is written into the field itself.', 'mx-autosearchtyper' ), 'recommended' );
		/* translators: {{ }} marks a token, keep the braces. */
		$tokens_note = __( 'Tokens in {{ }} are filled in for the page shown.', 'mx-autosearchtyper' );
		self::textarea( $s, 'phrases', __( 'Phrases (one per line)', 'mx-autosearchtyper' ), $tokens_note, true, $examples['phrases'] );
		if ( [] === $s['phrases'] && [] === $s['sets'] ) {
			/* translators: %s: phrases separated by " / ". */
			echo '<tr><th></th><td><p class="mxast-callout">' . esc_html( sprintf( __( 'Until you write phrases, the shop shows these, made from its largest categories and best sellers: %s', 'mx-autosearchtyper' ), implode( ' / ', Tokens::starter() ) ) ) . '</p></td></tr>';
		}
		self::switch( $s, 'shuffle', __( 'Order', 'mx-autosearchtyper' ), __( 'Random order on every page load', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'After a search without results', 'mx-autosearchtyper' ), __( 'Typed on a search results page that found nothing, e.g. a hint to search for something broader. Empty: the phrases the page types anyway.', 'mx-autosearchtyper' ), 'optional' );
		self::textarea( $s, 'empty_phrases', __( 'Phrases (one per line)', 'mx-autosearchtyper' ), '', true, $examples['empty_phrases'] );
		self::card_end();

		self::card( __( 'Preview', 'mx-autosearchtyper' ), __( 'Follows the fields on this screen as you change them. Tokens show example values from the shop.', 'mx-autosearchtyper' ) );
		self::preview( $s );
		self::card_end();
	}

	private static function fields_animation( array $s ) : void {
		self::card( __( 'Speed and pauses', 'mx-autosearchtyper' ), __( 'Visitors who asked their system for reduced motion see one whole phrase that stays, without typing.', 'mx-autosearchtyper' ) );
		self::number( $s, 'typing_speed', __( 'Typing', 'mx-autosearchtyper' ), __( 'ms per character', 'mx-autosearchtyper' ) );
		self::number( $s, 'deleting_speed', __( 'Deleting', 'mx-autosearchtyper' ), __( 'ms per character', 'mx-autosearchtyper' ) );
		self::number( $s, 'pause_delay', __( 'Pause on a typed phrase', 'mx-autosearchtyper' ), __( 'ms', 'mx-autosearchtyper' ) );
		self::number( $s, 'start_delay', __( 'Start after', 'mx-autosearchtyper' ), __( 'ms after the page loads', 'mx-autosearchtyper' ) );
		self::number( $s, 'loop_delay', __( 'Pause between rounds', 'mx-autosearchtyper' ), __( 'ms', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'Repetition', 'mx-autosearchtyper' ), __( 'How many times a visitor sees all phrases; the count is kept in their browser.', 'mx-autosearchtyper' ), 'optional' );
		self::select(
			$s,
			'repeat',
			__( 'Rounds', 'mx-autosearchtyper' ),
			[
				0 => __( 'Endless', 'mx-autosearchtyper' ),
				1 => __( 'Once', 'mx-autosearchtyper' ),
				2 => __( '2 times', 'mx-autosearchtyper' ),
				3 => __( '3 times', 'mx-autosearchtyper' ),
				5 => __( '5 times', 'mx-autosearchtyper' ),
			]
		);
		self::select(
			$s,
			'reset_mode',
			__( 'Count again', 'mx-autosearchtyper' ),
			[
				'none'  => __( 'Never', 'mx-autosearchtyper' ),
				'daily' => __( 'Every new day', 'mx-autosearchtyper' ),
				'save'  => __( 'After settings are saved', 'mx-autosearchtyper' ),
			]
		);
		self::card_end();

		self::card( __( 'Cursor and behaviour', 'mx-autosearchtyper' ) );
		self::select(
			$s,
			'cursor',
			__( 'Cursor', 'mx-autosearchtyper' ),
			[
				'bar'       => __( 'Bar ( | )', 'mx-autosearchtyper' ),
				'block'     => __( 'Block ( █ )', 'mx-autosearchtyper' ),
				'underline' => __( 'Underline ( _ )', 'mx-autosearchtyper' ),
				'none'      => __( 'None', 'mx-autosearchtyper' ),
			]
		);
		self::select(
			$s,
			'text_size',
			__( 'Text size', 'mx-autosearchtyper' ),
			[
				'theme' => __( 'As the theme sets it', 'mx-autosearchtyper' ),
				'90'    => __( 'Smaller (90 %)', 'mx-autosearchtyper' ),
				'80'    => __( 'Small (80 %)', 'mx-autosearchtyper' ),
			],
			__( 'Only the typed phrases; what a visitor types keeps the theme\'s size.', 'mx-autosearchtyper' )
		);
		self::switch( $s, 'blink', __( 'Blinking', 'mx-autosearchtyper' ), __( 'Cursor blinks while a phrase is shown', 'mx-autosearchtyper' ) );
		self::switch( $s, 'pause_on_hover', __( 'Mouse over the field', 'mx-autosearchtyper' ), __( 'Pause typing', 'mx-autosearchtyper' ) );
		self::text( $s, 'custom_class', __( 'CSS class while typing', 'mx-autosearchtyper' ), __( 'Added to the field while phrases are typed, for your own styling.', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'Accept a phrase', 'mx-autosearchtyper' ), __( 'An accepted phrase is counted as a "phrase click". Tab always moves on to the next control.', 'mx-autosearchtyper' ), 'recommended' );
		self::switch(
			$s,
			'accept',
			__( 'Suggestion', 'mx-autosearchtyper' ),
			/* translators: {{best_seller_1}} is a token, keep it as it is. */
			__( 'In the focused empty field the phrase stays as a suggestion; Enter, → or a second click or tap writes it into the field. A phrase with a token offers only its value (“Bestseller: {{best_seller_1}}” → the product name); a phrase ending in … or ? is only shown.', 'mx-autosearchtyper' )
		);
		self::switch( $s, 'accept_submit', __( 'After accepting', 'mx-autosearchtyper' ), __( 'Search at once', 'mx-autosearchtyper' ) );
		self::switch( $s, 'accept_live', __( 'Live search', 'mx-autosearchtyper' ), __( 'With FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search or Ajax Search Lite: open their suggestions instead of the results page', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'Preview', 'mx-autosearchtyper' ), __( 'Follows the fields on this screen as you change them. Tokens show example values from the shop.', 'mx-autosearchtyper' ) );
		self::preview( $s );
		self::card_end();
	}

	private static function fields_field( array $s ) : void {
		self::card( __( 'Search field', 'mx-autosearchtyper' ), __( 'Empty: the first visible search field on the page. Most themes need nothing here. Several selectors, separated by commas: the first visible field is used, so one setting covers desktop and mobile.', 'mx-autosearchtyper' ) );
		self::text( $s, 'selector', __( 'CSS selector', 'mx-autosearchtyper' ), '', 'input[type="search"], input[name="s"]' );
		$presets = '<select id="mxast-preset"><option value="">' . esc_html__( 'Choose…', 'mx-autosearchtyper' ) . '</option>';
		foreach ( self::presets() as $label => $sel ) {
			$presets .= sprintf( '<option value="%s">%s</option>', esc_attr( $sel ), esc_html( $label . ' — ' . $sel ) );
		}
		self::row( __( 'Known themes and plugins', 'mx-autosearchtyper' ), 'mxast-preset', $presets . '</select>', __( 'Fills in the selector above (save afterwards).', 'mx-autosearchtyper' ) );
		printf(
			'<tr><th scope="row">%s</th><td><button type="button" class="button mxast-button" id="mxast-detect" data-home="%s" data-all="%s" data-one="%s" data-none="%s">%s%s</button><div id="mxast-detect-result" aria-live="polite"></div><p class="description">%s</p></td></tr>',
			esc_html__( 'Find the field', 'mx-autosearchtyper' ),
			esc_url( home_url( '/' ) ),
			esc_attr__( 'Use the fields found', 'mx-autosearchtyper' ),
			esc_attr__( 'Only this one', 'mx-autosearchtyper' ),
			esc_attr__( 'No search field found on the home page.', 'mx-autosearchtyper' ),
			self::icon( 'search' ), // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed markup.
			esc_html__( 'Search the home page for search fields', 'mx-autosearchtyper' ),
			esc_html__( 'Your browser loads the home page and lists the search fields in it. "Use the fields found" writes them all into the selector: each page types into the one a visitor sees, so a separate desktop and mobile search both work. Save afterwards.', 'mx-autosearchtyper' )
		);
		self::card_end();

		self::card( __( 'Mobile', 'mx-autosearchtyper' ), '', 'optional' );
		self::number( $s, 'mobile_width', __( 'Mobile below', 'mx-autosearchtyper' ), __( 'px screen width', 'mx-autosearchtyper' ) );
		self::switch( $s, 'disable_mobile', __( 'On mobile', 'mx-autosearchtyper' ), __( 'Do not animate below this width', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'Where it loads', 'mx-autosearchtyper' ), __( 'Search forms are recognised from WordPress, WooCommerce, the search blocks, FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search, Ajax Search Lite and Woodmart. If the animation does not appear, the admin bar on that page says "no search form found": then choose Always.', 'mx-autosearchtyper' ) );
		self::select(
			$s,
			'load_when',
			__( 'Load the script', 'mx-autosearchtyper' ),
			[
				'form'   => __( 'Only on pages with a search form (recommended)', 'mx-autosearchtyper' ),
				'always' => __( 'Always (theme adds its search field without WordPress)', 'mx-autosearchtyper' ),
			]
		);
		self::select(
			$s,
			'load',
			__( 'Where', 'mx-autosearchtyper' ),
			[
				'all'   => __( 'On every page', 'mx-autosearchtyper' ),
				'types' => __( 'Only on the page types below', 'mx-autosearchtyper' ),
			]
		);
		echo '<tr class="mxast-load-types"><th scope="row">' . esc_html__( 'Page types', 'mx-autosearchtyper' ) . '</th><td>';
		self::page_type_boxes( Settings::OPTION . '[load_types][]', $s['load_types'] );
		echo '</td></tr>';
		self::card_end();
	}

	private static function fields_analytics( array $s ) : void {
		self::card( __( 'Built-in statistics', 'mx-autosearchtyper' ), __( 'No cookies, IP addresses or user accounts are recorded. A search containing an e-mail address is recorded without its text. Suggested privacy policy text: Settings > Privacy.', 'mx-autosearchtyper' ), 'recommended' );
		self::switch( $s, 'analytics', __( 'Recording', 'mx-autosearchtyper' ), __( 'Record searches, focus on the field and used phrases in this site\'s database', 'mx-autosearchtyper' ) );
		self::number( $s, 'retention', __( 'Keep records', 'mx-autosearchtyper' ), __( 'days, then they are deleted automatically', 'mx-autosearchtyper' ) );
		self::switch( $s, 'keep_data', __( 'When the plugin is deleted', 'mx-autosearchtyper' ), __( 'Keep settings and statistics', 'mx-autosearchtyper' ) );
		self::card_end();

		// Shown while recording is on (admin.js).
		self::card( __( 'Not recorded', 'mx-autosearchtyper' ), __( 'Searches and events left out of the statistics, so that they show what customers look for.', 'mx-autosearchtyper' ), '', 'mxast-not-recorded' );
		$roles = '';
		// The shop's staff (can edit content or run the shop) first, most powers first; then the others as WordPress lists them.
		$names  = wp_roles()->get_names();
		$powers = [];
		foreach ( wp_roles()->role_objects as $role => $object ) {
			if ( $object->has_cap( 'edit_posts' ) || $object->has_cap( 'manage_woocommerce' ) ) {
				$powers[ $role ] = count( array_filter( $object->capabilities ) );
			}
		}
		arsort( $powers );
		foreach ( array_replace( array_intersect_key( $powers, $names ), $names ) as $role => $name ) {
			$roles .= sprintf(
				'<span class="mxast-switch-row"><label class="mxast-switch"><input type="checkbox" id="mxast-role-%1$s" name="%2$s[]" value="%1$s"%3$s aria-labelledby="mxast-role-%1$s-text"><span class="mxast-switch-track" aria-hidden="true"></span></label><span class="mxast-switch-text" id="mxast-role-%1$s-text">%4$s</span></span>',
				esc_attr( $role ),
				esc_attr( self::name( 'skip_roles' ) ),
				checked( in_array( $role, $s['skip_roles'], true ), true, false ),
				esc_html( translate_user_role( $name ) )
			);
		}
		self::row( __( 'User roles', 'mx-autosearchtyper' ), '', '<fieldset class="mxast-roles"><legend class="screen-reader-text">' . esc_html__( 'User roles', 'mx-autosearchtyper' ) . '</legend>' . $roles . '</fieldset>', __( 'Searches by logged-in users with these roles: the shop\'s own people testing the search.', 'mx-autosearchtyper' ) );
		self::switch( $s, 'skip_bots', __( 'Bots', 'mx-autosearchtyper' ), __( 'Crawlers such as Googlebot, link previews, monitoring tools and scripts', 'mx-autosearchtyper' ), __( 'Recognised by the name their browser gives; a bot that presents itself as an ordinary browser is not recognised.', 'mx-autosearchtyper' ) );
		self::switch( $s, 'skip_junk', __( 'Junk searches', 'mx-autosearchtyper' ), __( 'Searches with a link or HTML, or longer than 100 characters', 'mx-autosearchtyper' ), __( 'Almost always spam or probes. Switch this off if customers search for web addresses.', 'mx-autosearchtyper' ) );
		self::number( $s, 'min_chars', __( 'Shortest search', 'mx-autosearchtyper' ), __( 'characters; shorter searches are not recorded (0: all)', 'mx-autosearchtyper' ) );
		self::text( $s, 'blocked_words', __( 'Blocked words', 'mx-autosearchtyper' ), __( 'Searches containing one of these words are not recorded, so they never reach the reports or {{top_search}}. Separate them with commas.', 'mx-autosearchtyper' ) );
		self::card_end();

		self::card( __( 'Google Analytics 4 / Tag Manager', 'mx-autosearchtyper' ), __( 'Only when the site already loads gtag.js or Google Tag Manager; parameters phrase, set and language.', 'mx-autosearchtyper' ), 'optional' );
		self::switch( $s, 'send_ga', __( 'Events', 'mx-autosearchtyper' ), __( 'Send events ast_focus, ast_submit, ast_phrase_click and ast_zero_results', 'mx-autosearchtyper' ) );
		self::card_end();
	}

	private static function render_sets( array $s ) : void {
		// Only the examples not in the list yet (by name): the button never adds a set twice, also after saving.
		$names    = array_map( [ Tokens::class, 'lower' ], array_column( $s['sets'], 'title' ) );
		$examples = array_values( array_filter( Settings::examples()['sets'], static fn ( $e ) => ! in_array( Tokens::lower( $e['title'] ), $names, true ) ) );
		self::card( __( 'Phrase sets', 'mx-autosearchtyper' ), __( 'Different phrases on chosen pages: on category pages e.g. the best sellers of that category, on brand pages the brand, on pages in another language phrases in that language. On the pages a set covers, its phrases replace the general phrases.', 'mx-autosearchtyper' ), 'optional', '', false );
		echo '<ul class="mxast-rules-help"><li>' . esc_html__( 'All filled-in conditions must match; within one condition, any of the chosen values.', 'mx-autosearchtyper' ) . '</li><li>' . esc_html__( 'A category also covers its subcategories and their products.', 'mx-autosearchtyper' ) . '</li><li>' . esc_html__( 'When several sets match, the higher priority wins; on a tie, the one higher in the list.', 'mx-autosearchtyper' ) . '</li></ul>';
		printf(
			'<div id="mxast-sets" data-where="%s" data-everywhere="%s" data-kept="%s" data-untitled="%s" data-nonce="%s">',
			/* translators: %s: page types, categories, pages or languages a phrase set applies to. */
			esc_attr__( 'Applies to: %s', 'mx-autosearchtyper' ),
			esc_attr__( 'all pages', 'mx-autosearchtyper' ), esc_attr__( 'conditions not available now', 'mx-autosearchtyper' ), esc_attr__( 'New phrase set', 'mx-autosearchtyper' ), esc_attr( wp_create_nonce( 'mxast_options' ) ) );
		foreach ( $s['sets'] as $i => $set ) {
			self::set_box( (string) $i, $set, false );
		}
		echo '</div><template id="mxast-set-template">';
		self::set_box( '__i__', null );
		echo '</template>';
		foreach ( $examples as $example ) {
			echo '<template class="mxast-example-set">';
			self::set_box( '__i__', $example, false );
			echo '</template>';
		}
		echo '<p class="mxast-empty-sets"' . ( $s['sets'] ? ' hidden' : '' ) . '>' . esc_html__( 'No phrase sets yet: the general phrases are typed everywhere.', 'mx-autosearchtyper' ) . '</p>';
		echo '<p class="mxast-set-actions"><button type="button" class="button mxast-button" id="mxast-add-set">' . self::icon( 'plus' ) . esc_html__( 'Add phrase set', 'mx-autosearchtyper' ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed icon markup.
		echo '<button type="button" class="button mxast-button" id="mxast-add-examples"' . ( $examples ? '' : ' disabled' ) . '>' . self::icon( 'layers' ) . esc_html__( 'Add example sets', 'mx-autosearchtyper' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed icon markup.
		echo '<p class="description">' . esc_html(
			$examples
				/* translators: %s: names of the example sets, separated by commas. */
				? sprintf( __( 'Example sets (%s) use tokens, so they fit any shop. They are added to the list; save to keep them.', 'mx-autosearchtyper' ), implode( ', ', array_column( $examples, 'title' ) ) )
				: __( 'All example sets are in the list already.', 'mx-autosearchtyper' )
		) . '</p>';
		self::card_end( false );
	}

	/**
	 * One phrase set, collapsible: the summary shows its name and where it applies (filled in by admin.js), the body
	 * the name, priority, phrases and conditions. Saved sets start closed, new ones open.
	 */
	private static function set_box( string $i, ?array $set, bool $open = true ) : void {
		$name  = Settings::OPTION . '[sets][' . $i . ']';
		$id    = 'mxast-set-' . $i;
		$rules = $set['rules'] ?? [];
		printf( '<details class="mxast-set"%s><summary class="mxast-set-summary">', $open ? ' open' : '' );
		printf( '<span class="mxast-set-title">%s</span><span class="mxast-set-where"></span></summary><div class="mxast-set-body">', esc_html( '' !== ( $set['title'] ?? '' ) ? $set['title'] : __( 'New phrase set', 'mx-autosearchtyper' ) ) );
		printf( '<input type="hidden" name="%s[id]" value="%s">', esc_attr( $name ), esc_attr( $set['id'] ?? '' ) );
		echo '<div class="mxast-set-head">';
		printf( '<p class="mxast-set-name"><label for="%1$s-title">%2$s</label><input type="text" id="%1$s-title" name="%3$s[title]" value="%4$s" maxlength="80"></p>', esc_attr( $id ), esc_html__( 'Name', 'mx-autosearchtyper' ), esc_attr( $name ), esc_attr( $set['title'] ?? '' ) );
		printf( '<p class="mxast-set-priority"><label for="%1$s-priority">%2$s</label><input type="number" id="%1$s-priority" name="%3$s[priority]" value="%4$d" min="-100" max="100" aria-describedby="%1$s-priority-help"></p>', esc_attr( $id ), esc_html__( 'Priority', 'mx-autosearchtyper' ), esc_attr( $name ), (int) ( $set['priority'] ?? 0 ) );
		echo '</div>';
		printf( '<p class="description mxast-set-priority-help" id="%s-priority-help">%s</p>', esc_attr( $id ), esc_html__( 'Priority: when several sets apply to a page, the one with the higher number is used (10 before 0); on a tie, the one higher in the list.', 'mx-autosearchtyper' ) );
		printf( '<p class="mxast-set-phrases"><label for="%1$s-phrases">%2$s</label><textarea id="%1$s-phrases" name="%3$s[phrases]" rows="4">%4$s</textarea></p>', esc_attr( $id ), esc_html__( 'Phrases (one per line)', 'mx-autosearchtyper' ), esc_attr( $name ), esc_textarea( implode( "\n", $set['phrases'] ?? [] ) ) );
		echo self::token_help(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built escaped.
		echo '<div class="mxast-set-where-box"><p class="mxast-rule-label">' . esc_html__( 'Where it applies', 'mx-autosearchtyper' ) . '</p>';
		$kept = self::page_type_boxes( $name . '[rules][page_types][]', $rules['page_types'] ?? [] );
		echo '<div class="mxast-rules">';
		$labels = [
			'product_cat'   => __( 'Product categories', 'mx-autosearchtyper' ),
			'product_tag'   => __( 'Product tags', 'mx-autosearchtyper' ),
			'product_brand' => __( 'Brands', 'mx-autosearchtyper' ),
		];
		// With WooCommerce's searchable select only the chosen values are in the page and the rest are searched on the
		// server: a big shop has thousands of tags, and a value missing from a list would be lost on saving.
		$remote = self::select_woo();
		foreach ( $labels as $tax => $label ) {
			$chosen  = $rules[ $tax ] ?? [];
			$options = [];
			if ( taxonomy_exists( $tax ) ) {
				$options = $remote ? self::labels( $tax, $chosen ) : self::term_options( $tax );
				self::multi( $id . '-' . $tax, $name . '[rules][' . $tax . '][]', $label, $options, $chosen, $remote ? $tax : '' );
			}
			$kept += self::keep( $name . '[rules][' . $tax . '][]', $chosen, $options );
		}
		$pages   = $rules['pages'] ?? [];
		$options = $remote ? self::labels( 'page', $pages ) : self::page_options();
		self::multi( $id . '-pages', $name . '[rules][pages][]', __( 'Pages', 'mx-autosearchtyper' ), $options, $pages, $remote ? 'page' : '' );
		$kept += self::keep( $name . '[rules][pages][]', $pages, $options );
		$langs = Context::languages();
		if ( $langs ) {
			self::multi( $id . '-languages', $name . '[rules][languages][]', __( 'Languages', 'mx-autosearchtyper' ), $langs, $rules['languages'] ?? [] );
		}
		$kept += self::keep( $name . '[rules][languages][]', $rules['languages'] ?? [], $langs );
		echo '</div>';
		if ( $kept ) {
			/* translators: %d: number of conditions. */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d condition is kept that cannot be shown now (deleted, or WooCommerce or the language plugin is off): the set stays as narrow as it was.', '%d conditions are kept that cannot be shown now (deleted, or WooCommerce or the language plugin is off): the set stays as narrow as it was.', $kept, 'mx-autosearchtyper' ), $kept ) ) . '</p>';
		}
		echo '</div>';
		echo '<p class="mxast-set-foot"><button type="button" class="button-link mxast-remove-set">' . esc_html__( 'Remove set', 'mx-autosearchtyper' ) . '</button></p>';
		echo '</div></details>';
	}

	/**
	 * Values a set or the loading rule has that the form cannot show (a deleted term or page, WooCommerce or the
	 * language plugin off): kept as hidden fields, so saving never leaves a set without a condition, which would make
	 * it apply everywhere. Returns how many.
	 */
	private static function keep( string $name, array $chosen, array $shown ) : int {
		$gone = array_diff( array_map( 'strval', $chosen ), array_map( 'strval', array_keys( $shown ) ) );
		foreach ( $gone as $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		return count( $gone );
	}

	/** Page type checkboxes; returns how many checked types are kept hidden (see keep()). */
	private static function page_type_boxes( string $name, array $checked ) : int {
		$labels = [
			'front'         => __( 'Front page', 'mx-autosearchtyper' ),
			'shop'          => __( 'Shop', 'mx-autosearchtyper' ),
			'product'       => __( 'Product', 'mx-autosearchtyper' ),
			'product_cat'   => __( 'Product category', 'mx-autosearchtyper' ),
			'product_tag'   => __( 'Product tag', 'mx-autosearchtyper' ),
			'product_brand' => __( 'Brand', 'mx-autosearchtyper' ),
			'search'        => __( 'Search results', 'mx-autosearchtyper' ),
			'blog'          => __( 'Blog', 'mx-autosearchtyper' ),
			'post'          => __( 'Post', 'mx-autosearchtyper' ),
			'page'          => __( 'Page', 'mx-autosearchtyper' ),
			'archive'       => __( 'Other archive', 'mx-autosearchtyper' ),
			'404'           => __( 'Page not found', 'mx-autosearchtyper' ),
		];
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			unset( $labels['shop'], $labels['product'], $labels['product_cat'], $labels['product_tag'] );
		}
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			unset( $labels['product_brand'] );
		}
		echo '<fieldset class="mxast-chips"><legend class="screen-reader-text">' . esc_html__( 'Page types', 'mx-autosearchtyper' ) . '</legend>';
		foreach ( $labels as $type => $label ) {
			printf( '<label class="mxast-chip"><input type="checkbox" name="%s" value="%s"%s><span>%s</span></label>', esc_attr( $name ), esc_attr( $type ), checked( in_array( $type, $checked, true ), true, false ), esc_html( $label ) );
		}
		$kept = self::keep( $name, $checked, $labels );
		echo '</fieldset>';
		return $kept;
	}
	private static function multi( string $id, string $name, string $label, array $options, array $selected, string $source = '' ) : void {
		if ( ! $options && '' === $source ) {
			return;
		}
		printf( '<div><label class="mxast-rule-label" for="%1$s">%2$s</label><select multiple size="%3$s" id="%1$s" name="%4$s" data-placeholder="%5$s" data-source="%6$s">', esc_attr( $id ), esc_html( $label ), esc_attr( (string) max( 1, min( 6, count( $options ) ) ) ), esc_attr( $name ), esc_attr__( 'Any (type to search)', 'mx-autosearchtyper' ), esc_attr( $source ) );
		foreach ( $options as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( in_array( $value, $selected, true ), true, false ), esc_html( $text ) );
		}
		echo '</select></div>';
	}

	/** Terms as "Parent › Child" labels, keyed by ID. */
	private static function term_options( string $tax ) : array {
		static $cache = [];
		if ( isset( $cache[ $tax ] ) ) {
			return $cache[ $tax ];
		}
		$terms = get_terms( [ 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 2000 ] );
		$byid  = [];
		foreach ( is_array( $terms ) ? $terms : [] as $t ) {
			$byid[ $t->term_id ] = $t;
		}
		$out = [];
		foreach ( $byid as $id => $t ) {
			$path = [ $t->name ];
			for ( $p = $t->parent, $n = 0; $p && isset( $byid[ $p ] ) && $n < 10; $p = $byid[ $p ]->parent, $n++ ) {
				array_unshift( $path, $byid[ $p ]->name );
			}
			$out[ $id ] = implode( ' › ', $path );
		}
		asort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $cache[ $tax ] = $out;
	}

	private static function page_options() : array {
		static $out = null;
		if ( null === $out ) {
			$out = [];
			foreach ( get_pages( [ 'number' => 1000 ] ) ?: [] as $page ) {
				$out[ $page->ID ] = $page->post_title ?: '#' . $page->ID;
			}
		}
		return $out;
	}

	/** Whether WooCommerce's searchable select is there (WooCommerce active). */
	private static function select_woo() : bool {
		return wp_script_is( 'selectWoo', 'registered' ) && defined( 'WC_PLUGIN_FILE' );
	}

	/** Labels of chosen terms ("Parent › Child") or pages, keyed by ID. */
	private static function labels( string $source, array $ids ) : array {
		$out = [];
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( 'page' === $source ) {
				$title      = get_the_title( $id );
				$out[ $id ] = '' !== $title ? $title : '#' . $id;
				continue;
			}
			$term = get_term( $id, $source );
			if ( $term instanceof \WP_Term ) {
				$path = array_map( static fn ( $a ) => get_term( $a, $source )->name ?? '', array_reverse( get_ancestors( $id, $source, 'taxonomy' ) ) );
				$out[ $id ] = implode( ' › ', array_merge( array_filter( $path ), [ $term->name ] ) );
			}
		}
		return $out;
	}

	/** Search for the searchable selects: 30 terms or pages whose name holds what was typed. */
	public static function search_options() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'mxast_options', 'nonce' );
		$source = sanitize_key( wp_unslash( $_GET['source'] ?? '' ) );
		$q      = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
		if ( 'page' === $source ) {
			$ids = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 's' => $q, 'posts_per_page' => 30, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ] );
		} elseif ( in_array( $source, Settings::TAXONOMIES, true ) && taxonomy_exists( $source ) ) {
			$ids = get_terms( [ 'taxonomy' => $source, 'hide_empty' => false, 'search' => $q, 'number' => 30, 'fields' => 'ids', 'orderby' => 'name' ] );
		} else {
			wp_send_json_error( null, 400 );
		}
		$results = [];
		foreach ( self::labels( $source, is_array( $ids ) ? $ids : [] ) as $id => $text ) {
			$results[] = [ 'id' => $id, 'text' => $text ];
		}
		wp_send_json_success( $results );
	}


	private static function render_tools() : void {
		self::card( __( 'Export', 'mx-autosearchtyper' ), __( 'Phrases, phrases after a search without results, and phrase sets as a JSON file. Categories, tags, brands and pages are saved by their slugs, so the file also works on another site with the same slugs.', 'mx-autosearchtyper' ), '', '', false );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mxast_export">';
		wp_nonce_field( 'mxast_export' );
		echo '<button type="submit" class="button mxast-button">' . self::icon( 'download' ) . esc_html__( 'Download JSON', 'mx-autosearchtyper' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed icon markup.
		self::card_end( false );

		self::card( __( 'Import', 'mx-autosearchtyper' ), __( 'Replaces the phrases and all phrase sets with the content of the file. Other settings stay as they are.', 'mx-autosearchtyper' ), '', '', false );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxast-import"><input type="hidden" name="action" value="mxast_import">';
		wp_nonce_field( 'mxast_import' );
		printf(
			'<div class="mxast-dropzone"><input type="file" id="mxast-import-file" name="mxast_file" accept=".json,application/json" data-max="%d" class="mxast-dropzone-input" aria-describedby="mxast-import-hint"><label for="mxast-import-file" class="mxast-dropzone-label">%s<span class="mxast-dropzone-title">%s</span><span class="mxast-dropzone-hint" id="mxast-import-hint">%s</span><span class="mxast-dropzone-file" data-none="%s" data-large="%s" aria-live="polite">%s</span></label></div>',
			(int) Transfer::max_bytes(),
			self::icon( 'upload', 'mxast-ico--lg' ), // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed markup.
			esc_html__( 'Choose a JSON file', 'mx-autosearchtyper' ),
			/* translators: %s: file size, such as 8 MB. */
			esc_html( sprintf( __( 'or drop it here · exported from AutoSearchTyper · at most %s', 'mx-autosearchtyper' ), size_format( Transfer::max_bytes() ) ) ),
			esc_attr__( 'No file chosen', 'mx-autosearchtyper' ),
			esc_attr( Transfer::too_large() ),
			esc_html__( 'No file chosen', 'mx-autosearchtyper' )
		);
		echo '<p class="mxast-import-actions"><button type="submit" class="button button-primary mxast-primary-button" id="mxast-import-submit" disabled>' . self::icon( 'upload' ) . esc_html__( 'Import', 'mx-autosearchtyper' ) . '</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed icon markup.
		self::card_end( false );
	}

	public static function export() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mx-autosearchtyper' ), 403 );
		}
		check_admin_referer( 'mxast_export' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autosearchtyper-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Transfer::export( Settings::get() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	public static function import() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mx-autosearchtyper' ), 403 );
		}
		check_admin_referer( 'mxast_import' );
		$file = $_FILES['mxast_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only its upload path is read.
		$error = is_array( $file ) ? ( $file['error'] ?? null ) : null;
		$sent  = UPLOAD_ERR_OK === $error && is_uploaded_file( $file['tmp_name'] );
		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) || ( $sent && filesize( $file['tmp_name'] ) > Transfer::max_bytes() ) ) {
			$doc = Transfer::too_large();
		} elseif ( ! $sent ) {
			$doc = __( 'The file could not be uploaded. Try again.', 'mx-autosearchtyper' );
		} else {
			$doc = Transfer::validate( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Uploaded file.
		}
		if ( is_string( $doc ) ) {
			$notice = [ 'error', __( 'Nothing was imported.', 'mx-autosearchtyper' ) . ' ' . $doc ];
		} else {
			[ $values, $missing, $skipped ] = Transfer::to_settings( $doc );
			update_option( Settings::OPTION, array_merge( Settings::get(), $values ) );
			$count = count( $values['sets'] );
			/* translators: %d: number of phrase sets. */
			$msg = sprintf( _n( 'Imported: phrases and %d phrase set.', 'Imported: phrases and %d phrase sets.', $count, 'mx-autosearchtyper' ), $count );
			if ( $missing ) {
				/* translators: %d: number of categories, tags, brands or pages. */
				$msg .= ' ' . sprintf( _n( '%d category, tag, brand or page from the file does not exist on this site and was left out of the conditions.', '%d categories, tags, brands or pages from the file do not exist on this site and were left out of the conditions.', $missing, 'mx-autosearchtyper' ), $missing );
			}
			if ( $skipped ) {
				/* translators: %d: number of phrase sets. */
				$msg .= ' ' . sprintf( _n( '%d phrase set was not imported: none of its categories, tags, brands or pages exist on this site, and without them it would apply to every page.', '%d phrase sets were not imported: none of their categories, tags, brands or pages exist on this site, and without them they would apply to every page.', $skipped, 'mx-autosearchtyper' ), $skipped );
			}
			$notice = [ 'success', $msg ];
		}
		set_transient( 'mxast_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( 'tools' ) );
		exit;
	}

	/** The result of an import, shown once after the redirect. */
	private static function notice() : void {
		$key    = 'mxast_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
	}

	private static function row( string $label, string $for, string $field, string $desc = '' ) : void {
		printf( '<tr><th scope="row"><label for="%s">%s</label></th><td>%s', esc_attr( $for ), esc_html( $label ), $field ); // phpcs:ignore WordPress.Security.EscapeOutput -- $field is built escaped.
		if ( '' !== $desc ) {
			echo '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function name( string $key ) : string {
		return Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * A list of phrases; with $tokens the token reference opens under it. Example lines show as the placeholder, and
	 * while the field is empty a button writes them in.
	 */
	/** Tokens a phrase can use, with what each becomes (WooCommerce ones only with WooCommerce). */
	private static function tokens() : array {
		$woo  = taxonomy_exists( 'product_cat' );
		$list = $woo ? [
			'{{category_name}}' => __( 'category of the page or of the product shown', 'mx-autosearchtyper' ),
			'{{tag_name}}'      => __( 'tag of the page or of the product shown', 'mx-autosearchtyper' ),
		] : [];
		if ( taxonomy_exists( 'product_brand' ) ) {
			$list['{{brand_name}}'] = __( 'brand of the page or of the product shown', 'mx-autosearchtyper' );
		}
		if ( $woo ) {
			$list += [
				'{{product_count}}' => __( 'number of products in the category shown, else in the shop', 'mx-autosearchtyper' ),
				'{{best_seller_1}}' => __( 'best seller (1 to 5) of the category shown, else of the shop; in stock only', 'mx-autosearchtyper' ),
				'{{on_sale_1}}'     => __( 'product on sale (1 to 5), newest first; in stock only', 'mx-autosearchtyper' ),
				'{{new_product_1}}' => __( 'newest product (1 to 5); in stock only', 'mx-autosearchtyper' ),
			];
		}
		$list['{{top_search_1}}'] = __( 'most frequent search approved in the Searches report that found something in 30 days (1 to 5); only while the built-in statistics are on, otherwise the phrase is skipped', 'mx-autosearchtyper' );
		return $list;
	}

	/** The tokens on request, under a phrase list: a click writes one where the cursor is (admin.js). */
	private static function token_help() : string {
		$items = '';
		/* translators: The same words as in the {{top_search_1}} description ("approved in the Searches report"); they become a link to it. */
		$report = esc_html__( 'the Searches report', 'mx-autosearchtyper' );
		foreach ( self::tokens() as $token => $what ) {
			$what   = esc_html( $what );
			$what   = '{{top_search_1}}' === $token ? str_replace( $report, '<a href="' . esc_url( self::searches_url() ) . '">' . $report . '</a>', $what ) : $what;
			$items .= sprintf( '<li><button type="button" class="mxast-token"><code>%s</code></button> <span>%s</span></li>', esc_html( $token ), $what );
		}
		return '<details class="mxast-details mxast-tokens"><summary>' . esc_html__( 'Tokens: values filled in for the page shown', 'mx-autosearchtyper' ) . '</summary><p>'
			/* translators: {{ is what is typed to get token suggestions, keep it. */
			. esc_html__( 'Click a token to put it where the cursor is, or type {{ in the phrases for suggestions. A phrase whose token has no value on a page is not shown on it.', 'mx-autosearchtyper' )
			. '</p><ul>' . $items . '</ul></details>';
	}
	private static function textarea( array $s, string $key, string $label, string $desc, bool $tokens = false, array $examples = [] ) : void {
		$html = sprintf( '<textarea id="mxast-%s" name="%s" rows="6" class="mxast-textarea" placeholder="%s">%s</textarea>', esc_attr( $key ), esc_attr( self::name( $key ) ), esc_attr( implode( "\n", $examples ) ), esc_textarea( implode( "\n", $s[ $key ] ) ) );
		if ( '' !== $desc ) {
			$html .= '<p class="description">' . esc_html( $desc ) . '</p>';
		}
		if ( $examples && [] === $s[ $key ] ) {
			$html .= sprintf( '<p class="mxast-inline-actions"><button type="button" class="button mxast-button mxast-use-examples" data-target="mxast-%s" data-lines="%s">%s%s</button></p>', esc_attr( $key ), esc_attr( implode( "\n", $examples ) ), self::icon( 'plus' ), esc_html__( 'Use these example phrases', 'mx-autosearchtyper' ) );
		}
		if ( $tokens ) {
			$html .= self::token_help();
		}
		self::row( $label, 'mxast-' . $key, $html );
	}

	private static function number( array $s, string $key, string $label, string $unit ) : void {
		[ , $min, $max ] = Settings::INTS[ $key ];
		self::row( $label, 'mxast-' . $key, sprintf( '<span class="mxast-number"><input type="number" id="mxast-%s" name="%s" value="%d" min="%d" max="%d"> <span class="mxast-unit">%s</span></span>', esc_attr( $key ), esc_attr( self::name( $key ) ), (int) $s[ $key ], $min, $max, esc_html( $unit ) ) );
	}

	/** An on/off setting as a switch; the hidden checkbox keeps the form and the row label working. */
	private static function switch( array $s, string $key, string $label, string $text, string $desc = '' ) : void {
		self::row(
			$label,
			'mxast-' . $key,
			sprintf(
				'<span class="mxast-switch-row"><label class="mxast-switch"><input type="checkbox" id="mxast-%1$s" name="%2$s" value="1"%3$s aria-describedby="mxast-%1$s-text"><span class="mxast-switch-track" aria-hidden="true"></span></label><span class="mxast-switch-text" id="mxast-%1$s-text">%4$s</span></span>',
				esc_attr( $key ),
				esc_attr( self::name( $key ) ),
				checked( $s[ $key ], true, false ),
				esc_html( $text )
			),
			$desc
		);
	}

	private static function select( array $s, string $key, string $label, array $options, string $desc = '' ) : void {
		$html = sprintf( '<select id="mxast-%s" name="%s">', esc_attr( $key ), esc_attr( self::name( $key ) ) );
		foreach ( $options as $value => $text ) {
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( (string) $s[ $key ], (string) $value, false ), esc_html( $text ) );
		}
		self::row( $label, 'mxast-' . $key, $html . '</select>', $desc );
	}

	private static function text( array $s, string $key, string $label, string $desc, string $placeholder = '' ) : void {
		self::row( $label, 'mxast-' . $key, sprintf( '<input type="text" class="code" id="mxast-%s" name="%s" value="%s" placeholder="%s">', esc_attr( $key ), esc_attr( self::name( $key ) ), esc_attr( $s[ $key ] ), esc_attr( $placeholder ) ), $desc );
	}

	/** After saving: a phrase with an unknown token is never shown, so say which tokens are not known. */
	public static function warn_unknown_tokens( $old, $new ) : void {
		if ( ! is_array( $new ) ) {
			return;
		}
		$all = array_merge( $new['phrases'] ?? [], $new['empty_phrases'] ?? [] );
		foreach ( $new['sets'] ?? [] as $set ) {
			$all = array_merge( $all, $set['phrases'] );
		}
		$bad = Tokens::unknown( $all );
		if ( $bad ) {
			/* translators: %s: unknown tokens, e.g. {{product_name}}. */
			add_settings_error( 'mxast', 'mxast_tokens', sprintf( __( 'Saved. Phrases with these tokens are not shown, because the tokens are not known: %s', 'mx-autosearchtyper' ), esc_html( implode( ', ', $bad ) ) ), 'warning' ); // settings_errors() prints messages unescaped.
		}
	}

	private static function render_reports( array $s ) : void {
		// phpcs:ignore WordPress.Security.NonceVerification -- Read-only filters.
		$get    = wp_unslash( $_GET );
		$f      = Reports::filter( $get );
		$report = is_string( $get['report'] ?? null ) && isset( Reports::REPORTS[ $get['report'] ] ) ? $get['report'] : 'overview';
		$page   = max( 1, absint( $get['paged'] ?? 1 ) );
		$langs  = Reports::languages();
		$base   = [ 'page' => self::PAGE, 'tab' => 'analytics', 'from' => $f['from'], 'to' => $f['to'], 'lang' => $f['lang'] ];
		$url    = static fn ( array $args ) => add_query_arg( $base + $args, self::url() );

		self::card( __( 'Statistics', 'mx-autosearchtyper' ), $s['analytics'] ? '' : __( 'Built-in statistics are off: nothing new is recorded. Records already kept are shown below.', 'mx-autosearchtyper' ), '', 'mxast-reports', false );
		echo '<form method="get" action="' . esc_url( self::url() ) . '" class="mxast-filter">';
		foreach ( [ 'page' => self::PAGE, 'tab' => 'analytics', 'report' => $report ] as $k => $v ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $k ), esc_attr( $v ) );
		}
		printf( '<label>%s <input type="date" name="from" value="%s"></label> ', esc_html__( 'From', 'mx-autosearchtyper' ), esc_attr( $f['from'] ) );
		printf( '<label>%s <input type="date" name="to" value="%s"></label> ', esc_html__( 'To', 'mx-autosearchtyper' ), esc_attr( $f['to'] ) );
		if ( $langs ) {
			printf( '<label>%s <select name="lang"><option value="">%s</option>', esc_html__( 'Language', 'mx-autosearchtyper' ), esc_html__( 'All', 'mx-autosearchtyper' ) );
			foreach ( $langs as $l ) {
				printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $l ), selected( $f['lang'], $l, false ) );
			}
			echo '</select></label> ';
		}
		submit_button( __( 'Show', 'mx-autosearchtyper' ), 'secondary', '', false );
		echo '<span class="mxast-ranges">';
		foreach ( [ 7, 30, 90 ] as $days ) {
			$from = wp_date( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) );
			$to   = current_time( 'Y-m-d' );
			$on   = $from === $f['from'] && $to === $f['to'];
			/* translators: %s: number of days. */
			printf( '<a href="%s"%s>%s</a>', esc_url( add_query_arg( [ 'from' => $from, 'to' => $to, 'report' => $report ], $url( [] ) ) . '#mxast-reports' ), $on ? ' class="current" aria-current="true"' : '', esc_html( sprintf( __( 'Last %s days', 'mx-autosearchtyper' ), number_format_i18n( $days ) ) ) );
		}
		echo '</span></form>';

		$names = [
			'overview'  => __( 'Overview', 'mx-autosearchtyper' ),
			'phrases'   => __( 'Phrases', 'mx-autosearchtyper' ),
			'searches'  => __( 'Searches', 'mx-autosearchtyper' ),
			'zero'      => __( 'Without results', 'mx-autosearchtyper' ),
			'pages'     => __( 'Pages', 'mx-autosearchtyper' ),
			'languages' => __( 'Languages', 'mx-autosearchtyper' ),
		];
		if ( count( $langs ) < 2 ) {
			unset( $names['languages'] );
		}
		$links = [];
		foreach ( $names as $key => $label ) {
			$links[] = sprintf( '<li><a href="%s"%s>%s</a>', esc_url( $url( [ 'report' => $key ] ) . '#mxast-reports' ), $key === $report ? ' class="current" aria-current="page"' : '', esc_html( $label ) );
		}
		echo '<ul class="mxast-reports-nav">' . implode( '</li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Built escaped.

		if ( 'overview' === $report ) {
			$o     = Reports::overview( $f );
			$tiles = [
				[ __( 'Visitors in the search field', 'mx-autosearchtyper' ), $o['focus'], __( 'focus on the animated field', 'mx-autosearchtyper' ) ],
				[ __( 'Searches from the field', 'mx-autosearchtyper' ), $o['submit'], __( 'form sent from the animated field', 'mx-autosearchtyper' ) ],
				[ __( 'Search results pages', 'mx-autosearchtyper' ), $o['searches'], __( 'from any search form', 'mx-autosearchtyper' ) ],
				[
					__( 'Without results', 'mx-autosearchtyper' ),
					$o['zero'],
					/* translators: %s: percentage of searches. */
					$o['searches'] ? sprintf( __( '%s %% of searches', 'mx-autosearchtyper' ), number_format_i18n( 100 * $o['zero'] / $o['searches'], 1 ) ) : '',
				],
				[ __( 'Phrase clicks', 'mx-autosearchtyper' ), $o['clicks'], __( 'phrase accepted with Enter, → or a second click', 'mx-autosearchtyper' ) ],
			];
			echo '<div class="mxast-tiles">';
			foreach ( $tiles as [ $label, $n, $note ] ) {
				printf( '<div class="mxast-tile"><span class="mxast-tile-n">%s</span><span class="mxast-tile-l">%s</span><span class="mxast-tile-note">%s</span></div>', esc_html( number_format_i18n( $n ) ), esc_html( $label ), esc_html( $note ) );
			}
			echo '</div><div class="mxast-tops">';
			foreach ( [ 'searches' => __( 'Most frequent searches', 'mx-autosearchtyper' ), 'zero' => __( 'Searches without results', 'mx-autosearchtyper' ) ] as $key => $title ) {
				$top = Reports::top( $key, $f, 5 );
				printf( '<div class="mxast-top"><h3>%s</h3><ol>', esc_html( $title ) );
				foreach ( $top as $row ) {
					printf( '<li><span>%s</span><span class="num">%s</span></li>', esc_html( (string) $row['term'] ), esc_html( number_format_i18n( (int) $row['searches'] ) ) );
				}
				if ( ! $top ) {
					echo '<li class="mxast-top-empty">' . esc_html__( 'Nothing recorded in this period.', 'mx-autosearchtyper' ) . '</li>';
				}
				printf( '</ol><a href="%s">%s</a></div>', esc_url( $url( [ 'report' => $key ] ) . '#mxast-reports' ), esc_html__( 'See all', 'mx-autosearchtyper' ) );
			}
			echo '</div>';
			if ( $o['hidden'] ) {
				/* translators: %s: number of searches. */
				echo '<p class="description">' . esc_html( sprintf( _n( '%s search contained an e-mail address and was recorded without its text.', '%s searches contained an e-mail address and were recorded without their text.', $o['hidden'], 'mx-autosearchtyper' ), number_format_i18n( $o['hidden'] ) ) ) . '</p>';
			}
		} else {
			$cols = [
				'phrases'   => [ 'term' => __( 'Phrase shown', 'mx-autosearchtyper' ), 'focus' => __( 'Field focused', 'mx-autosearchtyper' ), 'submit' => __( 'Searched', 'mx-autosearchtyper' ), 'clicks' => __( 'Clicked', 'mx-autosearchtyper' ) ],
				'searches'  => [ 'term' => __( 'Search', 'mx-autosearchtyper' ), 'searches' => __( 'Times', 'mx-autosearchtyper' ), 'zero' => __( 'Without results', 'mx-autosearchtyper' ), 'avg_hits' => __( 'Results (average)', 'mx-autosearchtyper' ), 'top' => '{{top_search}}' ],
				'zero'      => [ 'term' => __( 'Search without results', 'mx-autosearchtyper' ), 'searches' => __( 'Times', 'mx-autosearchtyper' ), 'last' => __( 'Last', 'mx-autosearchtyper' ), '' => '' ],
				'pages'     => [ 'page' => __( 'Page', 'mx-autosearchtyper' ), 'focus' => __( 'Field focused', 'mx-autosearchtyper' ), 'submit' => __( 'Searched', 'mx-autosearchtyper' ) ],
				'languages' => [ 'lang' => __( 'Language', 'mx-autosearchtyper' ), 'focus' => __( 'Field focused', 'mx-autosearchtyper' ), 'submit' => __( 'Searched', 'mx-autosearchtyper' ), 'searches' => __( 'Search results pages', 'mx-autosearchtyper' ), 'zero' => __( 'Without results', 'mx-autosearchtyper' ) ],
			][ $report ];
			$data = Reports::rows( $report, $f, $page );
			if ( 'searches' === $report ) {
				self::approved( $s['top_approved'] );
			}
			echo '<table class="widefat striped mxast-report"><thead><tr>';
			foreach ( array_keys( $cols ) as $i => $key ) {
				printf( '<th scope="col"%s>%s</th>', 0 === $i || in_array( $key, [ 'last', '', 'top' ], true ) ? '' : ' class="num"', esc_html( $cols[ $key ] ) );
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				echo '<tr>';
				foreach ( array_keys( $cols ) as $i => $key ) {
					$v = (string) ( $row[ $key ] ?? '' );
					if ( 0 === $i ) {
						echo '<td>' . esc_html( $v ) . '</td>';
					} elseif ( 'last' === $key ) {
						echo '<td class="mxast-date">' . esc_html( mysql2date( get_option( 'date_format' ), $v ) ) . '</td>';
					} elseif ( 'top' === $key ) {
						echo '<td class="mxast-add-cell">';
						if ( in_array( Tokens::lower( (string) $row['term'] ), $s['top_approved'], true ) ) {
							esc_html_e( 'Approved', 'mx-autosearchtyper' );
						} elseif ( (int) $row['searches'] > (int) $row['zero'] ) { // Only a search that found something.
							/* translators: {{top_search}} is a token, keep it as it is. */
							self::top_form( (string) $row['term'], true, __( 'Approve for {{top_search}}', 'mx-autosearchtyper' ) );
						}
						echo '</td>';
					} elseif ( '' === $key ) {
						echo '<td class="mxast-add-cell">';
						self::add_buttons( (string) $row['term'] );
						echo '</td>';
					} else {
						echo '<td class="num">' . esc_html( number_format_i18n( (int) $v ) ) . '</td>';
					}
				}
				echo '</tr>';
			}
			if ( ! $data['rows'] ) {
				printf( '<tr><td colspan="%d">%s</td></tr>', count( $cols ), esc_html__( 'Nothing recorded in this period.', 'mx-autosearchtyper' ) );
			}
			echo '</tbody></table>';
			$pages = (int) ceil( $data['total'] / Reports::PER_PAGE );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( [ 'base' => str_replace( '999999999', '%#%', $url( [ 'report' => $report, 'paged' => 999999999 ] ) ), 'format' => '', 'current' => $page, 'total' => $pages ] ) ) . '</div></div>';
			}
		}

		self::card_end( false );
	}

	private static function render_delete( array $s ) : void {
		self::card( __( 'Delete records', 'mx-autosearchtyper' ), __( 'Records older than the retention period are deleted automatically every day.', 'mx-autosearchtyper' ), '', '', false );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mxast-delete" data-confirm="' . esc_attr__( 'Delete these records? This cannot be undone.', 'mx-autosearchtyper' ) . '"><input type="hidden" name="action" value="mxast_delete">';
		wp_nonce_field( 'mxast_delete' );
		printf(
			'<label><input type="radio" name="mode" value="older" checked> %s</label> <input type="number" class="small-text" name="days" value="%d" min="1" max="730" aria-label="%s"> %s <label><input type="radio" name="mode" value="all"> %s</label> ',
			esc_html__( 'older than', 'mx-autosearchtyper' ),
			(int) $s['retention'],
			esc_attr__( 'days', 'mx-autosearchtyper' ),
			esc_html__( 'days', 'mx-autosearchtyper' ),
			esc_html__( 'all records', 'mx-autosearchtyper' )
		);
		submit_button( __( 'Delete', 'mx-autosearchtyper' ), 'delete', 'submit', false );
		echo '</form>';
		self::card_end( false );
	}

	/** Selectors of search fields in known themes and plugins (each checked on a test site). */
	private static function presets() : array {
		return [
			__( 'WordPress (most themes)', 'mx-autosearchtyper' ) => 'input[type="search"], input[name="s"]',
			'WooCommerce / Storefront' => 'input.search-field',
			__( 'WordPress search block', 'mx-autosearchtyper' ) => 'input.wp-block-search__input',
			__( 'WooCommerce product search block (older)', 'mx-autosearchtyper' ) => 'input.wc-block-product-search__field',
			'FiboSearch' => 'input.dgwt-wcas-search-input',
			'Advanced Woo Search' => 'input.aws-search-field',
			'YITH WooCommerce Ajax Search' => '.ywcas-input-field input',
			'Ajax Search Lite' => '.asl_w input.orig',
			'Woodmart' => '.wd-search-form input.s',
		];
	}

	/** A sample field that types with the settings on screen (unsaved changes included). */
	private static function preview( array $s ) : void {
		$samples = [];
		foreach ( [ 'category_name', 'tag_name', 'brand_name', 'product_count' ] as $name ) {
			$samples[ $name ] = self::sample( $name, null );
		}
		foreach ( [ 'best_seller', 'on_sale', 'new_product', 'top_search' ] as $name ) {
			for ( $n = 1; $n <= 5; $n++ ) {
				$samples[ $name . '_' . $n ] = self::sample( $name, $n );
			}
		}
		printf(
			'<tr><th scope="row">%s</th><td><div class="mxast-preview" data-size="%s" data-settings="%s" data-samples="%s"><input type="search" id="mxast-preview-field" placeholder="%s" aria-label="%s" tabindex="-1" readonly></div></td></tr>',
			esc_html__( 'Search field', 'mx-autosearchtyper' ),
			esc_attr( $s['text_size'] ),
			esc_attr( (string) wp_json_encode( Frontend::script_settings( $s ) + [ 'phrases' => [] !== $s['phrases'] ? $s['phrases'] : Tokens::starter(), 'starter' => Tokens::starter() ] ) ),
			esc_attr( (string) wp_json_encode( $samples ) ),
			esc_attr__( 'Search…', 'mx-autosearchtyper' ),
			esc_attr__( 'Preview of the animation', 'mx-autosearchtyper' )
		);
	}

	/** An example value of a token for the preview: from the shop when it has one, else a placeholder word. */
	private static function sample( string $name, ?int $n ) : string {
		$value = Tokens::resolver( [ 'type' => 'front', 'terms' => [], 'page' => 0, 'lang' => '' ] )( $name, $n );
		if ( '' !== $value ) {
			return $value;
		}
		$words = [
			'category_name' => __( 'Shoes', 'mx-autosearchtyper' ),
			'tag_name'      => __( 'Summer', 'mx-autosearchtyper' ),
			'brand_name'    => __( 'Brand', 'mx-autosearchtyper' ),
			'product_count' => '120',
			'top_search'    => __( 'sneakers', 'mx-autosearchtyper' ),
		];
		if ( 'category_name' === $name && taxonomy_exists( 'product_cat' ) ) {
			$terms = get_terms( [ 'taxonomy' => 'product_cat', 'number' => 1, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => false, 'fields' => 'names' ] );
			if ( is_array( $terms ) && $terms ) {
				return (string) $terms[0];
			}
		}
		/* translators: %d: number 1-5. */
		return $words[ $name ] ?? sprintf( __( 'Product %d', 'mx-autosearchtyper' ), (int) $n );
	}

	/** "Add as phrase" and "Add after a search without results" for a search from the report. */
	private static function add_buttons( string $term ) : void {
		foreach ( [ 'phrases' => __( 'Add to general phrases', 'mx-autosearchtyper' ), 'empty_phrases' => __( 'Add to no-results phrases', 'mx-autosearchtyper' ) ] as $target => $label ) {
			printf( '<form method="post" action="%s" class="mxast-add">', esc_url( admin_url( 'admin-post.php' ) ) );
			wp_nonce_field( 'mxast_add_phrase', '_wpnonce', false );
			printf( '<input type="hidden" name="action" value="mxast_add_phrase"><input type="hidden" name="target" value="%s"><input type="hidden" name="term" value="%s"><button type="submit" class="button button-small">%s</button></form> ', esc_attr( $target ), esc_attr( $term ), esc_html( $label ) );
		}
	}

	public static function add_phrase() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mx-autosearchtyper' ), 403 );
		}
		check_admin_referer( 'mxast_add_phrase' );
		$target = 'empty_phrases' === sanitize_key( wp_unslash( $_POST['target'] ?? '' ) ) ? 'empty_phrases' : 'phrases';
		$term   = Settings::phrase_list( [ wp_unslash( $_POST['term'] ?? '' ) ] )[0] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Sanitized by phrase_list().
		$s = Settings::get();
		if ( '' !== $term && in_array( $term, $s[ $target ], true ) ) {
			/* translators: %s: the phrase. */
			$notice = [ 'info', sprintf( __( '"%s" is in these phrases already.', 'mx-autosearchtyper' ), $term ) ];
		} elseif ( '' !== $term && count( $s[ $target ] ) >= Settings::MAX_PHRASES ) {
			/* translators: 1: the phrase, 2: the most phrases a list can have. */
			$notice = [ 'error', sprintf( __( '"%1$s" is not added: the list has %2$d phrases already, the most it can have.', 'mx-autosearchtyper' ), $term, Settings::MAX_PHRASES ) ];
		} elseif ( '' !== $term ) {
			$s[ $target ][] = $term;
			update_option( Settings::OPTION, $s );
			/* translators: %s: the phrase. */
			$notice = [ 'success', 'phrases' === $target ? sprintf( __( '"%s" added to the phrases.', 'mx-autosearchtyper' ), $term ) : sprintf( __( '"%s" added to the phrases after a search without results.', 'mx-autosearchtyper' ), $term ) ];
		}
		if ( isset( $notice ) ) {
			set_transient( 'mxast_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'report', 'zero', self::url( 'analytics' ) ) . '#mxast-reports' );
		exit;
	}

	/** Which searches {{top_search}} may show: visitors' words become text everyone sees. */
	private static function approved( array $list ) : void {
		/* translators: {{top_search}} is a token, keep it as it is. */
		echo '<div class="mxast-approved"><p class="description">' . esc_html__( '{{top_search}} shows only searches approved here: visitors\' words become text everyone sees.', 'mx-autosearchtyper' ) . '</p>';
		if ( $list ) {
			echo '<p>' . esc_html__( 'Approved:', 'mx-autosearchtyper' ) . ' ';
			foreach ( $list as $term ) {
				/* translators: %s: a search. */
				self::top_form( $term, false, $term . ' ×', sprintf( __( 'Remove "%s" from {{top_search}}', 'mx-autosearchtyper' ), $term ) );
			}
			echo '</p>';
		}
		echo '</div>';
	}

	private static function top_form( string $term, bool $approve, string $label, string $aria = '' ) : void {
		printf( '<form method="post" action="%s" class="%s">', esc_url( admin_url( 'admin-post.php' ) ), $approve ? 'mxast-add mxast-approve' : 'mxast-add' );
		wp_nonce_field( 'mxast_top_search', '_wpnonce', false );
		printf(
			'<input type="hidden" name="action" value="mxast_top_search"><input type="hidden" name="term" value="%s"><input type="hidden" name="approve" value="%d"><button type="submit" class="button button-small"%s>%s</button></form> ',
			esc_attr( $term ),
			$approve ? 1 : 0,
			'' !== $aria ? ' aria-label="' . esc_attr( $aria ) . '"' : '',
			esc_html( $label )
		);
	}

	public static function top_search() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mx-autosearchtyper' ), 403 );
		}
		check_admin_referer( 'mxast_top_search' );
		$term = Tokens::lower( Settings::phrase_list( [ wp_unslash( $_POST['term'] ?? '' ) ] )[0] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Sanitized by phrase_list().
		$s    = Settings::get();
		$list = array_values( array_diff( $s['top_approved'], [ $term ] ) );
		if ( '' !== $term && ! empty( $_POST['approve'] ) ) {
			if ( count( $list ) >= Settings::MAX_PHRASES ) {
				/* translators: 1: a search, 2: the most searches that can be approved. */
				$notice = [ 'error', sprintf( __( '"%1$s" is not approved: at most %2$d searches can be.', 'mx-autosearchtyper' ), $term, Settings::MAX_PHRASES ) ];
			} else {
				$list[] = $term;
				/* translators: %s: a search. */
				$notice = [ 'success', sprintf( __( '"%s" approved for {{top_search}}.', 'mx-autosearchtyper' ), $term ) ];
			}
		} else {
			/* translators: %s: a search. */
			$notice = [ 'success', sprintf( __( '"%s" removed from {{top_search}}.', 'mx-autosearchtyper' ), $term ) ];
		}
		$s['top_approved'] = $list;
		update_option( Settings::OPTION, $s );
		Tokens::forget();
		set_transient( 'mxast_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'report', 'searches', self::url( 'analytics' ) ) . '#mxast-reports' );
		exit;
	}

	public static function delete() : void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mx-autosearchtyper' ), 403 );
		}
		check_admin_referer( 'mxast_delete' );
		$days = 'all' === sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) ? 0 : max( 1, min( 730, absint( $_POST['days'] ?? 0 ) ) );
		$n    = Reports::delete( $days );
		/* translators: %s: number of records. */
		set_transient( 'mxast_notice_' . get_current_user_id(), [ 'success', sprintf( _n( '%s record deleted.', '%s records deleted.', $n, 'mx-autosearchtyper' ), number_format_i18n( $n ) ) ], MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( 'analytics' ) );
		exit;
	}
}
