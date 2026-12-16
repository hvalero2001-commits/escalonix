<?php
/**
 * Pestaña «Precios por cantidad» en Datos del producto (adaptado de TierCart_Admin, GPLv2+; sin avisos de terceros).
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Admin {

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
				$out['escalonix'] = __( 'Quantity tiers', 'escalonix' );
			}
		}
		if ( ! isset( $out['escalonix'] ) ) {
			$out['escalonix'] = __( 'Quantity tiers', 'escalonix' );
		}
		return $out;
	}

	public static function column_value( $col, $post_id ) {
		if ( 'escalonix' !== $col ) {
			return;
		}
		$tiers = Escalonix_Rules::product_tiers( $post_id );
		$p     = wc_get_product( $post_id );
		if ( ! $tiers || ! $p ) {
			echo '<span aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__( 'No tiers', 'escalonix' ) . '</span>';
			return;
		}
		$base = $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min', false ) : (float) $p->get_price();
		$pct  = Escalonix_Calculator::savings_percent( $base, end( $tiers ) );
		/* translators: 1: cantidad de escalones, 2: mayor descuento. */
		echo esc_html( sprintf( _n( '%1$d tier · up to −%2$s', '%1$d tiers · up to −%2$s', count( $tiers ), 'escalonix' ), count( $tiers ), Escalonix_Calculator::percent_text( $pct ) ) );
	}

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		if ( 'edit.php' === $hook ) {
			// Listado de productos: ancho de la columna «Por cantidad» (sin esto el tema de admin la deja en 0 y el texto se apila).
			wp_register_style( 'escalonix-admin-list', false, array(), ESCALONIX_VERSION );
			wp_enqueue_style( 'escalonix-admin-list' );
			wp_add_inline_style( 'escalonix-admin-list', '.wp-list-table .column-escalonix{width:7em}@media screen and (max-width:782px){.wp-list-table .column-escalonix{width:auto}}' );
			return;
		}
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'escalonix-admin', ESCALONIX_URL . 'assets/css/escalonix-admin.css', array(), ESCALONIX_VERSION );
		wp_enqueue_script( 'escalonix-admin', ESCALONIX_URL . 'assets/js/escalonix-admin.js', array(), ESCALONIX_VERSION, true );
	}

	public static function tab( $tabs ) {
		$tabs['escalonix'] = array(
			'label'    => __( 'Quantity pricing', 'escalonix' ),
			'target'   => 'escalonix_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	public static function type_labels() {
		return array(
			'percent'     => __( '% off', 'escalonix' ),
			'amount_off'  => __( 'Amount off per unit', 'escalonix' ),
			'fixed_price' => __( 'Fixed price per unit', 'escalonix' ),
		);
	}

	public static function row( $i, $tier, $floor = 2 ) {
		$min   = isset( $tier['min'] ) ? (string) $tier['min'] : '';
		$type  = isset( $tier['type'] ) ? (string) $tier['type'] : 'percent';
		$value = isset( $tier['value'] ) ? wc_format_localized_decimal( $tier['value'] ) : '';
		$base  = 'escalonix_tiers[' . $i . ']';
		echo '<tr class="escalonix-row"><td><input type="number" min="' . esc_attr( (int) $floor ) . '" step="1" name="' . esc_attr( $base . '[min]' ) . '" value="' . esc_attr( $min ) . '" aria-label="' . esc_attr__( 'From (units)', 'escalonix' ) . '"></td><td><select name="' . esc_attr( $base . '[type]' ) . '" aria-label="' . esc_attr__( 'Type', 'escalonix' ) . '">';
		foreach ( self::type_labels() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td><td><input type="text" class="wc_input_decimal" name="' . esc_attr( $base . '[value]' ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr__( 'Value', 'escalonix' ) . '"></td><td><button type="button" class="button-link escalonix-remove">' . esc_html__( 'Remove', 'escalonix' ) . '</button></td></tr>';
	}

	public static function panel() {
		global $post;
		$tiers = $post ? Escalonix_Rules::product_tiers( $post->ID ) : array();
		echo '<div id="escalonix_product_data" class="panel woocommerce_options_panel hidden"><div class="options_group escalonix-panel">';
		wp_nonce_field( 'escalonix_save_tiers', 'escalonix_tiers_nonce' );
		echo '<p>' . esc_html__( 'Set the quantity at which each discount starts. It applies to every unit of this product in the cart.', 'escalonix' ) . '</p>';
		echo '<table class="widefat striped escalonix-table"><thead><tr><th>' . esc_html__( 'From (units)', 'escalonix' ) . '</th><th>' . esc_html__( 'Type', 'escalonix' ) . '</th><th>' . esc_html__( 'Value', 'escalonix' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'escalonix' ) . '</span></th></tr></thead><tbody>';
		if ( $tiers ) {
			foreach ( $tiers as $i => $tier ) {
				self::row( $i, $tier );
			}
		} else {
			self::row( 0, array() );
		}
		echo '</tbody></table><p><button type="button" class="button escalonix-add">' . esc_html__( 'Add tier', 'escalonix' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( '% off: 10 = 10% less (recalculated automatically if the price changes). Amount off: subtracted from each unit. Fixed price: what each unit costs from that quantity on.', 'escalonix' ) . '</p>';
		echo '</div></div>';
	}

	public static function save( $product ) {
		if ( ! isset( $_POST['escalonix_tiers_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['escalonix_tiers_nonce'] ) ), 'escalonix_save_tiers' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$tiers = self::tiers_from_post();
		if ( $tiers ) {
			$product->update_meta_data( Escalonix_Rules::META, $tiers );
		} else {
			$product->delete_meta_data( Escalonix_Rules::META );
		}
	}

	/**
	 * Escalones enviados en escalonix_tiers[] (pestaña del producto o carga masiva), saneados.
	 * Quien llama ya verificó el nonce y los permisos.
	 */
	public static function tiers_from_post( $floor = 2 ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verificado por quien llama.
		$raw  = isset( $_POST['escalonix_tiers'] ) ? wp_unslash( $_POST['escalonix_tiers'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea campo por campo abajo.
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
		// phpcs:enable
		return Escalonix_Calculator::sanitize_tiers( $rows, $floor );
	}
}
