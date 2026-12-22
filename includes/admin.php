<?php
/**
 * Admin: menú «Tidy SEO», pantalla de módulos y de herramientas.
 * Cada módulo cuelga sus propias pantallas del mismo menú.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once SEOS_DIR . 'includes/import-rankmath.php';
require_once SEOS_DIR . 'includes/import-plugins.php';
require_once SEOS_DIR . 'includes/import-seo-plugins.php';

add_action( 'admin_menu', function () {
	add_menu_page( __( 'Tidy SEO', 'tidy-seo' ), __( 'Tidy SEO', 'tidy-seo' ), 'manage_options', 'seo-suite', 'seos_page_modules', 'dashicons-chart-area', 79 );
	add_submenu_page( 'seo-suite', __( 'Módulos', 'tidy-seo' ), __( 'Módulos', 'tidy-seo' ), 'manage_options', 'seo-suite', 'seos_page_modules' );
	add_submenu_page( 'seo-suite', __( 'Herramientas', 'tidy-seo' ), __( 'Herramientas', 'tidy-seo' ), 'manage_options', 'seo-suite-tools', 'seos_page_tools', 99 );
}, 9 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( strpos( (string) $hook, 'seo-suite' ) === false ) return;
	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
} );

/* ── Módulos ─────────────────────────────────────────────── */
add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_modules_nonce'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_key( $_POST['seos_modules_nonce'] ), 'seos_modules' ) || ! current_user_can( 'manage_options' ) ) return;
	$id = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
	$on = ! empty( $_POST['on'] );
	seos_set_module( $id, $on );
	wp_safe_redirect( admin_url( 'admin.php?page=seo-suite&cambiado=' . rawurlencode( $id ) ) );
	exit;
} );

function seos_page_modules() {
	$reg    = seos_modules_registry();
	$active = seos_active_modules();
	?>
	<div class="wrap seos-wrap">
		<h1 class="seos-h1"><?php esc_html_e( 'Tidy SEO', 'tidy-seo' ); ?>
			<span class="seos-h1-meta"><?php printf( esc_html__( '%1$d de %2$d módulos activos', 'tidy-seo' ), count( $active ), count( $reg ) ); ?></span>
		</h1>
		<p class="seos-lede"><?php esc_html_e( 'Un módulo apagado no carga nada. Apagarlo no borra sus datos: al encenderlo vuelve como estaba.', 'tidy-seo' ); ?></p>

		<div class="seos-modulos">
			<?php foreach ( $reg as $id => $m ) :
				$on    = in_array( $id, $active, true );
				$core  = ! empty( $m['core'] );
				$icon  = $m['icon'] ?? 'dashicons-admin-generic';
				$page  = ! empty( $m['page'] ) ? admin_url( 'admin.php?page=' . $m['page'] ) : '';
				?>
				<div class="seos-modulo<?php echo $on ? ' is-on' : ' is-off'; ?>">
					<div class="seos-modulo-cuerpo">
						<div class="seos-modulo-cab">
							<span class="seos-modulo-icono" aria-hidden="true">
								<?php if ( strpos( $icon, 'dashicons-' ) === 0 ) : ?>
									<span class="dashicons <?php echo esc_attr( $icon ); ?>"></span>
								<?php else : ?>
									<span class="seos-modulo-letra"><?php echo esc_html( $icon ); ?></span>
								<?php endif; ?>
							</span>
							<div class="seos-modulo-tit">
								<h2><?php echo esc_html( translate( $m['name'], 'tidy-seo' ) ); ?></h2>
								<span class="seos-modulo-estado">
									<?php echo $core ? esc_html__( 'Siempre activo', 'tidy-seo' ) : ( $on ? esc_html__( 'Activo', 'tidy-seo' ) : esc_html__( 'Apagado', 'tidy-seo' ) ); ?>
								</span>
							</div>
							<?php if ( $core ) : ?>
								<span class="dashicons dashicons-lock seos-modulo-candado" title="<?php esc_attr_e( 'Siempre activo', 'tidy-seo' ); ?>"></span>
							<?php else : ?>
								<form method="post" class="seos-switch-form">
									<?php wp_nonce_field( 'seos_modules', 'seos_modules_nonce' ); ?>
									<input type="hidden" name="module" value="<?php echo esc_attr( $id ); ?>">
									<label class="seos-switch">
										<input type="checkbox" name="on" value="1" <?php checked( $on ); ?> onchange="this.form.submit()">
										<span class="seos-switch-pista" aria-hidden="true"></span>
										<span class="screen-reader-text"><?php echo esc_html( sprintf( $on ? __( 'Apagar %s', 'tidy-seo' ) : __( 'Encender %s', 'tidy-seo' ), translate( $m['name'], 'tidy-seo' ) ) ); ?></span>
									</label>
									<noscript><button class="button button-small"><?php esc_html_e( 'Cambiar', 'tidy-seo' ); ?></button></noscript>
								</form>
							<?php endif; ?>
						</div>
						<p class="seos-modulo-desc"><?php echo esc_html( translate( $m['desc'], 'tidy-seo' ) ); ?></p>
					</div>
					<div class="seos-modulo-pie">
						<span class="seos-modulo-sustituye"><?php if ( ! empty( $m['replaces'] ) ) echo esc_html( sprintf( __( 'Sustituye a %s', 'tidy-seo' ), $m['replaces'] ) ); ?></span>
						<?php if ( $page && $on ) : ?>
							<a class="seos-modulo-ajustes" href="<?php echo esc_url( $page ); ?>"><?php esc_html_e( 'Ajustes', 'tidy-seo' ); ?> &rarr;</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/* ── Herramientas: importar ──────────────────────────────── */
add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_tools_nonce'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_key( $_POST['seos_tools_nonce'] ), 'seos_tools' ) || ! current_user_can( 'manage_options' ) ) return;
	$que = sanitize_key( wp_unslash( $_POST['importar'] ?? '' ) );
	$res = array();
	if ( $que === 'rankmath' )         $res = seos_import_rankmath( false );
	if ( $que === 'redirect-manager' ) $res = seos_import_redirect_manager( false );
	if ( $que === 'ilc' )              $res = seos_import_ilc( false );
	if ( $que === 'yoast' )            $res = seos_import_yoast( false );
	if ( $que === 'aioseo' )           $res = seos_import_aioseo( false );
	if ( $que === 'seopress' )         $res = seos_import_seopress( false );
	if ( $que === 'redirection' )      $res = seos_import_redirection( false );
	set_transient( 'seos_tools_result_' . get_current_user_id(), array( 'que' => $que, 'res' => $res ), 300 );
	wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-tools&hecho=1' ) );
	exit;
} );

function seos_page_tools() {
	$hecho = get_transient( 'seos_tools_result_' . get_current_user_id() );
	if ( $hecho ) delete_transient( 'seos_tools_result_' . get_current_user_id() );

	$fuentes = array(
		'rankmath'         => array( __( 'Rank Math', 'tidy-seo' ), seos_import_rankmath( true ) ),
		'redirect-manager' => array( __( 'Redirect Manager', 'tidy-seo' ), seos_import_redirect_manager( true ) ),
		'ilc'              => array( __( 'Internal Linking Checker', 'tidy-seo' ), seos_import_ilc( true ) ),
		'yoast'            => array( __( 'Yoast SEO', 'tidy-seo' ), seos_import_yoast( true ) ),
		'aioseo'           => array( __( 'All in One SEO', 'tidy-seo' ), seos_import_aioseo( true ) ),
		'seopress'         => array( __( 'SEOPress', 'tidy-seo' ), seos_import_seopress( true ) ),
		'redirection'      => array( __( 'Redirection', 'tidy-seo' ), seos_import_redirection( true ) ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tidy SEO · herramientas', 'tidy-seo' ); ?></h1>

		<?php if ( $hecho ) : ?>
			<div class="notice notice-success"><p><strong><?php echo esc_html( sprintf( __( 'Importación de %s terminada:', 'tidy-seo' ), $fuentes[ $hecho['que'] ][0] ?? $hecho['que'] ) ); ?></strong></p>
				<ul style="list-style:disc;margin-left:20px"><?php foreach ( (array) $hecho['res'] as $k => $v ) echo '<li>' . esc_html( $k . ': ' . $v ) . '</li>'; ?></ul>
			</div>
		<?php endif; ?>

		<p><?php esc_html_e( 'Cada importador lee la base de datos directamente, así que funciona con el plugin de origen activo o no. Nunca borra nada del origen: si algo no te convence, desactiva Tidy SEO y todo sigue como estaba. Puedes repetir una importación: vuelve a copiar encima.', 'tidy-seo' ); ?></p>

		<?php foreach ( $fuentes as $id => $f ) : list( $nombre, $sim ) = $f; ?>
			<div class="seos-panel">
				<h2><?php echo esc_html( sprintf( __( 'Importar de %s', 'tidy-seo' ), $nombre ) ); ?></h2>
				<?php if ( empty( $sim['_hay'] ) ) : ?>
					<p class="description"><?php esc_html_e( 'No hay datos de este plugin en la base de datos.', 'tidy-seo' ); ?></p>
				<?php else : unset( $sim['_hay'] ); ?>
					<p><?php esc_html_e( 'Lo que se importaría:', 'tidy-seo' ); ?></p>
					<table class="widefat striped seos-tabla-sim" style="max-width:620px"><tbody>
						<?php foreach ( $sim as $k => $v ) : ?><tr><td><?php echo esc_html( $k ); ?></td><td><strong><?php echo esc_html( $v ); ?></strong></td></tr><?php endforeach; ?>
					</tbody></table>
					<form method="post" style="margin-top:12px">
						<?php wp_nonce_field( 'seos_tools', 'seos_tools_nonce' ); ?>
						<input type="hidden" name="importar" value="<?php echo esc_attr( $id ); ?>">
						<button class="button button-primary"><?php echo esc_html( sprintf( __( 'Importar de %s', 'tidy-seo' ), $nombre ) ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}
