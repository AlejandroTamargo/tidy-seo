<?php
/**
 * Importador de Rank Math.
 *
 * Lee la base de datos directamente: funciona con Rank Math activo o no.
 * Nunca borra ni modifica nada de Rank Math. Se puede repetir: vuelve a
 * copiar encima de lo que la suite tuviera de antes.
 *
 * Claves comprobadas contra una base real (Rank Math 1.0.279, octubre
 * de 2026). Las que no aparecían allí (redirecciones,
 * 404, schema) siguen el formato documentado de Rank Math y se importan
 * solo si existen.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* rank_math_* → _seos_*. Mismo formato de valor: se copia tal cual. */
function seos_rm_meta_map() {
	return array(
		'rank_math_title'                => '_seos_title',
		'rank_math_description'          => '_seos_desc',
		'rank_math_focus_keyword'        => '_seos_keyword',
		'rank_math_canonical_url'        => '_seos_canonical',
		'rank_math_robots'               => '_seos_robots',
		'rank_math_advanced_robots'      => '_seos_robots_adv',
		'rank_math_facebook_title'       => '_seos_og_title',
		'rank_math_facebook_description' => '_seos_og_desc',
		'rank_math_facebook_image'       => '_seos_og_image',
		'rank_math_twitter_title'        => '_seos_tw_title',
		'rank_math_twitter_description'  => '_seos_tw_desc',
		'rank_math_pillar_content'       => '_seos_pillar',
		'rank_math_breadcrumb_title'     => '_seos_crumb',
		'rank_math_primary_category'     => '_seos_primary_category',
	);
}

function seos_import_rankmath( $simular = true ) {
	global $wpdb;
	$res  = array();
	$map  = seos_rm_meta_map();
	$hay  = false;

	/* ── Metadatos de entradas, términos y autores ── */
	foreach ( array( 'postmeta' => 'post_id', 'termmeta' => 'term_id', 'usermeta' => 'user_id' ) as $tabla => $col ) {
		$t   = $tabla === 'usermeta' ? $wpdb->usermeta : $wpdb->prefix . $tabla;
		$pk  = $tabla === 'usermeta' ? 'umeta_id' : 'meta_id';
		$total = 0;
		foreach ( $map as $from => $to ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE meta_key = %s AND meta_value <> ''", $from ) );
			if ( ! $n ) continue;
			$total += $n;
			if ( ! $simular ) {
				$wpdb->query( $wpdb->prepare(
					"DELETE d FROM {$t} d JOIN {$t} s ON s.{$col} = d.{$col} AND s.meta_key = %s AND s.meta_value <> '' WHERE d.meta_key = %s",
					$from, $to
				) );
				$wpdb->query( $wpdb->prepare(
					"INSERT INTO {$t} ({$col}, meta_key, meta_value) SELECT {$col}, %s, meta_value FROM {$t} WHERE meta_key = %s AND meta_value <> ''",
					$to, $from
				) );
			}
		}
		/* Categoría principal de otras taxonomías: rank_math_primary_{tax}. */
		if ( $tabla === 'postmeta' ) {
			$otras = $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$t} WHERE meta_key LIKE 'rank\\_math\\_primary\\_%' AND meta_key <> 'rank_math_primary_category'" );
			foreach ( $otras as $from ) {
				$to = '_seos_primary_' . substr( $from, strlen( 'rank_math_primary_' ) );
				$total += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE meta_key = %s", $from ) );
				if ( ! $simular ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE meta_key = %s", $to ) );
					$wpdb->query( $wpdb->prepare( "INSERT INTO {$t} ({$col}, meta_key, meta_value) SELECT {$col}, %s, meta_value FROM {$t} WHERE meta_key = %s", $to, $from ) );
				}
			}
			/* Schema por entrada: varias claves rank_math_schema_{Tipo}
			 * → un solo _seos_schema con todas. */
			$schema_n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE meta_key LIKE 'rank\\_math\\_schema\\_%'" );
			if ( $schema_n ) {
				$res[ __( 'Schema por entrada', 'tidy-seo' ) ] = $schema_n;
				$hay = true;
				if ( ! $simular ) {
					$filas = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$t} WHERE meta_key LIKE 'rank\\_math\\_schema\\_%'" );
					$por   = array();
					foreach ( $filas as $f ) $por[ $f->post_id ][ substr( $f->meta_key, 17 ) ] = maybe_unserialize( $f->meta_value );
					foreach ( $por as $pid => $schemas ) update_post_meta( $pid, '_seos_schema', $schemas );
				}
			}
		}
		$etq = array( 'postmeta' => __( 'Datos SEO de entradas y páginas', 'tidy-seo' ), 'termmeta' => __( 'Datos SEO de categorías y etiquetas', 'tidy-seo' ), 'usermeta' => __( 'Datos SEO de autores', 'tidy-seo' ) );
		if ( $total ) { $res[ $etq[ $tabla ] ] = $total; $hay = true; }
	}

	/* ── Ajustes ── */
	$titles  = get_option( 'rank-math-options-titles' );
	$general = get_option( 'rank-math-options-general' );
	$sitemap = get_option( 'rank-math-options-sitemap' );
	if ( is_array( $titles ) || is_array( $general ) || is_array( $sitemap ) ) {
		$hay = true;
		$res[ __( 'Plantillas de títulos, robots y redes', 'tidy-seo' ) ] = is_array( $titles ) ? __( 'sí', 'tidy-seo' ) : __( 'no', 'tidy-seo' );
		$res[ __( 'Ajustes del sitemap', 'tidy-seo' ) ]                  = is_array( $sitemap ) ? __( 'sí', 'tidy-seo' ) : __( 'no', 'tidy-seo' );
		$rtxt = is_array( $general ) ? trim( (string) ( $general['robots_txt_content'] ?? '' ) ) : '';
		$res[ __( 'robots.txt personalizado', 'tidy-seo' ) ] = $rtxt !== '' ? __( 'sí', 'tidy-seo' ) : __( 'no (se usa el de WordPress)', 'tidy-seo' );
		if ( ! $simular ) seos_import_rankmath_options( is_array( $titles ) ? $titles : array(), is_array( $general ) ? $general : array(), is_array( $sitemap ) ? $sitemap : array() );
	}

	/* ── Redirecciones (módulo de redirecciones de Rank Math) ── */
	$rt = $wpdb->prefix . 'rank_math_redirections';
	if ( strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rt ) ), $rt ) === 0 ) {
		$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rt}" );
		if ( $n ) {
			$hay = true;
			$res[ __( 'Redirecciones', 'tidy-seo' ) ] = $n;
			if ( ! $simular ) $res[ __( 'Redirecciones importadas', 'tidy-seo' ) ] = seos_import_rankmath_redirects( $rt );
		}
	}
	$lt = $wpdb->prefix . 'rank_math_404_logs';
	if ( strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lt ) ), $lt ) === 0 ) {
		$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$lt}" );
		if ( $n ) {
			$hay = true;
			$res[ __( 'Registro de 404', 'tidy-seo' ) ] = $n;
			if ( ! $simular && function_exists( 'seos_rdm_table' ) ) {
				$dest = seos_rdm_table( SEOS_RDM_TABLE_LOG );
				$wpdb->query( "INSERT INTO {$dest} (url, referrer, user_agent, hits, first_seen, last_seen)
					SELECT uri, IFNULL(referer,''), IFNULL(user_agent,''), times, accessed, accessed FROM {$lt}
					ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits)" );
			}
		}
	}

	$res['_hay'] = $hay;
	return $res;
}

function seos_import_rankmath_options( $t, $g, $s ) {
	$on  = function ( $v ) { return $v === 'on' || $v === true || $v === 1 || $v === '1'; };
	$rob = function ( $v ) { $v = (array) $v; return in_array( 'noindex', $v, true ) ? array( 'noindex' ) : array( 'index' ); };
	$new = array();

	$copy = array(
		'title_separator'      => 'separator',
		'website_name'         => 'site_name',
		'homepage_title'       => 'home_title',
		'homepage_description' => 'home_desc',
		'author_archive_title' => 'author_title',
		'date_archive_title'   => 'date_title',
		'search_title'         => 'search_title',
		'404_title'            => '404_title',
		'twitter_card_type'    => 'twitter_card',
		'open_graph_image'     => 'og_default_image',
		'knowledgegraph_type'  => 'kg_type',
		'knowledgegraph_name'  => 'kg_name',
		'knowledgegraph_logo'  => 'kg_logo',
		'twitter_author_names' => 'twitter_site',
	);
	foreach ( $copy as $from => $to ) {
		if ( isset( $t[ $from ] ) && $t[ $from ] !== '' ) $new[ $to ] = $t[ $from ];
	}
	if ( isset( $t['author_robots'] ) && $on( $t['author_custom_robots'] ?? '' ) ) $new['author_robots'] = $rob( $t['author_robots'] );
	if ( isset( $t['date_archive_robots'] ) ) $new['date_robots'] = $rob( $t['date_archive_robots'] );
	/* Sin la opción de títulos de Rank Math no hay nada que traducir: no
	 * se pisan los ajustes que ya tenga la suite. */
	if ( $t ) {
		$new['disable_date']      = $on( $t['disable_date_archives'] ?? '' ) ? 1 : 0;
		$new['disable_author']    = $on( $t['disable_author_archives'] ?? '' ) ? 1 : 0;
		$new['noindex_search']    = $on( $t['noindex_search'] ?? 'on' ) ? 1 : 0;
		$new['noindex_empty_tax'] = $on( $t['noindex_empty_taxonomies'] ?? '' ) ? 1 : 0;
	}
	if ( isset( $t['advanced_robots_global'] ) && is_array( $t['advanced_robots_global'] ) ) $new['robots_advanced'] = $t['advanced_robots_global'];

	$pts = array();
	foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
		if ( ! isset( $t[ "pt_{$pt}_title" ] ) && ! isset( $t[ "pt_{$pt}_description" ] ) ) continue;
		$custom = $on( $t[ "pt_{$pt}_custom_robots" ] ?? '' ) || $pt === 'attachment';
		$pts[ $pt ] = array(
			'title'  => (string) ( $t[ "pt_{$pt}_title" ] ?? '%title% %sep% %sitename%' ),
			'desc'   => (string) ( $t[ "pt_{$pt}_description" ] ?? '%excerpt%' ),
			'robots' => $custom ? $rob( $t[ "pt_{$pt}_robots" ] ?? array() ) : array( 'index' ),
		);
	}
	if ( $pts ) $new['post_types'] = $pts;

	$txs = array();
	foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tx ) {
		if ( ! isset( $t[ "tax_{$tx}_title" ] ) ) continue;
		$custom = $on( $t[ "tax_{$tx}_custom_robots" ] ?? '' );
		$txs[ $tx ] = array(
			'title'  => (string) $t[ "tax_{$tx}_title" ],
			'desc'   => (string) ( $t[ "tax_{$tx}_description" ] ?? '%term_description%' ),
			'robots' => $custom ? $rob( $t[ "tax_{$tx}_robots" ] ?? array() ) : array( 'index' ),
		);
	}
	if ( $txs ) $new['taxonomies'] = $txs;

	if ( $g ) $new['attachment_redirect'] = $on( $g['attachment_redirect_urls'] ?? 'on' ) ? 1 : 0;
	foreach ( array( 'google_verify' => 'verify_google', 'bing_verify' => 'verify_bing', 'yandex_verify' => 'verify_yandex' ) as $from => $to ) {
		if ( ! empty( $g[ $from ] ) ) $new[ $to ] = $g[ $from ];
	}
	seos_set( 'titles', $new );

	$rtxt = trim( (string) ( $g['robots_txt_content'] ?? '' ) );
	if ( $rtxt !== '' ) update_option( 'seos_robots_txt', $rtxt );

	if ( $s ) {
		$sm = array( 'per_page' => (int) ( $s['items_per_page'] ?? 200 ) ?: 200, 'post_types' => array(), 'taxonomies' => array() );
		foreach ( $s as $k => $v ) {
			if ( preg_match( '/^pt_(.+)_sitemap$/', $k, $m ) && $on( $v ) )  $sm['post_types'][] = $m[1];
			if ( preg_match( '/^tax_(.+)_sitemap$/', $k, $m ) && $on( $v ) ) $sm['taxonomies'][] = $m[1];
		}
		$sm['authors'] = $on( $s['authors_sitemap'] ?? '' ) ? 1 : 0;
		$sm['images']  = $on( $s['include_images'] ?? '' ) ? 1 : 0;
		seos_set( 'sitemap', $sm );
	}
}

/* Redirecciones de Rank Math: varios orígenes por fila, cada uno con su
 * forma de comparar. Las que no son «exacta» se pasan a regex, que es lo
 * que entiende el módulo de redirecciones. */
function seos_import_rankmath_redirects( $tabla ) {
	global $wpdb;
	if ( ! function_exists( 'seos_rdm_table' ) ) return 0;
	$dest = seos_rdm_table( SEOS_RDM_TABLE_REDIRECTS );
	$n    = 0;
	foreach ( $wpdb->get_results( "SELECT * FROM {$tabla}" ) as $row ) {
		$sources = maybe_unserialize( $row->sources );
		foreach ( (array) $sources as $src ) {
			$pat  = (string) ( $src['pattern'] ?? '' );
			$cmp  = (string) ( $src['comparison'] ?? 'exact' );
			if ( $pat === '' ) continue;
			$q     = preg_quote( ltrim( $pat, '/' ), '#' );
			$regex = 0;
			$from  = '/' . ltrim( $pat, '/' );
			if ( $cmp === 'regex' )    { $from = '#' . str_replace( '#', '\#', $pat ) . '#'; $regex = 1; }
			if ( $cmp === 'contains' ) { $from = '#' . $q . '#'; $regex = 1; }
			if ( $cmp === 'start' )    { $from = '#^/' . $q . '#'; $regex = 1; }
			if ( $cmp === 'end' )      { $from = '#' . $q . '$#'; $regex = 1; }
			$code = (int) $row->header_code;
			$wpdb->insert( $dest, array(
				'source'    => $from,
				'target'    => (string) $row->url_to,
				'type'      => in_array( $code, array( 301, 302, 307, 308, 410, 451 ), true ) ? ( $code === 451 ? 410 : $code ) : 301,
				'is_regex'  => $regex,
				'is_active' => ( $row->status ?? 'active' ) === 'active' ? 1 : 0,
				'note'      => 'Rank Math',
				'hits'      => (int) ( $row->hits ?? 0 ),
			) );
			$n++;
		}
	}
	return $n;
}
