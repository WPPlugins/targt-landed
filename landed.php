<?php
/**
 * Plugin Name:       TARGT Landed – Inventory Forecasting & Reorder Planning
 * Plugin URI:        https://targtsales.com/landed/
 * Description:       Sales and stock analysis, demand forecasting and supplier lead times for WooCommerce, with true landed cost.
 * Version:           0.3.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            TARGT
 * Author URI:        https://targtsales.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       targt-landed
 * WC requires at least: 7.0
 * WC tested up to:   10.2
 */

defined( 'ABSPATH' ) || exit;

define( 'LANDED_VERSION', '0.3.3' );
define( 'LANDED_DB_VERSION', '2' );
define( 'LANDED_FILE', __FILE__ );
define( 'LANDED_DIR', plugin_dir_path( __FILE__ ) );
define( 'LANDED_URL', plugin_dir_url( __FILE__ ) );

require_once LANDED_DIR . 'includes/class-landed-install.php';
require_once LANDED_DIR . 'includes/class-landed-settings.php';
require_once LANDED_DIR . 'includes/class-landed-util.php';
require_once LANDED_DIR . 'includes/class-landed-suppliers.php';
require_once LANDED_DIR . 'includes/class-landed-products.php';
require_once LANDED_DIR . 'includes/class-landed-data.php';
require_once LANDED_DIR . 'includes/class-landed-forecast.php';
require_once LANDED_DIR . 'includes/class-landed-cron.php';
require_once LANDED_DIR . 'includes/class-landed-rest.php';
require_once LANDED_DIR . 'includes/class-landed-admin.php';
require_once LANDED_DIR . 'includes/class-landed-promo.php';

register_activation_hook( __FILE__, array( 'Landed_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Landed_Install', 'deactivate' ) );

// Declare HPOS compatibility (Landed reads WooCommerce Analytics lookup tables, not order posts).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Landed needs WooCommerce to be installed and active.', 'targt-landed' ) . '</p></div>';
				}
			);
			return;
		}
		Landed_Install::maybe_upgrade();
		Landed_Cron::init();
		Landed_Products::init();
		Landed_REST::init();
		if ( is_admin() ) {
			Landed_Promo::init();
			Landed_Admin::init();
		}
		/**
		 * Fires once Landed and WooCommerce are loaded. Add-ons hook in here.
		 */
		do_action( 'landed_loaded' );
	}
);
