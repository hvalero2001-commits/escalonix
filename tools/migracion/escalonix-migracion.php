<?php
/**
 * Plugin Name: Escalonix – Migración desde Precios por Cantidad
 * Description: Herramienta de un solo uso. Al activarla pasa los escalones, campañas y ajustes de «Precios por Cantidad» (0.5.x) a Escalonix, instala las traducciones al español, desactiva el plugin anterior y activa Escalonix. Después se puede borrar.
 * Version: 1.0.0
 * Author: Hernán Oliva-Valero
 * License: GPLv2 or later
 * Requires Plugins: woocommerce
 *
 * Los datos se renombran en la base (no se duplican). Se puede ejecutar más de una vez sin efectos adicionales.
 *
 * @package Escalonix
 */

defined( 'ABSPATH' ) || exit;

const ESCALONIX_MIG_OLD = 'precios-por-cantidad/precios-por-cantidad.php';
const ESCALONIX_MIG_NEW = 'escalonix/escalonix.php';

register_activation_hook( __FILE__, 'escalonix_mig_run' );

function escalonix_mig_run() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	if ( ! file_exists( WP_PLUGIN_DIR . '/' . ESCALONIX_MIG_NEW ) ) {
		wp_die( 'Primero instalá Escalonix (sin borrar Precios por Cantidad) y después activá esta herramienta.', 'Migración a Escalonix', array( 'back_link' => true ) );
	}

	deactivate_plugins( ESCALONIX_MIG_OLD );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$done = array();

	// Escalones de los productos y datos de las campañas. Si el producto ya tiene datos nuevos, se respetan.
	foreach ( array( '_ppc_tiers' => '_escalonix_tiers', '_ppc_campaign' => '_escalonix_campaign' ) as $old => $new ) {
		$done[ $new ] = 0;
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old ) ) as $id ) {
			if ( ! metadata_exists( 'post', (int) $id, $new ) ) {
				$done[ $new ] += (int) $wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new ), array( 'post_id' => (int) $id, 'meta_key' => $old ) );
			}
		}
	}
	$done['campaigns'] = (int) $wpdb->update( $wpdb->posts, array( 'post_type' => 'escalonix_campaign' ), array( 'post_type' => 'ppc_campaign' ) );
	$done['orders']    = (int) $wpdb->update( $wpdb->prefix . 'woocommerce_order_itemmeta', array( 'meta_key' => '_escalonix_tier' ), array( 'meta_key' => '_ppc_tier' ) );
	$done['pages']     = (int) $wpdb->query( "UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, '[precios_por_cantidad', '[escalonix' ) WHERE post_content LIKE '%[precios\\_por\\_cantidad%'" );
	// phpcs:enable

	// Ajustes (lista cerrada, para no tocar opciones de otros plugins).
	$done['settings'] = 0;
	foreach ( array( 'show_on_product', 'layout', 'title', 'unit_label', 'best_label', 'click_sets_qty', 'update_price', 'color_main', 'color_accent', 'radius', 'count_variations', 'show_nudge', 'nudge_text', 'show_savings', 'show_badge', 'badge_text' ) as $k ) {
		$v = get_option( 'ppc_' . $k, null );
		if ( null !== $v ) {
			update_option( 'escalonix_' . $k, $v );
			delete_option( 'ppc_' . $k );
			$done['settings']++;
		}
	}
	delete_option( 'ppc_campaigns_cache' );
	delete_option( 'escalonix_campaigns_cache' ); // Escalonix la rearma sola.

	// Traducciones: en la carpeta de idiomas de WordPress, donde luego llegarán las de translate.wordpress.org.
	$done['languages'] = 0;
	$dir = WP_LANG_DIR . '/plugins/';
	if ( wp_mkdir_p( $dir ) ) {
		foreach ( (array) glob( __DIR__ . '/languages/escalonix-*.mo' ) as $mo ) {
			$done['languages'] += (int) ( file_exists( $dir . basename( $mo ) ) || copy( $mo, $dir . basename( $mo ) ) );
		}
	}

	wp_cache_flush();
	$r = activate_plugin( ESCALONIX_MIG_NEW );
	$done['active'] = ! is_wp_error( $r );
	update_option( 'escalonix_mig_result', $done, false );
}

register_deactivation_hook(
	__FILE__,
	function () {
		delete_option( 'escalonix_mig_result' );
	}
);

add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		$d      = get_option( 'escalonix_mig_result' );
		if ( ! $d || ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-%s"><p><strong>Migración a Escalonix:</strong> %s</p></div>',
			$d['active'] && 3 === $d['languages'] ? 'success' : 'warning',
			esc_html(
				sprintf(
					'%d productos con escalones, %d campañas, %d ajustes, %d líneas de pedido, %d páginas con shortcode, %d traducciones. Escalonix %s. Vaciá la caché del sitio, revisá un producto y después podés borrar esta herramienta y «Precios por Cantidad».',
					$d['_escalonix_tiers'], $d['campaigns'], $d['settings'], $d['orders'], $d['pages'], $d['languages'],
					$d['active'] ? 'quedó activo' : 'NO se pudo activar: activalo a mano'
				)
			)
		);
	}
);
