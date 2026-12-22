<?php
/**
 * Variables de plantilla: %title%, %sep%, %sitename%…
 *
 * Son las mismas que usa Rank Math, para que las plantillas importadas
 * funcionen sin tocarlas. Una variable que no aplica en el contexto
 * (p. ej. %page% fuera de una paginación) se queda vacía, y después se
 * limpian los espacios y separadores que sobran.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_replace_vars( $tpl, $ctx = array() ) {
	if ( ! is_string( $tpl ) || strpos( $tpl, '%' ) === false ) return is_string( $tpl ) ? trim( $tpl ) : '';

	$sep = (string) seos_get( 'titles', 'separator', '-' );
	$obj = isset( $ctx['object'] ) ? $ctx['object'] : null;

	$vars = array(
		'sep'          => $sep,
		'sitename'     => (string) seos_get( 'titles', 'site_name' ),
		'sitedesc'     => (string) get_bloginfo( 'description' ),
		'currentyear'  => wp_date( 'Y' ),
		'currentmonth' => wp_date( 'F' ),
		'page'         => seos_var_page(),
		'search_query' => get_search_query( false ),
	);

	if ( $obj instanceof WP_Post ) {
		$vars['title']           = get_the_title( $obj );
		$vars['excerpt']         = seos_excerpt( $obj );
		$vars['excerpt_only']    = has_excerpt( $obj ) ? wp_strip_all_tags( $obj->post_excerpt ) : '';
		$vars['date']            = get_the_date( '', $obj );
		$vars['modified']        = get_the_modified_date( '', $obj );
		$vars['name']            = get_the_author_meta( 'display_name', $obj->post_author );
		$vars['category']        = seos_primary_term_name( $obj, 'category' );
		$vars['focuskw']         = (string) get_post_meta( $obj->ID, '_seos_keyword', true );
		$vars['seo_title']       = (string) get_post_meta( $obj->ID, '_seos_title', true );
		$vars['seo_description'] = (string) get_post_meta( $obj->ID, '_seos_desc', true );
		$pto = get_post_type_object( $obj->post_type );
		$vars['pt_single'] = $pto ? $pto->labels->singular_name : '';
		$vars['pt_plural'] = $pto ? $pto->labels->name : '';
	} elseif ( $obj instanceof WP_Term ) {
		$vars['term']             = $obj->name;
		$vars['title']            = $obj->name;
		$vars['term_description'] = seos_clean_text( term_description( $obj->term_id, $obj->taxonomy ) );
	} elseif ( $obj instanceof WP_User ) {
		$vars['name']  = $obj->display_name;
		$vars['title'] = $obj->display_name;
		$vars['user_description'] = seos_clean_text( get_the_author_meta( 'description', $obj->ID ) );
	} elseif ( $obj instanceof WP_Post_Type ) {
		$vars['pt_plural'] = $obj->labels->name;
		$vars['pt_single'] = $obj->labels->singular_name;
		$vars['title']     = $obj->labels->name;
	}

	if ( is_date() ) {
		$vars['date'] = seos_archive_date();
	}

	$vars = apply_filters( 'seos/vars', $vars, $ctx );

	$out = preg_replace_callback( '/%([a-z_]+)(?:\([^)]*\))?%/i', function ( $m ) use ( $vars ) {
		$k = strtolower( $m[1] );
		return array_key_exists( $k, $vars ) ? (string) $vars[ $k ] : '';
	}, $tpl );

	return seos_tidy( $out, $sep );
}

/* Quita espacios dobles y separadores que se quedan colgando cuando una
 * variable sale vacía («Mi web  - » → «Mi web»). */
function seos_tidy( $s, $sep ) {
	$s = preg_replace( '/\s+/u', ' ', (string) $s );
	if ( $sep !== '' ) {
		$q = preg_quote( $sep, '/' );
		$s = preg_replace( '/(\s*' . $q . '\s*){2,}/u', ' ' . $sep . ' ', $s );
		$s = preg_replace( '/^\s*' . $q . '\s*|\s*' . $q . '\s*$/u', '', $s );
	}
	return trim( $s );
}

function seos_clean_text( $html ) {
	$t = wp_strip_all_tags( strip_shortcodes( (string) $html ), true );
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ) );
}

/* El extracto, con el mismo criterio que Rank Math (para que lo
 * importado salga igual): el escrito a mano; si no, el primer párrafo que
 * contenga la palabra clave; si no, el primer párrafo. Los encabezados y
 * los shortcodes no cuentan. El recorte a 160 va aparte (seos_truncate),
 * sobre la descripción ya montada. */
function seos_excerpt( $post ) {
	if ( post_password_required( $post ) ) return '';
	if ( has_excerpt( $post ) ) return wp_strip_all_tags( $post->post_excerpt );
	if ( empty( $post->post_content ) ) return '';

	$c = preg_replace( '/<!--[\s\S]*?-->/u', '', $post->post_content );
	$c = wpautop( strip_shortcodes( $c ) );
	$c = wp_kses( $c, array( 'p' => array() ) );
	$c = preg_replace( '/<p[^>]*>(\s|&nbsp;)*<\/p>/', '', $c );

	/* Mismo patrón que Rank Math, sin el modificador s: un párrafo que
	 * ocupa varias líneas (texto con <br>) no cuenta, y se pasa al
	 * siguiente. Si no, el extracto importado no saldría igual. */
	$kw = trim( (string) strtok( (string) get_post_meta( $post->ID, '_seos_keyword', true ), ',' ) );
	if ( $kw !== '' && preg_match( '/<p>(.*' . preg_quote( $kw, '/' ) . '.*)<\/p>/iu', $c, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '/<p>(.*)<\/p>/iu', $c, $m ) ) {
		return $m[1];
	}
	return seos_clean_text( $post->post_content );
}

/* Recorte de Rank Math: a $len caracteres y, si había más, hasta el último
 * espacio, quitando la última palabra. */
function seos_truncate( $s, $len = 160 ) {
	$s   = wp_strip_all_tags( (string) $s, true );
	$cut = mb_substr( $s, 0, $len );
	$cut = preg_replace( '/&[^;\s]{0,6}$/', '', $cut );
	if ( $s !== $cut ) {
		$sp  = mb_strrpos( trim( $cut ), ' ' );
		$cut = mb_substr( $s, 0, $sp === false ? $len : $sp );
	}
	return $cut;
}

function seos_var_page() {
	$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	if ( $paged < 2 ) return '';
	global $wp_query;
	$max = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0;
	/* translators: 1: página actual, 2: total */
	return $max > 1 ? sprintf( __( 'Página %1$d de %2$d', 'tidy-seo' ), $paged, $max ) : sprintf( __( 'Página %d', 'tidy-seo' ), $paged );
}

function seos_archive_date() {
	if ( is_day() )   return get_the_date();
	if ( is_month() ) return get_the_date( 'F Y' );
	if ( is_year() )  return get_the_date( 'Y' );
	return '';
}

/* Categoría principal (la marcada en la caja de la suite o la importada
 * de Rank Math), o la primera. */
function seos_primary_term_name( $post, $tax ) {
	$id = (int) get_post_meta( $post->ID, '_seos_primary_' . $tax, true );
	if ( $id ) {
		$t = get_term( $id, $tax );
		if ( $t && ! is_wp_error( $t ) ) return $t->name;
	}
	$terms = get_the_terms( $post, $tax );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
}
