<?php
/**
 * Datos para el carrito en bloques (Store API) — adaptado de TierCart_Store_Api (GPLv2+).
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Store_Api {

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
				'namespace'       => 'escalonix',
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
			foreach ( Escalonix_Engine::nudges( $cart ) as $n ) {
				$nudges[] = array( 'message' => (string) $n['message'], 'missing' => (int) $n['missing'] );
			}
			$saved = Escalonix_Engine::savings( $cart );
			if ( $saved > 0 ) {
				/* translators: %s: monto ahorrado. */
				$savings = sprintf( __( 'You are saving %s by buying in quantity.', 'escalonix' ), Escalonix_Calculator::plain_price( $saved ) );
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
