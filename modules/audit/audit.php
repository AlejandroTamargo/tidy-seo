<?php
/**
 * Módulo «Inspector y auditoría».
 *
 * EL MOTOR
 * seos_audit_check_url() pide una URL como Google (sin sesión, sin seguir
 * redirecciones), lee su HTML y apunta lo que de verdad lleva: cuántos
 * <title>, meta robots y canonical hay, qué dicen, el H1, el schema y los
 * enlaces internos. Sobre eso pasan las comprobaciones. Lo usan las dos
 * herramientas:
 *
 *   · el INSPECTOR (inspector.php): un botón «SEO» en la barra de admin de
 *     cualquier página. Enseña lo que decidió la suite y de dónde sale cada
 *     valor, y al abrirlo comprueba en vivo lo que recibe Google.
 *   · la AUDITORÍA (admin.php): recorre por cron todas las URLs del
 *     sitemap y las que enlazan, y avisa de lo que falla agrupado por
 *     problema: noindex o redirecciones dentro del sitemap, canonical a
 *     otra URL, etiquetas duplicadas, títulos repetidos, enlaces rotos o
 *     que redirigen, páginas indexables fuera del sitemap…
 *
 * CÓMO SE RECORRE
 * Por tandas: cada pasada del cron (o del navegador, si la pantalla está
 * abierta) revisa URLs durante unos segundos y programa la siguiente. Así
 * no hay peticiones largas ni hace falta un cron de verdad.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_AUDIT_TABLE', 'seos_audit' );
define( 'SEOS_AUDIT_URL',   SEOS_URL . 'modules/audit/' );
define( 'SEOS_AUDIT_EXTRA', 300 ); // páginas enlazadas fuera del sitemap que se revisan, como mucho

require_once __DIR__ . '/inspector.php';
if ( is_admin() ) require_once __DIR__ . '/admin.php';

function seos_audit_table() {
	global $wpdb;
	return $wpdb->prefix . SEOS_AUDIT_TABLE;
}

function seos_audit_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = seos_audit_table();
	dbDelta( "CREATE TABLE {$t} (
		id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		path       VARCHAR(500) NOT NULL,
		path_hash  CHAR(32) NOT NULL,
		url        VARCHAR(1000) NOT NULL,
		run_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		in_sitemap TINYINT(1) NOT NULL DEFAULT 0,
		code       SMALLINT NOT NULL DEFAULT 0,
		data       LONGTEXT NULL,
		links      LONGTEXT NULL,
		issues     LONGTEXT NULL,
		err        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		warn       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		checked_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY path_hash (path_hash),
		KEY run_id (run_id)
	) {$wpdb->get_charset_collate()};" );
	seos_audit_schedule();
}

function seos_audit_deactivate() {
	wp_clear_scheduled_hook( 'seos_audit_cron' );
	wp_clear_scheduled_hook( 'seos_audit_tick' );
}

function seos_audit_settings() {
	$s = get_option( 'seos_audit', array() );
	return array_merge( array( 'freq' => 'weekly', 'email' => 0 ), is_array( $s ) ? $s : array() );
}

function seos_audit_schedule() {
	wp_clear_scheduled_hook( 'seos_audit_cron' );
	$f = seos_audit_settings()['freq'];
	if ( in_array( $f, array( 'daily', 'weekly' ), true ) ) {
		/* De madrugada, hora de la web. */
		$cuando = strtotime( 'tomorrow 04:00', current_time( 'timestamp' ) ) - ( (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		wp_schedule_event( $cuando, $f, 'seos_audit_cron' );
	}
}

add_action( 'seos_audit_cron', 'seos_audit_start' );
add_action( 'seos_audit_tick', function () { seos_audit_tick( 20 ); } );

/* ── URLs ──────────────────────────────────────────────────── */

/* Ruta relativa a la portada, sin query ni barra final (la misma forma
 * que usan Schema y Search Console). */
function seos_audit_path( $url ) {
	$p    = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( $home !== '' && strpos( $p, $home ) === 0 ) $p = substr( $p, strlen( $home ) );
	return '/' . trim( $p, '/' );
}

/* Para comparar URLs: sin esquema, en minúsculas el host, sin barra final
 * ni fragmento. */
function seos_audit_same_url( $a, $b ) {
	$n = function ( $u ) {
		$p = wp_parse_url( (string) $u );
		if ( empty( $p['host'] ) ) return '';
		return strtolower( $p['host'] ) . untrailingslashit( $p['path'] ?? '' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
	};
	return $n( $a ) === $n( $b );
}

/* Las URLs del sitemap (las del tema incluidas): ruta => URL. */
function seos_audit_sitemap_urls() {
	$out = array();
	if ( ! function_exists( 'seos_sitemap_parts' ) ) return $out;
	foreach ( seos_sitemap_parts() as $entries ) {
		foreach ( (array) $entries as $e ) {
			$loc = is_array( $e ) ? ( $e['loc'] ?? ( $e[0] ?? '' ) ) : '';
			if ( $loc ) $out[ seos_audit_path( $loc ) ] = $loc;
		}
	}
	return $out;
}

/* Las URLs con las que empieza una auditoría. Sin el módulo de sitemaps,
 * la portada y lo publicado. */
function seos_audit_start_urls() {
	$urls = seos_audit_sitemap_urls();
	if ( $urls ) return array_values( $urls );
	$out   = array( home_url( '/' ) );
	$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
	foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => 1000, 'fields' => 'ids' ) ) as $id ) {
		$out[] = get_permalink( $id );
	}
	return array_values( array_unique( $out ) );
}

/* ¿Es un enlace a una página de esta web (no a un archivo, al admin…)?
 * Devuelve la URL absoluta sin query ni fragmento, o ''. */
function seos_audit_internal( $href, $base ) {
	$href = trim( html_entity_decode( (string) $href, ENT_QUOTES ) );
	if ( $href === '' || $href[0] === '#' || preg_match( '#^(mailto|tel|javascript|data):#i', $href ) ) return '';
	$abs = WP_Http::make_absolute_url( $href, $base );
	$p   = wp_parse_url( $abs );
	if ( empty( $p['host'] ) || strtolower( $p['host'] ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) return '';
	$path = $p['path'] ?? '/';
	if ( preg_match( '#/(wp-admin|wp-json|wp-content|wp-includes|feed|cdn-cgi)(/|$)|/wp-login\.php|/xmlrpc\.php#i', $path ) ) return '';
	if ( preg_match( '#\.(jpe?g|png|gif|webp|avif|svg|pdf|zip|mp3|mp4|xml|txt|css|js|ico|woff2?)$#i', $path ) ) return '';
	return ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . $path;
}

/* ── Leer una página ───────────────────────────────────────── */

function seos_audit_fetch( $url ) {
	$t0  = microtime( true );
	$res = wp_remote_get( $url, array(
		'timeout'     => 20,
		'redirection' => 0,
		'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
		'user-agent'  => 'Mozilla/5.0 (compatible; Tidy-SEO-Audit/' . SEOS_VERSION . ')',
	) );
	$f = array( 'url' => $url, 'path' => seos_audit_path( $url ), 'ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) );
	if ( is_wp_error( $res ) ) {
		$f['code']  = 0;
		$f['error'] = $res->get_error_message();
		return $f;
	}
	$f['code'] = (int) wp_remote_retrieve_response_code( $res );
	$loc = wp_remote_retrieve_header( $res, 'location' );
	if ( $loc ) $f['location'] = WP_Http::make_absolute_url( is_array( $loc ) ? end( $loc ) : $loc, $url );
	$xr = wp_remote_retrieve_header( $res, 'x-robots-tag' );
	$f['xrobots'] = strtolower( is_array( $xr ) ? implode( ', ', $xr ) : (string) $xr );
	$tipo = (string) wp_remote_retrieve_header( $res, 'content-type' );
	if ( $f['code'] === 200 && ( $tipo === '' || stripos( $tipo, 'html' ) !== false ) ) {
		$f = array_merge( $f, seos_audit_parse( wp_remote_retrieve_body( $res ), $url ) );
	}
	return $f;
}

/* Lo que lleva el HTML. Se cuentan las etiquetas, no solo se leen: dos
 * meta robots o dos canonical son justo lo que hay que cazar. */
function seos_audit_parse( $html, $url ) {
	$f = array(
		'titles' => array(), 'descs' => array(), 'robots' => array(), 'canonicals' => array(),
		'og_title' => '', 'og_image' => '', 'h1' => array(), 'links' => array(),
		'schema' => array( 'n' => 0, 'invalid' => 0, 'types' => array(), 'issues' => array() ),
	);
	if ( trim( (string) $html ) === '' ) return $f;

	$prev = libxml_use_internal_errors( true );
	$doc  = new DOMDocument();
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$xp = new DOMXPath( $doc );

	foreach ( $xp->query( '//title[not(ancestor::svg)]' ) as $n ) $f['titles'][] = trim( preg_replace( '/\s+/u', ' ', $n->textContent ) );
	foreach ( $xp->query( '//meta' ) as $n ) {
		$name = strtolower( $n->getAttribute( 'name' ) );
		$prop = strtolower( $n->getAttribute( 'property' ) );
		$cont = trim( $n->getAttribute( 'content' ) );
		if ( $name === 'description' ) $f['descs'][] = $cont;
		if ( $name === 'robots' || $name === 'googlebot' ) $f['robots'][] = strtolower( $cont );
		if ( $prop === 'og:title' && $f['og_title'] === '' ) $f['og_title'] = $cont;
		if ( $prop === 'og:image' && $f['og_image'] === '' ) $f['og_image'] = $cont;
	}
	foreach ( $xp->query( '//link[@rel]' ) as $n ) {
		if ( in_array( 'canonical', preg_split( '/\s+/', strtolower( $n->getAttribute( 'rel' ) ) ), true ) ) {
			$f['canonicals'][] = WP_Http::make_absolute_url( trim( $n->getAttribute( 'href' ) ), $url );
		}
	}
	foreach ( $xp->query( '//h1' ) as $n ) $f['h1'][] = wp_html_excerpt( trim( preg_replace( '/\s+/u', ' ', $n->textContent ) ), 120, '…' );

	/* Las imágenes: si llevan alt (null = sin el atributo; «» = decorativa,
	 * que es válido) y si llevan width y height (sin ellos, la página salta
	 * al cargar). Las de 1 px (píxeles de seguimiento) no cuentan. */
	$f['imgs'] = array();
	foreach ( $xp->query( '//img' ) as $n ) {
		if ( count( $f['imgs'] ) >= 150 ) break;
		$src = trim( $n->getAttribute( 'src' ) ?: $n->getAttribute( 'data-src' ) );
		if ( $src === '' || strpos( $src, 'data:' ) === 0 || $n->getAttribute( 'width' ) === '1' ) continue;
		$f['imgs'][] = array(
			's' => WP_Http::make_absolute_url( $src, $url ),
			'a' => $n->hasAttribute( 'alt' ) ? trim( $n->getAttribute( 'alt' ) ) : null,
			'd' => ( $n->hasAttribute( 'width' ) && $n->hasAttribute( 'height' ) ) ? 1 : 0,
		);
	}

	$links = array();
	foreach ( $xp->query( '//a[@href]' ) as $n ) {
		$rel = strtolower( $n->getAttribute( 'rel' ) );
		$abs = seos_audit_internal( $n->getAttribute( 'href' ), $url );
		if ( $abs !== '' && strpos( $rel, 'nofollow' ) === false ) $links[ $abs ] = 1;
	}
	unset( $links[ $url ] );
	$f['links'] = array_keys( $links );

	/* Schema: con el módulo de Schema, su validador; si no, solo si el
	 * JSON se puede leer. */
	if ( function_exists( 'seos_schema_extract' ) ) {
		if ( ! function_exists( 'seos_schema_validate' ) ) require_once SEOS_DIR . 'modules/schema/scan.php';
		$datos   = array();
		$bloques = seos_schema_extract( $html );
		/* Las huellas de cada bloque: con ellas Schema sabe qué bloques
		 * salen iguales en varias páginas (los globales). */
		if ( function_exists( 'seos_schema_record' ) ) seos_schema_record( seos_audit_path( $url ), $html, $bloques );
		foreach ( $bloques as $b ) {
			$f['schema']['n']++;
			if ( ! is_array( $b['data'] ) ) { $f['schema']['invalid']++; continue; }
			$datos[] = $b['data'];
			$f['schema']['types'] = array_merge( $f['schema']['types'], seos_schema_types( $b['data'] ) );
			foreach ( seos_schema_validate( $b['data'] ) as $i ) $f['schema']['issues'][] = $i;
		}
		foreach ( seos_schema_page_issues( $datos ) as $i ) $f['schema']['issues'][] = $i;
	} else {
		foreach ( $xp->query( '//script[@type="application/ld+json"]' ) as $n ) {
			$f['schema']['n']++;
			if ( ! is_array( json_decode( trim( $n->textContent ), true ) ) ) $f['schema']['invalid']++;
		}
	}
	$f['schema']['types'] = array_values( array_unique( $f['schema']['types'] ) );
	return $f;
}

function seos_audit_noindex( $f ) {
	foreach ( (array) ( $f['robots'] ?? array() ) as $r ) if ( strpos( $r, 'noindex' ) !== false || strpos( $r, 'none' ) !== false ) return true;
	return strpos( (string) ( $f['xrobots'] ?? '' ), 'noindex' ) !== false;
}

/* ── Comprobaciones ────────────────────────────────────────── */

/* Qué es cada problema: título del grupo, gravedad por defecto y orden. */
function seos_audit_rules() {
	return array(
		'http'             => array( 'error', __( 'La URL no responde 200', 'tidy-seo' ) ),
		'redirige'         => array( 'error', __( 'Está en el sitemap pero redirige', 'tidy-seo' ) ),
		'noindex_sitemap'  => array( 'error', __( 'noindex dentro del sitemap', 'tidy-seo' ) ),
		'canonical_otra'   => array( 'error', __( 'El canonical apunta a otra URL', 'tidy-seo' ) ),
		'canonical_varios' => array( 'error', __( 'Más de un canonical', 'tidy-seo' ) ),
		'robots_varios'    => array( 'error', __( 'Más de una meta robots', 'tidy-seo' ) ),
		'title_falta'      => array( 'error', __( 'Sin título', 'tidy-seo' ) ),
		'title_varios'     => array( 'error', __( 'Más de un <title>', 'tidy-seo' ) ),
		'desc_varias'      => array( 'error', __( 'Más de una meta description', 'tidy-seo' ) ),
		'schema_json'      => array( 'error', __( 'Schema con JSON roto', 'tidy-seo' ) ),
		'schema'           => array( 'error', __( 'Errores de schema', 'tidy-seo' ) ),
		'enlace_roto'      => array( 'error', __( 'Enlaces internos rotos', 'tidy-seo' ) ),
		'enlace_redirige'  => array( 'aviso', __( 'Enlaces internos a URLs que redirigen', 'tidy-seo' ) ),
		'fuera_sitemap'    => array( 'aviso', __( 'Páginas indexables que no están en el sitemap', 'tidy-seo' ) ),
		'title_dup'        => array( 'aviso', __( 'Título repetido en varias páginas', 'tidy-seo' ) ),
		'desc_dup'         => array( 'aviso', __( 'Descripción repetida en varias páginas', 'tidy-seo' ) ),
		'canonical_falta'  => array( 'aviso', __( 'Sin canonical', 'tidy-seo' ) ),
		'desc_falta'       => array( 'aviso', __( 'Sin meta description', 'tidy-seo' ) ),
		'title_largo'      => array( 'aviso', __( 'Título demasiado largo', 'tidy-seo' ) ),
		'title_corto'      => array( 'aviso', __( 'Título demasiado corto', 'tidy-seo' ) ),
		'desc_larga'       => array( 'aviso', __( 'Descripción demasiado larga', 'tidy-seo' ) ),
		'desc_corta'       => array( 'aviso', __( 'Descripción demasiado corta', 'tidy-seo' ) ),
		'h1_falta'         => array( 'aviso', __( 'Sin H1', 'tidy-seo' ) ),
		'h1_varios'        => array( 'aviso', __( 'Más de un H1', 'tidy-seo' ) ),
		'schema_aviso'     => array( 'aviso', __( 'Avisos de schema', 'tidy-seo' ) ),
		'og_image'         => array( 'aviso', __( 'Sin imagen para redes (og:image)', 'tidy-seo' ) ),
		'img_sin_alt'      => array( 'aviso', __( 'Imágenes sin alt', 'tidy-seo' ) ),
		'img_sin_dim'      => array( 'aviso', __( 'Imágenes sin width y height', 'tidy-seo' ) ),
		'lento'            => array( 'aviso', __( 'Respuesta lenta', 'tidy-seo' ) ),
	);
}

function seos_audit_issue( $id, $msg, $nivel = null ) {
	$r = seos_audit_rules();
	return array( 'id' => $id, 'nivel' => $nivel ?: ( $r[ $id ][0] ?? 'aviso' ), 'msg' => $msg );
}

/* Lo que se puede saber mirando una sola página. Lo que necesita las demás
 * (repetidos, enlaces, fuera del sitemap) va en seos_audit_finish(). */
function seos_audit_page_checks( $f, $in_sitemap ) {
	$o = array();
	if ( ! empty( $f['error'] ) ) return array( seos_audit_issue( 'http', sprintf( __( 'No responde: %s', 'tidy-seo' ), $f['error'] ) ) );

	if ( $f['code'] >= 300 && $f['code'] < 400 ) {
		if ( $in_sitemap ) $o[] = seos_audit_issue( 'redirige', sprintf( __( 'Redirige (%1$d) a %2$s. Saca la URL del sitemap o quita la redirección.', 'tidy-seo' ), $f['code'], $f['location'] ?? '?' ) );
		return $o;
	}
	if ( $f['code'] !== 200 ) {
		return array( seos_audit_issue( 'http', sprintf( __( 'Responde %d.', 'tidy-seo' ), $f['code'] ) ) );
	}

	$noindex = seos_audit_noindex( $f );
	if ( $noindex && $in_sitemap ) $o[] = seos_audit_issue( 'noindex_sitemap', __( 'Lleva noindex pero está en el sitemap: le pides a Google que la rastree y que no la indexe.', 'tidy-seo' ) );
	if ( count( $f['robots'] ) > 1 ) $o[] = seos_audit_issue( 'robots_varios', sprintf( __( 'Hay %1$d meta robots: %2$s. Google se queda con la más restrictiva.', 'tidy-seo' ), count( $f['robots'] ), '«' . implode( '», «', $f['robots'] ) . '»' ) );

	$nc = count( $f['canonicals'] );
	if ( $nc > 1 ) {
		$o[] = seos_audit_issue( 'canonical_varios', sprintf( __( 'Hay %1$d canonical: %2$s. Con varios, Google los ignora todos.', 'tidy-seo' ), $nc, implode( ', ', array_unique( $f['canonicals'] ) ) ) );
	} elseif ( $nc === 1 && ! seos_audit_same_url( $f['canonicals'][0], $f['url'] ) && ! $noindex ) {
		$o[] = seos_audit_issue( 'canonical_otra', sprintf( __( 'El canonical es %s: Google indexará esa otra URL en lugar de esta.', 'tidy-seo' ), $f['canonicals'][0] ), $in_sitemap ? 'error' : 'aviso' );
	} elseif ( $nc === 0 && ! $noindex ) {
		$o[] = seos_audit_issue( 'canonical_falta', __( 'No tiene canonical.', 'tidy-seo' ) );
	}

	$nt = count( $f['titles'] );
	$t  = $f['titles'][0] ?? '';
	if ( $nt === 0 || $t === '' ) $o[] = seos_audit_issue( 'title_falta', __( 'No tiene <title>.', 'tidy-seo' ) );
	if ( $nt > 1 ) $o[] = seos_audit_issue( 'title_varios', sprintf( __( 'Hay %d etiquetas <title>.', 'tidy-seo' ), $nt ) );
	if ( $t !== '' && mb_strlen( $t ) > 65 ) $o[] = seos_audit_issue( 'title_largo', sprintf( __( '%d caracteres: Google lo cortará.', 'tidy-seo' ), mb_strlen( $t ) ) );
	if ( $t !== '' && mb_strlen( $t ) < 20 ) $o[] = seos_audit_issue( 'title_corto', sprintf( __( '%d caracteres: aprovecha para decir de qué va.', 'tidy-seo' ), mb_strlen( $t ) ) );

	if ( ! $noindex ) {
		$nd = count( $f['descs'] );
		$d  = $f['descs'][0] ?? '';
		if ( $nd === 0 || $d === '' ) $o[] = seos_audit_issue( 'desc_falta', __( 'No tiene meta description: Google se inventará una.', 'tidy-seo' ) );
		if ( $nd > 1 ) $o[] = seos_audit_issue( 'desc_varias', sprintf( __( 'Hay %d meta description.', 'tidy-seo' ), $nd ) );
		if ( $d !== '' && mb_strlen( $d ) > 165 ) $o[] = seos_audit_issue( 'desc_larga', sprintf( __( '%d caracteres: se cortará.', 'tidy-seo' ), mb_strlen( $d ) ) );
		if ( $d !== '' && mb_strlen( $d ) < 70 ) $o[] = seos_audit_issue( 'desc_corta', sprintf( __( '%d caracteres.', 'tidy-seo' ), mb_strlen( $d ) ) );
		if ( ! count( $f['h1'] ) ) $o[] = seos_audit_issue( 'h1_falta', __( 'No tiene H1.', 'tidy-seo' ) );
		if ( count( $f['h1'] ) > 1 ) $o[] = seos_audit_issue( 'h1_varios', sprintf( __( 'Hay %1$d H1: %2$s', 'tidy-seo' ), count( $f['h1'] ), '«' . implode( '», «', array_slice( $f['h1'], 0, 3 ) ) . '»' ) );
		if ( $f['og_image'] === '' ) $o[] = seos_audit_issue( 'og_image', __( 'Al compartirla en redes saldrá sin imagen.', 'tidy-seo' ) );
	}

	$sin_alt = array();
	$sin_dim = array();
	foreach ( (array) ( $f['imgs'] ?? array() ) as $img ) {
		$nombre = wp_basename( (string) wp_parse_url( $img['s'], PHP_URL_PATH ) );
		if ( $img['a'] === null ) $sin_alt[ $nombre ] = 1;
		if ( ! $img['d'] ) $sin_dim[ $nombre ] = 1;
	}
	if ( $sin_alt ) $o[] = seos_audit_issue( 'img_sin_alt', sprintf( _n( '%1$d imagen sin atributo alt: %2$s', '%1$d imágenes sin atributo alt: %2$s', count( $sin_alt ), 'tidy-seo' ), count( $sin_alt ), seos_audit_list( array_keys( $sin_alt ), 4 ) ) );
	if ( $sin_dim ) $o[] = seos_audit_issue( 'img_sin_dim', sprintf( _n( '%1$d imagen sin width y height (la página salta al cargar): %2$s', '%1$d imágenes sin width y height (la página salta al cargar): %2$s', count( $sin_dim ), 'tidy-seo' ), count( $sin_dim ), seos_audit_list( array_keys( $sin_dim ), 4 ) ) );

	if ( $f['schema']['invalid'] ) $o[] = seos_audit_issue( 'schema_json', sprintf( _n( '%d bloque JSON-LD no se puede leer: Google lo ignora.', '%d bloques JSON-LD no se pueden leer: Google los ignora.', $f['schema']['invalid'], 'tidy-seo' ), $f['schema']['invalid'] ) );
	foreach ( $f['schema']['issues'] as $i ) {
		$o[] = seos_audit_issue( $i['nivel'] === 'error' ? 'schema' : 'schema_aviso', $i['msg'] );
	}
	if ( $f['ms'] > 3000 ) $o[] = seos_audit_issue( 'lento', sprintf( __( 'Ha tardado %s s en responder.', 'tidy-seo' ), number_format_i18n( $f['ms'] / 1000, 1 ) ) );
	return $o;
}

/* Revisa una URL y la guarda. Devuelve los hechos y los problemas. */
function seos_audit_check_url( $url, $in_sitemap, $run_id = 0 ) {
	global $wpdb;
	$f      = seos_audit_fetch( $url );
	$issues = seos_audit_page_checks( $f, $in_sitemap );
	$links  = $f['links'] ?? array();
	unset( $f['links'] );
	$row = array(
		'path'       => $f['path'],
		'path_hash'  => md5( $f['path'] ),
		'url'        => $url,
		'run_id'     => $run_id,
		'in_sitemap' => $in_sitemap ? 1 : 0,
		'code'       => $f['code'],
		'data'       => wp_json_encode( $f ),
		'links'      => wp_json_encode( array_map( 'seos_audit_path', $links ) ),
		'issues'     => wp_json_encode( $issues ),
		'checked_at' => current_time( 'mysql', true ),
	) + seos_audit_count( $issues );
	$t  = seos_audit_table();
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE path_hash = %s", $row['path_hash'] ) );
	if ( $id ) {
		/* Una revisión suelta (el inspector) no cambia de qué pasada es la
		 * fila, para que no la borre la limpieza del final. */
		if ( ! $run_id ) unset( $row['run_id'] );
		$wpdb->update( $t, $row, array( 'id' => $id ) );
	} else {
		$wpdb->insert( $t, $row );
	}
	return array( 'facts' => $f, 'issues' => $issues, 'links' => $links );
}

function seos_audit_count( $issues ) {
	$e = 0; $w = 0;
	foreach ( $issues as $i ) $i['nivel'] === 'error' ? $e++ : $w++;
	return array( 'err' => $e, 'warn' => $w );
}

/* ── La pasada completa ────────────────────────────────────── */

function seos_audit_run() {
	$r = get_option( 'seos_audit_run', array() );
	return is_array( $r ) ? $r : array();
}

function seos_audit_running() {
	$r = seos_audit_run();
	/* Una pasada que lleva 30 minutos sin avanzar se da por muerta. */
	return ! empty( $r['status'] ) && $r['status'] === 'running' && ( time() - (int) $r['touched'] ) < 30 * MINUTE_IN_SECONDS;
}

function seos_audit_start() {
	if ( seos_audit_running() ) return false;
	$queue = seos_audit_start_urls();
	$seen  = array();
	foreach ( $queue as $u ) $seen[ seos_audit_path( $u ) ] = 1;
	update_option( 'seos_audit_run', array(
		'id'      => time(),
		'status'  => 'running',
		'phase'   => 'sitemap',
		'queue'   => $queue,
		'seen'    => $seen,
		'done'    => 0,
		'total'   => count( $queue ),
		'started' => time(),
		'touched' => time(),
	), false );
	delete_transient( 'seos_audit_lock' );
	if ( ! wp_next_scheduled( 'seos_audit_tick' ) ) wp_schedule_single_event( time() + 5, 'seos_audit_tick' );
	return true;
}

/* Revisa URLs durante $budget segundos. La llaman el cron y la pantalla
 * de la auditoría mientras está abierta; el candado evita que se pisen. */
function seos_audit_tick( $budget = 20 ) {
	if ( ! seos_audit_running() || get_transient( 'seos_audit_lock' ) ) return seos_audit_run();
	set_transient( 'seos_audit_lock', 1, 120 );
	$run     = seos_audit_run();
	$sitemap = seos_audit_sitemap_urls();
	$t0      = microtime( true );

	while ( $run['queue'] && ( microtime( true ) - $t0 ) < $budget ) {
		$url = array_shift( $run['queue'] );
		$in  = isset( $sitemap[ seos_audit_path( $url ) ] );
		seos_audit_check_url( $url, $in, $run['id'] );
		$run['done']++;
		$run['touched'] = time();

		/* Acabado el sitemap: las páginas que enlaza y no estaban. */
		if ( ! $run['queue'] && $run['phase'] === 'sitemap' ) {
			$run['phase'] = 'enlaces';
			foreach ( seos_audit_linked_unseen( $run ) as $u ) {
				if ( count( $run['queue'] ) >= SEOS_AUDIT_EXTRA ) break;
				$run['seen'][ seos_audit_path( $u ) ] = 1;
				$run['queue'][] = $u;
			}
			$run['total'] = $run['done'] + count( $run['queue'] );
		}
		update_option( 'seos_audit_run', $run, false );
	}

	if ( ! $run['queue'] ) {
		seos_audit_finish( $run );
		$run = seos_audit_run();
	} elseif ( ! wp_next_scheduled( 'seos_audit_tick' ) ) {
		wp_schedule_single_event( time() + 30, 'seos_audit_tick' );
	}
	delete_transient( 'seos_audit_lock' );
	return $run;
}

/* Enlaces internos de lo revisado que aún no se han visto. */
function seos_audit_linked_unseen( $run ) {
	global $wpdb;
	$out  = array();
	$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT links FROM ' . seos_audit_table() . ' WHERE run_id = %d', $run['id'] ) );
	foreach ( $rows as $json ) {
		foreach ( (array) json_decode( (string) $json, true ) as $p ) {
			if ( ! isset( $run['seen'][ $p ] ) ) $out[ $p ] = home_url( user_trailingslashit( $p ) );
		}
	}
	return array_values( $out );
}

/* Lo que necesita ver todas las páginas: repetidos, enlaces rotos o que
 * redirigen, y páginas indexables que no están en el sitemap. */
function seos_audit_finish( $run ) {
	global $wpdb;
	$t    = seos_audit_table();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE run_id = %d", $run['id'] ), ARRAY_A );
	$hay_sitemap = function_exists( 'seos_sitemap_parts' );

	$estado = array(); // ruta => [código, destino]
	$titles = array();
	$descs  = array();
	$llegan = array(); // ruta => cuántas páginas la enlazan
	foreach ( $rows as &$r ) {
		$r['f'] = json_decode( (string) $r['data'], true );
		$r['i'] = (array) json_decode( (string) $r['issues'], true );
		$r['l'] = (array) json_decode( (string) $r['links'], true );
		$estado[ $r['path'] ] = array( (int) $r['code'], $r['f']['location'] ?? '' );
		foreach ( $r['l'] as $p ) $llegan[ $p ] = ( $llegan[ $p ] ?? 0 ) + 1;
		/* La paginación repite título y descripción a propósito. */
		if ( (int) $r['code'] === 200 && ! seos_audit_noindex( $r['f'] ) && ! preg_match( '#/page/\d+$#', $r['path'] ) ) {
			if ( ! empty( $r['f']['titles'][0] ) ) $titles[ $r['f']['titles'][0] ][] = $r['path'];
			if ( ! empty( $r['f']['descs'][0] ) )  $descs[ $r['f']['descs'][0] ][]   = $r['path'];
		}
	}
	unset( $r );

	foreach ( $rows as $r ) {
		$i = $r['i'];
		$f = $r['f'];
		$paginada = (bool) preg_match( '#/page/\d+$#', $r['path'] );
		if ( (int) $r['code'] === 200 && ! seos_audit_noindex( $f ) ) {
			$otras = $paginada ? array() : array_diff( $titles[ $f['titles'][0] ?? '' ] ?? array(), array( $r['path'] ) );
			if ( $otras ) $i[] = seos_audit_issue( 'title_dup', sprintf( __( 'El mismo título que %s', 'tidy-seo' ), seos_audit_list( $otras ) ) );
			$otras = $paginada ? array() : array_diff( $descs[ $f['descs'][0] ?? '' ] ?? array(), array( $r['path'] ) );
			if ( $otras ) $i[] = seos_audit_issue( 'desc_dup', sprintf( __( 'La misma descripción que %s', 'tidy-seo' ), seos_audit_list( $otras ) ) );

			$canonical_propio = empty( $f['canonicals'] ) || seos_audit_same_url( $f['canonicals'][0], $r['url'] );
			/* La paginación (/page/2) no va en el sitemap, y está bien. */
			if ( $hay_sitemap && ! (int) $r['in_sitemap'] && $canonical_propio && ! preg_match( '#/page/\d+$#', $r['path'] ) ) {
				$i[] = seos_audit_issue( 'fuera_sitemap', sprintf( _n( 'Es indexable y la enlaza %d página, pero no está en el sitemap. Añádela o ponle noindex.', 'Es indexable y la enlazan %d páginas, pero no está en el sitemap. Añádela o ponle noindex.', $llegan[ $r['path'] ] ?? 0, 'tidy-seo' ), $llegan[ $r['path'] ] ?? 0 ) );
			}
		}
		$rotos = array();
		$redir = array();
		foreach ( $r['l'] as $p ) {
			if ( ! isset( $estado[ $p ] ) ) continue;
			list( $code, $dest ) = $estado[ $p ];
			if ( $code >= 400 || $code === 0 ) $rotos[] = $p . ' (' . ( $code ?: '—' ) . ')';
			elseif ( $code >= 300 ) $redir[] = $p . ' → ' . seos_audit_path( $dest );
		}
		if ( $rotos ) $i[] = seos_audit_issue( 'enlace_roto', sprintf( __( 'Enlaza a: %s', 'tidy-seo' ), seos_audit_list( $rotos, 8 ) ) );
		if ( $redir ) $i[] = seos_audit_issue( 'enlace_redirige', sprintf( __( 'Enlaza a URLs que redirigen; cambia el enlace por el destino: %s', 'tidy-seo' ), seos_audit_list( $redir, 8 ) ) );

		usort( $i, function ( $a, $b ) { return strcmp( $b['nivel'], $a['nivel'] ); } ); // errores primero
		$wpdb->update( $t, array( 'issues' => wp_json_encode( $i ) ) + seos_audit_count( $i ), array( 'id' => $r['id'] ) );
	}

	/* Fuera lo que ya no está en la web. */
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE run_id <> %d", $run['id'] ) );

	/* Errores nuevos respecto a la pasada anterior. */
	$claves = array();
	foreach ( $wpdb->get_results( "SELECT path, issues FROM {$t}", ARRAY_A ) as $r ) {
		foreach ( (array) json_decode( (string) $r['issues'], true ) as $i ) {
			if ( $i['nivel'] === 'error' ) $claves[ $r['path'] . '|' . $i['id'] ] = 1;
		}
	}
	$antes  = get_option( 'seos_audit_errores', null );
	$nuevos = is_array( $antes ) ? array_keys( array_diff_key( $claves, $antes ) ) : array();
	update_option( 'seos_audit_errores', $claves, false );

	$tot  = $wpdb->get_row( "SELECT COUNT(*) urls, COALESCE(SUM(err),0) err, COALESCE(SUM(warn),0) warn FROM {$t}", ARRAY_A );
	$hist = (array) get_option( 'seos_audit_history', array() );
	array_unshift( $hist, array(
		't'      => time(),
		'urls'   => (int) $tot['urls'],
		'err'    => (int) $tot['err'],
		'warn'   => (int) $tot['warn'],
		'nuevos' => $nuevos,
		'secs'   => time() - (int) $run['started'],
	) );
	update_option( 'seos_audit_history', array_slice( $hist, 0, 12 ), false );

	$run['status']  = 'done';
	$run['queue']   = array();
	$run['seen']    = array();
	$run['touched'] = time();
	update_option( 'seos_audit_run', $run, false );
	/* Los sitemaps propios sacan solas las URLs que ahora fallan. */
	delete_transient( 'seos_sitemap_cache' );

	if ( $nuevos && seos_audit_settings()['email'] ) seos_audit_email( $nuevos );
}

function seos_audit_list( $items, $max = 3 ) {
	$items = array_values( $items );
	$txt   = implode( ', ', array_slice( $items, 0, $max ) );
	return count( $items ) > $max ? sprintf( __( '%1$s y %2$d más', 'tidy-seo' ), $txt, count( $items ) - $max ) : $txt;
}

function seos_audit_email( $nuevos ) {
	$rules = seos_audit_rules();
	$lin   = array();
	foreach ( array_slice( $nuevos, 0, 30 ) as $k ) {
		list( $path, $id ) = explode( '|', $k, 2 );
		$lin[] = '· ' . $path . ' — ' . ( $rules[ $id ][1] ?? $id );
	}
	wp_mail(
		get_option( 'admin_email' ),
		sprintf( __( '[%1$s] La auditoría SEO ha encontrado %2$d errores nuevos', 'tidy-seo' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), count( $nuevos ) ),
		implode( "\n", $lin ) . ( count( $nuevos ) > 30 ? "\n…" : '' ) . "\n\n" . admin_url( 'admin.php?page=seo-suite-audit' )
	);
}
