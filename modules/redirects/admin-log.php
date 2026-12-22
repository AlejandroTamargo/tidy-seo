<?php
/**
 * Tab: Log 404s.
 * Lista con hits, de dónde viene cada 404 (origin.php), botón "crear
 * redirect desde aquí" (pasa ?from=) y acciones borrar / marcar resuelto.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_rdm_handle_log_post() {
    if ( ! isset( $_POST['seos_rdm_log_action'] ) ) return array();
    check_admin_referer( 'seos_rdm_log_action' );

    $action = sanitize_key( wp_unslash( $_POST['seos_rdm_log_action'] ) );
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_LOG );

    if ( $action === 'delete' ) {
        $id = (int) ( $_POST['id'] ?? 0 );
        if ( ! $id ) return array();
        $wpdb->delete( $tbl, array( 'id' => $id ) );
        seos_rdm_prune_refs();
        return array( 'ok' => true, 'msg' => __( 'Entrada eliminada del log.', 'tidy-seo' ) );
    }

    if ( $action === 'resolve' ) {
        $id = (int) ( $_POST['id'] ?? 0 );
        if ( ! $id ) return array();
        $wpdb->update( $tbl, array( 'is_resolved' => 1 ), array( 'id' => $id ) );
        return array( 'ok' => true, 'msg' => __( 'Marcada como resuelta.', 'tidy-seo' ) );
    }

    if ( $action === 'clear_all' ) {
        $wpdb->query( "TRUNCATE TABLE {$tbl}" );
        $wpdb->query( 'TRUNCATE TABLE ' . seos_rdm_refs_table() );
        return array( 'ok' => true, 'msg' => __( 'Log vaciado.', 'tidy-seo' ) );
    }

    if ( $action === 'clear_resolved' ) {
        $wpdb->query( "DELETE FROM {$tbl} WHERE is_resolved = 1" );
        seos_rdm_prune_refs();
        return array( 'ok' => true, 'msg' => __( 'Entradas resueltas eliminadas.', 'tidy-seo' ) );
    }

    return array();
}

function seos_rdm_render_log_tab() {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_LOG );

    // Aviso: si el usuario está logueado como admin y el ajuste ignora admins,
    // sus propias visitas a URLs 404 NO se loguean. Es el motivo #1 por el que
    // gente reporta "el log no funciona" cuando acaban de instalar el plugin.
    $s = seos_rdm_get_settings();
    if ( ! empty( $s['log_ignore_admin'] ) && current_user_can( 'manage_options' ) ) : ?>
        <div class="notice notice-warning inline" style="margin-top:1rem;">
            <p>
                <strong><?php esc_html_e( '⚠️ El log no está registrando TUS visitas.', 'tidy-seo' ); ?></strong>
                <?php esc_html_e( 'Estás logueado como administrador y el ajuste "Ignorar admins logueados" está activo. Los 404s que generes tú desde este navegador no se guardan.', 'tidy-seo' ); ?>
            </p>
            <p style="margin-bottom:0;">
                <?php esc_html_e( 'Para probar: abre una ventana de incógnito y visita una URL inexistente. O bien', 'tidy-seo' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-redirects&tab=tools' ) ); ?>"><?php esc_html_e( 'desactiva "Ignorar admins" en Ajustes', 'tidy-seo' ); ?></a>.
            </p>
        </div>
    <?php endif;

    $filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'pending';
    if ( ! in_array( $filter, array( 'pending', 'resolved', 'all' ), true ) ) $filter = 'pending';

    $where = '';
    if ( $filter === 'pending' )  $where = 'WHERE is_resolved = 0';
    if ( $filter === 'resolved' ) $where = 'WHERE is_resolved = 1';

    $paged    = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
    $per_page = 50;
    $offset   = ( $paged - 1 ) * $per_page;

    $rows  = $wpdb->get_results( "SELECT * FROM {$tbl} {$where} ORDER BY last_seen DESC LIMIT {$per_page} OFFSET {$offset}" );
    $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} {$where}" );
    $refs  = seos_rdm_refs_for( wp_list_pluck( (array) $rows, 'url' ) );
    $pages = (int) ceil( $total / $per_page );

    $counts = array(
        'pending'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} WHERE is_resolved = 0" ),
        'resolved' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} WHERE is_resolved = 1" ),
        'all'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl}" ),
    );

    $base_url = admin_url( 'admin.php?page=seo-suite-redirects&tab=log' );
    ?>
    <div class="rdm-panel">
        <div class="rdm-panel-head">
            <h2 class="rdm-panel-title"><?php esc_html_e( 'Últimos 404 registrados', 'tidy-seo' ); ?></h2>

            <ul class="rdm-subnav">
                <li><a href="<?php echo esc_url( $base_url . '&filter=pending' ); ?>"  class="<?php echo $filter === 'pending'  ? 'is-active' : ''; ?>"><?php esc_html_e( 'Pendientes', 'tidy-seo' ); ?> <span>(<?php echo (int) $counts['pending']; ?>)</span></a></li>
                <li><a href="<?php echo esc_url( $base_url . '&filter=resolved' ); ?>" class="<?php echo $filter === 'resolved' ? 'is-active' : ''; ?>"><?php esc_html_e( 'Resueltas', 'tidy-seo' ); ?>  <span>(<?php echo (int) $counts['resolved']; ?>)</span></a></li>
                <li><a href="<?php echo esc_url( $base_url . '&filter=all' ); ?>"      class="<?php echo $filter === 'all'      ? 'is-active' : ''; ?>"><?php esc_html_e( 'Todas', 'tidy-seo' ); ?>       <span>(<?php echo (int) $counts['all']; ?>)</span></a></li>
            </ul>

            <div class="rdm-panel-actions">
                <form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( '¿Borrar todas las entradas resueltas?', 'tidy-seo' ) ); ?>');">
                    <?php wp_nonce_field( 'seos_rdm_log_action' ); ?>
                    <input type="hidden" name="seos_rdm_log_action" value="clear_resolved">
                    <button type="submit" class="button"><?php esc_html_e( 'Limpiar resueltas', 'tidy-seo' ); ?></button>
                </form>
                <form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( '¿Vaciar todo el log? Esto no se puede deshacer.', 'tidy-seo' ) ); ?>');">
                    <?php wp_nonce_field( 'seos_rdm_log_action' ); ?>
                    <input type="hidden" name="seos_rdm_log_action" value="clear_all">
                    <button type="submit" class="button button-link-delete"><?php esc_html_e( 'Vaciar todo', 'tidy-seo' ); ?></button>
                </form>
            </div>
        </div>

        <?php if ( ! $rows ) : ?>
            <p style="padding:1rem;"><?php esc_html_e( 'No hay entradas para este filtro.', 'tidy-seo' ); ?></p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped rdm-table">
                <thead>
                    <tr>
                        <th style="width:26%;"><?php esc_html_e( 'URL solicitada', 'tidy-seo' ); ?></th>
                        <th style="width:70px;"><?php esc_html_e( 'Hits', 'tidy-seo' ); ?></th>
                        <th style="width:130px;"><?php esc_html_e( 'Último visto', 'tidy-seo' ); ?></th>
                        <th><?php esc_html_e( 'Viene de', 'tidy-seo' ); ?></th>
                        <th style="width:260px;"><?php esc_html_e( 'Acciones', 'tidy-seo' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $rows as $r ) : ?>
                        <tr class="<?php echo (int) $r->is_resolved === 1 ? 'rdm-row-inactive' : ''; ?>">
                            <td>
                                <code><?php echo esc_html( $r->url ); ?></code>
                                <?php if ( (int) $r->is_resolved === 1 ) : ?>
                                    <span class="rdm-tag rdm-tag--ok"><?php esc_html_e( 'resuelto', 'tidy-seo' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo (int) $r->hits; ?></td>
                            <td>
                                <?php echo esc_html( mysql2date( 'Y-m-d H:i', $r->last_seen ) ); ?>
                                <div class="rdm-cell-hint"><?php echo esc_html( human_time_diff( strtotime( $r->last_seen ), current_time( 'timestamp' ) ) ); ?></div>
                            </td>
                            <td class="rdm-origin-cell"><?php seos_rdm_render_origin( $r, $refs[ $r->url ] ?? array() ); ?></td>
                            <td>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-redirects&tab=redirects&from=' . rawurlencode( $r->url ) ) ); ?>"
                                   class="button button-primary button-small">
                                    <?php esc_html_e( '→ Crear redirect', 'tidy-seo' ); ?>
                                </a>
                                <?php if ( (int) $r->is_resolved === 0 ) : ?>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field( 'seos_rdm_log_action' ); ?>
                                    <input type="hidden" name="seos_rdm_log_action" value="resolve">
                                    <input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
                                    <button type="submit" class="button button-small"><?php esc_html_e( 'Marcar resuelto', 'tidy-seo' ); ?></button>
                                </form>
                                <?php endif; ?>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field( 'seos_rdm_log_action' ); ?>
                                    <input type="hidden" name="seos_rdm_log_action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
                                    <button type="submit" class="button button-small button-link-delete">×</button>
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

/* Celda «Viene de»: resumen arriba y el detalle completo en un desplegable. */
function seos_rdm_render_origin( $r, $refs ) {
    /* Filas anteriores a guardar referers: vale el último que quedó en el log. */
    if ( ! $refs && ( $r->referrer !== '' || $r->user_agent !== '' ) ) {
        $refs = array( (object) array( 'ref' => $r->referrer, 'user_agent' => $r->user_agent, 'hits' => $r->hits, 'last_seen' => $r->last_seen ) );
    }
    $sonda   = seos_rdm_is_probe( $r->url );
    $enlaces = $sonda ? array() : seos_rdm_linking_pages( $r->url );
    $tipos   = array();
    foreach ( $refs as $f ) {
        $c = seos_rdm_classify_ref( $f->ref );
        $tipos[ $c['tipo'] ] = ( $tipos[ $c['tipo'] ] ?? 0 ) + (int) $f->hits;
    }

    /* Resumen */
    if ( $sonda ) {
        echo '<div class="rdm-origin-sum"><span class="rdm-src rdm-src--bot">' . esc_html__( 'Sonda de un bot', 'tidy-seo' ) . '</span></div>';
    }
    if ( $enlaces ) {
        $nombres = array();
        foreach ( array_slice( $enlaces, 0, 2 ) as $e ) {
            $nombres[] = $e['url'] !== ''
                ? '<a href="' . esc_url( $e['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $e['titulo'] ) . '</a>'
                : esc_html( $e['titulo'] );
        }
        echo '<div class="rdm-origin-sum"><span class="rdm-src rdm-src--roto">'
            /* translators: %d: número de páginas */
            . esc_html( sprintf( _n( 'Enlace roto en %d página', 'Enlace roto en %d páginas', count( $enlaces ), 'tidy-seo' ), count( $enlaces ) ) )
            . '</span> ' . implode( ', ', $nombres ) . ( count( $enlaces ) > 2 ? ' …' : '' ) . '</div>';
    }
    foreach ( array_slice( $refs, 0, $enlaces ? 1 : 2 ) as $f ) {
        $c = seos_rdm_classify_ref( $f->ref );
        echo '<div class="rdm-origin-sum"><span class="rdm-src rdm-src--' . esc_attr( $c['tipo'] ) . '">' . esc_html( seos_rdm_tipo_label( $c['tipo'] ) ) . '</span> ';
        if ( $c['url'] !== '' ) {
            echo '<a href="' . esc_url( $c['url'] ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $c['url'] ) . '">' . esc_html( $c['texto'] ) . '</a> ';
        }
        echo '<span class="rdm-cell-hint">× ' . (int) $f->hits . '</span></div>';
    }
    if ( count( $refs ) > ( $enlaces ? 1 : 2 ) ) {
        /* translators: %d: número de orígenes */
        echo '<div class="rdm-cell-hint">' . esc_html( sprintf( __( 'y %d orígenes más', 'tidy-seo' ), count( $refs ) - ( $enlaces ? 1 : 2 ) ) ) . '</div>';
    }

    /* Detalle */
    $guess = $sonda ? array() : seos_rdm_guess_targets( $r->url );
    ?>
    <details class="rdm-origin">
        <summary><?php esc_html_e( '¿De dónde viene?', 'tidy-seo' ); ?></summary>
        <div class="rdm-origin-body">
            <p class="rdm-origin-diag"><?php echo esc_html( seos_rdm_diagnosis( $sonda, $enlaces, $tipos ) ); ?></p>

            <?php if ( $enlaces ) : ?>
                <h4><?php esc_html_e( 'Páginas de tu web que enlazan aquí', 'tidy-seo' ); ?></h4>
                <ul class="rdm-origin-list">
                    <?php foreach ( $enlaces as $e ) : ?>
                        <li>
                            <?php if ( $e['url'] !== '' ) : ?>
                                <a href="<?php echo esc_url( $e['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $e['titulo'] ); ?></a>
                            <?php else : ?>
                                <strong><?php echo esc_html( $e['titulo'] ); ?></strong>
                            <?php endif; ?>
                            <span class="rdm-cell-hint">· <?php echo esc_html( implode( ', ', $e['donde'] ) ); ?></span>
                            <?php if ( $e['anclas'] ) : ?>
                                <span class="rdm-cell-hint">· <?php esc_html_e( 'texto del enlace:', 'tidy-seo' ); ?> «<?php echo esc_html( implode( '», «', array_slice( $e['anclas'], 0, 3 ) ) ); ?>»</span>
                            <?php endif; ?>
                            <?php if ( $e['editar'] ) : ?>
                                <a class="rdm-origin-edit" href="<?php echo esc_url( $e['editar'] ); ?>"><?php esc_html_e( 'Corregir el enlace', 'tidy-seo' ); ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ( $refs ) : ?>
                <h4><?php esc_html_e( 'Visitas por origen', 'tidy-seo' ); ?></h4>
                <ul class="rdm-origin-list rdm-origin-refs">
                    <?php foreach ( array_slice( $refs, 0, 20 ) as $f ) : $c = seos_rdm_classify_ref( $f->ref ); ?>
                        <li>
                            <span class="rdm-src rdm-src--<?php echo esc_attr( $c['tipo'] ); ?>"><?php echo esc_html( seos_rdm_tipo_label( $c['tipo'] ) ); ?></span>
                            <?php if ( $c['url'] !== '' ) : ?>
                                <a class="rdm-origin-ref" href="<?php echo esc_url( $c['url'] ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $c['url'] ); ?>"><?php echo esc_html( $c['tipo'] === 'interna' ? $c['texto'] : $c['url'] ); ?></a>
                                <?php if ( $c['editar'] ) : ?><a class="rdm-origin-edit" href="<?php echo esc_url( $c['editar'] ); ?>"><?php esc_html_e( 'Editar', 'tidy-seo' ); ?></a><?php endif; ?>
                            <?php else : ?>
                                <?php esc_html_e( 'Llegó sin referer', 'tidy-seo' ); ?>
                            <?php endif; ?>
                            <span class="rdm-cell-hint">
                                × <?php echo (int) $f->hits; ?>
                                · <span title="<?php echo esc_attr( $f->user_agent ); ?>"><?php echo esc_html( seos_rdm_ua_label( $f->user_agent ) ); ?></span>
                                · <?php
                                /* translators: %s: tiempo transcurrido */
                                echo esc_html( sprintf( __( 'hace %s', 'tidy-seo' ), human_time_diff( strtotime( $f->last_seen ), current_time( 'timestamp' ) ) ) ); ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ( $guess ) : ?>
                <h4><?php esc_html_e( '¿Quizá buscaban esta página?', 'tidy-seo' ); ?></h4>
                <ul class="rdm-origin-list">
                    <?php foreach ( $guess as $g ) : ?>
                        <li>
                            <a href="<?php echo esc_url( $g['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $g['titulo'] ); ?></a>
                            <span class="rdm-cell-hint"><?php echo esc_html( seos_rdm_normalize_path( $g['url'] ) ); ?></span>
                            <a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-redirects&tab=redirects&from=' . rawurlencode( $r->url ) . '&to=' . rawurlencode( wp_make_link_relative( $g['url'] ) ) ) ); ?>"><?php esc_html_e( 'Redirigir aquí', 'tidy-seo' ); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <p class="rdm-origin-status">
                <button type="button" class="button button-small rdm-check" data-url="<?php echo esc_attr( $r->url ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'seos_rdm_404_status' ) ); ?>"><?php esc_html_e( 'Comprobar si sigue dando 404', 'tidy-seo' ); ?></button>
                <span class="rdm-check-out"></span>
            </p>
        </div>
    </details>
    <?php
}

function seos_rdm_tipo_label( $tipo ) {
    $l = array(
        'interna'  => __( 'Tu web', 'tidy-seo' ),
        'buscador' => __( 'Buscador', 'tidy-seo' ),
        'externa'  => __( 'Otra web', 'tidy-seo' ),
        'ninguno'  => __( 'Directo', 'tidy-seo' ),
    );
    return $l[ $tipo ] ?? $tipo;
}

/* Qué está pasando, en una frase, y qué hacer. */
function seos_rdm_diagnosis( $sonda, $enlaces, $tipos ) {
    if ( $sonda ) {
        return __( 'Es una sonda automática: un bot prueba rutas de otros CMS o archivos sensibles por si tu web tiene un fallo. No la enlaza nadie y no hace falta redirigirla; puedes borrarla.', 'tidy-seo' );
    }
    if ( $enlaces ) {
        return __( 'Hay enlaces rotos en tu propia web. Corrige el enlace en esas páginas (es lo mejor para el SEO) o crea una redirección a la página correcta.', 'tidy-seo' );
    }
    arsort( $tipos );
    switch ( key( $tipos ) ) {
        case 'interna':
            return __( 'Llegan desde páginas de tu web, pero el enlace no está en su contenido: puede estar en el tema, un widget, un script o una copia en caché. Pasa la auditoría para localizarlo, o crea una redirección.', 'tidy-seo' );
        case 'buscador':
            return __( 'Llegan desde buscadores: la URL sigue indexada, seguramente porque existió antes. Redirígela (301) a la página que la sustituye, o márcala como 410 si ya no existe nada equivalente.', 'tidy-seo' );
        case 'externa':
            return __( 'La enlazan otras webs. Redirígela a la página correcta para no perder esas visitas ni la autoridad del enlace.', 'tidy-seo' );
    }
    return __( 'Las visitas llegan sin referer y nada en tu web la enlaza. Suele ser una URL antigua que sigue indexada o guardada en algún sitio, un enlace desde una app (WhatsApp, Telegram, email, PDF) o un bot. Si la URL existió, redirígela a su sustituta.', 'tidy-seo' );
}
