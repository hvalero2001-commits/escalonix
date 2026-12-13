<?php
/**
 * Vista previa en vivo en la página de Ajustes: muestra cómo se verá el producto con los ajustes
 * que se están editando (sin guardar), usando el mismo código que la tienda.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Preview {

	const ACTION = 'ppc_preview';

	public static function init() {
		add_action( 'woocommerce_admin_field_ppc_preview', array( __CLASS__, 'field' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	private static function is_settings_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo decide si cargar recursos.
		return isset( $_GET['page'], $_GET['tab'], $_GET['section'] ) && 'wc-settings' === $_GET['page'] && 'products' === $_GET['tab'] && PPC_Settings::SECTION === $_GET['section'];
	}

	public static function assets() {
		if ( ! self::is_settings_screen() ) {
			return;
		}
		PPC_Frontend::register_assets();
		wp_enqueue_style( 'ppc' );
		wp_enqueue_style( 'ppc-preview', PPC_URL . 'assets/css/ppc-preview.css', array( 'ppc' ), PPC_VERSION );
		wp_enqueue_script( 'ppc-preview', PPC_URL . 'assets/js/ppc-preview.js', array( 'jquery', 'ppc-product' ), PPC_VERSION, true );
		wp_localize_script(
			'ppc-preview',
			'ppcPreview',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::ACTION,
				'nonce'  => wp_create_nonce( self::ACTION ),
				'prefix' => PPC_Settings::PREFIX,
				'keys'   => array_keys( PPC_Settings::defaults() ),
			)
		);
	}

	/** Campo «ppc_preview» de la página de Ajustes. */
	public static function field() {
		echo '<tr class="ppc-preview-row"><td colspan="2"><aside id="ppc-preview" class="ppc-preview" aria-label="' . esc_attr__( 'Vista previa', 'precios-por-cantidad' ) . '">';
		echo '<p class="ppc-preview__head"><strong>' . esc_html__( 'Vista previa', 'precios-por-cantidad' ) . '</strong> <span>' . esc_html__( 'Cambiá la cantidad para probar. Se actualiza al editar; los cambios se aplican al guardar.', 'precios-por-cantidad' ) . '</span></p>';
		echo '<div class="ppc-preview__body">' . self::render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- armado con partes escapadas.
		echo '</aside></td></tr>';
	}

	/** Producto de muestra: el primero con escalones; si no hay, uno de ejemplo sin guardar. */
	private static function sample_product() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'fields'         => 'ids',
				'meta_key'       => PPC_Rules::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		// Preferir un producto simple: muestra el precio exacto, sin «desde».
		$found = null;
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || ! PPC_Rules::resolve( $p )['tiers'] ) {
				continue;
			}
			if ( $p->is_type( 'simple' ) ) {
				return array( $p, false );
			}
			$found = $found ? $found : $p;
		}
		if ( $found ) {
			return array( $found, false );
		}
		$product = new WC_Product_Simple();
		$product->set_name( __( 'Producto de ejemplo', 'precios-por-cantidad' ) );
		$product->set_regular_price( '1000' );
		$product->set_price( '1000' );
		return array( $product, true );
	}

	public static function sample_tiers( $result ) {
		$result['tiers'] = array(
			array( 'min' => 3, 'type' => 'percent', 'value' => 10 ),
			array( 'min' => 10, 'type' => 'percent', 'value' => 15 ),
			array( 'min' => 20, 'type' => 'percent', 'value' => 20 ),
		);
		return $result;
	}

	/** HTML de la vista previa: producto con precio, escalones y cantidad; marca de la tienda y aviso del carrito. */
	public static function render() {
		list( $product, $is_sample ) = self::sample_product();
		if ( $is_sample ) {
			add_filter( 'ppc_resolve_tiers', array( __CLASS__, 'sample_tiers' ) );
		}
		$tiers = PPC_Rules::resolve( $product )['tiers'];
		$block = PPC_Frontend::block_html( $product );
		$img   = $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail', false, array( 'class' => 'ppc-preview__img' ) ) : '<span class="ppc-preview__img ppc-preview__img--none" aria-hidden="true"></span>';

		$h  = '<div class="ppc-preview__product product"><div class="ppc-preview__media">' . $img . '</div><div class="summary">';
		$h .= '<p class="ppc-preview__name">' . esc_html( $product->get_name() ) . '</p>';
		$h .= '<p class="price">' . wp_kses_post( $product->get_price_html() ) . '</p>';
		$h .= PPC_Settings::enabled( 'show_on_product' ) ? $block : '<p class="ppc-preview__off">' . esc_html__( 'Los escalones están ocultos en la página del producto.', 'precios-por-cantidad' ) . '</p>';
		$h .= '<div class="cart" data-ppc-cart><label>' . esc_html__( 'Cantidad', 'precios-por-cantidad' ) . ' <input type="number" class="qty input-text" min="1" step="1" value="1"></label></div>';
		$h .= '</div></div>';

		// Marca en la tienda y aviso del carrito, con el texto y los colores actuales.
		$extras = '';
		if ( $tiers ) {
			$last = end( $tiers );
			$base = (float) wc_get_price_to_display( $product );
			$pct  = PPC_Calculator::savings_percent( $base, $last );
			$fmt  = function ( $x ) {
				return number_format_i18n( $x, floor( $x ) === $x ? 0 : 1 ) . "\u{00A0}%";
			};
			if ( PPC_Settings::enabled( 'show_badge' ) && $pct > 0 ) {
				$extras .= '<div class="ppc-preview__extra"><span class="ppc-preview__label">' . esc_html__( 'En la tienda', 'precios-por-cantidad' ) . '</span><span class="ppc-badge" style="' . esc_attr( PPC_Frontend::style_vars() ) . '">' . esc_html( strtr( PPC_Settings::get( 'badge_text' ), array( '{discount}' => $fmt( $pct ) ) ) ) . '</span></div>';
			}
			if ( PPC_Settings::enabled( 'show_nudge' ) ) {
				$first   = reset( $tiers );
				$missing = max( 1, (int) $first['min'] - 1 );
				$msg     = strtr(
					PPC_Settings::get( 'nudge_text' ),
					array(
						'{qty}'      => 1,
						'{product}'  => $product->get_name(),
						'{discount}' => $fmt( PPC_Calculator::savings_percent( $base, $first ) ),
					)
				);
				/* translators: %d: unidades en el carrito. */
				$extras .= '<div class="ppc-preview__extra"><span class="ppc-preview__label">' . esc_html( sprintf( __( 'En el carrito (con %d)', 'precios-por-cantidad' ), $missing ) ) . '</span><div class="woocommerce-info ppc-nudge" style="' . esc_attr( PPC_Frontend::style_vars() ) . '">' . esc_html( $msg ) . '</div></div>';
			}
		}
		if ( $is_sample ) {
			remove_filter( 'ppc_resolve_tiers', array( __CLASS__, 'sample_tiers' ) );
			$extras .= '<p class="ppc-preview__note">' . esc_html__( 'Producto de ejemplo: todavía no hay productos con escalones.', 'precios-por-cantidad' ) . '</p>';
		}
		return $h . $extras;
	}

	/** Recalcula la vista previa con los valores del formulario sin guardarlos. */
	public static function ajax() {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea campo por campo abajo.
		$values = isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array();
		foreach ( PPC_Settings::defaults() as $key => $default ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$v = is_string( $values[ $key ] ) ? $values[ $key ] : '';
			if ( 0 === strpos( $key, 'color_' ) ) {
				$v = sanitize_hex_color( $v ) ? sanitize_hex_color( $v ) : $default;
			} elseif ( 'radius' === $key ) {
				$v = (string) max( 0, min( 32, (int) $v ) );
			} elseif ( in_array( $default, array( 'yes', 'no' ), true ) ) {
				$v = 'yes' === $v ? 'yes' : 'no';
			} else {
				$v = sanitize_text_field( $v );
			}
			add_filter(
				'pre_option_' . PPC_Settings::PREFIX . $key,
				function () use ( $v ) {
					return $v;
				}
			);
		}
		wp_send_json_success( array( 'html' => self::render() ) );
	}
}
