<?php
/**
 * Admin: menú principal + resolución de tabs + enqueue de assets.
 *
 * Menú de nivel superior "Redirects" con dashicon de flecha.
 * Tabs: Redirects | 404 Log | Ajustes / Import-Export
 *
 * Todo el POST processing vive en los archivos de cada tab
 * (admin-redirects.php, admin-log.php, admin-tools.php).
 * Este archivo solo orquesta el layout común (tabs + notices).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', 'seos_rdm_register_menu', 30 );
function seos_rdm_register_menu() {
    // Badge de 404s pendientes junto al menu title, con las clases nativas
    // de WP (mismo estilo que "Actualizaciones disponibles" en Plugins).
    $pending    = seos_rdm_count_pending_404s();
    $menu_title = __( 'Redirecciones', 'tidy-seo' );
    if ( $pending > 0 ) {
        $display = $pending > 99 ? '99+' : number_format_i18n( $pending );
        $menu_title .= sprintf(
            ' <span class="awaiting-mod update-plugins count-%1$d"><span class="pending-count">%2$s</span></span>',
            (int) $pending,
            esc_html( $display )
        );
    }

    add_submenu_page(
        'seo-suite',
        __( 'Redirecciones', 'tidy-seo' ),
        $menu_title,
        'manage_options',
        'seo-suite-redirects',
        'seos_rdm_render_admin_page'
    );
}

add_action( 'admin_enqueue_scripts', 'seos_rdm_admin_assets' );
function seos_rdm_admin_assets( $hook ) {
    if ( strpos( (string) $hook, 'seo-suite' ) === false ) return;
    wp_enqueue_style(  'rdm-admin', SEOS_RDM_URL . 'assets/admin.css', array(), SEOS_RDM_VERSION );
    wp_enqueue_script( 'rdm-admin', SEOS_RDM_URL . 'assets/admin.js',  array(), SEOS_RDM_VERSION, true );
}

/* Router de tabs */
function seos_rdm_render_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado', 'tidy-seo' ) );
    }

    $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'redirects';
    $tab = in_array( $tab, array( 'redirects', 'log', 'tools' ), true ) ? $tab : 'redirects';

    // Cada tab maneja su propio POST y devuelve un aviso opcional
    $notice = '';
    if ( $tab === 'redirects' ) {
        $notice = seos_rdm_handle_redirect_post();
    } elseif ( $tab === 'log' ) {
        $notice = seos_rdm_handle_log_post();
    } elseif ( $tab === 'tools' ) {
        $notice = seos_rdm_handle_tools_post();
    }

    $base_url = admin_url( 'admin.php?page=seo-suite-redirects' );
    ?>
    <div class="wrap rdm-wrap">
        <h1 class="rdm-title">
            <span class="dashicons dashicons-randomize" style="font-size:28px;line-height:1.2;"></span>
            <?php esc_html_e( 'Redirecciones y 404', 'tidy-seo' ); ?>
        </h1>

        <?php if ( ! empty( $notice['msg'] ) ) : ?>
            <div class="notice notice-<?php echo esc_attr( $notice['ok'] ? 'success' : 'error' ); ?> is-dismissible">
                <p><?php echo wp_kses_post( $notice['msg'] ); ?></p>
            </div>
        <?php endif; ?>

        <h2 class="nav-tab-wrapper">
            <a href="<?php echo esc_url( $base_url . '&tab=redirects' ); ?>" class="nav-tab <?php echo $tab === 'redirects' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e( 'Redirecciones', 'tidy-seo' ); ?>
            </a>
            <a href="<?php echo esc_url( $base_url . '&tab=log' ); ?>" class="nav-tab <?php echo $tab === 'log' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e( 'Log 404s', 'tidy-seo' ); ?>
                <?php $pending = seos_rdm_count_pending_404s(); if ( $pending ) : ?>
                    <span class="rdm-badge"><?php echo (int) $pending; ?></span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url( $base_url . '&tab=tools' ); ?>" class="nav-tab <?php echo $tab === 'tools' ? 'nav-tab-active' : ''; ?>">
                <?php esc_html_e( 'Ajustes · Import/Export', 'tidy-seo' ); ?>
            </a>
        </h2>

        <?php
        if ( $tab === 'redirects' ) seos_rdm_render_redirects_tab();
        elseif ( $tab === 'log' )   seos_rdm_render_log_tab();
        else                        seos_rdm_render_tools_tab();
        ?>
    </div>
    <?php
}

/* Count pendientes para el badge del tab log. */
function seos_rdm_count_pending_404s() {
    global $wpdb;
    $tbl = seos_rdm_table( SEOS_RDM_TABLE_LOG );
    return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} WHERE is_resolved = 0" );
}
