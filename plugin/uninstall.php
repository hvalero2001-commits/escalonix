<?php
/**
 * Al borrar el plugin: quita sus ajustes. Los escalones de los productos (_ppc_tiers) se conservan
 * por si se vuelve a instalar; para borrarlos también, definir PPC_REMOVE_ALL_DATA en wp-config.php.
 *
 * @package PreciosPorCantidad
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ppc\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
if ( defined( 'PPC_REMOVE_ALL_DATA' ) && PPC_REMOVE_ALL_DATA ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_ppc_tiers' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
