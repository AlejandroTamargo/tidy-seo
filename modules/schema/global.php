<?php
/**
 * Schema global.
 *
 * DOS COSAS
 *   · Bloques del tema que salen IGUALES en varias páginas (el @graph que
 *     imprime functions.php en toda la web, por ejemplo). Se reconocen por
 *     su huella: cada escaneo, y cada pasada de la auditoría, apunta la de
 *     todos los bloques de cada página. Un cambio global se guarda contra
 *     esa huella y se aplica en cualquier página que imprima ese mismo
 *     bloque. Si el tema lo cambia, la huella ya no coincide y el cambio
 *     deja de aplicarse (y el panel lo dice), en vez de pisar algo que
 *     nadie ha revisado.
 *   · Bloques que crea el propio plugin para toda la web, la portada o un
 *     tipo de contenido. Admiten variables (%url%, %title%…) para lo que
 *     cambia en cada página.
 *
 * Todo va en la misma tabla, con la ruta «*»:
 *   block_key «hash:<huella>»  cambio o desactivación de un bloque del tema
 *   block_key «add:<id>»       bloque creado aquí; su alcance va en scope
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_SCHEMA_GLOBAL', '*' );

/* ── Filas globales ────────────────────────────────────────── */

function seos_schema_global_rows() {
	static $rows = null;
	if ( $rows !== null ) return $rows;
	if ( empty( seos_schema_paths()[ md5( SEOS_SCHEMA_GLOBAL ) ] ) ) return $rows = array();
	return $rows = seos_schema_edits( SEOS_SCHEMA_GLOBAL );
}

/* Cambios globales de bloques del tema: huella => fila. */
function seos_schema_global_edits() {
	$out = array();
	foreach ( seos_schema_global_rows() as $k => $r ) {
		if ( strpos( $k, 'hash:' ) === 0 ) $out[ substr( $k, 5 ) ] = $r;
	}
	return $out;
}

/* Bloques creados en el plugin: block_key => fila. */
function seos_schema_global_adds() {
	return array_filter( seos_schema_global_rows(), function ( $r ) { return $r['action'] === 'add'; } );
}

/* ── Alcance ───────────────────────────────────────────────── */

function seos_schema_scopes() {
	$s = array(
		'all'      => __( 'Todas las páginas', 'tidy-seo' ),
		'front'    => __( 'Solo la portada', 'tidy-seo' ),
		'singular' => __( 'Todas las entradas y páginas (no archivos)', 'tidy-seo' ),
		'archive'  => __( 'Archivos (categorías, etiquetas, blog…)', 'tidy-seo' ),
	);
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt => $o ) {
		if ( $pt === 'attachment' ) continue;
		$s[ 'pt:' . $pt ] = sprintf( __( 'Solo: %s', 'tidy-seo' ), $o->labels->name );
	}
	return $s;
}

/* ¿Vale el alcance para la petición actual? (al servir la página) */
function seos_schema_scope_now( $scope ) {
	if ( $scope === '' || $scope === 'all' ) return true;
	if ( $scope === 'front' ) return is_front_page();
	if ( $scope === 'singular' ) return is_singular();
	if ( $scope === 'archive' ) return is_archive() || is_home();
	if ( strpos( $scope, 'pt:' ) === 0 ) return is_singular( substr( $scope, 3 ) );
	return false;
}

/* Lo mismo, pero para una ruta vista desde el admin (para el panel). */
function seos_schema_scope_path( $scope, $path ) {
	if ( $scope === '' || $scope === 'all' ) return true;
	if ( $scope === 'front' ) return $path === '/';
	$id = $path === '/' ? (int) get_option( 'page_on_front' ) : url_to_postid( seos_schema_url( $path ) );
	if ( $scope === 'singular' ) return (bool) $id;
	if ( $scope === 'archive' ) return ! $id && $path !== '/';
	if ( strpos( $scope, 'pt:' ) === 0 ) return $id && get_post_type( $id ) === substr( $scope, 3 );
	return false;
}

/* ── Variables ─────────────────────────────────────────────── */

function seos_schema_var_names() {
	return array(
		'%url%'      => __( 'la URL de la página (su canonical)', 'tidy-seo' ),
		'%title%'    => __( 'el título SEO de la página', 'tidy-seo' ),
		'%desc%'     => __( 'la meta description de la página', 'tidy-seo' ),
		'%sitename%' => __( 'el nombre de la web', 'tidy-seo' ),
		'%home%'     => __( 'la URL de la portada', 'tidy-seo' ),
		'%lang%'     => __( 'el idioma de la web (es-ES…)', 'tidy-seo' ),
	);
}

/* Valores para la petición actual. */
function seos_schema_vars_now() {
	$r = function_exists( 'seos_resolve' ) ? seos_resolve() : array();
	$h = wp_parse_url( home_url() );
	$actual = $h['scheme'] . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' ) . strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), '?' );
	return array(
		'%url%'      => ! empty( $r['canonical'] ) ? $r['canonical'] : $actual,
		'%title%'    => html_entity_decode( (string) ( $r['title'] ?? wp_get_document_title() ), ENT_QUOTES, 'UTF-8' ),
		'%desc%'     => (string) ( $r['desc'] ?? '' ),
		'%sitename%' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		'%home%'     => home_url( '/' ),
		'%lang%'     => get_bloginfo( 'language' ),
	);
}

/* Sustituye las variables dentro del JSON, escapadas como cadena JSON
 * (unas comillas en el título no rompen el bloque). */
function seos_schema_fill_vars( $json, $vars ) {
	foreach ( $vars as $k => $v ) {
		if ( strpos( $json, $k ) === false ) continue;
		$json = str_replace( $k, substr( (string) wp_json_encode( (string) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 ), $json );
	}
	return $json;
}

/* ── Huellas: qué bloques salen en varias páginas ──────────── */

/* Apunta las huellas de los bloques de una página. Vale para el HTML
 * original (escáner) y para el servido (auditoría): un bloque que la suite
 * ha cambiado lleva la huella del original en data-seos-schema, y uno
 * desactivado deja un comentario con ella. Los que crea la suite no
 * cuentan: no son del tema. */
function seos_schema_record( $path, $html, $blocks = null ) {
	$blocks = $blocks === null ? seos_schema_extract( $html ) : $blocks;
	$hashes = array();
	foreach ( $blocks as $b ) {
		if ( preg_match( '#data-seos-schema="([^"]*)"#', $b['tag'], $m ) ) {
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $m[1] ) ) continue; // añadido por la suite
			$h = $m[1];
		} else {
			$h = seos_schema_hash( $b );
		}
		$hashes[ $h ] = implode( ', ', seos_schema_types( $b['data'] ) );
	}
	if ( preg_match_all( '#<!--seos-schema-quitado:([a-f0-9]{32})-->#', (string) $html, $m ) ) {
		foreach ( $m[1] as $h ) $hashes[ $h ] = $hashes[ $h ] ?? '';
	}
	$all = (array) get_option( 'seos_schema_scans', array() );
	$prev = $all[ $path ]['hashes'] ?? array();
	foreach ( $hashes as $h => $t ) if ( $t === '' && ! empty( $prev[ $h ] ) ) $hashes[ $h ] = $prev[ $h ];
	$all[ $path ] = array_merge( $all[ $path ] ?? array(), array( 'hashes' => $hashes, 'ht' => time() ) );
	update_option( 'seos_schema_scans', $all, false );
	delete_transient( 'seos_schema_gindex' );
}

/* Huella => [ 'n' páginas, 'paths' (unas cuantas), 'types' ], solo las que
 * salen en dos páginas o más, de más a menos. */
function seos_schema_global_index() {
	static $idx = null;
	if ( $idx !== null ) return $idx;
	$c = get_transient( 'seos_schema_gindex' );
	if ( is_array( $c ) ) return $idx = $c;
	$idx   = array();
	$total = 0;
	foreach ( (array) get_option( 'seos_schema_scans', array() ) as $path => $s ) {
		if ( empty( $s['hashes'] ) ) continue;
		$total++;
		foreach ( $s['hashes'] as $h => $types ) {
			if ( ! isset( $idx[ $h ] ) ) $idx[ $h ] = array( 'n' => 0, 'paths' => array(), 'types' => '' );
			$idx[ $h ]['n']++;
			if ( count( $idx[ $h ]['paths'] ) < 5 ) $idx[ $h ]['paths'][] = $path;
			if ( $types !== '' ) $idx[ $h ]['types'] = $types;
		}
	}
	$idx = array_filter( $idx, function ( $e ) { return $e['n'] >= 2; } );
	uasort( $idx, function ( $a, $b ) { return $b['n'] - $a['n']; } );
	$idx = array( 'total' => $total, 'bloques' => $idx );
	set_transient( 'seos_schema_gindex', $idx, DAY_IN_SECONDS );
	return $idx;
}

function seos_schema_global_count( $hash ) {
	$i = seos_schema_global_index();
	return (int) ( $i['bloques'][ $hash ]['n'] ?? 0 );
}

/* ── Caché de página ───────────────────────────────────────── */

/* Tras un cambio, la página cacheada seguiría sirviendo el bloque viejo:
 * se purga en los plugins de caché más comunes. Con «*», toda la web. */
function seos_schema_purge( $path = SEOS_SCHEMA_GLOBAL ) {
	$url = $path !== SEOS_SCHEMA_GLOBAL ? seos_schema_url( $path ) : '';
	if ( $url !== '' ) {
		do_action( 'litespeed_purge_url', $url );
		if ( function_exists( 'rocket_clean_files' ) )        rocket_clean_files( array( $url ) );
		if ( function_exists( 'w3tc_flush_url' ) )            w3tc_flush_url( $url );
		if ( function_exists( 'wpsc_delete_url_cache' ) )     wpsc_delete_url_cache( $url );
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) sg_cachepress_purge_cache( $url );
		$id = url_to_postid( $url );
		if ( $id ) clean_post_cache( $id );
	} else {
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'rocket_clean_domain' ) )       rocket_clean_domain();
		if ( function_exists( 'w3tc_flush_all' ) )            w3tc_flush_all();
		if ( function_exists( 'wp_cache_clear_cache' ) )      wp_cache_clear_cache();
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) sg_cachepress_purge_cache();
	}
	/* Para cachés que no están en la lista (la del hosting, Cloudflare…). */
	do_action( 'seos/schema/purge', $url );
}

/* ── Guardar bloques globales creados aquí ─────────────────── */

add_action( 'wp_ajax_seos_schema_global_save', function () {
	check_ajax_referer( 'seos_schema', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'msg' => __( 'No autorizado', 'tidy-seo' ) ), 403 );
	$do    = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$key   = sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) );
	$json  = trim( (string) wp_unslash( $_POST['json'] ?? '' ) );
	$scope = sanitize_text_field( wp_unslash( $_POST['scope'] ?? 'all' ) );
	if ( $key !== '' && strpos( $key, 'add:' ) !== 0 ) wp_send_json_error( array( 'msg' => 'key' ) );

	if ( $do === 'delete' ) {
		seos_schema_delete_edit( SEOS_SCHEMA_GLOBAL, $key );
	} else {
		if ( ! isset( seos_schema_scopes()[ $scope ] ) ) wp_send_json_error( array( 'msg' => __( 'Alcance no válido.', 'tidy-seo' ) ) );
		/* Se valida con las variables puestas: así se comprueba el JSON que
		 * de verdad saldrá. */
		$prueba = seos_schema_fill_vars( $json, array_fill_keys( array_keys( seos_schema_var_names() ), 'x' ) );
		$d      = json_decode( $prueba, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $d ) ) {
			wp_send_json_error( array( 'msg' => sprintf( __( 'El JSON no es válido (%s). No se ha guardado nada.', 'tidy-seo' ), json_last_error_msg() ) ) );
		}
		if ( $key === '' ) $key = 'add:' . strtolower( wp_generate_password( 8, false, false ) );
		seos_schema_save_edit( SEOS_SCHEMA_GLOBAL, $key, 'add', $json, '', $scope );
	}
	seos_schema_purge( SEOS_SCHEMA_GLOBAL );
	wp_send_json_success( array( 'key' => $key ) );
} );
