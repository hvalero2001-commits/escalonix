<?php
/**
 * Menú «Precios por cantidad»: submenús «Productos con escalones» (solo los productos que tienen escalones
 * propios, con filtro por categoría y buscador) y «Ajustes». El menú en sí lo crea el tipo de contenido de campañas.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Overview {

	const SLUG = 'escalonix-products';
	const CAP  = 'manage_woocommerce';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function parent() {
		return 'edit.php?post_type=' . Escalonix_Campaigns::CPT;
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => Escalonix_Campaigns::CPT, 'page' => self::SLUG ), $args ), admin_url( 'edit.php' ) );
	}

	public static function menu() {
		add_submenu_page( self::parent(), __( 'Products with their own tiers', 'escalonix' ), __( 'Products with tiers', 'escalonix' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
		add_submenu_page( self::parent(), __( 'Settings', 'escalonix' ), __( 'Settings', 'escalonix' ), self::CAP, 'admin.php?page=wc-settings&tab=products&section=' . Escalonix_Settings::SECTION );
	}

	public static function assets( $hook ) {
		if ( Escalonix_Campaigns::CPT . '_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'escalonix-admin', ESCALONIX_URL . 'assets/css/escalonix-admin.css', array(), ESCALONIX_VERSION );
		}
	}

	/** Escalones como texto corto: «5+ −10 % · 10+ −15 %». */
	public static function tiers_text( $tiers ) {
		$parts = array();
		foreach ( $tiers as $t ) {
			if ( 'percent' === $t['type'] ) {
				$off = '−' . Escalonix_Calculator::percent_text( $t['value'] );
			} elseif ( 'amount_off' === $t['type'] ) {
				$off = '−' . Escalonix_Calculator::plain_price( $t['value'] );
			} else {
				$off = Escalonix_Calculator::plain_price( $t['value'] );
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
		$cat    = isset( $_GET['escalonix_cat'] ) ? sanitize_title( wp_unslash( $_GET['escalonix_cat'] ) ) : '';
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
			'meta_key'       => Escalonix_Rules::META,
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

		echo '<div class="wrap escalonix-overview"><h1>' . esc_html__( 'Products with their own tiers', 'escalonix' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Products whose tiers were set in the product itself (Product data → Quantity pricing). Discounts for whole categories or the whole store are set in Campaigns.', 'escalonix' ) . '</p>';

		echo '<form method="get" class="escalonix-overview__filters"><input type="hidden" name="post_type" value="' . esc_attr( Escalonix_Campaigns::CPT ) . '"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<label class="screen-reader-text" for="escalonix_cat">' . esc_html__( 'Category', 'escalonix' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'product_cat',
				'name'            => 'escalonix_cat',
				'id'              => 'escalonix_cat',
				'value_field'     => 'slug',
				'selected'        => $cat,
				'show_option_all' => __( 'All categories', 'escalonix' ),
				'hierarchical'    => true,
				'hide_empty'      => false,
			)
		);
		echo ' <label class="screen-reader-text" for="escalonix_s">' . esc_html__( 'Search products', 'escalonix' ) . '</label><input type="search" id="escalonix_s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search products', 'escalonix' ) . '"> ';
		submit_button( __( 'Filter', 'escalonix' ), 'secondary', '', false );
		echo '</form>';

		/* translators: %d: number of products. */
		echo '<p class="escalonix-overview__count">' . esc_html( sprintf( _n( '%d product in this list.', '%d products in this list.', (int) $q->found_posts, 'escalonix' ), (int) $q->found_posts ) ) . '</p>';
		echo '<table class="wp-list-table widefat fixed striped escalonix-overview__table"><thead><tr><th scope="col" class="column-primary">' . esc_html__( 'Product', 'escalonix' ) . '</th><th scope="col">' . esc_html__( 'Categories', 'escalonix' ) . '</th><th scope="col" class="escalonix-col-price">' . esc_html__( 'Price', 'escalonix' ) . '</th><th scope="col">' . esc_html__( 'Tiers', 'escalonix' ) . '</th></tr></thead><tbody>';
		if ( ! $q->posts ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No product has its own tiers yet.', 'escalonix' ) . '</td></tr>';
		}
		foreach ( $q->posts as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$base = Escalonix_Rules::raw_base( $p );
			$cats = wp_strip_all_tags( wc_get_product_category_list( $id, ', ' ) );
			echo '<tr><td class="column-primary"><strong><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $p->get_name() ) . '</a></strong>' . ( $p->is_type( 'variable' ) ? ' <span class="escalonix-overview__type">' . esc_html__( 'variable', 'escalonix' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $cats ? $cats : '–' ) . '</td><td class="escalonix-col-price">' . ( $base > 0 ? wp_kses_post( wc_price( $base ) ) : '–' ) . '</td>';
			echo '<td><span class="escalonix-overview__tiers">' . esc_html( self::tiers_text( Escalonix_Rules::product_tiers( $id ) ) ) . '</span></td></tr>';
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
