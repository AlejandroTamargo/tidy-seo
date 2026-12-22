<?php
/**
 * Desinstalar: WordPress lo ejecuta al BORRAR el plugin (no al
 * desactivarlo). Borra opciones, metadatos _seos_* y tablas propias.
 *
 * Para conservar los datos al borrar el plugin, define en wp-config.php:
 *   define( 'SEOS_KEEP_DATA', true );
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;
if ( defined( 'SEOS_KEEP_DATA' ) && SEOS_KEEP_DATA ) return;

global $wpdb;

/* seos_gsc y sus cron son de SEO Suite, el plugin del que nace Tidy SEO: se borran por si la web venía de él. */
foreach ( array( 'seos_redirects', 'seos_404_log', 'seos_404_refs', 'seos_ilc_index', 'seos_ilc_links', 'seos_ilc_suggestions', 'seos_ilc_terms', 'seos_gsc', 'seos_schema', 'seos_audit', 'seos_img_redirects' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$t}" ); // phpcs:ignore
}

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'seos\\_%' OR option_name LIKE '\\_transient\\_seos\\_%' OR option_name LIKE '\\_transient\\_timeout\\_seos\\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_seos\\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_seos\\_%'" );
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '\\_seos\\_%'" );

foreach ( array( 'seos_ilc_process_queue', 'seos_ilc_full_audit', 'seos_gsc_sync', 'seos_gsc_sync_relleno', 'seos_audit_cron', 'seos_audit_tick', 'seos_img_limpiar_tmp' ) as $h ) {
	wp_clear_scheduled_hook( $h );
}

/* Temporales de «Optimizar imágenes» (vistas previas y ZIP de copia sin descargar). */
$seos_tmp = wp_upload_dir()['basedir'] . '/tidy-seo-tmp';
if ( is_dir( $seos_tmp ) ) {
	foreach ( array_merge( (array) glob( $seos_tmp . '/*' ), array( $seos_tmp . '/.htaccess' ) ) as $f ) {
		if ( is_file( $f ) ) @unlink( $f ); // phpcs:ignore
	}
	@rmdir( $seos_tmp ); // phpcs:ignore
}
