<?php
/**
 * Pestaña «Precios por cantidad» en Datos del producto (adaptado de TierCart_Admin, GPLv2+; sin avisos de terceros).
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Admin {

	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
	}

	/** Columna «Por cantidad» en Productos: cuántos escalones tiene y el mayor descuento. */
	public static function column( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'price' === $k ) {
				$out['ppc'] = __( 'Por cantidad', 'precios-por-cantidad' );
			}
		}
		if ( ! isset( $out['ppc'] ) ) {
			$out['ppc'] = __( 'Por cantidad', 'precios-por-cantidad' );
		}
		return $out;
	}

	public static function column_value( $col, $post_id ) {
		if ( 'ppc' !== $col ) {
			return;
		}
		$tiers = PPC_Rules::product_tiers( $post_id );
		$p     = wc_get_product( $post_id );
		if ( ! $tiers || ! $p ) {
			echo '<span aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__( 'Sin escalones', 'precios-por-cantidad' ) . '</span>';
			return;
		}
		$base = $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min', false ) : (float) $p->get_price();
		$pct  = PPC_Calculator::savings_percent( $base, end( $tiers ) );
		/* translators: 1: cantidad de escalones, 2: mayor descuento. */
		echo esc_html( sprintf( _n( '%1$d escalón · hasta −%2$s', '%1$d escalones · hasta −%2$s', count( $tiers ), 'precios-por-cantidad' ), count( $tiers ), number_format_i18n( $pct, floor( $pct ) === $pct ? 0 : 1 ) . "\u{00A0}%" ) );
	}

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ppc-admin', PPC_URL . 'assets/css/ppc-admin.css', array(), PPC_VERSION );
		wp_enqueue_script( 'ppc-admin', PPC_URL . 'assets/js/ppc-admin.js', array(), PPC_VERSION, true );
	}

	public static function tab( $tabs ) {
		$tabs['ppc'] = array(
			'label'    => __( 'Precios por cantidad', 'precios-por-cantidad' ),
			'target'   => 'ppc_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	public static function type_labels() {
		return array(
			'percent'     => __( '% de descuento', 'precios-por-cantidad' ),
			'amount_off'  => __( 'Monto menos por unidad', 'precios-por-cantidad' ),
			'fixed_price' => __( 'Precio fijo por unidad', 'precios-por-cantidad' ),
		);
	}

	private static function row( $i, $tier ) {
		$min   = isset( $tier['min'] ) ? (string) $tier['min'] : '';
		$type  = isset( $tier['type'] ) ? (string) $tier['type'] : 'percent';
		$value = isset( $tier['value'] ) ? wc_format_localized_decimal( $tier['value'] ) : '';
		$base  = 'ppc_tiers[' . $i . ']';
		echo '<tr class="ppc-row"><td><input type="number" min="2" step="1" name="' . esc_attr( $base . '[min]' ) . '" value="' . esc_attr( $min ) . '" aria-label="' . esc_attr__( 'Desde (unidades)', 'precios-por-cantidad' ) . '"></td><td><select name="' . esc_attr( $base . '[type]' ) . '" aria-label="' . esc_attr__( 'Tipo', 'precios-por-cantidad' ) . '">';
		foreach ( self::type_labels() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td><td><input type="text" class="wc_input_decimal" name="' . esc_attr( $base . '[value]' ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr__( 'Valor', 'precios-por-cantidad' ) . '"></td><td><button type="button" class="button-link ppc-remove">' . esc_html__( 'Quitar', 'precios-por-cantidad' ) . '</button></td></tr>';
	}

	public static function panel() {
		global $post;
		$tiers = $post ? PPC_Rules::product_tiers( $post->ID ) : array();
		echo '<div id="ppc_product_data" class="panel woocommerce_options_panel hidden"><div class="options_group ppc-panel">';
		wp_nonce_field( 'ppc_save_tiers', 'ppc_tiers_nonce' );
		echo '<p>' . esc_html__( 'Indicá desde qué cantidad empieza cada descuento. Se aplica a todas las unidades de este producto en el carrito.', 'precios-por-cantidad' ) . '</p>';
		echo '<table class="widefat striped ppc-table"><thead><tr><th>' . esc_html__( 'Desde (unidades)', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Tipo', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Valor', 'precios-por-cantidad' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Acciones', 'precios-por-cantidad' ) . '</span></th></tr></thead><tbody>';
		if ( $tiers ) {
			foreach ( $tiers as $i => $tier ) {
				self::row( $i, $tier );
			}
		} else {
			self::row( 0, array() );
		}
		echo '</tbody></table><p><button type="button" class="button ppc-add">' . esc_html__( 'Agregar escalón', 'precios-por-cantidad' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( '% de descuento: 10 = 10 % menos (se recalcula solo si cambia el precio). Monto menos: se descuenta de cada unidad. Precio fijo: lo que se paga por unidad desde esa cantidad.', 'precios-por-cantidad' ) . '</p>';
		echo '</div></div>';
	}

	public static function save( $product ) {
		if ( ! isset( $_POST['ppc_tiers_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ppc_tiers_nonce'] ) ), 'ppc_save_tiers' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$raw  = isset( $_POST['ppc_tiers'] ) ? wp_unslash( $_POST['ppc_tiers'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea campo por campo abajo.
		$rows = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $row ) {
				if ( is_array( $row ) ) {
					$rows[] = array(
						'min'   => isset( $row['min'] ) ? absint( $row['min'] ) : 0,
						'type'  => isset( $row['type'] ) ? sanitize_key( $row['type'] ) : 'percent',
						'value' => isset( $row['value'] ) ? wc_format_decimal( sanitize_text_field( $row['value'] ) ) : '',
					);
				}
			}
		}
		$tiers = PPC_Calculator::sanitize_tiers( $rows );
		if ( $tiers ) {
			$product->update_meta_data( PPC_Rules::META, $tiers );
		} else {
			$product->delete_meta_data( PPC_Rules::META );
		}
	}
}
