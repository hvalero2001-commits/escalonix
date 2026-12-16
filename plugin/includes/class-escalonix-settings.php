<?php
/**
 * Ajustes: WooCommerce → Ajustes → Productos → Precios por cantidad.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Settings {

	const PREFIX  = 'escalonix_';
	const SECTION = 'escalonix';

	public static function defaults() {
		return array(
			'show_on_product' => 'yes',
			'layout'          => 'tarjetas',
			'title'           => __( 'Buy more, pay less', 'escalonix' ),
			'unit_label'      => __( 'units', 'escalonix' ),
			'best_label'      => __( 'Best price', 'escalonix' ),
			'click_sets_qty'  => 'yes',
			'update_price'    => 'yes',
			'color_main'      => '#002E5A',
			'color_accent'    => '#00C3ED',
			'radius'          => '12',
			'count_variations'=> 'yes',
			'show_nudge'      => 'yes',
			'nudge_text'      => __( 'Add {qty} more {product} and save {discount}.', 'escalonix' ),
			'show_savings'    => 'yes',
			'show_badge'      => 'yes',
			'badge_text'      => __( 'Up to {discount} off by quantity', 'escalonix' ),
		);
	}

	public static function get( $key ) {
		$d = self::defaults();
		$v = get_option( self::PREFIX . $key, isset( $d[ $key ] ) ? $d[ $key ] : '' );
		return is_string( $v ) ? $v : ( isset( $d[ $key ] ) ? $d[ $key ] : '' );
	}

	public static function enabled( $key ) {
		return 'yes' === self::get( $key );
	}

	public static function init() {
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'settings' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( ESCALONIX_FILE ), array( __CLASS__, 'action_link' ) );
	}

	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION ) ) . '">' . esc_html__( 'Settings', 'escalonix' ) . '</a>' );
		return $links;
	}

	public static function section( $sections ) {
		$sections[ self::SECTION ] = __( 'Quantity pricing', 'escalonix' );
		return $sections;
	}

	public static function settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		$d = self::defaults();
		$p = self::PREFIX;
		return array(
			array( 'type' => 'title', 'id' => $p . 'apariencia', 'title' => __( 'Product page', 'escalonix' ), 'desc' => __( 'Tiers are set on each product: Product data → Quantity pricing.', 'escalonix' ) ),
			array( 'type' => 'escalonix_preview', 'id' => $p . 'preview', 'is_option' => false ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_on_product', 'title' => __( 'Show tiers', 'escalonix' ), 'desc' => __( 'Show the tiers on the product page', 'escalonix' ), 'default' => $d['show_on_product'] ),
			array(
				'type'    => 'select',
				'id'      => $p . 'layout',
				'title'   => __( 'Layout', 'escalonix' ),
				'options' => array(
					'tarjetas' => __( 'Cards', 'escalonix' ),
					'opciones' => __( 'Options', 'escalonix' ),
					'tabla'    => __( 'Table', 'escalonix' ),
				),
				'default' => $d['layout'],
			),
			array( 'type' => 'text', 'id' => $p . 'title', 'title' => __( 'Title', 'escalonix' ), 'default' => $d['title'] ),
			array( 'type' => 'text', 'id' => $p . 'unit_label', 'title' => __( 'Unit name', 'escalonix' ), 'default' => $d['unit_label'], 'desc_tip' => __( 'For example: units, items, pairs.', 'escalonix' ) ),
			array( 'type' => 'text', 'id' => $p . 'best_label', 'title' => __( 'Best tier label', 'escalonix' ), 'default' => $d['best_label'], 'desc_tip' => __( 'Leave empty to hide it.', 'escalonix' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'click_sets_qty', 'title' => __( 'Pick quantity by tapping', 'escalonix' ), 'desc' => __( 'Tapping a tier sets that quantity', 'escalonix' ), 'default' => $d['click_sets_qty'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'update_price', 'title' => __( 'Product price', 'escalonix' ), 'desc' => __( 'Strike through the regular price and show the tier price for the chosen quantity', 'escalonix' ), 'default' => $d['update_price'] ),
			array( 'type' => 'color', 'id' => $p . 'color_main', 'title' => __( 'Main color', 'escalonix' ), 'default' => $d['color_main'], 'css' => 'width:7em' ),
			array( 'type' => 'color', 'id' => $p . 'color_accent', 'title' => __( 'Accent color', 'escalonix' ), 'default' => $d['color_accent'], 'css' => 'width:7em' ),
			array( 'type' => 'number', 'id' => $p . 'radius', 'title' => __( 'Corner radius (px)', 'escalonix' ), 'default' => $d['radius'], 'custom_attributes' => array( 'min' => 0, 'max' => 32 ), 'css' => 'width:6em' ),
			array( 'type' => 'sectionend', 'id' => $p . 'apariencia' ),

			array( 'type' => 'title', 'id' => $p . 'carrito', 'title' => __( 'Cart and shop', 'escalonix' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'count_variations', 'title' => __( 'Variations', 'escalonix' ), 'desc' => __( 'Count variations of the same product together (2 S + 1 M = 3)', 'escalonix' ), 'default' => $d['count_variations'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_nudge', 'title' => __( 'Cart nudge', 'escalonix' ), 'desc' => __( 'Tell how many more units are needed for the next tier', 'escalonix' ), 'default' => $d['show_nudge'] ),
			array( 'type' => 'text', 'id' => $p . 'nudge_text', 'title' => __( 'Nudge text', 'escalonix' ), 'default' => $d['nudge_text'], 'css' => 'width:100%;max-width:520px', 'desc' => __( 'Variables: {qty}, {product}, {discount}.', 'escalonix' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_savings', 'title' => __( 'Struck-through price', 'escalonix' ), 'desc' => __( 'Show the original price struck through in the cart', 'escalonix' ), 'default' => $d['show_savings'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_badge', 'title' => __( 'Shop badge', 'escalonix' ), 'desc' => __( 'Show a badge on products with quantity discounts', 'escalonix' ), 'default' => $d['show_badge'] ),
			array( 'type' => 'text', 'id' => $p . 'badge_text', 'title' => __( 'Badge text', 'escalonix' ), 'default' => $d['badge_text'], 'desc' => __( 'Variable: {discount} (the biggest discount).', 'escalonix' ) ),
			array( 'type' => 'sectionend', 'id' => $p . 'carrito' ),
		);
	}
}
