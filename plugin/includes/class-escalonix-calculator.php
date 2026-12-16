<?php
/**
 * Cálculo puro de escalones (sin dependencias de WordPress).
 * Adaptado de TierCart_Calculator (TierCart Quantity Discounts, MD5TO, GPLv2+).
 *
 * Un escalón: array( 'min' => int, 'type' => 'percent'|'fixed_price'|'amount_off', 'value' => float ).
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Calculator {

	const TYPES = array( 'percent', 'fixed_price', 'amount_off' );

	/**
	 * Limpia escalones: mínimo ≥ $floor (2 en el producto; 1 en campañas, para «desde la primera unidad»),
	 * valor > 0, tipo válido; ordena por mínimo; el último repetido gana.
	 */
	public static function sanitize_tiers( $raw, $floor = 2 ) {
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
			if ( $min < max( 1, (int) $floor ) || ! in_array( $type, self::TYPES, true ) || $value <= 0 ) {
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
	/**
	 * Porcentaje como texto según el idioma: «10%» en inglés, «10 %» (espacio duro) en español y la mayoría de idiomas.
	 * Filtro «escalonix_percent_separator» para cambiar el separador.
	 */
	public static function percent_sep() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$sep    = ( 0 === strpos( $locale, 'en' ) || 0 === strpos( $locale, 'ja' ) || 0 === strpos( $locale, 'zh' ) || 0 === strpos( $locale, 'ko' ) ) ? '' : "\u{00A0}";
		return (string) apply_filters( 'escalonix_percent_separator', $sep, $locale );
	}

	public static function percent_text( $pct ) {
		$pct = (float) $pct;
		return number_format_i18n( $pct, floor( $pct ) === $pct ? 0 : 1 ) . self::percent_sep() . '%';
	}

	public static function savings_percent( $base, $tier ) {
		$base = (float) $base;
		if ( $base <= 0 || empty( $tier ) ) {
			return 0.0;
		}
		return round( ( $base - self::unit_price( $base, $tier ) ) / $base * 100, 2 );
	}

	/** Precio como texto plano (sin HTML ni entidades como &#36;), para avisos, metas y listas. */
	public static function plain_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}
}
