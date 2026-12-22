<?php
/**
 * Registro de módulos.
 *
 * Cada módulo es una carpeta en modules/ con un archivo de entrada. Solo
 * se carga si está activo: un módulo apagado no cuesta ni una línea.
 *
 * Un módulo puede declarar:
 *   'activate'   función que se llama al encenderlo (crear tablas, cron…)
 *   'deactivate' función que se llama al apagarlo (quitar cron…). Nunca
 *                borra datos: eso solo lo hace uninstall.php.
 *   'core'       true = siempre activo, sin interruptor.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_modules_registry() {
	/* Nombres y descripciones sin __(): el registro se consulta en
	 * plugins_loaded, antes de que WordPress deje cargar traducciones.
	 * Se traducen al pintarlos (seos_page_modules). */
	$m = array(
		'meta' => array(
			'name'    => 'Títulos y metas',
			'desc'    => 'Título, meta description, canonical, robots, Open Graph y Twitter de cada página. Una sola fuente, y se ve de dónde sale cada valor.',
			'icon'    => 'A',
			'page'    => 'seo-suite-meta',
			'file'    => 'meta/meta.php',
			'core'    => true,
			'default' => true,
		),
		'sitemap' => array(
			'name'    => 'Sitemaps',
			'desc'    => 'sitemap_index.xml con las mismas URLs que Rank Math. Saca solo lo que lleva noindex o redirige, y admite las rutas propias del tema.',
			'icon'    => 'dashicons-networking',
			'page'    => 'seo-suite-sitemap',
			'file'    => 'sitemap/sitemap.php',
			'default' => true,
			'activate'=> 'seos_sitemap_activate',
		),
		'robots' => array(
			'name'    => 'robots.txt',
			'desc'    => 'Editor del robots.txt virtual con comprobaciones: CSS o JS bloqueados, línea del sitemap, archivo físico que lo tapa.',
			'icon'    => 'dashicons-media-text',
			'page'    => 'seo-suite-robots',
			'file'    => 'robots-txt/robots-txt.php',
			'default' => true,
		),
		'redirects' => array(
			'name'    => 'Redirecciones y 404',
			'desc'    => '301, 302, 307, 308 y 410, con comodines y regex, registro de 404 y redirección automática al cambiar un slug.',
			'icon'    => 'dashicons-randomize',
			'page'    => 'seo-suite-redirects',
			'replaces'=> 'Redirect Manager',
			'file'    => 'redirects/redirects.php',
			'default' => true,
			'activate'=> 'seos_rdm_activate',
		),
		'schema' => array(
			'name'    => 'Schema',
			'desc'    => 'Lee cada página como la ve Google, reconoce sus bloques JSON-LD (los del tema y los de cualquier plugin), los valida y te deja editarlos, desactivarlos o añadir otros sin tocar el tema.',
			'icon'    => 'dashicons-editor-code',
			'page'    => 'seo-suite-schema',
			'file'    => 'schema/schema.php',
			'default' => true,
			'activate'=> 'seos_schema_activate',
		),
		'images' => array(
			'name'    => 'Imágenes',
			'desc'    => 'El peso, las dimensiones, el formato, el alt y los metadatos (también la ubicación GPS) de cada imagen de la biblioteca, con el alt editable en la propia lista, y las imágenes de cada página sin alt o sin width y height. Optimiza: WebP y peso máximo al subir, y compactar las ya publicadas por tandas, con copia en ZIP para volver atrás.',
			'icon'    => 'dashicons-format-image',
			'page'    => 'seo-suite-images',
			'file'    => 'images/images.php',
			'default' => true,
			'activate'  => 'seos_img_activate',
			'deactivate'=> 'seos_img_deactivate',
		),
		'blog-image' => array(
			'name'    => 'Imagen del blog',
			'desc'    => 'Plantillas para la imagen de cada post: subes el diseño sin texto (SVG, PNG, JPG o WebP), colocas los textos arrastrándolos y en cada post solo cambias lo que dicen. Se genera al momento, se guarda en Medios y puede quedar como imagen destacada.',
			'icon'    => 'dashicons-format-gallery',
			'page'    => 'seo-suite-blog-image',
			'file'    => 'blog-image/blog-image.php',
			'default' => false,
		),
		'audit' => array(
			'name'    => 'Inspector y auditoría',
			'desc'    => 'Un botón «SEO» en la barra de admin de cada página con lo que decide la suite y lo que recibe Google, y una auditoría periódica de todo el sitemap: noindex o redirecciones dentro, canonical a otra URL, etiquetas duplicadas, enlaces rotos…',
			'icon'    => 'dashicons-search',
			'page'    => 'seo-suite-audit',
			'file'    => 'audit/audit.php',
			'default' => true,
			'activate'  => 'seos_audit_activate',
			'deactivate'=> 'seos_audit_deactivate',
		),
		'internal-links' => array(
			'name'    => 'Enlazado interno',
			'desc'    => 'Audita el enlazado interno y propone enlaces por las palabras clave de cada página (y, si lo activas, por parecido de contenido).',
			'icon'    => 'dashicons-admin-links',
			'page'    => 'seo-suite-links',
			'replaces'=> 'Internal Linking Checker',
			'file'    => 'internal-links/internal-links.php',
			'default' => false,
			'activate'  => 'seos_ilc_module_activate',
			'deactivate'=> 'seos_ilc_module_deactivate',
		),
	);
	return apply_filters( 'seos/modules', $m );
}

function seos_active_modules() {
	$reg    = seos_modules_registry();
	$stored = get_option( 'seos_modules', null );
	if ( ! is_array( $stored ) ) {
		$stored = array();
		foreach ( $reg as $id => $m ) {
			if ( ! empty( $m['default'] ) ) $stored[] = $id;
		}
	}
	foreach ( $reg as $id => $m ) {
		if ( ! empty( $m['core'] ) && ! in_array( $id, $stored, true ) ) $stored[] = $id;
	}
	return array_values( array_intersect( $stored, array_keys( $reg ) ) );
}

function seos_module_active( $id ) {
	return in_array( $id, seos_active_modules(), true );
}

function seos_load_module_file( $id ) {
	$reg = seos_modules_registry();
	if ( empty( $reg[ $id ] ) ) return false;
	$file = SEOS_DIR . 'modules/' . $reg[ $id ]['file'];
	if ( ! file_exists( $file ) ) return false;
	require_once $file;
	return true;
}

function seos_load_modules() {
	foreach ( seos_active_modules() as $id ) {
		seos_load_module_file( $id );
	}
	/* Las 301 de las imágenes pasadas a WebP siguen sirviéndose con el módulo
	 * Imágenes apagado: sus archivos viejos ya no existen. Solo si se creó
	 * alguna (opción autocargada, sin consulta de más). */
	if ( ! seos_module_active( 'images' ) && get_option( 'seos_img_301' ) ) require_once SEOS_DIR . 'modules/images/servir-301.php';
	do_action( 'seos/modules_loaded' );
}

/**
 * Enciende o apaga un módulo y llama a su activate/deactivate.
 * Devuelve true si cambió algo.
 */
function seos_set_module( $id, $on ) {
	$reg = seos_modules_registry();
	if ( empty( $reg[ $id ] ) || ! empty( $reg[ $id ]['core'] ) ) return false;

	$active = seos_active_modules();
	$is_on  = in_array( $id, $active, true );
	if ( $on === $is_on ) return false;

	if ( $on ) {
		$active[] = $id;
		update_option( 'seos_modules', array_values( array_unique( $active ) ) );
		seos_load_module_file( $id );
		if ( ! empty( $reg[ $id ]['activate'] ) && function_exists( $reg[ $id ]['activate'] ) ) {
			call_user_func( $reg[ $id ]['activate'] );
		}
	} else {
		if ( ! empty( $reg[ $id ]['deactivate'] ) ) {
			seos_load_module_file( $id );
			if ( function_exists( $reg[ $id ]['deactivate'] ) ) call_user_func( $reg[ $id ]['deactivate'] );
		}
		update_option( 'seos_modules', array_values( array_diff( $active, array( $id ) ) ) );
	}
	/* Los sitemaps y otras rutas dependen de qué módulos hay. */
	update_option( 'seos_flush_rewrite', 1 );
	return true;
}
