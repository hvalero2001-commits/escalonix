<?php
/**
 * Cálculo puro de escalones (sin dependencias de WordPress).
 * Adaptado de TierCart_Calculator (TierCart Quantity Discounts, MD5TO, GPLv2+).
 *
 * Un escalón: array( 'min' => int, 'type' => 'percent'|'fixed_price'|'amount_off', 'value' => float ).
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Calculator {

	const TYPES = array( 'percent', 'fixed_price', 'amount_off' );

	/** Limpia escalones: mínimo ≥ 2, valor > 0, tipo válido; ordena por mínimo; el último repetido gana. */
	public static function sanitize_tiers( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$by_min = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$min   = isset( $row['min'] ) ? (int) $row['min'] : 0;
			$type  = isset( $row['type'] ) ? (string) $row['type'] : 'percent';
			$value = isset( $row['value'] ) ? self::to_float( $row['value'] ) : 0.0;
			if ( $min < 2 || ! in_array( $type, self::TYPES, true ) || $value <= 0 ) {
				continue;
			}
			if ( 'percent' === $type && $value > 100 ) {
				$value = 100.0;
			}
			$by_min[ $min ] = array( 'min' => $min, 'type' => $type, 'value' => $value );
		}
		ksort( $by_min, SORT_NUMERIC );
		return array_values( $by_min );
	}

	/** Número escrito por el usuario (acepta coma decimal). */
	public static function to_float( $value ) {
		if ( is_float( $value ) || is_int( $value ) ) {
			return (float) $value;
		}
		$value = trim( str_replace( ',', '.', (string) $value ) );
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	public static function find_tier( array $tiers, $qty ) {
		$found = null;
		foreach ( $tiers as $tier ) {
			if ( (int) $qty >= (int) $tier['min'] ) {
				$found = $tier;
			}
		}
		return $found;
	}

	public static function next_tier( array $tiers, $qty ) {
		foreach ( $tiers as $tier ) {
			if ( (int) $tier['min'] > (int) $qty ) {
				return $tier;
			}
		}
		return null;
	}

	/** Precio unitario con descuento: nunca mayor al base ni negativo. */
	public static function unit_price( $base, $tier ) {
		$base = max( 0.0, (float) $base );
		if ( empty( $tier ) ) {
			return $base;
		}
		$value = (float) $tier['value'];
		switch ( $tier['type'] ) {
			case 'percent':
				$price = $base * ( 1 - min( 100.0, $value ) / 100 );
				break;
			case 'fixed_price':
				$price = min( $base, $value );
				break;
			case 'amount_off':
				$price = $base - $value;
				break;
			default:
				$price = $base;
		}
		return round( max( 0.0, $price ), 6 );
	}

	/** Ahorro en % (0–100) de un escalón respecto del precio base. */
	public static function savings_percent( $base, $tier ) {
		$base = (float) $base;
		if ( $base <= 0 || empty( $tier ) ) {
			return 0.0;
		}
		return round( ( $base - self::unit_price( $base, $tier ) ) / $base * 100, 2 );
	}
}
