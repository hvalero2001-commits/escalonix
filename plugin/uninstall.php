<?php
/**
 * Al borrar el plugin: quita sus ajustes. Los escalones de los productos (_escalonix_tiers) se conservan
 * por si se vuelve a instalar; para borrarlos también, definir ESCALONIX_REMOVE_ALL_DATA en wp-config.php.
 *
 * @package Escalonix
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'escalonix\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
if ( defined( 'ESCALONIX_REMOVE_ALL_DATA' ) && ESCALONIX_REMOVE_ALL_DATA ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_escalonix_tiers' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
if ( defined( 'ESCALONIX_REMOVE_ALL_DATA' ) && ESCALONIX_REMOVE_ALL_DATA ) {
	// Campañas (tipo de contenido escalonix_campaign) y sus datos.
	$escalonix_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'escalonix_campaign' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $escalonix_ids as $escalonix_id ) {
		wp_delete_post( (int) $escalonix_id, true );
	}
}
