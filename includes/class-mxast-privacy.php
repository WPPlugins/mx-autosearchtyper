<?php
/**
 * Suggested text for the site's privacy policy (Settings > Privacy > Policy Guide).
 *
 * @package MXAST
 */

namespace MXAST;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	public static function boot() : void {
		add_action( 'admin_init', [ __CLASS__, 'register' ] );
	}

	public static function register() : void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'MX AutoSearchTyper',
			wp_kses_post(
				'<p>' . __( 'The animated search field sets no cookies. To show the example searches only as often as configured, the browser keeps a counter in its local storage (keys beginning with <code>mxast:</code>); it is never sent to the server. A search that is counted gets a mark in the browser\'s session storage (keys beginning with <code>mxast:s:</code>), so that reloading the results does not count it again; the mark is deleted when the tab is closed.', 'mx-autosearchtyper' ) . '</p>'
				. '<p>' . __( 'When the built-in search statistics are switched on, this site records search events: the search words (a search containing an e-mail address is recorded without its text), the number of results, the example phrase that was used, the page path, the language and the time. No IP address, cookie, browser identifier or user account is recorded. The records are deleted automatically after the retention period set by the shop (90 days unless changed).', 'mx-autosearchtyper' ) . '</p>'
				. '<p>' . __( 'If the shop switches on events for Google Analytics 4 or Google Tag Manager and the site uses them, search events are passed to them whether or not the built-in statistics are on (the search words only for searches without results), and are then covered by that service\'s section of this policy.', 'mx-autosearchtyper' ) . '</p>'
			)
		);
	}
}
