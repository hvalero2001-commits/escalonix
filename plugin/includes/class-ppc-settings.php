<?php
/**
 * Ajustes: WooCommerce → Ajustes → Productos → Precios por cantidad.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Settings {

	const PREFIX  = 'ppc_';
	const SECTION = 'ppc';

	public static function defaults() {
		return array(
			'show_on_product' => 'yes',
			'layout'          => 'tarjetas',
			'title'           => __( 'Comprá más, pagá menos', 'precios-por-cantidad' ),
			'unit_label'      => __( 'unidades', 'precios-por-cantidad' ),
			'best_label'      => __( 'Mejor precio', 'precios-por-cantidad' ),
			'click_sets_qty'  => 'yes',
			'update_price'    => 'yes',
			'color_main'      => '#002E5A',
			'color_accent'    => '#00C3ED',
			'radius'          => '12',
			'count_variations'=> 'yes',
			'show_nudge'      => 'yes',
			'nudge_text'      => __( 'Sumá {qty} más de {product} y ahorrás {discount}.', 'precios-por-cantidad' ),
			'show_savings'    => 'yes',
			'show_badge'      => 'yes',
			'badge_text'      => __( 'Hasta {discount} menos por cantidad', 'precios-por-cantidad' ),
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
		add_filter( 'plugin_action_links_' . plugin_basename( PPC_FILE ), array( __CLASS__, 'action_link' ) );
	}

	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION ) ) . '">' . esc_html__( 'Ajustes', 'precios-por-cantidad' ) . '</a>' );
		return $links;
	}

	public static function section( $sections ) {
		$sections[ self::SECTION ] = __( 'Precios por cantidad', 'precios-por-cantidad' );
		return $sections;
	}

	public static function settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		$d = self::defaults();
		$p = self::PREFIX;
		return array(
			array( 'type' => 'title', 'id' => $p . 'apariencia', 'title' => __( 'Página de producto', 'precios-por-cantidad' ), 'desc' => __( 'Los escalones se cargan en cada producto: Datos del producto → Precios por cantidad.', 'precios-por-cantidad' ) ),
			array( 'type' => 'ppc_preview', 'id' => $p . 'preview', 'is_option' => false ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_on_product', 'title' => __( 'Mostrar escalones', 'precios-por-cantidad' ), 'desc' => __( 'Mostrar los escalones en la página del producto', 'precios-por-cantidad' ), 'default' => $d['show_on_product'] ),
			array(
				'type'    => 'select',
				'id'      => $p . 'layout',
				'title'   => __( 'Formato', 'precios-por-cantidad' ),
				'options' => array(
					'tarjetas' => __( 'Tarjetas', 'precios-por-cantidad' ),
					'opciones' => __( 'Opciones', 'precios-por-cantidad' ),
					'tabla'    => __( 'Tabla', 'precios-por-cantidad' ),
				),
				'default' => $d['layout'],
			),
			array( 'type' => 'text', 'id' => $p . 'title', 'title' => __( 'Título', 'precios-por-cantidad' ), 'default' => $d['title'] ),
			array( 'type' => 'text', 'id' => $p . 'unit_label', 'title' => __( 'Nombre de la unidad', 'precios-por-cantidad' ), 'default' => $d['unit_label'], 'desc_tip' => __( 'Por ejemplo: unidades, prendas, pares.', 'precios-por-cantidad' ) ),
			array( 'type' => 'text', 'id' => $p . 'best_label', 'title' => __( 'Etiqueta del mejor escalón', 'precios-por-cantidad' ), 'default' => $d['best_label'], 'desc_tip' => __( 'Vacío para no mostrarla.', 'precios-por-cantidad' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'click_sets_qty', 'title' => __( 'Elegir cantidad tocando', 'precios-por-cantidad' ), 'desc' => __( 'Al tocar un escalón se carga esa cantidad', 'precios-por-cantidad' ), 'default' => $d['click_sets_qty'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'update_price', 'title' => __( 'Precio del producto', 'precios-por-cantidad' ), 'desc' => __( 'Tachar el precio normal y mostrar el de la oferta según la cantidad elegida', 'precios-por-cantidad' ), 'default' => $d['update_price'] ),
			array( 'type' => 'color', 'id' => $p . 'color_main', 'title' => __( 'Color principal', 'precios-por-cantidad' ), 'default' => $d['color_main'], 'css' => 'width:7em' ),
			array( 'type' => 'color', 'id' => $p . 'color_accent', 'title' => __( 'Color de acento', 'precios-por-cantidad' ), 'default' => $d['color_accent'], 'css' => 'width:7em' ),
			array( 'type' => 'number', 'id' => $p . 'radius', 'title' => __( 'Redondeo de bordes (px)', 'precios-por-cantidad' ), 'default' => $d['radius'], 'custom_attributes' => array( 'min' => 0, 'max' => 32 ), 'css' => 'width:6em' ),
			array( 'type' => 'sectionend', 'id' => $p . 'apariencia' ),

			array( 'type' => 'title', 'id' => $p . 'carrito', 'title' => __( 'Carrito y tienda', 'precios-por-cantidad' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'count_variations', 'title' => __( 'Variaciones', 'precios-por-cantidad' ), 'desc' => __( 'Contar juntas las variaciones del mismo producto (2 S + 1 M = 3)', 'precios-por-cantidad' ), 'default' => $d['count_variations'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_nudge', 'title' => __( 'Aviso en el carrito', 'precios-por-cantidad' ), 'desc' => __( 'Avisar cuántas unidades faltan para el siguiente escalón', 'precios-por-cantidad' ), 'default' => $d['show_nudge'] ),
			array( 'type' => 'text', 'id' => $p . 'nudge_text', 'title' => __( 'Texto del aviso', 'precios-por-cantidad' ), 'default' => $d['nudge_text'], 'css' => 'width:100%;max-width:520px', 'desc' => __( 'Variables: {qty}, {product}, {discount}.', 'precios-por-cantidad' ) ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_savings', 'title' => __( 'Precio tachado', 'precios-por-cantidad' ), 'desc' => __( 'Mostrar el precio original tachado en el carrito', 'precios-por-cantidad' ), 'default' => $d['show_savings'] ),
			array( 'type' => 'checkbox', 'id' => $p . 'show_badge', 'title' => __( 'Marca en la tienda', 'precios-por-cantidad' ), 'desc' => __( 'Mostrar una marca en los productos con descuento por cantidad', 'precios-por-cantidad' ), 'default' => $d['show_badge'] ),
			array( 'type' => 'text', 'id' => $p . 'badge_text', 'title' => __( 'Texto de la marca', 'precios-por-cantidad' ), 'default' => $d['badge_text'], 'desc' => __( 'Variable: {discount} (el mayor descuento).', 'precios-por-cantidad' ) ),
			array( 'type' => 'sectionend', 'id' => $p . 'carrito' ),
		);
	}
}
