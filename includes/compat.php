<?php
/**
 * Convivencia con otros plugins durante la migración.
 *
 * RANK MATH ACTIVO
 * Por defecto la suite ESPERA: no imprime metas, ni sitemaps, ni
 * robots.txt, para que no salga nada duplicado. Así se puede instalar,
 * importar y revisar sin tocar lo que ve Google. Con «Tomar el control»
 * (ajustes generales) la suite imprime y Rank Math calla aunque siga
 * activo; sirve para probar en producción con vuelta atrás inmediata.
 *
 * FILTROS DE RANK MATH
 * Muchos temas y plugins ajustan el SEO con los filtros rank_math/*. La
 * suite los aplica también (ajuste «rankmath_filters»), así que lo que
 * esos filtros decían se sigue cumpliendo al quitar Rank Math, sin tocar
 * el tema. Así un tema que se apoyaba en Rank Math puede cambiar de plugin
 * sin reescribir sus parches.
 *
 * REDIRECT MANAGER E INTERNAL LINKING CHECKER ACTIVOS
 * Sus módulos aquí llevan otros prefijos y no chocan, pero hacerlo todo
 * dos veces no tiene sentido: se avisa para importar y desactivarlos.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ¿Imprime la suite metas, sitemaps y robots.txt en esta petición? */
function seos_should_output() {
	if ( ! seos_rankmath_active() ) return true;
	return (bool) seos_get( 'general', 'takeover' );
}

/* Con «Tomar el control», Rank Math no imprime nada en el <head>. */
add_action( 'wp', function () {
	if ( ! seos_rankmath_active() || ! seos_get( 'general', 'takeover' ) ) return;
	remove_all_actions( 'rank_math/head' );
	/* Su título lo pisa el de la suite: pre_get_document_title va a 999. */
} );

/* Atajo para aplicar un filtro de Rank Math si el ajuste lo permite. */
function seos_rm_filter( $hook, $value, ...$args ) {
	if ( ! seos_get( 'general', 'rankmath_filters' ) ) return $value;
	if ( ! has_filter( $hook ) ) return $value;
	return apply_filters( $hook, $value, ...$args );
}

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) return;

	$avisos = array();
	if ( seos_rankmath_active() && ! seos_get( 'general', 'takeover' ) ) {
		$avisos[] = sprintf(
			/* translators: %s = enlace a herramientas */
			__( '<strong>Tidy SEO está en espera</strong> porque Rank Math sigue activo: no imprime metas, sitemaps ni robots.txt para no duplicar nada. Cuando hayas <a href="%s">importado sus datos</a>, desactiva Rank Math (o activa «Tomar el control» en los ajustes generales).', 'tidy-seo' ),
			esc_url( admin_url( 'admin.php?page=seo-suite-tools' ) )
		);
	}
	if ( function_exists( 'rdm_router' ) && seos_module_active( 'redirects' ) ) {
		$avisos[] = __( '<strong>Redirect Manager sigue activo</strong> a la vez que el módulo de redirecciones. Importa sus redirecciones desde Tidy SEO → Herramientas y desactívalo: con los dos encendidos, cada redirección se comprueba dos veces.', 'tidy-seo' );
	}
	if ( class_exists( 'ILC_Plugin' ) && seos_module_active( 'internal-links' ) ) {
		$avisos[] = __( '<strong>Internal Linking Checker sigue activo</strong> a la vez que el módulo de enlazado interno. Desactívalo: los dos indexarían el contenido por separado.', 'tidy-seo' );
	}
	foreach ( $avisos as $a ) {
		echo '<div class="notice notice-warning"><p>' . wp_kses_post( $a ) . '</p></div>';
	}
} );
