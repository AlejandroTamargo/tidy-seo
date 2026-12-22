<?php
/**
 * ¿De dónde sale cada 404?
 *
 * El log agrupa por URL y solo guardaba el último referer, así que no se
 * sabía quién mandaba a la gente a la página rota. Aquí:
 *   · se guardan todos los referers distintos de cada URL, con sus visitas
 *     (tabla {prefix}seos_404_refs);
 *   · se buscan las páginas de la web que enlazan a la URL: contenido de
 *     entradas y páginas (también el de Elementor), menús y, si el módulo de
 *     auditoría ha pasado, todo lo que pinta el tema (cabecera, pie, widgets);
 *   · se clasifica el caso (enlace interno, buscador, otra web, sonda de un
 *     bot…) y se propone un destino parecido para la redirección.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_rdm_refs_table() {
	return seos_rdm_table( 'seos_404_refs' );
}

/* Guarda la visita con su referer (vacío también: dice que llegó sin él). */
function seos_rdm_log_ref( $path, $referrer, $user_agent ) {
	global $wpdb;
	$t = seos_rdm_refs_table();
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO {$t} (url_hash, ref, ref_hash, user_agent, hits, first_seen, last_seen)
		 VALUES (%s, %s, %s, %s, 1, NOW(), NOW())
		 ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = NOW(), user_agent = VALUES(user_agent)",
		md5( $path ), $referrer, md5( $referrer ), $user_agent
	) );
}

/* Referers de varias URLs a la vez: [ url => [ filas por visitas ] ]. */
function seos_rdm_refs_for( $urls ) {
	global $wpdb;
	$urls = array_values( array_unique( array_filter( (array) $urls, 'strlen' ) ) );
	if ( ! $urls ) return array();
	$por_hash = array();
	foreach ( $urls as $u ) $por_hash[ md5( $u ) ] = $u;
	$t    = seos_rdm_refs_table();
	$in   = implode( ',', array_fill( 0, count( $por_hash ), '%s' ) );
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT url_hash, ref, user_agent, hits, last_seen FROM {$t} WHERE url_hash IN ($in) ORDER BY hits DESC, last_seen DESC",
		array_keys( $por_hash )
	) );
	$out = array();
	foreach ( (array) $rows as $r ) $out[ $por_hash[ $r->url_hash ] ][] = $r;
	return $out;
}

/* Quita los referers de URLs que ya no están en el log. */
function seos_rdm_prune_refs() {
	global $wpdb;
	$t = seos_rdm_refs_table();
	$l = seos_rdm_table( SEOS_RDM_TABLE_LOG );
	$wpdb->query( "DELETE r FROM {$t} r LEFT JOIN {$l} l ON MD5(l.url) = r.url_hash WHERE l.id IS NULL" );
}

/**
 * Qué tipo de origen es un referer.
 * Devuelve [ 'tipo' => interna|buscador|externa|ninguno, 'texto' => …, 'url' => …, 'editar' => … ].
 */
function seos_rdm_classify_ref( $ref ) {
	$ref = (string) $ref;
	if ( $ref === '' ) {
		return array( 'tipo' => 'ninguno', 'texto' => __( 'Sin referer', 'tidy-seo' ), 'url' => '', 'editar' => '' );
	}
	$host = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
	$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( $host !== '' && preg_replace( '#^www\.#', '', $host ) === preg_replace( '#^www\.#', '', $home ) ) {
		$id = url_to_postid( $ref );
		return array(
			'tipo'   => 'interna',
			'texto'  => $id ? get_the_title( $id ) : seos_rdm_normalize_path( $ref ),
			'url'    => $ref,
			'editar' => $id && current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '',
		);
	}
	$buscadores = array(
		'google' => 'Google', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'yahoo' => 'Yahoo',
		'yandex' => 'Yandex', 'ecosia' => 'Ecosia', 'baidu' => 'Baidu', 'naver' => 'Naver',
		'daum' => 'Daum', 'qwant' => 'Qwant', 'brave' => 'Brave', 'startpage' => 'Startpage',
	);
	foreach ( $buscadores as $clave => $nombre ) {
		if ( preg_match( '#(^|\.)' . $clave . '\.[a-z.]+$#', $host ) ) {
			/* translators: %s: nombre del buscador */
			return array( 'tipo' => 'buscador', 'texto' => sprintf( __( 'Buscador (%s)', 'tidy-seo' ), $nombre ), 'url' => $ref, 'editar' => '' );
		}
	}
	return array( 'tipo' => 'externa', 'texto' => $host !== '' ? $host : $ref, 'url' => $ref, 'editar' => '' );
}

/* Rutas que solo piden los bots que buscan fallos (otro CMS, archivos
 * sensibles). No las enlaza nadie y no hace falta redirigirlas. */
function seos_rdm_is_probe( $path ) {
	$patterns = apply_filters( 'seos_rdm_probe_patterns', array(
		'#^/(media/system|administrator|components|libraries|templates/system)/#i', // Joomla
		'#^/(sites/default|core/misc|user/(login|register))\b#i',                  // Drupal
		'#/\.(env|git|svn|hg|ds_store|aws|ssh|htpasswd|htaccess)(/|$)#i',
		'#(^|/)(phpmyadmin|pma|myadmin|adminer|cgi-bin|vendor/phpunit|boaform|actuator)(/|$)#i',
		'#(^|/)(wp-config|config|configuration|settings|database|backup|dump|db)\.(php|bak|old|sql|zip|tar|gz|txt|ya?ml|json|ini)(\.\w+)?$#i',
		'#\.(asp|aspx|jsp|cgi|pl|cfm|sql|bak|old|swp)$#i',
		'#^/(wp|wordpress|old|new|test|demo|backup|bk|site|blog)/wp-(admin|login|includes)#i',
		'#/(eval-stdin|shell|cmd|xleet|alfa|wso|c99|r57)\w*\.php$#i',
	) );
	foreach ( (array) $patterns as $re ) {
		if ( @preg_match( $re, $path ) ) return true;
	}
	return false;
}

/* Variantes con que una ruta puede aparecer escrita en HTML o en JSON. */
function seos_rdm_path_variants( $path ) {
	$cod = implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	$v   = array_unique( array( $path, $cod ) );
	return $v;
}

/* ¿Aparece en $texto un enlace exacto a $path (con o sin dominio, con o
 * sin barra final, también con las barras escapadas de JSON)? Devuelve los
 * textos de enlace encontrados ('' si es un enlace sin texto reconocible). */
function seos_rdm_find_links( $texto, $path ) {
	$home  = wp_parse_url( home_url() );
	$host  = preg_replace( '#^www\.#i', '', (string) ( $home['host'] ?? '' ) ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	$hosts = '(?:https?:)?(?:\\\\?/){2}(?:www\.)?' . preg_quote( $host, '#' );
	$hall  = array();
	foreach ( seos_rdm_path_variants( $path ) as $p ) {
		$ruta = str_replace( '/', '(?:\\\\?/)', preg_quote( $p, '#' ) );
		$re   = '#(?:' . $hosts . '|(?<=["\'(=\s]))' . $ruta . '(?:\\\\?/)?(?=["\'?\#\s<>)]|\\\\["\'])#i';
		if ( ! preg_match_all( $re, $texto, $m, PREG_OFFSET_CAPTURE ) ) continue;
		foreach ( $m[0] as $hit ) {
			/* Texto del enlace: lo que haya entre el > que cierra la etiqueta y el </a>. */
			$tras = substr( $texto, $hit[1], 600 );
			$anc  = preg_match( '#^[^>]*>(.*?)</a>#is', $tras, $a ) ? trim( wp_strip_all_tags( $a[1] ) ) : '';
			$hall[] = $anc;
		}
	}
	return $hall;
}

/**
 * Páginas de la web que enlazan a $path.
 * [ [ 'titulo', 'url', 'editar', 'donde', 'anclas' => [] ], … ]
 */
function seos_rdm_linking_pages( $path ) {
	global $wpdb;
	$out   = array();
	/* $url: ruta, para las páginas que la auditoría ve y no son un post. */
	$add   = function ( $id, $donde, $anclas = array(), $url = '' ) use ( &$out ) {
		$k = $id ? 'p' . $id : 'u' . $url;
		if ( isset( $out[ $k ] ) ) {
			$out[ $k ]['donde']  = array_values( array_unique( array_merge( $out[ $k ]['donde'], array( $donde ) ) ) );
			$out[ $k ]['anclas'] = array_values( array_unique( array_merge( $out[ $k ]['anclas'], $anclas ) ) );
			return;
		}
		$out[ $k ] = array(
			'titulo' => $id ? ( get_the_title( $id ) ?: '#' . $id ) : $url,
			'url'    => $id ? get_permalink( $id ) : home_url( $url ),
			'editar' => $id && current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '',
			'donde'  => array( $donde ),
			'anclas' => array_values( array_unique( array_filter( $anclas, 'strlen' ) ) ),
		);
	};

	$tipos = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	$tin   = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );

	/* 1. Contenido de entradas, páginas y tipos públicos. */
	foreach ( seos_rdm_path_variants( $path ) as $v ) {
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($tin) AND post_content LIKE %s LIMIT 300",
			array_merge( $tipos, array( '%' . $wpdb->esc_like( $v ) . '%' ) )
		) );
		foreach ( $ids as $id ) {
			$hall = seos_rdm_find_links( get_post_field( 'post_content', $id, 'raw' ), $path );
			if ( $hall ) $add( (int) $id, __( 'contenido', 'tidy-seo' ), $hall );
		}
	}

	/* 2. Constructores que guardan el diseño en metadatos (Elementor, Bricks,
	 *    Oxygen…): el JSON lleva las barras escapadas. */
	$metas = apply_filters( 'seos_rdm_builder_meta_keys', array( '_elementor_data', '_bricks_page_content_2', 'ct_builder_shortcodes', '_fl_builder_data' ) );
	if ( $metas ) {
		$min = implode( ',', array_fill( 0, count( $metas ), '%s' ) );
		foreach ( seos_rdm_path_variants( $path ) as $v ) {
			foreach ( array_unique( array( $v, str_replace( '/', '\\/', $v ) ) ) as $needle ) {
				$ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
					 WHERE p.post_status = 'publish' AND m.meta_key IN ($min) AND m.meta_value LIKE %s LIMIT 300",
					array_merge( $metas, array( '%' . $wpdb->esc_like( $needle ) . '%' ) )
				) );
				foreach ( $ids as $id ) {
					$texto = '';
					foreach ( $metas as $mk ) $texto .= ' ' . maybe_serialize( get_post_meta( $id, $mk, true ) );
					$hall = seos_rdm_find_links( $texto, $path );
					if ( $hall ) $add( (int) $id, __( 'constructor', 'tidy-seo' ), array() );
				}
			}
		}
	}

	/* 3. Menús: enlaces personalizados. */
	$items = $wpdb->get_results(
		"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m WHERE m.meta_key = '_menu_item_url' AND m.meta_value <> ''"
	);
	foreach ( (array) $items as $it ) {
		$h = (string) wp_parse_url( $it->meta_value, PHP_URL_HOST );
		if ( $h !== '' && ! seos_rdm_same_host( $h ) ) continue;
		if ( seos_rdm_normalize_path( $it->meta_value ) !== $path ) continue;
		$menus  = wp_get_object_terms( (int) $it->post_id, 'nav_menu', array( 'fields' => 'names' ) );
		$nombre = $menus && ! is_wp_error( $menus ) ? $menus[0] : '';
		$out[ 'menu' . $it->post_id ] = array(
			/* translators: %s: nombre del menú */
			'titulo' => $nombre !== '' ? sprintf( __( 'Menú «%s»', 'tidy-seo' ), $nombre ) : __( 'Menú', 'tidy-seo' ),
			'url'    => '',
			'editar' => current_user_can( 'edit_theme_options' ) ? admin_url( 'nav-menus.php' ) : '',
			'donde'  => array( __( 'menú', 'tidy-seo' ) ),
			'anclas' => array_filter( array( get_the_title( (int) $it->post_id ) ), 'strlen' ),
		);
	}

	/* 4. Última auditoría: ve el HTML ya pintado (tema, widgets, plantillas). */
	if ( function_exists( 'seos_audit_table' ) && function_exists( 'seos_audit_path' ) ) {
		$t = seos_audit_table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) {
			$aud    = seos_audit_path( $path );
			$needle = wp_json_encode( $aud );
			$rows   = $wpdb->get_results( $wpdb->prepare(
				"SELECT path, url, links FROM {$t} WHERE links LIKE %s LIMIT 300",
				'%' . $wpdb->esc_like( $needle ) . '%'
			) );
			foreach ( (array) $rows as $r ) {
				if ( ! in_array( $aud, (array) json_decode( (string) $r->links, true ), true ) ) continue;
				$id = url_to_postid( $r->url );
				$add( $id, __( 'página (auditoría)', 'tidy-seo' ), array(), $r->path );
			}
		}
	}

	return array_values( $out );
}

function seos_rdm_same_host( $host ) {
	$a = preg_replace( '#^www\.#', '', strtolower( (string) $host ) );
	$b = preg_replace( '#^www\.#', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	return $a === $b;
}

/* Contenidos publicados con un slug parecido al final de la ruta rota. */
function seos_rdm_guess_targets( $path ) {
	global $wpdb;
	$slug = sanitize_title( basename( preg_replace( '#\.(html?|php)$#i', '', $path ) ) );
	if ( strlen( $slug ) < 3 ) return array();
	$tipos = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	$tin   = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );
	$ids   = $wpdb->get_col( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($tin)
		 AND ( post_name = %s OR post_name LIKE %s ) ORDER BY ( post_name = %s ) DESC, CHAR_LENGTH(post_name) LIMIT 3",
		array_merge( $tipos, array( $slug, $wpdb->esc_like( $slug ) . '%', $slug ) )
	) );
	$out = array();
	foreach ( $ids as $id ) {
		$url = get_permalink( $id );
		if ( seos_rdm_normalize_path( $url ) === $path ) continue;
		$out[] = array( 'titulo' => get_the_title( $id ), 'url' => $url );
	}
	return $out;
}

/* Familia legible de un user agent. */
function seos_rdm_ua_label( $ua ) {
	$ua = (string) $ua;
	if ( $ua === '' ) return __( 'sin user agent', 'tidy-seo' );
	foreach ( array(
		'Googlebot' => 'Googlebot', 'bingbot' => 'Bingbot', 'AhrefsBot' => 'Ahrefs', 'SemrushBot' => 'Semrush',
		'GPTBot' => 'GPTBot', 'ClaudeBot' => 'ClaudeBot', 'facebookexternalhit' => 'Facebook', 'Twitterbot' => 'X / Twitter',
		'WhatsApp' => 'WhatsApp', 'Telegram' => 'Telegram', 'curl' => 'curl', 'python' => 'Python', 'Go-http' => 'Go',
	) as $k => $n ) {
		if ( stripos( $ua, $k ) !== false ) return $n;
	}
	$nav = preg_match( '#(Edg|OPR|Firefox|Chrome|Safari)/#', $ua, $m ) ? array( 'Edg' => 'Edge', 'OPR' => 'Opera' )[ $m[1] ] ?? $m[1] : '';
	$so  = preg_match( '#(iPhone|iPad|Android|Windows|Mac OS X|Linux)#', $ua, $s ) ? str_replace( 'Mac OS X', 'Mac', $s[1] ) : '';
	$txt = trim( $nav . ( $so !== '' ? ' · ' . $so : '' ), ' ·' );
	return $txt !== '' ? $txt : substr( $ua, 0, 40 );
}

/* Estado actual de la URL (AJAX, porque hace una petición HTTP). */
add_action( 'wp_ajax_seos_rdm_404_status', 'seos_rdm_ajax_404_status' );
function seos_rdm_ajax_404_status() {
	check_ajax_referer( 'seos_rdm_404_status' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();
	$path = seos_rdm_normalize_path( wp_unslash( $_POST['url'] ?? '' ) );
	$home = wp_parse_url( home_url() );
	$url  = ( $home['scheme'] ?? 'https' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path;
	$res  = wp_remote_get( $url, array( 'redirection' => 0, 'timeout' => 10, 'sslverify' => false, 'limit_response_size' => 4096, 'headers' => array( 'X-Seos-Check' => '1' ) ) );
	if ( is_wp_error( $res ) ) wp_send_json_success( array( 'txt' => $res->get_error_message(), 'ok' => false ) );
	$code = (int) wp_remote_retrieve_response_code( $res );
	$loc  = (string) wp_remote_retrieve_header( $res, 'location' );
	if ( $code >= 200 && $code < 300 ) {
		$txt = sprintf( __( 'Ahora responde %d: la página existe. Puedes marcarla como resuelta.', 'tidy-seo' ), $code );
	} elseif ( $code >= 300 && $code < 400 ) {
		$txt = sprintf( __( 'Ahora redirige (%1$d) a %2$s. Puedes marcarla como resuelta.', 'tidy-seo' ), $code, $loc );
	} elseif ( $code === 410 ) {
		$txt = __( 'Ahora responde 410 (eliminada). Puedes marcarla como resuelta.', 'tidy-seo' );
	} else {
		$txt = sprintf( __( 'Sigue respondiendo %d.', 'tidy-seo' ), $code );
	}
	wp_send_json_success( array( 'txt' => $txt, 'ok' => $code < 400 || $code === 410 ) );
}
