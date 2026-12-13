<?php
/**
 * Datos para el carrito en bloques (Store API) — adaptado de TierCart_Store_Api (GPLv2+).
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Store_Api {

	public static function init() {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register' ) );
		}
	}

	public static function register() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => 'precios_por_cantidad',
				'data_callback'   => array( __CLASS__, 'data' ),
				'schema_callback' => array( __CLASS__, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	public static function data() {
		$cart    = function_exists( 'WC' ) ? WC()->cart : null;
		$nudges  = array();
		$savings = '';
		if ( $cart ) {
			foreach ( PPC_Engine::nudges( $cart ) as $n ) {
				$nudges[] = array( 'message' => (string) $n['message'], 'missing' => (int) $n['missing'] );
			}
			$saved = PPC_Engine::savings( $cart );
			if ( $saved > 0 ) {
				/* translators: %s: monto ahorrado. */
				$savings = sprintf( __( 'Estás ahorrando %s por comprar en cantidad.', 'precios-por-cantidad' ), html_entity_decode( wp_strip_all_tags( wc_price( $saved ) ), ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return array( 'nudges' => $nudges, 'savings' => $savings );
	}

	public static function schema() {
		return array(
			'nudges'  => array(
				'type'     => 'array',
				'context'  => array( 'view', 'edit' ),
				'readonly' => true,
				'items'    => array(
					'type'       => 'object',
					'properties' => array(
						'message' => array( 'type' => 'string' ),
						'missing' => array( 'type' => 'integer' ),
					),
				),
			),
			'savings' => array( 'type' => 'string', 'context' => array( 'view', 'edit' ), 'readonly' => true ),
		);
	}
}
