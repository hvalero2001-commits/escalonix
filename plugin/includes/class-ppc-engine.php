<?php
/**
 * Aplica los precios por escalón en el carrito (adaptado de TierCart_Engine, GPLv2+).
 * woocommerce_before_calculate_totals sirve para el carrito clásico, el de bloques (Store API) y el mini carrito.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Engine {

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

	public static function analyze( $cart ) {
		$items  = array();
		$groups = array();
		if ( ! $cart || ! is_callable( array( $cart, 'get_cart' ) ) ) {
			return compact( 'items', 'groups' );
		}
		$together = PPC_Settings::enabled( 'count_variations' );
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			if ( apply_filters( 'ppc_skip_item', false, $item ) ) {
				continue;
			}
			$product  = $item['data'];
			$resolved = PPC_Rules::resolve( $product );
			if ( empty( $resolved['tiers'] ) ) {
				continue;
			}
			$group = $resolved['group'];
			if ( null === $group || '' === $group ) {
				$group = $together ? 'p_' . (int) $item['product_id'] : 'i_' . $key;
			}
			if ( ! isset( $groups[ $group ] ) ) {
				$parent           = wc_get_product( (int) $item['product_id'] );
				$groups[ $group ] = array(
					'qty'   => 0,
					'tiers' => $resolved['tiers'],
					'label' => $resolved['label'] ? $resolved['label'] : ( $parent ? $parent->get_name() : $product->get_name() ),
					'base'  => self::base_price( $product ),
				);
			}
			$groups[ $group ]['qty'] += (int) $item['quantity'];
			$items[ $key ]            = array( 'group' => $group, 'base' => self::base_price( $product ) );
		}
		foreach ( $groups as $g => $group ) {
			$groups[ $g ]['tier'] = PPC_Calculator::find_tier( $group['tiers'], $group['qty'] );
			$groups[ $g ]['next'] = PPC_Calculator::next_tier( $group['tiers'], $group['qty'] );
		}
		foreach ( $items as $key => $row ) {
			$tier                   = $groups[ $row['group'] ]['tier'];
			$items[ $key ]['tier']  = $tier;
			$items[ $key ]['price'] = PPC_Calculator::unit_price( $row['base'], $tier );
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
		$pct      = PPC_Calculator::savings_percent( $base, $tier );
		$decimals = ( floor( $pct ) === $pct ) ? 0 : 1;
		return number_format_i18n( $pct, $decimals ) . "\u{00A0}%";
	}

	public static function nudges( $cart = null ) {
		if ( null === $cart && function_exists( 'WC' ) && WC()->cart ) {
			$cart = WC()->cart;
		}
		$nudges = array();
		if ( ! $cart || ! PPC_Settings::enabled( 'show_nudge' ) ) {
			return $nudges;
		}
		$analysis = self::analyze( $cart );
		$template = PPC_Settings::get( 'nudge_text' );
		foreach ( $analysis['groups'] as $group ) {
			if ( empty( $group['next'] ) ) {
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
		return apply_filters( 'ppc_nudges', $nudges, $cart );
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
