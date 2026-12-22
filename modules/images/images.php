<?php
/**
 * Módulo «Imágenes».
 *
 * DOS MIRADAS
 *   · La biblioteca de medios: de cada imagen, el peso (la original y la
 *     suma de todos sus tamaños), las dimensiones, el formato, el alt, el
 *     nombre de archivo y si sus metadatos llevan la posición GPS de donde
 *     se hizo la foto (un riesgo de privacidad). El análisis se guarda en
 *     la propia imagen (_seos_img) y se rehace al subirla o al cambiar su
 *     alt, así que la pantalla no tiene que leer los archivos cada vez.
 *   · Las páginas: con lo que recoge la auditoría, las <img> que de verdad
 *     salen en cada página (las del tema incluidas): sin alt, sin width y
 *     height, y qué imágenes de la biblioteca no se usan en ninguna.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_IMG_URL', SEOS_URL . 'modules/images/' );

require_once __DIR__ . '/optimize-core.php';
require_once __DIR__ . '/optimize.php';

if ( is_admin() ) {
	require_once __DIR__ . '/admin.php';
	require_once __DIR__ . '/backup.php';
}

/* kb_aviso es el «peso máximo»: el aviso «Pesada» y el objetivo al
 * compactar usan el mismo número. calidad y calidad_min son las de WebP:
 * se empieza en calidad y no se baja de calidad_min para llegar al peso. */
function seos_img_settings() {
	$s   = get_option( 'seos_img', array() );
	$set = array_merge(
		array( 'kb_aviso' => 200, 'kb_error' => 1000, 'max_px' => 2560, 'calidad' => 82, 'calidad_min' => 60, 'auto_subida' => 1 ),
		is_array( $s ) ? $s : array()
	);
	return array_map( 'intval', $set );
}

/* Qué es cada problema: gravedad y título. */
function seos_img_rules() {
	return array(
		'sin_archivo'     => array( 'error', __( 'Falta el archivo', 'tidy-seo' ) ),
		'sin_alt'         => array( 'error', __( 'Sin texto alternativo (alt)', 'tidy-seo' ) ),
		'pesada'          => array( 'aviso', __( 'Pesada', 'tidy-seo' ) ),
		'no_llega'        => array( 'aviso', __( 'No llega al peso máximo', 'tidy-seo' ) ),
		'alt_nombre'      => array( 'aviso', __( 'El alt es el nombre del archivo', 'tidy-seo' ) ),
		'grande'          => array( 'aviso', __( 'Demasiado grande', 'tidy-seo' ) ),
		'formato'         => array( 'aviso', __( 'Formato antiguo (mejor WebP o AVIF)', 'tidy-seo' ) ),
		'nombre_generico' => array( 'aviso', __( 'Nombre de archivo poco descriptivo', 'tidy-seo' ) ),
		'gps'             => array( 'aviso', __( 'Lleva la ubicación GPS', 'tidy-seo' ) ),
	);
}

function seos_img_kb( $bytes ) {
	return $bytes >= 1048576 ? number_format_i18n( $bytes / 1048576, 1 ) . ' MB' : number_format_i18n( max( 1, round( $bytes / 1024 ) ) ) . ' KB';
}

/* Para comparar el alt con el nombre: «mi-foto_2.JPG» → «mi foto 2». */
function seos_img_norm( $s ) {
	return trim( preg_replace( '/[\s_\-.]+/u', ' ', mb_strtolower( remove_accents( (string) $s ) ) ) );
}

/* Analiza una imagen y lo guarda en ella. $meta: los metadatos recién
 * generados (al subirla aún no están guardados). */
function seos_img_analyze( $id, $meta = null ) {
	$mime = (string) get_post_mime_type( $id );
	if ( strpos( $mime, 'image/' ) !== 0 ) return null;
	$meta = is_array( $meta ) ? $meta : (array) wp_get_attachment_metadata( $id );
	$file = (string) get_attached_file( $id );
	$set  = seos_img_settings();
	$i    = array(
		'file'  => wp_basename( $file ),
		'mime'  => $mime,
		'w'     => (int) ( $meta['width'] ?? 0 ),
		'h'     => (int) ( $meta['height'] ?? 0 ),
		'bytes' => 0,
		'total' => 0,
		'gps'   => false,
		'issues'=> array(),
		't'     => time(),
	);

	if ( $file === '' || ! is_file( $file ) ) {
		$i['issues']['sin_archivo'] = __( 'El archivo no está en el servidor.', 'tidy-seo' );
	} else {
		$dir        = dirname( $file );
		$i['bytes'] = (int) filesize( $file );
		$i['total'] = $i['bytes'];
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) {
			if ( ! empty( $s['file'] ) && is_file( $dir . '/' . $s['file'] ) ) $i['total'] += (int) filesize( $dir . '/' . $s['file'] );
		}
		/* Las fotos grandes: WordPress sirve una copia «-scaled» y guarda la
		 * original aparte. La original también ocupa, y es la que lleva los
		 * metadatos de la cámara. */
		$original = ! empty( $meta['original_image'] ) ? $dir . '/' . $meta['original_image'] : '';
		if ( $original && is_file( $original ) ) {
			$i['total'] += (int) filesize( $original );
			$i['original_bytes'] = (int) filesize( $original );
		}
		if ( $mime === 'image/jpeg' && function_exists( 'exif_read_data' ) ) {
			foreach ( array_filter( array( $original, $file ) ) as $f ) {
				$exif = @exif_read_data( $f, 'GPS' ); // phpcs:ignore -- un EXIF roto solo avisa
				if ( is_array( $exif ) && ! empty( $exif['GPSLatitude'] ) ) { $i['gps'] = true; break; }
			}
		}
	}

	$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	$nom = pathinfo( $i['file'], PATHINFO_FILENAME );
	$kb  = $i['bytes'] / 1024;
	if ( $alt === '' ) {
		$i['issues']['sin_alt'] = __( 'Sin alt: Google no sabe qué muestra y un lector de pantalla tampoco.', 'tidy-seo' );
	} elseif ( seos_img_norm( $alt ) === seos_img_norm( preg_replace( '/-(scaled|\d+x\d+)$/', '', $nom ) ) ) {
		$i['issues']['alt_nombre'] = __( 'El alt repite el nombre del archivo: describe lo que se ve.', 'tidy-seo' );
	}
	if ( $i['bytes'] && $kb >= (int) $set['kb_aviso'] ) {
		$i['issues']['pesada'] = sprintf( __( 'Pesa %s.', 'tidy-seo' ), seos_img_kb( $i['bytes'] ) );
		if ( $kb >= (int) $set['kb_error'] ) $i['pesada_error'] = true;
	}
	if ( get_post_meta( $id, '_seos_img_no_llega', true ) ) {
		$i['issues']['no_llega'] = __( 'Ya está optimizada, pero ni con la calidad mínima ni reduciéndola llega al peso máximo.', 'tidy-seo' );
	}
	if ( max( $i['w'], $i['h'] ) > (int) $set['max_px'] ) {
		$i['issues']['grande'] = sprintf( __( 'Mide %1$d × %2$d px: ninguna pantalla necesita tanto.', 'tidy-seo' ), $i['w'], $i['h'] );
	}
	if ( in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) && $kb >= 150 ) {
		$i['issues']['formato'] = __( 'En WebP o AVIF pesaría bastante menos con la misma calidad.', 'tidy-seo' );
	}
	if ( preg_match( '/^(img|images?|imagen(es)?|dsc|dscn|dcim|pxl|photo|foto|screenshot|screen[\s_\-]?shot|captura([\s_\-]de[\s_\-]pantalla)?|whatsapp|wp-?image|untitled|sin[\s_\-]?titulo|descarga|download|unnamed|file|archivo|copia|scan)[\s_\-]*[\d_\-]*$|^[\d_\-\s]+$|^[a-f0-9]{16,}$/i', $nom ) ) {
		$i['issues']['nombre_generico'] = sprintf( __( '«%s» no dice qué hay en la imagen: Google también lee el nombre.', 'tidy-seo' ), $i['file'] );
	}
	if ( $i['gps'] ) {
		$i['issues']['gps'] = __( 'Los metadatos llevan las coordenadas de donde se hizo la foto. Quítalas antes de publicarla.', 'tidy-seo' );
	}

	update_post_meta( $id, '_seos_img', $i );
	update_post_meta( $id, '_seos_img_bytes', $i['bytes'] );
	/* Los problemas en texto plano, para poder filtrar con LIKE. */
	update_post_meta( $id, '_seos_img_issues', ' ' . implode( ' ', array_keys( $i['issues'] ) ) . ' ' );
	return $i;
}

/* Al subir una imagen (o regenerar sus tamaños), se analiza. */
add_filter( 'wp_generate_attachment_metadata', function ( $meta, $id ) {
	seos_img_analyze( $id, $meta );
	return $meta;
}, 99, 2 );

/* Al cambiar su alt, desde donde sea, se rehace. */
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $seos_h ) {
	add_action( $seos_h, function ( $mid, $id, $key ) {
		if ( $key === '_wp_attachment_image_alt' ) seos_img_analyze( $id );
	}, 10, 3 );
}
unset( $seos_h );

/* ── Las imágenes de las páginas (de la auditoría) ─────────── */

/* Ruta relativa a uploads («2026/03/foto-300x200.jpg») => ID, con todos
 * los tamaños de cada imagen. Se cachea una hora. */
function seos_img_file_map() {
	$c = get_transient( 'seos_img_map' );
	if ( is_array( $c ) ) return $c;
	global $wpdb;
	$map  = array();
	$rows = $wpdb->get_results(
		"SELECT p.ID, f.meta_value file, m.meta_value meta FROM {$wpdb->posts} p
		 JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file'
		 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_metadata'
		 WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'"
	);
	foreach ( $rows as $r ) {
		$map[ $r->file ] = (int) $r->ID;
		$dir  = dirname( $r->file );
		$meta = maybe_unserialize( $r->meta );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) if ( ! empty( $s['file'] ) ) $map[ $dir . '/' . $s['file'] ] = (int) $r->ID;
		if ( ! empty( $meta['original_image'] ) ) $map[ $dir . '/' . $meta['original_image'] ] = (int) $r->ID;
	}
	set_transient( 'seos_img_map', $map, HOUR_IN_SECONDS );
	return $map;
}
add_action( 'add_attachment', function () { delete_transient( 'seos_img_map' ); } );
add_action( 'delete_attachment', function () { delete_transient( 'seos_img_map' ); } );

/* De una URL de imagen al ID de la biblioteca (0 si es del tema o externa). */
function seos_img_id_from_url( $src ) {
	$base = wp_upload_dir()['baseurl'];
	$src  = set_url_scheme( strtok( (string) $src, '?' ), wp_parse_url( $base, PHP_URL_SCHEME ) );
	if ( strpos( $src, $base . '/' ) !== 0 ) return 0;
	return seos_img_file_map()[ rawurldecode( substr( $src, strlen( $base ) + 1 ) ) ] ?? 0;
}

/* Lo que la auditoría vio en cada página: [ ruta => [ [src, alt, dim], … ] ]
 * y, de cada imagen de la biblioteca, en qué páginas sale. */
function seos_img_pages() {
	static $r = null;
	if ( $r !== null ) return $r;
	$r = array( 'paginas' => array(), 'uso' => array(), 'auditado' => false );
	if ( ! function_exists( 'seos_audit_table' ) ) return $r;
	global $wpdb;
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', seos_audit_table() ) ) ) return $r;
	foreach ( $wpdb->get_results( 'SELECT path, data FROM ' . seos_audit_table() . ' WHERE code = 200', ARRAY_A ) as $row ) {
		$f = json_decode( (string) $row['data'], true );
		if ( ! isset( $f['imgs'] ) ) continue;
		$r['auditado'] = true;
		$r['paginas'][ $row['path'] ] = $f['imgs'];
		foreach ( $f['imgs'] as $img ) {
			$id = seos_img_id_from_url( $img['s'] );
			if ( $id ) $r['uso'][ $id ][ $row['path'] ] = 1;
		}
	}
	return $r;
}
