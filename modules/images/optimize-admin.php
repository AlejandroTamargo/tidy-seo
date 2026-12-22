<?php
/**
 * Imágenes · pestaña «Optimizar», vista estilo Squoosh y sus AJAX.
 *
 * Todo lo que cambia imágenes publicadas o restaura una copia exige
 * manage_options y el nonce seos_img. El flujo por tandas (copia →
 * casilla «Tengo la copia» → convertir una imagen por petición) lo lleva
 * assets/optimize.js; el servidor, aun así, se niega a convertir si la
 * copia de esa tanda no se ha descargado (seos_img_convertir).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ── Datos de la pestaña ───────────────────────────────────── */

/* Imágenes que se pueden compactar. $pesadas: pasan del peso máximo
 * (JPG, PNG o WebP). $formato: siguen en JPG o PNG. Las más pesadas
 * primero, hasta $limite. Solo las ya analizadas (llevan _seos_img_bytes). */
function seos_img_candidatas( $pesadas, $formato, $limite = 500 ) {
	global $wpdb;
	$set   = seos_img_settings();
	$conds = array();
	if ( $pesadas ) $conds[] = $wpdb->prepare( 'CAST(m.meta_value AS UNSIGNED) > %d', (int) $set['kb_aviso'] * 1024 );
	if ( $formato ) $conds[] = "p.post_mime_type IN ('image/jpeg', 'image/png')";
	if ( ! $conds ) return array();
	return $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		"SELECT p.ID, p.post_mime_type, CAST(m.meta_value AS UNSIGNED) AS bytes FROM {$wpdb->posts} p
		 JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_seos_img_bytes'
		 WHERE p.post_type = 'attachment' AND p.post_mime_type IN ('image/jpeg', 'image/png', 'image/webp')
		 AND ( " . implode( ' OR ', $conds ) . ' ) ORDER BY bytes DESC LIMIT %d',
		(int) $limite
	) );
}

function seos_img_resumen_optimizar() {
	global $wpdb;
	$set = seos_img_settings();
	$base = "FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_seos_img_bytes' WHERE p.post_type = 'attachment'";
	return array(
		'pesadas'       => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$base} AND p.post_mime_type IN ('image/jpeg', 'image/png', 'image/webp') AND CAST(m.meta_value AS UNSIGNED) > %d", (int) $set['kb_aviso'] * 1024 ) ), // phpcs:ignore
		'pesadas_bytes' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(CAST(m.meta_value AS UNSIGNED)) {$base} AND p.post_mime_type IN ('image/jpeg', 'image/png', 'image/webp') AND CAST(m.meta_value AS UNSIGNED) > %d", (int) $set['kb_aviso'] * 1024 ) ), // phpcs:ignore
		'formato'       => (int) $wpdb->get_var( "SELECT COUNT(*) {$base} AND p.post_mime_type IN ('image/jpeg', 'image/png')" ), // phpcs:ignore
		'formato_bytes' => (int) $wpdb->get_var( "SELECT SUM(CAST(m.meta_value AS UNSIGNED)) {$base} AND p.post_mime_type IN ('image/jpeg', 'image/png')" ), // phpcs:ignore
	);
}

/* ── Pestaña ───────────────────────────────────────────────── */

function seos_img_tab_optimizar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<p class="seos-lede">' . esc_html__( 'Solo un administrador puede optimizar las imágenes de la web.', 'tidy-seo' ) . '</p>';
		return;
	}
	$set     = seos_img_settings();
	$cap     = seos_img_capacidades();
	$res     = seos_img_resumen_optimizar();
	$enviado = isset( $_GET['ver'] );
	$pesadas = $enviado ? ! empty( $_GET['pesadas'] ) : true;
	$formato = $enviado && ! empty( $_GET['formato'] );
	$lista   = seos_img_candidatas( $pesadas, $formato );
	$puede   = $cap['webp'] && $cap['zip'];
	?>
	<div class="seos-opt-capacidades <?php echo $puede ? 'is-ok' : 'is-mal'; ?>">
		<strong><?php esc_html_e( 'Tu servidor', 'tidy-seo' ); ?></strong>
		<span><?php echo $cap['webp'] ? esc_html( sprintf( __( 'Genera WebP (%s)', 'tidy-seo' ), $cap['editor'] ?: '—' ) ) : esc_html__( 'No sabe generar WebP: pide a tu hosting Imagick o GD con soporte WebP. Mientras tanto no se convierte nada, tampoco al subir.', 'tidy-seo' ); ?></span>
		<span><?php echo $cap['zip'] ? esc_html__( 'Puede crear el ZIP de copia', 'tidy-seo' ) : esc_html__( 'No tiene ZipArchive: sin copia no se cambia ninguna imagen ya publicada.', 'tidy-seo' ); ?></span>
		<span><?php echo esc_html( sprintf( __( 'Cada copia cabe en %s (para poder volver a subirla)', 'tidy-seo' ), seos_img_kb( $cap['limite'] ) ) ); ?></span>
		<span><?php echo esc_html( sprintf( __( 'Al subir: %s', 'tidy-seo' ), $set['auto_subida'] ? __( 'se optimizan solas', 'tidy-seo' ) : __( 'desactivado en los umbrales', 'tidy-seo' ) ) ); ?></span>
	</div>

	<div class="seos-img-resumen">
		<div class="<?php echo $res['pesadas'] ? 'is-aviso' : 'is-ok'; ?>"><span><?php echo esc_html( sprintf( __( 'Pasan de %d KB', 'tidy-seo' ), $set['kb_aviso'] ) ); ?></span><b><?php echo (int) $res['pesadas']; ?></b><small><?php echo esc_html( seos_img_kb( $res['pesadas_bytes'] ) ); ?></small></div>
		<div class="<?php echo $res['formato'] ? 'is-aviso' : 'is-ok'; ?>"><span><?php esc_html_e( 'Siguen en JPG o PNG', 'tidy-seo' ); ?></span><b><?php echo (int) $res['formato']; ?></b><small><?php echo esc_html( seos_img_kb( $res['formato_bytes'] ) ); ?></small></div>
		<div><span><?php esc_html_e( 'Redirecciones 301 de imágenes', 'tidy-seo' ); ?></span><b><?php echo (int) seos_img_redirects_total(); ?></b><small><?php esc_html_e( 'de URLs viejas a sus WebP', 'tidy-seo' ); ?></small></div>
	</div>

	<form method="get" class="seos-img-filtros">
		<input type="hidden" name="page" value="seo-suite-images">
		<input type="hidden" name="tab" value="optimizar">
		<input type="hidden" name="ver" value="1">
		<label><input type="checkbox" name="pesadas" value="1" <?php checked( $pesadas ); ?>> <?php esc_html_e( 'Pasan del peso máximo', 'tidy-seo' ); ?></label>
		<label><input type="checkbox" name="formato" value="1" <?php checked( $formato ); ?>> <?php esc_html_e( 'Siguen en JPG o PNG', 'tidy-seo' ); ?></label>
		<button class="button"><?php esc_html_e( 'Ver', 'tidy-seo' ); ?></button>
	</form>

	<?php if ( ! $lista ) : ?>
		<p class="seos-audit-vacio is-ok"><?php esc_html_e( 'Ninguna imagen por compactar con estos filtros.', 'tidy-seo' ); ?></p>
	<?php else : ?>
		<?php if ( count( $lista ) >= 500 ) : ?><p class="description"><?php esc_html_e( 'Se muestran las 500 que más pesan. Cuando las compactes, saldrán las siguientes.', 'tidy-seo' ); ?></p><?php endif; ?>
		<div class="seos-opt-acciones">
			<button type="button" class="button button-primary" data-seos-opt-compactar <?php disabled( ! $puede ); ?>><?php esc_html_e( 'Compactar seleccionadas', 'tidy-seo' ); ?></button>
			<span class="seos-img-gris" data-seos-opt-cuenta></span>
		</div>
		<div class="seos-opt-flujo" data-seos-opt-flujo hidden></div>
		<table class="widefat striped seos-img-tabla seos-opt-tabla">
			<thead><tr>
				<td class="check-column"><input type="checkbox" data-seos-opt-todas checked aria-label="<?php esc_attr_e( 'Seleccionar todas', 'tidy-seo' ); ?>"></td>
				<th class="seos-img-th-img"></th>
				<th><?php esc_html_e( 'Archivo', 'tidy-seo' ); ?></th>
				<th class="num"><?php esc_html_e( 'Peso', 'tidy-seo' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $lista as $row ) :
				$i     = (array) get_post_meta( $row->ID, '_seos_img', true );
				$thumb = wp_get_attachment_image_src( $row->ID, 'thumbnail' );
				$nom   = $i['file'] ?? wp_basename( (string) get_attached_file( $row->ID ) );
				?>
				<tr>
					<th class="check-column"><input type="checkbox" value="<?php echo (int) $row->ID; ?>" data-seos-opt-id checked aria-label="<?php echo esc_attr( $nom ); ?>"></th>
					<td class="seos-img-th-img"><?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb[0] ); ?>" alt="" loading="lazy" width="60" height="60"><?php endif; ?></td>
					<td class="seos-img-archivo">
						<strong data-seos-opt-nombre="<?php echo (int) $row->ID; ?>"><?php echo esc_html( $nom ); ?></strong>
						<div class="seos-img-gris"><?php echo esc_html( trim( ( ! empty( $i['w'] ) ? $i['w'] . ' × ' . $i['h'] . ' px · ' : '' ) . str_replace( 'image/', '', $row->post_mime_type ) ) ); ?></div>
					</td>
					<td class="num"><strong><?php echo esc_html( seos_img_kb( (int) $row->bytes ) ); ?></strong><?php if ( ! empty( $i['total'] ) ) : ?><div class="seos-img-gris"><?php echo esc_html( sprintf( __( '%s con sus tamaños', 'tidy-seo' ), seos_img_kb( $i['total'] ) ) ); ?></div><?php endif; ?></td>
					<td class="num"><?php seos_img_boton_squoosh( $row->ID, $row->post_mime_type ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<div class="seos-opt-restaurar" data-seos-opt-restaurar>
		<h2><?php esc_html_e( 'Restaurar una copia', 'tidy-seo' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Sube el ZIP que descargaste antes de una tanda: sus imágenes vuelven a estar como antes, con sus archivos, sus referencias en el contenido y sin sus redirecciones. Antes de hacer nada verás qué va a restaurar.', 'tidy-seo' ); ?></p>
		<p>
			<input type="file" accept=".zip,application/zip" data-seos-opt-zip>
			<button type="button" class="button" data-seos-opt-ver-zip><?php esc_html_e( 'Ver qué restaura', 'tidy-seo' ); ?></button>
		</p>
		<div data-seos-opt-zip-res aria-live="polite"></div>
	</div>
	<?php
}

/* Botón «Optimizar» de una fila: abre la vista estilo Squoosh. */
function seos_img_boton_squoosh( $id, $mime ) {
	if ( ! current_user_can( 'manage_options' ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) return;
	$cap = seos_img_capacidades();
	printf(
		'<button type="button" class="button button-small" data-seos-img-squoosh="%d" data-url="%s" data-lado="%d" %s>%s</button>',
		(int) $id,
		esc_url( wp_get_attachment_url( $id ) ),
		(int) max( (int) ( wp_get_attachment_metadata( $id )['width'] ?? 0 ), (int) ( wp_get_attachment_metadata( $id )['height'] ?? 0 ) ),
		disabled( ! ( $cap['webp'] && $cap['zip'] ), true, false ),
		esc_html__( 'Optimizar', 'tidy-seo' )
	);
}

/* Panel de la vista estilo Squoosh (uno por página, oculto). */
function seos_img_modal_squoosh() {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$set = seos_img_settings();
	?>
	<div class="seos-sq" data-seos-sq hidden role="dialog" aria-modal="true" aria-labelledby="seos-sq-tit">
		<div class="seos-sq-caja">
			<div class="seos-sq-cab">
				<h2 id="seos-sq-tit" data-seos-sq-tit></h2>
				<button type="button" class="button-link seos-sq-cerrar" data-seos-sq-cerrar aria-label="<?php esc_attr_e( 'Cerrar', 'tidy-seo' ); ?>">×</button>
			</div>
			<div class="seos-sq-comparar" data-seos-sq-comparar>
				<img data-seos-sq-antes alt="<?php esc_attr_e( 'Antes', 'tidy-seo' ); ?>">
				<img data-seos-sq-despues alt="<?php esc_attr_e( 'Después', 'tidy-seo' ); ?>">
				<span class="seos-sq-linea" data-seos-sq-linea></span>
				<span class="seos-sq-etq is-antes"><?php esc_html_e( 'Antes', 'tidy-seo' ); ?></span>
				<span class="seos-sq-etq is-despues"><?php esc_html_e( 'WebP', 'tidy-seo' ); ?></span>
			</div>
			<input type="range" min="0" max="100" value="50" class="seos-sq-divisor" data-seos-sq-divisor aria-label="<?php esc_attr_e( 'Comparar antes y después', 'tidy-seo' ); ?>">
			<div class="seos-sq-controles">
				<label><?php esc_html_e( 'Calidad', 'tidy-seo' ); ?> <input type="range" min="40" max="95" step="1" value="<?php echo (int) $set['calidad']; ?>" data-seos-sq-calidad> <b data-seos-sq-calidad-v><?php echo (int) $set['calidad']; ?></b></label>
				<label><?php esc_html_e( 'Lado mayor', 'tidy-seo' ); ?> <input type="range" min="400" max="<?php echo (int) $set['max_px']; ?>" step="10" value="<?php echo (int) $set['max_px']; ?>" data-seos-sq-lado> <b data-seos-sq-lado-v></b> px</label>
				<label><input type="checkbox" data-seos-sq-zoom> <?php esc_html_e( 'Zoom al 100 %', 'tidy-seo' ); ?></label>
			</div>
			<div class="seos-sq-pesos" aria-live="polite">
				<span><?php esc_html_e( 'Ahora', 'tidy-seo' ); ?> <b data-seos-sq-p-antes>—</b></span>
				<span><?php esc_html_e( 'En WebP', 'tidy-seo' ); ?> <b data-seos-sq-p-despues>—</b></span>
				<span><b data-seos-sq-ahorro></b></span>
				<span class="seos-img-gris" data-seos-sq-estado></span>
			</div>
			<div class="seos-sq-pie">
				<button type="button" class="button button-primary" data-seos-sq-aplicar><?php esc_html_e( 'Aplicar', 'tidy-seo' ); ?></button>
				<span class="seos-img-gris"><?php esc_html_e( 'Antes de cambiarla te pedirá descargar su copia.', 'tidy-seo' ); ?></span>
			</div>
			<div class="seos-opt-flujo" data-seos-sq-flujo hidden></div>
		</div>
	</div>
	<?php
}

/* ── AJAX ──────────────────────────────────────────────────── */

function seos_img_ajax_admin() {
	check_ajax_referer( 'seos_img', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'msg' => __( 'No autorizado', 'tidy-seo' ) ), 403 );
}

function seos_img_ids_post() {
	return array_values( array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) ) );
}

/* Reparte la selección en tandas que quepan en el límite de subida. */
add_action( 'wp_ajax_seos_img_preparar', function () {
	seos_img_ajax_admin();
	$pesos = array();
	foreach ( seos_img_ids_post() as $id ) {
		if ( get_post_type( $id ) === 'attachment' ) $pesos[ $id ] = seos_img_suma( seos_img_archivos( $id ) );
	}
	$limite = seos_img_capacidades()['limite'];
	$tandas = seos_img_tandas( $pesos, $limite );
	$grandes = array();
	foreach ( $pesos as $id => $b ) if ( $b > $limite ) $grandes[] = $id;
	wp_send_json_success( array( 'tandas' => $tandas, 'grandes' => $grandes ) );
} );

/* El ZIP de una tanda y su enlace de descarga. */
add_action( 'wp_ajax_seos_img_zip_tanda', function () {
	seos_img_ajax_admin();
	$ids = seos_img_ids_post();
	if ( ! $ids ) wp_send_json_error( array( 'msg' => __( 'No hay imágenes en esta tanda.', 'tidy-seo' ) ) );
	$tanda = seos_img_tanda_nueva();
	$ruta  = seos_img_zip_crear( $ids, $tanda );
	if ( is_wp_error( $ruta ) ) wp_send_json_error( array( 'msg' => $ruta->get_error_message() ) );
	wp_send_json_success( array(
		'tanda' => $tanda,
		'url'   => add_query_arg( array( 'action' => 'seos_img_zip', 'tanda' => $tanda, '_wpnonce' => wp_create_nonce( 'seos_img_zip_' . $tanda ) ), admin_url( 'admin-post.php' ) ),
		'peso'  => seos_img_kb( (int) filesize( $ruta ) ),
	) );
} );

/* Convierte una imagen de una tanda ya descargada. */
add_action( 'wp_ajax_seos_img_convertir_una', function () {
	seos_img_ajax_admin();
	$o = array(
		'comprobar'        => ! empty( $_POST['comprobar'] ),
		'conservar_viejos' => ! empty( $_POST['conservar'] ),
		'forzar'           => array(),
	);
	if ( isset( $_POST['calidad'] ) && $_POST['calidad'] !== '' ) $o['forzar']['calidad'] = min( 95, max( 40, (int) $_POST['calidad'] ) );
	if ( isset( $_POST['lado'] ) && $_POST['lado'] !== '' ) $o['forzar']['lado_max'] = max( 100, (int) $_POST['lado'] );
	@set_time_limit( 120 ); // phpcs:ignore
	$r = seos_img_convertir( (int) ( $_POST['id'] ?? 0 ), sanitize_key( $_POST['tanda'] ?? '' ), $o );
	$r['antes_txt']   = seos_img_kb( $r['antes'] );
	$r['despues_txt'] = seos_img_kb( $r['despues'] );
	wp_send_json_success( $r );
} );

/* Vista previa estilo Squoosh: un WebP temporal con la calidad y el lado
 * elegidos, generado con el mismo código que la conversión real. */
add_action( 'wp_ajax_seos_img_previa', function () {
	seos_img_ajax_admin();
	$id   = (int) ( $_POST['id'] ?? 0 );
	$file = (string) get_attached_file( $id );
	$mime = (string) get_post_mime_type( $id );
	if ( get_post_type( $id ) !== 'attachment' || ! is_file( $file ) ) wp_send_json_error( array( 'msg' => __( 'La imagen no está en el servidor.', 'tidy-seo' ) ) );
	$forzar = array(
		'calidad'  => min( 95, max( 40, (int) ( $_POST['calidad'] ?? 82 ) ) ),
		'lado_max' => max( 100, (int) ( $_POST['lado'] ?? 2560 ) ),
		'previa'   => true,
	);
	$r = seos_img_optimizar_archivo( $file, $mime, seos_img_settings(), $forzar );
	if ( is_wp_error( $r ) ) wp_send_json_error( array( 'msg' => $r->get_error_message() ) );

	/* Una previa viva por usuario: la anterior se borra. */
	$k     = 'seos_img_previa_' . get_current_user_id();
	$vieja = get_transient( $k );
	if ( $vieja && is_file( seos_img_tmp_dir() . '/' . $vieja ) ) @unlink( seos_img_tmp_dir() . '/' . $vieja ); // phpcs:ignore
	set_transient( $k, basename( $r['ruta_tmp'] ), HOUR_IN_SECONDS );

	$antes = (int) filesize( $file );
	wp_send_json_success( array(
		'url'         => add_query_arg( array( 'action' => 'seos_img_ver_previa', 'f' => basename( $r['ruta_tmp'] ), 'nonce' => wp_create_nonce( 'seos_img' ) ), admin_url( 'admin-ajax.php' ) ),
		'antes_txt'   => seos_img_kb( $antes ),
		'despues_txt' => seos_img_kb( $r['bytes_despues'] ),
		'ahorro'      => $antes ? (int) round( 100 - $r['bytes_despues'] * 100 / $antes ) : 0,
		'lado'        => $r['lado'],
	) );
} );

/* Sirve la previa: la carpeta temporal está cerrada al público. */
add_action( 'wp_ajax_seos_img_ver_previa', function () {
	if ( ! wp_verify_nonce( sanitize_key( $_GET['nonce'] ?? '' ), 'seos_img' ) || ! current_user_can( 'manage_options' ) ) wp_die( '', 403 );
	$f = (string) ( $_GET['f'] ?? '' );
	if ( ! preg_match( '/^[a-z0-9]{16}\.webp$/', $f ) || ! is_file( seos_img_tmp_dir() . '/' . $f ) ) wp_die( '', 404 );
	nocache_headers();
	header( 'Content-Type: image/webp' );
	header( 'Content-Length: ' . filesize( seos_img_tmp_dir() . '/' . $f ) );
	readfile( seos_img_tmp_dir() . '/' . $f ); // phpcs:ignore
	exit;
} );

/* Restaurar en pasos: subir el ZIP (se guarda aparte y se describe lo que
 * haría), aplicar imagen a imagen (una por petición, con su id) y
 * terminar (se borra el ZIP del servidor). */
add_action( 'wp_ajax_seos_img_restaurar', function () {
	seos_img_ajax_admin();
	@set_time_limit( 120 ); // phpcs:ignore
	$k = 'seos_img_restaurar_' . get_current_user_id();
	if ( ! empty( $_POST['terminar'] ) ) {
		$ruta = get_transient( $k );
		if ( $ruta && is_file( $ruta ) ) @unlink( $ruta ); // phpcs:ignore
		delete_transient( $k );
		wp_send_json_success( array( 'terminada' => true ) );
	}
	if ( empty( $_POST['aplicar'] ) ) {
		if ( empty( $_FILES['zip']['tmp_name'] ) || ! is_uploaded_file( $_FILES['zip']['tmp_name'] ) ) {
			wp_send_json_error( array( 'msg' => __( 'No ha llegado el ZIP. Si pesa mucho, puede que pase del límite de subida del servidor.', 'tidy-seo' ) ) );
		}
		$vieja = get_transient( $k );
		if ( $vieja && is_file( $vieja ) ) @unlink( $vieja ); // phpcs:ignore
		$ruta = seos_img_tmp_nombre( 'zip' );
		if ( ! move_uploaded_file( $_FILES['zip']['tmp_name'], $ruta ) ) wp_send_json_error( array( 'msg' => __( 'No se ha podido guardar el ZIP en el servidor.', 'tidy-seo' ) ) );
		set_transient( $k, $ruta, HOUR_IN_SECONDS );
		$r = seos_img_restaurar( $ruta, false, false );
	} else {
		$ruta = get_transient( $k );
		if ( ! $ruta || ! is_file( $ruta ) ) wp_send_json_error( array( 'msg' => __( 'El ZIP ha caducado: vuelve a subirlo.', 'tidy-seo' ) ) );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( ! $id ) wp_send_json_error( array( 'msg' => __( 'Falta la imagen que restaurar.', 'tidy-seo' ) ) );
		$r = seos_img_restaurar( $ruta, true, ! empty( $_POST['forzar'] ), $id );
		if ( ! $r['dominio_ok'] && empty( $_POST['forzar'] ) ) wp_send_json_error( array( 'msg' => __( 'Esta copia es de otra web: marca «Restaurar igualmente».', 'tidy-seo' ) ) );
		$r['aplicada'] = true;
	}
	if ( $r['error'] ) wp_send_json_error( array( 'msg' => $r['error'] ) );
	$nombres = array();
	foreach ( array_merge( $r['restauradas'], array_keys( $r['saltadas'] ) ) as $id ) {
		$nombres[ $id ] = $id ? wp_basename( (string) get_attached_file( $id ) ) : '—';
	}
	$r['nombres'] = $nombres;
	wp_send_json_success( $r );
} );
