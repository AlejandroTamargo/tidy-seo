<?php
/**
 * Importadores de Yoast SEO, All in One SEO, SEOPress y Redirection.
 *
 * Formatos comprobados contra el código de cada plugin (octubre de 2026):
 * Yoast SEO (trunk), AIOSEO 5.0.3, SEOPress 10.3 y Redirection 5.10.1. Lo
 * de las versiones de pago (redirecciones de Yoast Premium, términos y
 * redirecciones de AIOSEO Pro) sigue el formato que leen los importadores
 * de otros plugins, y solo se importa si existe.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/import-common.php';

function seos_imp_si() { return __( 'sí', 'tidy-seo' ); }

/* ══ Yoast SEO ══════════════════════════════════════════════════ */

function seos_yoast_vars( $tpl ) {
	static $map = array(
		'title' => 'title', 'sitename' => 'sitename', 'sitedesc' => 'sitedesc', 'sep' => 'sep', 'page' => 'page',
		'excerpt' => 'excerpt', 'excerpt_only' => 'excerpt_only', 'category' => 'category', 'primary_category' => 'category',
		'term_title' => 'term', 'term_description' => 'term_description', 'category_description' => 'term_description',
		'tag_description' => 'term_description', 'date' => 'date', 'modified' => 'modified', 'name' => 'name',
		'searchphrase' => 'search_query', 'pt_single' => 'pt_single', 'pt_plural' => 'pt_plural',
		'currentyear' => 'currentyear', 'currentmonth' => 'currentmonth', 'focuskw' => 'focuskw',
	);
	return seos_imp_vars( $tpl, $map, '/%%([a-z_0-9]+)%%/i' );
}

function seos_import_yoast( $simular = true ) {
	global $wpdb;
	$p   = '_yoast_wpseo_';
	$k   = array( 'title', 'metadesc', 'focuskw', 'focuskeywords', 'canonical', 'meta-robots-noindex', 'meta-robots-nofollow', 'meta-robots-adv',
		'opengraph-title', 'opengraph-description', 'opengraph-image', 'twitter-title', 'twitter-description', 'bctitle', 'is_cornerstone' );
	$claves = array_map( function ( $x ) use ( $p ) { return $p . $x; }, $k );
	$posts  = seos_imp_read_meta( 'post', $claves );
	$prims  = seos_imp_read_meta_like( $p . 'primary_' );
	$tax    = get_option( 'wpseo_taxonomy_meta' );
	$tit    = get_option( 'wpseo_titles' );
	$redir  = get_option( 'wpseo-premium-redirects-base' );
	$nterms = 0;
	foreach ( (array) $tax as $terms ) $nterms += is_array( $terms ) ? count( $terms ) : 0;

	$res = array(
		__( 'Entradas y páginas con datos SEO', 'tidy-seo' ) => count( $posts ),
		__( 'Categorías y etiquetas con datos SEO', 'tidy-seo' ) => $nterms,
		__( 'Plantillas de títulos y ajustes', 'tidy-seo' ) => is_array( $tit ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones (Premium)', 'tidy-seo' ) => is_array( $redir ) ? count( $redir ) : 0,
	);
	$res['_hay'] = $posts || $nterms || is_array( $tit ) || $redir;
	if ( $simular || ! $res['_hay'] ) return $res;

	/* Entradas */
	$datos = array();
	foreach ( $posts + array_fill_keys( array_keys( $prims ), array() ) as $id => $m ) {
		$g   = function ( $x ) use ( $m, $p ) { return (string) ( $m[ $p . $x ] ?? '' ); };
		$kws = array( $g( 'focuskw' ) );
		foreach ( (array) json_decode( $g( 'focuskeywords' ), true ) as $e ) if ( ! empty( $e['keyword'] ) ) $kws[] = $e['keyword'];
		$adv = array_filter( array_map( 'trim', explode( ',', $g( 'meta-robots-adv' ) ) ), function ( $v ) { return in_array( $v, array( 'noimageindex', 'noarchive', 'nosnippet' ), true ); } );
		$rob = seos_imp_robots( $g( 'meta-robots-noindex' ) === '1', $g( 'meta-robots-nofollow' ) === '1', $adv );
		if ( $rob === '' && $g( 'meta-robots-noindex' ) === '2' ) $rob = array( 'index' ); // «indexar» forzado, aunque la plantilla diga noindex
		$d = array(
			'_seos_title'     => seos_yoast_vars( $g( 'title' ) ),
			'_seos_desc'      => seos_yoast_vars( $g( 'metadesc' ) ),
			'_seos_keyword'   => implode( ', ', seos_kw_split( implode( ',', $kws ) ) ),
			'_seos_canonical' => $g( 'canonical' ),
			'_seos_robots'    => $rob,
			'_seos_og_title'  => seos_yoast_vars( $g( 'opengraph-title' ) ),
			'_seos_og_desc'   => seos_yoast_vars( $g( 'opengraph-description' ) ),
			'_seos_og_image'  => $g( 'opengraph-image' ),
			'_seos_tw_title'  => seos_yoast_vars( $g( 'twitter-title' ) ),
			'_seos_tw_desc'   => seos_yoast_vars( $g( 'twitter-description' ) ),
			'_seos_crumb'     => $g( 'bctitle' ),
			'_seos_pillar'    => $g( 'is_cornerstone' ) === '1' ? 'on' : '',
		);
		foreach ( $prims[ $id ] ?? array() as $mk => $v ) $d[ '_seos_primary_' . substr( $mk, strlen( $p . 'primary_' ) ) ] = (string) (int) $v;
		$datos[ $id ] = $d;
	}
	$n_post = seos_imp_write_meta( 'post', $datos );

	/* Términos: en Yoast van en una opción, no en termmeta. */
	$dt = array();
	foreach ( (array) $tax as $terms ) {
		foreach ( (array) $terms as $tid => $m ) {
			if ( ! is_array( $m ) ) continue;
			$ni = (string) ( $m['wpseo_noindex'] ?? 'default' );
			$dt[ (int) $tid ] = array(
				'_seos_title'     => seos_yoast_vars( $m['wpseo_title'] ?? '' ),
				'_seos_desc'      => seos_yoast_vars( $m['wpseo_desc'] ?? '' ),
				'_seos_canonical' => (string) ( $m['wpseo_canonical'] ?? '' ),
				'_seos_keyword'   => (string) ( $m['wpseo_focuskw'] ?? '' ),
				'_seos_crumb'     => (string) ( $m['wpseo_bctitle'] ?? '' ),
				'_seos_robots'    => $ni === 'noindex' ? array( 'noindex' ) : ( $ni === 'index' ? array( 'index' ) : '' ),
				'_seos_og_title'  => seos_yoast_vars( $m['wpseo_opengraph-title'] ?? '' ),
				'_seos_og_desc'   => seos_yoast_vars( $m['wpseo_opengraph-description'] ?? '' ),
				'_seos_og_image'  => (string) ( $m['wpseo_opengraph-image'] ?? '' ),
			);
		}
	}
	$n_term = seos_imp_write_meta( 'term', $dt );

	/* Ajustes */
	if ( is_array( $tit ) ) {
		$seps = array( 'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-colon' => ':', 'sc-middot' => '·', 'sc-bull' => '•',
			'sc-star' => '*', 'sc-smstar' => '⋆', 'sc-pipe' => '|', 'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»',
			'sc-lt' => '>', 'sc-gt' => '<' ); // en Yoast, lt y gt van cambiados a propósito
		$t   = $tit;
		$on  = function ( $k ) use ( $t ) { return ! empty( $t[ $k ] ); };
		$new = array();
		if ( isset( $seps[ $t['separator'] ?? '' ] ) ) $new['separator'] = $seps[ $t['separator'] ];
		foreach ( array( 'home_title' => 'title-home-wpseo', 'home_desc' => 'metadesc-home-wpseo', 'author_title' => 'title-author-wpseo',
			'date_title' => 'title-archive-wpseo', 'search_title' => 'title-search-wpseo', '404_title' => 'title-404-wpseo' ) as $to => $from ) {
			if ( ! empty( $t[ $from ] ) ) $new[ $to ] = seos_yoast_vars( $t[ $from ] );
		}
		if ( ! empty( $t['website_name'] ) ) $new['site_name'] = $t['website_name'];
		$new['author_robots']  = $on( 'noindex-author-wpseo' ) ? array( 'noindex' ) : array( 'index' );
		$new['date_robots']    = $on( 'noindex-archive-wpseo' ) ? array( 'noindex' ) : array( 'index' );
		$new['disable_author'] = $on( 'disable-author' ) ? 1 : 0;
		$new['disable_date']   = $on( 'disable-date' ) ? 1 : 0;
		$pts = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
			if ( ! isset( $t[ 'title-' . $pt ] ) && ! isset( $t[ 'metadesc-' . $pt ] ) ) continue;
			$pts[ $pt ] = array( 'title' => seos_yoast_vars( $t[ 'title-' . $pt ] ?? '' ) ?: '%title% %sep% %sitename%', 'desc' => seos_yoast_vars( $t[ 'metadesc-' . $pt ] ?? '' ), 'robots' => $on( 'noindex-' . $pt ) ? array( 'noindex' ) : array( 'index' ) );
		}
		if ( $pts ) $new['post_types'] = $pts;
		$txs = array();
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tx ) {
			if ( ! isset( $t[ 'title-tax-' . $tx ] ) ) continue;
			$txs[ $tx ] = array( 'title' => seos_yoast_vars( $t[ 'title-tax-' . $tx ] ), 'desc' => seos_yoast_vars( $t[ 'metadesc-tax-' . $tx ] ?? '' ), 'robots' => $on( 'noindex-tax-' . $tx ) ? array( 'noindex' ) : array( 'index' ) );
		}
		if ( $txs ) $new['taxonomies'] = $txs;
		$w = (array) get_option( 'wpseo', array() );
		foreach ( array( 'verify_google' => 'googleverify', 'verify_bing' => 'msverify', 'verify_yandex' => 'yandexverify' ) as $to => $from ) if ( ! empty( $w[ $from ] ) ) $new[ $to ] = $w[ $from ];
		$s = (array) get_option( 'wpseo_social', array() );
		if ( ! empty( $s['og_default_image'] ) ) $new['og_default_image'] = $s['og_default_image'];
		seos_set( 'titles', $new );
	}

	/* Redirecciones (Premium) */
	$nr = 0;
	foreach ( (array) $redir as $r ) {
		if ( empty( $r['origin'] ) ) continue;
		$regex = ( $r['format'] ?? 'plain' ) === 'regex';
		/* Yoast guarda los orígenes sin la barra inicial; la suite compara
		 * contra rutas que la llevan: «^viejo/» pasa a «^/viejo/». */
		$orig  = $regex ? preg_replace( '#^\^(?!/)#', '^/', (string) $r['origin'] ) : (string) $r['origin'];
		$from  = $regex ? seos_imp_regex( $orig ) : '/' . ltrim( $orig, '/' );
		$type  = (int) ( $r['type'] ?? 301 );
		if ( seos_imp_redirect( $from, (string) ( $r['url'] ?? '' ), $type === 451 ? 410 : $type, $regex, true, 'Yoast' ) ) $nr++;
	}

	return array(
		__( 'Datos de entradas copiados', 'tidy-seo' ) => $n_post,
		__( 'Datos de términos copiados', 'tidy-seo' ) => $n_term,
		__( 'Plantillas y ajustes', 'tidy-seo' ) => is_array( $tit ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones nuevas', 'tidy-seo' ) => $nr,
	);
}

/* ══ All in One SEO ═════════════════════════════════════════════ */

/* Las etiquetas de AIOSEO empiezan por # y pueden coincidir con texto
 * normal («#1»…): solo se traducen las conocidas; el resto se deja. */
function seos_aioseo_vars( $tpl ) {
	static $map = array(
		'post_title' => 'title', 'site_title' => 'sitename', 'tagline' => 'sitedesc', 'separator_sa' => 'sep',
		'post_excerpt' => 'excerpt', 'post_excerpt_only' => 'excerpt_only', 'category' => 'category', 'categories' => 'category',
		'taxonomy_title' => 'term', 'taxonomy_description' => 'term_description', 'author_name' => 'name',
		'search_term' => 'search_query', 'current_year' => 'currentyear', 'current_month' => 'currentmonth',
		'post_date' => 'date', 'archive_date' => 'date', 'page_number' => 'page', 'post_content' => '',
	);
	$tpl = (string) $tpl;
	if ( $tpl === '' ) return '';
	$tpl = preg_replace_callback( '/#([a-z_]+)/', function ( $m ) use ( $map ) {
		if ( ! array_key_exists( $m[1], $map ) ) return $m[0];
		return $map[ $m[1] ] === '' ? '' : '%' . $map[ $m[1] ] . '%';
	}, $tpl );
	return trim( preg_replace( '/\s{2,}/u', ' ', $tpl ) );
}

/* Un valor de las opciones de AIOSEO: primero la versión traducida (claves
 * planas con «_»), si no, la del JSON. */
function seos_aioseo_opt( $json, $loc, $ruta ) {
	$plano = str_replace( '.', '_', $ruta );
	if ( isset( $loc[ $plano ] ) && $loc[ $plano ] !== '' ) return $loc[ $plano ];
	$v = $json;
	foreach ( explode( '.', $ruta ) as $k ) {
		if ( ! is_array( $v ) || ! array_key_exists( $k, $v ) ) return null;
		$v = $v[ $k ];
	}
	return $v;
}

function seos_import_aioseo( $simular = true ) {
	global $wpdb;
	$tp = $wpdb->prefix . 'aioseo_posts';
	$tt = $wpdb->prefix . 'aioseo_terms';
	$tr = $wpdb->prefix . 'aioseo_redirects';
	$hp = seos_table_exists( $tp );
	$ht = seos_table_exists( $tt );
	$hr = seos_table_exists( $tr );
	$opt = json_decode( (string) get_option( 'aioseo_options', '' ), true );
	$dyn = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
	$loc = (array) get_option( 'aioseo_options_localized', array() ) + (array) get_option( 'aioseo_options_dynamic_localized', array() );

	$np = $hp ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tp} WHERE title <> '' OR description <> '' OR canonical_url <> '' OR robots_default = 0 OR og_title <> ''" ) : 0;
	$nt = $ht ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tt}" ) : 0;
	$nr = $hr ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tr}" ) : 0;
	$res = array(
		__( 'Entradas y páginas con datos SEO', 'tidy-seo' ) => $np,
		__( 'Términos con datos SEO (Pro)', 'tidy-seo' ) => $nt,
		__( 'Plantillas de títulos y ajustes', 'tidy-seo' ) => is_array( $opt ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones (Pro)', 'tidy-seo' ) => $nr,
	);
	$res['_hay'] = $np || $nt || $nr || is_array( $opt );
	if ( $simular || ! $res['_hay'] ) return $res;

	$robots = function ( $r ) {
		if ( (int) ( $r->robots_default ?? 1 ) === 1 ) return '';
		$otros = array();
		foreach ( array( 'noarchive', 'nosnippet', 'noimageindex' ) as $k ) if ( ! empty( $r->{ 'robots_' . $k } ) ) $otros[] = $k;
		return seos_imp_robots( ! empty( $r->robots_noindex ), ! empty( $r->robots_nofollow ), $otros );
	};

	$datos = array();
	if ( $hp ) {
		foreach ( $wpdb->get_results( "SELECT * FROM {$tp}" ) as $r ) {
			$kws = array();
			$kp  = json_decode( (string) ( $r->keyphrases ?? '' ), true );
			if ( ! empty( $kp['focus']['keyphrase'] ) ) $kws[] = $kp['focus']['keyphrase'];
			foreach ( (array) ( $kp['additional'] ?? array() ) as $a ) if ( ! empty( $a['keyphrase'] ) ) $kws[] = $a['keyphrase'];
			if ( ! empty( $r->focus_keyword ) ) $kws[] = $r->focus_keyword;
			foreach ( (array) json_decode( (string) ( $r->additional_keywords ?? '' ), true ) as $a ) if ( ! empty( $a['word'] ) ) $kws[] = $a['word'];
			$d = array(
				'_seos_title'     => seos_aioseo_vars( $r->title ?? '' ),
				'_seos_desc'      => seos_aioseo_vars( $r->description ?? '' ),
				'_seos_keyword'   => implode( ', ', seos_kw_split( implode( ',', $kws ) ) ),
				'_seos_canonical' => (string) ( $r->canonical_url ?? '' ),
				'_seos_robots'    => $robots( $r ),
				'_seos_og_title'  => seos_aioseo_vars( $r->og_title ?? '' ),
				'_seos_og_desc'   => seos_aioseo_vars( $r->og_description ?? '' ),
				'_seos_og_image'  => ( $r->og_image_type ?? '' ) === 'custom' ? (string) ( $r->og_image_custom_url ?? '' ) : '',
				'_seos_tw_title'  => seos_aioseo_vars( $r->twitter_title ?? '' ),
				'_seos_tw_desc'   => seos_aioseo_vars( $r->twitter_description ?? '' ),
				'_seos_pillar'    => ! empty( $r->pillar_content ) ? 'on' : '',
			);
			foreach ( (array) json_decode( (string) ( $r->primary_term ?? '' ), true ) as $tax => $tid ) {
				if ( $tid ) $d[ '_seos_primary_' . sanitize_key( $tax ) ] = (string) (int) $tid;
			}
			$datos[ (int) $r->post_id ] = $d;
		}
	}
	$n_post = seos_imp_write_meta( 'post', $datos );

	$dt = array();
	if ( $ht ) {
		foreach ( $wpdb->get_results( "SELECT * FROM {$tt}" ) as $r ) {
			$dt[ (int) $r->term_id ] = array(
				'_seos_title'     => seos_aioseo_vars( $r->title ?? '' ),
				'_seos_desc'      => seos_aioseo_vars( $r->description ?? '' ),
				'_seos_canonical' => (string) ( $r->canonical_url ?? '' ),
				'_seos_robots'    => $robots( $r ),
			);
		}
	}
	$n_term = seos_imp_write_meta( 'term', $dt );

	if ( is_array( $opt ) ) {
		$o   = function ( $ruta ) use ( $opt, $loc ) { return seos_aioseo_opt( $opt, $loc, $ruta ); };
		$d   = function ( $ruta ) use ( $dyn, $loc ) { return is_array( $dyn ) ? seos_aioseo_opt( $dyn, $loc, $ruta ) : null; };
		$noi = function ( $base, $f ) { return ( $f( $base . '.advanced.robotsMeta.default' ) === false && $f( $base . '.advanced.robotsMeta.noindex' ) ) ? array( 'noindex' ) : array( 'index' ); };
		$new = array();
		$sep = $o( 'searchAppearance.global.separator' );
		if ( $sep ) $new['separator'] = html_entity_decode( $sep, ENT_QUOTES, 'UTF-8' );
		foreach ( array( 'home_title' => 'searchAppearance.global.siteTitle', 'home_desc' => 'searchAppearance.global.metaDescription',
			'author_title' => 'searchAppearance.archives.author.title', 'date_title' => 'searchAppearance.archives.date.title',
			'search_title' => 'searchAppearance.archives.search.title' ) as $to => $ruta ) {
			$v = $o( $ruta );
			if ( is_string( $v ) && $v !== '' ) $new[ $to ] = seos_aioseo_vars( $v );
		}
		$new['author_robots'] = $noi( 'searchAppearance.archives.author', $o );
		$new['date_robots']   = $noi( 'searchAppearance.archives.date', $o );
		if ( $o( 'searchAppearance.archives.author.show' ) === false ) $new['disable_author'] = 1;
		if ( $o( 'searchAppearance.archives.date.show' ) === false )   $new['disable_date'] = 1;
		$pts = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
			$b = 'searchAppearance.postTypes.' . $pt;
			if ( $d( $b . '.title' ) === null ) continue;
			$pts[ $pt ] = array( 'title' => seos_aioseo_vars( $d( $b . '.title' ) ) ?: '%title% %sep% %sitename%', 'desc' => seos_aioseo_vars( (string) $d( $b . '.metaDescription' ) ), 'robots' => $noi( $b, $d ) );
		}
		if ( $pts ) $new['post_types'] = $pts;
		$txs = array();
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tx ) {
			$b = 'searchAppearance.taxonomies.' . $tx;
			if ( $d( $b . '.title' ) === null ) continue;
			$txs[ $tx ] = array( 'title' => seos_aioseo_vars( $d( $b . '.title' ) ), 'desc' => seos_aioseo_vars( (string) $d( $b . '.metaDescription' ) ), 'robots' => $noi( $b, $d ) );
		}
		if ( $txs ) $new['taxonomies'] = $txs;
		foreach ( array( 'verify_google' => 'google', 'verify_bing' => 'bing', 'verify_yandex' => 'yandex' ) as $to => $k ) {
			$v = $o( 'webmasterTools.' . $k );
			if ( is_string( $v ) && $v !== '' ) $new[ $to ] = $v;
		}
		$img = $o( 'social.facebook.general.defaultImagePosts' );
		if ( is_string( $img ) && $img !== '' ) $new['og_default_image'] = $img;
		seos_set( 'titles', $new );
	}

	$nr2 = 0;
	if ( $hr ) {
		foreach ( $wpdb->get_results( "SELECT * FROM {$tr}" ) as $r ) {
			$regex = ( $r->source_url_match ?? '' ) === 'regex';
			$from  = $regex ? seos_imp_regex( $r->source_url, ! empty( $r->ignore_case ) ) : (string) $r->source_url;
			$type  = (int) ( $r->type ?? 301 );
			if ( seos_imp_redirect( $from, (string) ( $r->target_url ?? '' ), $type === 451 ? 410 : $type, $regex, ! isset( $r->enabled ) || (int) $r->enabled === 1, 'AIOSEO' ) ) $nr2++;
		}
	}

	return array(
		__( 'Datos de entradas copiados', 'tidy-seo' ) => $n_post,
		__( 'Datos de términos copiados', 'tidy-seo' ) => $n_term,
		__( 'Plantillas y ajustes', 'tidy-seo' ) => is_array( $opt ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones nuevas', 'tidy-seo' ) => $nr2,
	);
}

/* ══ SEOPress ═══════════════════════════════════════════════════ */

function seos_seopress_vars( $tpl ) {
	static $map = array(
		'post_title' => 'title', 'title' => 'title', 'sitetitle' => 'sitename', 'sitename' => 'sitename', 'tagline' => 'sitedesc',
		'sitedesc' => 'sitedesc', 'sep' => 'sep', 'post_excerpt' => 'excerpt', 'excerpt' => 'excerpt', 'post_category' => 'category',
		'post_date' => 'date', 'post_modified_date' => 'modified', 'post_author' => 'name', 'term_title' => 'term',
		'term_description' => 'term_description', '_category_title' => 'term', 'tag_title' => 'term', 'search_keywords' => 'search_query',
		'current_pagination' => 'page', 'page' => 'page', 'cpt_plural' => 'pt_plural', 'currentyear' => 'currentyear', 'target_keyword' => 'focuskw',
	);
	return seos_imp_vars( $tpl, $map, '/%%([a-z_0-9]+)%%/i' );
}

function seos_import_seopress( $simular = true ) {
	global $wpdb;
	$k = array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical',
		'_seopress_robots_index', '_seopress_robots_follow', '_seopress_robots_imageindex', '_seopress_robots_snippet',
		'_seopress_social_fb_title', '_seopress_social_fb_desc', '_seopress_social_fb_img', '_seopress_social_twitter_title',
		'_seopress_social_twitter_desc', '_seopress_robots_primary_cat', '_seopress_robots_breadcrumbs' );
	$redir_k = array( '_seopress_redirections_enabled', '_seopress_redirections_type', '_seopress_redirections_value', '_seopress_redirections_enabled_regex' );
	$posts = seos_imp_read_meta( 'post', $k );
	$terms = seos_imp_read_meta( 'term', $k );
	$redir = seos_imp_read_meta( 'post', $redir_k );
	$redir = array_filter( $redir, function ( $m ) { return ( $m['_seopress_redirections_enabled'] ?? '' ) === 'yes' || ! empty( $m['_seopress_redirections_value'] ); } );
	$tit   = get_option( 'seopress_titles_option_name' );

	$res = array(
		__( 'Entradas y páginas con datos SEO', 'tidy-seo' ) => count( $posts ),
		__( 'Categorías y etiquetas con datos SEO', 'tidy-seo' ) => count( $terms ),
		__( 'Plantillas de títulos y ajustes', 'tidy-seo' ) => is_array( $tit ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones', 'tidy-seo' ) => count( $redir ),
	);
	$res['_hay'] = $posts || $terms || $redir || is_array( $tit );
	if ( $simular || ! $res['_hay'] ) return $res;

	$conv = function ( $m ) {
		$g    = function ( $x ) use ( $m ) { return (string) ( $m[ '_seopress_' . $x ] ?? '' ); };
		$otro = array();
		if ( $g( 'robots_imageindex' ) === 'yes' ) $otro[] = 'noimageindex';
		if ( $g( 'robots_snippet' ) === 'yes' )    $otro[] = 'nosnippet';
		$d = array(
			'_seos_title'     => seos_seopress_vars( $g( 'titles_title' ) ),
			'_seos_desc'      => seos_seopress_vars( $g( 'titles_desc' ) ),
			'_seos_keyword'   => implode( ', ', seos_kw_split( $g( 'analysis_target_kw' ) ) ),
			'_seos_canonical' => $g( 'robots_canonical' ),
			'_seos_robots'    => seos_imp_robots( $g( 'robots_index' ) === 'yes', $g( 'robots_follow' ) === 'yes', $otro ),
			'_seos_og_title'  => seos_seopress_vars( $g( 'social_fb_title' ) ),
			'_seos_og_desc'   => seos_seopress_vars( $g( 'social_fb_desc' ) ),
			'_seos_og_image'  => $g( 'social_fb_img' ),
			'_seos_tw_title'  => seos_seopress_vars( $g( 'social_twitter_title' ) ),
			'_seos_tw_desc'   => seos_seopress_vars( $g( 'social_twitter_desc' ) ),
			'_seos_crumb'     => $g( 'robots_breadcrumbs' ),
		);
		$pc = $g( 'robots_primary_cat' );
		if ( $pc !== '' && $pc !== 'none' ) $d['_seos_primary_category'] = (string) (int) $pc;
		return $d;
	};
	$n_post = seos_imp_write_meta( 'post', array_map( $conv, $posts ) );
	$n_term = seos_imp_write_meta( 'term', array_map( $conv, $terms ) );

	if ( is_array( $tit ) ) {
		$t   = $tit;
		$new = array();
		if ( ! empty( $t['seopress_titles_sep'] ) ) $new['separator'] = $t['seopress_titles_sep'];
		foreach ( array( 'home_title' => 'seopress_titles_home_site_title', 'home_desc' => 'seopress_titles_home_site_desc',
			'author_title' => 'seopress_titles_archives_author_title', 'date_title' => 'seopress_titles_archives_date_title',
			'search_title' => 'seopress_titles_archives_search_title', '404_title' => 'seopress_titles_archives_404_title' ) as $to => $from ) {
			if ( ! empty( $t[ $from ] ) ) $new[ $to ] = seos_seopress_vars( $t[ $from ] );
		}
		$new['author_robots'] = ! empty( $t['seopress_titles_archives_author_noindex'] ) ? array( 'noindex' ) : array( 'index' );
		$new['date_robots']   = ! empty( $t['seopress_titles_archives_date_noindex'] ) ? array( 'noindex' ) : array( 'index' );
		if ( ! empty( $t['seopress_titles_archives_author_disable'] ) ) $new['disable_author'] = 1;
		if ( ! empty( $t['seopress_titles_archives_date_disable'] ) )   $new['disable_date'] = 1;
		$pts = array();
		foreach ( (array) ( $t['seopress_titles_single_titles'] ?? array() ) as $pt => $v ) {
			if ( ! post_type_exists( $pt ) || ! is_array( $v ) ) continue;
			$pts[ $pt ] = array( 'title' => seos_seopress_vars( $v['title'] ?? '' ) ?: '%title% %sep% %sitename%', 'desc' => seos_seopress_vars( $v['description'] ?? '' ), 'robots' => ! empty( $v['noindex'] ) ? array( 'noindex' ) : array( 'index' ) );
		}
		if ( $pts ) $new['post_types'] = $pts;
		$txs = array();
		foreach ( (array) ( $t['seopress_titles_tax_titles'] ?? array() ) as $tx => $v ) {
			if ( ! taxonomy_exists( $tx ) || ! is_array( $v ) ) continue;
			$txs[ $tx ] = array( 'title' => seos_seopress_vars( $v['title'] ?? '' ), 'desc' => seos_seopress_vars( $v['description'] ?? '' ), 'robots' => ! empty( $v['noindex'] ) ? array( 'noindex' ) : array( 'index' ) );
		}
		if ( $txs ) $new['taxonomies'] = $txs;
		$a = (array) get_option( 'seopress_advanced_option_name', array() );
		foreach ( array( 'verify_google' => 'google', 'verify_bing' => 'bing', 'verify_yandex' => 'yandex' ) as $to => $k ) {
			if ( ! empty( $a[ 'seopress_advanced_advanced_' . $k ] ) ) $new[ $to ] = $a[ 'seopress_advanced_advanced_' . $k ];
		}
		$s = (array) get_option( 'seopress_social_option_name', array() );
		if ( ! empty( $s['seopress_social_facebook_img'] ) ) $new['og_default_image'] = $s['seopress_social_facebook_img'];
		seos_set( 'titles', $new );
	}

	/* Redirecciones: en una entrada normal, el origen es la propia entrada;
	 * en el gestor de 404 (tipo seopress_404), el título. */
	$nr = 0;
	foreach ( $redir as $id => $m ) {
		$post = get_post( $id );
		if ( ! $post ) continue;
		$from  = $post->post_type === 'seopress_404' ? (string) $post->post_title : (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
		$regex = ( $m['_seopress_redirections_enabled_regex'] ?? '' ) === 'yes';
		if ( $regex ) $from = seos_imp_regex( $from );
		$type  = (int) ( $m['_seopress_redirections_type'] ?? 301 );
		if ( seos_imp_redirect( $from, (string) ( $m['_seopress_redirections_value'] ?? '' ), $type === 451 ? 410 : $type, $regex, ( $m['_seopress_redirections_enabled'] ?? '' ) === 'yes', 'SEOPress' ) ) $nr++;
	}

	return array(
		__( 'Datos de entradas copiados', 'tidy-seo' ) => $n_post,
		__( 'Datos de términos copiados', 'tidy-seo' ) => $n_term,
		__( 'Plantillas y ajustes', 'tidy-seo' ) => is_array( $tit ) ? seos_imp_si() : __( 'no', 'tidy-seo' ),
		__( 'Redirecciones nuevas', 'tidy-seo' ) => $nr,
	);
}

/* ══ Redirection ════════════════════════════════════════════════ */

function seos_import_redirection( $simular = true ) {
	global $wpdb;
	$ti = $wpdb->prefix . 'redirection_items';
	$tg = $wpdb->prefix . 'redirection_groups';
	$tl = $wpdb->prefix . 'redirection_404';
	$res = array( '_hay' => false );
	if ( ! seos_table_exists( $ti ) ) return $res;

	$grupos = seos_table_exists( $tg ) ? "LEFT JOIN {$tg} g ON g.id = i.group_id" : '';
	$rows   = $wpdb->get_results( "SELECT i.*" . ( $grupos ? ', g.status gstatus' : '' ) . " FROM {$ti} i {$grupos} ORDER BY i.position, i.id" );
	$validas = array();
	$cond    = 0;
	$otras   = 0;
	foreach ( $rows as $r ) {
		if ( $r->match_type !== 'url' ) { $cond++; continue; }   // por referer, idioma, sesión…: la suite no las tiene
		if ( $r->action_type === 'url' ) $validas[] = $r;
		elseif ( $r->action_type === 'error' && (int) $r->action_code === 410 ) $validas[] = $r;
		else $otras++;                                             // 404 forzado, «no hacer nada», aleatoria…
	}
	$n_log = seos_table_exists( $tl ) ? (int) $wpdb->get_var( "SELECT COUNT(DISTINCT url) FROM {$tl}" ) : 0;
	$res = array(
		__( 'Redirecciones', 'tidy-seo' ) => count( $validas ),
		__( 'Condicionales (por referer, idioma, sesión…): no se importan', 'tidy-seo' ) => $cond,
		__( 'Otras acciones (404, aleatoria, no hacer nada): no se importan', 'tidy-seo' ) => $otras,
		__( 'URLs del registro de 404', 'tidy-seo' ) => $n_log,
	);
	$res['_hay'] = $validas || $n_log;
	if ( $simular || ! $res['_hay'] ) return $res;
	if ( ! function_exists( 'seos_rdm_table' ) ) {
		return array( __( 'Error', 'tidy-seo' ) => __( 'Enciende antes el módulo de redirecciones.', 'tidy-seo' ) );
	}

	$nr = 0;
	foreach ( $validas as $r ) {
		$md     = json_decode( (string) $r->match_data, true );
		$regex  = (int) $r->regex === 1;
		$from   = $regex ? seos_imp_regex( $r->url, ! empty( $md['source']['flag_case'] ) ) : (string) $r->url;
		$type   = $r->action_type === 'error' ? 410 : (int) $r->action_code;
		$activa = $r->status === 'enabled' && ( ! isset( $r->gstatus ) || $r->gstatus !== 'disabled' );
		$nota   = 'Redirection' . ( $r->title ? ': ' . $r->title : '' );
		if ( seos_imp_redirect( $from, (string) $r->action_data, $type, $regex, $activa, $nota, (int) $r->last_count ) ) $nr++;
	}

	/* El registro de 404 de Redirection guarda cada visita; la suite, una
	 * fila por URL con su cuenta. */
	$nl = 0;
	if ( $n_log ) {
		$dst = seos_rdm_table( SEOS_RDM_TABLE_LOG );
		$nl  = (int) $wpdb->query( "INSERT INTO {$dst} (url, referrer, user_agent, hits, first_seen, last_seen)
			SELECT LEFT(url, 500), LEFT(MAX(referrer), 500), LEFT(MAX(agent), 500), COUNT(*), MIN(created), MAX(created)
			FROM {$tl} GROUP BY url
			ON DUPLICATE KEY UPDATE hits = VALUES(hits), last_seen = GREATEST(last_seen, VALUES(last_seen))" );
	}

	return array(
		__( 'Redirecciones nuevas', 'tidy-seo' ) => $nr,
		__( 'Ya existían (no se duplican)', 'tidy-seo' ) => count( $validas ) - $nr,
		__( 'URLs del registro de 404', 'tidy-seo' ) => $n_log,
	);
}
