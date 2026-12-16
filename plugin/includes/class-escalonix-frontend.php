<?php
/**
 * Tienda: bloque de escalones en el producto (tarjetas / opciones / tabla), marca en la grilla,
 * aviso y precio tachado en el carrito clásico, contenedor para el carrito en bloques.
 * Presentación propia; ideas de formatos de «Tiered Pricing Table for WooCommerce» (GPLv2+);
 * aviso/carrito adaptados de TierCart (GPLv2+).
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Frontend {

	public static function init() {
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'product_block' ) );
		add_shortcode( 'escalonix', array( __CLASS__, 'shortcode' ) );
		add_action( 'woocommerce_after_shop_loop_item_title', array( __CLASS__, 'shop_badge' ), 15 );
		add_action( 'woocommerce_before_cart_table', array( __CLASS__, 'classic_nudges' ) );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'cart_item_price' ), 20, 3 );
		add_filter( 'render_block', array( __CLASS__, 'render_cart_block' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
	}

	/**
	 * Descuento desde la primera unidad (campaña «toda la tienda −50 %», por ejemplo): precio tachado en la
	 * grilla, la ficha y las variaciones. Solo en la tienda; el precio guardado del producto no cambia.
	 */
	public static function price_html( $html, $product ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! $product instanceof WC_Product || '' === $product->get_price() ) {
			return $html;
		}
		$r = Escalonix_Rules::resolve( $product );
		if ( empty( $r['tiers'] ) || 1 !== (int) $r['tiers'][0]['min'] ) {
			return $html;
		}
		$dt = self::display_tiers( array( $r['tiers'][0] ), self::tax_ratio( $product ) )[0];
		if ( $product->is_type( 'variable' ) ) {
			$min  = (float) $product->get_variation_price( 'min', true );
			$max  = (float) $product->get_variation_price( 'max', true );
			$dmin = Escalonix_Calculator::unit_price( $min, $dt );
			$dmax = Escalonix_Calculator::unit_price( $max, $dt );
			if ( $dmin >= $min && $dmax >= $max ) {
				return $html;
			}
			$out = $min === $max ? wc_format_sale_price( $min, $dmin ) : '<del aria-hidden="true">' . wc_format_price_range( $min, $max ) . '</del> <ins>' . wc_format_price_range( $dmin, $dmax ) . '</ins>';
			return $out . $product->get_price_suffix();
		}
		$base    = (float) wc_get_price_to_display( $product );
		$final   = Escalonix_Calculator::unit_price( $base, $dt );
		$regular = (float) $product->get_regular_price() > 0 ? (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) : $base;
		if ( $final >= $base ) {
			return $html;
		}
		return wc_format_sale_price( max( $regular, $base ), $final ) . $product->get_price_suffix();
	}

	public static function register_assets() {
		wp_register_style( 'escalonix', ESCALONIX_URL . 'assets/css/escalonix.css', array(), ESCALONIX_VERSION );
		wp_register_script( 'escalonix-product', ESCALONIX_URL . 'assets/js/escalonix-product.js', array( 'jquery' ), ESCALONIX_VERSION, true );
		wp_register_script( 'escalonix-blocks', ESCALONIX_URL . 'assets/js/escalonix-blocks.js', array( 'wp-data' ), ESCALONIX_VERSION, true );
	}

	/** Variables CSS de la tienda (colores y bordes desde Ajustes). */
	public static function style_vars() {
		$main   = sanitize_hex_color( Escalonix_Settings::get( 'color_main' ) );
		$accent = sanitize_hex_color( Escalonix_Settings::get( 'color_accent' ) );
		$radius = max( 0, min( 32, (int) Escalonix_Settings::get( 'radius' ) ) );
		return '--escalonix-main:' . ( $main ? $main : '#002E5A' ) . ';--escalonix-accent:' . ( $accent ? $accent : '#00C3ED' ) . ';--escalonix-r:' . $radius . 'px';
	}

	/** Precio base que ve el cliente (con o sin impuestos, según la tienda). Variable: el menor. */
	private static function display_base( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			return (float) $product->get_variation_price( 'min', true );
		}
		return (float) wc_get_price_to_display( $product );
	}

	/** Relación precio mostrado / precio guardado, para convertir montos fijos. */
	private static function tax_ratio( $product ) {
		$raw = $product->is_type( 'variable' ) ? (float) $product->get_variation_price( 'min', false ) : (float) $product->get_price();
		return $raw > 0 ? self::display_base( $product ) / $raw : 1.0;
	}

	/** Escalones en precio mostrado (los montos fijos se pasan por la misma relación de impuestos). */
	private static function display_tiers( $tiers, $ratio ) {
		$out = array();
		foreach ( $tiers as $t ) {
			$out[] = array(
				'min'   => (int) $t['min'],
				'type'  => $t['type'],
				'value' => 'percent' === $t['type'] ? (float) $t['value'] : (float) $t['value'] * $ratio,
			);
		}
		return $out;
	}

	private static function unit_text( $n ) {
		return 1 === (int) $n ? __( 'unit', 'escalonix' ) : Escalonix_Settings::get( 'unit_label' );
	}

	/** Ofertas «Llevá N, pagá M» como párrafos para la ficha. */
	private static function offers_html( $offers ) {
		$h = '';
		foreach ( $offers as $o ) {
			$gift = $o['buy'] - $o['pay'];
			/* translators: 1: units taken, 2: units paid. */
			$line = sprintf( __( 'Buy %1$d, pay %2$d.', 'escalonix' ), $o['buy'], $o['pay'] ) . ' ' . ( 1 === $gift ? __( 'The cheapest unit is free.', 'escalonix' ) : sprintf( /* translators: %d: free units. */ __( 'The %d cheapest units are free.', 'escalonix' ), $gift ) );
			if ( $o['mix'] ) {
				$line .= ' ' . __( 'Different products of this promotion add up to reach the quantity.', 'escalonix' );
			}
			$h .= ( '' !== $o['label'] ? '<p class="escalonix__campaign">' . esc_html( $o['label'] ) . '</p>' : '' ) . '<p class="escalonix__offer"><strong>' . esc_html( Escalonix_Campaigns::bogo_short( $o['buy'], $o['pay'] ) ) . '</strong> ' . esc_html( $line ) . '</p>';
		}
		return $h;
	}

	public static function block_html( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$resolved = Escalonix_Rules::resolve( $product );
		$tiers    = $resolved['tiers'];
		$offers   = $resolved['offers'];
		$base     = self::display_base( $product );
		if ( $base <= 0 || ( empty( $tiers ) && empty( $offers ) ) ) {
			return '';
		}
		if ( empty( $tiers ) || ( 1 === count( $tiers ) && 1 === (int) $tiers[0]['min'] ) ) {
			if ( empty( $offers ) ) {
				return ''; // Mismo descuento para cualquier cantidad: alcanza con el precio tachado.
			}
			wp_enqueue_style( 'escalonix' );
			return apply_filters( 'escalonix_block_html', '<div class="escalonix escalonix--offers" style="' . esc_attr( self::style_vars() ) . '">' . self::offers_html( $offers ) . '</div>', $product, $tiers );
		}
		wp_enqueue_style( 'escalonix' );
		wp_enqueue_script( 'escalonix-product' );

		$layout  = in_array( Escalonix_Settings::get( 'layout' ), array( 'tarjetas', 'opciones', 'tabla' ), true ) ? Escalonix_Settings::get( 'layout' ) : 'tarjetas';
		$dtiers  = self::display_tiers( $tiers, self::tax_ratio( $product ) );
		$best    = Escalonix_Settings::get( 'best_label' );
		$is_var  = $product->is_type( 'variable' );
		$starts1 = 1 === (int) $tiers[0]['min'];
		if ( $starts1 && 1 === count( $tiers ) ) {
			return ''; // Mismo descuento para cualquier cantidad: alcanza con el precio tachado.
		}
		$rows    = $starts1 ? array() : array( array( 'min' => 1, 'max' => (int) $tiers[0]['min'] - 1, 'tier' => null ) );
		$count   = count( $dtiers );
		foreach ( $dtiers as $i => $t ) {
			$rows[] = array( 'min' => $t['min'], 'max' => ( $i + 1 < $count ) ? $dtiers[ $i + 1 ]['min'] - 1 : 0, 'tier' => $t );
		}

		$data = array(
			'base'      => $base,
			'tiers'     => $dtiers,
			'clickQty'  => Escalonix_Settings::enabled( 'click_sets_qty' ),
			'updatePrice' => Escalonix_Settings::enabled( 'update_price' ),
			'isVariable'  => $is_var,
			'regularRow'  => ! $starts1,
			'unit'      => Escalonix_Settings::get( 'unit_label' ),
			'unitOne'   => __( 'unit', 'escalonix' ),
			'eachText'  => __( 'each', 'escalonix' ),
			'hintNext'  => __( 'Add {qty} more and pay {price} each ({discount} off).', 'escalonix' ),
			'hintBest'  => __( 'You are getting the best price: {price} each.', 'escalonix' ),
			'format'    => array(
				'decimals' => wc_get_price_decimals(),
				'dec'      => wc_get_price_decimal_separator(),
				'thou'     => wc_get_price_thousand_separator(),
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'pos'      => get_option( 'woocommerce_currency_pos', 'left' ),
				'trim'     => (bool) apply_filters( 'woocommerce_price_trim_zeros', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filtro de WooCommerce.
				'pctSep'   => Escalonix_Calculator::percent_sep(),
			),
		);

		$title = Escalonix_Settings::get( 'title' );
		$h     = '<div class="escalonix escalonix--' . esc_attr( $layout ) . '" style="' . esc_attr( self::style_vars() ) . '" data-escalonix="' . esc_attr( wp_json_encode( $data ) ) . '">';
		if ( ! empty( $resolved['label'] ) ) {
			$h .= '<p class="escalonix__campaign">' . esc_html( $resolved['label'] ) . '</p>';
		}
		if ( '' !== $title ) {
			$h .= '<p class="escalonix__title">' . esc_html( $title ) . ( $is_var ? ' <span class="escalonix__from">' . esc_html__( '(starting prices, depending on the selected option)', 'escalonix' ) . '</span>' : '' ) . '</p>';
		}

		if ( 'tabla' === $layout ) {
			$h .= '<table class="escalonix__table"><thead><tr><th scope="col">' . esc_html__( 'Quantity', 'escalonix' ) . '</th><th scope="col">' . esc_html__( 'Price each', 'escalonix' ) . '</th><th scope="col">' . esc_html__( 'You save', 'escalonix' ) . '</th></tr></thead><tbody>';
		} else {
			$h .= '<ul class="escalonix__list" role="list">';
		}

		foreach ( $rows as $i => $r ) {
			$unit  = Escalonix_Calculator::unit_price( $base, $r['tier'] );
			$save  = $r['tier'] ? Escalonix_Calculator::savings_percent( $base, $r['tier'] ) : 0;
			$range = $r['max'] > $r['min'] ? $r['min'] . '–' . $r['max'] : ( 0 === $r['max'] ? $r['min'] . '+' : (string) $r['min'] );
			$qty   = $range . ' ' . ( 1 === $r['min'] && 1 === $r['max'] ? __( 'unit', 'escalonix' ) : Escalonix_Settings::get( 'unit_label' ) );
			$label = $save > 0 ? '−' . Escalonix_Calculator::percent_text( $save ) : __( 'Regular price', 'escalonix' );
			$last  = ( $i === count( $rows ) - 1 ) && $i > 0;
			$attrs = ' data-min="' . esc_attr( $r['min'] ) . '" data-max="' . esc_attr( $r['max'] ) . '" data-i="' . esc_attr( $i ) . '"';
			if ( 'tabla' === $layout ) {
				$h .= '<tr class="escalonix__tier"' . $attrs . '><td>' . esc_html( $qty ) . '</td><td class="escalonix__price">' . wp_kses_post( wc_price( $unit ) ) . '</td><td class="escalonix__save">' . esc_html( $label ) . '</td></tr>';
			} else {
				$h .= '<li class="escalonix__tier' . ( $last ? ' escalonix__tier--best' : '' ) . '"' . $attrs . ( Escalonix_Settings::enabled( 'click_sets_qty' ) ? ' tabindex="0" role="button" aria-pressed="false"' : '' ) . '>';
				if ( $last && '' !== $best ) {
					$h .= '<span class="escalonix__flag">' . esc_html( $best ) . '</span>';
				}
				$h .= '<span class="escalonix__qty">' . esc_html( $qty ) . '</span>';
				$h .= '<span class="escalonix__price">' . wp_kses_post( wc_price( $unit ) ) . ' <small>' . esc_html__( 'each', 'escalonix' ) . '</small></span>';
				$h .= '<span class="escalonix__save' . ( $save > 0 ? '' : ' escalonix__save--none' ) . '">' . esc_html( $label ) . '</span>';
				$h .= '</li>';
			}
		}
		$h .= 'tabla' === $layout ? '</tbody></table>' : '</ul>';
		$h .= self::offers_html( $offers );
		if ( ! empty( $resolved['mix'] ) ) {
			$h .= '<p class="escalonix__mix">' . esc_html__( 'Different products of this promotion add up to reach the quantity.', 'escalonix' ) . '</p>';
		}
		$h .= '<p class="escalonix__hint" aria-live="polite"></p></div>';
		return apply_filters( 'escalonix_block_html', $h, $product, $tiers );
	}

	public static function product_block() {
		global $product;
		if ( Escalonix_Settings::enabled( 'show_on_product' ) && $product instanceof WC_Product ) {
			echo self::block_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado con partes escapadas.
		}
	}

	public static function shortcode( $atts ) {
		$atts   = shortcode_atts( array( 'id' => 0 ), $atts, 'escalonix' );
		$id     = absint( $atts['id'] );
		$target = $id ? wc_get_product( $id ) : ( isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof WC_Product ? $GLOBALS['product'] : null );
		return $target ? self::block_html( $target ) : '';
	}

	public static function shop_badge() {
		global $product;
		if ( ! Escalonix_Settings::enabled( 'show_badge' ) || ! $product instanceof WC_Product ) {
			return;
		}
		$resolved = Escalonix_Rules::resolve( $product );
		$tiers    = $resolved['tiers'];
		$base     = self::display_base( $product );
		if ( $base <= 0 ) {
			return;
		}
		if ( ! empty( $resolved['offers'] ) ) {
			// Oferta «Llevá N, pagá M»: su propia marca (además de la de escalones, si hay).
			$o = $resolved['offers'][0];
			wp_enqueue_style( 'escalonix' );
			echo '<span class="escalonix-badge escalonix-badge--offer" style="' . esc_attr( self::style_vars() ) . '">' . esc_html( ( '' !== $o['label'] ? $o['label'] . ' · ' : '' ) . Escalonix_Campaigns::bogo_short( $o['buy'], $o['pay'] ) ) . '</span>';
		}
		if ( empty( $tiers ) ) {
			return;
		}
		$last = end( $tiers );
		$pct  = Escalonix_Calculator::savings_percent( $base, self::display_tiers( array( $last ), self::tax_ratio( $product ) )[0] );
		if ( $pct <= 0 ) {
			return;
		}
		wp_enqueue_style( 'escalonix' );
		if ( 1 === count( $tiers ) && 1 === (int) $tiers[0]['min'] ) {
			// Descuento desde la primera unidad: «−50 %» (con la etiqueta de la campaña si tiene).
			$txt = trim( ( $resolved['label'] ? $resolved['label'] . ' · ' : '' ) . '−' . Escalonix_Calculator::percent_text( $pct ) );
		} else {
			$txt = strtr( Escalonix_Settings::get( 'badge_text' ), array( '{discount}' => Escalonix_Calculator::percent_text( $pct ) ) );
		}
		echo '<span class="escalonix-badge" style="' . esc_attr( self::style_vars() ) . '">' . esc_html( $txt ) . '</span>';
	}

	public static function classic_nudges() {
		$nudges = Escalonix_Engine::nudges();
		if ( ! $nudges ) {
			return;
		}
		wp_enqueue_style( 'escalonix' );
		foreach ( $nudges as $n ) {
			echo '<div class="woocommerce-info escalonix-nudge" role="status" style="' . esc_attr( self::style_vars() ) . '">' . esc_html( $n['message'] ) . '</div>';
		}
	}

	public static function cart_item_price( $price_html, $item, $key ) {
		if ( ! Escalonix_Settings::enabled( 'show_savings' ) || empty( $item['data'] ) || ! WC()->cart ) {
			return $price_html;
		}
		$analysis = Escalonix_Engine::analyze( WC()->cart );
		if ( empty( $analysis['items'][ $key ] ) ) {
			return $price_html;
		}
		$row = $analysis['items'][ $key ];
		if ( $row['price'] >= $row['base'] ) {
			return $price_html;
		}
		return wc_format_sale_price( wc_get_price_to_display( $item['data'], array( 'price' => $row['base'] ) ), wc_get_price_to_display( $item['data'], array( 'price' => $row['price'] ) ) );
	}

	public static function render_cart_block( $content, $block ) {
		if ( empty( $block['blockName'] ) || 'woocommerce/cart' !== $block['blockName'] || ! Escalonix_Settings::enabled( 'show_nudge' ) ) {
			return $content;
		}
		wp_enqueue_style( 'escalonix' );
		wp_enqueue_script( 'escalonix-blocks' );
		return '<div class="escalonix-blocks-nudge" aria-live="polite" style="' . esc_attr( self::style_vars() ) . '"></div>' . $content;
	}
}
