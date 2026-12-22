<?php
/**
 * Módulo «Imagen del blog».
 *
 * Plantillas de imagen para los posts: un fondo (color, imagen o los dos;
 * SVG, PNG, JPG o WebP, sin texto) y encima capas de texto y de imagen que se
 * colocan arrastrándolas. En cada post se cambian los textos y las imágenes
 * (de la biblioteca de recursos) y la imagen final se genera en el navegador
 * (canvas), se guarda en Medios y, si se quiere, queda como imagen destacada.
 *
 * DÓNDE VIVE CADA COSA
 *   · Plantillas: opción seos_bimg (sin autoload), un array por id.
 *   · Recursos (ilustraciones, logos, overlays): opción seos_bimg_recursos y
 *     sus archivos en uploads/seo-suite/recursos/.
 *   · Fondos SVG: uploads/seo-suite/plantillas/. Los PNG, JPG y WebP de fondo
 *     van a la biblioteca de medios. Todo SVG se limpia al subirlo (sin
 *     scripts, eventos ni enlaces externos).
 *   · Textos e imágenes de cada post: meta _seos_bimg (plantilla y valores).
 *   · Tipografías: las @font-face del tema activo, leídas de sus CSS.
 *
 * El dibujo es el mismo en el editor, en la caja del post y al exportar
 * (assets/render.js), así que lo que se ve es lo que se guarda.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_BIMG_URL', SEOS_URL . 'modules/blog-image/' );

if ( is_admin() ) require_once __DIR__ . '/admin.php';

/* ── Plantillas ─────────────────────────────────────────────── */

function seos_bimg_plantillas() {
	$o = get_option( 'seos_bimg', array() );
	return is_array( $o ) && ! empty( $o['plantillas'] ) && is_array( $o['plantillas'] ) ? $o['plantillas'] : array();
}

function seos_bimg_plantilla( $id ) {
	$p = seos_bimg_plantillas();
	return isset( $p[ $id ] ) ? $p[ $id ] : null;
}

function seos_bimg_guardar_plantillas( $plantillas ) {
	update_option( 'seos_bimg', array( 'plantillas' => $plantillas ), false );
}

/* Una capa con todos sus valores por defecto. Las de imagen usan x, y, ancho,
 * alto, recurso, ajuste, opacidad, sombra y radio; las de texto, el resto. */
function seos_bimg_capa_base() {
	return array(
		'id'          => '',
		'tipo'        => 'texto',    // texto | imagen
		'nombre'      => '',
		'origen'      => 'manual',   // titulo | manual | fijo (imagen: manual = se elige en cada post)
		'texto'       => '',         // fijo: el texto; manual: el valor por defecto
		'recurso'     => '',         // imagen: id del recurso (el fijo o el de por defecto)
		'alto'        => 300,        // imagen
		'ajuste'      => 'contain',  // imagen: contain | cover | stretch
		'opacidad'    => 1.0,        // imagen
		'sombra'      => false,      // imagen
		'radio'       => 0,          // imagen: esquinas redondeadas
		'placa'       => '',         // imagen: color de una placa detrás ('' = sin placa)
		'relleno'     => 0,          // imagen: margen entre la placa y la imagen
		'x'           => 60,
		'y'           => 60,
		'ancho'       => 600,
		'ancla'       => 'arriba',   // arriba | centro | abajo (respecto a y)
		'tras'        => '',         // id de la capa que va encima: se coloca debajo de ella
		'separacion'  => 20,
		'alin'        => 'left',
		'familia'     => 'Arial',
		'peso'        => 400,
		'tam'         => 48,
		'tam_min'     => 28,
		'lineas_max'  => 3,
		'interlineado'=> 1.15,
		'espaciado'   => 0.0,        // letter-spacing en px
		'mayus'       => false,
		'equilibrar'  => true,
		'color'       => '#ffffff',
		'color_resalt'=> '#a78bfa',
	);
}

/* Limpia una plantilla que llega del editor (JSON): solo los campos que
 * existen, con su tipo y dentro de límites razonables. */
function seos_bimg_limpiar_plantilla( $p ) {
	$p   = is_array( $p ) ? $p : array();
	$out = array(
		'id'         => sanitize_key( $p['id'] ?? '' ),
		'nombre'     => sanitize_text_field( $p['nombre'] ?? '' ),
		'ancho'      => max( 100, min( 4000, (int) ( $p['ancho'] ?? 1200 ) ) ),
		'alto'       => max( 100, min( 4000, (int) ( $p['alto'] ?? 630 ) ) ),
		'fondo_url'  => esc_url_raw( $p['fondo_url'] ?? '' ),
		'fondo_id'   => (int) ( $p['fondo_id'] ?? 0 ),
		'fondo_tipo' => in_array( $p['fondo_tipo'] ?? '', array( 'svg', 'imagen' ), true ) ? $p['fondo_tipo'] : '',
		'fondo_color'=> sanitize_hex_color( $p['fondo_color'] ?? '' ) ?: '', // '' = transparente
		'formato'    => in_array( $p['formato'] ?? '', array( 'webp', 'jpeg', 'png' ), true ) ? $p['formato'] : 'webp',
		'capas'      => array(),
	);
	if ( $out['nombre'] === '' ) $out['nombre'] = __( 'Plantilla sin nombre', 'tidy-seo' );

	$base = seos_bimg_capa_base();
	$ids  = array();
	foreach ( array_slice( (array) ( $p['capas'] ?? array() ), 0, 20 ) as $c ) {
		if ( ! is_array( $c ) ) continue;
		$l = array();
		foreach ( $base as $k => $def ) {
			$v = $c[ $k ] ?? $def;
			if ( is_bool( $def ) )      $l[ $k ] = ! empty( $v ) && $v !== 'false';
			elseif ( is_int( $def ) )   $l[ $k ] = (int) $v;
			elseif ( is_float( $def ) ) $l[ $k ] = (float) $v;
			else                        $l[ $k ] = sanitize_textarea_field( (string) $v );
		}
		$l['id']           = sanitize_key( $l['id'] ) ?: 'c' . wp_rand( 1000, 9999 );
		$l['tipo']         = $l['tipo'] === 'imagen' ? 'imagen' : 'texto';
		$l['origen']       = in_array( $l['origen'], $l['tipo'] === 'imagen' ? array( 'manual', 'fijo' ) : array( 'titulo', 'manual', 'fijo' ), true ) ? $l['origen'] : 'manual';
		$l['recurso']      = sanitize_key( $l['recurso'] );
		$l['alto']         = max( 10, min( $out['alto'] * 2, $l['alto'] ) );
		$l['ajuste']       = in_array( $l['ajuste'], array( 'contain', 'cover', 'stretch' ), true ) ? $l['ajuste'] : 'contain';
		$l['opacidad']     = max( 0, min( 1, $l['opacidad'] ) );
		$l['radio']        = max( 0, min( 500, $l['radio'] ) );
		$l['placa']        = sanitize_hex_color( $l['placa'] ) ?: '';
		$l['relleno']      = max( 0, min( 300, $l['relleno'] ) );
		$l['ancla']        = in_array( $l['ancla'], array( 'arriba', 'centro', 'abajo' ), true ) ? $l['ancla'] : 'arriba';
		$l['alin']         = in_array( $l['alin'], array( 'left', 'center', 'right' ), true ) ? $l['alin'] : 'left';
		$l['peso']         = max( 100, min( 900, (int) round( $l['peso'] / 100 ) * 100 ) );
		$l['tam']          = max( 6, min( 400, $l['tam'] ) );
		$l['tam_min']      = max( 6, min( $l['tam'], $l['tam_min'] ) );
		$l['lineas_max']   = max( 1, min( 12, $l['lineas_max'] ) );
		$l['interlineado'] = max( 0.7, min( 3, $l['interlineado'] ) );
		$l['espaciado']    = max( -10, min( 40, $l['espaciado'] ) );
		$l['ancho']        = max( 10, min( $out['ancho'] * 2, $l['ancho'] ) );
		$l['color']        = sanitize_hex_color( $l['color'] ) ?: '#ffffff';
		$l['color_resalt'] = sanitize_hex_color( $l['color_resalt'] ) ?: $l['color'];
		$l['familia']      = preg_replace( '/[^\p{L}\p{N} _-]/u', '', $l['familia'] ) ?: 'Arial';
		$l['nombre']       = sanitize_text_field( $l['nombre'] ) ?: ( $l['tipo'] === 'imagen' ? __( 'Imagen', 'tidy-seo' ) : __( 'Texto', 'tidy-seo' ) );
		if ( $l['tipo'] === 'imagen' ) $l['tras'] = ''; // las imágenes se colocan con x e y
		$ids[]             = $l['id'];
		$out['capas'][]    = $l;
	}
	/* «Va debajo de»: solo hacia una capa anterior, para que no haya ciclos. */
	foreach ( $out['capas'] as $i => &$l ) {
		$antes = array_slice( $ids, 0, $i );
		if ( ! in_array( $l['tras'], $antes, true ) ) $l['tras'] = '';
	}
	unset( $l );
	return $out;
}

/* ── Recursos (ilustraciones, logos, overlays) ─────────────── */

function seos_bimg_recursos() {
	$r = get_option( 'seos_bimg_recursos', array() );
	return is_array( $r ) ? $r : array();
}

/* Los recursos para el navegador: la URL lleva la fecha del archivo (?v=), para
 * que al sustituir un archivo no se siga viendo el de la caché. */
function seos_bimg_recursos_js() {
	$d   = seos_bimg_dir_recursos();
	$out = array();
	foreach ( seos_bimg_recursos() as $r ) {
		$f = $d['dir'] . basename( (string) ( $r['archivo'] ?? '' ) );
		if ( is_file( $f ) ) $r['url'] = add_query_arg( 'v', filemtime( $f ), $r['url'] );
		$out[] = $r;
	}
	return $out;
}

function seos_bimg_guardar_recursos( $recursos ) {
	update_option( 'seos_bimg_recursos', $recursos, false );
}

/* Carpeta de los recursos dentro de uploads. */
function seos_bimg_dir_recursos() {
	$u = wp_upload_dir();
	return array( 'dir' => trailingslashit( $u['basedir'] ) . 'seo-suite/recursos/', 'url' => trailingslashit( $u['baseurl'] ) . 'seo-suite/recursos/' );
}

/* Añade un recurso desde un archivo (subido o local). SVG: se limpia. PNG,
 * JPG, WebP o GIF: se comprueba que de verdad es una imagen y la extensión se
 * pone según su tipo real. Devuelve el recurso o WP_Error. */
function seos_bimg_anadir_recurso( $ruta, $nombre_original, $nombre = '' ) {
	$d = seos_bimg_dir_recursos();
	if ( ! wp_mkdir_p( $d['dir'] ) ) return new WP_Error( 'dir', __( 'No se puede escribir en la carpeta de uploads.', 'tidy-seo' ) );
	$base = sanitize_file_name( pathinfo( (string) $nombre_original, PATHINFO_FILENAME ) ) ?: 'recurso';
	$ext  = strtolower( pathinfo( (string) $nombre_original, PATHINFO_EXTENSION ) );

	if ( $ext === 'svg' ) {
		$svg = seos_bimg_limpiar_svg( (string) file_get_contents( $ruta ) );
		if ( $svg === '' ) return new WP_Error( 'svg', __( 'El SVG no es válido.', 'tidy-seo' ) );
		$archivo = wp_unique_filename( $d['dir'], $base . '.svg' );
		file_put_contents( $d['dir'] . $archivo, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg );
		list( $w, $h ) = seos_bimg_medidas_svg( $svg );
		if ( $nombre === '' && preg_match( '#<title>([^<]+)</title>#', $svg, $t ) ) $nombre = html_entity_decode( $t[1], ENT_QUOTES, 'UTF-8' );
	} else {
		$info = @getimagesize( $ruta );
		$exts = array( 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif' );
		if ( ! $info || empty( $exts[ $info['mime'] ] ) ) return new WP_Error( 'tipo', __( 'Usa SVG, PNG, JPG, WebP o GIF.', 'tidy-seo' ) );
		$archivo = wp_unique_filename( $d['dir'], $base . '.' . $exts[ $info['mime'] ] );
		if ( ! @copy( $ruta, $d['dir'] . $archivo ) ) return new WP_Error( 'copia', __( 'No se ha podido guardar el archivo.', 'tidy-seo' ) );
		$w = (int) $info[0];
		$h = (int) $info[1];
	}
	$id = 'r' . strtolower( wp_generate_password( 8, false ) );
	$r  = array(
		'id'     => $id,
		'nombre' => sanitize_text_field( $nombre !== '' ? $nombre : ucfirst( str_replace( array( '-', '_' ), ' ', $base ) ) ),
		'url'    => $d['url'] . $archivo,
		'archivo'=> $archivo,
		'ancho'  => (int) $w,
		'alto'   => (int) $h,
	);
	$todos        = seos_bimg_recursos();
	$todos[ $id ] = $r;
	seos_bimg_guardar_recursos( $todos );
	return $r;
}

/* ── Exportar e importar plantillas ────────────────────────── */

/* Una plantilla como paquete para llevarla a otra web: la plantilla, su fondo
 * (el archivo dentro, si es de esta web) y los recursos que usan sus capas. */
function seos_bimg_exportar( $id ) {
	$p = seos_bimg_plantilla( $id );
	if ( ! $p ) return null;
	$u   = wp_upload_dir();
	$out = array( 'seo_suite_plantilla' => 1, 'version' => SEOS_VERSION, 'plantilla' => $p, 'fondo' => null, 'recursos' => array() );

	/* Fondo: la ruta local a partir de la URL (solo si está en uploads). */
	if ( $p['fondo_url'] && strpos( $p['fondo_url'], $u['baseurl'] ) === 0 ) {
		$ruta = $u['basedir'] . substr( strtok( $p['fondo_url'], '?' ), strlen( $u['baseurl'] ) );
		if ( is_file( $ruta ) ) {
			$out['fondo'] = array( 'nombre' => basename( $ruta ), 'base64' => base64_encode( file_get_contents( $ruta ) ) );
		}
	}
	$todos = seos_bimg_recursos();
	$d     = seos_bimg_dir_recursos();
	foreach ( $p['capas'] as $c ) {
		if ( ( $c['tipo'] ?? '' ) !== 'imagen' || empty( $c['recurso'] ) || isset( $out['recursos'][ $c['recurso'] ] ) || empty( $todos[ $c['recurso'] ] ) ) continue;
		$r    = $todos[ $c['recurso'] ];
		$ruta = $d['dir'] . basename( $r['archivo'] );
		if ( ! is_file( $ruta ) ) continue;
		$out['recursos'][ $r['id'] ] = array( 'nombre' => $r['nombre'], 'archivo' => basename( $r['archivo'] ), 'base64' => base64_encode( file_get_contents( $ruta ) ) );
	}
	return $out;
}

/* Importa un paquete: el fondo se guarda de nuevo (SVG limpio o imagen
 * comprobada), los recursos se reutilizan si ya hay uno con el mismo nombre y
 * si no se añaden, y la plantilla queda con un id nuevo. Devuelve la
 * plantilla o WP_Error. */
function seos_bimg_importar( $paquete ) {
	if ( ! is_array( $paquete ) || empty( $paquete['seo_suite_plantilla'] ) || empty( $paquete['plantilla'] ) ) {
		return new WP_Error( 'formato', __( 'El archivo no es una plantilla de SEO Suite.', 'tidy-seo' ) );
	}
	$p   = seos_bimg_limpiar_plantilla( $paquete['plantilla'] );
	$tmp = wp_tempnam( 'seos-bimg' );

	/* Recursos: por nombre si ya existen; si no, se añaden. */
	$por_nombre = wp_list_pluck( seos_bimg_recursos(), 'id', 'nombre' );
	$mapa       = array();
	foreach ( (array) ( $paquete['recursos'] ?? array() ) as $id_viejo => $r ) {
		$nombre = sanitize_text_field( $r['nombre'] ?? '' );
		if ( $nombre !== '' && isset( $por_nombre[ $nombre ] ) ) { $mapa[ $id_viejo ] = $por_nombre[ $nombre ]; continue; }
		$datos = base64_decode( (string) ( $r['base64'] ?? '' ), true );
		if ( ! $datos ) continue;
		file_put_contents( $tmp, $datos );
		$nuevo = seos_bimg_anadir_recurso( $tmp, (string) ( $r['archivo'] ?? 'recurso.svg' ), $nombre );
		if ( ! is_wp_error( $nuevo ) ) $mapa[ $id_viejo ] = $nuevo['id'];
	}
	foreach ( $p['capas'] as &$c ) {
		if ( $c['tipo'] === 'imagen' ) $c['recurso'] = $mapa[ $c['recurso'] ] ?? '';
	}
	unset( $c );

	/* Fondo. */
	$p['fondo_url'] = '';
	$p['fondo_id']  = 0;
	if ( ! empty( $paquete['fondo']['base64'] ) && ( $datos = base64_decode( (string) $paquete['fondo']['base64'], true ) ) ) {
		$d      = seos_bimg_dir();
		wp_mkdir_p( $d['dir'] );
		$nombre = sanitize_file_name( (string) ( $paquete['fondo']['nombre'] ?? 'fondo' ) );
		if ( strtolower( pathinfo( $nombre, PATHINFO_EXTENSION ) ) === 'svg' ) {
			$svg = seos_bimg_limpiar_svg( $datos );
			if ( $svg !== '' ) {
				$archivo = wp_unique_filename( $d['dir'], $nombre );
				file_put_contents( $d['dir'] . $archivo, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg );
				$p['fondo_url']  = $d['url'] . $archivo;
				$p['fondo_tipo'] = 'svg';
			}
		} else {
			file_put_contents( $tmp, $datos );
			$info = @getimagesize( $tmp );
			$exts = array( 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp' );
			if ( $info && ! empty( $exts[ $info['mime'] ] ) ) {
				$archivo = wp_unique_filename( $d['dir'], pathinfo( $nombre, PATHINFO_FILENAME ) . '.' . $exts[ $info['mime'] ] );
				copy( $tmp, $d['dir'] . $archivo );
				$p['fondo_url']  = $d['url'] . $archivo;
				$p['fondo_tipo'] = 'imagen';
			}
		}
	}
	@unlink( $tmp );

	$p['id'] = 'p' . strtolower( wp_generate_password( 8, false ) );
	$todas   = seos_bimg_plantillas();
	$todas[ $p['id'] ] = $p;
	seos_bimg_guardar_plantillas( $todas );
	return $p;
}

/* ── Tipografías del tema ───────────────────────────────────── */

/* Las @font-face de los CSS del tema activo (y de su padre): familia, archivo,
 * pesos y unicode-range, para cargarlas con FontFace en el navegador. Se
 * guardan en caché hasta que cambia el tema o alguno de sus CSS. */
function seos_bimg_fuentes() {
	$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
	$css  = array();
	foreach ( $dirs as $dir ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( count( $css ) > 80 ) break;
			$ruta = str_replace( '\\', '/', $f->getPathname() );
			if ( strtolower( $f->getExtension() ) !== 'css' || $f->getSize() > 400000 || strpos( $ruta, '/node_modules/' ) !== false ) continue;
			$css[ $ruta ] = $f->getMTime();
		}
	}
	$clave = 'seos_bimg_fuentes_' . md5( SEOS_VERSION . wp_json_encode( $css ) );
	$hay   = get_transient( $clave );
	if ( is_array( $hay ) ) return $hay;

	$fuentes = array();
	$base_dir = str_replace( '\\', '/', WP_CONTENT_DIR );
	foreach ( array_keys( $css ) as $ruta ) {
		$txt = (string) file_get_contents( $ruta );
		if ( stripos( $txt, '@font-face' ) === false ) continue;
		preg_match_all( '/@font-face\s*\{([^}]*)\}/i', $txt, $bloques );
		foreach ( $bloques[1] as $b ) {
			if ( ! preg_match( '/font-family\s*:\s*[\'"]?([^;\'"]+)[\'"]?\s*;/i', $b, $fam ) ) continue;
			if ( ! preg_match_all( '/url\(\s*[\'"]?([^\'")]+\.(?:woff2|woff|ttf|otf))[\'"]?\s*\)/i', $b, $urls ) ) continue;
			$familia = trim( $fam[1] );
			if ( preg_match( '/awesome|icon|dashicons|glyph/i', $familia ) ) continue; // de iconos: no sirven para texto
			$peso    = preg_match( '/font-weight\s*:\s*([0-9]+(?:\s+[0-9]+)?)/i', $b, $w ) ? trim( $w[1] ) : '400';
			$estilo  = preg_match( '/font-style\s*:\s*(\w+)/i', $b, $s ) ? strtolower( $s[1] ) : 'normal';
			$rango   = preg_match( '/unicode-range\s*:\s*([^;]+);/i', $b, $u ) ? trim( $u[1] ) : '';
			/* Archivo del CSS → URL pública (las rutas relativas se resuelven
			 * desde la carpeta del propio CSS). */
			$url = $urls[1][0];
			if ( ! preg_match( '#^(https?:)?//#i', $url ) ) {
				/* Sin realpath(): si el tema es un enlace (junction o symlink),
				 * realpath lo resolvería fuera de wp-content. */
				$abs = seos_bimg_normalizar_ruta( dirname( $ruta ) . '/' . $url );
				if ( ! file_exists( $abs ) || strpos( $abs, $base_dir ) !== 0 ) continue;
				$url = content_url( substr( $abs, strlen( $base_dir ) ) );
			}
			if ( $estilo !== 'normal' ) continue; // la cursiva no hace falta para imágenes
			$fuentes[ $familia ]['familia']   = $familia;
			$fuentes[ $familia ]['archivos'][] = array( 'url' => $url, 'peso' => $peso, 'rango' => $rango );
		}
	}
	$fuentes = array_values( $fuentes );
	set_transient( $clave, $fuentes, WEEK_IN_SECONDS );
	return $fuentes;
}

/* Resuelve «.» y «..» de una ruta sin seguir enlaces. */
function seos_bimg_normalizar_ruta( $ruta ) {
	$ruta  = str_replace( '\\', '/', $ruta );
	$sal   = array();
	foreach ( explode( '/', $ruta ) as $i => $parte ) {
		if ( $parte === '..' ) { array_pop( $sal ); continue; }
		if ( $parte === '.' || ( $parte === '' && $i > 0 ) ) continue;
		$sal[] = $parte;
	}
	return implode( '/', $sal );
}

/* ── SVG: limpieza ─────────────────────────────────────────── */

/* Deja solo dibujo: elementos y atributos de una lista blanca, sin scripts,
 * sin eventos (on…), sin foreignObject y sin enlaces que no sean internos
 * (#id) o imágenes incrustadas (data:image). Devuelve el SVG o '' si no es
 * un SVG válido. */
function seos_bimg_limpiar_svg( $svg ) {
	if ( ! class_exists( 'DOMDocument' ) || stripos( $svg, '<svg' ) === false ) return '';
	$svg = preg_replace( '/<!DOCTYPE[^>]*>/i', '', $svg ); // sin DTD: evita entidades externas
	$doc = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$ok   = $doc->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( ! $ok || ! $doc->documentElement || strtolower( $doc->documentElement->localName ) !== 'svg' ) return '';

	$elementos = array_flip( array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'style',
		'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textpath', 'image',
		'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker',
		'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'fedropshadow', 'feflood',
		'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset', 'fefunca', 'fefuncr', 'fefuncg', 'fefuncb', 'feturbulence',
	) );
	$quitar = array();
	$xp     = new DOMXPath( $doc );
	foreach ( $xp->query( '//*' ) as $el ) {
		if ( ! isset( $elementos[ strtolower( $el->localName ) ] ) ) { $quitar[] = $el; continue; }
		foreach ( iterator_to_array( $el->attributes ) as $at ) {
			$n = strtolower( $at->localName );
			$v = trim( $at->value );
			if ( strpos( $n, 'on' ) === 0 ) { $el->removeAttributeNode( $at ); continue; }
			if ( $n === 'href' && $v !== '' && $v[0] !== '#' && stripos( $v, 'data:image/' ) !== 0 ) { $el->removeAttributeNode( $at ); continue; }
			if ( preg_match( '/javascript:|expression\s*\(|url\(\s*[\'"]?(?!#|data:image\/)/i', $v ) ) $el->removeAttributeNode( $at );
		}
		if ( strtolower( $el->localName ) === 'style' ) {
			$el->textContent = preg_replace( '/@import[^;]*;|url\(\s*[\'"]?(?!#|data:)[^)]*\)/i', '', $el->textContent );
		}
	}
	foreach ( $quitar as $el ) if ( $el->parentNode ) $el->parentNode->removeChild( $el );
	return $doc->saveXML( $doc->documentElement );
}

/* Ancho y alto de un SVG (atributos o viewBox), para proponer las
 * dimensiones de la plantilla. */
function seos_bimg_medidas_svg( $svg ) {
	$w = $h = 0;
	if ( preg_match( '/<svg[^>]*\sviewBox=["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $svg, $m ) ) {
		$w = (float) $m[1]; $h = (float) $m[2];
	}
	if ( preg_match( '/<svg[^>]*\swidth=["\']([\d.]+)(px)?["\']/i', $svg, $m ) )  $w = (float) $m[1];
	if ( preg_match( '/<svg[^>]*\sheight=["\']([\d.]+)(px)?["\']/i', $svg, $m ) ) $h = (float) $m[1];
	return array( (int) round( $w ), (int) round( $h ) );
}

/* Carpeta de los fondos SVG dentro de uploads. */
function seos_bimg_dir() {
	$u = wp_upload_dir();
	return array( 'dir' => trailingslashit( $u['basedir'] ) . 'seo-suite/plantillas/', 'url' => trailingslashit( $u['baseurl'] ) . 'seo-suite/plantillas/' );
}

/* Tipos de contenido que muestran la caja: los públicos con imagen destacada. */
function seos_bimg_tipos() {
	$tipos = array();
	foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
		if ( $pt !== 'attachment' && post_type_supports( $pt, 'thumbnail' ) ) $tipos[] = $pt;
	}
	return apply_filters( 'seos/bimg/tipos', $tipos );
}
