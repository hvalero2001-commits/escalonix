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
			'source' => isset( $row['source'] ) ? $row['source'] : 'product',
		);
		$item->add_meta_data( self::META, $data, true );
		$key = (int) $data['min'] > 1 ? __( 'Quantity discount', 'precios-por-cantidad' ) : __( 'Discount', 'precios-por-cantidad' );
		$item->add_meta_data( $key, self::text( $data ), true );
	}

	/** Texto para mostrar: «−10 % desde 5 unidades · Semana de remeras · ahorro $ 238». */
	public static function text( $data ) {
		$pct   = PPC_Calculator::savings_percent( $data['base'], $data );
		$parts = array( '−' . PPC_Calculator::percent_text( $pct ) );
		if ( (int) $data['min'] > 1 ) {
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
