<?php
/**
 * Tab: Ajustes + Import/Export JSON.
 * El JSON exportado es autosuficiente para reimportar en otro sitio.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_rdm_handle_tools_post() {
    if ( ! isset( $_POST['seos_rdm_tools_action'] ) ) return array();
    check_admin_referer( 'seos_rdm_tools_action' );

    $action = sanitize_key( wp_unslash( $_POST['seos_rdm_tools_action'] ) );

    if ( $action === 'save_settings' ) {
        $new = array(
            'log_enabled'      => ! empty( $_POST['log_enabled'] )      ? 1 : 0,
            'log_ignore_admin' => ! empty( $_POST['log_ignore_admin'] ) ? 1 : 0,
            'log_ignore_bots'  => ! empty( $_POST['log_ignore_bots'] )  ? 1 : 0,
            'log_max_rows'     => max( 100, (int) ( $_POST['log_max_rows'] ?? 5000 ) ),
        );
        update_option( 'seos_rdm_settings', $new );
        return array( 'ok' => true, 'msg' => __( 'Ajustes guardados.', 'tidy-seo' ) );
    }

    if ( $action === 'import' ) {
        $raw = (string) wp_unslash( $_POST['import_json'] ?? '' );
        if ( trim( $raw ) === '' ) {
            return array( 'ok' => false, 'msg' => __( 'Pega un JSON válido para importar.', 'tidy-seo' ) );
        }
        return seos_rdm_do_import( $raw, ! empty( $_POST['import_replace'] ) );
    }

    return array();
}

function seos_rdm_do_import( $raw, $replace = false ) {
    $data = json_decode( $raw, true );
    if ( ! is_array( $data ) ) {
        return array( 'ok' => false, 'msg' => __( 'JSON inválido.', 'tidy-seo' ) );
    }
    // Aceptamos dos formatos: { "redirects": [...] } o directamente [...]
    $rows = isset( $data['redirects'] ) && is_array( $data['redirects'] ) ? $data['redirects'] : $data;
    if ( ! is_array( $rows ) ) {
        return array( 'ok' => false, 'msg' => __( 'Estructura JSON no reconocida.', 'tidy-seo' ) );
    }

    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );

    // Primero se valida todo: «Sustituir» no vacía la tabla si no hay
    // nada válido que poner en su lugar.
    $valid   = array();
    $skipped = 0;
    foreach ( $rows as $row ) {
        if ( ! is_array( $row ) ) { $skipped++; continue; }
        $source = isset( $row['source'] ) ? trim( (string) $row['source'] ) : '';
        $target = isset( $row['target'] ) ? trim( (string) $row['target'] ) : '';
        $type   = seos_rdm_sanitize_type( $row['type'] ?? 301 );
        // Un 410 no tiene destino: así es como se exporta.
        if ( $source === '' || ( $target === '' && $type !== 410 ) ) { $skipped++; continue; }

        $valid[] = array(
            'source'    => $source,
            'target'    => $target,
            'type'      => $type,
            'is_regex'  => ! empty( $row['is_regex'] )  ? 1 : 0,
            'is_active' => isset( $row['is_active'] ) ? (int) (bool) $row['is_active'] : 1,
            'note'      => sanitize_text_field( (string) ( $row['note'] ?? '' ) ),
            'hits'      => isset( $row['hits'] ) ? (int) $row['hits'] : 0,
        );
    }
    if ( ! $valid ) {
        return array( 'ok' => false, 'msg' => __( 'El JSON no trae ninguna redirección válida. No se ha cambiado nada.', 'tidy-seo' ) );
    }

    if ( $replace ) {
        $wpdb->query( "TRUNCATE TABLE {$tbl}" );
    }

    $imported = 0;
    foreach ( $valid as $data_ins ) {
        // Salta duplicados por source (con «Sustituir», los repetidos del propio JSON)
        $exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE source = %s", $data_ins['source'] ) );
        if ( $exists ) { $skipped++; continue; }

        $wpdb->insert( $tbl, $data_ins );
        $imported++;
    }

    return array( 'ok' => true, 'msg' => sprintf(
        /* translators: %1$d = importadas, %2$d = saltadas */
        __( 'Importadas %1$d redirecciones (%2$d saltadas por duplicado o formato inválido).', 'tidy-seo' ),
        $imported, $skipped
    ) );
}

function seos_rdm_export_json() {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
    $rows = $wpdb->get_results( "SELECT source, target, type, is_regex, is_active, note, hits FROM {$tbl} ORDER BY id ASC", ARRAY_A );
    return wp_json_encode( array(
        'plugin'    => 'seo-suite',
        'version'   => SEOS_RDM_VERSION,
        'exported'  => current_time( 'mysql' ),
        'redirects' => $rows ?: array(),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

function seos_rdm_render_tools_tab() {
    $s = seos_rdm_get_settings();
    $export = seos_rdm_export_json();
    ?>
    <div class="rdm-panel">
        <h2 class="rdm-panel-title"><?php esc_html_e( 'Ajustes del log', 'tidy-seo' ); ?></h2>
        <form method="post" class="rdm-form">
            <?php wp_nonce_field( 'seos_rdm_tools_action' ); ?>
            <input type="hidden" name="seos_rdm_tools_action" value="save_settings">
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Activar log de 404s', 'tidy-seo' ); ?></th>
                    <td><label><input type="checkbox" name="log_enabled" value="1" <?php checked( $s['log_enabled'], 1 ); ?>> <?php esc_html_e( 'Registra las URLs solicitadas que devuelven 404', 'tidy-seo' ); ?></label></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Ignorar admins logueados', 'tidy-seo' ); ?></th>
                    <td><label><input type="checkbox" name="log_ignore_admin" value="1" <?php checked( $s['log_ignore_admin'], 1 ); ?>> <?php esc_html_e( 'No registrar 404s cuando el visitante es un administrador logueado', 'tidy-seo' ); ?></label></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Ignorar bots', 'tidy-seo' ); ?></th>
                    <td><label><input type="checkbox" name="log_ignore_bots" value="1" <?php checked( $s['log_ignore_bots'], 1 ); ?>> <?php esc_html_e( 'Detección heurística por user-agent (Googlebot, bingbot, crawlers, previewers…)', 'tidy-seo' ); ?></label></td>
                </tr>
                <tr>
                    <th><label for="rdm-log-max"><?php esc_html_e( 'Filas máximas en el log', 'tidy-seo' ); ?></label></th>
                    <td>
                        <input type="number" id="rdm-log-max" name="log_max_rows" min="100" step="100" value="<?php echo (int) $s['log_max_rows']; ?>" class="small-text">
                        <p class="description"><?php esc_html_e( 'Cuando se supera, se borran las entradas más antiguas automáticamente.', 'tidy-seo' ); ?></p>
                    </td>
                </tr>
            </table>
            <p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar ajustes', 'tidy-seo' ); ?></button></p>
        </form>
    </div>

    <div class="rdm-panel">
        <h2 class="rdm-panel-title"><?php esc_html_e( 'Exportar redirects (JSON)', 'tidy-seo' ); ?></h2>
        <p class="description"><?php esc_html_e( 'Copia este JSON para versionarlo o moverlo a otro sitio. Contiene todos los redirects activos e inactivos.', 'tidy-seo' ); ?></p>
        <textarea readonly rows="12" class="large-text code" onclick="this.select();"><?php echo esc_textarea( $export ); ?></textarea>
    </div>

    <div class="rdm-panel">
        <h2 class="rdm-panel-title"><?php esc_html_e( 'Importar redirects (JSON)', 'tidy-seo' ); ?></h2>
        <form method="post" class="rdm-form">
            <?php wp_nonce_field( 'seos_rdm_tools_action' ); ?>
            <input type="hidden" name="seos_rdm_tools_action" value="import">
            <textarea name="import_json" rows="12" class="large-text code" placeholder='{"redirects":[{"source":"/vieja","target":"/nueva","type":301}]}'></textarea>
            <p>
                <label><input type="checkbox" name="import_replace" value="1"> <?php esc_html_e( 'Sustituir todos los redirects actuales (¡borra la tabla antes de importar!)', 'tidy-seo' ); ?></label>
            </p>
            <p class="submit"><button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( '¿Importar el JSON pegado?', 'tidy-seo' ) ); ?>');"><?php esc_html_e( 'Importar', 'tidy-seo' ); ?></button></p>
        </form>
    </div>
    <?php
}
