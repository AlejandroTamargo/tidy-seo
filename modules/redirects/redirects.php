<?php
/**
 * Módulo «Redirecciones y 404».
 *
 * Es Redirect Manager 1.0.3 dentro de la suite, con los prefijos rdm_ →
 * seos_rdm_ y sus tablas → seos_redirects / seos_404_log, para poder
 * convivir con el plugin original mientras se migra. Novedades:
 *   · tipo 410 (contenido eliminado, sin destino)
 *   · redirección automática al cambiar el slug de algo publicado
 *   · seos_rdm_redirige(): el sitemap la usa para no listar URLs que
 *     redirigen
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_RDM_VERSION',          '1.2.0' );
define( 'SEOS_RDM_URL',              SEOS_URL . 'modules/redirects/' );
define( 'SEOS_RDM_TABLE_REDIRECTS',  'seos_redirects' );
define( 'SEOS_RDM_TABLE_LOG',        'seos_404_log' );

require_once __DIR__ . '/install.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/router.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/origin.php';

if ( is_admin() ) {
	require_once __DIR__ . '/admin.php';
	require_once __DIR__ . '/admin-redirects.php';
	require_once __DIR__ . '/admin-log.php';
	require_once __DIR__ . '/admin-tools.php';
}

/* ¿Hay una redirección activa exacta para esta ruta? (para el sitemap) */
function seos_rdm_redirige( $url ) {
	$path = seos_rdm_normalize_path( $url );
	foreach ( seos_rdm_get_all_redirects() as $r ) {
		if ( (int) $r->is_regex === 0 && substr( (string) $r->source, -1 ) !== '*'
			&& seos_rdm_normalize_path( (string) $r->source ) === $path ) {
			return true;
		}
	}
	return false;
}

/* ── Cambio de slug → 301 automática ──────────────────────────
 * Si algo publicado cambia de URL, la vieja redirige a la nueva. Sin
 * esto, cada enlace de fuera y cada resultado de Google a la URL vieja
 * acaba en un 404 hasta que alguien se da cuenta. */
add_action( 'post_updated', function ( $post_id, $after, $before ) {
	if ( $before->post_status !== 'publish' || $after->post_status !== 'publish' ) return;
	if ( wp_is_post_revision( $post_id ) || $before->post_name === $after->post_name && $before->post_parent === $after->post_parent ) return;
	$pto = get_post_type_object( $after->post_type );
	if ( ! $pto || ! $pto->public ) return;

	$viejo = seos_rdm_normalize_path( get_permalink( $before ) );
	$nuevo = seos_rdm_normalize_path( get_permalink( $after ) );
	if ( $viejo === $nuevo || $viejo === '/' ) return;

	global $wpdb;
	$tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );

	/* La URL nueva vuelve a tener contenido: si algo la redirigía (p. ej.
	 * se cambia un slug y luego se deja como estaba), esa redirección ya
	 * sobra, y si se quedara reapuntada acabaría siendo un bucle A→A. */
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl} WHERE is_regex = 0 AND source IN (%s, %s)", $nuevo, trailingslashit( $nuevo ) ) );

	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE source = %s", $viejo ) ) ) return;

	/* Si alguien redirigía A LA URL vieja, ahora va directo a la nueva:
	 * nada de cadenas A→B→C. */
	$wpdb->query( $wpdb->prepare( "UPDATE {$tbl} SET target = %s WHERE target IN (%s, %s)", trailingslashit( $nuevo ), $viejo, trailingslashit( $viejo ) ) );

	$wpdb->insert( $tbl, array(
		'source'    => $viejo,
		'target'    => trailingslashit( $nuevo ),
		'type'      => 301,
		'is_regex'  => 0,
		'is_active' => 1,
		'note'      => __( 'Automática: cambio de slug', 'tidy-seo' ),
	) );
}, 10, 3 );
