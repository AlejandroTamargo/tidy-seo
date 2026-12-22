<?php
/**
 * Tab: Redirecciones.
 * Lista con inline actions + form de creación arriba (prefill vía ?from=).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* Procesa acciones POST del tab. Devuelve ['ok' => bool, 'msg' => str]. */
function seos_rdm_handle_redirect_post() {
    if ( ! isset( $_POST['seos_rdm_action'] ) ) return array();

    // Nonce único para todo el tab
    check_admin_referer( 'seos_rdm_redirects_action' );

    $action = sanitize_key( wp_unslash( $_POST['seos_rdm_action'] ) );

    if ( $action === 'create' || $action === 'update' ) {
        return seos_rdm_save_redirect( $action );
    }
    if ( $action === 'delete' ) {
        return seos_rdm_delete_redirect();
    }
    if ( $action === 'toggle' ) {
        return seos_rdm_toggle_redirect();
    }
    if ( $action === 'reset_hits' ) {
        return seos_rdm_reset_hits();
    }
    return array();
}

function seos_rdm_save_redirect( $action ) {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );

    $id       = (int) ( $_POST['id'] ?? 0 );
    $source   = trim( (string) wp_unslash( $_POST['source'] ?? '' ) );
    $target   = trim( (string) wp_unslash( $_POST['target'] ?? '' ) );
    $type     = seos_rdm_sanitize_type( $_POST['type'] ?? 301 );
    $is_regex = ! empty( $_POST['is_regex'] ) ? 1 : 0;
    $is_active= isset( $_POST['is_active'] ) ? 1 : 0; // la casilla sale marcada por defecto
    $note     = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );

    if ( $source === '' || ( $target === '' && $type !== 410 ) ) {
        return array( 'ok' => false, 'msg' => __( 'El origen y el destino son obligatorios (salvo en un 410, que no tiene destino).', 'tidy-seo' ) );
    }

    // Anti bucle simple: source == target
    if ( $source === $target ) {
        return array( 'ok' => false, 'msg' => __( 'Source y target no pueden ser iguales (bucle infinito).', 'tidy-seo' ) );
    }

    // Solo normalizamos si NO es regex (los regex se guardan tal cual)
    if ( ! $is_regex && substr( $source, -1 ) !== '*' ) {
        $source = seos_rdm_normalize_path( $source );
    }

    $data = array(
        'source'    => $source,
        'target'    => $target,
        'type'      => $type,
        'is_regex'  => $is_regex,
        'is_active' => $is_active,
        'note'      => $note,
    );

    if ( $action === 'update' && $id > 0 ) {
        $wpdb->update( $tbl, $data + array( 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
        return array( 'ok' => true, 'msg' => __( 'Redirect actualizado.', 'tidy-seo' ) );
    }

    // Insert — pero si ya existe un redirect con el mismo source, avisamos
    $exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE source = %s", $source ) );
    if ( $exists ) {
        return array( 'ok' => false, 'msg' => sprintf(
            /* translators: %d = ID del redirect existente */
            __( 'Ya existe un redirect para ese source (id %d). Edítalo en lugar de crear duplicado.', 'tidy-seo' ),
            $exists
        ) );
    }

    $wpdb->insert( $tbl, $data );
    return array( 'ok' => true, 'msg' => __( 'Redirect creado.', 'tidy-seo' ) );
}

function seos_rdm_delete_redirect() {
    global $wpdb;
    $id = (int) ( $_POST['id'] ?? 0 );
    if ( ! $id ) return array();
    $wpdb->delete( seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS ), array( 'id' => $id ) );
    return array( 'ok' => true, 'msg' => __( 'Redirect eliminado.', 'tidy-seo' ) );
}

function seos_rdm_toggle_redirect() {
    global $wpdb;
    $id  = (int) ( $_POST['id'] ?? 0 );
    if ( ! $id ) return array();
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
    $wpdb->query( $wpdb->prepare( "UPDATE {$tbl} SET is_active = 1 - is_active WHERE id = %d", $id ) );
    return array( 'ok' => true, 'msg' => __( 'Estado actualizado.', 'tidy-seo' ) );
}

function seos_rdm_reset_hits() {
    global $wpdb;
    $id = (int) ( $_POST['id'] ?? 0 );
    if ( ! $id ) return array();
    $wpdb->query( $wpdb->prepare( "UPDATE " . seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS ) . " SET hits = 0, last_hit_at = NULL WHERE id = %d", $id ) );
    return array( 'ok' => true, 'msg' => __( 'Contador reiniciado.', 'tidy-seo' ) );
}

/* Render */
function seos_rdm_render_redirects_tab() {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );

    // ¿Editando uno concreto?
    $edit_id  = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
    $edit_row = null;
    if ( $edit_id ) {
        $edit_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", $edit_id ) );
    }

    // Prefill desde ?from= (viene del tab 404 log)
    $prefill_source = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
    $prefill_target = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';

    // Paginación de la lista
    $paged    = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
    $per_page = 50;
    $offset   = ( $paged - 1 ) * $per_page;

    $search_raw = isset( $_GET['s'] ) ? trim( wp_unslash( $_GET['s'] ) ) : '';
    if ( $search_raw !== '' ) {
        $like  = '%' . $wpdb->esc_like( $search_raw ) . '%';
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$tbl} WHERE source LIKE %s OR target LIKE %s OR note LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
            $like, $like, $like, $per_page, $offset
        ) );
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$tbl} WHERE source LIKE %s OR target LIKE %s OR note LIKE %s",
            $like, $like, $like
        ) );
    } else {
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ) );
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl}" );
    }
    $pages = (int) ceil( $total / $per_page );

    $active_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} WHERE is_active = 1" );
    ?>

    <div class="rdm-panel rdm-form-panel">
        <h2 class="rdm-panel-title">
            <?php echo $edit_row
                ? esc_html__( 'Editar redirect', 'tidy-seo' )
                : esc_html__( 'Crear redirect', 'tidy-seo' ); ?>
        </h2>
        <form method="post" class="rdm-form">
            <?php wp_nonce_field( 'seos_rdm_redirects_action' ); ?>
            <input type="hidden" name="seos_rdm_action" value="<?php echo $edit_row ? 'update' : 'create'; ?>">
            <?php if ( $edit_row ) : ?>
                <input type="hidden" name="id" value="<?php echo (int) $edit_row->id; ?>">
            <?php endif; ?>

            <div class="rdm-form-grid">
                <div class="rdm-field">
                    <label for="rdm-source"><?php esc_html_e( 'Source (URL origen)', 'tidy-seo' ); ?></label>
                    <input type="text" id="rdm-source" name="source" class="regular-text" required
                           placeholder="/blog/vieja-url"
                           value="<?php echo esc_attr( $edit_row->source ?? $prefill_source ); ?>">
                    <p class="description">
                        <?php esc_html_e( 'Path relativo. Ejemplos: /blog/vieja-url  ·  /categoria/*  (wildcard)  ·  #^/blog/([0-9]+)/$# (regex)', 'tidy-seo' ); ?>
                    </p>
                </div>
                <div class="rdm-field">
                    <label for="rdm-target"><?php esc_html_e( 'Target (URL destino)', 'tidy-seo' ); ?></label>
                    <input type="text" id="rdm-target" name="target" class="regular-text"
                           placeholder="/blog/nueva-url"
                           value="<?php echo esc_attr( $edit_row->target ?? $prefill_target ); ?>">
                    <p class="description">
                        <?php esc_html_e( 'Path relativo o URL absoluta. Usa $1, $2… para grupos capturados (wildcards y regex).', 'tidy-seo' ); ?>
                    </p>
                </div>
                <div class="rdm-field rdm-field--small">
                    <label for="rdm-type"><?php esc_html_e( 'Código HTTP', 'tidy-seo' ); ?></label>
                    <select id="rdm-type" name="type">
                        <?php foreach ( array(
                            301 => '301 · Permanente',
                            302 => '302 · Temporal',
                            307 => '307 · Temporal (preserva método)',
                            308 => '308 · Permanente (preserva método)',
                            410 => '410 · Eliminado (sin destino)',
                        ) as $code => $label ) : ?>
                            <option value="<?php echo (int) $code; ?>" <?php selected( (int) ( $edit_row->type ?? 301 ), $code ); ?>>
                                <?php echo esc_html( $label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="rdm-field rdm-field--small">
                    <label><?php esc_html_e( 'Opciones', 'tidy-seo' ); ?></label>
                    <label class="rdm-check">
                        <input type="checkbox" name="is_regex" value="1" <?php checked( (int) ( $edit_row->is_regex ?? 0 ), 1 ); ?>>
                        <?php esc_html_e( 'Source es una expresión regular', 'tidy-seo' ); ?>
                    </label>
                    <label class="rdm-check">
                        <input type="checkbox" name="is_active" value="1" <?php checked( (int) ( $edit_row->is_active ?? 1 ), 1 ); ?>>
                        <?php esc_html_e( 'Activo', 'tidy-seo' ); ?>
                    </label>
                </div>
                <div class="rdm-field rdm-field--wide">
                    <label for="rdm-note"><?php esc_html_e( 'Nota (opcional)', 'tidy-seo' ); ?></label>
                    <input type="text" id="rdm-note" name="note" class="large-text"
                           placeholder="<?php esc_attr_e( 'Ej: migración de blog antiguo · ticket #42', 'tidy-seo' ); ?>"
                           value="<?php echo esc_attr( $edit_row->note ?? '' ); ?>">
                </div>
            </div>

            <p class="submit">
                <button type="submit" class="button button-primary">
                    <?php echo $edit_row ? esc_html__( 'Guardar cambios', 'tidy-seo' ) : esc_html__( 'Crear redirect', 'tidy-seo' ); ?>
                </button>
                <?php if ( $edit_row ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-redirects' ) ); ?>" class="button">
                        <?php esc_html_e( 'Cancelar', 'tidy-seo' ); ?>
                    </a>
                <?php endif; ?>
            </p>
        </form>
    </div>

    <div class="rdm-panel">
        <div class="rdm-panel-head">
            <h2 class="rdm-panel-title">
                <?php
                printf(
                    /* translators: %1$d = activos, %2$d = totales */
                    esc_html__( 'Redirects — %1$d activos de %2$d totales', 'tidy-seo' ),
                    (int) $active_count, (int) $total
                );
                ?>
            </h2>
            <form method="get" class="rdm-search">
                <input type="hidden" name="page" value="seo-suite-redirects">
                <input type="search" name="s" value="<?php echo esc_attr( $search_raw ); ?>" placeholder="<?php esc_attr_e( 'Buscar en source, target o nota…', 'tidy-seo' ); ?>">
                <button type="submit" class="button"><?php esc_html_e( 'Buscar', 'tidy-seo' ); ?></button>
            </form>
        </div>

        <?php if ( ! $rows ) : ?>
            <p style="padding:1rem;"><?php esc_html_e( 'No hay redirects que mostrar.', 'tidy-seo' ); ?></p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped rdm-table">
                <thead>
                    <tr>
                        <th style="width:40px;"><?php esc_html_e( 'ID', 'tidy-seo' ); ?></th>
                        <th><?php esc_html_e( 'Source', 'tidy-seo' ); ?></th>
                        <th><?php esc_html_e( 'Target', 'tidy-seo' ); ?></th>
                        <th style="width:70px;"><?php esc_html_e( 'Tipo', 'tidy-seo' ); ?></th>
                        <th style="width:80px;"><?php esc_html_e( 'Hits', 'tidy-seo' ); ?></th>
                        <th style="width:90px;"><?php esc_html_e( 'Estado', 'tidy-seo' ); ?></th>
                        <th style="width:230px;"><?php esc_html_e( 'Acciones', 'tidy-seo' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $rows as $r ) : ?>
                        <tr class="<?php echo ( (int) $r->is_active === 0 ) ? 'rdm-row-inactive' : ''; ?>">
                            <td><?php echo (int) $r->id; ?></td>
                            <td>
                                <code><?php echo esc_html( $r->source ); ?></code>
                                <?php if ( (int) $r->is_regex === 1 ) : ?>
                                    <span class="rdm-tag rdm-tag--regex">regex</span>
                                <?php elseif ( substr( $r->source, -1 ) === '*' ) : ?>
                                    <span class="rdm-tag rdm-tag--wild">wildcard</span>
                                <?php endif; ?>
                                <?php if ( $r->note ) : ?>
                                    <div class="rdm-note-inline"><?php echo esc_html( $r->note ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo esc_html( $r->target ); ?></code></td>
                            <td><?php echo (int) $r->type; ?></td>
                            <td>
                                <?php echo (int) $r->hits; ?>
                                <?php if ( $r->last_hit_at ) : ?>
                                    <div class="rdm-cell-hint"><?php echo esc_html( mysql2date( 'Y-m-d H:i', $r->last_hit_at ) ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( (int) $r->is_active === 1 ) : ?>
                                    <span class="rdm-status rdm-status--on">Activo</span>
                                <?php else : ?>
                                    <span class="rdm-status rdm-status--off">Pausado</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?php echo esc_url( add_query_arg( array( 'edit' => (int) $r->id ) ) ); ?>" class="button button-small">
                                    <?php esc_html_e( 'Editar', 'tidy-seo' ); ?>
                                </a>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field( 'seos_rdm_redirects_action' ); ?>
                                    <input type="hidden" name="seos_rdm_action" value="toggle">
                                    <input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
                                    <button type="submit" class="button button-small" title="<?php esc_attr_e( 'Activar/Pausar', 'tidy-seo' ); ?>">
                                        <?php echo (int) $r->is_active === 1 ? '⏸' : '▶'; ?>
                                    </button>
                                </form>
                                <form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( '¿Borrar este redirect?', 'tidy-seo' ) ); ?>');">
                                    <?php wp_nonce_field( 'seos_rdm_redirects_action' ); ?>
                                    <input type="hidden" name="seos_rdm_action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
                                    <button type="submit" class="button button-small button-link-delete">
                                        <?php esc_html_e( 'Borrar', 'tidy-seo' ); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ( $pages > 1 ) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php echo paginate_links( array(
                            'base'      => add_query_arg( 'paged', '%#%' ),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $pages,
                            'prev_text' => '‹',
                            'next_text' => '›',
                        ) ); ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}
