<?php
/**
 * Qué escalones corresponden a un producto (adaptado de TierCart_Rules, GPLv2+).
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Rules {

	const META = '_escalonix_tiers';

	/** Escalones guardados en el producto (en el producto padre si es una variación). */
	public static function product_tiers( $product_id ) {
		$product = wc_get_product( $product_id );
		return $product ? Escalonix_Calculator::sanitize_tiers( $product->get_meta( self::META, true ) ) : array();
	}

	public static function base_id( $product ) {
		$parent = (int) $product->get_parent_id();
		return $parent > 0 ? $parent : (int) $product->get_id();
	}

	/**
	 * Todos los descuentos que alcanzan a un producto o variación: sus escalones propios y las campañas vigentes.
	 * Filtro «escalonix_candidates» para sumar otras fuentes.
	 *
	 * @return array Lista de array( 'key', 'tiers', 'label', 'mix', 'source' ).
	 */
	public static function candidates( $product ) {
		$list = array();
		$own  = self::product_tiers( self::base_id( $product ) );
		if ( $own ) {
			$list[] = array(
				'key'    => 'product',
				'tiers'  => $own,
				'bogo'   => null,
				'label'  => '',
				'mix'    => false,
				'source' => 'product',
			);
		}
		$list = array_merge( $list, Escalonix_Campaigns::for_product( $product ) );
		return apply_filters( 'escalonix_candidates', $list, $product );
	}

	/** Precio base sin impuestos para comparar descuentos (variable: la variación más barata). */
	public static function raw_base( $product ) {
		return $product->is_type( 'variable' ) ? (float) $product->get_variation_price( 'min', false ) : (float) $product->get_price();
	}

	/**
	 * Escalones efectivos para mostrar: en cada cantidad, el descuento que deja el precio más bajo
	 * (contando por producto). Puede empezar en 1 si hay una campaña desde la primera unidad.
	 * Filtro «escalonix_resolve_tiers».
	 */
	public static function resolve( $product ) {
		$cands  = self::candidates( $product );
		$base   = self::raw_base( $product );
		$labels = array();
		$mix    = false;
		$offers = array();
		foreach ( $cands as $c ) {
			if ( ! empty( $c['bogo'] ) ) {
				$offers[] = array(
					'buy'   => (int) $c['bogo']['buy'],
					'pay'   => (int) $c['bogo']['pay'],
					'label' => (string) $c['label'],
					'mix'   => ! empty( $c['mix'] ),
				);
			}
		}
		$points = array( 1 );
		foreach ( $cands as $c ) {
			foreach ( $c['tiers'] as $t ) {
				$points[] = (int) $t['min'];
			}
		}
		$points = array_values( array_unique( $points ) );
		sort( $points, SORT_NUMERIC );
		$tiers = array();
		$prev  = null;
		foreach ( $points as $q ) {
			$best      = null;
			$best_p    = $base;
			$best_cand = null;
			foreach ( $cands as $c ) {
				$tier = Escalonix_Calculator::find_tier( $c['tiers'], $q );
				if ( ! $tier ) {
					continue;
				}
				$p = $base > 0 ? Escalonix_Calculator::unit_price( $base, $tier ) : 0;
				if ( null === $best || $p < $best_p - 0.000001 ) {
					$best      = $tier;
					$best_p    = $p;
					$best_cand = $c;
				}
			}
			if ( ! $best ) {
				continue;
			}
			$sig = $best['type'] . '|' . $best['value'];
			if ( $sig === $prev ) {
				continue;
			}
			$prev    = $sig;
			$tiers[] = array( 'min' => $q, 'type' => $best['type'], 'value' => $best['value'] );
			if ( '' !== $best_cand['label'] ) {
				$labels[ $best_cand['label'] ] = true;
			}
			$mix = $mix || ! empty( $best_cand['mix'] );
		}
		$result          = array(
			'tiers'  => $tiers,
			'group'  => null,
			'label'  => $labels ? implode( ' · ', array_keys( $labels ) ) : null,
			'mix'    => $mix,
			'offers' => $offers,
		);
		$result          = apply_filters( 'escalonix_resolve_tiers', $result, $product );
		$result['tiers']  = Escalonix_Calculator::sanitize_tiers( isset( $result['tiers'] ) ? $result['tiers'] : array(), 1 );
		$result['offers'] = isset( $result['offers'] ) && is_array( $result['offers'] ) ? $result['offers'] : array();
		return $result;
	}
}
