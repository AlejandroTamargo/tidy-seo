<?php
/**
 * Utilidades compartidas.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* Tabla completa con prefijo del site. */
function seos_rdm_table( $key ) {
    global $wpdb;
    return $wpdb->prefix . $key;
}

/* Normaliza una URL de request: solo path, con "/" al principio, sin trailing slash
 * (excepto la raíz). Case-sensitive; los usuarios que suban de un servidor case-insensitive
 * pueden convertir a lowercase manualmente con un checkbox futuro. */
function seos_rdm_normalize_path( $url ) {
    $parts = wp_parse_url( $url );
    $path  = isset( $parts['path'] ) ? $parts['path'] : '/';
    // Decodifica %20, %C3%B1, etc. para poder comparar con lo que el usuario escribe
    $path  = rawurldecode( $path );
    // Elimina trailing slash (salvo raíz)
    if ( strlen( $path ) > 1 && substr( $path, -1 ) === '/' ) {
        $path = rtrim( $path, '/' );
    }
    // Asegura leading slash
    if ( $path === '' || $path[0] !== '/' ) {
        $path = '/' . $path;
    }
    return $path;
}

/* URL actual (path completo con query si existe, para hacer match también contra ?a=b). */
function seos_rdm_current_request_uri() {
    $req = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
    return (string) $req;
}

/* Rutas de WP que nunca deben pasar por el router (evita bucles y bloquear el admin). */
function seos_rdm_is_ignored_path( $path ) {
    $ignored = array(
        '/wp-admin', '/wp-login.php', '/wp-cron.php',
        '/wp-json', '/xmlrpc.php', '/wp-content', '/wp-includes',
    );
    foreach ( $ignored as $prefix ) {
        if ( strpos( $path, $prefix ) === 0 ) return true;
    }
    return false;
}

/* Detección heurística ligera de bots (para excluir del log de 404s). */
function seos_rdm_is_bot() {
    $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    if ( $ua === '' ) return true;
    return (bool) preg_match( '/bot|crawl|slurp|spider|mediapartners|facebookexternalhit|whatsapp|telegram|discord|preview/i', $ua );
}

/* Aplica un redirect matched. Añade $query_string si el target no lleva query propio. */
function seos_rdm_do_redirect( $target, $type, $original_query = '' ) {
    /* 410: contenido eliminado a propósito. No hay destino: se sirve la
     * plantilla 404 con el código 410, que le dice a Google que no vuelva. */
    if ( (int) $type === 410 ) {
        global $wp_query;
        status_header( 410 );
        nocache_headers();
        if ( $wp_query ) $wp_query->set_404();
        $tpl = get_404_template();
        if ( $tpl ) { include $tpl; } else { echo '<h1>410 Gone</h1>'; }
        exit;
    }
    // Si el target es relativo, añadir el host actual
    if ( strpos( $target, 'http://' ) !== 0 && strpos( $target, 'https://' ) !== 0 ) {
        // Añadir query original si el target no la tiene
        if ( $original_query && strpos( $target, '?' ) === false ) {
            $target .= '?' . $original_query;
        }
        $target = home_url( $target );
    }
    wp_redirect( esc_url_raw( $target ), (int) $type );
    exit;
}

/* Sanitiza un tipo HTTP a los permitidos por el plugin. */
function seos_rdm_sanitize_type( $type ) {
    $type = (int) $type;
    return in_array( $type, array( 301, 302, 307, 308, 410 ), true ) ? $type : 301;
}

/* Reglas del ajustes con defaults. */
function seos_rdm_get_settings() {
    $defaults = array(
        'log_enabled'      => 1,
        'log_ignore_admin' => 1,
        'log_ignore_bots'  => 1,
        'log_max_rows'     => 5000,
    );
    $stored = get_option( 'seos_rdm_settings', array() );
    return array_merge( $defaults, is_array( $stored ) ? $stored : array() );
}

/* Redirects cacheados en memory (una query por request como máximo). */
function seos_rdm_get_all_redirects() {
    static $cache = null;
    if ( $cache !== null ) return $cache;
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
    $cache = $wpdb->get_results( "SELECT * FROM {$tbl} WHERE is_active = 1 ORDER BY is_regex ASC, id ASC" );
    return $cache ?: array();
}
