<?php
/**
 * Módulo «Sitemaps».
 *
 * MISMAS URLS QUE RANK MATH
 * /sitemap_index.xml, /{tipo}-sitemap.xml, /{tipo}-sitemap2.xml… Así,
 * al cambiar de plugin, Search Console sigue leyendo lo mismo.
 *
 * SIN REGLAS DE REESCRITURA
 * La petición se atiende en parse_request mirando la ruta. Con reglas
 * propias, mientras Rank Math siga instalado (aunque en espera) las dos
 * se pisarían y cada cambio de modo pediría regenerarlas.
 *
 * QUÉ SALE SOLO
 * Fuera lo que lleva noindex (de la entrada o de la plantilla), lo que
 * tiene un canonical que apunta a otra URL, lo que tiene una redirección
 * activa, lo protegido con contraseña y los IDs excluidos a mano.
 *
 * PROVEEDORES
 * filtro seos/sitemap/providers: ['clave' => callable] que devuelve
 * [ ['loc' => …, 'lastmod' => …], … ]. Sale como {clave}-sitemap.xml.
 * Por compatibilidad también se aplican rank_math/sitemap/index (XML que
 * se añade al índice) y rank_math/sitemap/entry (quitar una entrada).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/custom.php';

function seos_sitemap_activate() {
	delete_transient( 'seos_sitemap_cache' );
}

/* WordPress trae su propio /wp-sitemap.xml: con este módulo sobra. */
add_filter( 'wp_sitemaps_enabled', function ( $on ) { return seos_should_output() ? false : $on; } );

add_action( 'parse_request', function ( $wp ) {
	if ( ! seos_should_output() ) return;
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( $home !== '' && strpos( $path, $home . '/' ) === 0 ) $path = substr( $path, strlen( $home ) + 1 );

	if ( $path === 'sitemap.xml' || $path === 'wp-sitemap.xml' ) {
		wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301 );
		exit;
	}
	if ( $path === 'sitemap_index.xml' ) seos_sitemap_send( seos_sitemap_index_xml() );
	if ( $path === 'seos-sitemap.xsl' )  seos_sitemap_send( seos_sitemap_xsl(), 'text/xsl' );
	if ( preg_match( '#^([a-z0-9_-]+?)-sitemap([0-9]*)\.xml$#', $path, $m ) ) {
		$xml = seos_sitemap_part_xml( $m[1], max( 1, (int) $m[2] ) );
		if ( $xml !== null ) seos_sitemap_send( $xml );
	}
}, 1 );

function seos_sitemap_send( $xml, $type = 'application/xml' ) {
	status_header( 200 );
	header( 'Content-Type: ' . $type . '; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, follow' );
	echo $xml; // phpcs:ignore — XML construido aquí, con todo escapado
	exit;
}

/* ── Qué tipos y taxonomías van ───────────────────────────── */
function seos_sitemap_post_types() {
	$out = array();
	foreach ( (array) seos_get( 'sitemap', 'post_types' ) as $pt ) {
		if ( post_type_exists( $pt ) && $pt !== 'attachment' ) $out[] = $pt;
	}
	return $out;
}

/* ¿Esta entrada va al sitemap? */
function seos_sitemap_post_ok( $post ) {
	if ( $post->post_password !== '' ) return false;
	$excl = array_filter( array_map( 'absint', explode( ',', (string) seos_get( 'sitemap', 'exclude_ids' ) ) ) );
	if ( in_array( (int) $post->ID, $excl, true ) ) return false;

	$rob = seos_robots_normalize( get_post_meta( $post->ID, '_seos_robots', true ) );
	if ( ! $rob ) {
		$tpl = seos_get( 'titles', 'post_types' );
		$rob = isset( $tpl[ $post->post_type ]['robots'] ) ? (array) $tpl[ $post->post_type ]['robots'] : array();
	}
	if ( in_array( 'noindex', $rob, true ) ) return false;

	$can = (string) get_post_meta( $post->ID, '_seos_canonical', true );
	if ( $can !== '' && untrailingslashit( $can ) !== untrailingslashit( get_permalink( $post ) ) ) return false;

	if ( function_exists( 'seos_rdm_redirige' ) && seos_rdm_redirige( get_permalink( $post ) ) ) return false;
	return true;
}

/* Entradas de un tipo, ya filtradas, ordenadas por modificación. */
function seos_sitemap_post_entries( $pt ) {
	$ids = get_posts( array(
		'post_type'      => $pt,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'fields'         => 'ids',
		'has_password'   => false,
		'no_found_rows'  => true,
	) );
	$front = (int) get_option( 'page_on_front' );
	$blog  = (int) get_option( 'page_for_posts' );
	$out   = array();

	/* El blog va al principio del sitemap de entradas, como en Rank Math;
	 * en el de páginas no se repite. */
	if ( $pt === 'post' ) {
		$latest = get_lastpostmodified( 'gmt' );
		$out[]  = array( 'loc' => $blog ? get_permalink( $blog ) : home_url( '/' ), 'lastmod' => $latest );
	}

	foreach ( $ids as $id ) {
		$p = get_post( $id );
		if ( ! $p || ( $pt === 'page' && $id === $blog ) ) continue;
		if ( ! seos_sitemap_post_ok( $p ) ) continue;
		$loc = ( $pt === 'page' && $id === $front ) ? home_url( '/' ) : get_permalink( $p );
		$e   = array( 'loc' => $loc, 'lastmod' => $p->post_modified_gmt );
		/* Compatibilidad: un filtro rank_math/sitemap/entry que devuelva
		 * false quita la entrada (el tema saca así las páginas privadas). */
		$rm = seos_rm_filter( 'rank_math/sitemap/entry', array( 'loc' => $loc, 'mod' => $p->post_modified_gmt ), 'post', $p );
		if ( $rm === false || $rm === null ) continue;
		$out[] = $e;
	}
	return $out;
}

function seos_sitemap_term_entries( $tx ) {
	$terms = get_terms( array( 'taxonomy' => $tx, 'hide_empty' => true ) );
	$out   = array();
	if ( is_wp_error( $terms ) ) return $out;
	$tpl = seos_get( 'titles', 'taxonomies' );
	foreach ( $terms as $t ) {
		$rob = seos_robots_normalize( get_term_meta( $t->term_id, '_seos_robots', true ) );
		if ( ! $rob ) $rob = isset( $tpl[ $tx ]['robots'] ) ? (array) $tpl[ $tx ]['robots'] : array();
		if ( in_array( 'noindex', $rob, true ) ) continue;
		$out[] = array( 'loc' => get_term_link( $t ), 'lastmod' => '' );
	}
	return $out;
}

function seos_sitemap_author_entries() {
	if ( in_array( 'noindex', (array) seos_get( 'titles', 'author_robots' ), true ) || seos_get( 'titles', 'disable_author' ) ) return array();
	$out = array();
	foreach ( get_users( array( 'has_published_posts' => array( 'post' ), 'fields' => array( 'ID' ) ) ) as $u ) {
		$out[] = array( 'loc' => get_author_posts_url( $u->ID ), 'lastmod' => '' );
	}
	return $out;
}

function seos_sitemap_providers() {
	return (array) apply_filters( 'seos/sitemap/providers', array() );
}

/* Todas las partes: nombre => entradas. Se cachea una hora y se borra al
 * guardar cualquier cosa. */
function seos_sitemap_parts() {
	$cache = get_transient( 'seos_sitemap_cache' );
	if ( is_array( $cache ) ) return $cache;

	$parts = array();
	foreach ( seos_sitemap_post_types() as $pt ) $parts[ $pt ] = seos_sitemap_post_entries( $pt );
	foreach ( (array) seos_get( 'sitemap', 'taxonomies' ) as $tx ) {
		if ( taxonomy_exists( $tx ) ) $parts[ $tx ] = seos_sitemap_term_entries( $tx );
	}
	if ( seos_get( 'sitemap', 'authors' ) ) $parts['author'] = seos_sitemap_author_entries();
	foreach ( seos_sitemap_providers() as $key => $cb ) {
		/* Los que se han quitado del índice a mano no salen. */
		if ( seos_sitemap_hidden( '/' . sanitize_key( $key ) . '-sitemap.xml' ) ) continue;
		if ( is_callable( $cb ) ) $parts[ sanitize_key( $key ) ] = (array) call_user_func( $cb );
	}
	$parts = array_filter( $parts );
	set_transient( 'seos_sitemap_cache', $parts, HOUR_IN_SECONDS );
	return $parts;
}

foreach ( array( 'save_post', 'deleted_post', 'edited_term', 'created_term', 'delete_term' ) as $h ) {
	add_action( $h, function () { delete_transient( 'seos_sitemap_cache' ); } );
}

function seos_sitemap_w3c( $date ) {
	if ( ! $date || $date === '0000-00-00 00:00:00' ) return '';
	$t = strtotime( $date . ( strpos( $date, 'T' ) === false && strpos( $date, '+' ) === false ? ' UTC' : '' ) );
	return $t ? gmdate( 'c', $t ) : '';
}

function seos_sitemap_index_xml() {
	$per = max( 1, (int) seos_get( 'sitemap', 'per_page' ) );
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/seos-sitemap.xsl' ) ) . '"?>' . "\n"
		. '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( seos_sitemap_parts() as $name => $entries ) {
		$pages = (int) ceil( count( $entries ) / $per );
		for ( $i = 1; $i <= $pages; $i++ ) {
			$chunk = array_slice( $entries, ( $i - 1 ) * $per, $per );
			$last  = '';
			foreach ( $chunk as $e ) if ( ! empty( $e['lastmod'] ) && $e['lastmod'] > $last ) $last = $e['lastmod'];
			$xml .= "\t<sitemap>\n\t\t<loc>" . esc_url( home_url( '/' . $name . '-sitemap' . ( $i > 1 ? $i : '' ) . '.xml' ) ) . "</loc>\n";
			if ( $last ) $xml .= "\t\t<lastmod>" . esc_html( seos_sitemap_w3c( $last ) ) . "</lastmod>\n";
			$xml .= "\t</sitemap>\n";
		}
	}
	/* Compatibilidad: lo que el tema añada al índice de Rank Math. */
	$xml  = seos_sitemap_strip_hidden( seos_rm_filter( 'rank_math/sitemap/index', $xml ) );
	$xml .= '</sitemapindex>';
	return $xml;
}

function seos_sitemap_part_xml( $name, $page ) {
	$parts = seos_sitemap_parts();
	if ( ! isset( $parts[ $name ] ) ) return null;
	$per   = max( 1, (int) seos_get( 'sitemap', 'per_page' ) );
	$chunk = array_slice( $parts[ $name ], ( $page - 1 ) * $per, $per );
	if ( ! $chunk ) return null;

	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/seos-sitemap.xsl' ) ) . '"?>' . "\n"
		. '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( $chunk as $e ) {
		$xml .= "\t<url>\n\t\t<loc>" . esc_url( $e['loc'] ) . "</loc>\n";
		$lm = seos_sitemap_w3c( $e['lastmod'] ?? '' );
		if ( $lm ) $xml .= "\t\t<lastmod>" . esc_html( $lm ) . "</lastmod>\n";
		$xml .= "\t</url>\n";
	}
	return $xml . '</urlset>';
}

/* Hoja de estilo para que el sitemap se lea en el navegador. Google la
 * ignora. */
function seos_sitemap_xsl() {
	return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9">
<xsl:output method="html" encoding="UTF-8"/>
<xsl:template match="/">
<html><head><meta charset="utf-8"/><title>Sitemap</title>
<style>body{font:14px/1.5 -apple-system,Segoe UI,Arial,sans-serif;margin:32px;color:#1d2327}h1{font-size:20px}table{border-collapse:collapse;width:100%;max-width:1100px}td,th{text-align:left;padding:6px 10px;border-bottom:1px solid #e2e4e7}th{background:#f6f7f7}a{color:#2271b1}p{color:#646970}</style></head>
<body><h1>Sitemap · Tidy SEO</h1>
<xsl:choose>
<xsl:when test="s:sitemapindex">
<p><xsl:value-of select="count(s:sitemapindex/s:sitemap)"/> sitemaps</p>
<table><tr><th>Sitemap</th><th>Última modificación</th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="s:lastmod"/></td></tr></xsl:for-each>
</table></xsl:when>
<xsl:otherwise>
<p><xsl:value-of select="count(s:urlset/s:url)"/> URLs</p>
<table><tr><th>URL</th><th>Última modificación</th></tr>
<xsl:for-each select="s:urlset/s:url"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="s:lastmod"/></td></tr></xsl:for-each>
</table></xsl:otherwise>
</xsl:choose>
</body></html>
</xsl:template>
</xsl:stylesheet>';
}

/* ── Ajustes ─────────────────────────────────────────────── */
if ( is_admin() ) {
	add_action( 'admin_menu', function () {
		add_submenu_page( 'seo-suite', __( 'Sitemaps', 'tidy-seo' ), __( 'Sitemaps', 'tidy-seo' ), 'manage_options', 'seo-suite-sitemap', 'seos_sitemap_page' );
	}, 21 );

	add_action( 'admin_init', function () {
		if ( empty( $_POST['seos_sitemap_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_sitemap_nonce'] ), 'seos_sitemap' ) || ! current_user_can( 'manage_options' ) ) return;
		$p = wp_unslash( $_POST );
		seos_set( 'sitemap', array(
			'per_page'    => max( 1, min( 50000, (int) ( $p['per_page'] ?? 200 ) ) ),
			'post_types'  => array_map( 'sanitize_key', (array) ( $p['post_types'] ?? array() ) ),
			'taxonomies'  => array_map( 'sanitize_key', (array) ( $p['taxonomies'] ?? array() ) ),
			'authors'     => empty( $p['authors'] ) ? 0 : 1,
			'exclude_ids' => sanitize_text_field( $p['exclude_ids'] ?? '' ),
		) );
		delete_transient( 'seos_sitemap_cache' );
		wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-sitemap&guardado=1' ) );
		exit;
	} );
}

/* Todos los sitemaps del índice tal como sale ahora: los de cada tipo de
 * contenido y taxonomía, los propios y los del tema o plugins. */
function seos_sitemap_index_list() {
	preg_match_all( '#<sitemap>\s*<loc>(.*?)</loc>(?:\s*<lastmod>(.*?)</lastmod>)?#s', seos_sitemap_index_xml(), $filas, PREG_SET_ORDER );
	$parts   = seos_sitemap_parts();
	$propios = seos_sitemap_custom_all();
	$per     = max( 1, (int) seos_get( 'sitemap', 'per_page' ) );
	?>
	<h2><?php echo esc_html( sprintf( __( 'Sitemaps en el índice (%d)', 'tidy-seo' ), count( $filas ) ) ); ?></h2>
	<?php if ( ! $filas ) : ?><p><?php esc_html_e( 'Ninguno: marca algún tipo de contenido con páginas publicadas.', 'tidy-seo' ); ?></p><?php return; endif; ?>
	<table class="widefat striped seos-smc-tabla">
		<thead><tr><th><?php esc_html_e( 'Contenido', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Sitemap', 'tidy-seo' ); ?></th><th class="num"><?php esc_html_e( 'URLs', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Última modificación', 'tidy-seo' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $filas as $f ) :
			$url    = html_entity_decode( trim( $f[1] ) );
			$file   = wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$clave  = preg_match( '/^(.+?)-sitemap(\d*)\.xml$/', $file, $m ) ? $m[1] : '';
			$pag    = max( 1, (int) ( $m[2] ?? 1 ) );
			$nombre = __( 'Del tema o de un plugin', 'tidy-seo' );
			if ( isset( $propios[ $clave ] ) )      $nombre = $propios[ $clave ]['name'];
			elseif ( post_type_exists( $clave ) )   $nombre = get_post_type_object( $clave )->labels->name;
			elseif ( taxonomy_exists( $clave ) )    $nombre = get_taxonomy( $clave )->labels->name;
			elseif ( $clave === 'author' )          $nombre = __( 'Autores', 'tidy-seo' );
			$n = isset( $parts[ $clave ] ) ? count( array_slice( $parts[ $clave ], ( $pag - 1 ) * $per, $per ) ) : null;
			?>
			<tr>
				<td><strong><?php echo esc_html( $nombre ); ?></strong></td>
				<td><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $file ); ?></code></a></td>
				<td class="num"><?php echo $n === null ? '—' : (int) $n; ?></td>
				<td><?php echo empty( $f[2] ) ? '—' : esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $f[2] ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

function seos_sitemap_page() {
	$s = seos_get( 'sitemap' );
	if ( ! empty( $_GET['custom'] ) ) {
		echo '<div class="wrap seos-wrap"><h1>' . esc_html__( 'Sitemaps', 'tidy-seo' ) . '</h1>';
		seos_sitemap_custom_manage( sanitize_key( wp_unslash( $_GET['custom'] ) ) );
		echo '</div>';
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Sitemaps', 'tidy-seo' ); ?></h1>
		<?php if ( ! empty( $_GET['guardado'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Guardado.', 'tidy-seo' ); ?></p></div><?php endif; ?>
		<p><a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank"><?php echo esc_html( home_url( '/sitemap_index.xml' ) ); ?></a>
			<?php if ( ! seos_should_output() ) : ?> · <strong><?php esc_html_e( 'en espera: ahora lo sirve Rank Math', 'tidy-seo' ); ?></strong><?php endif; ?></p>
		<?php seos_sitemap_index_list(); ?>
		<form method="post">
			<?php wp_nonce_field( 'seos_sitemap', 'seos_sitemap_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Tipos de contenido', 'tidy-seo' ); ?></th><td>
					<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt => $o ) : if ( $pt === 'attachment' ) continue; ?>
						<label style="display:block"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt ); ?>" <?php checked( in_array( $pt, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $o->labels->name ); ?></label>
					<?php endforeach; ?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Taxonomías', 'tidy-seo' ); ?></th><td>
					<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tx => $o ) : ?>
						<label style="display:block"><input type="checkbox" name="taxonomies[]" value="<?php echo esc_attr( $tx ); ?>" <?php checked( in_array( $tx, (array) $s['taxonomies'], true ) ); ?>> <?php echo esc_html( $o->labels->name ); ?></label>
					<?php endforeach; ?>
				</td></tr>
				<tr><th><?php esc_html_e( 'Autores', 'tidy-seo' ); ?></th><td><label><input type="checkbox" name="authors" value="1" <?php checked( $s['authors'] ); ?>> <?php esc_html_e( 'Incluir (solo si sus archivos se indexan)', 'tidy-seo' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'URLs por sitemap', 'tidy-seo' ); ?></th><td><input type="number" class="small-text" name="per_page" value="<?php echo (int) $s['per_page']; ?>"></td></tr>
				<tr><th><?php esc_html_e( 'Excluir IDs', 'tidy-seo' ); ?></th><td><input type="text" class="regular-text" name="exclude_ids" value="<?php echo esc_attr( $s['exclude_ids'] ); ?>" placeholder="12, 45"></td></tr>
			</table>
			<p class="description"><?php esc_html_e( 'Sale solo: lo que lleva noindex, lo que tiene un canonical a otra URL, lo que redirige y lo protegido con contraseña.', 'tidy-seo' ); ?></p>
			<?php submit_button(); ?>
		</form>
		<?php seos_sitemap_custom_list(); ?>
		<?php seos_sitemap_external_list(); ?>
	</div>
	<?php
}
