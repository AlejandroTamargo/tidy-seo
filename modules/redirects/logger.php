<?php
/**
 * Logger de 404s.
 *
 * Se engancha muy tarde en template_redirect (prio 999) para que:
 *   - El router del propio plugin ya haya podido redirigir (no loguearíamos).
 *   - Otros plugins de redirect/SEO también hayan tenido oportunidad.
 *
 * Solo loguea si is_404() es true. Agrupa por url con INSERT ON DUPLICATE
 * KEY UPDATE para evitar filas duplicadas si un bot escanea la misma ruta N veces.
 *
 * Pruning: si la tabla supera log_max_rows, borra las más antiguas por lote.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'template_redirect', 'seos_rdm_log_404', 999 );

function seos_rdm_log_404() {
    if ( ! is_404() ) return;
    if ( ! empty( $_SERVER['HTTP_X_SEOS_CHECK'] ) ) return; // la comprobación del propio log (origin.php)

    $s = seos_rdm_get_settings();
    if ( empty( $s['log_enabled'] ) ) return;

    if ( ! empty( $s['log_ignore_admin'] ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) return;
    if ( ! empty( $s['log_ignore_bots'] )  && seos_rdm_is_bot() ) return;

    $path = seos_rdm_normalize_path( seos_rdm_current_request_uri() );
    if ( seos_rdm_is_ignored_path( $path ) ) return;
    if ( seos_rdm_is_noise_404( $path ) )    return; // sondas de infraestructura, no páginas rotas

    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_LOG );

    $referrer   = isset( $_SERVER['HTTP_REFERER'] )     ? substr( wp_unslash( $_SERVER['HTTP_REFERER'] ), 0, 500 )     : '';
    $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] )  ? substr( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 500 )  : '';

    // ON DUPLICATE KEY UPDATE agrupa por url (UNIQUE en install.php)
    $wpdb->query( $wpdb->prepare(
        "INSERT INTO {$tbl} (url, referrer, user_agent, hits, first_seen, last_seen)
         VALUES (%s, %s, %s, 1, NOW(), NOW())
         ON DUPLICATE KEY UPDATE
            hits = hits + 1,
            last_seen = NOW(),
            referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer),
            user_agent = IF(VALUES(user_agent) <> '', VALUES(user_agent), user_agent),
            is_resolved = 0",
        $path, $referrer, $user_agent
    ) );
    seos_rdm_log_ref( $path, $referrer, $user_agent );

    // Pruning ocasional (1% de las requests, para no penalizar)
    if ( mt_rand( 1, 100 ) === 1 ) {
        seos_rdm_prune_log( (int) $s['log_max_rows'] );
    }
}

/**
 * ¿Es este 404 "ruido" de infraestructura y no una página rota real?
 *
 * Navegadores, apps y servicios de Google/Apple sondean rutas fijas
 * (iconos en la raíz, /.well-known/*, ads.txt…) aunque el sitio no las
 * declare. Devuelven 404 legítimamente y seguirán llegando siempre, así
 * que loguearlas solo ensucia el informe y esconde los 404 que SÍ importan
 * (páginas reales enlazadas o indexadas). Estas NO se registran.
 *
 * La lista es filtrable por si quieres afinar:
 *   add_filter( 'seos_rdm_noise_404_patterns', function ( $p ) { $p[] = '#^/xxx#'; return $p; } );
 */
function seos_rdm_is_noise_404( $path ) {
    $patterns = array(
        '#^/\.well-known/#i',                 // traffic-advice, assetlinks, security.txt, etc.
        '#^/apple-touch-icon(-precomposed)?(-\d+x\d+)?\.png$#i',
        '#^/favicon\.ico$#i',
        '#^/browserconfig\.xml$#i',
        '#^/(app-)?ads\.txt$#i',
        '#^/manifest\.json$#i',
    );
    $patterns = apply_filters( 'seos_rdm_noise_404_patterns', $patterns );

    foreach ( $patterns as $re ) {
        if ( @preg_match( $re, $path ) ) return true;
    }
    return false;
}

/* Borra las filas más antiguas si superamos el máximo configurado. */
function seos_rdm_prune_log( $max_rows ) {
    if ( $max_rows <= 0 ) return;
    global $wpdb;
    $tbl   = seos_rdm_table( SEOS_RDM_TABLE_LOG );
    $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl}" );
    if ( $count <= $max_rows ) return;

    $to_delete = $count - $max_rows;
    $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$tbl} ORDER BY last_seen ASC LIMIT %d",
        $to_delete
    ) );
    seos_rdm_prune_refs();
}
