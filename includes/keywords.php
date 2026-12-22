<?php
/**
 * Palabras clave de cada página (_seos_keyword).
 *
 * Una página puede tener varias, separadas por comas, como en Rank Math:
 * la primera es la principal. Aquí está lo que comparten la caja del
 * editor (avisar si otra página ya tiene la misma) y el enlazado interno
 * (enlazar cada palabra clave a su página).
 *
 * Dos palabras clave son «la misma» si coinciden sin mirar mayúsculas,
 * tildes ni espacios dobles: «Zapatillas running» = «zapatillas  Running».
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_kw_split( $raw ) {
	$out = array();
	foreach ( explode( ',', (string) $raw ) as $k ) {
		$k = trim( preg_replace( '/\s+/u', ' ', $k ) );
		if ( $k !== '' && ! isset( $out[ seos_kw_norm( $k ) ] ) ) $out[ seos_kw_norm( $k ) ] = $k;
	}
	return array_values( $out );
}

function seos_kw_norm( $k ) {
	return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( remove_accents( (string) $k ) ) ) );
}

/* Todas las palabras clave de la web: forma normalizada => lista de
 * [ 'id', 'kw' (como se escribió), 'status' ]. Cuenta también borradores
 * y programadas: si otra página ya la tiene, hay que saberlo aunque aún
 * no esté publicada. */
function seos_keyword_map() {
	$map = get_transient( 'seos_kw_map' );
	if ( is_array( $map ) ) return $map;
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT m.post_id, m.meta_value, p.post_status
		 FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
		 WHERE m.meta_key = '_seos_keyword' AND m.meta_value <> ''
		   AND p.post_type <> 'revision' AND p.post_status IN ('publish','future','draft','pending','private')"
	);
	$map = array();
	foreach ( (array) $rows as $r ) {
		foreach ( seos_kw_split( $r->meta_value ) as $k ) {
			$map[ seos_kw_norm( $k ) ][] = array( 'id' => (int) $r->post_id, 'kw' => $k, 'status' => $r->post_status );
		}
	}
	set_transient( 'seos_kw_map', $map, DAY_IN_SECONDS );
	return $map;
}

function seos_keyword_map_flush() {
	delete_transient( 'seos_kw_map' );
	delete_transient( 'seos_kw_opps' );
}
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $h ) {
	add_action( $h, function ( $mid, $post_id, $key ) {
		if ( $key === '_seos_keyword' ) seos_keyword_map_flush();
	}, 10, 3 );
}
add_action( 'transition_post_status', function ( $new, $old ) {
	if ( $new !== $old ) seos_keyword_map_flush();
}, 10, 2 );
add_action( 'deleted_post', 'seos_keyword_map_flush' );

/* Las palabras clave de $raw que ya tiene otra página:
 * [ [ 'kw' => …, 'posts' => [ [ 'id', 'title', 'edit', 'url', 'status' ] ] ] ]. */
function seos_keyword_conflicts( $post_id, $raw ) {
	$map = seos_keyword_map();
	$out = array();
	foreach ( seos_kw_split( $raw ) as $k ) {
		$otros = array();
		foreach ( $map[ seos_kw_norm( $k ) ] ?? array() as $e ) {
			if ( (int) $e['id'] === (int) $post_id ) continue;
			$otros[ $e['id'] ] = array(
				'id'     => $e['id'],
				'title'  => html_entity_decode( get_the_title( $e['id'] ), ENT_QUOTES, 'UTF-8' ),
				'edit'   => (string) get_edit_post_link( $e['id'], 'raw' ),
				'url'    => (string) get_permalink( $e['id'] ),
				'status' => $e['status'],
			);
		}
		if ( $otros ) $out[] = array( 'kw' => $k, 'posts' => array_values( $otros ) );
	}
	return $out;
}

/* La caja del editor pregunta mientras se escribe. */
add_action( 'wp_ajax_seos_kw_check', function () {
	check_ajax_referer( 'seos_kw_check', 'nonce' );
	$post_id = (int) ( $_POST['post_id'] ?? 0 );
	if ( ! current_user_can( 'edit_posts' ) || ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) ) {
		wp_send_json_error( null, 403 );
	}
	wp_send_json_success( seos_keyword_conflicts( $post_id, sanitize_text_field( wp_unslash( $_POST['kw'] ?? '' ) ) ) );
} );
