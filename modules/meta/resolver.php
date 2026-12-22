<?php
/**
 * El resolver: decide UNA VEZ el título, la descripción, el canonical, el
 * robots y el Open Graph de la petición actual, y apunta de dónde sale
 * cada valor (para el inspector y para la caja del editor).
 *
 * Prioridad de cada valor, de más a menos:
 *   1. filtro seos/data   — lo que diga el tema para esta petición (rutas
 *                           propias, páginas virtuales)
 *   2. filtros rank_math/* — si el tema o un plugin los usa (compat)
 *   3. el campo de la propia entrada, término o autor
 *   4. la plantilla del tipo de contenido
 *   5. el valor por defecto del sitio
 *
 * Robots internamente va con la forma de Rank Math: un array asociativo
 * ['index' => 'index|noindex', 'follow' => 'follow|nofollow',
 *  'max-snippet' => 'max-snippet:-1', …]. Así sus filtros funcionan tal
 * cual.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_resolve() {
	static $r = null;
	if ( $r !== null ) return $r;

	$ctx = seos_context();
	$r   = array(
		'context'   => $ctx['type'],
		'title'     => '',
		'desc'      => '',
		'canonical' => '',
		'robots'    => array( 'index' => 'index', 'follow' => 'follow' ),
		'og'        => array(),
		'twitter'   => array(),
		'sources'   => array(),
	);

	seos_resolve_title_desc( $r, $ctx );
	seos_resolve_robots( $r, $ctx );
	seos_resolve_canonical( $r, $ctx );

	/* 1 · Lo que el tema declare para esta petición. Puede devolver
	 *     cualquier clave: title, desc, canonical, robots (array o
	 *     cadena), og_image… Lo que devuelva gana. */
	$antes = $r;
	$r = apply_filters( 'seos/data', $r, $ctx );
	foreach ( array( 'title', 'desc', 'canonical', 'robots' ) as $k ) {
		if ( $r[ $k ] !== $antes[ $k ] ) $r['sources'][ $k ] = 'filtro seos/data';
	}
	if ( is_string( $r['robots'] ) ) $r['robots'] = seos_robots_from_list( seos_robots_normalize( $r['robots'] ) );

	/* 2 · Filtros de Rank Math que use el tema (compatibilidad). */
	$t = seos_rm_filter( 'rank_math/frontend/title', $r['title'] );
	if ( $t !== $r['title'] ) { $r['title'] = $t; $r['sources']['title'] = 'filtro rank_math/frontend/title'; }
	$d = seos_rm_filter( 'rank_math/frontend/description', $r['desc'] );
	if ( $d !== $r['desc'] ) { $r['desc'] = $d; $r['sources']['desc'] = 'filtro rank_math/frontend/description'; }
	$c = seos_rm_filter( 'rank_math/frontend/canonical', $r['canonical'] );
	if ( $c !== $r['canonical'] ) { $r['canonical'] = $c; $r['sources']['canonical'] = 'filtro rank_math/frontend/canonical'; }
	$ro = seos_rm_filter( 'rank_math/frontend/robots', $r['robots'] );
	if ( $ro !== $r['robots'] ) { $r['robots'] = is_array( $ro ) ? $ro : seos_robots_from_list( seos_robots_normalize( $ro ) ); $r['sources']['robots'] = 'filtro rank_math/frontend/robots'; }

	/* Robots avanzados (max-snippet…) solo si se indexa: con noindex no
	 * aportan nada, y Rank Math tampoco los pone. */
	if ( ( $r['robots']['index'] ?? 'index' ) === 'index' ) {
		foreach ( (array) seos_get( 'titles', 'robots_advanced' ) as $k => $v ) {
			if ( ! isset( $r['robots'][ $k ] ) && $v !== '' ) $r['robots'][ $k ] = $k . ':' . $v;
		}
	}

	/* Una página que no se indexa no necesita canonical: Rank Math no lo
	 * pone, y dejarlo mandaría una señal contradictoria. */
	if ( ( $r['robots']['index'] ?? 'index' ) === 'noindex' && empty( $r['sources']['canonical'] ) ) {
		$r['canonical'] = '';
	}

	seos_resolve_social( $r, $ctx );
	$r = apply_filters( 'seos/resolved', $r, $ctx );
	return $r;
}

/* Qué se está viendo, y el objeto al que pertenece. */
function seos_context() {
	$obj = get_queried_object();
	if ( is_404() )                                 return array( 'type' => '404', 'object' => null );
	if ( is_search() )                              return array( 'type' => 'search', 'object' => null );
	if ( is_front_page() && is_home() )             return array( 'type' => 'home', 'object' => null );
	if ( is_front_page() )                          return array( 'type' => 'front', 'object' => $obj );
	if ( is_home() )                                return array( 'type' => 'blog', 'object' => $obj instanceof WP_Post ? $obj : null );
	if ( is_singular() )                            return array( 'type' => 'singular', 'object' => $obj );
	if ( is_category() || is_tag() || is_tax() )    return array( 'type' => 'term', 'object' => $obj );
	if ( is_author() )                              return array( 'type' => 'author', 'object' => $obj );
	if ( is_post_type_archive() )                   return array( 'type' => 'pt_archive', 'object' => $obj );
	if ( is_date() )                                return array( 'type' => 'date', 'object' => null );
	return array( 'type' => 'other', 'object' => $obj );
}

function seos_resolve_title_desc( &$r, $ctx ) {
	$obj   = $ctx['object'];
	$set   = seos_get( 'titles' );
	$title = $desc = '';
	$src_t = $src_d = 'plantilla';

	switch ( $ctx['type'] ) {
		case 'home':
			$title = $set['home_title'];
			$desc  = $set['home_desc'];
			break;

		case 'front':
		case 'blog':
		case 'singular':
			if ( $obj instanceof WP_Post ) {
				$pt    = isset( $set['post_types'][ $obj->post_type ] ) ? $set['post_types'][ $obj->post_type ] : array();
				$mt    = (string) get_post_meta( $obj->ID, '_seos_title', true );
				$md    = (string) get_post_meta( $obj->ID, '_seos_desc', true );
				$title = $mt !== '' ? $mt : ( $pt['title'] ?? '%title% %sep% %sitename%' );
				$desc  = $md !== '' ? $md : ( $pt['desc'] ?? '%excerpt%' );
				if ( $mt !== '' ) $src_t = 'la entrada';
				if ( $md !== '' ) $src_d = 'la entrada';
				/* Sin descripción propia pero con extracto escrito a mano: el
				 * extracto, entero (como Rank Math). */
				elseif ( $obj->post_excerpt !== '' && ! post_password_required( $obj ) ) { $desc = wp_strip_all_tags( $obj->post_excerpt ); $src_d = 'el extracto'; }
				/* Portada estática sin título propio: el de la portada. */
				if ( $ctx['type'] === 'front' && $mt === '' ) { $title = $set['home_title']; }
				if ( $ctx['type'] === 'front' && $md === '' && $set['home_desc'] !== '' ) { $desc = $set['home_desc']; }
			}
			break;

		case 'term':
			if ( $obj instanceof WP_Term ) {
				$tx    = isset( $set['taxonomies'][ $obj->taxonomy ] ) ? $set['taxonomies'][ $obj->taxonomy ] : array();
				$mt    = (string) get_term_meta( $obj->term_id, '_seos_title', true );
				$md    = (string) get_term_meta( $obj->term_id, '_seos_desc', true );
				$title = $mt !== '' ? $mt : ( $tx['title'] ?? '%term% %sep% %sitename%' );
				$desc  = $md !== '' ? $md : ( $tx['desc'] ?? '%term_description%' );
				if ( $mt !== '' ) $src_t = 'el término';
				if ( $md !== '' ) $src_d = 'el término';
			}
			break;

		case 'author':
			$title = $set['author_title'];
			$desc  = $obj instanceof WP_User ? (string) get_user_meta( $obj->ID, '_seos_desc', true ) : '';
			break;

		case 'pt_archive':
			$title = '%pt_plural% %page% %sep% %sitename%';
			break;

		case 'date':
			$title = $set['date_title'];
			break;

		case 'search':
			$title = $set['search_title'];
			break;

		case '404':
			$title = $set['404_title'];
			break;

		default:
			$title = '%title% %sep% %sitename%';
	}

	$vctx = array( 'object' => $obj );
	$r['title'] = seos_replace_vars( $title, $vctx );
	$r['desc']  = seos_replace_vars( $desc, $vctx );
	if ( $src_d === 'plantilla' && $r['desc'] !== '' ) $r['desc'] = seos_truncate( $r['desc'], 160 );
	/* Respaldo: el nombre del sitio. NO wp_get_document_title(), que
	 * vuelve a pasar por pre_get_document_title y acabaría aquí otra vez. */
	if ( $r['title'] === '' ) { $r['title'] = (string) seos_get( 'titles', 'site_name' ); $src_t = 'nombre del sitio'; }
	$r['sources']['title'] = $src_t;
	$r['sources']['desc']  = $src_d;
}

function seos_resolve_robots( &$r, $ctx ) {
	$set  = seos_get( 'titles' );
	$obj  = $ctx['object'];
	$list = array();
	$src  = 'por defecto';

	switch ( $ctx['type'] ) {
		case 'front':
		case 'blog':
		case 'singular':
			if ( $obj instanceof WP_Post ) {
				$m = get_post_meta( $obj->ID, '_seos_robots', true );
				if ( ! empty( $m ) ) { $list = seos_robots_normalize( $m ); $src = 'la entrada'; }
				elseif ( isset( $set['post_types'][ $obj->post_type ]['robots'] ) ) { $list = $set['post_types'][ $obj->post_type ]['robots']; $src = 'plantilla'; }
			}
			break;
		case 'term':
			if ( $obj instanceof WP_Term ) {
				$m = get_term_meta( $obj->term_id, '_seos_robots', true );
				if ( ! empty( $m ) ) { $list = seos_robots_normalize( $m ); $src = 'el término'; }
				elseif ( isset( $set['taxonomies'][ $obj->taxonomy ]['robots'] ) ) { $list = $set['taxonomies'][ $obj->taxonomy ]['robots']; $src = 'plantilla'; }
				if ( $set['noindex_empty_tax'] && (int) $obj->count === 0 ) { $list[] = 'noindex'; $src = 'término vacío'; }
			}
			break;
		case 'author':
			$list = (array) $set['author_robots']; $src = 'plantilla';
			break;
		case 'date':
			$list = (array) $set['date_robots']; $src = 'plantilla';
			break;
		case 'search':
			if ( $set['noindex_search'] ) { $list = array( 'noindex' ); $src = 'búsquedas'; }
			break;
		case '404':
			$list = array( 'noindex' ); $src = '404';
			break;
	}

	/* «Disuadir a los motores de búsqueda» en Ajustes → Lectura manda. */
	if ( ! get_option( 'blog_public' ) ) { $list = array( 'noindex', 'nofollow' ); $src = 'Ajustes → Lectura'; }

	$r['robots'] = seos_robots_from_list( $list );
	$r['sources']['robots'] = $src;
}

/* ['noindex','nofollow','noarchive'] → forma de Rank Math. */
function seos_robots_from_list( $list ) {
	$out = array( 'index' => 'index', 'follow' => 'follow' );
	foreach ( (array) $list as $k => $v ) {
		if ( is_string( $k ) ) { $out[ $k ] = $v; continue; }
		$v = strtolower( trim( (string) $v ) );
		if ( $v === 'noindex' || $v === 'index' )        $out['index']  = $v;
		elseif ( $v === 'nofollow' || $v === 'follow' )  $out['follow'] = $v;
		elseif ( $v !== '' )                             $out[ strtok( $v, ':' ) ] = $v;
	}
	return $out;
}

function seos_resolve_canonical( &$r, $ctx ) {
	$obj   = $ctx['object'];
	$paged = max( 1, (int) get_query_var( 'paged' ) );
	$url   = '';
	$src   = 'automático';

	switch ( $ctx['type'] ) {
		case 'home':
		case 'front':
			$url = home_url( '/' );
			if ( $ctx['type'] === 'front' && $obj instanceof WP_Post ) {
				$m = (string) get_post_meta( $obj->ID, '_seos_canonical', true );
				if ( $m !== '' ) { $url = $m; $src = 'la entrada'; }
			}
			break;
		case 'blog':
		case 'singular':
			if ( $obj instanceof WP_Post ) {
				$m = (string) get_post_meta( $obj->ID, '_seos_canonical', true );
				if ( $m !== '' ) { $url = $m; $src = 'la entrada'; }
				else $url = $ctx['type'] === 'blog' ? get_permalink( $obj ) : wp_get_canonical_url( $obj );
			} elseif ( $ctx['type'] === 'blog' ) {
				$url = home_url( '/' );
			}
			break;
		case 'term':
			if ( $obj instanceof WP_Term ) {
				$m = (string) get_term_meta( $obj->term_id, '_seos_canonical', true );
				$url = $m !== '' ? $m : get_term_link( $obj );
				if ( $m !== '' ) $src = 'el término';
			}
			break;
		case 'author':
			if ( $obj instanceof WP_User ) $url = get_author_posts_url( $obj->ID );
			break;
		case 'pt_archive':
			if ( $obj instanceof WP_Post_Type ) $url = get_post_type_archive_link( $obj->name );
			break;
	}

	if ( is_wp_error( $url ) ) $url = '';
	/* Archivos paginados: la página en la que se está. */
	if ( $url && $paged > 1 && in_array( $ctx['type'], array( 'blog', 'term', 'author', 'pt_archive', 'home' ), true ) ) {
		$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
	}
	$r['canonical'] = $url ? seos_clean_url( $url ) : '';
	$r['sources']['canonical'] = $src;
}

/* Quita los parámetros de seguimiento. */
function seos_clean_url( $url ) {
	$url = remove_query_arg( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', '_ga' ), $url );
	return $url;
}

function seos_resolve_social( &$r, $ctx ) {
	$obj  = $ctx['object'];
	$set  = seos_get( 'titles' );
	$is_p = $obj instanceof WP_Post && in_array( $ctx['type'], array( 'singular', 'front', 'blog' ), true );

	$og_t = $is_p ? (string) get_post_meta( $obj->ID, '_seos_og_title', true ) : '';
	$og_d = $is_p ? (string) get_post_meta( $obj->ID, '_seos_og_desc', true ) : '';

	$img = '';
	if ( $is_p ) {
		$img = (string) get_post_meta( $obj->ID, '_seos_og_image', true );
		if ( $img === '' && has_post_thumbnail( $obj ) ) $img = (string) get_the_post_thumbnail_url( $obj, 'full' );
	}
	if ( $img === '' ) $img = (string) $set['og_default_image'];

	$og = array(
		'og:locale'      => get_locale(),
		'og:type'        => ( $ctx['type'] === 'singular' && $obj instanceof WP_Post && $obj->post_type === 'post' ) ? 'article' : 'website',
		'og:title'       => $og_t !== '' ? $og_t : $r['title'],
		'og:description' => $og_d !== '' ? $og_d : $r['desc'],
		'og:url'         => $r['canonical'] ? $r['canonical'] : ( $is_p ? get_permalink( $obj ) : '' ),
		'og:site_name'   => (string) $set['site_name'],
	);
	if ( $is_p && $og['og:type'] === 'article' ) {
		$og['article:published_time'] = get_post_time( 'c', true, $obj );
		$og['article:modified_time']  = get_post_modified_time( 'c', true, $obj );
	}
	if ( $img !== '' ) $og['og:image'] = $img;
	if ( $og['og:url'] === '' && $ctx['type'] === 'search' ) $og['og:url'] = get_search_link();
	$og['og:url'] = seos_rm_filter( 'rank_math/opengraph/url', $og['og:url'] );

	$tw = array(
		'twitter:card'        => (string) $set['twitter_card'],
		'twitter:title'       => (string) ( $is_p ? get_post_meta( $obj->ID, '_seos_tw_title', true ) : '' ) ?: $og['og:title'],
		'twitter:description' => (string) ( $is_p ? get_post_meta( $obj->ID, '_seos_tw_desc', true ) : '' ) ?: $og['og:description'],
	);
	if ( $img !== '' ) $tw['twitter:image'] = $img;
	if ( $set['twitter_site'] !== '' ) $tw['twitter:site'] = $set['twitter_site'];

	$r['og']      = array_filter( $og, 'strlen' );
	$r['twitter'] = array_filter( $tw, 'strlen' );
}
