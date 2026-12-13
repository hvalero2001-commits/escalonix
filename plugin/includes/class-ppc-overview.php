<?php
/**
 * Menú propio «Precios por cantidad» → Resumen: qué productos tienen escalones, filtros por categoría,
 * y carga masiva (aplicar, copiar o quitar escalones en varios productos a la vez).
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Overview {

	const SLUG   = 'ppc';
	const ACTION = 'ppc_bulk';
	const CAP    = 'manage_woocommerce';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Quantity pricing', 'precios-por-cantidad' ),
			__( 'Quantity pricing', 'precios-por-cantidad' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-tag',
			56
		);
		add_submenu_page( self::SLUG, __( 'Overview', 'precios-por-cantidad' ), __( 'Overview', 'precios-por-cantidad' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'precios-por-cantidad' ), __( 'Settings', 'precios-por-cantidad' ), self::CAP, 'admin.php?page=wc-settings&tab=products&section=' . PPC_Settings::SECTION );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ppc-admin', PPC_URL . 'assets/css/ppc-admin.css', array(), PPC_VERSION );
		wp_enqueue_script( 'ppc-admin', PPC_URL . 'assets/js/ppc-admin.js', array(), PPC_VERSION, true );
		wp_enqueue_script( 'ppc-overview', PPC_URL . 'assets/js/ppc-overview.js', array(), PPC_VERSION, true );
		wp_localize_script(
			'ppc-overview',
			'ppcOverview',
			array(
				'confirmRemove' => __( 'Remove the tiers from these products? This cannot be undone.', 'precios-por-cantidad' ),
				'noneSelected'  => __( 'Select at least one product, or choose «All products in this list».', 'precios-por-cantidad' ),
			)
		);
	}

	/** Filtros de la lista (GET), saneados. */
	private static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtros de solo lectura.
		$cat    = isset( $_GET['ppc_cat'] ) ? sanitize_title( wp_unslash( $_GET['ppc_cat'] ) ) : '';
		$status = isset( $_GET['ppc_status'] ) ? sanitize_key( wp_unslash( $_GET['ppc_status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( ! in_array( $status, array( 'with', 'without' ), true ) ) {
			$status = '';
		}
		return compact( 'cat', 'status', 'search', 'paged' );
	}

	/** Consulta de productos simples y variables según los filtros. */
	private static function query_args( $f, $per_page ) {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => $per_page,
			'paged'          => $f['paged'],
			'orderby'        => 'title',
			'order'          => 'ASC',
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filtro por tipo y categoría, solo en el admin.
			'tax_query'      => array(
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => array( 'simple', 'variable' ),
				),
			),
		);
		if ( '' !== $f['cat'] ) {
			$args['tax_query'][] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => array( $f['cat'] ),
				'include_children' => true,
			);
		}
		if ( '' !== $f['search'] ) {
			$args['s'] = $f['search'];
		}
		if ( 'with' === $f['status'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- solo en el admin.
			$args['meta_query'] = array( array( 'key' => PPC_Rules::META, 'compare' => 'EXISTS' ) );
		} elseif ( 'without' === $f['status'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- solo en el admin.
			$args['meta_query'] = array( array( 'key' => PPC_Rules::META, 'compare' => 'NOT EXISTS' ) );
		}
		return $args;
	}

	private static function count_with_tiers() {
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- contador del admin.
				'meta_key'       => PPC_Rules::META,
			)
		);
		return (int) $q->found_posts;
	}

	/** Escalones como texto corto: «5+ −10 % · 10+ −15 %». */
	public static function tiers_text( $tiers, $base ) {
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
		$f        = self::filters();
		$per_page = 20;
		$q        = new WP_Query( self::query_args( $f, $per_page ) );
		$total    = (int) $q->found_posts;
		$pages    = (int) $q->max_num_pages;
		$with     = self::count_with_tiers();

		echo '<div class="wrap ppc-overview"><h1 class="wp-heading-inline">' . esc_html__( 'Quantity pricing', 'precios-por-cantidad' ) . '</h1>';
		echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . PPC_Settings::SECTION ) ) . '">' . esc_html__( 'Settings', 'precios-por-cantidad' ) . '</a><hr class="wp-header-end">';

		// Aviso tras una acción masiva (PRG).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo muestra el resultado.
		if ( isset( $_GET['ppc_done'], $_GET['ppc_n'] ) ) {
			$n    = absint( $_GET['ppc_n'] );
			$done = sanitize_key( wp_unslash( $_GET['ppc_done'] ) );
			/* translators: %d: number of products. */
			$msg = 'removed' === $done ? _n( 'Tiers removed from %d product.', 'Tiers removed from %d products.', $n, 'precios-por-cantidad' ) : _n( 'Tiers applied to %d product.', 'Tiers applied to %d products.', $n, 'precios-por-cantidad' );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( $msg, $n ) ) . '</p></div>';
		}
		if ( isset( $_GET['ppc_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Nothing was changed: check the tiers and the selected products.', 'precios-por-cantidad' ) . '</p></div>';
		}
		// phpcs:enable

		/* translators: %d: number of products. */
		echo '<p class="ppc-overview__stats">' . esc_html( sprintf( _n( '%d product has quantity tiers.', '%d products have quantity tiers.', $with, 'precios-por-cantidad' ), $with ) ) . '</p>';

		// Filtros (GET).
		echo '<form method="get" class="ppc-overview__filters"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<label class="screen-reader-text" for="ppc_cat">' . esc_html__( 'Category', 'precios-por-cantidad' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'product_cat',
				'name'            => 'ppc_cat',
				'id'              => 'ppc_cat',
				'value_field'     => 'slug',
				'selected'        => $f['cat'],
				'show_option_all' => __( 'All categories', 'precios-por-cantidad' ),
				'hierarchical'    => true,
				'show_count'      => true,
				'hide_empty'      => false,
			)
		);
		echo '<label class="screen-reader-text" for="ppc_status">' . esc_html__( 'Tiers', 'precios-por-cantidad' ) . '</label><select name="ppc_status" id="ppc_status">';
		foreach ( array( '' => __( 'With and without tiers', 'precios-por-cantidad' ), 'with' => __( 'With tiers', 'precios-por-cantidad' ), 'without' => __( 'Without tiers', 'precios-por-cantidad' ) ) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['status'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label class="screen-reader-text" for="ppc_s">' . esc_html__( 'Search products', 'precios-por-cantidad' ) . '</label><input type="search" id="ppc_s" name="s" value="' . esc_attr( $f['search'] ) . '" placeholder="' . esc_attr__( 'Search products', 'precios-por-cantidad' ) . '"> ';
		submit_button( __( 'Filter', 'precios-por-cantidad' ), 'secondary', '', false );
		echo '</form>';

		// Lista + carga masiva (POST).
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ppc-overview__bulk" id="ppc-bulk-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION, 'ppc_bulk_nonce' );
		foreach ( array( 'ppc_cat' => $f['cat'], 'ppc_status' => $f['status'], 's' => $f['search'] ) as $k => $v ) {
			echo '<input type="hidden" name="filter_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}

		/* translators: %d: number of products. */
		echo '<p class="ppc-overview__count">' . esc_html( sprintf( _n( '%d product in this list.', '%d products in this list.', $total, 'precios-por-cantidad' ), $total ) ) . '</p>';
		echo '<table class="wp-list-table widefat fixed striped ppc-overview__table"><thead><tr><td class="manage-column column-cb check-column"><label class="screen-reader-text" for="ppc-all">' . esc_html__( 'Select all', 'precios-por-cantidad' ) . '</label><input type="checkbox" id="ppc-all"></td>';
		echo '<th scope="col" class="column-primary">' . esc_html__( 'Product', 'precios-por-cantidad' ) . '</th><th scope="col">' . esc_html__( 'Categories', 'precios-por-cantidad' ) . '</th><th scope="col" class="ppc-col-price">' . esc_html__( 'Price', 'precios-por-cantidad' ) . '</th><th scope="col">' . esc_html__( 'Tiers', 'precios-por-cantidad' ) . '</th></tr></thead><tbody>';
		if ( ! $q->posts ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No products match these filters.', 'precios-por-cantidad' ) . '</td></tr>';
		}
		foreach ( $q->posts as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$tiers = PPC_Rules::product_tiers( $id );
			$base  = $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min', false ) : (float) $p->get_price();
			$cats  = wp_strip_all_tags( wc_get_product_category_list( $id, ', ' ) );
			echo '<tr><th scope="row" class="check-column"><label class="screen-reader-text" for="ppc-p-' . esc_attr( $id ) . '">' . esc_html( $p->get_name() ) . '</label><input type="checkbox" name="ppc_ids[]" value="' . esc_attr( $id ) . '" id="ppc-p-' . esc_attr( $id ) . '" class="ppc-pick"></th>';
			echo '<td class="column-primary"><strong><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $p->get_name() ) . '</a></strong>' . ( $p->is_type( 'variable' ) ? ' <span class="ppc-overview__type">' . esc_html__( 'variable', 'precios-por-cantidad' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $cats ? $cats : '–' ) . '</td><td class="ppc-col-price">' . ( $base > 0 ? wp_kses_post( wc_price( $base ) ) : '–' ) . '</td>';
			echo '<td>' . ( $tiers ? '<span class="ppc-overview__tiers">' . esc_html( self::tiers_text( $tiers, $base ) ) . '</span>' : '<span class="ppc-overview__none">' . esc_html__( 'No tiers', 'precios-por-cantidad' ) . '</span>' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $f['paged'],
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}

		// Panel de acciones.
		echo '<div class="ppc-overview__panel"><h2>' . esc_html__( 'Apply to several products', 'precios-por-cantidad' ) . '</h2>';
		echo '<fieldset class="ppc-overview__scope"><legend class="screen-reader-text">' . esc_html__( 'Products', 'precios-por-cantidad' ) . '</legend>';
		echo '<label><input type="radio" name="ppc_scope" value="selected" checked> ' . esc_html__( 'Selected products', 'precios-por-cantidad' ) . '</label> ';
		/* translators: %d: number of products. */
		echo '<label><input type="radio" name="ppc_scope" value="all"> ' . esc_html( sprintf( __( 'All products in this list (%d)', 'precios-por-cantidad' ), $total ) ) . '</label></fieldset>';

		echo '<div class="ppc-panel"><p>' . esc_html__( 'Tiers to apply (they replace the tiers these products already have):', 'precios-por-cantidad' ) . '</p>';
		echo '<table class="widefat striped ppc-table"><thead><tr><th>' . esc_html__( 'From (units)', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Type', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Value', 'precios-por-cantidad' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'precios-por-cantidad' ) . '</span></th></tr></thead><tbody>';
		PPC_Admin::row( 0, array() );
		echo '</tbody></table><p><button type="button" class="button ppc-add">' . esc_html__( 'Add tier', 'precios-por-cantidad' ) . '</button></p>';

		$sources = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- lista de origen, solo en el admin.
				'meta_key'       => PPC_Rules::META,
			)
		);
		if ( $sources ) {
			echo '<p><label for="ppc_copy_from">' . esc_html__( 'Or copy the tiers of:', 'precios-por-cantidad' ) . '</label> <select name="ppc_copy_from" id="ppc_copy_from"><option value="0">' . esc_html__( '— use the tiers above —', 'precios-por-cantidad' ) . '</option>';
			foreach ( $sources as $sid ) {
				echo '<option value="' . esc_attr( $sid ) . '">' . esc_html( get_the_title( $sid ) ) . '</option>';
			}
			echo '</select></p>';
		}
		echo '</div><p class="ppc-overview__actions">';
		submit_button( __( 'Apply tiers', 'precios-por-cantidad' ), 'primary', 'ppc_do_apply', false );
		echo ' ';
		submit_button( __( 'Remove tiers', 'precios-por-cantidad' ), 'delete', 'ppc_do_remove', false );
		echo '</p></div></form></div>';
	}

	/** IDs afectados: los elegidos o todos los de la lista filtrada (solo simples y variables). */
	private static function target_ids() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verificado en handle().
		$scope = isset( $_POST['ppc_scope'] ) ? sanitize_key( wp_unslash( $_POST['ppc_scope'] ) ) : 'selected';
		if ( 'all' === $scope ) {
			$f = array(
				'cat'    => isset( $_POST['filter_ppc_cat'] ) ? sanitize_title( wp_unslash( $_POST['filter_ppc_cat'] ) ) : '',
				'status' => isset( $_POST['filter_ppc_status'] ) ? sanitize_key( wp_unslash( $_POST['filter_ppc_status'] ) ) : '',
				'search' => isset( $_POST['filter_s'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_s'] ) ) : '',
				'paged'  => 1,
			);
			if ( ! in_array( $f['status'], array( 'with', 'without' ), true ) ) {
				$f['status'] = '';
			}
			$q = new WP_Query( self::query_args( $f, -1 ) );
			return array_map( 'absint', $q->posts );
		}
		$ids = isset( $_POST['ppc_ids'] ) && is_array( $_POST['ppc_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ppc_ids'] ) ) : array();
		// phpcs:enable
		return array_values( array_filter( array_unique( $ids ) ) );
	}

	/** Escalones del formulario o copiados de otro producto. */
	private static function posted_tiers() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verificado en handle().
		$from = isset( $_POST['ppc_copy_from'] ) ? absint( $_POST['ppc_copy_from'] ) : 0;
		if ( $from ) {
			return PPC_Rules::product_tiers( $from );
		}
		return PPC_Admin::tiers_from_post();
		// phpcs:enable
	}

	public static function handle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'precios-por-cantidad' ), 403 );
		}
		check_admin_referer( self::ACTION, 'ppc_bulk_nonce' );
		$back = wp_get_referer() ? wp_get_referer() : self::url();
		$back = remove_query_arg( array( 'ppc_done', 'ppc_n', 'ppc_error' ), $back );

		$remove = isset( $_POST['ppc_do_remove'] );
		$ids    = self::target_ids();
		$tiers  = $remove ? array() : self::posted_tiers();
		if ( ! $ids || ( ! $remove && ! $tiers ) ) {
			wp_safe_redirect( add_query_arg( 'ppc_error', 1, $back ) );
			exit;
		}
		$n = 0;
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p || ! ( $p->is_type( 'simple' ) || $p->is_type( 'variable' ) ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			if ( $remove ) {
				$p->delete_meta_data( PPC_Rules::META );
			} else {
				$p->update_meta_data( PPC_Rules::META, $tiers );
			}
			$p->save();
			++$n;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'ppc_done' => $remove ? 'removed' : 'applied',
					'ppc_n'    => $n,
				),
				$back
			)
		);
		exit;
	}
}
