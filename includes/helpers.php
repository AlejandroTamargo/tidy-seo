<?php
/**
 * Utilidades comunes.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* Ajustes de un grupo con sus valores por defecto. */
function seos_get( $group, $key = null, $default = null ) {
	static $cache = array();
	if ( ! isset( $cache[ $group ] ) ) {
		$stored = get_option( 'seos_' . $group, array() );
		$cache[ $group ] = array_merge( seos_defaults( $group ), is_array( $stored ) ? $stored : array() );
	}
	if ( $key === null ) return $cache[ $group ];
	return array_key_exists( $key, $cache[ $group ] ) ? $cache[ $group ][ $key ] : $default;
}

function seos_set( $group, $values ) {
	$stored = get_option( 'seos_' . $group, array() );
	$stored = array_merge( is_array( $stored ) ? $stored : array(), $values );
	update_option( 'seos_' . $group, $stored );
}

/* Valores por defecto. Imitan los de Rank Math para que una web nueva se
 * comporte igual que con él aunque no se importe nada. */
function seos_defaults( $group ) {
	switch ( $group ) {
		case 'titles':
			$d = array(
				'separator'          => '-',
				'site_name'          => get_bloginfo( 'name' ),
				'home_title'         => '%sitename% %page% %sep% %sitedesc%',
				'home_desc'          => '',
				'author_title'       => '%name% %sep% %sitename% %page%',
				'author_robots'      => array( 'noindex' ),
				'date_title'         => '%date% %page% %sep% %sitename%',
				'date_robots'        => array( 'noindex' ),
				'disable_date'       => 1,
				'disable_author'     => 0,
				'search_title'       => '%search_query% %page% %sep% %sitename%',
				'noindex_search'     => 1,
				'404_title'          => 'Page Not Found %sep% %sitename%',
				'noindex_empty_tax'  => 1,
				'attachment_redirect'=> 1,
				'og_default_image'   => '',
				'twitter_card'       => 'summary_large_image',
				'twitter_site'       => '',
				'facebook_app_id'    => '',
				'kg_type'            => 'person',
				'kg_name'            => get_bloginfo( 'name' ),
				'kg_logo'            => '',
				'verify_google'      => '',
				'verify_bing'        => '',
				'verify_yandex'      => '',
				'robots_advanced'    => array( 'max-snippet' => '-1', 'max-video-preview' => '-1', 'max-image-preview' => 'large' ),
				'post_types'         => array(),
				'taxonomies'         => array(),
			);
			foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
				$d['post_types'][ $pt ] = array(
					'title'  => '%title% %sep% %sitename%',
					'desc'   => '%excerpt%',
					'robots' => $pt === 'attachment' ? array( 'noindex' ) : array( 'index' ),
				);
			}
			foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tx ) {
				$d['taxonomies'][ $tx ] = array(
					'title'  => '%term% %sep% %sitename%',
					'desc'   => '%term_description%',
					'robots' => $tx === 'post_tag' ? array( 'noindex' ) : array( 'index' ),
				);
			}
			return $d;

		case 'sitemap':
			return array(
				'per_page'      => 200,
				'post_types'    => array( 'post', 'page' ),
				'taxonomies'    => array(),
				'authors'       => 0,
				'images'        => 0,
				'exclude_ids'   => '',
			);

		case 'general':
			return array(
				'rankmath_filters' => 1, // aplicar los filtros rank_math/* de temas y plugins
				'takeover'         => 0, // con Rank Math activo: 1 = la suite imprime y Rank Math calla
			);
	}
	return array();
}

/* Robots como array normalizado: index|noindex, follow|nofollow, extras. */
function seos_robots_normalize( $robots ) {
	if ( is_string( $robots ) ) $robots = array_map( 'trim', explode( ',', $robots ) );
	$out = array();
	foreach ( (array) $robots as $k => $v ) {
		if ( is_string( $k ) ) { $out[ $k ] = $v; continue; }
		$v = strtolower( trim( (string) $v ) );
		if ( $v !== '' ) $out[] = $v;
	}
	return $out;
}

/* ¿Hay otro plugin SEO activo? */
function seos_rankmath_active() {
	return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
}

function seos_tabla( $nombre ) {
	global $wpdb;
	return $wpdb->prefix . $nombre;
}

/* La versión de cada CSS y JS del plugin es la fecha del archivo: al
 * cambiarlo, el navegador lo vuelve a pedir en vez de usar el de su caché
 * (con SEOS_VERSION fija se quedaba con el viejo). */
foreach ( array( 'style_loader_src', 'script_loader_src' ) as $seos_f ) {
	add_filter( $seos_f, function ( $src ) {
		if ( strpos( (string) $src, SEOS_URL ) !== 0 ) return $src;
		$file = SEOS_DIR . strtok( substr( $src, strlen( SEOS_URL ) ), '?' );
		return is_file( $file ) ? add_query_arg( 'ver', filemtime( $file ), $src ) : $src;
	} );
}
unset( $seos_f );
