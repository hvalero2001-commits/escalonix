<?php
/**
 * Qué escalones corresponden a un producto (adaptado de TierCart_Rules, GPLv2+).
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Rules {

	const META = '_ppc_tiers';

	/** Escalones guardados en el producto (en el producto padre si es una variación). */
	public static function product_tiers( $product_id ) {
		$product = wc_get_product( $product_id );
		return $product ? PPC_Calculator::sanitize_tiers( $product->get_meta( self::META, true ) ) : array();
	}

	public static function base_id( $product ) {
		$parent = (int) $product->get_parent_id();
		return $parent > 0 ? $parent : (int) $product->get_id();
	}

	/**
	 * Escalones para un producto o variación.
	 * Filtro «ppc_resolve_tiers»: punto de extensión para futuras reglas (roles, categorías).
	 */
	public static function resolve( $product ) {
		$result = array(
			'tiers' => self::product_tiers( self::base_id( $product ) ),
			'group' => null,
			'label' => null,
		);
		$result          = apply_filters( 'ppc_resolve_tiers', $result, $product );
		$result['tiers'] = PPC_Calculator::sanitize_tiers( isset( $result['tiers'] ) ? $result['tiers'] : array() );
		return $result;
	}
}
