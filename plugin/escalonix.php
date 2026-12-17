<?php
/**
 * Plugin Name: Escalonix – Quantity Discounts for WooCommerce
 * Description: Visual tiered quantity discounts for WooCommerce: percentage, amount or fixed price per unit, set on each product, shown as cards, options or a table, with live struck-through pricing and cart nudges.
 * Version: 0.6.1
 * Author: Hernán Oliva-Valero
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: escalonix
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.9
 *
 * Based on GPL code from "TierCart Quantity Discounts" (MD5TO) and on layout ideas from
 * "Tiered Pricing Table for WooCommerce" (U2Code), both GPLv2 or later.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

define( 'ESCALONIX_VERSION', '0.6.1' );
define( 'ESCALONIX_FILE', __FILE__ );
define( 'ESCALONIX_DIR', plugin_dir_path( __FILE__ ) );
define( 'ESCALONIX_URL', plugin_dir_url( __FILE__ ) );

require_once ESCALONIX_DIR . 'includes/class-escalonix-calculator.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ESCALONIX_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ESCALONIX_FILE, true );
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
					// Solo en la pantalla de Plugins y para quien puede resolverlo.
					$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
					if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Escalonix requires WooCommerce to be active.', 'escalonix' ) . '</p></div>';
				}
			);
			return;
		}
		foreach ( array( 'settings', 'rules', 'engine', 'admin', 'frontend', 'store-api', 'preview', 'campaigns', 'overview', 'order' ) as $f ) {
			require_once ESCALONIX_DIR . 'includes/class-escalonix-' . $f . '.php';
		}
		Escalonix_Settings::init();
		Escalonix_Engine::init();
		Escalonix_Admin::init();
		Escalonix_Frontend::init();
		Escalonix_Store_Api::init();
		Escalonix_Preview::init();
		Escalonix_Campaigns::init();
		Escalonix_Overview::init();
		Escalonix_Order::init();
	}
);
