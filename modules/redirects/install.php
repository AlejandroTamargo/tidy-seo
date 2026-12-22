<?php
/**
 * Instalación / desinstalación del plugin.
 *
 * Crea dos tablas al activar:
 *   {prefix}seos_rdm_redirects  → definiciones de redirect
 *   {prefix}seos_rdm_404_log    → log agrupado de 404s
 *   {prefix}seos_404_refs       → de dónde llega cada 404 (referers)
 *
 * Al desactivar no borra datos (por si el usuario reactiva).
 * El borrado real está en uninstall.php (WP lo ejecuta al desinstalar).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_rdm_activate() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $tbl_r   = $wpdb->prefix . SEOS_RDM_TABLE_REDIRECTS;
    $tbl_l   = $wpdb->prefix . SEOS_RDM_TABLE_LOG;

    /* ── Tabla de redirects ──────────────────────────────
     * source   → path relativo de origen (ej. /blog/vieja-url/)
     * target   → destino, absoluto o relativo
     * type     → código HTTP: 301 (permanent), 302 (temp), 307, 308
     * is_regex → 1 si source es una expresión regular (delimitadores incluidos)
     * is_active→ 0 desactiva sin borrar
     * hits     → contador de veces que se aplicó
     * INDEX en source acelera la búsqueda exacta (95% de los casos).
     */
    $sql_r = "CREATE TABLE {$tbl_r} (
        id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        source         VARCHAR(500) NOT NULL,
        target         VARCHAR(500) NOT NULL,
        type           SMALLINT UNSIGNED NOT NULL DEFAULT 301,
        is_regex       TINYINT(1) NOT NULL DEFAULT 0,
        is_active      TINYINT(1) NOT NULL DEFAULT 1,
        note           VARCHAR(255) NOT NULL DEFAULT '',
        hits           BIGINT UNSIGNED NOT NULL DEFAULT 0,
        last_hit_at    DATETIME NULL DEFAULT NULL,
        created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY source_idx (source(191)),
        KEY active_idx (is_active)
    ) {$charset};";

    /* ── Tabla de log 404 ────────────────────────────────
     * UNIQUE en url para agrupar hits con INSERT ON DUPLICATE.
     * Guardamos primer y último "visto" + hits totales, evita
     * millones de filas si un bot escanea rutas inexistentes.
     */
    $sql_l = "CREATE TABLE {$tbl_l} (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        url          VARCHAR(500) NOT NULL,
        referrer     VARCHAR(500) NOT NULL DEFAULT '',
        user_agent   VARCHAR(500) NOT NULL DEFAULT '',
        hits         BIGINT UNSIGNED NOT NULL DEFAULT 1,
        first_seen   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        is_resolved  TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY url_uniq (url(191)),
        KEY resolved_idx (is_resolved),
        KEY last_seen_idx (last_seen)
    ) {$charset};";

    /* ── Referers de cada 404 ─────────────────────────────
     * Una fila por URL y referer distinto ('' = llegó sin referer), con sus
     * visitas: dice de dónde sale cada 404 (origin.php).
     */
    $tbl_f = $wpdb->prefix . 'seos_404_refs';
    $sql_f = "CREATE TABLE {$tbl_f} (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        url_hash    CHAR(32) NOT NULL,
        ref         VARCHAR(500) NOT NULL DEFAULT '',
        ref_hash    CHAR(32) NOT NULL,
        user_agent  VARCHAR(500) NOT NULL DEFAULT '',
        hits        BIGINT UNSIGNED NOT NULL DEFAULT 1,
        first_seen  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY url_ref (url_hash,ref_hash)
    ) {$charset};";

    dbDelta( $sql_r );
    dbDelta( $sql_l );
    dbDelta( $sql_f );

    add_option( 'seos_rdm_version', SEOS_RDM_VERSION );
    add_option( 'seos_rdm_settings', array(
        'log_enabled'      => 1,
        'log_ignore_admin' => 1,
        'log_ignore_bots'  => 1,
        'log_max_rows'     => 5000, // pruning automático
    ), '', false );
}

function seos_rdm_deactivate() {
    // No borramos datos al desactivar. Solo limpia el object cache.
    wp_cache_flush();
}

/* Migración cuando cambia SEOS_RDM_VERSION (para futuras versiones). */
add_action( 'plugins_loaded', 'seos_rdm_maybe_upgrade' );
function seos_rdm_maybe_upgrade() {
    $installed = get_option( 'seos_rdm_version' );
    if ( $installed !== SEOS_RDM_VERSION ) {
        seos_rdm_activate(); // dbDelta es idempotente: crea/actualiza según haga falta
        update_option( 'seos_rdm_version', SEOS_RDM_VERSION );
    }
}
