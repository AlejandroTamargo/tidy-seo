<?php
/**
 * Imágenes · cambiar imágenes ya publicadas, con copia y vuelta atrás.
 *
 *   · La copia: un ZIP por tanda con los archivos originales y un
 *     manifiesto. Nada cambia si esa copia no se ha descargado antes.
 *   · Convertir una imagen: WebP nuevo, tamaños, referencias en la base de
 *     datos, 301 y, al final, borrar los archivos viejos. Si algo falla a
 *     mitad, se deshace lo hecho para esa imagen.
 *   · Restaurar: subir el ZIP lo deja todo como estaba.
 *
 * Solo se carga en el admin (incluidas las peticiones AJAX): la web
 * pública no carga ni una línea de esto.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ── Archivos de una imagen ────────────────────────────────── */

/* Todos los archivos de una imagen que existen: el principal (el
 * «-scaled» si lo hay), el original guardado aparte y cada tamaño. */
function seos_img_archivos_de( $file, $meta ) {
	$dir = dirname( (string) $file );
	$out = array( (string) $file );
	if ( ! empty( $meta['original_image'] ) ) $out[] = $dir . '/' . $meta['original_image'];
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) {
		if ( ! empty( $s['file'] ) ) $out[] = $dir . '/' . $s['file'];
	}
	return array_values( array_unique( array_filter( $out, 'is_file' ) ) );
}

function seos_img_archivos( $id ) {
	return seos_img_archivos_de( get_attached_file( $id ), wp_get_attachment_metadata( $id ) );
}

function seos_img_suma( $archivos ) {
	$n = 0;
	foreach ( $archivos as $f ) {
		clearstatcache( true, $f );
		if ( is_file( $f ) ) $n += (int) filesize( $f );
	}
	return $n;
}

function seos_img_basedir() {
	return rtrim( wp_normalize_path( wp_upload_dir()['basedir'] ), '/' );
}

/* «…/uploads/2024/05/foto.jpg» → «2024/05/foto.jpg». */
function seos_img_relativa( $ruta ) {
	return ltrim( substr( wp_normalize_path( $ruta ), strlen( seos_img_basedir() ) ), '/' );
}

/* URL absoluta de una ruta desde la raíz de la web, codificada. */
function seos_img_url_de_ruta( $ruta ) {
	$h = wp_parse_url( home_url() );
	return ( $h['scheme'] ?? 'https' ) . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' )
		. implode( '/', array_map( 'rawurlencode', explode( '/', $ruta ) ) );
}

function seos_img_set_mime( $id, $mime ) {
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_mime_type' => $mime ), array( 'ID' => (int) $id ) );
	clean_post_cache( (int) $id );
}

function seos_img_mismos_permisos( $archivo ) {
	$st = @stat( dirname( $archivo ) ); // phpcs:ignore
	if ( $st ) @chmod( $archivo, $st['mode'] & 0000666 ); // phpcs:ignore
}

/* ── La copia (ZIP) ────────────────────────────────────────── */

/* Genera el ZIP de una tanda en la carpeta temporal y apunta la tanda
 * (qué imágenes cubre y si ya se ha descargado). */
function seos_img_zip_crear( $ids, $tanda ) {
	if ( ! class_exists( 'ZipArchive' ) ) return new WP_Error( 'seos_img_zip', __( 'El servidor no tiene ZipArchive: sin copia no se cambia nada.', 'tidy-seo' ) );
	$ids  = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	$ruta = seos_img_tmp_nombre( 'zip' );
	$zip  = new ZipArchive();
	if ( $zip->open( $ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) return new WP_Error( 'seos_img_zip', __( 'No se ha podido crear el ZIP de la copia.', 'tidy-seo' ) );

	$manifiesto = array(
		'web'      => home_url(),
		'version'  => defined( 'SEOS_VERSION' ) ? SEOS_VERSION : '',
		'fecha'    => gmdate( 'c' ),
		'tanda'    => $tanda,
		'imagenes' => array(),
	);
	foreach ( $ids as $id ) {
		if ( get_post_type( $id ) !== 'attachment' ) continue;
		$archivos = array();
		foreach ( seos_img_archivos( $id ) as $f ) {
			$rel = seos_img_relativa( $f );
			$zip->addFile( $f, 'imagenes/' . $rel );
			if ( method_exists( $zip, 'setCompressionName' ) ) $zip->setCompressionName( 'imagenes/' . $rel, ZipArchive::CM_STORE ); // ya están comprimidas
			$archivos[] = $rel;
		}
		$manifiesto['imagenes'][] = array(
			'id'            => $id,
			'attached_file' => (string) get_post_meta( $id, '_wp_attached_file', true ),
			'metadata'      => wp_get_attachment_metadata( $id ),
			'mime'          => (string) get_post_mime_type( $id ),
			'tanda_anterior' => (string) get_post_meta( $id, '_seos_img_tanda', true ),
			'archivos'      => $archivos,
		);
	}
	$zip->addFromString( 'manifiesto.json', wp_json_encode( $manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	if ( ! $zip->close() || ! is_file( $ruta ) ) return new WP_Error( 'seos_img_zip', __( 'No se ha podido crear el ZIP de la copia.', 'tidy-seo' ) );

	set_transient( 'seos_img_tanda_' . $tanda, array( 'ids' => $ids, 'descargada' => false, 'archivo' => $ruta, 'bytes' => (int) filesize( $ruta ) ), 12 * HOUR_IN_SECONDS );
	return $ruta;
}

function seos_img_tanda_nueva() {
	return strtolower( wp_generate_password( 10, false ) );
}

/* Descarga del ZIP: se envía, se borra del servidor y la tanda queda
 * marcada como descargada (solo entonces se puede convertir). */
add_action( 'admin_post_seos_img_zip', function () {
	$tanda = sanitize_key( $_GET['tanda'] ?? '' );
	if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'seos_img_zip_' . $tanda ) ) wp_die( esc_html__( 'No autorizado', 'tidy-seo' ), 403 );
	$lote = get_transient( 'seos_img_tanda_' . $tanda );
	if ( ! is_array( $lote ) || empty( $lote['archivo'] ) || ! is_file( $lote['archivo'] ) ) wp_die( esc_html__( 'Esta copia ya se ha descargado o ha caducado. Vuelve a empezar la tanda.', 'tidy-seo' ), 410 );

	$host   = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$nombre = 'tidy-seo-copia-imagenes-' . $host . '-' . gmdate( 'Y-m-d' ) . '-' . $tanda . '.zip';
	while ( ob_get_level() ) ob_end_clean();
	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . $nombre . '"' );
	header( 'Content-Length: ' . filesize( $lote['archivo'] ) );
	readfile( $lote['archivo'] ); // phpcs:ignore
	@unlink( $lote['archivo'] ); // phpcs:ignore
	$lote['descargada'] = true;
	set_transient( 'seos_img_tanda_' . $tanda, $lote, 12 * HOUR_IN_SECONDS );
	exit;
} );

/* ── Referencias en la base de datos ───────────────────────── */

/* Cambia las rutas del mapa en el contenido y el excerpt de todo (menos
 * revisiones) y en postmeta. En wp_options solo busca: devuelve los
 * nombres de las opciones donde aparece, para avisar. «deshacer» guarda
 * los valores de antes de cada fila tocada. */
function seos_img_reemplazar_en_bd( $mapa ) {
	global $wpdb;
	$res = array( 'posts' => 0, 'meta' => 0, 'opciones' => array(), 'objetos' => 0, 'deshacer' => array() );
	if ( ! $mapa ) return $res;
	$likes = array();
	foreach ( seos_img_patrones( $mapa, seos_img_base_path() ) as $p ) $likes[] = '%' . $wpdb->esc_like( $p ) . '%';
	if ( ! $likes ) return $res;

	$donde = function ( $col ) use ( $likes ) {
		return '(' . implode( ' OR ', array_fill( 0, count( $likes ), $col . ' LIKE %s' ) ) . ')';
	};

	$posts = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		"SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type <> 'revision' AND ( " . $donde( 'post_content' ) . ' OR ' . $donde( 'post_excerpt' ) . ' )',
		array_merge( $likes, $likes )
	) );
	foreach ( (array) $posts as $p ) {
		list( $c, $cc ) = seos_img_reemplazar_valor( $p->post_content, $mapa );
		list( $e, $ce ) = seos_img_reemplazar_valor( $p->post_excerpt, $mapa );
		if ( ! $cc && ! $ce ) continue;
		$wpdb->update( $wpdb->posts, array( 'post_content' => $c, 'post_excerpt' => $e ), array( 'ID' => $p->ID ) );
		$res['deshacer'][] = array( 't' => 'post', 'id' => (int) $p->ID, 'post_content' => $p->post_content, 'post_excerpt' => $p->post_excerpt );
		clean_post_cache( (int) $p->ID );
		$res['posts']++;
	}

	$metas = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes') AND meta_key NOT LIKE '\\_seos\\_img%%' AND " . $donde( 'meta_value' ),
		$likes
	) );
	foreach ( (array) $metas as $m ) {
		list( $v, $cambio, $objeto ) = seos_img_reemplazar_valor( $m->meta_value, $mapa );
		if ( $objeto ) $res['objetos']++;
		if ( ! $cambio ) continue;
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $v ), array( 'meta_id' => $m->meta_id ) );
		$res['deshacer'][] = array( 't' => 'meta', 'id' => (int) $m->meta_id, 'post' => (int) $m->post_id, 'valor' => $m->meta_value );
		wp_cache_delete( (int) $m->post_id, 'post_meta' );
		$res['meta']++;
	}

	$opciones = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%%' AND option_name NOT LIKE '\\_site\\_transient%%' AND " . $donde( 'option_value' ) . ' LIMIT 50',
		$likes
	) );
	foreach ( (array) $opciones as $o ) {
		if ( seos_img_contiene_ruta( (string) $o->option_value, $mapa ) ) $res['opciones'][] = $o->option_name;
	}
	return $res;
}

function seos_img_deshacer_bd( $deshacer ) {
	global $wpdb;
	foreach ( array_reverse( (array) $deshacer ) as $d ) {
		if ( $d['t'] === 'post' ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $d['post_content'], 'post_excerpt' => $d['post_excerpt'] ), array( 'ID' => $d['id'] ) );
			clean_post_cache( $d['id'] );
		} else {
			$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $d['valor'] ), array( 'meta_id' => $d['id'] ) );
			wp_cache_delete( $d['post'], 'post_meta' );
		}
	}
}

/* ── ¿Llegan las 301? ──────────────────────────────────────── */

/* Pide la URL vieja desde el propio servidor sin seguir redirecciones.
 * El archivo viejo se aparta un momento: si existe, el servidor lo sirve
 * sin pasar por WordPress y la prueba no diría nada.
 * 'ok' (301), 'no' (otro código: el servidor no deja llegar las imágenes
 * que no existen a WordPress) o 'desconocido' (no se pudo hacer la
 * petición, p. ej. el hosting bloquea las peticiones a sí mismo). */
function seos_img_comprobar_301( $url_vieja, $archivo_viejo ) {
	$apartado = $archivo_viejo . '.seos-tmp';
	$movido   = is_file( $archivo_viejo ) && @rename( $archivo_viejo, $apartado ); // phpcs:ignore
	$r = wp_remote_head( $url_vieja, array( 'redirection' => 0, 'timeout' => 8, 'sslverify' => false ) );
	if ( $movido ) @rename( $apartado, $archivo_viejo ); // phpcs:ignore
	if ( is_wp_error( $r ) ) return 'desconocido';
	return seos_img_veredicto_301( wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_header( $r, 'x-redirect-by' ) );
}

/* ── Convertir una imagen publicada ────────────────────────── */

/* $o: conservar_viejos (no borrar los archivos viejos), comprobar (probar
 * antes que las 301 llegan) y forzar (calidad y lado_max de la vista
 * estilo Squoosh).
 * Devuelve estado ('hecha', 'omitida', 'no_llega' o 'fallida'), antes y
 * despues (bytes de todos sus archivos), avisos y comprobacion. */
function seos_img_convertir( $id, $tanda, $o = array() ) {
	$r     = array( 'estado' => 'fallida', 'antes' => 0, 'despues' => 0, 'avisos' => array(), 'comprobacion' => '' );
	$id    = (int) $id;
	$tanda = sanitize_key( $tanda );

	$lote = get_transient( 'seos_img_tanda_' . $tanda );
	if ( ! is_array( $lote ) || empty( $lote['descargada'] ) || ! in_array( $id, array_map( 'intval', (array) $lote['ids'] ), true ) ) {
		$r['avisos'][] = __( 'Falta la copia de esta tanda: descárgala antes de cambiar nada.', 'tidy-seo' );
		return $r;
	}
	if ( get_post_type( $id ) !== 'attachment' ) {
		$r['avisos'][] = __( 'La imagen ya no está en la biblioteca.', 'tidy-seo' );
		return $r;
	}
	$mime = (string) get_post_mime_type( $id );
	$file = (string) get_attached_file( $id );
	$meta = wp_get_attachment_metadata( $id );
	if ( $file === '' || ! is_file( $file ) || ! is_array( $meta ) || empty( $meta['file'] ) ) {
		$r['avisos'][] = __( 'Falta el archivo de la imagen en el servidor.', 'tidy-seo' );
		return $r;
	}
	$viejos      = seos_img_archivos_de( $file, $meta );
	$r['antes']  = seos_img_suma( $viejos );
	$r['despues'] = $r['antes'];
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		$r['estado']   = 'omitida';
		$r['avisos'][] = __( 'Este formato no se convierte (GIF y SVG se dejan como están).', 'tidy-seo' );
		return $r;
	}

	/* Las traducciones de WPML o Polylang (y algunos duplicadores) son otras
	 * entradas de Medios con el mismo archivo: borrarlo las dejaría sin él. */
	global $wpdb;
	$otras = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d",
		(string) get_post_meta( $id, '_wp_attached_file', true ), $id
	) );
	if ( $otras ) {
		$r['estado']   = 'omitida';
		$r['avisos'][] = sprintf( _n( 'Otra entrada de Medios usa el mismo archivo (por ejemplo una traducción de WPML o Polylang): no se convierte para no dejarla sin imagen.', 'Otras %d entradas de Medios usan el mismo archivo (por ejemplo traducciones de WPML o Polylang): no se convierte para no dejarlas sin imagen.', $otras, 'tidy-seo' ), $otras );
		return $r;
	}

	$set    = seos_img_settings();
	$forzar = array_intersect_key( (array) ( $o['forzar'] ?? array() ), array( 'calidad' => 1, 'lado_max' => 1 ) );
	if ( ! $forzar && seos_img_debe_tocar( $mime, (int) filesize( $file ), (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), $set ) === 'no' ) {
		$r['estado']   = 'omitida';
		$r['avisos'][] = __( 'Ya está en WebP y dentro de los límites: se queda como está.', 'tidy-seo' );
		return $r;
	}

	$opt = seos_img_optimizar_archivo( $file, $mime, $set, $forzar );
	if ( is_wp_error( $opt ) ) {
		$r['avisos'][] = $opt->get_error_message();
		return $r;
	}
	if ( $opt['estado'] === 'omitida' ) {
		$r['estado']   = 'omitida';
		$r['avisos'][] = __( 'En WebP no pesa menos: se queda como está.', 'tidy-seo' );
		return $r;
	}

	/* Copia local de los archivos de antes, para deshacer si algo falla a
	 * mitad (el ZIP lo tiene el usuario, no el servidor). */
	$bak = array();
	foreach ( $viejos as $v ) {
		$c = seos_img_tmp_nombre( 'bak' );
		if ( ! @copy( $v, $c ) ) { // phpcs:ignore
			foreach ( $bak as $b ) @unlink( $b ); // phpcs:ignore
			@unlink( $opt['ruta_tmp'] ); // phpcs:ignore
			$r['avisos'][] = __( 'No se ha podido preparar el cambio (¿falta espacio en el servidor?).', 'tidy-seo' );
			return $r;
		}
		$bak[ $v ] = $c;
	}
	$attached_antes = get_post_meta( $id, '_wp_attached_file', true );
	/* La marca de la tanda va antes del primer cambio: si PHP muere a mitad
	 * (memoria, tiempo), el ZIP de esta tanda podrá restaurarla. */
	$tanda_antes = (string) get_post_meta( $id, '_seos_img_tanda', true );
	update_post_meta( $id, '_seos_img_tanda', $tanda );
	$dir     = dirname( $file );
	$nuevo   = $mime === 'image/webp' ? $file : $dir . '/' . wp_unique_filename( $dir, seos_img_nombre_webp( basename( $file ) ) );
	$creados = array();
	$deshacer = array();
	$mapa    = array();
	$bd      = array( 'opciones' => array(), 'objetos' => 0 );

	try {
		if ( $nuevo === $file ) @unlink( $file ); // phpcs:ignore -- en Windows rename() no pisa
		if ( ! @rename( $opt['ruta_tmp'], $nuevo ) ) throw new Exception( __( 'No se ha podido guardar el WebP.', 'tidy-seo' ) ); // phpcs:ignore
		$creados[] = $nuevo;
		seos_img_mismos_permisos( $nuevo );
		update_attached_file( $id, $nuevo );
		seos_img_set_mime( $id, 'image/webp' );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$meta_n = wp_generate_attachment_metadata( $id, $nuevo );
		if ( ! is_array( $meta_n ) || empty( $meta_n['file'] ) ) throw new Exception( __( 'WordPress no ha podido generar los tamaños del WebP.', 'tidy-seo' ) );
		wp_update_attachment_metadata( $id, $meta_n );
		$creados = array_values( array_unique( array_merge( $creados, seos_img_archivos_de( $nuevo, $meta_n ) ) ) );

		$mapa     = seos_img_mapa_rutas( seos_img_base_path(), $meta, $meta_n );
		$bd       = seos_img_reemplazar_en_bd( $mapa );
		$deshacer = $bd['deshacer'];
		foreach ( seos_img_pares_redirect( $mapa ) as $src => $dst ) seos_img_redirect_guardar( $src, $dst, $id, $tanda );
		if ( $wpdb->last_error ) throw new Exception( $wpdb->last_error );
	} catch ( Throwable $e ) { // también los TypeError de filtros de otros plugins
		seos_img_deshacer_bd( $deshacer );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . seos_img_redirects_tabla() . ' WHERE attachment_id = %d AND tanda = %s', $id, $tanda ) ); // phpcs:ignore
		foreach ( $creados as $c ) if ( ! isset( $bak[ $c ] ) ) @unlink( $c ); // phpcs:ignore
		foreach ( $bak as $v => $c ) { @copy( $c, $v ); @unlink( $c ); } // phpcs:ignore
		@unlink( $opt['ruta_tmp'] ); // phpcs:ignore
		update_post_meta( $id, '_wp_attached_file', $attached_antes );
		wp_update_attachment_metadata( $id, $meta );
		seos_img_set_mime( $id, $mime );
		if ( $tanda_antes === '' ) delete_post_meta( $id, '_seos_img_tanda' );
		else update_post_meta( $id, '_seos_img_tanda', $tanda_antes );
		$r['avisos'][] = sprintf( __( 'No se ha cambiado nada: %s', 'tidy-seo' ), $e->getMessage() );
		return $r;
	}

	/* Antes de borrar nada: ¿las URLs viejas llegan a la 301? */
	$conservar = ! empty( $o['conservar_viejos'] );
	$pares     = seos_img_pares_redirect( $mapa );
	if ( ! $conservar && $pares && ! empty( $o['comprobar'] ) ) {
		$prueba = seos_img_par_a_comprobar( $pares, seos_img_base_path(), seos_img_basedir(), $viejos, $creados );
		$r['comprobacion'] = $prueba ? seos_img_comprobar_301( seos_img_url_de_ruta( $prueba[0] ), $prueba[1] ) : '';
		if ( $r['comprobacion'] !== 'ok' && $r['comprobacion'] !== '' ) $conservar = true;
	}
	if ( $conservar ) {
		if ( $pares ) $r['avisos'][] = __( 'Se conservan los archivos viejos: sus URLs siguen sirviendo la imagen de antes.', 'tidy-seo' );
	} else {
		foreach ( $viejos as $v ) if ( ! in_array( $v, $creados, true ) ) @unlink( $v ); // phpcs:ignore
	}
	foreach ( $bak as $c ) @unlink( $c ); // phpcs:ignore

	update_post_meta( $id, '_seos_img_tanda', $tanda );
	if ( $opt['estado'] === 'no_llega' ) update_post_meta( $id, '_seos_img_no_llega', 1 );
	else delete_post_meta( $id, '_seos_img_no_llega' );
	delete_transient( 'seos_img_map' );
	seos_img_analyze( $id );

	$r['estado']  = $opt['estado'];
	$r['despues'] = seos_img_suma( $creados );
	if ( $bd['opciones'] ) $r['avisos'][] = sprintf( __( 'También aparece en estos ajustes, que no se cambian: %s.', 'tidy-seo' ), implode( ', ', $bd['opciones'] ) );
	if ( $bd['objetos'] ) $r['avisos'][] = sprintf( _n( 'Aparece en %d dato guardado como objeto, que no se cambia para no romperlo.', 'Aparece en %d datos guardados como objetos, que no se cambian para no romperlos.', $bd['objetos'], 'tidy-seo' ), $bd['objetos'] );
	return $r;
}

/* ── Restaurar ─────────────────────────────────────────────── */

/* Lee un ZIP de copia y, con $aplicar, lo deja todo como estaba antes de
 * su tanda. Solo restaura una imagen si su último cambio es de esta tanda
 * (así se deshace en orden). Sin $aplicar describe lo que haría.
 * Devuelve dominio_ok, web, tanda, fecha, restauradas (ids), saltadas
 * (id => motivo) y error. Con $solo (un id) aplica solo esa imagen: así
 * se restaura una por petición, como se convierte. */
function seos_img_restaurar( $ruta_zip, $aplicar, $forzar_dominio, $solo = 0 ) {
	$res = array( 'dominio_ok' => true, 'web' => '', 'tanda' => '', 'fecha' => '', 'restauradas' => array(), 'saltadas' => array(), 'error' => '' );
	if ( ! class_exists( 'ZipArchive' ) ) { $res['error'] = __( 'El servidor no tiene ZipArchive.', 'tidy-seo' ); return $res; }
	$zip = new ZipArchive();
	if ( $zip->open( $ruta_zip ) !== true ) { $res['error'] = __( 'No es un ZIP válido.', 'tidy-seo' ); return $res; }
	$man = json_decode( (string) $zip->getFromName( 'manifiesto.json' ), true );
	if ( ! is_array( $man ) || empty( $man['tanda'] ) || ! isset( $man['imagenes'] ) || ! is_array( $man['imagenes'] ) ) {
		$zip->close();
		$res['error'] = __( 'Este ZIP no es una copia de Tidy SEO (no lleva manifiesto).', 'tidy-seo' );
		return $res;
	}
	$res['web']        = (string) ( $man['web'] ?? '' );
	$res['tanda']      = sanitize_key( $man['tanda'] );
	$res['fecha']      = (string) ( $man['fecha'] ?? '' );
	$res['dominio_ok'] = untrailingslashit( $res['web'] ) === untrailingslashit( home_url() );
	if ( $aplicar && ! $res['dominio_ok'] && ! $forzar_dominio ) $aplicar = false;

	$base = seos_img_basedir();
	global $wpdb;
	$tabla = seos_img_redirects_tabla();

	foreach ( $man['imagenes'] as $img ) {
		$id = (int) ( $img['id'] ?? 0 );
		if ( $solo && $id !== (int) $solo ) continue;
		if ( ! $id || get_post_type( $id ) !== 'attachment' ) { $res['saltadas'][ $id ] = __( 'Ya no está en la biblioteca.', 'tidy-seo' ); continue; }
		$anterior = array_key_exists( 'tanda_anterior', $img ) ? sanitize_key( (string) $img['tanda_anterior'] ) : null;
		$motivo   = seos_img_motivo_restaurar( get_post_meta( $id, '_seos_img_tanda', true ), $res['tanda'], $anterior );
		if ( $motivo === 'sin_cambio' ) { $res['saltadas'][ $id ] = __( 'No se cambió en esta tanda.', 'tidy-seo' ); continue; }
		if ( $motivo === 'otra' ) { $res['saltadas'][ $id ] = __( 'Después se cambió en otra tanda: restaura antes la copia de esa.', 'tidy-seo' ); continue; }
		$destinos = array();
		foreach ( (array) ( $img['archivos'] ?? array() ) as $rel ) {
			$d = seos_img_ruta_segura( (string) $rel, $base );
			if ( $d === null || $zip->locateName( 'imagenes/' . $rel ) === false ) { $destinos = null; break; }
			$destinos[ $rel ] = $d;
		}
		if ( ! $destinos || empty( $img['attached_file'] ) || ! is_array( $img['metadata'] ?? null ) ) { $res['saltadas'][ $id ] = __( 'Faltan archivos suyos en la copia.', 'tidy-seo' ); continue; }
		if ( ! $aplicar ) { $res['restauradas'][] = $id; continue; }

		$meta_actual = wp_get_attachment_metadata( $id );
		$actuales    = seos_img_archivos( $id );
		$ok = true;
		foreach ( $destinos as $rel => $d ) {
			$datos = $zip->getFromName( 'imagenes/' . $rel );
			wp_mkdir_p( dirname( $d ) );
			if ( $datos === false || file_put_contents( $d, $datos ) === false ) { $ok = false; break; } // phpcs:ignore
			seos_img_mismos_permisos( $d );
		}
		if ( ! $ok ) { $res['saltadas'][ $id ] = __( 'No se han podido escribir sus archivos.', 'tidy-seo' ); continue; }

		update_post_meta( $id, '_wp_attached_file', (string) $img['attached_file'] );
		wp_update_attachment_metadata( $id, $img['metadata'] );
		seos_img_set_mime( $id, (string) ( $img['mime'] ?? 'image/jpeg' ) );

		/* Referencias: de los WebP de ahora a los archivos de antes. Se suman
		 * las 301 de esta tanda, por si la conversión se cortó a mitad y los
		 * metadatos de ahora no dicen ya qué cambió. */
		$inverso = is_array( $meta_actual ) ? seos_img_mapa_rutas( seos_img_base_path(), $meta_actual, $img['metadata'] ) : array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT source, target FROM {$tabla} WHERE attachment_id = %d AND tanda = %s", $id, $res['tanda'] ) ) as $fila ) { // phpcs:ignore
			if ( ! isset( $inverso[ $fila->target ] ) && $fila->target !== $fila->source ) $inverso[ $fila->target ] = $fila->source;
		}
		seos_img_reemplazar_en_bd( $inverso );

		$restaurados = array_values( $destinos );
		foreach ( $actuales as $a ) {
			if ( ! in_array( wp_normalize_path( $a ), array_map( 'wp_normalize_path', $restaurados ), true ) ) @unlink( $a ); // phpcs:ignore
		}

		/* 301: fuera las de esta tanda; las que apuntaban a sus WebP vuelven
		 * a la ruta de antes; ninguna sale de una ruta que vuelve a existir. */
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$tabla} WHERE attachment_id = %d AND tanda = %s", $id, $res['tanda'] ) ); // phpcs:ignore
		foreach ( seos_img_pares_redirect( $inverso ) as $webp => $original ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$tabla} SET target = %s WHERE target = %s", $original, $webp ) ); // phpcs:ignore
		}
		foreach ( array_keys( $destinos ) as $rel ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$tabla} WHERE source = %s", seos_img_base_path() . '/' . $rel ) ); // phpcs:ignore
		}

		/* Vuelve a la marca de antes de esta tanda: así se puede restaurar
		 * después la copia anterior. */
		if ( $anterior ) update_post_meta( $id, '_seos_img_tanda', $anterior );
		else delete_post_meta( $id, '_seos_img_tanda' );
		delete_post_meta( $id, '_seos_img_no_llega' );
		seos_img_analyze( $id );
		$res['restauradas'][] = $id;
	}
	$zip->close();
	delete_transient( 'seos_img_map' );
	return $res;
}
