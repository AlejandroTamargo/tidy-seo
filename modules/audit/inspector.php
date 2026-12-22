<?php
/**
 * Inspector: botón «SEO» en la barra de admin de cualquier página del
 * front, solo para administradores.
 *
 * Al pintar la página ya se sabe lo que decidió la suite (seos_resolve):
 * título, descripción, canonical, robots y Open Graph, cada uno con su
 * fuente. Eso va en la página como JSON. Al abrir el panel se pide por
 * AJAX la comprobación en vivo (lo que recibe Google sin sesión), que es
 * la que caza lo que imprimen otros: dos meta robots, dos canonical…
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_inspector_on() {
	return ! is_admin() && is_admin_bar_showing() && current_user_can( 'manage_options' );
}

add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! seos_inspector_on() ) return;
	$fila = seos_inspector_last_row( seos_audit_path( seos_inspector_current_url() ) );
	$tono = $fila ? ( $fila['err'] ? 'mal' : ( $fila['warn'] ? 'regular' : 'bien' ) ) : 'nada';
	$bar->add_node( array(
		'id'    => 'seos-inspector',
		'title' => '<span class="seos-insp-dot is-' . $tono . '" aria-hidden="true"></span>' . esc_html__( 'SEO', 'tidy-seo' ),
		'href'  => '#seos-inspect',
		'meta'  => array( 'title' => __( 'Inspector SEO de esta página', 'tidy-seo' ) ),
	) );
}, 90 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! seos_inspector_on() ) return;
	wp_enqueue_style( 'seos-inspector', SEOS_AUDIT_URL . 'assets/inspector.css', array(), (string) filemtime( __DIR__ . '/assets/inspector.css' ) );
	wp_enqueue_script( 'seos-inspector', SEOS_AUDIT_URL . 'assets/inspector.js', array(), (string) filemtime( __DIR__ . '/assets/inspector.js' ), true );
	wp_localize_script( 'seos-inspector', 'seosInspector', array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'seos_audit' ),
		't'     => seos_inspector_strings(),
	) );
} );

/* La URL que se está viendo, sin query de seguimiento. */
function seos_inspector_current_url() {
	$h   = wp_parse_url( home_url() );
	$url = $h['scheme'] . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' ) . (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
	return remove_query_arg( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid' ), $url );
}

function seos_inspector_last_row( $path ) {
	global $wpdb;
	static $cache = array();
	if ( ! array_key_exists( $path, $cache ) ) {
		$cache[ $path ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . seos_audit_table() . ' WHERE path_hash = %s', md5( $path ) ), ARRAY_A );
	}
	return $cache[ $path ];
}

/* Lo que sabe la suite de esta petición, para el panel. */
function seos_inspector_data() {
	$r    = seos_resolve();
	$url  = seos_inspector_current_url();
	$path = seos_audit_path( $url );
	$ctx  = seos_context();
	$obj  = $ctx['object'] ?? null;
	$robots = implode( ', ', array_values( (array) $r['robots'] ) );

	$edit = '';
	if ( $obj instanceof WP_Post ) $edit = (string) get_edit_post_link( $obj->ID, 'raw' );
	if ( $obj instanceof WP_Term ) $edit = (string) get_edit_term_link( $obj->term_id, $obj->taxonomy );

	$src = (array) $r['sources'];
	$d = array(
		'url'      => $url,
		'path'     => $path,
		'context'  => $ctx['type'],
		'standby'  => function_exists( 'seos_should_output' ) && ! seos_should_output(),
		'sitemap'  => function_exists( 'seos_sitemap_parts' ) ? isset( seos_audit_sitemap_urls()[ $path ] ) : null,
		'meta'     => array(
			array( 'k' => 'title',     'label' => __( 'Título', 'tidy-seo' ),      'v' => (string) $r['title'],     'src' => $src['title'] ?? '',     'len' => mb_strlen( (string) $r['title'] ) ),
			array( 'k' => 'desc',      'label' => __( 'Descripción', 'tidy-seo' ), 'v' => (string) $r['desc'],      'src' => $src['desc'] ?? '',      'len' => mb_strlen( (string) $r['desc'] ) ),
			array( 'k' => 'canonical', 'label' => __( 'Canonical', 'tidy-seo' ),   'v' => (string) $r['canonical'], 'src' => $src['canonical'] ?? '', 'self' => $r['canonical'] === '' ? null : seos_audit_same_url( $r['canonical'], $url ) ),
			array( 'k' => 'robots',    'label' => __( 'Robots', 'tidy-seo' ),      'v' => $robots,                  'src' => $src['robots'] ?? '',    'noindex' => ( $r['robots']['index'] ?? '' ) === 'noindex' ),
		),
		'og'       => array(
			'title' => (string) ( $r['og']['og:title'] ?? '' ),
			'desc'  => (string) ( $r['og']['og:description'] ?? '' ),
			'image' => (string) ( $r['og']['og:image'] ?? '' ),
		),
		'links'    => array_filter( array(
			'editar'     => $edit,
			'schema'     => function_exists( 'seos_schema_path' ) ? admin_url( 'admin.php?page=seo-suite-schema&url=' . rawurlencode( $path ) ) : '',
			'redirigir'  => function_exists( 'seos_rdm_table' ) ? admin_url( 'admin.php?page=seo-suite-redirects&from=' . rawurlencode( $path ) ) : '',
			'auditoria'  => admin_url( 'admin.php?page=seo-suite-audit&ver=url&q=' . rawurlencode( $path ) ),
			'google'     => 'https://search.google.com/test/rich-results?url=' . rawurlencode( $url ),
			'pagespeed'  => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $url ),
		) ),
	);

	$fila = seos_inspector_last_row( $path );
	if ( $fila ) {
		$d['audit'] = array(
			'when'   => human_time_diff( strtotime( $fila['checked_at'] . ' UTC' ) ),
			'issues' => (array) json_decode( (string) $fila['issues'], true ),
		);
	}
	return $d;
}

add_action( 'wp_footer', function () {
	if ( ! seos_inspector_on() ) return;
	echo '<script type="application/json" id="seos-insp-data">' . wp_json_encode( seos_inspector_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
}, 5 ); // antes que los scripts del pie (20): el JS los lee al abrir, pero mejor ya presentes

/* Comprobación en vivo de una URL (también la usa la pantalla de la
 * auditoría para revisar una URL suelta). */
add_action( 'wp_ajax_seos_audit_url', function () {
	check_ajax_referer( 'seos_audit', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'msg' => __( 'No autorizado', 'tidy-seo' ) ), 403 );
	$url = esc_url_raw( (string) wp_unslash( $_POST['url'] ?? '' ) );
	if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		wp_send_json_error( array( 'msg' => __( 'Solo se pueden revisar URLs de esta web.', 'tidy-seo' ) ) );
	}
	$url = strtok( $url, '#' );
	$in  = isset( seos_audit_sitemap_urls()[ seos_audit_path( $url ) ] );
	$r   = seos_audit_check_url( $url, $in, 0 );
	$f   = $r['facts'];
	wp_send_json_success( array(
		'code'       => $f['code'],
		'ms'         => $f['ms'],
		'location'   => $f['location'] ?? '',
		'error'      => $f['error'] ?? '',
		'titles'     => $f['titles'] ?? array(),
		'descs'      => $f['descs'] ?? array(),
		'robots'     => $f['robots'] ?? array(),
		'xrobots'    => $f['xrobots'] ?? '',
		'canonicals' => $f['canonicals'] ?? array(),
		'h1'         => $f['h1'] ?? array(),
		'schema'     => $f['schema'] ?? null,
		'links'      => count( $r['links'] ),
		'in_sitemap' => $in,
		'issues'     => $r['issues'],
	) );
} );

function seos_inspector_strings() {
	return array(
		'titulo'      => __( 'Inspector SEO', 'tidy-seo' ),
		'cerrar'      => __( 'Cerrar', 'tidy-seo' ),
		'decide'      => __( 'Lo que decide la suite', 'tidy-seo' ),
		'fuente'      => __( 'de', 'tidy-seo' ),
		'plantilla'   => __( 'plantilla', 'tidy-seo' ),
		'vacio'       => __( '(vacío)', 'tidy-seo' ),
		'car'         => __( 'car.', 'tidy-seo' ),
		'esta'        => __( 'esta misma URL', 'tidy-seo' ),
		'otra'        => __( 'apunta a otra URL', 'tidy-seo' ),
		'noindex'     => __( 'No se indexa', 'tidy-seo' ),
		'enSitemap'   => __( 'En el sitemap', 'tidy-seo' ),
		'noSitemap'   => __( 'No está en el sitemap', 'tidy-seo' ),
		'standby'     => __( 'Rank Math está activo y la suite está en espera: estos valores no se imprimen.', 'tidy-seo' ),
		'redes'       => __( 'Redes sociales', 'tidy-seo' ),
		'google'      => __( 'Lo que recibe Google (sin sesión)', 'tidy-seo' ),
		'comprobando' => __( 'Comprobando…', 'tidy-seo' ),
		'repetir'     => __( 'Volver a comprobar', 'tidy-seo' ),
		'etiquetas'   => __( 'Etiquetas en el HTML', 'tidy-seo' ),
		'sinProblemas'=> __( 'Sin problemas', 'tidy-seo' ),
		'enlacesInt'  => __( 'enlaces internos', 'tidy-seo' ),
		'bloques'     => __( 'bloques de schema', 'tidy-seo' ),
		'ultima'      => __( 'Última auditoría: hace %s', 'tidy-seo' ),
		'acciones'    => array(
			'editar'    => __( 'Editar', 'tidy-seo' ),
			'schema'    => __( 'Schema', 'tidy-seo' ),
			'redirigir' => __( 'Crear redirección', 'tidy-seo' ),
			'auditoria' => __( 'En la auditoría', 'tidy-seo' ),
			'google'    => __( 'Prueba de Google', 'tidy-seo' ),
			'pagespeed' => __( 'PageSpeed', 'tidy-seo' ),
		),
		'error'       => __( 'No se ha podido comprobar', 'tidy-seo' ),
	);
}
