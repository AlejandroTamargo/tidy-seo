<?php
/**
 * Router: intenta hacer match de la URL actual con una definición de redirect.
 * Se engancha muy temprano en template_redirect (prio 1) para actuar antes que
 * otros plugins/temas.
 *
 * Matching:
 *   1. Match exacto (más rápido, 95% de casos reales).
 *   2. Wildcard: source acaba en "*" → prefijo. Se puede referenciar en target con $1.
 *   3. Regex: is_regex=1 → preg_match del source completo (con delimitadores).
 *
 * Al hacer match, incrementa hits y last_hit_at, marca la url en el log 404
 * como resuelta si estaba pendiente, y hace wp_redirect + exit.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'template_redirect', 'seos_rdm_router', 1 );

function seos_rdm_router() {
    $req_uri = seos_rdm_current_request_uri();
    if ( seos_rdm_is_ignored_path( $req_uri ) ) return;

    $path       = seos_rdm_normalize_path( $req_uri );
    $query      = wp_parse_url( $req_uri, PHP_URL_QUERY );
    $redirects  = seos_rdm_get_all_redirects();
    if ( ! $redirects ) return;

    foreach ( $redirects as $r ) {
        $source = (string) $r->source;
        $target = (string) $r->target;

        // Regex explícito
        if ( (int) $r->is_regex === 1 ) {
            if ( @preg_match( $source, $path, $matches ) ) {
                // Sustituye $1, $2… en el target con los grupos capturados
                $resolved = $target;
                foreach ( $matches as $idx => $val ) {
                    if ( $idx === 0 ) continue;
                    $resolved = str_replace( '$' . $idx, $val, $resolved );
                }
                seos_rdm_record_hit( (int) $r->id );
                seos_rdm_mark_log_resolved( $path );
                seos_rdm_do_redirect( $resolved, (int) $r->type, (string) $query );
            }
            continue;
        }

        // Wildcard: source con "*" al final
        if ( substr( $source, -1 ) === '*' ) {
            $raw  = substr( $source, 0, -1 );
            $base = rtrim( seos_rdm_normalize_path( $raw ), '/' ); // "" para "/*"
            // "/blog/*" solo cubre /blog y lo que cuelga de él (no /blogger);
            // "/blog*", sin barra, es un prefijo de texto y sí lo cubre.
            $por_segmento = substr( $raw, -1 ) === '/';
            if ( $base === '' || $path === $base || strpos( $path, $base . '/' ) === 0 || ( ! $por_segmento && strpos( $path, $base ) === 0 ) ) {
                $captured = ltrim( substr( $path, strlen( $base ) ), '/' );
                $resolved = str_replace( '$1', $captured, $target );
                seos_rdm_record_hit( (int) $r->id );
                seos_rdm_mark_log_resolved( $path );
                seos_rdm_do_redirect( $resolved, (int) $r->type, (string) $query );
            }
            continue;
        }

        // Match exacto (normalizando también el source por si se guardó con trailing slash)
        $normalized_source = seos_rdm_normalize_path( $source );
        if ( $path === $normalized_source ) {
            seos_rdm_record_hit( (int) $r->id );
            seos_rdm_mark_log_resolved( $path );
            seos_rdm_do_redirect( $target, (int) $r->type, (string) $query );
        }
    }
}

/* Incrementa el contador de hits del redirect matched. */
function seos_rdm_record_hit( $id ) {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$tbl} SET hits = hits + 1, last_hit_at = NOW() WHERE id = %d",
        $id
    ) );
}

/* Si esta URL estaba en el log de 404s, márcala como resuelta.
 * Así el admin puede filtrar "pendientes" y no ver las que ya arreglaste. */
function seos_rdm_mark_log_resolved( $path ) {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_LOG );
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$tbl} SET is_resolved = 1 WHERE url = %s AND is_resolved = 0",
        $path
    ) );
}
