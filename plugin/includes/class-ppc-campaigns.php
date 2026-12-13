<?php
/**
 * Campañas: descuentos con nombre para toda la tienda, categorías o productos, con excepciones, fechas y
 * conteo por producto o mezclando productos. Tipo de contenido privado «ppc_campaign».
 * Ideas de «Dynamic Pricing and Discount Rules» (ThemeHigh) y de las reglas globales de «Tiered Pricing Table»
 * (ambos GPLv2+); código propio.
 *
 * @package PreciosPorCantidad
 */

defined( 'ABSPATH' ) || exit;

class PPC_Campaigns {

	const CPT   = 'ppc_campaign';
	const META  = '_ppc_campaign';
	const CACHE = 'ppc_campaigns_cache';
	const CAP   = 'manage_woocommerce';

	/** Campañas compiladas (por pedido de página). */
	private static $compiled = null;

	/** Roles del visitante actual (por pedido de página); «guest» si no inició sesión. */
	private static $viewer = null;

	/** Roles del visitante: los de su usuario, o «guest» si no inició sesión. */
	public static function viewer_roles() {
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$id   = $user ? (int) $user->ID : 0;
		// Se guarda por usuario: en la Store API el usuario se define después del primer cálculo.
		if ( ! is_array( self::$viewer ) || self::$viewer['id'] !== $id ) {
			self::$viewer = array(
				'id'    => $id,
				'roles' => $id ? array_values( (array) $user->roles ) : array( 'guest' ),
			);
		}
		return self::$viewer['roles'];
	}

	/** Para pruebas o integraciones: olvidar los roles calculados (por ejemplo, tras iniciar sesión). */
	public static function reset_viewer() {
		self::$viewer = null;
	}

	/** Roles elegibles: los de WordPress más «Invitados (sin sesión)». */
	public static function role_names() {
		$names = array( 'guest' => __( 'Guests (not logged in)', 'precios-por-cantidad' ) );
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$names[ $slug ] = translate_user_role( $name );
		}
		return $names;
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ), 10, 2 );
		foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'maybe_flush' ) );
		}
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_ppc_campaign_toggle', array( __CLASS__, 'toggle' ) );
		add_action( 'admin_post_ppc_campaign_duplicate', array( __CLASS__, 'duplicate' ) );
		add_filter( 'woocommerce_screen_ids', array( __CLASS__, 'screen_ids' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'list_notice' ) );
	}

	/* ---------- Registro ---------- */

	public static function register() {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts' ) as $c ) {
			$caps[ $c ] = self::CAP;
		}
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'               => __( 'Campaigns', 'precios-por-cantidad' ),
					'singular_name'      => __( 'Campaign', 'precios-por-cantidad' ),
					'menu_name'          => __( 'Quantity pricing', 'precios-por-cantidad' ),
					'all_items'          => __( 'Campaigns', 'precios-por-cantidad' ),
					'add_new'            => __( 'New campaign', 'precios-por-cantidad' ),
					'add_new_item'       => __( 'New campaign', 'precios-por-cantidad' ),
					'edit_item'          => __( 'Edit campaign', 'precios-por-cantidad' ),
					'new_item'           => __( 'New campaign', 'precios-por-cantidad' ),
					'search_items'       => __( 'Search campaigns', 'precios-por-cantidad' ),
					'not_found'          => __( 'No campaigns yet. Create one to discount the whole store, some categories or some products.', 'precios-por-cantidad' ),
					'not_found_in_trash' => __( 'No campaigns in the trash.', 'precios-por-cantidad' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false,
				'menu_position'   => 56,
				'menu_icon'       => 'dashicons-tag',
				'supports'        => array( 'title' ),
				'capabilities'    => $caps,
				'map_meta_cap'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'can_export'      => true,
				'delete_with_user' => false,
			)
		);
	}

	public static function screen_ids( $ids ) {
		$ids[] = self::CPT;
		$ids[] = 'edit-' . self::CPT;
		$ids[] = self::CPT . '_page_ppc-products';
		return $ids;
	}

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'ppc-admin', PPC_URL . 'assets/css/ppc-admin.css', array(), PPC_VERSION );
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script( 'ppc-admin', PPC_URL . 'assets/js/ppc-admin.js', array(), PPC_VERSION, true );
			wp_enqueue_script( 'ppc-campaign', PPC_URL . 'assets/js/ppc-campaign.js', array(), PPC_VERSION, true );
		}
	}

	public static function title_placeholder( $text, $post ) {
		return self::CPT === $post->post_type ? __( 'Campaign name (only you see it)', 'precios-por-cantidad' ) : $text;
	}

	public static function messages( $messages ) {
		$saved                   = __( 'Campaign saved.', 'precios-por-cantidad' );
		$messages[ self::CPT ] = array_fill( 0, 11, $saved );
		$messages[ self::CPT ][0] = '';
		return $messages;
	}

	/* ---------- Datos ---------- */

	public static function defaults() {
		return array(
			'label'      => '',
			'enabled'    => true,
			'scope'      => 'all',
			'cats'       => array(),
			'subcats'    => true,
			'products'   => array(),
			'ex_cats'    => array(),
			'ex_products' => array(),
			'mode'       => 'tiers',
			'fixed'      => array( 'type' => 'percent', 'value' => '' ),
			'tiers'      => array(),
			'bogo'       => array( 'buy' => 3, 'pay' => 2 ),
			'count'      => 'product',
			'who'        => 'all',
			'roles'      => array(),
			'start'      => '',
			'end'        => '',
		);
	}

	public static function get( $post_id ) {
		$data = get_post_meta( $post_id, self::META, true );
		return wp_parse_args( is_array( $data ) ? $data : array(), self::defaults() );
	}

	/** Escalones efectivos de una campaña (el descuento fijo es un escalón desde 1 unidad). */
	public static function tiers_of( $c ) {
		if ( 'bogo' === $c['mode'] ) {
			return array();
		}
		if ( 'fixed' === $c['mode'] ) {
			return PPC_Calculator::sanitize_tiers( array( array( 'min' => 1, 'type' => $c['fixed']['type'], 'value' => $c['fixed']['value'] ) ), 1 );
		}
		return PPC_Calculator::sanitize_tiers( $c['tiers'], 1 );
	}

	/** Oferta «Llevá N, pagá M» válida (N > M ≥ 1) o null. */
	public static function bogo_of( $c ) {
		if ( 'bogo' !== $c['mode'] || empty( $c['bogo'] ) ) {
			return null;
		}
		$buy = (int) $c['bogo']['buy'];
		$pay = (int) $c['bogo']['pay'];
		return ( $pay >= 1 && $buy > $pay && $buy <= 100 ) ? array( 'buy' => $buy, 'pay' => $pay ) : null;
	}

	/** «Y-m-d\TH:i» (hora de la tienda) → marca de tiempo UTC; 0 si está vacío o mal escrito. */
	private static function to_ts( $local ) {
		if ( '' === (string) $local ) {
			return 0;
		}
		$d = date_create_immutable( str_replace( 'T', ' ', (string) $local ), wp_timezone() );
		return $d ? $d->getTimestamp() : 0;
	}

	/** Estado para mostrar: active | scheduled | expired | paused | draft. */
	public static function status( $post, $c = null ) {
		$c = $c ? $c : self::get( $post->ID );
		if ( 'publish' !== $post->post_status ) {
			return 'draft';
		}
		if ( empty( $c['enabled'] ) ) {
			return 'paused';
		}
		$now   = time();
		$start = self::to_ts( $c['start'] );
		$end   = self::to_ts( $c['end'] );
		if ( $start && $start > $now ) {
			return 'scheduled';
		}
		if ( $end && $end < $now ) {
			return 'expired';
		}
		return 'active';
	}

	/** Categorías con sus subcategorías. */
	private static function expand_cats( $ids, $children ) {
		$out = array_map( 'absint', (array) $ids );
		if ( $children ) {
			foreach ( $out as $id ) {
				$kids = get_term_children( $id, 'product_cat' );
				if ( is_array( $kids ) ) {
					$out = array_merge( $out, array_map( 'absint', $kids ) );
				}
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/** Vuelve a armar la lista compilada de campañas publicadas y encendidas (se guarda en una opción). */
	public static function rebuild() {
		$ids  = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		$list = array();
		foreach ( $ids as $id ) {
			$c = self::get( $id );
			if ( empty( $c['enabled'] ) ) {
				continue;
			}
			$tiers = self::tiers_of( $c );
			$bogo  = self::bogo_of( $c );
			if ( ! $tiers && ! $bogo ) {
				continue;
			}
			$list[] = array(
				'id'          => (int) $id,
				'label'       => (string) $c['label'],
				'scope'       => $c['scope'],
				'cats'        => 'categories' === $c['scope'] ? self::expand_cats( $c['cats'], ! empty( $c['subcats'] ) ) : array(),
				'products'    => 'products' === $c['scope'] ? array_map( 'absint', (array) $c['products'] ) : array(),
				'ex_cats'     => self::expand_cats( $c['ex_cats'], true ),
				'ex_products' => array_map( 'absint', (array) $c['ex_products'] ),
				'tiers'       => $tiers,
				'bogo'        => $bogo,
				'mix'         => 'campaign' === $c['count'],
				'who'         => in_array( $c['who'], array( 'all', 'logged', 'roles' ), true ) ? $c['who'] : 'all',
				'roles'       => array_values( array_map( 'sanitize_key', (array) $c['roles'] ) ),
				'start'       => self::to_ts( $c['start'] ),
				'end'         => self::to_ts( $c['end'] ),
			);
		}
		update_option( self::CACHE, $list, true );
		self::$compiled = null;
		return $list;
	}

	public static function compiled() {
		if ( null === self::$compiled ) {
			$list = get_option( self::CACHE, null );
			self::$compiled = is_array( $list ) ? $list : self::rebuild();
		}
		return self::$compiled;
	}

	public static function maybe_flush( $post_id ) {
		if ( self::CPT === get_post_type( $post_id ) ) {
			self::rebuild();
		}
	}

	public static function on_transition( $new, $old, $post ) {
		if ( $post instanceof WP_Post && self::CPT === $post->post_type && $new !== $old ) {
			self::rebuild();
		}
	}

	/**
	 * Campañas vigentes que alcanzan a un producto o variación.
	 *
	 * @return array Lista de array( 'key', 'tiers', 'label', 'mix', 'source' ).
	 */
	public static function for_product( $product ) {
		$list = self::compiled();
		if ( ! $list ) {
			return array();
		}
		$pid   = PPC_Rules::base_id( $product );
		$vid   = (int) $product->get_id();
		$cats  = null;
		$now   = time();
		$found = array();
		$roles = self::viewer_roles();
		foreach ( $list as $c ) {
			if ( ( $c['start'] && $c['start'] > $now ) || ( $c['end'] && $c['end'] < $now ) ) {
				continue;
			}
			$who = isset( $c['who'] ) ? $c['who'] : 'all';
			if ( 'logged' === $who && in_array( 'guest', $roles, true ) ) {
				continue;
			}
			if ( 'roles' === $who && ! array_intersect( $roles, (array) $c['roles'] ) ) {
				continue;
			}
			if ( in_array( $pid, $c['ex_products'], true ) || in_array( $vid, $c['ex_products'], true ) ) {
				continue;
			}
			if ( $c['ex_cats'] || 'categories' === $c['scope'] ) {
				if ( null === $cats ) {
					$cats = array_map( 'absint', wc_get_product_term_ids( $pid, 'product_cat' ) );
				}
				if ( $c['ex_cats'] && array_intersect( $cats, $c['ex_cats'] ) ) {
					continue;
				}
			}
			if ( 'categories' === $c['scope'] && ! array_intersect( $cats, $c['cats'] ) ) {
				continue;
			}
			if ( 'products' === $c['scope'] && ! in_array( $pid, $c['products'], true ) && ! in_array( $vid, $c['products'], true ) ) {
				continue;
			}
			$found[] = array(
				'key'    => 'c' . $c['id'],
				'tiers'  => $c['tiers'],
				'bogo'   => isset( $c['bogo'] ) ? $c['bogo'] : null,
				'label'  => $c['label'],
				'mix'    => $c['mix'],
				'source' => $c['id'],
			);
		}
		return $found;
	}

	/* ---------- Pantalla de edición ---------- */

	public static function meta_boxes() {
		add_meta_box( 'ppc-campaign', __( 'Campaign', 'precios-por-cantidad' ), array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' );
	}

	private static function cat_options( $selected ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return '';
		}
		$by_parent = array();
		foreach ( $terms as $t ) {
			$by_parent[ (int) $t->parent ][] = $t;
		}
		$out  = '';
		$walk = function ( $parent, $depth ) use ( &$walk, &$out, $by_parent, $selected ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $t ) {
				$out .= '<option value="' . esc_attr( $t->term_id ) . '"' . ( in_array( (int) $t->term_id, $selected, true ) ? ' selected' : '' ) . '>' . esc_html( str_repeat( '— ', $depth ) . $t->name . ' (' . (int) $t->count . ')' ) . '</option>';
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	private static function product_options( $ids ) {
		$out = '';
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$out .= '<option value="' . esc_attr( $id ) . '" selected>' . esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ) . '</option>';
			}
		}
		return $out;
	}

	private static function radio( $name, $value, $current, $label, $desc = '' ) {
		return '<label class="ppc-c__radio"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '> <span><strong>' . esc_html( $label ) . '</strong>' . ( $desc ? '<br><span class="description">' . esc_html( $desc ) . '</span>' : '' ) . '</span></label>';
	}

	public static function box( $post ) {
		$c = self::get( $post->ID );
		wp_nonce_field( 'ppc_campaign_save', 'ppc_campaign_nonce' );
		$search = esc_attr__( 'Search for a product…', 'precios-por-cantidad' );
		$cats   = esc_attr__( 'Choose categories…', 'precios-por-cantidad' );

		echo '<div class="ppc-c">';

		// 1. Estado y etiqueta.
		echo '<div class="ppc-c__section"><h3>' . esc_html__( 'Status and label', 'precios-por-cantidad' ) . '</h3>';
		echo '<p><label><input type="checkbox" name="ppc_c[enabled]" value="1"' . checked( ! empty( $c['enabled'] ), true, false ) . '> ' . esc_html__( 'Campaign on', 'precios-por-cantidad' ) . '</label> <span class="description">' . esc_html__( 'Untick to pause it without deleting it.', 'precios-por-cantidad' ) . '</span></p>';
		echo '<p><label for="ppc_c_label"><strong>' . esc_html__( 'Label for customers', 'precios-por-cantidad' ) . '</strong></label><br><input type="text" class="regular-text" id="ppc_c_label" name="ppc_c[label]" value="' . esc_attr( $c['label'] ) . '" placeholder="' . esc_attr__( 'e.g. T-shirt week', 'precios-por-cantidad' ) . '"><br><span class="description">' . esc_html__( 'Optional. Shown on the product page, in the shop and on the order line.', 'precios-por-cantidad' ) . '</span></p></div>';

		// 2. A qué se aplica.
		echo '<div class="ppc-c__section"><h3>' . esc_html__( 'Applies to', 'precios-por-cantidad' ) . '</h3><fieldset class="ppc-c__choices" data-ppc-toggle="scope">';
		echo self::radio( 'ppc_c[scope]', 'all', $c['scope'], __( 'The whole store', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[scope]', 'categories', $c['scope'], __( 'Some categories', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[scope]', 'products', $c['scope'], __( 'Some products', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset>';
		echo '<div class="ppc-c__when" data-when-scope="categories"><p><label for="ppc_c_cats">' . esc_html__( 'Categories', 'precios-por-cantidad' ) . '</label><br><select id="ppc_c_cats" class="wc-enhanced-select" multiple name="ppc_c[cats][]" data-placeholder="' . $cats . '" style="width:100%">' . self::cat_options( array_map( 'absint', (array) $c['cats'] ) ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba y en cat_options().
		echo '<p><label><input type="checkbox" name="ppc_c[subcats]" value="1"' . checked( ! empty( $c['subcats'] ), true, false ) . '> ' . esc_html__( 'Include subcategories', 'precios-por-cantidad' ) . '</label></p></div>';
		echo '<div class="ppc-c__when" data-when-scope="products"><p><label for="ppc_c_products">' . esc_html__( 'Products', 'precios-por-cantidad' ) . '</label><br><select id="ppc_c_products" class="wc-product-search" multiple name="ppc_c[products][]" data-placeholder="' . $search . '" data-action="woocommerce_json_search_products" style="width:100%">' . self::product_options( $c['products'] ) . '</select></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba y en product_options().
		echo '<details class="ppc-c__except"' . ( $c['ex_cats'] || $c['ex_products'] ? ' open' : '' ) . '><summary>' . esc_html__( 'Exceptions', 'precios-por-cantidad' ) . '</summary>';
		echo '<p><label for="ppc_c_ex_products">' . esc_html__( 'Except these products', 'precios-por-cantidad' ) . '</label><br><select id="ppc_c_ex_products" class="wc-product-search" multiple name="ppc_c[ex_products][]" data-placeholder="' . $search . '" data-action="woocommerce_json_search_products" style="width:100%">' . self::product_options( $c['ex_products'] ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado.
		echo '<p><label for="ppc_c_ex_cats">' . esc_html__( 'Except these categories (and their subcategories)', 'precios-por-cantidad' ) . '</label><br><select id="ppc_c_ex_cats" class="wc-enhanced-select" multiple name="ppc_c[ex_cats][]" data-placeholder="' . $cats . '" style="width:100%">' . self::cat_options( array_map( 'absint', (array) $c['ex_cats'] ) ) . '</select></p></details></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado.

		// 2b. Para quién.
		echo '<div class="ppc-c__section"><h3>' . esc_html__( 'Who gets it', 'precios-por-cantidad' ) . '</h3><fieldset class="ppc-c__choices" data-ppc-toggle="who">';
		echo self::radio( 'ppc_c[who]', 'all', $c['who'], __( 'Everyone', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[who]', 'logged', $c['who'], __( 'Logged-in customers', 'precios-por-cantidad' ), __( 'Any customer with an account who is logged in.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[who]', 'roles', $c['who'], __( 'Some user roles', 'precios-por-cantidad' ), __( 'For example, wholesale customers.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset><div class="ppc-c__when" data-when-who="roles"><p><label for="ppc_c_roles">' . esc_html__( 'Roles', 'precios-por-cantidad' ) . '</label><br><select id="ppc_c_roles" class="wc-enhanced-select" multiple name="ppc_c[roles][]" data-placeholder="' . esc_attr__( 'Choose roles…', 'precios-por-cantidad' ) . '" style="width:100%">';
		foreach ( self::role_names() as $slug => $name ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . ( in_array( $slug, (array) $c['roles'], true ) ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></p></div><p class="description">' . esc_html__( 'Customers see these prices when they are logged in. If the store uses a page cache, it must not cache pages for logged-in users (most caches already skip them).', 'precios-por-cantidad' ) . '</p></div>';

		// 3. Descuento.
		echo '<div class="ppc-c__section"><h3>' . esc_html__( 'Discount', 'precios-por-cantidad' ) . '</h3><fieldset class="ppc-c__choices" data-ppc-toggle="mode">';
		echo self::radio( 'ppc_c[mode]', 'fixed', $c['mode'], __( 'Same discount from the first unit', 'precios-por-cantidad' ), __( 'For example, the whole store at −50 %.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[mode]', 'tiers', $c['mode'], __( 'By quantity (tiers)', 'precios-por-cantidad' ), __( 'For example, 3+ units −10 %, 10+ units −15 %.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[mode]', 'bogo', $c['mode'], __( 'Buy N, pay M', 'precios-por-cantidad' ), __( 'For example, 3 for 2 or 2 for 1. The cheapest units are free.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset>';
		echo '<div class="ppc-c__when ppc-c__fixed" data-when-mode="bogo"><label for="ppc_c_buy">' . esc_html__( 'Buy', 'precios-por-cantidad' ) . '</label> <input type="number" min="2" max="100" step="1" class="small-text" id="ppc_c_buy" name="ppc_c[bogo][buy]" value="' . esc_attr( (int) $c['bogo']['buy'] ) . '"> <label for="ppc_c_pay">' . esc_html__( 'pay', 'precios-por-cantidad' ) . '</label> <input type="number" min="1" max="99" step="1" class="small-text" id="ppc_c_pay" name="ppc_c[bogo][pay]" value="' . esc_attr( (int) $c['bogo']['pay'] ) . '"> <span class="description">' . esc_html__( 'It repeats: with 6 units in a 3 for 2, the customer pays 4.', 'precios-por-cantidad' ) . '</span></div>';
		echo '<div class="ppc-c__when ppc-c__fixed" data-when-mode="fixed"><label for="ppc_c_fixed_type" class="screen-reader-text">' . esc_html__( 'Type', 'precios-por-cantidad' ) . '</label><select id="ppc_c_fixed_type" name="ppc_c[fixed][type]">';
		foreach ( PPC_Admin::type_labels() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['fixed']['type'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="ppc_c_fixed_value" class="screen-reader-text">' . esc_html__( 'Value', 'precios-por-cantidad' ) . '</label><input type="text" class="wc_input_decimal short" id="ppc_c_fixed_value" name="ppc_c[fixed][value]" value="' . esc_attr( '' === $c['fixed']['value'] ? '' : wc_format_localized_decimal( $c['fixed']['value'] ) ) . '" placeholder="50"></div>';
		echo '<div class="ppc-c__when ppc-panel" data-when-mode="tiers"><table class="widefat striped ppc-table"><thead><tr><th>' . esc_html__( 'From (units)', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Type', 'precios-por-cantidad' ) . '</th><th>' . esc_html__( 'Value', 'precios-por-cantidad' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'precios-por-cantidad' ) . '</span></th></tr></thead><tbody>';
		$tiers = PPC_Calculator::sanitize_tiers( $c['tiers'], 1 );
		if ( $tiers ) {
			foreach ( $tiers as $i => $tier ) {
				PPC_Admin::row( $i, $tier, 1 );
			}
		} else {
			PPC_Admin::row( 0, array(), 1 );
		}
		echo '</tbody></table><p><button type="button" class="button ppc-add">' . esc_html__( 'Add tier', 'precios-por-cantidad' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( '% off: 10 = 10% less (recalculated automatically if the price changes). Amount off: subtracted from each unit. Fixed price: what each unit costs from that quantity on.', 'precios-por-cantidad' ) . '</p></div>';
		echo '<fieldset class="ppc-c__choices ppc-c__when" data-when-mode="tiers bogo"><legend><strong>' . esc_html__( 'How quantities are counted', 'precios-por-cantidad' ) . '</strong></legend>';
		echo self::radio( 'ppc_c[count]', 'product', $c['count'], __( 'Per product', 'precios-por-cantidad' ), __( 'Each product reaches its tier on its own.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'ppc_c[count]', 'campaign', $c['count'], __( 'Mixing products of this campaign', 'precios-por-cantidad' ), __( 'Different products of the campaign add up: 2 T-shirts + 1 shirt = 3 units.', 'precios-por-cantidad' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset></div>';

		// 4. Fechas.
		/* translators: %s: store time zone, e.g. America/Montevideo. */
		$tz = sprintf( __( 'Store time (%s). Leave empty to start now or never end.', 'precios-por-cantidad' ), wp_timezone_string() );
		echo '<div class="ppc-c__section"><h3>' . esc_html__( 'Dates', 'precios-por-cantidad' ) . '</h3><p class="ppc-c__dates"><label>' . esc_html__( 'Starts', 'precios-por-cantidad' ) . '<br><input type="datetime-local" name="ppc_c[start]" value="' . esc_attr( $c['start'] ) . '"></label> <label>' . esc_html__( 'Ends', 'precios-por-cantidad' ) . '<br><input type="datetime-local" name="ppc_c[end]" value="' . esc_attr( $c['end'] ) . '"></label></p><p class="description">' . esc_html( $tz ) . '</p></div>';

		echo '<p class="ppc-c__note description">' . esc_html__( 'If a product gets several discounts (its own tiers and one or more campaigns), the customer always pays the lowest price. Discounts are never added up.', 'precios-por-cantidad' ) . '</p>';
		echo '</div>';
	}

	private static function ids_from( $raw ) {
		return array_values( array_unique( array_filter( array_map( 'absint', is_array( $raw ) ? $raw : array() ) ) ) );
	}

	private static function clean_dt( $v ) {
		$v = sanitize_text_field( (string) $v );
		return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v ) ? $v : '';
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['ppc_campaign_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ppc_campaign_nonce'] ) ), 'ppc_campaign_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$in = isset( $_POST['ppc_c'] ) && is_array( $_POST['ppc_c'] ) ? wp_unslash( $_POST['ppc_c'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea campo por campo abajo.
		$scope = isset( $in['scope'] ) ? sanitize_key( $in['scope'] ) : 'all';
		$mode  = isset( $in['mode'] ) ? sanitize_key( $in['mode'] ) : 'tiers';
		$count = isset( $in['count'] ) ? sanitize_key( $in['count'] ) : 'product';
		$ftype = isset( $in['fixed']['type'] ) ? sanitize_key( $in['fixed']['type'] ) : 'percent';
		$data  = array(
			'label'       => isset( $in['label'] ) ? sanitize_text_field( $in['label'] ) : '',
			'enabled'     => ! empty( $in['enabled'] ),
			'scope'       => in_array( $scope, array( 'all', 'categories', 'products' ), true ) ? $scope : 'all',
			'cats'        => self::ids_from( isset( $in['cats'] ) ? $in['cats'] : array() ),
			'subcats'     => ! empty( $in['subcats'] ),
			'products'    => self::ids_from( isset( $in['products'] ) ? $in['products'] : array() ),
			'ex_cats'     => self::ids_from( isset( $in['ex_cats'] ) ? $in['ex_cats'] : array() ),
			'ex_products' => self::ids_from( isset( $in['ex_products'] ) ? $in['ex_products'] : array() ),
			'mode'        => in_array( $mode, array( 'fixed', 'tiers', 'bogo' ), true ) ? $mode : 'tiers',
			'bogo'        => array(
				'buy' => isset( $in['bogo']['buy'] ) ? max( 2, min( 100, absint( $in['bogo']['buy'] ) ) ) : 3,
				'pay' => isset( $in['bogo']['pay'] ) ? max( 1, min( 99, absint( $in['bogo']['pay'] ) ) ) : 2,
			),
			'fixed'       => array(
				'type'  => in_array( $ftype, PPC_Calculator::TYPES, true ) ? $ftype : 'percent',
				'value' => isset( $in['fixed']['value'] ) ? wc_format_decimal( sanitize_text_field( $in['fixed']['value'] ) ) : '',
			),
			'tiers'       => PPC_Admin::tiers_from_post( 1 ),
			'count'       => in_array( $count, array( 'product', 'campaign' ), true ) ? $count : 'product',
			'who'         => isset( $in['who'] ) && in_array( sanitize_key( $in['who'] ), array( 'all', 'logged', 'roles' ), true ) ? sanitize_key( $in['who'] ) : 'all',
			'roles'       => array_values( array_intersect( array_map( 'sanitize_key', isset( $in['roles'] ) && is_array( $in['roles'] ) ? $in['roles'] : array() ), array_keys( self::role_names() ) ) ),
			'start'       => self::clean_dt( isset( $in['start'] ) ? $in['start'] : '' ),
			'end'         => self::clean_dt( isset( $in['end'] ) ? $in['end'] : '' ),
		);
		update_post_meta( $post_id, self::META, $data );
		self::rebuild();
	}

	/* ---------- Listado ---------- */

	public static function columns( $cols ) {
		return array(
			'cb'           => isset( $cols['cb'] ) ? $cols['cb'] : '<input type="checkbox">',
			'title'        => __( 'Campaign', 'precios-por-cantidad' ),
			'ppc_status'   => __( 'Status', 'precios-por-cantidad' ),
			'ppc_applies'  => __( 'Applies to', 'precios-por-cantidad' ),
			'ppc_discount' => __( 'Discount', 'precios-por-cantidad' ),
			'ppc_dates'    => __( 'Dates', 'precios-por-cantidad' ),
		);
	}

	public static function status_labels() {
		return array(
			'active'    => __( 'Active', 'precios-por-cantidad' ),
			'scheduled' => __( 'Scheduled', 'precios-por-cantidad' ),
			'expired'   => __( 'Ended', 'precios-por-cantidad' ),
			'paused'    => __( 'Paused', 'precios-por-cantidad' ),
			'draft'     => __( 'Draft', 'precios-por-cantidad' ),
		);
	}

	private static function names( $ids, $kind ) {
		$out = array();
		foreach ( array_slice( array_map( 'absint', (array) $ids ), 0, 4 ) as $id ) {
			if ( 'cat' === $kind ) {
				$t = get_term( $id, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) {
					$out[] = $t->name;
				}
			} else {
				$p = wc_get_product( $id );
				if ( $p ) {
					$out[] = $p->get_name();
				}
			}
		}
		$more = count( (array) $ids ) - count( $out );
		/* translators: %d: number of other items not listed. */
		return implode( ', ', $out ) . ( $more > 0 ? ' ' . sprintf( __( '+%d more', 'precios-por-cantidad' ), $more ) : '' );
	}

	public static function applies_text( $c ) {
		if ( 'categories' === $c['scope'] ) {
			$t = __( 'Categories:', 'precios-por-cantidad' ) . ' ' . self::names( $c['cats'], 'cat' ) . ( ! empty( $c['subcats'] ) ? ' ' . __( '(with subcategories)', 'precios-por-cantidad' ) : '' );
		} elseif ( 'products' === $c['scope'] ) {
			$t = __( 'Products:', 'precios-por-cantidad' ) . ' ' . self::names( $c['products'], 'product' );
		} else {
			$t = __( 'The whole store', 'precios-por-cantidad' );
		}
		if ( 'logged' === $c['who'] ) {
			$t .= ' · ' . __( 'logged-in customers', 'precios-por-cantidad' );
		} elseif ( 'roles' === $c['who'] ) {
			$names = array_intersect_key( self::role_names(), array_flip( (array) $c['roles'] ) );
			/* translators: %s: user roles. */
			$t .= ' · ' . sprintf( __( 'only %s', 'precios-por-cantidad' ), $names ? implode( ', ', $names ) : '–' );
		}
		$ex = array_filter( array( self::names( $c['ex_cats'], 'cat' ), self::names( $c['ex_products'], 'product' ) ) );
		if ( $ex ) {
			/* translators: %s: excluded categories and products. */
			$t .= ' · ' . sprintf( __( 'except %s', 'precios-por-cantidad' ), implode( ', ', $ex ) );
		}
		return $t;
	}

	/** «3×2» (o «Buy 3, pay 2» en inglés). */
	public static function bogo_short( $buy, $pay ) {
		/* translators: 1: units taken, 2: units paid. Short form, e.g. 3×2 or 3 for 2. */
		return sprintf( __( '%1$d for %2$d', 'precios-por-cantidad' ), (int) $buy, (int) $pay );
	}

	public static function discount_text( $c ) {
		$bogo = self::bogo_of( $c );
		if ( $bogo ) {
			return self::bogo_short( $bogo['buy'], $bogo['pay'] ) . ( 'campaign' === $c['count'] ? ' · ' . __( 'mixing products', 'precios-por-cantidad' ) : '' );
		}
		$tiers = self::tiers_of( $c );
		if ( ! $tiers ) {
			return '–';
		}
		$parts = array();
		foreach ( $tiers as $t ) {
			$off     = 'percent' === $t['type'] ? '−' . PPC_Calculator::percent_text( $t['value'] ) : ( 'amount_off' === $t['type'] ? '−' . PPC_Calculator::plain_price( $t['value'] ) : PPC_Calculator::plain_price( $t['value'] ) );
			$parts[] = ( 1 === (int) $t['min'] ? '' : $t['min'] . '+ ' ) . $off;
		}
		$txt = implode( ' · ', $parts );
		if ( 'tiers' === $c['mode'] && 'campaign' === $c['count'] ) { // Mezcla en escalones.
			$txt .= ' · ' . __( 'mixing products', 'precios-por-cantidad' );
		}
		return $txt;
	}

	private static function date_text( $local ) {
		$d = '' === (string) $local ? false : date_create_immutable( str_replace( 'T', ' ', $local ), wp_timezone() );
		return $d ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $d->getTimestamp() ) : '';
	}

	public static function column( $col, $post_id ) {
		$post = get_post( $post_id );
		$c    = self::get( $post_id );
		switch ( $col ) {
			case 'ppc_status':
				$s = self::status( $post, $c );
				echo '<span class="ppc-chip ppc-chip--' . esc_attr( $s ) . '">' . esc_html( self::status_labels()[ $s ] ) . '</span>';
				if ( '' !== $c['label'] ) {
					echo '<br><span class="description">' . esc_html( $c['label'] ) . '</span>';
				}
				break;
			case 'ppc_applies':
				echo esc_html( self::applies_text( $c ) );
				break;
			case 'ppc_discount':
				echo esc_html( self::discount_text( $c ) );
				break;
			case 'ppc_dates':
				$s = self::date_text( $c['start'] );
				$e = self::date_text( $c['end'] );
				if ( ! $s && ! $e ) {
					echo esc_html__( 'Always', 'precios-por-cantidad' );
				} else {
					/* translators: %s: date and time. */
					echo esc_html( $s ? sprintf( __( 'From %s', 'precios-por-cantidad' ), $s ) : '' );
					echo $s && $e ? '<br>' : '';
					/* translators: %s: date and time. */
					echo esc_html( $e ? sprintf( __( 'Until %s', 'precios-por-cantidad' ), $e ) : '' );
				}
				break;
		}
	}

	private static function action_url( $action, $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action . '&post=' . $post_id ), $action . '_' . $post_id );
	}

	public static function row_actions( $actions, $post ) {
		if ( self::CPT !== $post->post_type || 'trash' === $post->post_status ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		$c   = self::get( $post->ID );
		$new = array();
		if ( isset( $actions['edit'] ) ) {
			$new['edit'] = $actions['edit'];
		}
		$new['ppc_toggle']    = '<a href="' . esc_url( self::action_url( 'ppc_campaign_toggle', $post->ID ) ) . '">' . esc_html( empty( $c['enabled'] ) ? __( 'Turn on', 'precios-por-cantidad' ) : __( 'Pause', 'precios-por-cantidad' ) ) . '</a>';
		$new['ppc_duplicate'] = '<a href="' . esc_url( self::action_url( 'ppc_campaign_duplicate', $post->ID ) ) . '">' . esc_html__( 'Duplicate', 'precios-por-cantidad' ) . '</a>';
		return array_merge( $new, array_diff_key( $actions, $new ) );
	}

	private static function check_action( $action ) {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $id || ! current_user_can( self::CAP ) || self::CPT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'precios-por-cantidad' ), 403 );
		}
		check_admin_referer( $action . '_' . $id );
		return $id;
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'ppc_msg', $msg, admin_url( 'edit.php?post_type=' . self::CPT ) ) );
		exit;
	}

	public static function toggle() {
		$id            = self::check_action( 'ppc_campaign_toggle' );
		$c             = self::get( $id );
		$c['enabled']  = empty( $c['enabled'] );
		update_post_meta( $id, self::META, $c );
		self::rebuild();
		self::back( $c['enabled'] ? 'on' : 'paused' );
	}

	public static function duplicate() {
		$id   = self::check_action( 'ppc_campaign_duplicate' );
		$c    = self::get( $id );
		$c['enabled'] = false;
		$new  = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				/* translators: %s: campaign name. */
				'post_title'  => sprintf( __( '%s (copy)', 'precios-por-cantidad' ), get_the_title( $id ) ),
			)
		);
		if ( $new && ! is_wp_error( $new ) ) {
			update_post_meta( $new, self::META, $c );
			self::rebuild();
		}
		self::back( 'copied' );
	}

	public static function list_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . self::CPT !== $screen->id || ! isset( $_GET['ppc_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo muestra un aviso.
			return;
		}
		$msgs = array(
			'on'     => __( 'Campaign turned on.', 'precios-por-cantidad' ),
			'paused' => __( 'Campaign paused.', 'precios-por-cantidad' ),
			'copied' => __( 'Campaign duplicated. The copy is paused until you turn it on.', 'precios-por-cantidad' ),
		);
		$key = sanitize_key( wp_unslash( $_GET['ppc_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo muestra un aviso.
		if ( isset( $msgs[ $key ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $key ] ) . '</p></div>';
		}
	}
}
