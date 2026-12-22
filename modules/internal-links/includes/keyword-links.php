<?php
/**
 * Enlazado por palabra clave.
 *
 * Cada página declara sus palabras clave en la caja Tidy SEO. Si el texto
 * de otra página menciona una de ellas, tal cual (palabra o frase entera,
 * sin mirar mayúsculas), y aún no enlaza a esa página, eso es una
 * oportunidad: enlazar ese texto exacto a la página de la palabra clave.
 *
 * Reglas:
 *   · gana la coincidencia más larga: en «zapatillas running mujer» se
 *     enlaza esa frase a su página, no «zapatillas running» a otra;
 *   · un solo enlace por destino en cada página (la primera mención);
 *   · nunca dentro de otro enlace, un título, código o un shortcode (lo
 *     decide SEOS_ILC_Link_Inserter, el mismo que luego inserta);
 *   · si dos páginas tienen la misma palabra clave, se avisa.
 *
 * El cálculo de toda la web se guarda en un transitorio que se borra al
 * guardar cualquier entrada o cambiar una palabra clave.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_ILC_KW_MAX_POSTS', 3000 ); // páginas que se revisan como mucho

/* Tipos de contenido que pueden llevar y recibir enlaces: los públicos. */
function seos_ilc_kw_post_types() {
	return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
}

function seos_ilc_kw_path( $url ) {
	$p    = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( $home !== '' && strpos( $p, $home ) === 0 ) $p = substr( $p, strlen( $home ) );
	return '/' . trim( rawurldecode( $p ), '/' );
}

/* Palabras clave que se pueden enlazar: forma normalizada =>
 * [ 'forms' => cómo se escribieron, 'posts' => páginas publicadas,
 *   'all' => todas las páginas que la tienen (también borradores) ]. */
function seos_ilc_kw_targets() {
	static $t = null;
	if ( $t !== null ) return $t;
	$t = array();
	foreach ( seos_keyword_map() as $norm => $entries ) {
		if ( mb_strlen( $norm ) < 3 ) continue;
		$forms = array();
		$pub   = array();
		$all   = array();
		foreach ( $entries as $e ) {
			$all[ $e['id'] ] = $e['id'];
			if ( $e['status'] !== 'publish' ) continue;
			$pub[ $e['id'] ] = $e['id'];
			$forms[ $e['kw'] ] = 1;
		}
		if ( $pub ) $t[ $norm ] = array( 'forms' => array_keys( $forms ), 'posts' => array_values( $pub ), 'all' => array_values( $all ) );
	}
	return $t;
}

/* Rutas a las que ya enlaza un contenido. */
function seos_ilc_kw_linked_paths( $content ) {
	$out = array();
	if ( ! preg_match_all( '#<a\s[^>]*href\s*=\s*(["\'])(.*?)\1#is', (string) $content, $m ) ) return $out;
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	foreach ( $m[2] as $href ) {
		$abs = WP_Http::make_absolute_url( html_entity_decode( $href, ENT_QUOTES ), home_url( '/' ) );
		if ( strtolower( (string) wp_parse_url( $abs, PHP_URL_HOST ) ) === $host ) $out[ seos_ilc_kw_path( $abs ) ] = 1;
	}
	return $out;
}

function seos_ilc_kw_target_path( $id ) {
	static $c = array();
	if ( ! isset( $c[ $id ] ) ) $c[ $id ] = seos_ilc_kw_path( get_permalink( $id ) );
	return $c[ $id ];
}

/**
 * Oportunidades en una página: menciones de palabras clave de otras
 * páginas que aún no enlazan a ellas.
 *
 * @param WP_Post $post    Página de origen.
 * @param array   $targets Palabras clave a buscar (por defecto, todas).
 * @return array Lista de [ source, target, norm, anchor, nth, before, match, after ].
 */
function seos_ilc_kw_scan( $post, $targets = null ) {
	$targets = $targets === null ? seos_ilc_kw_targets() : $targets;
	if ( ! $targets || ! $post || $post->post_content === '' ) return array();

	$ins  = SEOS_ILC_Plugin::instance()->link_inserter;
	$segs = $ins->segments( $post->post_content );
	if ( ! $segs ) return array();

	/* Una expresión por tandas, con las formas más largas primero. */
	$forms = array();
	foreach ( $targets as $norm => $t ) foreach ( $t['forms'] as $f ) $forms[ $f ] = $norm;
	uksort( $forms, function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
	$tandas = array();
	foreach ( array_chunk( array_keys( $forms ), 150 ) as $ch ) {
		$tandas[] = '/(?<![\p{L}\p{N}_])(?:' . implode( '|', array_map( function ( $f ) { return preg_quote( $f, '/' ); }, $ch ) ) . ')(?![\p{L}\p{N}_])/iu';
	}

	$hits = array();
	foreach ( $segs as $si => $text ) {
		foreach ( $tandas as $re ) {
			if ( ! preg_match_all( $re, $text, $m, PREG_OFFSET_CAPTURE ) ) continue;
			foreach ( $m[0] as $h ) {
				if ( SEOS_ILC_Link_Inserter::in_shortcode( $text, $h[1] ) ) continue;
				$norm = seos_kw_norm( $h[0] );
				if ( ! isset( $targets[ $norm ] ) ) continue;
				$hits[] = array( 's' => $si, 'p' => $h[1], 'l' => strlen( $h[0] ), 'norm' => $norm, 't' => $h[0] );
			}
		}
	}

	/* Si dos se pisan, gana la más larga. */
	usort( $hits, function ( $a, $b ) { return ( $b['l'] - $a['l'] ) ?: ( $a['s'] - $b['s'] ) ?: ( $a['p'] - $b['p'] ); } );
	$ok = array();
	foreach ( $hits as $h ) {
		foreach ( $ok as $o ) {
			if ( $o['s'] === $h['s'] && $h['p'] < $o['p'] + $o['l'] && $o['p'] < $h['p'] + $h['l'] ) continue 2;
		}
		$ok[] = $h;
	}
	usort( $ok, function ( $a, $b ) { return ( $a['s'] - $b['s'] ) ?: ( $a['p'] - $b['p'] ); } );

	$linked     = seos_ilc_kw_linked_paths( $post->post_content );
	$descartes  = array_flip( array_map( 'intval', (array) get_post_meta( $post->ID, '_seos_kw_descartes', true ) ) );
	$out        = array();
	foreach ( $ok as $h ) {
		foreach ( $targets[ $h['norm'] ]['posts'] as $tid ) {
			if ( (int) $tid === (int) $post->ID || isset( $out[ $tid ] ) || isset( $descartes[ (int) $tid ] ) ) continue;
			if ( isset( $linked[ seos_ilc_kw_target_path( $tid ) ] ) ) continue;

			/* Cuántas apariciones válidas de este texto hay antes: es lo que
			 * el insertador tiene que saltarse para enlazar justo esta. */
			$nth = 0;
			for ( $k = 0; $k < $h['s']; $k++ ) $nth += count( SEOS_ILC_Link_Inserter::matches( $segs[ $k ], $h['t'] ) );
			foreach ( SEOS_ILC_Link_Inserter::matches( $segs[ $h['s'] ], $h['t'] ) as $p ) if ( $p < $h['p'] ) $nth++;

			$text  = $segs[ $h['s'] ];
			$antes = ltrim( preg_replace( '/\s+/u', ' ', substr( $text, 0, $h['p'] ) ) );
			$luego = rtrim( preg_replace( '/\s+/u', ' ', substr( $text, $h['p'] + $h['l'] ) ) );
			$out[ $tid ] = array(
				'source' => (int) $post->ID,
				'target' => (int) $tid,
				'norm'   => $h['norm'],
				'anchor' => $h['t'],
				'nth'    => $nth,
				'before' => ( mb_strlen( $antes ) > 80 ? '…' : '' ) . mb_substr( $antes, -80 ),
				'match'  => $h['t'],
				'after'  => mb_substr( $luego, 0, 80 ) . ( mb_strlen( $luego ) > 80 ? '…' : '' ),
			);
		}
	}
	return array_values( $out );
}

/* Toda la web: oportunidades y enlaces que ya recibe cada página. */
function seos_ilc_kw_all() {
	$c = get_transient( 'seos_kw_opps' );
	if ( is_array( $c ) ) return $c;
	$targets = seos_ilc_kw_targets();
	$opps    = array();
	$recibe  = array(); // ruta => nº de páginas que la enlazan
	$ids = get_posts( array(
		'post_type'      => seos_ilc_kw_post_types(),
		'post_status'    => 'publish',
		'posts_per_page' => SEOS_ILC_KW_MAX_POSTS,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );
	foreach ( $ids as $id ) {
		$p = get_post( $id );
		foreach ( array_keys( seos_ilc_kw_linked_paths( $p->post_content ) ) as $path ) $recibe[ $path ] = ( $recibe[ $path ] ?? 0 ) + 1;
		if ( $targets ) foreach ( seos_ilc_kw_scan( $p, $targets ) as $o ) $opps[] = $o;
	}
	$c = array( 'opps' => $opps, 'recibe' => $recibe, 't' => time() );
	set_transient( 'seos_kw_opps', $c, DAY_IN_SECONDS );
	return $c;
}
add_action( 'save_post', function () { delete_transient( 'seos_kw_opps' ); } );

/* ── Insertar ──────────────────────────────────────────────── */

add_action( 'wp_ajax_seos_ilc_kw_link', function () {
	check_ajax_referer( 'seos_ilc_kw', 'nonce' );
	$source = (int) ( $_POST['source'] ?? 0 );
	$target = (int) ( $_POST['target'] ?? 0 );
	if ( ! $source || ! $target || ! current_user_can( 'edit_post', $source ) ) {
		wp_send_json_error( array( 'message' => __( 'No tienes permiso para editar esa página.', 'tidy-seo' ) ), 403 );
	}
	/* No se fía de lo que manda el navegador: se vuelve a buscar la
	 * oportunidad sobre el contenido guardado. */
	$opp = null;
	foreach ( seos_ilc_kw_scan( get_post( $source ) ) as $o ) {
		if ( $o['target'] === $target ) { $opp = $o; break; }
	}
	if ( ! $opp ) {
		wp_send_json_error( array( 'message' => __( 'La mención ya no está en el texto o la página ya enlaza ahí. Recarga para ver la lista al día.', 'tidy-seo' ) ) );
	}
	$r = SEOS_ILC_Plugin::instance()->link_inserter->insert( $source, $target, $opp['anchor'], $opp['nth'] );
	if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );

	SEOS_ILC_Plugin::instance()->link_parser->parse_post( $source );
	delete_transient( 'seos_kw_opps' );
	wp_send_json_success( array( 'anchor' => $opp['anchor'], 'url' => get_permalink( $target ) ) );
} );

/* «Descartar»: esa página no volverá a proponer enlazar a ese destino. Se
 * guarda en la página de origen; borrar el metadato lo deshace. */
add_action( 'wp_ajax_seos_ilc_kw_dismiss', function () {
	check_ajax_referer( 'seos_ilc_kw', 'nonce' );
	$source = (int) ( $_POST['source'] ?? 0 );
	$target = (int) ( $_POST['target'] ?? 0 );
	if ( ! $source || ! $target || ! current_user_can( 'edit_post', $source ) ) {
		wp_send_json_error( array( 'message' => __( 'No tienes permiso para editar esa página.', 'tidy-seo' ) ), 403 );
	}
	$d   = array_map( 'intval', (array) get_post_meta( $source, '_seos_kw_descartes', true ) );
	$d[] = $target;
	update_post_meta( $source, '_seos_kw_descartes', array_values( array_unique( array_filter( $d ) ) ) );
	delete_transient( 'seos_kw_opps' );
	wp_send_json_success();
} );

/* ── Pintar ────────────────────────────────────────────────── */

function seos_ilc_kw_assets() {
	wp_enqueue_style( 'ilc-admin', SEOS_ILC_PLUGIN_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-kw-links', SEOS_ILC_PLUGIN_URL . 'assets/kw-links.js', array(), SEOS_VERSION, true );
	wp_localize_script( 'seos-kw-links', 'seosKwLinks', array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'seos_ilc_kw' ),
		't'     => array(
			'enlazando'  => __( 'Enlazando…', 'tidy-seo' ),
			'hecho'      => __( 'Enlazado', 'tidy-seo' ),
			'recargando' => __( 'Enlace añadido. Recargando el editor para que lo veas…', 'tidy-seo' ),
			'guardaAntes'=> __( 'Tienes cambios sin guardar. Guarda primero: el enlace se añade al texto guardado y, si no, lo perderías al guardar.', 'tidy-seo' ),
			'error'      => __( 'No se ha podido enlazar', 'tidy-seo' ),
		),
	) );
}

/* Una oportunidad: «…antes [mención] después…» y el botón. */
function seos_ilc_kw_item( $o, $quien, $boton, $recargar ) {
	$targets  = seos_ilc_kw_targets();
	$otros    = array_diff( $targets[ $o['norm'] ]['all'] ?? array(), array( $o['target'] ) );
	$id_quien = $quien === 'target' ? $o['target'] : $o['source'];
	?>
	<li class="seos-kw-item">
		<div class="seos-kw-item-cab">
			<?php if ( $quien === 'target' ) : ?>
				<span class="seos-kw-chip">«<?php echo esc_html( $o['anchor'] ); ?>»</span> →
			<?php endif; ?>
			<a href="<?php echo esc_url( get_edit_post_link( $id_quien ) ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( get_the_title( $id_quien ) ); ?></strong></a>
			<span class="seos-kw-ruta"><?php echo esc_html( seos_ilc_kw_target_path( $id_quien ) ); ?></span>
		</div>
		<p class="seos-kw-frase"><?php echo esc_html( $o['before'] ); ?><mark><?php echo esc_html( $o['match'] ); ?></mark><?php echo esc_html( $o['after'] ); ?></p>
		<?php if ( $otros ) : ?>
			<p class="seos-kw-aviso">⚠ <?php echo esc_html( sprintf( __( 'Esta palabra clave también la tiene: %s. Decide cuál de las dos debe posicionar por ella.', 'tidy-seo' ), implode( ', ', array_map( 'get_the_title', $otros ) ) ) ); ?></p>
		<?php endif; ?>
		<button type="button" class="button button-small button-primary" data-seos-kw-link
			data-source="<?php echo (int) $o['source']; ?>" data-target="<?php echo (int) $o['target']; ?>"
			<?php echo $recargar ? 'data-reload="1"' : ''; ?>><?php echo esc_html( $boton ); ?></button>
		<button type="button" class="button button-small" data-seos-kw-dismiss
			data-source="<?php echo (int) $o['source']; ?>" data-target="<?php echo (int) $o['target']; ?>"><?php esc_html_e( 'Descartar', 'tidy-seo' ); ?></button>
		<span class="seos-kw-msg" aria-live="polite"></span>
	</li>
	<?php
}

/* La caja del editor: hacia dónde puede enlazar esta página, y qué
 * páginas podrían enlazar a esta. */
add_action( 'add_meta_boxes', function () {
	foreach ( seos_ilc_kw_post_types() as $pt ) {
		add_meta_box( 'seos-kw-links', __( 'Enlaces por palabra clave', 'tidy-seo' ), 'seos_ilc_kw_metabox', $pt, 'normal', 'default' );
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || strpos( (string) $hook, 'seo-suite-links' ) !== false ) seos_ilc_kw_assets();
} );

function seos_ilc_kw_metabox( $post ) {
	$salen = seos_ilc_kw_scan( $post );
	$mias  = seos_kw_split( get_post_meta( $post->ID, '_seos_keyword', true ) );
	$llegan = array();
	if ( $post->post_status === 'publish' && $mias ) {
		foreach ( seos_ilc_kw_all()['opps'] as $o ) if ( $o['target'] === (int) $post->ID ) $llegan[] = $o;
	}
	?>
	<div class="seos-kw-box">
		<h4><?php esc_html_e( 'Desde esta página', 'tidy-seo' ); ?></h4>
		<?php if ( ! $salen ) : ?>
			<p class="description"><?php esc_html_e( 'El texto guardado no menciona ninguna palabra clave de otras páginas sin enlazarla ya.', 'tidy-seo' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Este texto menciona palabras clave de otras páginas. «Enlazar» pone el enlace en esa mención exacta (queda una revisión, por si acaso).', 'tidy-seo' ); ?></p>
			<ul class="seos-kw-lista"><?php foreach ( $salen as $o ) seos_ilc_kw_item( $o, 'target', __( 'Enlazar', 'tidy-seo' ), true ); ?></ul>
		<?php endif; ?>

		<h4><?php esc_html_e( 'Hacia esta página', 'tidy-seo' ); ?>
			<?php foreach ( $mias as $k ) echo ' <span class="seos-kw-chip">' . esc_html( $k ) . '</span>'; ?></h4>
		<?php if ( ! $mias ) : ?>
			<p class="description"><?php esc_html_e( 'Pon sus palabras clave en la caja «Tidy SEO» y aquí saldrán las páginas que las mencionan sin enlazar aquí.', 'tidy-seo' ); ?></p>
		<?php elseif ( $post->post_status !== 'publish' ) : ?>
			<p class="description"><?php esc_html_e( 'Cuando esté publicada, saldrán aquí las páginas que mencionan sus palabras clave.', 'tidy-seo' ); ?></p>
		<?php elseif ( ! $llegan ) : ?>
			<p class="description"><?php esc_html_e( 'Ninguna otra página menciona estas palabras clave sin enlazar ya aquí.', 'tidy-seo' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Estas páginas mencionan una palabra clave de esta y todavía no la enlazan. «Enlazar desde allí» añade el enlace en esa otra página.', 'tidy-seo' ); ?></p>
			<ul class="seos-kw-lista"><?php foreach ( $llegan as $o ) seos_ilc_kw_item( $o, 'source', __( 'Enlazar desde allí', 'tidy-seo' ), false ); ?></ul>
		<?php endif; ?>
	</div>
	<?php
}

/* Pestaña «Palabras clave» de la pantalla de enlazado interno. */
function seos_ilc_kw_dashboard() {
	$targets = seos_ilc_kw_targets();
	$all     = seos_ilc_kw_all();
	$por     = array();
	foreach ( $all['opps'] as $o ) $por[ $o['target'] ][] = $o;

	$filas = array();
	foreach ( $targets as $norm => $t ) {
		foreach ( $t['posts'] as $id ) {
			$filas[] = array( 'norm' => $norm, 'kw' => $t['forms'][0], 'id' => $id, 'conflicto' => count( $t['all'] ) > 1, 'otros' => array_diff( $t['all'], array( $id ) ),
				'opps' => array_values( array_filter( $por[ $id ] ?? array(), function ( $o ) use ( $norm ) { return $o['norm'] === $norm; } ) ),
				'recibe' => $all['recibe'][ seos_ilc_kw_target_path( $id ) ] ?? 0 );
		}
	}
	usort( $filas, function ( $a, $b ) { return ( (int) $b['conflicto'] - (int) $a['conflicto'] ) ?: ( count( $b['opps'] ) - count( $a['opps'] ) ) ?: strcmp( $a['norm'], $b['norm'] ); } );
	$total = array_sum( array_map( function ( $f ) { return count( $f['opps'] ); }, $filas ) );
	$dups  = count( array_filter( $targets, function ( $t ) { return count( $t['all'] ) > 1; } ) );
	?>
	<p class="seos-lede"><?php echo esc_html( sprintf( __( '%1$d palabras clave · %2$d menciones sin enlazar · %3$d repetidas en varias páginas.', 'tidy-seo' ), count( $targets ), $total, $dups ) ); ?>
		<?php esc_html_e( 'Cada página pone las suyas en la caja «Tidy SEO»; aquí salen las páginas que las mencionan con el texto exacto y aún no enlazan a ella.', 'tidy-seo' ); ?></p>
	<?php if ( ! $filas ) : ?>
		<p><?php esc_html_e( 'Ninguna página publicada tiene palabras clave todavía.', 'tidy-seo' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped seos-kw-tabla">
		<thead><tr>
			<th><?php esc_html_e( 'Palabra clave', 'tidy-seo' ); ?></th>
			<th><?php esc_html_e( 'Página', 'tidy-seo' ); ?></th>
			<th class="num"><?php esc_html_e( 'Páginas que la enlazan', 'tidy-seo' ); ?></th>
			<th><?php esc_html_e( 'Menciones sin enlazar', 'tidy-seo' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $filas as $f ) : ?>
			<tr>
				<td><strong><?php echo esc_html( $f['kw'] ); ?></strong>
					<?php if ( $f['conflicto'] ) : ?><div class="seos-kw-aviso">⚠ <?php echo esc_html( sprintf( __( 'También es de: %s', 'tidy-seo' ), implode( ', ', array_map( 'get_the_title', $f['otros'] ) ) ) ); ?></div><?php endif; ?>
				</td>
				<td><a href="<?php echo esc_url( get_edit_post_link( $f['id'] ) ); ?>"><?php echo esc_html( get_the_title( $f['id'] ) ); ?></a><div class="seos-kw-ruta"><?php echo esc_html( seos_ilc_kw_target_path( $f['id'] ) ); ?></div></td>
				<td class="num"><?php echo (int) $f['recibe']; ?></td>
				<td>
					<?php if ( ! $f['opps'] ) : ?>
						<span class="seos-kw-gris">—</span>
					<?php else : ?>
						<details><summary><?php echo esc_html( sprintf( _n( '%d página la menciona', '%d páginas la mencionan', count( $f['opps'] ), 'tidy-seo' ), count( $f['opps'] ) ) ); ?></summary>
							<ul class="seos-kw-lista"><?php foreach ( $f['opps'] as $o ) seos_ilc_kw_item( $o, 'source', __( 'Enlazar', 'tidy-seo' ), false ); ?></ul>
						</details>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
