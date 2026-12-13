<?php
/**
 * Deja constancia del escalón aplicado en cada línea del pedido (admin, correos, «Mi cuenta», página de gracias).
 * Guarda los datos en una meta oculta (_ppc_tier) y un texto visible como meta normal del ítem, en el idioma
 * de la compra: así WooCommerce lo muestra y lo deja editar como cualquier otro dato del ítem.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Order {

	const META = '_ppc_tier';

	public static function init() {
		// Lo dispara tanto el checkout clásico como el de bloques (Store API).
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save' ), 10, 3 );
	}

	public static function save( $item, $cart_item_key, $values ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$analysis = PPC_Engine::analyze( WC()->cart );
		if ( empty( $analysis['items'][ $cart_item_key ]['tier'] ) ) {
			return;
		}
		$row  = $analysis['items'][ $cart_item_key ];
		$tier = $row['tier'];
		$qty  = isset( $values['quantity'] ) ? (int) $values['quantity'] : (int) $item->get_quantity();
		if ( $row['price'] >= $row['base'] ) {
			return;
		}
		$data = array(
			'min'   => (int) $tier['min'],
			'type'  => (string) $tier['type'],
			'value' => (float) $tier['value'],
			'base'  => (float) $row['base'],
			'price' => (float) $row['price'],
			'saved' => round( ( $row['base'] - $row['price'] ) * $qty, wc_get_price_decimals() ),
			'label' => isset( $row['label'] ) ? (string) $row['label'] : '',
			'buy'   => isset( $tier['buy'] ) ? (int) $tier['buy'] : 0,
			'pay'   => isset( $tier['pay'] ) ? (int) $tier['pay'] : 0,
			'free'  => isset( $tier['free'] ) ? (int) $tier['free'] : 0,
			'source' => isset( $row['source'] ) ? $row['source'] : 'product',
		);
		$item->add_meta_data( self::META, $data, true );
		if ( 'bogo' === $data['type'] ) {
			$key = __( 'Offer', 'precios-por-cantidad' );
		} else {
			$key = (int) $data['min'] > 1 ? __( 'Quantity discount', 'precios-por-cantidad' ) : __( 'Discount', 'precios-por-cantidad' );
		}
		$item->add_meta_data( $key, self::text( $data ), true );
	}

	/** Texto para mostrar: «−10 % desde 5 unidades · Semana de remeras · ahorro $ 238». */
	public static function text( $data ) {
		if ( 'bogo' === $data['type'] ) {
			/* translators: 1: units taken, 2: units paid. */
			$parts = array( sprintf( __( 'Buy %1$d, pay %2$d', 'precios-por-cantidad' ), (int) $data['buy'], (int) $data['pay'] ) );
			/* translators: %d: free units. */
			$parts[] = sprintf( _n( '%d free unit', '%d free units', (int) $data['free'], 'precios-por-cantidad' ), (int) $data['free'] );
		} else {
			$pct   = PPC_Calculator::savings_percent( $data['base'], $data );
			$parts = array( '−' . PPC_Calculator::percent_text( $pct ) );
		}
		if ( 'bogo' !== $data['type'] && (int) $data['min'] > 1 ) {
			/* translators: %d: minimum quantity. */
			$parts[] = sprintf( __( 'from %d units', 'precios-por-cantidad' ), (int) $data['min'] );
		}
		if ( ! empty( $data['label'] ) ) {
			$parts[] = $data['label'];
		}
		/* translators: %s: amount saved. */
		$parts[] = sprintf( __( 'saved %s', 'precios-por-cantidad' ), PPC_Calculator::plain_price( $data['saved'] ) );
		return apply_filters( 'ppc_order_item_text', implode( ' · ', $parts ), $data );
	}
}
