<?php
/**
 * Plugin Name: Precios por Cantidad – Quantity Discounts for WooCommerce
 * Description: Visual tiered quantity discounts for WooCommerce: percentage, amount or fixed price per unit, set on each product, shown as cards, options or a table, with live struck-through pricing and cart nudges.
 * Version: 0.5.1
 * Author: Hernán Oliva-Valero
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: precios-por-cantidad
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.9
 *
 * Based on GPL code from "TierCart Quantity Discounts" (MD5TO) and on layout ideas from
 * "Tiered Pricing Table for WooCommerce" (U2Code), both GPLv2 or later.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

define( 'PPC_VERSION', '0.5.1' );
define( 'PPC_FILE', __FILE__ );
define( 'PPC_DIR', plugin_dir_path( __FILE__ ) );
define( 'PPC_URL', plugin_dir_url( __FILE__ ) );

require_once PPC_DIR . 'includes/class-ppc-calculator.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PPC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PPC_FILE, true );
		}
	}
);

/*
 * Traducciones incluidas (es_AR, es_UY, es_ES): WordPress las usa si no hay un paquete de idioma de
 * translate.wordpress.org para ese idioma (ese tiene prioridad). Carga a demanda, sin load_plugin_textdomain().
 */
add_filter(
	'lang_dir_for_domain',
	function ( $path, $domain, $locale ) {
		if ( 'precios-por-cantidad' !== $domain || $path ) {
			return $path;
		}
		$dir = PPC_DIR . 'languages/';
		return is_readable( $dir . $domain . '-' . $locale . '.mo' ) ? $dir : $path;
	},
	10,
	3
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Precios por Cantidad requires WooCommerce to be active.', 'precios-por-cantidad' ) . '</p></div>';
				}
			);
			return;
		}
		foreach ( array( 'settings', 'rules', 'engine', 'admin', 'frontend', 'store-api', 'preview', 'campaigns', 'overview', 'order' ) as $f ) {
			require_once PPC_DIR . 'includes/class-ppc-' . $f . '.php';
		}
		PPC_Settings::init();
		PPC_Engine::init();
		PPC_Admin::init();
		PPC_Frontend::init();
		PPC_Store_Api::init();
		PPC_Preview::init();
		PPC_Campaigns::init();
		PPC_Overview::init();
		PPC_Order::init();
	}
);
