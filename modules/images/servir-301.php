<?php
/**
 * Imágenes · servir las 301 de las imágenes convertidas a WebP.
 *
 * Va aparte porque se carga también con el módulo apagado (solo si alguna
 * vez se creó una de estas 301, opción seos_img_301): los archivos viejos
 * ya no existen y, sin esto, sus URLs darían 404. Es la única excepción a
 * «un módulo apagado no añade nada». En cada petición que no es de una
 * imagen es solo una comparación de texto.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/optimize-core.php';

function seos_img_redirects_tabla() {
	global $wpdb;
	return $wpdb->prefix . 'seos_img_redirects';
}

/* Ruta de uploads desde la raíz de la web («/wp-content/uploads»). */
function seos_img_base_path() {
	return rtrim( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ), '/' );
}

/* Si piden una imagen que ya no existe (el servidor sirve las que existen
 * sin pasar por WordPress) y hay una 301 suya, se redirige. */
add_action( 'init', 'seos_img_redirect_servir', 1 );

function seos_img_redirect_servir() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
	if ( $uri === '' || ! preg_match( '/\.(jpe?g|png|webp|gif)(\?|#|$)/i', $uri ) ) return;
	$ruta = seos_img_ruta_imagen( $uri, seos_img_base_path() );
	if ( $ruta === null ) return;
	global $wpdb;
	$t        = seos_img_redirects_tabla();
	$antes    = $wpdb->suppress_errors( true ); // sin la tabla todavía, sin ruido
	$target   = $wpdb->get_var( $wpdb->prepare( "SELECT target FROM {$t} WHERE source = %s ORDER BY id DESC LIMIT 1", $ruta ) ); // phpcs:ignore
	$wpdb->suppress_errors( $antes );
	if ( ! $target ) return;
	$h   = wp_parse_url( home_url() );
	$url = ( $h['scheme'] ?? 'https' ) . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' )
		. implode( '/', array_map( 'rawurlencode', explode( '/', $target ) ) );
	header( seos_img_cabecera_cache_301() );
	wp_redirect( $url, 301, 'Tidy SEO' ); // phpcs:ignore -- misma web
	exit;
}
