<?php
/**
 * Importadores de los plugins que la suite absorbe: Redirect Manager e
 * Internal Linking Checker. Mismas columnas a los dos lados, así que es
 * una copia directa. No borran nada del origen.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_table_exists( $t ) {
	global $wpdb;
	/* Sin distinguir mayúsculas: MySQL en Windows y macOS (lower_case_table_names)
	 * devuelve el nombre en minúsculas aunque el prefijo las lleve. */
	return strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ), $t ) === 0;
}

function seos_import_redirect_manager( $simular = true ) {
	global $wpdb;
	$src_r = $wpdb->prefix . 'rdm_redirects';
	$src_l = $wpdb->prefix . 'rdm_404_log';
	$res   = array( '_hay' => false );
	if ( ! seos_table_exists( $src_r ) ) return $res;

	$n_r = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$src_r}" );
	$n_l = seos_table_exists( $src_l ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$src_l}" ) : 0;
	$res[ __( 'Redirecciones', 'tidy-seo' ) ]   = $n_r;
	$res[ __( 'Registro de 404', 'tidy-seo' ) ] = $n_l;
	$ajustes = get_option( 'rdm_settings' );
	$res[ __( 'Ajustes del registro de 404', 'tidy-seo' ) ] = is_array( $ajustes ) ? __( 'sí', 'tidy-seo' ) : __( 'no', 'tidy-seo' );
	$res['_hay'] = ( $n_r + $n_l ) > 0;

	if ( $simular ) return $res;
	if ( ! function_exists( 'seos_rdm_table' ) ) {
		return array( __( 'Error', 'tidy-seo' ) => __( 'Enciende antes el módulo de redirecciones.', 'tidy-seo' ) );
	}

	$dst_r = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
	$dst_l = seos_rdm_table( SEOS_RDM_TABLE_LOG );
	/* Las que ya existen con el mismo origen no se duplican. */
	$hechas = $wpdb->query( "INSERT INTO {$dst_r} (source, target, type, is_regex, is_active, note, hits, last_hit_at, created_at, updated_at)
		SELECT s.source, s.target, s.type, s.is_regex, s.is_active, s.note, s.hits, s.last_hit_at, s.created_at, s.updated_at
		FROM {$src_r} s LEFT JOIN {$dst_r} d ON d.source = s.source WHERE d.id IS NULL" );
	$logs = 0;
	if ( $n_l ) {
		$logs = $wpdb->query( "INSERT INTO {$dst_l} (url, referrer, user_agent, hits, first_seen, last_seen, is_resolved)
			SELECT url, referrer, user_agent, hits, first_seen, last_seen, is_resolved FROM {$src_l}
			ON DUPLICATE KEY UPDATE hits = VALUES(hits), last_seen = VALUES(last_seen)" );
	}
	if ( is_array( $ajustes ) ) update_option( 'seos_rdm_settings', $ajustes );

	return array(
		__( 'Redirecciones copiadas', 'tidy-seo' ) => (int) $hechas,
		__( 'Ya existían (no se duplican)', 'tidy-seo' ) => $n_r - (int) $hechas,
		__( 'Filas del registro de 404', 'tidy-seo' ) => (int) $n_l,
	);
}

function seos_import_ilc( $simular = true ) {
	global $wpdb;
	$res = array( '_hay' => false );
	$tablas = array( 'ilc_index', 'ilc_links', 'ilc_suggestions', 'ilc_terms' );
	$hay = false;
	foreach ( $tablas as $t ) {
		$src = $wpdb->prefix . $t;
		if ( ! seos_table_exists( $src ) ) continue;
		$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$src}" );
		$res[ $t ] = $n;
		if ( $n ) $hay = true;
	}
	$ajustes = get_option( 'ilc_settings' );
	if ( is_array( $ajustes ) ) { $res[ __( 'Ajustes', 'tidy-seo' ) ] = __( 'sí', 'tidy-seo' ); $hay = true; }
	$res['_hay'] = $hay;
	if ( $simular || ! $hay ) return $res;

	if ( ! function_exists( 'seos_ilc_table_index' ) ) {
		return array( __( 'Error', 'tidy-seo' ) => __( 'Enciende antes el módulo de enlazado interno.', 'tidy-seo' ) );
	}
	$out = array();
	foreach ( $tablas as $t ) {
		$src = $wpdb->prefix . $t;
		$dst = $wpdb->prefix . 'seos_' . $t;
		if ( ! seos_table_exists( $src ) || ! seos_table_exists( $dst ) ) continue;
		$wpdb->query( "DELETE FROM {$dst}" );
		$out[ $t ] = (int) $wpdb->query( "INSERT INTO {$dst} SELECT * FROM {$src}" );
	}
	if ( is_array( $ajustes ) ) update_option( 'seos_ilc_settings', $ajustes );
	return $out;
}
