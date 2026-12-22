<?php
/**
 * Lo común a los importadores de Yoast, AIOSEO, SEOPress y Redirection.
 *
 * Igual que los de Rank Math y Redirect Manager: leen la base de datos
 * directamente (con el plugin de origen activo o no), primero simulan
 * (cuentan qué hay) y nunca borran ni cambian nada del origen. Se pueden
 * repetir: copian encima de lo que la suite tuviera y no duplican
 * redirecciones.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* Variables de plantilla: cada plugin tiene su sintaxis; la suite usa la
 * de Rank Math (%title%). $map: variable de origen => variable de la suite
 * (sin los %). Las que no tienen equivalente se quitan, para que no salga
 * «%%algo%%» en un título. */
function seos_imp_vars( $tpl, $map, $patron ) {
	$tpl = (string) $tpl;
	if ( $tpl === '' ) return '';
	$tpl = preg_replace_callback( $patron, function ( $m ) use ( $map ) {
		$k = strtolower( $m[1] );
		return isset( $map[ $k ] ) ? ( $map[ $k ] === '' ? '' : '%' . $map[ $k ] . '%' ) : '';
	}, $tpl );
	return trim( preg_replace( '/\s{2,}/u', ' ', $tpl ) );
}

/* Escribe metadatos en bloque. $datos: [ id => [ clave => valor ] ].
 * Primero borra esas claves en esos objetos (para que repetir la
 * importación no deje restos) y luego inserta de cien en cien. */
function seos_imp_write_meta( $tipo, $datos ) {
	global $wpdb;
	$t   = $tipo === 'term' ? $wpdb->termmeta : $wpdb->postmeta;
	$col = $tipo === 'term' ? 'term_id' : 'post_id';
	$n   = 0;
	$claves = array();
	foreach ( $datos as $id => $kv ) foreach ( $kv as $k => $v ) $claves[ $k ] = 1;
	if ( ! $claves ) return 0;
	$in_k = implode( ',', array_map( function ( $k ) use ( $wpdb ) { return $wpdb->prepare( '%s', $k ); }, array_keys( $claves ) ) );
	foreach ( array_chunk( array_keys( $datos ), 500 ) as $ids ) {
		$wpdb->query( "DELETE FROM {$t} WHERE {$col} IN (" . implode( ',', array_map( 'intval', $ids ) ) . ") AND meta_key IN ({$in_k})" ); // phpcs:ignore
	}
	$filas = array();
	foreach ( $datos as $id => $kv ) {
		foreach ( $kv as $k => $v ) {
			if ( $v === '' || $v === null || $v === array() ) continue;
			$filas[] = $wpdb->prepare( '(%d,%s,%s)', $id, $k, maybe_serialize( $v ) );
			$n++;
		}
	}
	foreach ( array_chunk( $filas, 100 ) as $lote ) {
		$wpdb->query( "INSERT INTO {$t} ({$col}, meta_key, meta_value) VALUES " . implode( ',', $lote ) ); // phpcs:ignore
	}
	/* Sin esto, con Redis o Memcached se seguiría viendo lo de antes. */
	foreach ( array_keys( $datos ) as $id ) {
		$tipo === 'term' ? wp_cache_delete( $id, 'term_meta' ) : wp_cache_delete( $id, 'post_meta' );
	}
	return $n;
}

/* Metadatos de origen agrupados por objeto: [ id => [ clave => valor ] ]. */
function seos_imp_read_meta( $tipo, $claves ) {
	global $wpdb;
	$t   = $tipo === 'term' ? $wpdb->termmeta : $wpdb->postmeta;
	$col = $tipo === 'term' ? 'term_id' : 'post_id';
	if ( ! $claves ) return array();
	$in   = implode( ',', array_map( function ( $k ) use ( $wpdb ) { return $wpdb->prepare( '%s', $k ); }, $claves ) );
	$rows = $wpdb->get_results( "SELECT {$col} id, meta_key k, meta_value v FROM {$t} WHERE meta_key IN ({$in}) AND meta_value <> ''" ); // phpcs:ignore
	$out  = array();
	foreach ( $rows as $r ) $out[ (int) $r->id ][ $r->k ] = $r->v;
	return $out;
}

/* Lo mismo, con claves que empiezan por un prefijo (las de «categoría
 * principal» llevan el nombre de la taxonomía detrás). */
function seos_imp_read_meta_like( $prefijo ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id id, meta_key k, meta_value v FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value <> ''", $wpdb->esc_like( $prefijo ) . '%' ) );
	$out  = array();
	foreach ( $rows as $r ) $out[ (int) $r->id ][ $r->k ] = $r->v;
	return $out;
}

/* Añade una redirección si no existe ya una con el mismo origen. */
function seos_imp_redirect( $source, $target, $type, $regex, $active, $note, $hits = 0 ) {
	global $wpdb;
	if ( ! function_exists( 'seos_rdm_table' ) ) return false;
	$t      = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
	$source = trim( (string) $source );
	if ( $source === '' ) return false;
	if ( ! $regex && substr( $source, -1 ) !== '*' ) $source = seos_rdm_normalize_path( $source );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE source = %s", $source ) ) ) return false;
	$type = (int) $type;
	return (bool) $wpdb->insert( $t, array(
		'source'    => $source,
		'target'    => $type === 410 ? '' : (string) $target,
		'type'      => in_array( $type, array( 301, 302, 307, 308, 410 ), true ) ? $type : 301,
		'is_regex'  => $regex ? 1 : 0,
		'is_active' => $active ? 1 : 0,
		'note'      => $note,
		'hits'      => (int) $hits,
	) );
}

/* Una regex «desnuda» (^/viejo/(.*)$) con delimitadores, como la espera el
 * módulo de redirecciones. */
function seos_imp_regex( $pat, $ignorar_mayus = false ) {
	return '#' . str_replace( '#', '\#', (string) $pat ) . '#' . ( $ignorar_mayus ? 'i' : '' );
}

/* Robots de una lista de directivas: solo lo que se aparta de «index,
 * follow» (lo demás lo pone la plantilla). */
function seos_imp_robots( $noindex, $nofollow, $otros = array() ) {
	$l = array();
	if ( $noindex ) $l[] = 'noindex';
	if ( $nofollow ) $l[] = 'nofollow';
	foreach ( (array) $otros as $o ) if ( $o !== '' ) $l[] = strtolower( trim( $o ) );
	if ( ! $l ) return '';
	if ( ! $noindex ) array_unshift( $l, 'index' );
	return array_values( array_unique( $l ) );
}
