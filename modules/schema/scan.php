<?php
/**
 * Schema · escáner y validador.
 *
 * El escáner pide la página a la propia web (sin sesión, como Google) en
 * modo original, saca sus bloques y cruza cada uno con los cambios
 * guardados. El validador mira lo que Google pide para sus resultados
 * enriquecidos: no es el validador oficial, pero caza lo que más se rompe
 * (campos obligatorios, URLs relativas, tipos repetidos en la página).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function seos_schema_token() {
	$k = (string) get_transient( 'seos_schema_token' );
	if ( $k === '' ) {
		$k = wp_generate_password( 32, false, false );
		set_transient( 'seos_schema_token', $k, HOUR_IN_SECONDS );
	}
	return $k;
}

/* Escanea una ruta. Devuelve todo lo que pinta el panel, o WP_Error. */
function seos_schema_scan( $path ) {
	$url = seos_schema_url( $path );
	$res = wp_remote_get( add_query_arg( 'seos_schema_original', seos_schema_token(), $url ), array(
		'timeout'     => 30,
		'redirection' => 3,
		'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
		'user-agent'  => 'Mozilla/5.0 (compatible; Tidy-SEO-Schema/' . SEOS_VERSION . ')',
		'headers'     => array( 'Cache-Control' => 'no-cache' ),
	) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'seos_schema_fetch', sprintf( __( 'No se ha podido leer la página: %s', 'tidy-seo' ), $res->get_error_message() ) );
	}
	$code     = (int) wp_remote_retrieve_response_code( $res );
	$html     = (string) wp_remote_retrieve_body( $res );
	$template = (string) wp_remote_retrieve_header( $res, 'x-seos-template' );
	$blocks   = seos_schema_extract( $html );
	$edits    = seos_schema_edits( $path );
	$head_end = stripos( $html, '</head>' );
	$marcas   = seos_schema_markers( $html );

	/* Este escaneo es del HTML original: sus huellas son las buenas. */
	seos_schema_record( $path, $html, $blocks );
	$globales = seos_schema_global_edits();

	$items = array();
	$datos = array(); // lo que de verdad sale, para los avisos de página
	foreach ( $blocks as $b ) {
		$hash = seos_schema_hash( $b );
		$e    = $edits[ $b['key'] ] ?? null;
		unset( $edits[ $b['key'] ] );
		$global = false;
		if ( ! $e && isset( $globales[ $hash ] ) ) {
			$e      = $globales[ $hash ];
			$global = true;
		}
		$item = array(
			'key'      => $b['key'],
			'types'    => seos_schema_types( $b['data'] ),
			'where'    => ( $head_end !== false && $b['start'] < $head_end ) ? 'head' : 'body',
			'source'   => seos_schema_guess_source( $b, $template, $marcas, $path ),
			'original' => is_array( $b['data'] ) ? seos_schema_pretty( $b['data'] ) : $b['raw'],
			'hash'     => $hash,
			'pages'    => seos_schema_global_count( $hash ),
			'issues'   => seos_schema_validate( $b['data'] ),
			'summary'  => seos_schema_summary( $b['data'] ),
			'status'   => 'tema',
		);
		if ( $e ) {
			$item['status'] = ( $e['action'] === 'remove' ? 'desactivado' : 'editado' ) . ( $global ? '-global' : '' );
			$item['stale']  = ! $global && $e['original_hash'] !== '' && $e['original_hash'] !== $hash;
			$item['when']   = $e['updated_at'];
			if ( $e['action'] === 'replace' ) {
				$d = json_decode( (string) $e['json'], true );
				$item['json']         = (string) $e['json'];
				$item['edit_issues']  = seos_schema_validate( is_array( $d ) ? $d : null );
				$item['edit_summary'] = seos_schema_summary( is_array( $d ) ? $d : null );
				$item['edit_types']   = seos_schema_types( is_array( $d ) ? $d : null );
				$datos[] = is_array( $d ) ? $d : null;
			}
		} else {
			$datos[] = $b['data'];
		}
		$items[] = $item;
	}

	/* Lo que queda: bloques añadidos y cambios cuyo bloque el tema ya no
	 * imprime. */
	foreach ( $edits as $key => $e ) {
		$d = json_decode( (string) $e['json'], true );
		$d = is_array( $d ) ? $d : null;
		if ( $e['action'] === 'add' ) {
			$items[] = array(
				'key' => $key, 'types' => seos_schema_types( $d ), 'where' => 'head', 'source' => 'Tidy SEO',
				'json' => (string) $e['json'], 'issues' => seos_schema_validate( $d ), 'summary' => seos_schema_summary( $d ),
				'status' => 'añadido', 'when' => $e['updated_at'],
			);
			$datos[] = $d;
		} else {
			$items[] = array(
				'key' => $key, 'types' => array(), 'where' => '', 'source' => '', 'json' => (string) $e['json'],
				'issues' => array(), 'summary' => array(), 'status' => 'huerfano', 'action' => $e['action'], 'when' => $e['updated_at'],
			);
		}
	}

	/* Bloques globales creados en el plugin que también salen aquí. Se
	 * enseñan con las variables sin rellenar: se editan en «Globales». */
	foreach ( seos_schema_global_adds() as $key => $e ) {
		if ( ! seos_schema_scope_path( $e['scope'], $path ) ) continue;
		$d = json_decode( (string) $e['json'], true );
		$d = is_array( $d ) ? $d : null;
		$items[] = array(
			'key' => $key, 'types' => seos_schema_types( $d ), 'where' => 'head', 'source' => __( 'Tidy SEO (global)', 'tidy-seo' ),
			'json' => (string) $e['json'], 'issues' => seos_schema_validate( $d ), 'summary' => seos_schema_summary( $d ),
			'status' => 'global', 'scope' => seos_schema_scopes()[ $e['scope'] ] ?? $e['scope'], 'when' => $e['updated_at'],
		);
		$datos[] = $d;
	}

	$page_issues = seos_schema_page_issues( $datos );
	if ( $code !== 200 ) {
		array_unshift( $page_issues, array( 'nivel' => 'error', 'msg' => sprintf( __( 'La página responde %d, no 200.', 'tidy-seo' ), $code ) ) );
	}

	$out = array(
		'path'        => $path,
		'url'         => $url,
		'code'        => $code,
		'template'    => $template,
		'blocks'      => $items,
		'page_issues' => $page_issues,
	);
	seos_schema_store_scan( $out );
	return $out;
}

/* Resumen del último escaneo de cada ruta, para la lista de URLs. */
function seos_schema_store_scan( $scan ) {
	$all   = (array) get_option( 'seos_schema_scans', array() );
	$types = array();
	$err   = 0;
	$warn  = 0;
	$edits = 0;
	foreach ( $scan['blocks'] as $b ) {
		$editado = in_array( $b['status'], array( 'editado', 'editado-global' ), true );
		if ( in_array( $b['status'], array( 'huerfano', 'desactivado', 'desactivado-global' ), true ) ) { $edits++; continue; }
		if ( $b['status'] !== 'tema' ) $edits++;
		$iss   = $editado ? $b['edit_issues'] : $b['issues'];
		$types = array_merge( $types, $editado ? $b['edit_types'] : $b['types'] );
		foreach ( $iss as $i ) $i['nivel'] === 'error' ? $err++ : $warn++;
	}
	foreach ( $scan['page_issues'] as $i ) $i['nivel'] === 'error' ? $err++ : $warn++;
	/* Se mezcla con lo que ya hay: las huellas (hashes) no se pierden. */
	$all[ $scan['path'] ] = array_merge( $all[ $scan['path'] ] ?? array(), array(
		't'     => time(),
		'code'  => $scan['code'],
		'types' => array_values( array_unique( $types ) ),
		'err'   => $err,
		'warn'  => $warn,
		'edits' => $edits,
	) );
	update_option( 'seos_schema_scans', $all, false );
	return $all[ $scan['path'] ];
}

function seos_schema_pretty( $data ) {
	return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/* ── De dónde sale ─────────────────────────────────────────── */

/* Zonas del HTML que marcan los plugins SEO conocidos. */
function seos_schema_markers( $html ) {
	$pares = array(
		array( '<!-- Tidy SEO -->', '<!-- /Tidy SEO -->', 'Tidy SEO' ),
		array( '<!-- Search Engine Optimization by Rank Math', '<!-- /Rank Math', 'Rank Math' ),
		array( '<!-- This site is optimized with the Yoast SEO', '<!-- / Yoast SEO', 'Yoast SEO' ),
		array( '<!--seos:content-->', '<!--/seos:content-->', __( 'el contenido de la entrada (editor)', 'tidy-seo' ) ),
	);
	$zonas = array();
	foreach ( $pares as $p ) {
		$off = 0;
		while ( ( $a = strpos( $html, $p[0], $off ) ) !== false ) {
			$z = strpos( $html, $p[1], $a );
			$zonas[] = array( $a, $z === false ? $a : $z, $p[2] );
			$off = $a + 1;
		}
	}
	return $zonas;
}

/* Archivos PHP del tema (y mu-plugins) con un '@type' => 'Algo' dentro:
 * ruta relativa a wp-content => tipos que nombran. Se cachea una hora. */
function seos_schema_source_files() {
	$cache = get_transient( 'seos_schema_src' );
	if ( is_array( $cache ) ) return $cache;
	$dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
	if ( is_dir( WPMU_PLUGIN_DIR ) ) $dirs[] = WPMU_PLUGIN_DIR;
	$base  = wp_normalize_path( WP_CONTENT_DIR );
	$files = array();
	$n     = 0;
	foreach ( $dirs as $dir ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( ++$n > 3000 ) break 2;
			$p = wp_normalize_path( $f->getPathname() );
			if ( substr( $p, -4 ) !== '.php' || $f->getSize() > 524288 || preg_match( '#/(vendor|node_modules)/#', $p ) ) continue;
			$c = (string) file_get_contents( $p );
			if ( strpos( $c, '@type' ) === false ) continue;
			preg_match_all( '#[\'"]@type[\'"]\s*(?:=>|:)\s*[\'"]([A-Za-z]+)[\'"]#', $c, $m );
			if ( empty( $m[1] ) ) continue;
			$files[ ltrim( str_replace( $base, '', $p ), '/' ) ] = array(
				'types'  => array_values( array_unique( $m[1] ) ),
				'prints' => stripos( $c, 'ld+json' ) !== false,
			);
		}
	}
	set_transient( 'seos_schema_src', $files, HOUR_IN_SECONDS );
	return $files;
}

function seos_schema_guess_source( $b, $template, $marcas, $path = '' ) {
	foreach ( $marcas as $z ) {
		if ( $b['start'] > $z[0] && $b['start'] < $z[1] ) return $z[2];
	}
	$types = array();
	foreach ( seos_schema_types( $b['data'] ) as $t ) $types = array_merge( $types, explode( '+', $t ) );
	if ( ! $types ) return '';

	$cand = array();
	foreach ( seos_schema_source_files() as $rel => $f ) {
		if ( array_diff( $types, $f['types'] ) ) continue;
		$cand[ $rel ] = $f['prints'];
	}
	if ( ! $cand ) return __( 'otro plugin o código sin localizar', 'tidy-seo' );
	if ( $template !== '' && isset( $cand[ $template ] ) ) return $template;
	if ( count( $cand ) === 1 ) return key( $cand );
	/* Desempate: primero el archivo cuyo nombre se parece a la URL o a la
	 * plantilla («/productos/…» → inc/productos.php), y luego los que
	 * imprimen el bloque ellos mismos. */
	$palabras = array_filter( preg_split( '#[^a-z]+#', strtolower( $path . ' ' . basename( $template, '.php' ) ) ), function ( $w ) { return strlen( $w ) >= 4; } );
	$nota = array();
	foreach ( $cand as $rel => $imprime ) {
		$nombre = strtolower( basename( $rel, '.php' ) );
		$n      = 0;
		foreach ( $palabras as $w ) {
			if ( strpos( $nombre, substr( $w, 0, 4 ) ) !== false ) $n++;
		}
		$nota[ $rel ] = $n * 2 + ( $imprime ? 1 : 0 );
	}
	arsort( $nota );
	$top = array_slice( array_keys( $nota ), 0, 3 );
	return sprintf( __( 'uno de: %s', 'tidy-seo' ), implode( ', ', $top ) ) . ( count( $cand ) > 3 ? '…' : '' );
}

/* ── Resumen legible ───────────────────────────────────────── */

function seos_schema_label( $n ) {
	foreach ( array( 'name', 'headline', 'title' ) as $k ) {
		if ( ! empty( $n[ $k ] ) && is_string( $n[ $k ] ) ) return wp_html_excerpt( $n[ $k ], 70, '…' );
	}
	return '';
}

/* Una línea por nodo de primer nivel: «FAQPage · 6 preguntas». */
function seos_schema_summary( $data ) {
	$out = array();
	foreach ( seos_schema_top_nodes( $data ) as $n ) {
		$t     = seos_schema_type_str( $n );
		$extra = seos_schema_label( $n );
		if ( strpos( $t, 'FAQPage' ) !== false && isset( $n['mainEntity'] ) ) {
			$extra = sprintf( _n( '%d pregunta', '%d preguntas', count( seos_schema_list( $n['mainEntity'] ) ), 'tidy-seo' ), count( seos_schema_list( $n['mainEntity'] ) ) );
		} elseif ( strpos( $t, 'BreadcrumbList' ) !== false && isset( $n['itemListElement'] ) ) {
			$nombres = array();
			foreach ( seos_schema_list( $n['itemListElement'] ) as $li ) {
				$nombres[] = (string) ( $li['name'] ?? ( is_array( $li['item'] ?? null ) ? ( $li['item']['name'] ?? '?' ) : '?' ) );
			}
			$extra = implode( ' › ', $nombres );
		} elseif ( strpos( $t, 'ItemList' ) !== false && isset( $n['itemListElement'] ) ) {
			$extra = sprintf( _n( '%d elemento', '%d elementos', count( seos_schema_list( $n['itemListElement'] ) ), 'tidy-seo' ), count( seos_schema_list( $n['itemListElement'] ) ) );
		}
		if ( strpos( $t, 'Rating' ) !== false && isset( $n['ratingValue'] ) ) {
			$cuantas = $n['reviewCount'] ?? ( $n['ratingCount'] ?? null );
			$extra   = '★ ' . $n['ratingValue'] . ( $cuantas !== null ? ' (' . $cuantas . ')' : '' );
		}
		if ( isset( $n['aggregateRating']['ratingValue'] ) ) {
			$extra .= ( $extra !== '' ? ' · ' : '' ) . '★ ' . $n['aggregateRating']['ratingValue'];
		}
		$out[] = array( 'type' => $t !== '' ? $t : '—', 'text' => $extra );
	}
	return $out;
}

/* Un valor que puede ser un objeto o una lista de objetos, como lista. */
function seos_schema_list( $v ) {
	if ( ! is_array( $v ) ) return array();
	return wp_is_numeric_array( $v ) ? array_values( array_filter( $v, 'is_array' ) ) : array( $v );
}

/* ── Validación ────────────────────────────────────────────── */

function seos_schema_rules() {
	$art = array( 'req' => array( 'headline' ), 'rec' => array( 'image', 'datePublished', 'author' ) );
	return apply_filters( 'seos/schema/rules', array(
		'FAQPage'             => array( 'req' => array( 'mainEntity' ) ),
		'Question'            => array( 'req' => array( 'name', 'acceptedAnswer' ) ),
		'Answer'              => array( 'req' => array( 'text' ) ),
		'BreadcrumbList'      => array( 'req' => array( 'itemListElement' ) ),
		'ListItem'            => array( 'req' => array( 'position' ) ),
		'Article'             => $art,
		'BlogPosting'         => $art,
		'NewsArticle'         => $art,
		'Course'              => array( 'req' => array( 'name', 'description' ), 'rec' => array( 'provider' ) ),
		'Organization'        => array( 'req' => array( 'name' ), 'rec' => array( 'url', 'logo' ) ),
		'WebSite'             => array( 'req' => array( 'name', 'url' ) ),
		'Person'              => array( 'req' => array( 'name' ) ),
		'AggregateRating'     => array( 'req' => array( 'ratingValue' ), 'one' => array( 'ratingCount', 'reviewCount' ) ),
		'Rating'              => array( 'req' => array( 'ratingValue' ) ),
		'Review'              => array( 'req' => array( 'author', 'reviewRating' ) ),
		'Product'             => array( 'req' => array( 'name' ), 'one' => array( 'offers', 'review', 'aggregateRating' ) ),
		'Offer'               => array( 'rec' => array( 'price', 'priceCurrency' ) ),
		'Event'               => array( 'req' => array( 'name', 'startDate', 'location' ) ),
		'HowTo'               => array( 'req' => array( 'name', 'step' ) ),
		'ItemList'            => array( 'req' => array( 'itemListElement' ) ),
		'VideoObject'         => array( 'req' => array( 'name', 'thumbnailUrl', 'uploadDate' ) ),
		'LocalBusiness'       => array( 'req' => array( 'name', 'address' ) ),
		'Recipe'              => array( 'req' => array( 'name', 'image' ) ),
		'SoftwareApplication' => array( 'req' => array( 'name' ), 'one' => array( 'offers', 'aggregateRating' ) ),
	) );
}

function seos_schema_vacio( $v ) {
	return $v === null || $v === '' || $v === array();
}

/* Lista de avisos: [ 'nivel' => error|aviso, 'msg' => … ]. Un error quiere
 * decir que Google no usará ese resultado enriquecido; un aviso, que se
 * puede mejorar. */
function seos_schema_validate( $data ) {
	if ( ! is_array( $data ) ) {
		return array( array( 'nivel' => 'error', 'msg' => __( 'No es JSON válido: Google ignora el bloque entero.', 'tidy-seo' ) ) );
	}
	$iss = array();

	/* @context: en el objeto, o en cada nodo si es una lista. */
	$con_contexto = wp_is_numeric_array( $data ) ? $data : array( $data );
	foreach ( $con_contexto as $n ) {
		$c = is_array( $n ) ? ( $n['@context'] ?? '' ) : '';
		$c = is_array( $c ) ? wp_json_encode( $c ) : (string) $c;
		if ( $c === '' ) {
			$iss[] = array( 'nivel' => 'error', 'msg' => __( 'Falta «@context»: debería ser "https://schema.org".', 'tidy-seo' ) );
		} elseif ( stripos( $c, 'schema.org' ) === false ) {
			$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( '«@context» es "%s", no schema.org.', 'tidy-seo' ), $c ) );
		}
	}

	$por_id = array();
	foreach ( seos_schema_top_nodes( $data ) as $n ) {
		if ( seos_schema_type_str( $n ) === '' ) {
			$iss[] = array( 'nivel' => 'error', 'msg' => __( 'Hay un nodo de primer nivel sin «@type».', 'tidy-seo' ) );
		}
		if ( ! empty( $n['@id'] ) && is_string( $n['@id'] ) ) $por_id[ $n['@id'] ] = $n;
		seos_schema_walk( $n, true, $iss, 0 );
	}

	/* La misma cosa valorada dos veces en un @graph: dentro del nodo y en
	 * un AggregateRating suelto que apunta a él. */
	foreach ( seos_schema_top_nodes( $data ) as $n ) {
		if ( ! in_array( 'AggregateRating', (array) ( $n['@type'] ?? array() ), true ) ) continue;
		$ref = $n['itemReviewed']['@id'] ?? null;
		if ( ! is_string( $ref ) || empty( $por_id[ $ref ]['aggregateRating'] ) ) continue;
		$dentro = $por_id[ $ref ]['aggregateRating'];
		$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf(
			__( '%1$s tiene dos AggregateRating: uno dentro (%2$s) y otro suelto que apunta a él (%3$s). Deja solo uno.', 'tidy-seo' ),
			seos_schema_type_str( $por_id[ $ref ] ),
			isset( $dentro['ratingValue'] ) ? '★ ' . $dentro['ratingValue'] : '?',
			isset( $n['ratingValue'] ) ? '★ ' . $n['ratingValue'] : '?'
		) );
	}

	/* Sin repetidos y con un tope, para que un bloque roto no inunde el panel. */
	$uniq = array();
	foreach ( $iss as $i ) $uniq[ $i['nivel'] . $i['msg'] ] = $i;
	usort( $uniq, function ( $a, $b ) { return strcmp( $b['nivel'], $a['nivel'] ); } ); // error antes que aviso
	return array_slice( array_values( $uniq ), 0, 25 );
}

function seos_schema_walk( $node, $top, &$iss, $depth ) {
	if ( ! is_array( $node ) || $depth > 12 ) return;
	if ( wp_is_numeric_array( $node ) ) {
		foreach ( $node as $v ) seos_schema_walk( $v, false, $iss, $depth + 1 );
		return;
	}
	$rules = seos_schema_rules();
	$tipos = isset( $node['@type'] ) ? (array) $node['@type'] : array();
	foreach ( $tipos as $t ) {
		$t = (string) $t;
		$r = $rules[ $t ] ?? null;
		if ( $r ) {
			foreach ( $r['req'] ?? array() as $p ) {
				if ( seos_schema_vacio( $node[ $p ] ?? null ) ) {
					$iss[] = array( 'nivel' => 'error', 'msg' => sprintf( __( '%1$s: falta «%2$s», obligatorio para Google.', 'tidy-seo' ), $t, $p ) );
				}
			}
			foreach ( $r['rec'] ?? array() as $p ) {
				if ( seos_schema_vacio( $node[ $p ] ?? null ) ) {
					$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( '%1$s: conviene añadir «%2$s».', 'tidy-seo' ), $t, $p ) );
				}
			}
			if ( ! empty( $r['one'] ) ) {
				$hay = false;
				foreach ( $r['one'] as $p ) if ( ! seos_schema_vacio( $node[ $p ] ?? null ) ) $hay = true;
				if ( ! $hay ) {
					$iss[] = array( 'nivel' => 'error', 'msg' => sprintf( __( '%1$s: necesita al menos uno de %2$s.', 'tidy-seo' ), $t, '«' . implode( '», «', $r['one'] ) . '»' ) );
				}
			}
		}
		/* Una valoración o una reseña sueltas tienen que decir de qué son. */
		if ( $top && in_array( $t, array( 'AggregateRating', 'Review' ), true ) && seos_schema_vacio( $node['itemReviewed'] ?? null ) ) {
			$iss[] = array( 'nivel' => 'error', 'msg' => sprintf( __( '%s suelto, sin «itemReviewed»: Google no sabe qué se valora.', 'tidy-seo' ), $t ) );
		}
		if ( $t === 'BreadcrumbList' ) {
			$items = seos_schema_list( $node['itemListElement'] ?? null );
			foreach ( $items as $i => $li ) {
				$nombre = $li['name'] ?? ( is_array( $li['item'] ?? null ) ? ( $li['item']['name'] ?? '' ) : '' );
				if ( seos_schema_vacio( $nombre ) ) {
					$iss[] = array( 'nivel' => 'error', 'msg' => sprintf( __( 'BreadcrumbList: el paso %d no tiene «name».', 'tidy-seo' ), $i + 1 ) );
				}
				if ( $i < count( $items ) - 1 && seos_schema_vacio( $li['item'] ?? null ) ) {
					$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( 'BreadcrumbList: el paso %d no tiene «item» (su URL); solo el último puede ir sin ella.', 'tidy-seo' ), $i + 1 ) );
				}
			}
		}
		if ( in_array( $t, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) && is_string( $node['headline'] ?? null ) && mb_strlen( $node['headline'] ) > 110 ) {
			$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( '%s: «headline» pasa de 110 caracteres y Google lo corta.', 'tidy-seo' ), $t ) );
		}
	}

	foreach ( array( 'url', 'item', 'logo', 'image', 'thumbnailUrl', 'contentUrl' ) as $p ) {
		$v = $node[ $p ] ?? null;
		if ( is_string( $v ) && $v !== '' && ! preg_match( '#^https?://#i', $v ) ) {
			$iss[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( '«%1$s» debería ser una URL absoluta: "%2$s".', 'tidy-seo' ), $p, wp_html_excerpt( $v, 60, '…' ) ) );
		}
	}

	foreach ( $node as $k => $v ) {
		if ( is_array( $v ) && $k !== '@context' ) seos_schema_walk( $v, false, $iss, $depth + 1 );
	}
}

/* Tipos que no deberían salir en más de un bloque de la misma página. */
function seos_schema_page_issues( $datos ) {
	$unicos = array( 'FAQPage', 'BreadcrumbList', 'WebSite', 'Organization', 'AggregateRating' );
	$cuenta = array();
	foreach ( $datos as $d ) {
		if ( ! is_array( $d ) ) continue;
		$en_bloque = array();
		foreach ( seos_schema_top_nodes( $d ) as $n ) {
			foreach ( (array) ( $n['@type'] ?? array() ) as $t ) $en_bloque[ (string) $t ] = 1;
		}
		/* AggregateRating cuenta aunque vaya anidado: un tema que valora la
		 * misma cosa en dos bloques es justo lo que hay que cazar. */
		if ( strpos( wp_json_encode( $d ), '"AggregateRating"' ) !== false ) $en_bloque['AggregateRating'] = 1;
		foreach ( $en_bloque as $t => $_ ) $cuenta[ $t ] = ( $cuenta[ $t ] ?? 0 ) + 1;
	}
	$out = array();
	foreach ( $unicos as $t ) {
		if ( ( $cuenta[ $t ] ?? 0 ) > 1 ) {
			$out[] = array( 'nivel' => 'aviso', 'msg' => sprintf( __( '«%1$s» aparece en %2$d bloques distintos. Google puede tomar el que no es o marcarlo como duplicado: deja uno.', 'tidy-seo' ), $t, $cuenta[ $t ] ) );
		}
	}
	return $out;
}
