<?php
/**
 * Módulo «Schema».
 *
 * QUÉ HACE
 * Lee cada página ya generada, como la ve Google, y saca sus bloques
 * <script type="application/ld+json">, los imprima quien los imprima (el
 * tema, otro plugin…). Los valida y los enseña. Cada bloque se puede
 * editar, desactivar o devolver al original, y se pueden añadir bloques
 * nuevos. El tema no se toca: la suite guarda tu versión y la pone en
 * lugar de la suya al servir la página.
 *
 * CÓMO RECONOCE UN BLOQUE
 * Por su firma: los @type que lleva (los de su @graph, si lo tiene) y el
 * orden entre los bloques con esa misma firma. «FAQPage#1» es el primer
 * bloque FAQPage de la página. Si el tema cambia el contenido de un bloque
 * editado, tu versión se sigue aplicando, pero el panel avisa de que el
 * original ha cambiado desde que lo editaste.
 *
 * CUÁNTO CUESTA
 * En las páginas sin cambios, nada: una opción autocargada dice qué rutas
 * tienen alguno. Solo en esas se captura la salida para sustituir bloques.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_SCHEMA_TABLE', 'seos_schema' );
define( 'SEOS_SCHEMA_URL',   SEOS_URL . 'modules/schema/' );

require_once __DIR__ . '/global.php';
if ( is_admin() ) {
	require_once __DIR__ . '/scan.php';
	require_once __DIR__ . '/admin.php';
}

function seos_schema_table() {
	global $wpdb;
	return $wpdb->prefix . SEOS_SCHEMA_TABLE;
}

function seos_schema_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = seos_schema_table();
	dbDelta( "CREATE TABLE {$t} (
		id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		path          VARCHAR(500) NOT NULL,
		path_hash     CHAR(32) NOT NULL,
		block_key     VARCHAR(191) NOT NULL,
		action        VARCHAR(10) NOT NULL DEFAULT 'replace',
		json          LONGTEXT NULL,
		original_hash CHAR(32) NOT NULL DEFAULT '',
		scope         VARCHAR(100) NOT NULL DEFAULT '',
		user_id       BIGINT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY bloque (path_hash, block_key)
	) {$wpdb->get_charset_collate()};" );
}

/* ── Rutas ─────────────────────────────────────────────────── */

/* La ruta con la que se guarda: relativa a la portada, sin query y sin
 * barra final. Así sirve igual en producción que en local o en staging. */
function seos_schema_path( $url ) {
	$p    = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( $home !== '' && strpos( $p, $home ) === 0 ) $p = substr( $p, strlen( $home ) );
	$p = '/' . trim( $p, '/' );
	return $p;
}

function seos_schema_url( $path ) {
	return $path === '/' ? home_url( '/' ) : home_url( user_trailingslashit( $path ) );
}

/* ── Cambios guardados ─────────────────────────────────────── */

/* path_hash => 1 de las rutas con algún cambio. Autocargada: es lo único
 * que se consulta en cada visita. */
function seos_schema_paths() {
	return (array) get_option( 'seos_schema_paths', array() );
}

function seos_schema_refresh_paths() {
	global $wpdb;
	$hashes = $wpdb->get_col( 'SELECT DISTINCT path_hash FROM ' . seos_schema_table() );
	update_option( 'seos_schema_paths', array_fill_keys( $hashes, 1 ), true );
}

/* block_key => fila, en el orden en que se guardaron. */
function seos_schema_edits( $path ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . seos_schema_table() . ' WHERE path_hash = %s ORDER BY id', md5( $path ) ), ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $r ) $out[ $r['block_key'] ] = $r;
	return $out;
}

function seos_schema_save_edit( $path, $key, $action, $json, $original_hash, $scope = '' ) {
	global $wpdb;
	$t   = seos_schema_table();
	$row = array(
		'path'          => $path,
		'path_hash'     => md5( $path ),
		'block_key'     => $key,
		'action'        => $action,
		'json'          => $json,
		'original_hash' => (string) $original_hash,
		'scope'         => (string) $scope,
		'user_id'       => get_current_user_id(),
		'updated_at'    => current_time( 'mysql', true ),
	);
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE path_hash = %s AND block_key = %s", md5( $path ), $key ) );
	if ( $id ) $wpdb->update( $t, $row, array( 'id' => $id ) );
	else       $wpdb->insert( $t, $row );
	seos_schema_refresh_paths();
}

function seos_schema_delete_edit( $path, $key ) {
	global $wpdb;
	$wpdb->delete( seos_schema_table(), array( 'path_hash' => md5( $path ), 'block_key' => $key ) );
	seos_schema_refresh_paths();
}

/* ── Bloques ───────────────────────────────────────────────── */

/* Los bloques JSON-LD de un HTML, en orden. Para cada uno: la etiqueta
 * entera y dónde empieza (para sustituirla), el texto, los datos, la firma
 * y la clave. */
function seos_schema_extract( $html ) {
	$blocks = array();
	if ( ! preg_match_all( '#<script\b[^>]*\btype\s*=\s*(["\']?)application/ld\+json\1[^>]*>(.*?)</script\s*>#is', (string) $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return $blocks;
	}
	$seen = array();
	foreach ( $m as $x ) {
		$raw  = seos_schema_clean_raw( $x[2][0] );
		$data = json_decode( $raw, true );
		$data = is_array( $data ) ? $data : null;
		$sig  = seos_schema_signature( $data );
		$seen[ $sig ] = ( $seen[ $sig ] ?? 0 ) + 1;
		$blocks[] = array(
			'tag'   => $x[0][0],
			'start' => $x[0][1],
			'raw'   => $raw,
			'data'  => $data,
			'sig'   => $sig,
			'key'   => $sig . '#' . $seen[ $sig ],
		);
	}
	return $blocks;
}

/* Hay temas que envuelven el JSON en <!-- --> o en CDATA. */
function seos_schema_clean_raw( $raw ) {
	$raw = trim( (string) $raw );
	$raw = preg_replace( '#^(?:<!--|//\s*<!\[CDATA\[|/\*\s*<!\[CDATA\[\s*\*/)\s*#', '', $raw );
	$raw = preg_replace( '#\s*(?:-->|//\s*\]\]>|/\*\s*\]\]>\s*\*/)$#', '', $raw );
	return trim( $raw );
}

/* Los nodos de primer nivel: los del @graph, los de una lista o el propio
 * objeto. */
function seos_schema_top_nodes( $data ) {
	if ( ! is_array( $data ) ) return array();
	if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) return array_values( array_filter( $data['@graph'], 'is_array' ) );
	if ( wp_is_numeric_array( $data ) ) return array_values( array_filter( $data, 'is_array' ) );
	return array( $data );
}

function seos_schema_type_str( $node ) {
	$t = $node['@type'] ?? '';
	if ( is_array( $t ) ) $t = implode( '+', array_map( 'strval', $t ) );
	return (string) $t;
}

function seos_schema_types( $data ) {
	$types = array();
	foreach ( seos_schema_top_nodes( $data ) as $n ) {
		$t = seos_schema_type_str( $n );
		if ( $t !== '' ) $types[] = $t;
	}
	return array_values( array_unique( $types ) );
}

function seos_schema_signature( $data ) {
	if ( ! is_array( $data ) ) return 'json-invalido';
	$types = seos_schema_types( $data );
	sort( $types );
	$sig = $types ? implode( ',', $types ) : 'sin-tipo';
	if ( isset( $data['@graph'] ) ) $sig = 'graph:' . $sig;
	return substr( $sig, 0, 170 );
}

/* Huella del contenido, para saber si el tema ha cambiado un bloque desde
 * que se editó. Se normaliza para que el formato no cuente. */
function seos_schema_hash( $block ) {
	return md5( is_array( $block['data'] ) ? wp_json_encode( $block['data'] ) : $block['raw'] );
}

/* El JSON tal como lo escribió quien edita, listo para ir dentro de un
 * <script>. Fuera de las cadenas, un JSON válido no puede llevar < ni >, y
 * dentro de una cadena su escape unicode (barra, u, 003c) vale lo mismo:
 * así no hay forma de cerrar la etiqueta. Entre comillas dobles, PHP deja
 * esa barra tal cual (solo interpreta la forma con llaves). */
function seos_schema_script_tag( $json, $marca = '1' ) {
	return '<script type="application/ld+json" data-seos-schema="' . esc_attr( $marca ) . '">'
		. str_replace( array( '<', '>' ), array( "\u003c", "\u003e" ), trim( (string) $json ) )
		. '</script>';
}

/* ── Al servir la página ───────────────────────────────────── */

/* Modo «original»: el escáner pide la página con un token para ver lo que
 * imprime el tema, sin los cambios de la suite y sin caché. */
function seos_schema_original_mode() {
	static $on = null;
	if ( $on !== null ) return $on;
	$t = isset( $_GET['seos_schema_original'] ) ? (string) wp_unslash( $_GET['seos_schema_original'] ) : '';
	$k = (string) get_transient( 'seos_schema_token' );
	return $on = ( $t !== '' && $k !== '' && hash_equals( $k, $t ) );
}

add_action( 'template_redirect', 'seos_schema_front', 99 );
function seos_schema_front() {
	if ( seos_schema_original_mode() ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		return;
	}
	if ( is_feed() || is_robots() || is_trackback() || is_embed() ) return;
	$paths = seos_schema_paths();
	if ( ! $paths ) return;
	$path    = seos_schema_path( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) );
	$propias = ! empty( $paths[ md5( $path ) ] ) ? seos_schema_edits( $path ) : array();

	/* Lo global: cambios a bloques del tema (por huella) y bloques creados
	 * aquí cuyo alcance incluye esta página, con sus variables ya puestas. */
	$por_huella = seos_schema_global_edits();
	$nuevos     = array();
	$vars       = null;
	foreach ( seos_schema_global_adds() as $k => $e ) {
		if ( ! seos_schema_scope_now( $e['scope'] ) ) continue;
		$vars = $vars ?? seos_schema_vars_now();
		$nuevos[ $k ] = seos_schema_fill_vars( (string) $e['json'], $vars );
	}
	if ( ! $propias && ! $por_huella && ! $nuevos ) return;
	ob_start( function ( $html ) use ( $propias, $por_huella, $nuevos ) {
		return seos_schema_apply( $html, $propias, $por_huella, $nuevos );
	} );
}

/* Cambia en el HTML los bloques editados o desactivados y añade los nuevos
 * al final del <head>. Un cambio de esta página gana a uno global. Lo que
 * se sustituye lleva la huella del original (y lo que se quita deja un
 * comentario con ella): así la auditoría sigue sabiendo qué bloque era. */
function seos_schema_apply( $html, $edits, $por_huella = array(), $nuevos = array() ) {
	if ( stripos( $html, '</head>' ) === false ) return $html; // no es una página
	$blocks = seos_schema_extract( $html );
	for ( $i = count( $blocks ) - 1; $i >= 0; $i-- ) {
		$b = $blocks[ $i ];
		$e = $edits[ $b['key'] ] ?? null;
		if ( ! $e && $por_huella ) {
			$h = seos_schema_hash( $b );
			$e = $por_huella[ $h ] ?? null;
		}
		if ( ! $e || $e['action'] === 'add' ) continue;
		$orig = seos_schema_hash( $b );
		$new  = $e['action'] === 'remove' ? '<!--seos-schema-quitado:' . $orig . '-->' : seos_schema_script_tag( $e['json'], $orig );
		$html = substr_replace( $html, $new, $b['start'], strlen( $b['tag'] ) );
	}
	$add = '';
	foreach ( $edits as $k => $e ) {
		if ( $e['action'] === 'add' ) $add .= seos_schema_script_tag( $e['json'], $k ) . "\n";
	}
	foreach ( $nuevos as $k => $json ) $add .= seos_schema_script_tag( $json, 'global:' . $k ) . "\n";
	if ( $add !== '' ) {
		$pos  = stripos( $html, '</head>' );
		$html = substr_replace( $html, $add, $pos, 0 );
	}
	return $html;
}

/* En modo original se marca dónde empieza y acaba el contenido de la
 * entrada: un bloque pegado en el editor no sale de ningún archivo. */
add_filter( 'the_content', function ( $c ) {
	return seos_schema_original_mode() ? '<!--seos:content-->' . $c . '<!--/seos:content-->' : $c;
}, PHP_INT_MAX );

/* En modo original, la plantilla que pinta la página va en una cabecera:
 * ayuda a saber de qué archivo sale cada bloque. */
add_filter( 'template_include', function ( $tpl ) {
	if ( seos_schema_original_mode() && ! headers_sent() ) {
		$rel = str_replace( wp_normalize_path( WP_CONTENT_DIR ), '', wp_normalize_path( (string) $tpl ) );
		header( 'X-SEOS-Template: ' . ltrim( $rel, '/' ) );
	}
	return $tpl;
}, 9999 );
