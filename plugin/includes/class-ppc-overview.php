<?php
/**
 * Menú «Precios por cantidad»: submenús «Productos con escalones» (solo los productos que tienen escalones
 * propios, con filtro por categoría y buscador) y «Ajustes». El menú en sí lo crea el tipo de contenido de campañas.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Overview {

	const SLUG = 'ppc-products';
	const CAP  = 'manage_woocommerce';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function parent() {
		return 'edit.php?post_type=' . PPC_Campaigns::CPT;
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => PPC_Campaigns::CPT, 'page' => self::SLUG ), $args ), admin_url( 'edit.php' ) );
	}

	public static function menu() {
		add_submenu_page( self::parent(), __( 'Products with their own tiers', 'precios-por-cantidad' ), __( 'Products with tiers', 'precios-por-cantidad' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
		add_submenu_page( self::parent(), __( 'Settings', 'precios-por-cantidad' ), __( 'Settings', 'precios-por-cantidad' ), self::CAP, 'admin.php?page=wc-settings&tab=products&section=' . PPC_Settings::SECTION );
	}

	public static function assets( $hook ) {
		if ( PPC_Campaigns::CPT . '_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'ppc-admin', PPC_URL . 'assets/css/ppc-admin.css', array(), PPC_VERSION );
		}
	}

	/** Escalones como texto corto: «5+ −10 % · 10+ −15 %». */
	public static function tiers_text( $tiers ) {
		$parts = array();
		foreach ( $tiers as $t ) {
			if ( 'percent' === $t['type'] ) {
				$off = '−' . PPC_Calculator::percent_text( $t['value'] );
			} elseif ( 'amount_off' === $t['type'] ) {
				$off = '−' . PPC_Calculator::plain_price( $t['value'] );
			} else {
				$off = PPC_Calculator::plain_price( $t['value'] );
			}
			$parts[] = $t['min'] . '+ ' . $off;
		}
		return implode( ' · ', $parts );
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtros de solo lectura.
		$cat    = isset( $_GET['ppc_cat'] ) ? sanitize_title( wp_unslash( $_GET['ppc_cat'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => 20,
			'paged'          => $paged,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- solo productos con escalones, en el admin.
			'meta_key'       => PPC_Rules::META,
		);
		if ( '' !== $cat ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filtro por categoría, en el admin.
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => array( $cat ),
				),
			);
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$q = new WP_Query( $args );

		echo '<div class="wrap ppc-overview"><h1>' . esc_html__( 'Products with their own tiers', 'precios-por-cantidad' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Products whose tiers were set in the product itself (Product data → Quantity pricing). Discounts for whole categories or the whole store are set in Campaigns.', 'precios-por-cantidad' ) . '</p>';

		echo '<form method="get" class="ppc-overview__filters"><input type="hidden" name="post_type" value="' . esc_attr( PPC_Campaigns::CPT ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<label class="screen-reader-text" for="ppc_cat">' . esc_html__( 'Category', 'precios-por-cantidad' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'product_cat',
				'name'            => 'ppc_cat',
				'id'              => 'ppc_cat',
				'value_field'     => 'slug',
				'selected'        => $cat,
				'show_option_all' => __( 'All categories', 'precios-por-cantidad' ),
				'hierarchical'    => true,
				'hide_empty'      => false,
			)
		);
		echo ' <label class="screen-reader-text" for="ppc_s">' . esc_html__( 'Search products', 'precios-por-cantidad' ) . '</label><input type="search" id="ppc_s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search products', 'precios-por-cantidad' ) . '"> ';
		submit_button( __( 'Filter', 'precios-por-cantidad' ), 'secondary', '', false );
		echo '</form>';

		/* translators: %d: number of products. */
		echo '<p class="ppc-overview__count">' . esc_html( sprintf( _n( '%d product in this list.', '%d products in this list.', (int) $q->found_posts, 'precios-por-cantidad' ), (int) $q->found_posts ) ) . '</p>';
		echo '<table class="wp-list-table widefat fixed striped ppc-overview__table"><thead><tr><th scope="col" class="column-primary">' . esc_html__( 'Product', 'precios-por-cantidad' ) . '</th><th scope="col">' . esc_html__( 'Categories', 'precios-por-cantidad' ) . '</th><th scope="col" class="ppc-col-price">' . esc_html__( 'Price', 'precios-por-cantidad' ) . '</th><th scope="col">' . esc_html__( 'Tiers', 'precios-por-cantidad' ) . '</th></tr></thead><tbody>';
		if ( ! $q->posts ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No product has its own tiers yet.', 'precios-por-cantidad' ) . '</td></tr>';
		}
		foreach ( $q->posts as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$base = PPC_Rules::raw_base( $p );
			$cats = wp_strip_all_tags( wc_get_product_category_list( $id, ', ' ) );
			echo '<tr><td class="column-primary"><strong><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $p->get_name() ) . '</a></strong>' . ( $p->is_type( 'variable' ) ? ' <span class="ppc-overview__type">' . esc_html__( 'variable', 'precios-por-cantidad' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $cats ? $cats : '–' ) . '</td><td class="ppc-col-price">' . ( $base > 0 ? wp_kses_post( wc_price( $base ) ) : '–' ) . '</td>';
			echo '<td><span class="ppc-overview__tiers">' . esc_html( self::tiers_text( PPC_Rules::product_tiers( $id ) ) ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
		if ( $q->max_num_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => (int) $q->max_num_pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}
}
