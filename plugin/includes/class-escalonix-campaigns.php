<?php
/**
 * Campañas: descuentos con nombre para toda la tienda, categorías o productos, con excepciones, fechas y
 * conteo por producto o mezclando productos. Tipo de contenido privado «escalonix_campaign».
 * Ideas de «Dynamic Pricing and Discount Rules» (ThemeHigh) y de las reglas globales de «Tiered Pricing Table»
 * (ambos GPLv2+); código propio.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

class Escalonix_Campaigns {

	const CPT   = 'escalonix_campaign';
	const META  = '_escalonix_campaign';
	const CACHE = 'escalonix_campaigns_cache';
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
		$names = array( 'guest' => __( 'Guests (not logged in)', 'escalonix' ) );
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
		add_action( 'admin_post_escalonix_campaign_toggle', array( __CLASS__, 'toggle' ) );
		add_action( 'admin_post_escalonix_campaign_duplicate', array( __CLASS__, 'duplicate' ) );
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
					'name'               => __( 'Campaigns', 'escalonix' ),
					'singular_name'      => __( 'Campaign', 'escalonix' ),
					'menu_name'          => __( 'Quantity pricing', 'escalonix' ),
					'all_items'          => __( 'Campaigns', 'escalonix' ),
					'add_new'            => __( 'New campaign', 'escalonix' ),
					'add_new_item'       => __( 'New campaign', 'escalonix' ),
					'edit_item'          => __( 'Edit campaign', 'escalonix' ),
					'new_item'           => __( 'New campaign', 'escalonix' ),
					'search_items'       => __( 'Search campaigns', 'escalonix' ),
					'not_found'          => __( 'No campaigns yet. Create one to discount the whole store, some categories or some products.', 'escalonix' ),
					'not_found_in_trash' => __( 'No campaigns in the trash.', 'escalonix' ),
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
		$ids[] = self::CPT . '_page_escalonix-products';
		return $ids;
	}

	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'escalonix-admin', ESCALONIX_URL . 'assets/css/escalonix-admin.css', array(), ESCALONIX_VERSION );
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script( 'escalonix-admin', ESCALONIX_URL . 'assets/js/escalonix-admin.js', array(), ESCALONIX_VERSION, true );
			wp_enqueue_script( 'escalonix-campaign', ESCALONIX_URL . 'assets/js/escalonix-campaign.js', array(), ESCALONIX_VERSION, true );
		}
	}

	public static function title_placeholder( $text, $post ) {
		return self::CPT === $post->post_type ? __( 'Campaign name (only you see it)', 'escalonix' ) : $text;
	}

	public static function messages( $messages ) {
		$saved                   = __( 'Campaign saved.', 'escalonix' );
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
			return Escalonix_Calculator::sanitize_tiers( array( array( 'min' => 1, 'type' => $c['fixed']['type'], 'value' => $c['fixed']['value'] ) ), 1 );
		}
		return Escalonix_Calculator::sanitize_tiers( $c['tiers'], 1 );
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
		$pid   = Escalonix_Rules::base_id( $product );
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
		add_meta_box( 'escalonix-campaign', __( 'Campaign', 'escalonix' ), array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' );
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
		return '<label class="escalonix-c__radio"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '> <span><strong>' . esc_html( $label ) . '</strong>' . ( $desc ? '<br><span class="description">' . esc_html( $desc ) . '</span>' : '' ) . '</span></label>';
	}

	public static function box( $post ) {
		$c = self::get( $post->ID );
		wp_nonce_field( 'escalonix_campaign_save', 'escalonix_campaign_nonce' );
		$search = esc_attr__( 'Search for a product…', 'escalonix' );
		$cats   = esc_attr__( 'Choose categories…', 'escalonix' );

		echo '<div class="escalonix-c">';

		// 1. Estado y etiqueta.
		echo '<div class="escalonix-c__section"><h3>' . esc_html__( 'Status and label', 'escalonix' ) . '</h3>';
		echo '<p><label><input type="checkbox" name="escalonix_c[enabled]" value="1"' . checked( ! empty( $c['enabled'] ), true, false ) . '> ' . esc_html__( 'Campaign on', 'escalonix' ) . '</label> <span class="description">' . esc_html__( 'Untick to pause it without deleting it.', 'escalonix' ) . '</span></p>';
		echo '<p><label for="escalonix_c_label"><strong>' . esc_html__( 'Label for customers', 'escalonix' ) . '</strong></label><br><input type="text" class="regular-text" id="escalonix_c_label" name="escalonix_c[label]" value="' . esc_attr( $c['label'] ) . '" placeholder="' . esc_attr__( 'e.g. T-shirt week', 'escalonix' ) . '"><br><span class="description">' . esc_html__( 'Optional. Shown on the product page, in the shop and on the order line.', 'escalonix' ) . '</span></p></div>';

		// 2. A qué se aplica.
		echo '<div class="escalonix-c__section"><h3>' . esc_html__( 'Applies to', 'escalonix' ) . '</h3><fieldset class="escalonix-c__choices" data-escalonix-toggle="scope">';
		echo self::radio( 'escalonix_c[scope]', 'all', $c['scope'], __( 'The whole store', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[scope]', 'categories', $c['scope'], __( 'Some categories', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[scope]', 'products', $c['scope'], __( 'Some products', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset>';
		echo '<div class="escalonix-c__when" data-when-scope="categories"><p><label for="escalonix_c_cats">' . esc_html__( 'Categories', 'escalonix' ) . '</label><br><select id="escalonix_c_cats" class="wc-enhanced-select" multiple name="escalonix_c[cats][]" data-placeholder="' . $cats . '" style="width:100%">' . self::cat_options( array_map( 'absint', (array) $c['cats'] ) ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba y en cat_options().
		echo '<p><label><input type="checkbox" name="escalonix_c[subcats]" value="1"' . checked( ! empty( $c['subcats'] ), true, false ) . '> ' . esc_html__( 'Include subcategories', 'escalonix' ) . '</label></p></div>';
		echo '<div class="escalonix-c__when" data-when-scope="products"><p><label for="escalonix_c_products">' . esc_html__( 'Products', 'escalonix' ) . '</label><br><select id="escalonix_c_products" class="wc-product-search" multiple name="escalonix_c[products][]" data-placeholder="' . $search . '" data-action="woocommerce_json_search_products" style="width:100%">' . self::product_options( $c['products'] ) . '</select></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba y en product_options().
		echo '<details class="escalonix-c__except"' . ( $c['ex_cats'] || $c['ex_products'] ? ' open' : '' ) . '><summary>' . esc_html__( 'Exceptions', 'escalonix' ) . '</summary>';
		echo '<p><label for="escalonix_c_ex_products">' . esc_html__( 'Except these products', 'escalonix' ) . '</label><br><select id="escalonix_c_ex_products" class="wc-product-search" multiple name="escalonix_c[ex_products][]" data-placeholder="' . $search . '" data-action="woocommerce_json_search_products" style="width:100%">' . self::product_options( $c['ex_products'] ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado.
		echo '<p><label for="escalonix_c_ex_cats">' . esc_html__( 'Except these categories (and their subcategories)', 'escalonix' ) . '</label><br><select id="escalonix_c_ex_cats" class="wc-enhanced-select" multiple name="escalonix_c[ex_cats][]" data-placeholder="' . $cats . '" style="width:100%">' . self::cat_options( array_map( 'absint', (array) $c['ex_cats'] ) ) . '</select></p></details></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado.

		// 2b. Para quién.
		echo '<div class="escalonix-c__section"><h3>' . esc_html__( 'Who gets it', 'escalonix' ) . '</h3><fieldset class="escalonix-c__choices" data-escalonix-toggle="who">';
		echo self::radio( 'escalonix_c[who]', 'all', $c['who'], __( 'Everyone', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[who]', 'logged', $c['who'], __( 'Logged-in customers', 'escalonix' ), __( 'Any customer with an account who is logged in.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[who]', 'roles', $c['who'], __( 'Some user roles', 'escalonix' ), __( 'For example, wholesale customers.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset><div class="escalonix-c__when" data-when-who="roles"><p><label for="escalonix_c_roles">' . esc_html__( 'Roles', 'escalonix' ) . '</label><br><select id="escalonix_c_roles" class="wc-enhanced-select" multiple name="escalonix_c[roles][]" data-placeholder="' . esc_attr__( 'Choose roles…', 'escalonix' ) . '" style="width:100%">';
		foreach ( self::role_names() as $slug => $name ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . ( in_array( $slug, (array) $c['roles'], true ) ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></p></div><p class="description">' . esc_html__( 'Customers see these prices when they are logged in. If the store uses a page cache, it must not cache pages for logged-in users (most caches already skip them).', 'escalonix' ) . '</p></div>';

		// 3. Descuento.
		echo '<div class="escalonix-c__section"><h3>' . esc_html__( 'Discount', 'escalonix' ) . '</h3><fieldset class="escalonix-c__choices" data-escalonix-toggle="mode">';
		echo self::radio( 'escalonix_c[mode]', 'fixed', $c['mode'], __( 'Same discount from the first unit', 'escalonix' ), __( 'For example, the whole store at −50 %.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[mode]', 'tiers', $c['mode'], __( 'By quantity (tiers)', 'escalonix' ), __( 'For example, 3+ units −10 %, 10+ units −15 %.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[mode]', 'bogo', $c['mode'], __( 'Buy N, pay M', 'escalonix' ), __( 'For example, 3 for 2 or 2 for 1. The cheapest units are free.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset>';
		echo '<div class="escalonix-c__when escalonix-c__fixed" data-when-mode="bogo"><label for="escalonix_c_buy">' . esc_html__( 'Buy', 'escalonix' ) . '</label> <input type="number" min="2" max="100" step="1" class="small-text" id="escalonix_c_buy" name="escalonix_c[bogo][buy]" value="' . esc_attr( (int) $c['bogo']['buy'] ) . '"> <label for="escalonix_c_pay">' . esc_html__( 'pay', 'escalonix' ) . '</label> <input type="number" min="1" max="99" step="1" class="small-text" id="escalonix_c_pay" name="escalonix_c[bogo][pay]" value="' . esc_attr( (int) $c['bogo']['pay'] ) . '"> <span class="description">' . esc_html__( 'It repeats: with 6 units in a 3 for 2, the customer pays 4.', 'escalonix' ) . '</span></div>';
		echo '<div class="escalonix-c__when escalonix-c__fixed" data-when-mode="fixed"><label for="escalonix_c_fixed_type" class="screen-reader-text">' . esc_html__( 'Type', 'escalonix' ) . '</label><select id="escalonix_c_fixed_type" name="escalonix_c[fixed][type]">';
		foreach ( Escalonix_Admin::type_labels() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['fixed']['type'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="escalonix_c_fixed_value" class="screen-reader-text">' . esc_html__( 'Value', 'escalonix' ) . '</label><input type="text" class="wc_input_decimal short" id="escalonix_c_fixed_value" name="escalonix_c[fixed][value]" value="' . esc_attr( '' === $c['fixed']['value'] ? '' : wc_format_localized_decimal( $c['fixed']['value'] ) ) . '" placeholder="50"></div>';
		echo '<div class="escalonix-c__when escalonix-panel" data-when-mode="tiers"><table class="widefat striped escalonix-table"><thead><tr><th>' . esc_html__( 'From (units)', 'escalonix' ) . '</th><th>' . esc_html__( 'Type', 'escalonix' ) . '</th><th>' . esc_html__( 'Value', 'escalonix' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'escalonix' ) . '</span></th></tr></thead><tbody>';
		$tiers = Escalonix_Calculator::sanitize_tiers( $c['tiers'], 1 );
		if ( $tiers ) {
			foreach ( $tiers as $i => $tier ) {
				Escalonix_Admin::row( $i, $tier, 1 );
			}
		} else {
			Escalonix_Admin::row( 0, array(), 1 );
		}
		echo '</tbody></table><p><button type="button" class="button escalonix-add">' . esc_html__( 'Add tier', 'escalonix' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( '% off: 10 = 10% less (recalculated automatically if the price changes). Amount off: subtracted from each unit. Fixed price: what each unit costs from that quantity on.', 'escalonix' ) . '</p></div>';
		echo '<fieldset class="escalonix-c__choices escalonix-c__when" data-when-mode="tiers bogo"><legend><strong>' . esc_html__( 'How quantities are counted', 'escalonix' ) . '</strong></legend>';
		echo self::radio( 'escalonix_c[count]', 'product', $c['count'], __( 'Per product', 'escalonix' ), __( 'Each product reaches its tier on its own.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo self::radio( 'escalonix_c[count]', 'campaign', $c['count'], __( 'Mixing products of this campaign', 'escalonix' ), __( 'Different products of the campaign add up: 2 T-shirts + 1 shirt = 3 units.', 'escalonix' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en radio().
		echo '</fieldset></div>';

		// 4. Fechas.
		/* translators: %s: store time zone, e.g. America/Montevideo. */
		$tz = sprintf( __( 'Store time (%s). Leave empty to start now or never end.', 'escalonix' ), wp_timezone_string() );
		echo '<div class="escalonix-c__section"><h3>' . esc_html__( 'Dates', 'escalonix' ) . '</h3><p class="escalonix-c__dates"><label>' . esc_html__( 'Starts', 'escalonix' ) . '<br><input type="datetime-local" name="escalonix_c[start]" value="' . esc_attr( $c['start'] ) . '"></label> <label>' . esc_html__( 'Ends', 'escalonix' ) . '<br><input type="datetime-local" name="escalonix_c[end]" value="' . esc_attr( $c['end'] ) . '"></label></p><p class="description">' . esc_html( $tz ) . '</p></div>';

		echo '<p class="escalonix-c__note description">' . esc_html__( 'If a product gets several discounts (its own tiers and one or more campaigns), the customer always pays the lowest price. Discounts are never added up.', 'escalonix' ) . '</p>';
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
		if ( ! isset( $_POST['escalonix_campaign_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['escalonix_campaign_nonce'] ) ), 'escalonix_campaign_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$in = isset( $_POST['escalonix_c'] ) && is_array( $_POST['escalonix_c'] ) ? wp_unslash( $_POST['escalonix_c'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea campo por campo abajo.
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
				'type'  => in_array( $ftype, Escalonix_Calculator::TYPES, true ) ? $ftype : 'percent',
				'value' => isset( $in['fixed']['value'] ) ? wc_format_decimal( sanitize_text_field( $in['fixed']['value'] ) ) : '',
			),
			'tiers'       => Escalonix_Admin::tiers_from_post( 1 ),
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
			'title'        => __( 'Campaign', 'escalonix' ),
			'escalonix_status'   => __( 'Status', 'escalonix' ),
			'escalonix_applies'  => __( 'Applies to', 'escalonix' ),
			'escalonix_discount' => __( 'Discount', 'escalonix' ),
			'escalonix_dates'    => __( 'Dates', 'escalonix' ),
		);
	}

	public static function status_labels() {
		return array(
			'active'    => __( 'Active', 'escalonix' ),
			'scheduled' => __( 'Scheduled', 'escalonix' ),
			'expired'   => __( 'Ended', 'escalonix' ),
			'paused'    => __( 'Paused', 'escalonix' ),
			'draft'     => __( 'Draft', 'escalonix' ),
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
		return implode( ', ', $out ) . ( $more > 0 ? ' ' . sprintf( __( '+%d more', 'escalonix' ), $more ) : '' );
	}

	public static function applies_text( $c ) {
		if ( 'categories' === $c['scope'] ) {
			$t = __( 'Categories:', 'escalonix' ) . ' ' . self::names( $c['cats'], 'cat' ) . ( ! empty( $c['subcats'] ) ? ' ' . __( '(with subcategories)', 'escalonix' ) : '' );
		} elseif ( 'products' === $c['scope'] ) {
			$t = __( 'Products:', 'escalonix' ) . ' ' . self::names( $c['products'], 'product' );
		} else {
			$t = __( 'The whole store', 'escalonix' );
		}
		if ( 'logged' === $c['who'] ) {
			$t .= ' · ' . __( 'logged-in customers', 'escalonix' );
		} elseif ( 'roles' === $c['who'] ) {
			$names = array_intersect_key( self::role_names(), array_flip( (array) $c['roles'] ) );
			/* translators: %s: user roles. */
			$t .= ' · ' . sprintf( __( 'only %s', 'escalonix' ), $names ? implode( ', ', $names ) : '–' );
		}
		$ex = array_filter( array( self::names( $c['ex_cats'], 'cat' ), self::names( $c['ex_products'], 'product' ) ) );
		if ( $ex ) {
			/* translators: %s: excluded categories and products. */
			$t .= ' · ' . sprintf( __( 'except %s', 'escalonix' ), implode( ', ', $ex ) );
		}
		return $t;
	}

	/** «3×2» (o «Buy 3, pay 2» en inglés). */
	public static function bogo_short( $buy, $pay ) {
		/* translators: 1: units taken, 2: units paid. Short form, e.g. 3×2 or 3 for 2. */
		return sprintf( __( '%1$d for %2$d', 'escalonix' ), (int) $buy, (int) $pay );
	}

	public static function discount_text( $c ) {
		$bogo = self::bogo_of( $c );
		if ( $bogo ) {
			return self::bogo_short( $bogo['buy'], $bogo['pay'] ) . ( 'campaign' === $c['count'] ? ' · ' . __( 'mixing products', 'escalonix' ) : '' );
		}
		$tiers = self::tiers_of( $c );
		if ( ! $tiers ) {
			return '–';
		}
		$parts = array();
		foreach ( $tiers as $t ) {
			$off     = 'percent' === $t['type'] ? '−' . Escalonix_Calculator::percent_text( $t['value'] ) : ( 'amount_off' === $t['type'] ? '−' . Escalonix_Calculator::plain_price( $t['value'] ) : Escalonix_Calculator::plain_price( $t['value'] ) );
			$parts[] = ( 1 === (int) $t['min'] ? '' : $t['min'] . '+ ' ) . $off;
		}
		$txt = implode( ' · ', $parts );
		if ( 'tiers' === $c['mode'] && 'campaign' === $c['count'] ) { // Mezcla en escalones.
			$txt .= ' · ' . __( 'mixing products', 'escalonix' );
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
			case 'escalonix_status':
				$s = self::status( $post, $c );
				echo '<span class="escalonix-chip escalonix-chip--' . esc_attr( $s ) . '">' . esc_html( self::status_labels()[ $s ] ) . '</span>';
				if ( '' !== $c['label'] ) {
					echo '<br><span class="description">' . esc_html( $c['label'] ) . '</span>';
				}
				break;
			case 'escalonix_applies':
				echo esc_html( self::applies_text( $c ) );
				break;
			case 'escalonix_discount':
				echo esc_html( self::discount_text( $c ) );
				break;
			case 'escalonix_dates':
				$s = self::date_text( $c['start'] );
				$e = self::date_text( $c['end'] );
				if ( ! $s && ! $e ) {
					echo esc_html__( 'Always', 'escalonix' );
				} else {
					/* translators: %s: date and time. */
					echo esc_html( $s ? sprintf( __( 'From %s', 'escalonix' ), $s ) : '' );
					echo $s && $e ? '<br>' : '';
					/* translators: %s: date and time. */
					echo esc_html( $e ? sprintf( __( 'Until %s', 'escalonix' ), $e ) : '' );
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
		$new['escalonix_toggle']    = '<a href="' . esc_url( self::action_url( 'escalonix_campaign_toggle', $post->ID ) ) . '">' . esc_html( empty( $c['enabled'] ) ? __( 'Turn on', 'escalonix' ) : __( 'Pause', 'escalonix' ) ) . '</a>';
		$new['escalonix_duplicate'] = '<a href="' . esc_url( self::action_url( 'escalonix_campaign_duplicate', $post->ID ) ) . '">' . esc_html__( 'Duplicate', 'escalonix' ) . '</a>';
		return array_merge( $new, array_diff_key( $actions, $new ) );
	}

	private static function check_action( $action ) {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $id || ! current_user_can( self::CAP ) || self::CPT !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'escalonix' ), 403 );
		}
		check_admin_referer( $action . '_' . $id );
		return $id;
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'escalonix_msg', $msg, admin_url( 'edit.php?post_type=' . self::CPT ) ) );
		exit;
	}

	public static function toggle() {
		$id            = self::check_action( 'escalonix_campaign_toggle' );
		$c             = self::get( $id );
		$c['enabled']  = empty( $c['enabled'] );
		update_post_meta( $id, self::META, $c );
		self::rebuild();
		self::back( $c['enabled'] ? 'on' : 'paused' );
	}

	public static function duplicate() {
		$id   = self::check_action( 'escalonix_campaign_duplicate' );
		$c    = self::get( $id );
		$c['enabled'] = false;
		$new  = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				/* translators: %s: campaign name. */
				'post_title'  => sprintf( __( '%s (copy)', 'escalonix' ), get_the_title( $id ) ),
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
		if ( ! $screen || 'edit-' . self::CPT !== $screen->id || ! isset( $_GET['escalonix_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo muestra un aviso.
			return;
		}
		$msgs = array(
			'on'     => __( 'Campaign turned on.', 'escalonix' ),
			'paused' => __( 'Campaign paused.', 'escalonix' ),
			'copied' => __( 'Campaign duplicated. The copy is paused until you turn it on.', 'escalonix' ),
		);
		$key = sanitize_key( wp_unslash( $_GET['escalonix_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo muestra un aviso.
		if ( isset( $msgs[ $key ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $key ] ) . '</p></div>';
		}
	}
}
