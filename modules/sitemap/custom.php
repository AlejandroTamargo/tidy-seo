<?php
/**
 * Sitemaps propios.
 *
 * Para las páginas que no son entradas ni términos (rutas del tema, páginas
 * generadas al vuelo por el tema o un plugin: fichas, tests, catálogos…) y que por
 * eso no salen en ningún sitemap. Cada sitemap propio tiene un nombre, sale
 * en el índice como {slug}-sitemap.xml y tiene las URLs que se elijan a
 * mano: entre las que la auditoría ha encontrado fuera de todo sitemap, o
 * pegadas.
 *
 * Una URL elegida que pasa a dar error, redirigir, llevar noindex o un
 * canonical a otra deja de salir sola (según la última auditoría), y la
 * pantalla lo dice.
 *
 * Se guarda en la opción seos_sitemap_custom:
 *   [ slug => [ 'name' => …, 'urls' => [ ruta => [ 'url' => …, 'added' => time ] ] ] ]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_sitemap_custom_all() {
	$c = get_option( 'seos_sitemap_custom', array() );
	return is_array( $c ) ? $c : array();
}

function seos_sitemap_custom_save( $all ) {
	update_option( 'seos_sitemap_custom', $all, false );
	delete_transient( 'seos_sitemap_cache' );
}

function seos_sitemap_custom_path( $url ) {
	$p    = rawurldecode( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
	$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( $home !== '' && strpos( $p, $home ) === 0 ) $p = substr( $p, strlen( $home ) );
	return '/' . trim( $p, '/' );
}

/* Nombres que ya usa el índice: no se pueden repetir. */
function seos_sitemap_custom_reserved() {
	$r = array_merge( get_post_types(), get_taxonomies(), array( 'author', 'sitemap', 'seos' ) );
	foreach ( array_keys( seos_sitemap_custom_all() ) as $k ) $r[] = $k;
	foreach ( array_keys( (array) apply_filters( 'seos/sitemap/providers', array() ) ) as $k ) $r[] = sanitize_key( $k );
	return array_unique( $r );
}

/* Estado de una URL según la última auditoría:
 * [ 'ok' => bool|null (null = sin auditar), 'txt' => … ]. */
function seos_sitemap_custom_status( $path ) {
	if ( ! function_exists( 'seos_audit_table' ) ) return array( 'ok' => null, 'txt' => '' );
	global $wpdb;
	static $tabla = null;
	if ( $tabla === null ) $tabla = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', seos_audit_table() ) );
	if ( ! $tabla ) return array( 'ok' => null, 'txt' => '' );
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT url, code, data FROM ' . seos_audit_table() . ' WHERE path_hash = %s', md5( $path ) ), ARRAY_A );
	if ( ! $r ) return array( 'ok' => null, 'txt' => __( 'sin auditar', 'tidy-seo' ) );
	$f    = (array) json_decode( (string) $r['data'], true );
	$code = (int) $r['code'];
	if ( $code >= 300 && $code < 400 ) return array( 'ok' => false, 'txt' => sprintf( __( 'redirige a %s', 'tidy-seo' ), seos_sitemap_custom_path( $f['location'] ?? '' ) ) );
	if ( $code !== 200 ) return array( 'ok' => false, 'txt' => sprintf( __( 'responde %d', 'tidy-seo' ), $code ) );
	if ( function_exists( 'seos_audit_noindex' ) && seos_audit_noindex( $f ) ) return array( 'ok' => false, 'txt' => __( 'lleva noindex', 'tidy-seo' ) );
	$can = $f['canonicals'][0] ?? '';
	if ( $can !== '' && function_exists( 'seos_audit_same_url' ) && ! seos_audit_same_url( $can, $r['url'] ) ) {
		return array( 'ok' => false, 'txt' => sprintf( __( 'su canonical es %s', 'tidy-seo' ), seos_sitemap_custom_path( $can ) ) );
	}
	return array( 'ok' => true, 'txt' => $f['titles'][0] ?? '' );
}

/* ── Sitemaps del tema o de plugins ───────────────────────────
 * Los que añade otro código (filtro seos/sitemap/providers, o el
 * rank_math/sitemap/index por compatibilidad) no se pueden borrar desde
 * aquí, pero sí quitar del índice. Se guarda la ruta de cada uno
 * («/catalogo-sitemap.xml») en seos_sitemap_ocultos. */

function seos_sitemap_hidden( $path ) {
	return in_array( $path, (array) get_option( 'seos_sitemap_ocultos', array() ), true );
}

/* Quita del XML del índice las entradas <sitemap> ocultas. */
function seos_sitemap_strip_hidden( $xml ) {
	if ( ! get_option( 'seos_sitemap_ocultos' ) ) return $xml;
	return preg_replace_callback( '#\s*<sitemap>.*?</sitemap>#s', function ( $m ) {
		return ( preg_match( '#<loc>(.*?)</loc>#s', $m[0], $l ) && seos_sitemap_hidden( seos_sitemap_custom_path( html_entity_decode( trim( $l[1] ) ) ) ) ) ? '' : $m[0];
	}, (string) $xml );
}

/* Los sitemaps que añade otro código: [ ruta => [ 'url', 'via', 'hidden' ] ]. */
function seos_sitemap_external() {
	$out = array();
	foreach ( array_keys( array_diff_key( seos_sitemap_providers(), seos_sitemap_custom_all() ) ) as $k ) {
		$path = '/' . sanitize_key( $k ) . '-sitemap.xml';
		$out[ $path ] = array( 'url' => home_url( $path ), 'via' => 'seos/sitemap/providers' );
	}
	/* Lo que el tema añade al índice con el filtro de Rank Math: se le pasa
	 * un índice vacío para ver solo lo suyo. */
	if ( function_exists( 'seos_rm_filter' ) ) {
		$extra = (string) seos_rm_filter( 'rank_math/sitemap/index', '' );
		if ( preg_match_all( '#<loc>(.*?)</loc>#s', $extra, $m ) ) {
			foreach ( $m[1] as $loc ) {
				$loc = html_entity_decode( trim( $loc ) );
				$out[ seos_sitemap_custom_path( $loc ) ] = array( 'url' => $loc, 'via' => 'rank_math/sitemap/index' );
			}
		}
	}
	foreach ( $out as $path => &$e ) $e['hidden'] = seos_sitemap_hidden( $path );
	return $out;
}

/* Cada sitemap propio, como un proveedor más del índice. */
add_filter( 'seos/sitemap/providers', function ( $p ) {
	foreach ( seos_sitemap_custom_all() as $slug => $s ) {
		$p[ $slug ] = function () use ( $s ) {
			$out = array();
			foreach ( (array) $s['urls'] as $path => $u ) {
				if ( seos_sitemap_custom_status( $path )['ok'] === false ) continue;
				if ( function_exists( 'seos_rdm_redirige' ) && seos_rdm_redirige( $u['url'] ) ) continue;
				$out[] = array( 'loc' => $u['url'], 'lastmod' => '' );
			}
			return $out;
		};
	}
	return $p;
}, 5 );

/* Al añadir una URL a un sitemap propio, la auditoría deja de contarla
 * como «fuera del sitemap» sin esperar a la próxima pasada. */
function seos_sitemap_custom_mark_audit( $paths, $in ) {
	if ( ! function_exists( 'seos_audit_table' ) || ! $paths ) return;
	global $wpdb;
	foreach ( $paths as $path ) {
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT id, issues FROM ' . seos_audit_table() . ' WHERE path_hash = %s', md5( $path ) ), ARRAY_A );
		if ( ! $r ) continue;
		$i = array_values( array_filter( (array) json_decode( (string) $r['issues'], true ), function ( $x ) { return $x['id'] !== 'fuera_sitemap'; } ) );
		$wpdb->update( seos_audit_table(), array( 'in_sitemap' => $in ? 1 : 0, 'issues' => wp_json_encode( $i ) ) + seos_audit_count( $i ), array( 'id' => (int) $r['id'] ) );
	}
}

/* Páginas que la auditoría ha visto fuera de todo sitemap y que se podrían
 * añadir: responden 200, sin noindex y con su propio canonical. */
function seos_sitemap_custom_candidates() {
	if ( ! function_exists( 'seos_audit_table' ) ) return null;
	global $wpdb;
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', seos_audit_table() ) ) ) return null;
	$rows = $wpdb->get_results( 'SELECT path, url, code, data, issues FROM ' . seos_audit_table() . ' WHERE in_sitemap = 0 AND code = 200 ORDER BY path', ARRAY_A );
	$out  = array();
	$ya   = array();
	foreach ( seos_sitemap_custom_all() as $s ) foreach ( array_keys( (array) $s['urls'] ) as $p ) $ya[ $p ] = 1;
	foreach ( $rows as $r ) {
		if ( isset( $ya[ $r['path'] ] ) || preg_match( '#/page/\d+$#', $r['path'] ) ) continue;
		$f = (array) json_decode( (string) $r['data'], true );
		if ( seos_audit_noindex( $f ) ) continue;
		$can = $f['canonicals'][0] ?? '';
		if ( $can !== '' && ! seos_audit_same_url( $can, $r['url'] ) ) continue;
		$enlaces = 0;
		foreach ( (array) json_decode( (string) $r['issues'], true ) as $i ) {
			if ( $i['id'] === 'fuera_sitemap' && preg_match( '/(\d+)/', $i['msg'], $m ) ) $enlaces = (int) $m[1];
		}
		$out[] = array( 'path' => $r['path'], 'url' => $r['url'], 'title' => $f['titles'][0] ?? '', 'enlaces' => $enlaces );
	}
	return seos_sitemap_custom_group( $out );
}

/* Agrupa como se piensan las páginas generadas: por la primera carpeta
 * (/catalogo/…, /fichas/…) y, las sueltas en la raíz, por su prefijo si
 * lo comparten al menos tres (/tienda-madrid, /tienda-sevilla… →
 * /tienda-*). */
function seos_sitemap_custom_group( $items ) {
	$prefijos = array();
	foreach ( $items as $it ) {
		if ( preg_match( '#^/([^/-]+)-[^/]+$#', $it['path'], $m ) ) $prefijos[ $m[1] ] = ( $prefijos[ $m[1] ] ?? 0 ) + 1;
	}
	$out = array();
	foreach ( $items as $it ) {
		if ( preg_match( '#^/([^/]+)/.+#', $it['path'], $m ) ) {
			$g = '/' . $m[1] . '/…';
		} elseif ( preg_match( '#^/([^/-]+)-[^/]+$#', $it['path'], $m ) && $prefijos[ $m[1] ] >= 3 ) {
			$g = '/' . $m[1] . '-*';
		} else {
			$g = __( 'Otras', 'tidy-seo' );
		}
		$out[ $g ][] = $it;
	}
	ksort( $out );
	return $out;
}

/* ── Acciones ──────────────────────────────────────────────── */

add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_smc_nonce'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_key( $_POST['seos_smc_nonce'] ), 'seos_smc' ) || ! current_user_can( 'manage_options' ) ) return;
	$p    = wp_unslash( $_POST );
	$all  = seos_sitemap_custom_all();
	$slug = sanitize_key( $p['slug'] ?? '' );
	$back = admin_url( 'admin.php?page=seo-suite-sitemap' );
	$msg  = '';

	if ( isset( $p['crear'] ) ) {
		$name = sanitize_text_field( $p['name'] ?? '' );
		$slug = sanitize_title( $p['new_slug'] ?? '' ) ?: sanitize_title( $name );
		$slug = trim( preg_replace( '/[^a-z0-9-]/', '', $slug ), '-' );
		if ( $name === '' || $slug === '' ) {
			$msg = 'falta_nombre';
		} elseif ( in_array( $slug, seos_sitemap_custom_reserved(), true ) ) {
			$msg = 'nombre_usado';
		} else {
			$all[ $slug ] = array( 'name' => $name, 'urls' => array() );
			seos_sitemap_custom_save( $all );
			wp_safe_redirect( add_query_arg( array( 'custom' => $slug, 'hecho' => 'creado' ), $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'aviso', $msg, $back ) );
		exit;
	}

	/* Quitar del índice / volver a incluir uno del tema o de un plugin. */
	if ( isset( $p['ocultar'] ) || isset( $p['mostrar'] ) ) {
		$path = seos_sitemap_custom_path( sanitize_text_field( $p['ruta'] ?? '' ) );
		$oc   = array_values( array_diff( (array) get_option( 'seos_sitemap_ocultos', array() ), array( $path ) ) );
		if ( isset( $p['ocultar'] ) ) $oc[] = $path;
		update_option( 'seos_sitemap_ocultos', $oc, false );
		delete_transient( 'seos_sitemap_cache' );
		wp_safe_redirect( add_query_arg( 'hecho', isset( $p['ocultar'] ) ? 'oculto' : 'visible', $back ) . '#externos' );
		exit;
	}

	if ( ! isset( $all[ $slug ] ) ) { wp_safe_redirect( $back ); exit; }
	$aqui = add_query_arg( 'custom', $slug, $back );

	if ( isset( $p['borrar_sitemap'] ) ) {
		seos_sitemap_custom_mark_audit( array_keys( (array) $all[ $slug ]['urls'] ), false );
		unset( $all[ $slug ] );
		seos_sitemap_custom_save( $all );
		wp_safe_redirect( add_query_arg( 'hecho', 'borrado', $back ) . '#propios' );
		exit;
	}

	if ( isset( $p['renombrar'] ) ) {
		$n = sanitize_text_field( $p['name'] ?? '' );
		if ( $n !== '' ) $all[ $slug ]['name'] = $n;
		seos_sitemap_custom_save( $all );
		wp_safe_redirect( add_query_arg( 'hecho', 'guardado', $aqui ) );
		exit;
	}

	if ( isset( $p['quitar'] ) ) {
		$fuera = array_map( 'sanitize_text_field', (array) ( $p['quitar_urls'] ?? array() ) );
		foreach ( $fuera as $path ) unset( $all[ $slug ]['urls'][ $path ] );
		seos_sitemap_custom_save( $all );
		seos_sitemap_custom_mark_audit( $fuera, false );
		wp_safe_redirect( add_query_arg( array( 'hecho' => 'quitadas', 'n' => count( $fuera ) ), $aqui ) );
		exit;
	}

	if ( isset( $p['anadir'] ) ) {
		$nuevas = array();
		/* Las marcadas entre las que encontró la auditoría. */
		foreach ( (array) ( $p['anadir_urls'] ?? array() ) as $url ) {
			$url = esc_url_raw( $url );
			if ( $url !== '' ) $nuevas[ seos_sitemap_custom_path( $url ) ] = $url;
		}
		/* Las pegadas a mano: solo de esta web, y se comprueban ya. */
		$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$malas = 0;
		foreach ( array_slice( preg_split( '/[\r\n]+/', (string) ( $p['pegadas'] ?? '' ) ), 0, 100 ) as $linea ) {
			$linea = trim( $linea );
			if ( $linea === '' ) continue;
			$url = preg_match( '#^https?://#i', $linea ) ? esc_url_raw( $linea ) : home_url( '/' . ltrim( $linea, '/' ) );
			if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) { $malas++; continue; }
			if ( function_exists( 'seos_audit_check_url' ) ) seos_audit_check_url( $url, true, 0 );
			$nuevas[ seos_sitemap_custom_path( $url ) ] = $url;
		}
		foreach ( $nuevas as $path => $url ) {
			if ( ! isset( $all[ $slug ]['urls'][ $path ] ) ) $all[ $slug ]['urls'][ $path ] = array( 'url' => $url, 'added' => time() );
		}
		ksort( $all[ $slug ]['urls'] );
		seos_sitemap_custom_save( $all );
		seos_sitemap_custom_mark_audit( array_keys( $nuevas ), true );
		wp_safe_redirect( add_query_arg( array( 'hecho' => 'anadidas', 'n' => count( $nuevas ), 'malas' => $malas ), $aqui ) );
		exit;
	}
} );

/* ── Pantalla ──────────────────────────────────────────────── */

/* Botón «Borrar» de un sitemap propio, con confirmación. */
function seos_sitemap_custom_delete_button( $slug, $name ) {
	?>
	<form method="post" class="seos-smc-borrar">
		<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
		<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
		<button class="button button-small button-link-delete" name="borrar_sitemap" value="1"
			onclick="return confirm('<?php echo esc_js( sprintf( __( '¿Borrar el sitemap «%s»? Sale del índice y se olvida su lista de URLs. Las páginas no se tocan.', 'tidy-seo' ), $name ) ); ?>');"><?php esc_html_e( 'Borrar', 'tidy-seo' ); ?></button>
	</form>
	<?php
}

/* Los sitemaps que añade el tema o un plugin, con «Quitar del índice». */
function seos_sitemap_external_list() {
	$ext   = seos_sitemap_external();
	$hecho = sanitize_key( $_GET['hecho'] ?? '' );
	if ( ! $ext && ! get_option( 'seos_sitemap_ocultos' ) ) return;
	?>
	<h2 id="externos"><?php esc_html_e( 'Sitemaps añadidos por el tema o plugins', 'tidy-seo' ); ?></h2>
	<p><?php esc_html_e( 'Los genera otro código, así que no se pueden borrar desde aquí. Sí se pueden quitar del índice: Google deja de encontrarlos por sitemap_index.xml, aunque su URL siga existiendo mientras el tema o el plugin la sirva.', 'tidy-seo' ); ?></p>
	<?php if ( $hecho === 'oculto' ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Quitado del índice.', 'tidy-seo' ); ?></p></div><?php endif; ?>
	<?php if ( $hecho === 'visible' ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Vuelve a estar en el índice.', 'tidy-seo' ); ?></p></div><?php endif; ?>
	<table class="widefat striped seos-smc-tabla">
		<thead><tr><th><?php esc_html_e( 'Sitemap', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Lo añade', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Estado', 'tidy-seo' ); ?></th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $ext as $path => $e ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( $e['url'] ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( ltrim( $path, '/' ) ); ?></code></a></td>
				<td><span class="seos-smc-gris"><?php echo esc_html( sprintf( __( 'el tema o un plugin (filtro %s)', 'tidy-seo' ), $e['via'] ) ); ?></span></td>
				<td><?php echo $e['hidden'] ? '<span class="seos-smc-mal">' . esc_html__( 'Quitado del índice', 'tidy-seo' ) . '</span>' : esc_html__( 'En el índice', 'tidy-seo' ); ?></td>
				<td class="seos-smc-acc">
					<form method="post">
						<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
						<input type="hidden" name="ruta" value="<?php echo esc_attr( $path ); ?>">
						<?php if ( $e['hidden'] ) : ?>
							<button class="button button-small" name="mostrar" value="1"><?php esc_html_e( 'Volver a incluir', 'tidy-seo' ); ?></button>
						<?php else : ?>
							<button class="button button-small" name="ocultar" value="1"><?php esc_html_e( 'Quitar del índice', 'tidy-seo' ); ?></button>
						<?php endif; ?>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		<?php /* Ocultos cuyo código ya no los añade: se pueden olvidar. */
		foreach ( (array) get_option( 'seos_sitemap_ocultos', array() ) as $path ) : if ( isset( $ext[ $path ] ) ) continue; ?>
			<tr>
				<td><code><?php echo esc_html( ltrim( $path, '/' ) ); ?></code></td>
				<td><span class="seos-smc-gris"><?php esc_html_e( 'ya nadie lo añade', 'tidy-seo' ); ?></span></td>
				<td><span class="seos-smc-mal"><?php esc_html_e( 'Quitado del índice', 'tidy-seo' ); ?></span></td>
				<td class="seos-smc-acc"><form method="post"><?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?><input type="hidden" name="ruta" value="<?php echo esc_attr( $path ); ?>"><button class="button button-small" name="mostrar" value="1"><?php esc_html_e( 'Olvidar', 'tidy-seo' ); ?></button></form></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/* La lista de sitemaps propios, al final de la pantalla de Sitemaps. */
function seos_sitemap_custom_list() {
	$all   = seos_sitemap_custom_all();
	$aviso = sanitize_key( $_GET['aviso'] ?? '' );
	$hecho = sanitize_key( $_GET['hecho'] ?? '' );
	?>
	<h2 id="propios"><?php esc_html_e( 'Sitemaps propios', 'tidy-seo' ); ?></h2>
	<p><?php esc_html_e( 'Para las páginas que no son entradas ni categorías (rutas del tema, páginas generadas al vuelo) y que por eso no salen en ningún sitemap. Cada uno sale en el índice con su nombre, y dentro eliges a mano qué URLs lleva.', 'tidy-seo' ); ?></p>
	<?php if ( $aviso === 'nombre_usado' ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'Ese nombre ya lo usa otro sitemap (un tipo de contenido, una taxonomía u otro sitemap propio). Elige otro.', 'tidy-seo' ); ?></p></div><?php endif; ?>
	<?php if ( $aviso === 'falta_nombre' ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'Ponle un nombre.', 'tidy-seo' ); ?></p></div><?php endif; ?>
	<?php if ( $hecho === 'borrado' ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Sitemap borrado. Sus URLs vuelven a contar como «fuera del sitemap» en la auditoría.', 'tidy-seo' ); ?></p></div><?php endif; ?>

	<?php if ( $all ) : ?>
		<table class="widefat striped seos-smc-tabla">
			<thead><tr><th><?php esc_html_e( 'Nombre', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Sitemap', 'tidy-seo' ); ?></th><th class="num"><?php esc_html_e( 'URLs', 'tidy-seo' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $all as $slug => $s ) : $url = home_url( '/' . $slug . '-sitemap.xml' ); ?>
				<tr>
					<td><strong><?php echo esc_html( $s['name'] ); ?></strong></td>
					<td><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $slug ); ?>-sitemap.xml</code></a></td>
					<td class="num"><?php echo (int) count( (array) $s['urls'] ); ?></td>
					<td class="seos-smc-acc">
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-sitemap&custom=' . $slug ) ); ?>"><?php esc_html_e( 'Gestionar URLs', 'tidy-seo' ); ?></a>
						<?php seos_sitemap_custom_delete_button( $slug, $s['name'] ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<form method="post" class="seos-smc-crear">
		<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
		<label><?php esc_html_e( 'Nuevo sitemap:', 'tidy-seo' ); ?> <input type="text" name="name" class="regular-text" placeholder="<?php esc_attr_e( 'Páginas extra', 'tidy-seo' ); ?>" required></label>
		<label><?php esc_html_e( 'URL:', 'tidy-seo' ); ?> <code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="new_slug" class="small-text seos-smc-slug" placeholder="paginas-extra"><code>-sitemap.xml</code></label>
		<button class="button button-primary" name="crear" value="1"><?php esc_html_e( 'Crear', 'tidy-seo' ); ?></button>
		<p class="description"><?php esc_html_e( 'Si dejas la URL vacía, se hace con el nombre.', 'tidy-seo' ); ?></p>
	</form>
	<?php
}

/* Gestionar las URLs de un sitemap propio. */
function seos_sitemap_custom_manage( $slug ) {
	$all = seos_sitemap_custom_all();
	if ( ! isset( $all[ $slug ] ) ) { echo '<p>' . esc_html__( 'Ese sitemap no existe.', 'tidy-seo' ) . '</p>'; return; }
	$s     = $all[ $slug ];
	$cand  = seos_sitemap_custom_candidates();
	$hecho = sanitize_key( $_GET['hecho'] ?? '' );
	$n     = (int) ( $_GET['n'] ?? 0 );
	$xml   = home_url( '/' . $slug . '-sitemap.xml' );
	$fuera = 0;
	?>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-sitemap#propios' ) ); ?>">&larr; <?php esc_html_e( 'Sitemaps', 'tidy-seo' ); ?></a></p>
	<div class="seos-smc-cab">
		<h2 class="seos-smc-tit"><?php echo esc_html( $s['name'] ); ?> · <a href="<?php echo esc_url( $xml ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $slug ); ?>-sitemap.xml</code></a></h2>
		<?php seos_sitemap_custom_delete_button( $slug, $s['name'] ); ?>
	</div>

	<?php if ( $hecho === 'creado' ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Creado. Saldrá en el índice de sitemaps en cuanto tenga URLs: elígelas aquí.', 'tidy-seo' ); ?></p></div><?php endif; ?>
	<?php if ( $hecho === 'anadidas' ) : ?><div class="notice notice-success inline"><p><?php echo esc_html( sprintf( _n( '%d URL añadida.', '%d URLs añadidas.', $n, 'tidy-seo' ), $n ) ); ?><?php if ( ! empty( $_GET['malas'] ) ) echo ' ' . esc_html( sprintf( __( '%d no eran de esta web y no se han añadido.', 'tidy-seo' ), (int) $_GET['malas'] ) ); ?></p></div><?php endif; ?>
	<?php if ( $hecho === 'quitadas' ) : ?><div class="notice notice-success inline"><p><?php echo esc_html( sprintf( _n( '%d URL quitada.', '%d URLs quitadas.', $n, 'tidy-seo' ), $n ) ); ?></p></div><?php endif; ?>

	<div class="seos-smc-cols">
		<div class="seos-panel">
			<h3><?php echo esc_html( sprintf( __( 'En este sitemap (%d)', 'tidy-seo' ), count( (array) $s['urls'] ) ) ); ?></h3>
			<?php if ( ! $s['urls'] ) : ?>
				<p class="description"><?php esc_html_e( 'Todavía ninguna. Elígelas en la lista de la derecha o pégalas abajo.', 'tidy-seo' ); ?></p>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
					<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
					<table class="widefat striped seos-smc-urls"><tbody>
						<?php foreach ( $s['urls'] as $path => $u ) : $st = seos_sitemap_custom_status( $path ); if ( $st['ok'] === false ) $fuera++; ?>
							<tr class="<?php echo $st['ok'] === false ? 'is-fuera' : ''; ?>">
								<td class="check-column"><input type="checkbox" name="quitar_urls[]" value="<?php echo esc_attr( $path ); ?>"></td>
								<td><a href="<?php echo esc_url( $u['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $path ); ?></a>
									<?php if ( $st['ok'] === false ) : ?><div class="seos-smc-mal">✗ <?php echo esc_html( sprintf( __( 'No sale en el sitemap: %s', 'tidy-seo' ), $st['txt'] ) ); ?></div>
									<?php elseif ( $st['ok'] === true && $st['txt'] !== '' ) : ?><div class="seos-smc-gris"><?php echo esc_html( $st['txt'] ); ?></div>
									<?php elseif ( $st['txt'] !== '' ) : ?><div class="seos-smc-gris"><?php echo esc_html( $st['txt'] ); ?></div><?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody></table>
					<?php if ( $fuera ) : ?><p class="seos-smc-mal"><?php echo esc_html( sprintf( _n( '%d URL no sale ahora mismo porque la última auditoría la vio con un problema.', '%d URLs no salen ahora mismo porque la última auditoría las vio con un problema.', $fuera, 'tidy-seo' ), $fuera ) ); ?></p><?php endif; ?>
					<p><button class="button" name="quitar" value="1"><?php esc_html_e( 'Quitar las marcadas', 'tidy-seo' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>

		<div class="seos-panel">
			<h3><?php esc_html_e( 'Páginas que no están en ningún sitemap', 'tidy-seo' ); ?></h3>
			<form method="post">
				<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
				<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
				<?php if ( $cand === null ) : ?>
					<p class="description"><?php esc_html_e( 'Esta lista sale de la auditoría. Enciende el módulo «Inspector y auditoría» y haz una pasada; mientras, puedes pegar las URLs abajo.', 'tidy-seo' ); ?></p>
				<?php elseif ( ! $cand ) : ?>
					<p class="description"><?php printf( esc_html__( 'La última auditoría no ha encontrado páginas indexables fuera de los sitemaps. %s', 'tidy-seo' ), '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-audit' ) ) . '">' . esc_html__( 'Ir a la auditoría', 'tidy-seo' ) . '</a>' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Las ha encontrado la auditoría siguiendo los enlaces de la web: responden bien, se pueden indexar y no están en ningún sitemap. Marca las que deban ir en este.', 'tidy-seo' ); ?></p>
					<?php foreach ( $cand as $grupo => $items ) : ?>
						<details class="seos-smc-grupo" data-seos-smc-grupo>
							<summary>
								<span class="seos-smc-grupo-nombre"><?php echo esc_html( $grupo ); ?></span>
								<span class="seos-smc-gris"><?php echo esc_html( sprintf( _n( '%d página', '%d páginas', count( $items ), 'tidy-seo' ), count( $items ) ) ); ?></span>
								<span class="seos-smc-marcadas" data-seos-smc-cuenta></span>
								<label class="seos-smc-todas"><input type="checkbox" data-seos-smc-todas> <?php esc_html_e( 'Todas', 'tidy-seo' ); ?></label>
							</summary>
							<ul class="seos-smc-lista">
								<?php foreach ( $items as $it ) : ?>
									<li><label>
										<input type="checkbox" name="anadir_urls[]" value="<?php echo esc_attr( $it['url'] ); ?>">
										<span class="seos-smc-ruta"><?php echo esc_html( $it['path'] ); ?></span>
										<span class="seos-smc-gris"><?php echo esc_html( $it['title'] ); ?></span>
										<?php if ( $it['enlaces'] ) : ?><span class="seos-smc-enlaces" title="<?php esc_attr_e( 'Páginas de la web que la enlazan', 'tidy-seo' ); ?>"><?php echo esc_html( sprintf( _n( '%d enlace', '%d enlaces', $it['enlaces'], 'tidy-seo' ), $it['enlaces'] ) ); ?></span><?php endif; ?>
									</label></li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endforeach; ?>
					<p class="seos-smc-total" data-seos-smc-total></p>
				<?php endif; ?>

				<h4><?php esc_html_e( 'O pégalas a mano', 'tidy-seo' ); ?></h4>
				<textarea name="pegadas" rows="4" class="large-text code" placeholder="<?php echo esc_attr( home_url( '/ruta/de/una-pagina/' ) . "\n/otra-ruta/" ); ?>"></textarea>
				<p class="description"><?php esc_html_e( 'Una por línea, URL completa o ruta. Solo de esta web; se comprueba cada una al añadirla.', 'tidy-seo' ); ?></p>
				<p><button class="button button-primary" name="anadir" value="1"><?php esc_html_e( 'Añadir al sitemap', 'tidy-seo' ); ?></button></p>
			</form>
		</div>
	</div>

	<details class="seos-smc-ajustes">
		<summary><?php esc_html_e( 'Renombrar este sitemap', 'tidy-seo' ); ?></summary>
		<form method="post">
			<?php wp_nonce_field( 'seos_smc', 'seos_smc_nonce' ); ?>
			<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
			<input type="text" name="name" class="regular-text" value="<?php echo esc_attr( $s['name'] ); ?>">
			<button class="button" name="renombrar" value="1"><?php esc_html_e( 'Renombrar', 'tidy-seo' ); ?></button>
			<p class="description"><?php esc_html_e( 'La URL del sitemap no cambia al renombrarlo: así Search Console lo sigue encontrando.', 'tidy-seo' ); ?></p>
		</form>
	</details>

	<script>
	/* Bloques desplegables: «Todas» marca el grupo sin abrirlo ni cerrarlo, y
	 * cada bloque dice cuántas lleva marcadas. */
	( function () {
		var grupos = document.querySelectorAll( '[data-seos-smc-grupo]' );
		var total  = document.querySelector( '[data-seos-smc-total]' );
		function contar() {
			var n = 0;
			grupos.forEach( function ( g ) {
				var cajas = g.querySelectorAll( 'input[name="anadir_urls[]"]' );
				var m = g.querySelectorAll( 'input[name="anadir_urls[]"]:checked' ).length;
				var todas = g.querySelector( '[data-seos-smc-todas]' );
				todas.checked = m === cajas.length;
				todas.indeterminate = m > 0 && m < cajas.length;
				g.querySelector( '[data-seos-smc-cuenta]' ).textContent = m ? m + ' <?php echo esc_js( __( 'marcadas', 'tidy-seo' ) ); ?>' : '';
				g.classList.toggle( 'is-marcado', m > 0 );
				n += m;
			} );
			if ( total ) total.textContent = n ? n + ' <?php echo esc_js( __( 'páginas marcadas para añadir', 'tidy-seo' ) ); ?>' : '';
		}
		grupos.forEach( function ( g ) {
			var todas = g.querySelector( '[data-seos-smc-todas]' );
			todas.closest( 'label' ).addEventListener( 'click', function ( e ) { e.stopPropagation(); } );
			todas.addEventListener( 'click', function ( e ) { e.stopPropagation(); } );
			todas.addEventListener( 'change', function () {
				g.querySelectorAll( 'input[name="anadir_urls[]"]' ).forEach( function ( i ) { i.checked = todas.checked; } );
				contar();
			} );
			g.addEventListener( 'change', function ( e ) { if ( e.target.name === 'anadir_urls[]' ) contar(); } );
		} );
		contar();
	}() );
	</script>
	<?php
}
