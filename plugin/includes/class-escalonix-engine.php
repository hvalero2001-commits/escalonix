<?php
/**
 * Aplica los precios por escalón en el carrito (adaptado de TierCart_Engine, GPLv2+).
 * woocommerce_before_calculate_totals sirve para el carrito clásico, el de bloques (Store API) y el mini carrito.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Engine {

	private static $base = array();

	public static function init() {
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply' ), 20 );
	}

	public static function base_price( $product ) {
		$id = spl_object_id( $product );
		if ( ! isset( self::$base[ $id ] ) ) {
			self::$base[ $id ] = (float) $product->get_price( 'edit' );
		}
		return self::$base[ $id ];
	}

	/**
	 * Analiza el carrito. Cada línea puede tener varios descuentos (sus escalones y campañas); cada uno cuenta
	 * su cantidad en su propio grupo (por producto, por línea o mezclando productos de la campaña) y la línea
	 * se queda con el que deja el precio unitario más bajo. Los descuentos nunca se suman.
	 */
	public static function analyze( $cart ) {
		$items  = array();
		$groups = array();
		if ( ! $cart || ! is_callable( array( $cart, 'get_cart' ) ) ) {
			return compact( 'items', 'groups' );
		}
		$together = Escalonix_Settings::enabled( 'count_variations' );
		$lines    = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			if ( apply_filters( 'escalonix_skip_item', false, $item ) ) {
				continue;
			}
			$product = $item['data'];
			$cands   = Escalonix_Rules::candidates( $product );
			if ( ! $cands ) {
				continue;
			}
			$base  = self::base_price( $product );
			$own   = $together ? 'p_' . (int) $item['product_id'] : 'i_' . $key;
			$gkeys = array();
			foreach ( $cands as $c ) {
				$g = $c['key'] . '|' . ( empty( $c['mix'] ) ? $own : 'all' );
				if ( ! isset( $groups[ $g ] ) ) {
					if ( empty( $c['mix'] ) || '' === $c['label'] ) {
						$parent = wc_get_product( (int) $item['product_id'] );
						$label  = $parent ? $parent->get_name() : $product->get_name();
						$label  = empty( $c['mix'] ) ? $label : get_the_title( (int) $c['source'] );
					} else {
						$label = $c['label'];
					}
					$groups[ $g ] = array(
						'qty'   => 0,
						'bogo'  => empty( $c['bogo'] ) ? null : $c['bogo'],
						'lines' => array(),
						'free'  => array(),
						'tiers' => $c['tiers'],
						'label' => $label,
						'base'  => $base,
						'cand'  => $c,
						'used'  => false,
					);
				}
				$groups[ $g ]['qty']          += (int) $item['quantity'];
				$groups[ $g ]['lines'][ $key ] = $base;
				$gkeys[]                       = $g;
			}
			$lines[ $key ] = array(
				'base'  => $base,
				'qty'   => (int) $item['quantity'],
				'gkeys' => $gkeys,
			);
		}
		foreach ( $groups as $g => $group ) {
			$groups[ $g ]['tier'] = Escalonix_Calculator::find_tier( $group['tiers'], $group['qty'] );
			$groups[ $g ]['next'] = Escalonix_Calculator::next_tier( $group['tiers'], $group['qty'] );
			if ( $group['bogo'] ) {
				// «Llevá N, pagá M»: cada N unidades, N−M gratis; salen gratis las más baratas del grupo.
				$free  = intdiv( $group['qty'], $group['bogo']['buy'] ) * ( $group['bogo']['buy'] - $group['bogo']['pay'] );
				$bases = $group['lines'];
				asort( $bases, SORT_NUMERIC );
				foreach ( $bases as $k => $b ) {
					$f                          = min( $free, $lines[ $k ]['qty'] );
					$groups[ $g ]['free'][ $k ] = $f;
					$free                      -= $f;
				}
			}
		}
		foreach ( $lines as $key => $line ) {
			$chosen = $line['gkeys'][0];
			$tier   = null;
			$price  = $line['base'];
			foreach ( $line['gkeys'] as $g ) {
				if ( $groups[ $g ]['bogo'] ) {
					$f = isset( $groups[ $g ]['free'][ $key ] ) ? (int) $groups[ $g ]['free'][ $key ] : 0;
					if ( $f <= 0 || $line['qty'] <= 0 ) {
						continue;
					}
					$t = array(
						'min'   => (int) $groups[ $g ]['bogo']['buy'],
						'type'  => 'bogo',
						'value' => 0,
						'buy'   => (int) $groups[ $g ]['bogo']['buy'],
						'pay'   => (int) $groups[ $g ]['bogo']['pay'],
						'free'  => $f,
					);
					$p = round( $line['base'] * ( $line['qty'] - $f ) / $line['qty'], 6 );
				} else {
					$t = $groups[ $g ]['tier'];
					if ( ! $t ) {
						continue;
					}
					$p = Escalonix_Calculator::unit_price( $line['base'], $t );
				}
				if ( null === $tier || $p < $price - 0.000001 ) {
					$tier   = $t;
					$price  = $p;
					$chosen = $g;
				}
			}
			$groups[ $chosen ]['used'] = true;
			$items[ $key ]             = array(
				'group'  => $chosen,
				'base'   => $line['base'],
				'tier'   => $tier,
				'price'  => $tier ? $price : $line['base'],
				'label'  => $tier ? (string) $groups[ $chosen ]['cand']['label'] : '',
				'source' => $groups[ $chosen ]['cand']['source'],
			);
		}
		return compact( 'items', 'groups' );
	}

	public static function apply( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$analysis = self::analyze( $cart );
		$contents = $cart->get_cart();
		foreach ( $analysis['items'] as $key => $row ) {
			if ( isset( $contents[ $key ]['data'] ) ) {
				$contents[ $key ]['data']->set_price( $row['price'] );
			}
		}
	}

	/** Ahorro de un escalón siempre expresado en % del precio base. */
	public static function discount_label( $base, $tier ) {
		$pct      = Escalonix_Calculator::savings_percent( $base, $tier );
		return Escalonix_Calculator::percent_text( $pct );
	}

	public static function nudges( $cart = null ) {
		if ( null === $cart && function_exists( 'WC' ) && WC()->cart ) {
			$cart = WC()->cart;
		}
		$nudges = array();
		if ( ! $cart || ! Escalonix_Settings::enabled( 'show_nudge' ) ) {
			return $nudges;
		}
		$analysis = self::analyze( $cart );
		$template = Escalonix_Settings::get( 'nudge_text' );
		foreach ( $analysis['groups'] as $group ) {
			if ( ! empty( $group['bogo'] ) && ! empty( $group['used'] ) ) {
				$rest = $group['qty'] % $group['bogo']['buy'];
				if ( $rest > 0 ) {
					$missing  = $group['bogo']['buy'] - $rest;
					$gift     = $group['bogo']['buy'] - $group['bogo']['pay'];
					$nudges[] = array(
						/* translators: 1: units missing, 2: product or promotion name, 3: free units. */
						'message' => sprintf( _n( 'Add %1$d more of %2$s and get %3$d free.', 'Add %1$d more of %2$s and get %3$d free.', $missing, 'escalonix' ), $missing, wp_strip_all_tags( $group['label'] ), $gift ),
						'missing' => $missing,
					);
				}
				continue;
			}
			if ( empty( $group['next'] ) || empty( $group['used'] ) ) {
				continue;
			}
			$missing  = (int) $group['next']['min'] - (int) $group['qty'];
			$nudges[] = array(
				'message' => strtr(
					$template,
					array(
						'{qty}'      => (string) $missing,
						'{product}'  => wp_strip_all_tags( $group['label'] ),
						'{discount}' => self::discount_label( $group['base'], $group['next'] ),
					)
				),
				'missing' => $missing,
			);
		}
		return apply_filters( 'escalonix_nudges', $nudges, $cart );
	}

	public static function savings( $cart = null ) {
		if ( null === $cart && function_exists( 'WC' ) && WC()->cart ) {
			$cart = WC()->cart;
		}
		if ( ! $cart ) {
			return 0.0;
		}
		$total    = 0.0;
		$analysis = self::analyze( $cart );
		$contents = $cart->get_cart();
		foreach ( $analysis['items'] as $key => $row ) {
			$qty    = isset( $contents[ $key ]['quantity'] ) ? (int) $contents[ $key ]['quantity'] : 0;
			$total += max( 0, $row['base'] - $row['price'] ) * $qty;
		}
		return $total;
	}
}
