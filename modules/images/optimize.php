<?php
/**
 * Imágenes · «Optimizar»: lo que toca archivos y base de datos.
 *
 *   · Qué puede hacer el servidor (WebP, ZIP, límite de subida).
 *   · Codificar a WebP con el editor de WordPress (Imagick o GD).
 *   · Al subir: reducir al lado máximo, pasar a WebP y bajar la calidad
 *     hasta el peso máximo, antes de que WordPress genere los tamaños.
 *   · Las 301 de las imágenes convertidas, en una tabla propia: el router
 *     de redirecciones carga todas sus filas en cada página, y aquí puede
 *     haber miles (una por tamaño de cada foto). Esta solo se consulta
 *     cuando alguien pide una imagen que ya no existe.
 *
 * La lógica pura (calidad, rutas, tandas) está en optimize-core.php; la
 * copia ZIP, la conversión de imágenes publicadas y restaurar, en backup.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_IMG_DB', '1' );

/* ── Qué puede hacer el servidor ───────────────────────────── */

/* webp: sabe generar WebP · editor: Imagick o GD · zip: hay ZipArchive ·
 * limite: bytes que caben en un ZIP de copia para poder volver a subirlo
 * (el 90 % del límite de subida). */
function seos_img_capacidades() {
	static $c = null;
	if ( $c !== null ) return $c;
	require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
	$webp   = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	$clase  = $webp && function_exists( '_wp_image_editor_choose' ) ? (string) _wp_image_editor_choose( array( 'mime_type' => 'image/webp' ) ) : '';
	$editor = strpos( $clase, 'Imagick' ) !== false ? 'Imagick' : ( strpos( $clase, 'GD' ) !== false ? 'GD' : '' );
	$c = array(
		'webp'   => (bool) $webp,
		'editor' => $editor,
		'zip'    => class_exists( 'ZipArchive' ),
		'limite' => (int) floor( wp_max_upload_size() * 0.9 ),
	);
	return $c;
}

/* ── Temporales ────────────────────────────────────────────── */

/* Carpeta de trabajo dentro de uploads (vistas previas, ZIP de copia).
 * Nombres aleatorios y sin listado; un cron borra lo que pase de una hora. */
function seos_img_tmp_dir() {
	$dir = wp_upload_dir()['basedir'] . '/tidy-seo-tmp';
	if ( ! is_dir( $dir ) ) wp_mkdir_p( $dir );
	if ( ! file_exists( $dir . '/index.php' ) ) @file_put_contents( $dir . '/index.php', "<?php\n// Silencio.\n" ); // phpcs:ignore
	if ( ! file_exists( $dir . '/.htaccess' ) ) @file_put_contents( $dir . '/.htaccess', "Deny from all\n" ); // phpcs:ignore
	return $dir;
}

function seos_img_tmp_nombre( $ext ) {
	return seos_img_tmp_dir() . '/' . strtolower( wp_generate_password( 16, false ) ) . '.' . $ext;
}

add_action( 'seos_img_limpiar_tmp', function () {
	$dir = wp_upload_dir()['basedir'] . '/tidy-seo-tmp';
	if ( ! is_dir( $dir ) ) return;
	foreach ( (array) glob( $dir . '/*' ) as $f ) {
		$b = basename( $f );
		if ( $b === 'index.php' || $b === '.htaccess' ) continue;
		if ( is_file( $f ) && filemtime( $f ) < time() - HOUR_IN_SECONDS ) @unlink( $f ); // phpcs:ignore
	}
} );

/* ── Instalación ───────────────────────────────────────────── */

function seos_img_redirects_tabla() {
	global $wpdb;
	return $wpdb->prefix . 'seos_img_redirects';
}

function seos_img_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = seos_img_redirects_tabla();
	/* source y target: rutas desde la raíz de la web
	 * («/wp-content/uploads/2024/05/foto.jpg»). Índice normal (no único):
	 * con prefijo de 191 caracteres, dos rutas largas distintas chocarían. */
	dbDelta( "CREATE TABLE {$t} (
		id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		source        VARCHAR(500) NOT NULL,
		target        VARCHAR(500) NOT NULL,
		attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		tanda         VARCHAR(20) NOT NULL DEFAULT '',
		created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY source_idx (source(191)),
		KEY target_idx (target(191)),
		KEY attachment_idx (attachment_id)
	) {$wpdb->get_charset_collate()};" );
	update_option( 'seos_img_db', SEOS_IMG_DB, false );
	if ( ! wp_next_scheduled( 'seos_img_limpiar_tmp' ) ) wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'seos_img_limpiar_tmp' );
}

function seos_img_deactivate() {
	wp_clear_scheduled_hook( 'seos_img_limpiar_tmp' );
}

/* El módulo ya estaba encendido antes de existir la tabla: se crea sola. */
add_action( 'admin_init', function () {
	if ( get_option( 'seos_img_db' ) !== SEOS_IMG_DB || ! wp_next_scheduled( 'seos_img_limpiar_tmp' ) ) seos_img_activate();
} );

/* ── Codificar ─────────────────────────────────────────────── */

/* El $codificar de seos_img_buscar_calidad() para un archivo: cada llamada
 * genera un WebP temporal. Con pérdida, con el editor de WordPress (aplica
 * la orientación del EXIF). Sin pérdida, con Imagick o con GD si su PHP
 * lo admite (IMG_WEBP_LOSSLESS); si no, null y se sigue con pérdida. */
function seos_img_codificador( $origen ) {
	return function ( $calidad, $lado, $sin_perdida ) use ( $origen ) {
		$ruta = seos_img_tmp_nombre( 'webp' );
		if ( $sin_perdida ) {
			$ok = seos_img_webp_sin_perdida( $origen, $ruta, (int) $lado );
		} else {
			$ed = wp_get_image_editor( $origen );
			if ( is_wp_error( $ed ) ) return null;
			if ( method_exists( $ed, 'maybe_exif_rotate' ) ) $ed->maybe_exif_rotate();
			$s = $ed->get_size();
			if ( max( (int) $s['width'], (int) $s['height'] ) > (int) $lado ) {
				if ( is_wp_error( $ed->resize( (int) $lado, (int) $lado, false ) ) ) return null;
			}
			$ed->set_quality( (int) $calidad );
			$res = $ed->save( $ruta, 'image/webp' );
			$ok  = ! is_wp_error( $res ) && ! empty( $res['path'] );
			if ( $ok ) $ruta = $res['path'];
		}
		if ( ! $ok || ! is_file( $ruta ) ) {
			if ( is_file( $ruta ) ) @unlink( $ruta ); // phpcs:ignore
			return null;
		}
		clearstatcache( true, $ruta );
		return array( 'ruta' => $ruta, 'bytes' => (int) filesize( $ruta ) );
	};
}

function seos_img_webp_sin_perdida( $origen, $destino, $lado ) {
	$cap = seos_img_capacidades();
	if ( $cap['editor'] === 'Imagick' && class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick( $origen );
			if ( max( $im->getImageWidth(), $im->getImageHeight() ) > $lado ) $im->thumbnailImage( $lado, $lado, true );
			$im->stripImage();
			$im->setImageFormat( 'webp' );
			$im->setOption( 'webp:lossless', 'true' );
			$ok = $im->writeImage( $destino );
			$im->clear();
			return (bool) $ok;
		} catch ( Exception $e ) {
			return false;
		}
	}
	if ( defined( 'IMG_WEBP_LOSSLESS' ) && function_exists( 'imagewebp' ) && function_exists( 'imagecreatefromstring' ) ) {
		$img = @imagecreatefromstring( (string) file_get_contents( $origen ) ); // phpcs:ignore
		if ( ! $img ) return false;
		$w = imagesx( $img );
		$h = imagesy( $img );
		if ( max( $w, $h ) > $lado ) {
			$r   = $lado / max( $w, $h );
			$img = imagescale( $img, max( 1, (int) round( $w * $r ) ), max( 1, (int) round( $h * $r ) ) );
			if ( ! $img ) return false;
		}
		imagepalettetotruecolor( $img );
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		$ok = imagewebp( $img, $destino, IMG_WEBP_LOSSLESS );
		imagedestroy( $img );
		return (bool) $ok;
	}
	return false;
}

/* Optimiza un archivo y deja el resultado en un temporal (no toca el
 * original ni WordPress). $forzar: calidad y lado_max de la vista estilo
 * Squoosh (una sola codificación); con 'previa' el temporal se conserva
 * aunque no aligere.
 * Devuelve estado ('hecha', 'omitida': no aligera, 'no_llega': aligera
 * pero no llega al peso máximo), ruta_tmp, bytes_antes, bytes_despues,
 * calidad, lado y sin_perdida; o WP_Error. */
function seos_img_optimizar_archivo( $ruta, $mime, $set, $forzar = array() ) {
	if ( ! is_file( $ruta ) ) return new WP_Error( 'seos_img_sin_archivo', __( 'El archivo no está en el servidor.', 'tidy-seo' ) );
	$bytes = (int) filesize( $ruta );
	$dim   = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $ruta ) : @getimagesize( $ruta ); // phpcs:ignore
	$lado  = $dim ? max( (int) $dim[0], (int) $dim[1] ) : 0;
	$fija  = isset( $forzar['calidad'] );
	$r = seos_img_buscar_calidad( seos_img_codificador( $ruta ), array(
		'calidad'        => $fija ? (int) $forzar['calidad'] : (int) $set['calidad'],
		'calidad_min'    => (int) $set['calidad_min'],
		'kb_max'         => (int) $set['kb_aviso'],
		'lado'           => $lado,
		'lado_max'       => isset( $forzar['lado_max'] ) ? (int) $forzar['lado_max'] : (int) $set['max_px'],
		'lado_min'       => 1200,
		'png'            => $mime === 'image/png' && ! $fija,
		'bytes_original' => $bytes,
		'fija'           => $fija,
	) );
	if ( ! $r ) return new WP_Error( 'seos_img_codificar', __( 'El servidor no ha podido generar el WebP.', 'tidy-seo' ) );
	foreach ( $r['descartes'] as $d ) @unlink( $d ); // phpcs:ignore

	$estado = ! $r['mejora'] ? 'omitida' : ( $r['llega'] ? 'hecha' : 'no_llega' );
	if ( $estado === 'omitida' && empty( $forzar['previa'] ) ) {
		@unlink( $r['ruta'] ); // phpcs:ignore
		$r['ruta']  = '';
		$r['bytes'] = $bytes;
	}
	return array(
		'estado'        => $estado,
		'ruta_tmp'      => $r['ruta'],
		'bytes_antes'   => $bytes,
		'bytes_despues' => (int) $r['bytes'],
		'calidad'       => (int) $r['calidad'],
		'lado'          => (int) $r['lado'],
		'sin_perdida'   => (bool) $r['sin_perdida'],
	);
}

/* ── Al subir ──────────────────────────────────────────────── */

/* Antes de que WordPress genere los tamaños: así todos salen de la versión
 * WebP ya reducida, y como no pasa del umbral no se crea la copia «-scaled». */
add_filter( 'wp_handle_upload', 'seos_img_al_subir', 10, 2 );

function seos_img_al_subir( $u ) {
	if ( ! empty( $u['error'] ) || empty( $u['file'] ) || ! is_file( $u['file'] ) ) return $u;
	$set = seos_img_settings();
	if ( empty( $set['auto_subida'] ) ) return $u;
	$mime = (string) ( $u['type'] ?? '' );
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) return $u;
	if ( ! seos_img_capacidades()['webp'] ) return $u;
	$dim = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $u['file'] ) : @getimagesize( $u['file'] ); // phpcs:ignore
	if ( seos_img_debe_tocar( $mime, (int) filesize( $u['file'] ), (int) ( $dim[0] ?? 0 ), (int) ( $dim[1] ?? 0 ), $set ) === 'no' ) return $u;

	$r = seos_img_optimizar_archivo( $u['file'], $mime, $set );
	if ( is_wp_error( $r ) || $r['estado'] === 'omitida' ) return $u;

	$dir = dirname( $u['file'] );
	if ( $mime === 'image/webp' ) {
		$nuevo = $u['file'];
		@unlink( $nuevo ); // phpcs:ignore -- en Windows rename() no pisa un archivo
	} else {
		$nuevo = $dir . '/' . wp_unique_filename( $dir, seos_img_nombre_webp( basename( $u['file'] ) ) );
	}
	if ( ! @rename( $r['ruta_tmp'], $nuevo ) ) { // phpcs:ignore
		@unlink( $r['ruta_tmp'] ); // phpcs:ignore
		return $u;
	}
	if ( $nuevo !== $u['file'] ) @unlink( $u['file'] ); // phpcs:ignore
	$st = @stat( $dir ); // phpcs:ignore
	if ( $st ) @chmod( $nuevo, $st['mode'] & 0000666 ); // phpcs:ignore -- los mismos permisos que da WordPress

	if ( $r['estado'] === 'no_llega' ) set_transient( 'seos_img_no_llega_' . md5( $nuevo ), 1, HOUR_IN_SECONDS );
	$u['url']  = trailingslashit( dirname( $u['url'] ) ) . basename( $nuevo );
	$u['file'] = $nuevo;
	$u['type'] = 'image/webp';
	return $u;
}

/* La marca «no llega al peso máximo» pasa de la subida a la imagen. Va
 * antes del análisis (prioridad 99) para que salga ya en la lista. */
add_filter( 'wp_generate_attachment_metadata', function ( $meta, $id ) {
	$k = 'seos_img_no_llega_' . md5( (string) get_attached_file( $id ) );
	if ( get_transient( $k ) ) {
		update_post_meta( $id, '_seos_img_no_llega', 1 );
		delete_transient( $k );
	}
	return $meta;
}, 98, 2 );

/* ── 301 de imágenes ───────────────────────────────────────── */

/* Guarda source → target. Lo que apuntaba a source pasa a apuntar a target
 * (sin cadenas A→B→C) y, si target era el origen de otra 301 (se restauró
 * y se volvió a convertir), esa sobra: si no, sería un bucle. */
function seos_img_redirect_guardar( $source, $target, $att, $tanda ) {
	global $wpdb;
	$t = seos_img_redirects_tabla();
	$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET target = %s WHERE target = %s", $target, $source ) ); // phpcs:ignore
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE source IN (%s, %s)", $source, $target ) ); // phpcs:ignore
	$wpdb->insert( $t, array( 'source' => $source, 'target' => $target, 'attachment_id' => (int) $att, 'tanda' => (string) $tanda ) );
}

/* Ruta de uploads desde la raíz de la web («/wp-content/uploads»). */
function seos_img_base_path() {
	return rtrim( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ), '/' );
}

/* Si piden una imagen que ya no existe (el servidor sirve las que existen
 * sin pasar por WordPress) y hay una 301 suya, se redirige. En el resto de
 * peticiones esto es solo una comparación de texto. */
add_action( 'init', 'seos_img_redirect_servir', 1 );

function seos_img_redirect_servir() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
	if ( $uri === '' || ! preg_match( '/\.(jpe?g|png|webp|gif)(\?|#|$)/i', $uri ) ) return;
	$ruta = seos_img_ruta_imagen( $uri, seos_img_base_path() );
	if ( $ruta === null ) return;
	global $wpdb;
	$t        = seos_img_redirects_tabla();
	$antes    = $wpdb->suppress_errors( true ); // sin la tabla todavía, sin ruido
	$target   = $wpdb->get_var( $wpdb->prepare( "SELECT target FROM {$t} WHERE source = %s ORDER BY id DESC LIMIT 1", $ruta ) ); // phpcs:ignore
	$wpdb->suppress_errors( $antes );
	if ( ! $target ) return;
	$h   = wp_parse_url( home_url() );
	$url = ( $h['scheme'] ?? 'https' ) . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' )
		. implode( '/', array_map( 'rawurlencode', explode( '/', $target ) ) );
	header( seos_img_cabecera_cache_301() );
	wp_redirect( $url, 301, 'Tidy SEO' ); // phpcs:ignore -- misma web
	exit;
}

function seos_img_redirects_total() {
	global $wpdb;
	$antes = $wpdb->suppress_errors( true );
	$n     = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . seos_img_redirects_tabla() ); // phpcs:ignore
	$wpdb->suppress_errors( $antes );
	return $n;
}
