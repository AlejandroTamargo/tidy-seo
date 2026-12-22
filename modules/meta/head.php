<?php
/**
 * Imprime el <head> a partir del resolver, y quita lo que WordPress pone
 * por su cuenta y duplicaría (canonical, robots, shortlink).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp', function () {
	if ( is_admin() || ! seos_should_output() ) return;

	remove_action( 'wp_head', 'rel_canonical' );
	remove_action( 'wp_head', 'wp_robots', 1 );
	remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
	remove_action( 'wp_head', 'noindex', 1 );

	/* Prioridad 15, la misma que Rank Math: los temas que fijan su
	 * propio título con un filtro posterior lo siguen haciendo. */
	/* WordPress imprime tal cual lo que devuelve este filtro (solo escapa
	 * su propio título), y el título puede llevar %search_query%. */
	add_filter( 'pre_get_document_title', function () {
		$r = seos_resolve();
		return esc_html( $r['title'] );
	}, 15 );

	add_action( 'wp_head', 'seos_print_head', 1 );
} );

function seos_print_head() {
	$r   = seos_resolve();
	$out = array();

	/* El título de redes es el título final de la página, después de los
	 * filtros del tema (que pueden ir detrás del de la suite), salvo que
	 * la entrada tenga uno propio para redes. */
	$doc = wp_get_document_title();
	if ( $doc !== '' ) {
		if ( isset( $r['og']['og:title'] ) && $r['og']['og:title'] === $r['title'] ) $r['og']['og:title'] = $doc;
		if ( isset( $r['twitter']['twitter:title'] ) && $r['twitter']['twitter:title'] === $r['title'] ) $r['twitter']['twitter:title'] = $doc;
	}

	if ( $r['desc'] !== '' ) {
		$out[] = '<meta name="description" content="' . esc_attr( $r['desc'] ) . '"/>';
	}
	$out[] = '<meta name="robots" content="' . esc_attr( implode( ', ', array_values( $r['robots'] ) ) ) . '"/>';
	if ( $r['canonical'] !== '' ) {
		$out[] = '<link rel="canonical" href="' . esc_url( $r['canonical'] ) . '" />';
	}
	foreach ( $r['og'] as $k => $v ) {
		$out[] = '<meta property="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '" />';
	}
	foreach ( $r['twitter'] as $k => $v ) {
		$out[] = '<meta name="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '" />';
	}

	$set = seos_get( 'titles' );
	foreach ( array( 'google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'yandex' => 'yandex-verification' ) as $k => $name ) {
		if ( ! empty( $set[ 'verify_' . $k ] ) ) {
			$out[] = '<meta name="' . $name . '" content="' . esc_attr( $set[ 'verify_' . $k ] ) . '" />';
		}
	}

	echo "\n<!-- Tidy SEO -->\n" . implode( "\n", $out ) . "\n<!-- /Tidy SEO -->\n";
}

/* Adjuntos: a su entrada (o a la portada si no tienen), como Rank Math.
 * Una página por cada imagen subida es contenido vacío para Google. */
add_action( 'template_redirect', function () {
	if ( ! seos_should_output() ) return;
	$set = seos_get( 'titles' );

	if ( is_attachment() && $set['attachment_redirect'] ) {
		$p = get_queried_object();
		$to = ( $p instanceof WP_Post && $p->post_parent ) ? get_permalink( $p->post_parent ) : home_url( '/' );
		wp_safe_redirect( $to, 301 );
		exit;
	}
	if ( is_date() && $set['disable_date'] ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
	if ( is_author() && $set['disable_author'] ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}, 2 );
