<?php
/**
 * Plugin Name:          MX AutoSearchTyper – Animated Search Placeholder
 * Description:          Types example searches into the search field placeholder: phrases per page, category, brand and language, with privacy-friendly search analytics.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         8.0
 * WC requires at least: 9.0
 * WC tested up to:      11.3
 * Author:               Media X
 * Author URI:           https://media-x.hr/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          mx-autosearchtyper
 *
 * @package MXAST
 */

defined( 'ABSPATH' ) || exit;

define( 'MXAST_VERSION', '1.0.0' );
define( 'MXAST_FILE', __FILE__ );
define( 'MXAST_DIR', plugin_dir_path( __FILE__ ) );
define( 'MXAST_URL', plugin_dir_url( __FILE__ ) );

require_once MXAST_DIR . 'includes/class-mxast-settings.php';
require_once MXAST_DIR . 'includes/class-mxast-context.php';
require_once MXAST_DIR . 'includes/class-mxast-tokens.php';
require_once MXAST_DIR . 'includes/class-mxast-i18n.php';
require_once MXAST_DIR . 'includes/class-mxast-analytics.php';
require_once MXAST_DIR . 'includes/class-mxast-frontend.php';
require_once MXAST_DIR . 'includes/class-mxast-privacy.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MXAST_FILE, true );
		}
	}
);

add_action(
	'init',
	static function () {
		\MXAST\Analytics::maybe_install();
	}
);

register_activation_hook( __FILE__, [ \MXAST\Analytics::class, 'install' ] );
register_deactivation_hook( __FILE__, [ \MXAST\Analytics::class, 'deactivate' ] );

\MXAST\Analytics::boot();
\MXAST\Frontend::boot();
\MXAST\I18n::boot();
\MXAST\Privacy::boot();

if ( is_admin() ) {
	require_once MXAST_DIR . 'includes/class-mxast-admin.php';
	\MXAST\Admin::boot();
}
