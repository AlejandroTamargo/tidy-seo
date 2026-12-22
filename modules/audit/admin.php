<?php
/**
 * Auditoría · pantalla «Tidy SEO → Auditoría».
 *
 * Dos vistas del mismo resultado: por problema (lo que hay que arreglar,
 * de lo más grave a lo menos) y por URL. Mientras hay una pasada en marcha,
 * la pantalla la empuja por AJAX, así avanza aunque la web no tenga
 * visitas que disparen el cron.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function () {
	$h     = (array) get_option( 'seos_audit_history', array() );
	$err   = $h ? (int) $h[0]['err'] : 0;
	$title = __( 'Auditoría', 'tidy-seo' );
	if ( $err ) $title .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>', $err, esc_html( $err > 99 ? '99+' : number_format_i18n( $err ) ) );
	add_submenu_page( 'seo-suite', __( 'Auditoría', 'tidy-seo' ), $title, 'manage_options', 'seo-suite-audit', 'seos_audit_page' );
}, 21 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( strpos( (string) $hook, 'seo-suite-audit' ) === false ) return;
	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_style( 'seos-audit', SEOS_AUDIT_URL . 'assets/audit.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-audit', SEOS_AUDIT_URL . 'assets/audit.js', array(), SEOS_VERSION, true );
	wp_localize_script( 'seos-audit', 'seosAudit', array(
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'seos_audit' ),
		'running' => seos_audit_running(),
		't'       => array(
			'revisando' => __( 'Revisando %1$d de %2$d', 'tidy-seo' ),
			'sitemap'   => __( 'URLs del sitemap', 'tidy-seo' ),
			'enlaces'   => __( 'páginas enlazadas que no están en el sitemap', 'tidy-seo' ),
			'acabando'  => __( 'Cruzando resultados…', 'tidy-seo' ),
		),
	) );
} );

/* ── Acciones ──────────────────────────────────────────────── */

add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_audit_nonce'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_key( $_POST['seos_audit_nonce'] ), 'seos_audit_admin' ) || ! current_user_can( 'manage_options' ) ) return;
	if ( isset( $_POST['empezar'] ) ) {
		seos_audit_start();
	}
	if ( isset( $_POST['guardar'] ) ) {
		$freq = sanitize_key( wp_unslash( $_POST['freq'] ?? 'weekly' ) );
		update_option( 'seos_audit', array(
			'freq'  => in_array( $freq, array( 'daily', 'weekly', 'off' ), true ) ? $freq : 'weekly',
			'email' => empty( $_POST['email'] ) ? 0 : 1,
		), false );
		seos_audit_schedule();
	}
	wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-audit' ) );
	exit;
} );

add_action( 'wp_ajax_seos_audit_tick', function () {
	check_ajax_referer( 'seos_audit', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
	$run = seos_audit_tick( 8 );
	wp_send_json_success( array(
		'status' => $run['status'] ?? '',
		'phase'  => $run['phase'] ?? '',
		'done'   => (int) ( $run['done'] ?? 0 ),
		'total'  => (int) ( $run['total'] ?? 0 ),
	) );
} );

/* ── Pantalla ──────────────────────────────────────────────── */

function seos_audit_edit_link( $path ) {
	static $c = array();
	if ( ! array_key_exists( $path, $c ) ) {
		$id = url_to_postid( home_url( user_trailingslashit( $path ) ) );
		if ( ! $id && $path === '/' ) $id = (int) get_option( 'page_on_front' );
		$c[ $path ] = $id ? (string) get_edit_post_link( $id ) : '';
	}
	return $c[ $path ];
}

/* Los enlaces de una fila: abrir con el inspector, editar, y lo que tenga
 * sentido según el problema. */
function seos_audit_row_actions( $r, $rule = '' ) {
	$url = home_url( user_trailingslashit( $r['path'] ) );
	$a   = array( '<a href="' . esc_url( $url . '#seos-inspect' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Inspeccionar', 'tidy-seo' ) . '</a>' );
	if ( $e = seos_audit_edit_link( $r['path'] ) ) $a[] = '<a href="' . esc_url( $e ) . '">' . esc_html__( 'Editar', 'tidy-seo' ) . '</a>';
	if ( in_array( $rule, array( 'schema', 'schema_aviso', 'schema_json' ), true ) && function_exists( 'seos_schema_path' ) ) {
		$a[] = '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-schema&url=' . rawurlencode( $r['path'] ) ) ) . '">' . esc_html__( 'Schema', 'tidy-seo' ) . '</a>';
	}
	if ( $rule === 'http' && (int) $r['code'] >= 400 && function_exists( 'seos_rdm_table' ) ) {
		$a[] = '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-redirects&from=' . rawurlencode( $r['path'] ) ) ) . '">' . esc_html__( 'Redirigir', 'tidy-seo' ) . '</a>';
	}
	if ( $rule === 'fuera_sitemap' && function_exists( 'seos_sitemap_custom_all' ) ) {
		$a[] = '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-sitemap#propios' ) ) . '">' . esc_html__( 'Añadir a un sitemap propio', 'tidy-seo' ) . '</a>';
	}
	return implode( ' · ', $a );
}

function seos_audit_page() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'No autorizado', 'tidy-seo' ) );
	$hist  = (array) get_option( 'seos_audit_history', array() );
	$ult   = $hist[0] ?? null;
	$run   = seos_audit_run();
	$corre = seos_audit_running();
	$set   = seos_audit_settings();
	$ver   = ( $_GET['ver'] ?? '' ) === 'url' ? 'url' : 'problema';
	$q     = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
	$rules = seos_audit_rules();
	$base  = admin_url( 'admin.php?page=seo-suite-audit' );
	?>
	<div class="wrap seos-wrap seos-audit-wrap">
		<h1 class="seos-h1"><?php esc_html_e( 'Auditoría', 'tidy-seo' ); ?></h1>
		<p class="seos-lede"><?php esc_html_e( 'Recorre las URLs del sitemap y las páginas que enlazan, como las ve Google, y avisa de lo que falla. En cualquier página de la web, el botón «SEO» de la barra de admin enseña lo mismo para esa página.', 'tidy-seo' ); ?></p>

		<div class="seos-audit-cab">
			<form method="post" class="seos-audit-empezar">
				<?php wp_nonce_field( 'seos_audit_admin', 'seos_audit_nonce' ); ?>
				<button class="button button-primary" name="empezar" value="1" <?php disabled( $corre ); ?>><?php $ult ? esc_html_e( 'Auditar ahora', 'tidy-seo' ) : esc_html_e( 'Hacer la primera auditoría', 'tidy-seo' ); ?></button>
			</form>
			<details class="seos-audit-ajustes">
				<summary><?php esc_html_e( 'Cuándo y avisos', 'tidy-seo' ); ?></summary>
				<form method="post">
					<?php wp_nonce_field( 'seos_audit_admin', 'seos_audit_nonce' ); ?>
					<label><?php esc_html_e( 'Auditar sola:', 'tidy-seo' ); ?>
						<select name="freq">
							<option value="daily" <?php selected( $set['freq'], 'daily' ); ?>><?php esc_html_e( 'cada día', 'tidy-seo' ); ?></option>
							<option value="weekly" <?php selected( $set['freq'], 'weekly' ); ?>><?php esc_html_e( 'cada semana', 'tidy-seo' ); ?></option>
							<option value="off" <?php selected( $set['freq'], 'off' ); ?>><?php esc_html_e( 'nunca (solo a mano)', 'tidy-seo' ); ?></option>
						</select>
					</label>
					<label><input type="checkbox" name="email" value="1" <?php checked( $set['email'] ); ?>> <?php echo esc_html( sprintf( __( 'Escribir a %s si aparecen errores nuevos', 'tidy-seo' ), get_option( 'admin_email' ) ) ); ?></label>
					<button class="button" name="guardar" value="1"><?php esc_html_e( 'Guardar', 'tidy-seo' ); ?></button>
				</form>
			</details>
		</div>

		<?php if ( $corre ) : ?>
			<div class="seos-audit-progreso" data-seos-audit-progress>
				<div class="seos-audit-barra"><span style="width:<?php echo (int) ( $run['total'] ? 100 * $run['done'] / $run['total'] : 0 ); ?>%"></span></div>
				<p aria-live="polite"><?php echo esc_html( sprintf( __( 'Revisando %1$d de %2$d', 'tidy-seo' ), $run['done'], $run['total'] ) ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( ! $ult ) : ?>
			<?php if ( ! $corre ) : ?><p class="seos-audit-vacio"><?php esc_html_e( 'Todavía no hay ninguna auditoría.', 'tidy-seo' ); ?></p><?php endif; ?>
			</div><?php return; ?>
		<?php endif; ?>

		<div class="seos-audit-resumen">
			<div><span><?php esc_html_e( 'Última', 'tidy-seo' ); ?></span><b class="is-texto"><?php echo esc_html( sprintf( __( 'hace %s', 'tidy-seo' ), human_time_diff( $ult['t'] ) ) ); ?></b><small><?php echo esc_html( sprintf( __( 'en %s', 'tidy-seo' ), human_time_diff( 0, max( 1, $ult['secs'] ) ) ) ); ?></small></div>
			<div><span><?php esc_html_e( 'URLs revisadas', 'tidy-seo' ); ?></span><b><?php echo esc_html( number_format_i18n( $ult['urls'] ) ); ?></b></div>
			<div class="<?php echo $ult['err'] ? 'is-error' : 'is-ok'; ?>"><span><?php esc_html_e( 'Errores', 'tidy-seo' ); ?></span><b><?php echo esc_html( number_format_i18n( $ult['err'] ) ); ?></b><?php seos_audit_delta( $hist, 'err' ); ?></div>
			<div class="<?php echo $ult['warn'] ? 'is-aviso' : 'is-ok'; ?>"><span><?php esc_html_e( 'Avisos', 'tidy-seo' ); ?></span><b><?php echo esc_html( number_format_i18n( $ult['warn'] ) ); ?></b><?php seos_audit_delta( $hist, 'warn' ); ?></div>
			<div class="<?php echo $ult['nuevos'] ? 'is-error' : ''; ?>"><span><?php esc_html_e( 'Errores nuevos', 'tidy-seo' ); ?></span><b><?php echo esc_html( number_format_i18n( count( $ult['nuevos'] ) ) ); ?></b><small><?php esc_html_e( 'desde la anterior', 'tidy-seo' ); ?></small></div>
		</div>

		<?php
		$rows = $wpdb->get_results( 'SELECT path, url, code, in_sitemap, issues, err, warn, checked_at FROM ' . seos_audit_table() . ' ORDER BY err DESC, warn DESC, path', ARRAY_A );
		foreach ( $rows as &$r ) $r['i'] = (array) json_decode( (string) $r['issues'], true );
		unset( $r );
		$nuevos = array_flip( (array) $ult['nuevos'] );
		?>

		<div class="seos-audit-barra-vistas">
			<nav class="seos-audit-tabs">
				<a href="<?php echo esc_url( $base ); ?>" class="<?php echo $ver === 'problema' ? 'is-on' : ''; ?>"><?php esc_html_e( 'Por problema', 'tidy-seo' ); ?></a>
				<a href="<?php echo esc_url( $base . '&ver=url' ); ?>" class="<?php echo $ver === 'url' ? 'is-on' : ''; ?>"><?php esc_html_e( 'Por URL', 'tidy-seo' ); ?></a>
			</nav>
			<input type="search" class="seos-audit-filtro" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Filtrar por ruta o texto…', 'tidy-seo' ); ?>" aria-label="<?php esc_attr_e( 'Filtrar', 'tidy-seo' ); ?>">
		</div>

		<?php if ( $ver === 'problema' ) :
			$grupos = array();
			foreach ( $rows as $r ) {
				foreach ( $r['i'] as $i ) $grupos[ $i['id'] ][] = array( 'r' => $r, 'i' => $i );
			}
			if ( ! $grupos ) echo '<p class="seos-audit-vacio is-ok">✓ ' . esc_html__( 'Nada que arreglar. Todo en orden.', 'tidy-seo' ) . '</p>';
			foreach ( $rules as $id => $rule ) :
				if ( empty( $grupos[ $id ] ) ) continue;
				$items  = $grupos[ $id ];
				$es_err = false;
				foreach ( $items as $it ) if ( $it['i']['nivel'] === 'error' ) $es_err = true;
				$paginas = count( array_unique( wp_list_pluck( wp_list_pluck( $items, 'r' ), 'path' ) ) );
				?>
				<details class="seos-audit-grupo <?php echo $es_err ? 'is-error' : 'is-aviso'; ?>" <?php echo $es_err && $paginas <= 20 ? 'open' : ''; ?>>
					<summary>
						<span class="seos-audit-icono" aria-hidden="true"><?php echo $es_err ? '✗' : '!'; ?></span>
						<span class="seos-audit-grupo-tit"><?php echo esc_html( $rule[1] ); ?></span>
						<span class="seos-audit-cuenta"><?php echo esc_html( sprintf( _n( '%d página', '%d páginas', $paginas, 'tidy-seo' ), $paginas ) ); ?></span>
					</summary>
					<table class="widefat striped seos-audit-tabla"><tbody>
						<?php foreach ( $items as $it ) : $r = $it['r']; ?>
							<tr data-filtro>
								<td class="seos-audit-ruta">
									<a href="<?php echo esc_url( $base . '&ver=url&q=' . rawurlencode( $r['path'] ) ); ?>"><?php echo esc_html( $r['path'] ); ?></a>
									<?php if ( isset( $nuevos[ $r['path'] . '|' . $id ] ) ) : ?><span class="seos-audit-nuevo"><?php esc_html_e( 'nuevo', 'tidy-seo' ); ?></span><?php endif; ?>
									<?php if ( ! (int) $r['in_sitemap'] ) : ?><span class="seos-audit-tag"><?php esc_html_e( 'fuera del sitemap', 'tidy-seo' ); ?></span><?php endif; ?>
								</td>
								<td><?php echo esc_html( $it['i']['msg'] ); ?></td>
								<td class="seos-audit-acc"><?php echo seos_audit_row_actions( $r, $id ); // phpcs:ignore ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody></table>
				</details>
			<?php endforeach; ?>

		<?php else : ?>
			<table class="widefat striped seos-audit-tabla seos-audit-urls">
				<thead><tr>
					<th><?php esc_html_e( 'URL', 'tidy-seo' ); ?></th>
					<th class="num"><?php esc_html_e( 'HTTP', 'tidy-seo' ); ?></th>
					<th class="num"><?php esc_html_e( 'Errores', 'tidy-seo' ); ?></th>
					<th class="num"><?php esc_html_e( 'Avisos', 'tidy-seo' ); ?></th>
					<th><?php esc_html_e( 'Problemas', 'tidy-seo' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr data-filtro>
						<td class="seos-audit-ruta">
							<strong><?php echo esc_html( $r['path'] ); ?></strong>
							<?php if ( ! (int) $r['in_sitemap'] ) : ?><span class="seos-audit-tag"><?php esc_html_e( 'fuera del sitemap', 'tidy-seo' ); ?></span><?php endif; ?>
							<div class="seos-audit-acc"><?php echo seos_audit_row_actions( $r ); // phpcs:ignore ?></div>
						</td>
						<td class="num"><?php echo (int) $r['code'] ?: '—'; ?></td>
						<td class="num"><?php echo $r['err'] ? '<span class="seos-audit-err">' . (int) $r['err'] . '</span>' : '<span class="seos-audit-gris">0</span>'; ?></td>
						<td class="num"><?php echo $r['warn'] ? '<span class="seos-audit-warn">' . (int) $r['warn'] . '</span>' : '<span class="seos-audit-gris">0</span>'; ?></td>
						<td>
							<?php if ( ! $r['i'] ) : ?><span class="seos-audit-ok">✓ <?php esc_html_e( 'Sin problemas', 'tidy-seo' ); ?></span><?php endif; ?>
							<ul class="seos-audit-lista">
								<?php foreach ( $r['i'] as $i ) : ?>
									<li class="is-<?php echo esc_attr( $i['nivel'] ); ?>"><strong><?php echo esc_html( $rules[ $i['id'] ][1] ?? $i['id'] ); ?>:</strong> <?php echo esc_html( $i['msg'] ); ?></li>
								<?php endforeach; ?>
							</ul>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/* «▲ 3» / «▼ 2» frente a la pasada anterior. */
function seos_audit_delta( $hist, $k ) {
	if ( empty( $hist[1] ) ) return;
	$d = (int) $hist[0][ $k ] - (int) $hist[1][ $k ];
	if ( ! $d ) { echo '<small>' . esc_html__( 'igual que la anterior', 'tidy-seo' ) . '</small>'; return; }
	echo '<small class="' . ( $d > 0 ? 'is-sube' : 'is-baja' ) . '">' . esc_html( ( $d > 0 ? '▲ ' : '▼ ' ) . abs( $d ) . ' ' . __( 'frente a la anterior', 'tidy-seo' ) ) . '</small>';
}
