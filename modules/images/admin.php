<?php
/**
 * Imágenes · pantalla «Tidy SEO → Imágenes» y AJAX (analizar por tandas,
 * guardar el alt).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/optimize-admin.php';

add_action( 'admin_menu', function () {
	add_submenu_page( 'seo-suite', __( 'Imágenes', 'tidy-seo' ), __( 'Imágenes', 'tidy-seo' ), 'upload_files', 'seo-suite-images', 'seos_img_page' );
}, 24 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( strpos( (string) $hook, 'seo-suite-images' ) === false ) return;
	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_style( 'seos-images', SEOS_IMG_URL . 'assets/images.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-images', SEOS_IMG_URL . 'assets/images.js', array(), SEOS_VERSION, true );
	wp_localize_script( 'seos-images', 'seosImg', array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'seos_img' ),
		't'     => array(
			'analizando' => __( 'Analizando: %1$d de %2$d', 'tidy-seo' ),
			'hecho'      => __( 'Hecho. Recargando…', 'tidy-seo' ),
			'guardado'   => __( 'Guardado', 'tidy-seo' ),
			'error'      => __( 'No se ha podido guardar', 'tidy-seo' ),
		),
	) );
	if ( ! current_user_can( 'manage_options' ) ) return;
	wp_enqueue_style( 'seos-img-opt', SEOS_IMG_URL . 'assets/optimize.css', array( 'seos-images' ), SEOS_VERSION );
	wp_enqueue_script( 'seos-img-opt', SEOS_IMG_URL . 'assets/optimize.js', array( 'seos-images' ), SEOS_VERSION, true );
	wp_localize_script( 'seos-img-opt', 'seosOpt', array(
		't' => array(
			'nada'         => __( 'Marca al menos una imagen.', 'tidy-seo' ),
			'seleccion'    => __( '%d seleccionadas', 'tidy-seo' ),
			'preparando'   => __( 'Preparando…', 'tidy-seo' ),
			'copia'        => __( 'Descargando la copia %1$d de %2$d…', 'tidy-seo' ),
			'permiteVarias' => __( 'Si el navegador pregunta, deja que esta web descargue varios archivos. No cierres esta pestaña.', 'tidy-seo' ),
			'copiaMal'     => __( 'Una copia no se ha descargado entera. No se ha cambiado ninguna imagen: recarga y vuelve a empezar.', 'tidy-seo' ),
			'copiasListas' => __( 'Copias descargadas: %d. Comprueba que están todas en tu carpeta de descargas; todavía no se ha cambiado nada.', 'tidy-seo' ),
			'tengoCopia'   => __( 'Tengo todas las copias guardadas en mi ordenador', 'tidy-seo' ),
			'compactar'    => __( 'Compactar todas (%d)', 'tidy-seo' ),
			'convirtiendo' => __( 'Convirtiendo %1$d de %2$d…', 'tidy-seo' ),
			'grande'       => __( 'Pasan solas del límite de subida del servidor y puede que su copia no se pueda volver a subir: %s', 'tidy-seo' ),
			'no301'        => __( 'Tu servidor no deja llegar a WordPress las imágenes que ya no existen, así que las redirecciones 301 no funcionarían y las URLs viejas darían error. La imagen ya convertida conserva sus archivos viejos.', 'tidy-seo' ),
			'no301dudoso'  => __( 'No se ha podido comprobar si las redirecciones 301 de las imágenes funcionan (el hosting no deja que la web se pida a sí misma). La imagen ya convertida conserva sus archivos viejos.', 'tidy-seo' ),
			'conservar'    => __( 'Seguir conservando los archivos viejos', 'tidy-seo' ),
			'parar'        => __( 'Parar aquí', 'tidy-seo' ),
			'resumen'      => __( 'Hecho: %1$d convertidas, de %2$s a %3$s.', 'tidy-seo' ),
			'estados'      => array(
				'hecha'    => __( 'convertida', 'tidy-seo' ),
				'no_llega' => __( 'no llega al peso máximo', 'tidy-seo' ),
				'omitida'  => __( 'omitida', 'tidy-seo' ),
				'fallida'  => __( 'fallida', 'tidy-seo' ),
			),
			'cuenta'       => __( '%1$d convertidas · %2$d no llegan al peso · %3$d omitidas · %4$d fallidas', 'tidy-seo' ),
			'recargar'     => __( 'Recargar la lista', 'tidy-seo' ),
			'errorRed'     => __( 'Error de conexión. Lo ya convertido está bien; puedes volver a empezar con las que falten.', 'tidy-seo' ),
			'calculando'   => __( 'Calculando…', 'tidy-seo' ),
			'ahorro'       => __( '%d %% menos', 'tidy-seo' ),
			'mas'          => __( '%d %% más', 'tidy-seo' ),
			'sinZip'       => __( 'Elige el ZIP de la copia.', 'tidy-seo' ),
			'leyendo'      => __( 'Leyendo la copia…', 'tidy-seo' ),
			'otraWeb'      => __( 'Esta copia es de otra web (%s). Restaurarla aquí puede no tener sentido.', 'tidy-seo' ),
			'forzar'       => __( 'Restaurar igualmente', 'tidy-seo' ),
			'restaurara'   => __( 'Restaurará %d imágenes de la tanda del %s:', 'tidy-seo' ),
			'saltara'      => __( 'Se saltan:', 'tidy-seo' ),
			'restaurar'    => __( 'Restaurar', 'tidy-seo' ),
			'restauradas'  => __( 'Restauradas %d imágenes.', 'tidy-seo' ),
			'restaurando'  => __( 'Restaurando %1$d de %2$d…', 'tidy-seo' ),
			'nadaRest'     => __( 'No hay nada que restaurar con esta copia.', 'tidy-seo' ),
		),
	) );
} );

/* ── AJAX ──────────────────────────────────────────────────── */

/* Imágenes por analizar (sin análisis, o todas si se pide). */
function seos_img_pending( $todas, $limite ) {
	$q = array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => $limite,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'no_found_rows'  => false,
	);
	if ( $todas ) {
		/* «Volver a analizar todo»: las analizadas antes de empezar. */
		$q['meta_query'] = array( 'relation' => 'OR',
			array( 'key' => '_seos_img_t', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_seos_img_t', 'value' => (int) $todas, 'compare' => '<', 'type' => 'NUMERIC' ),
		);
	} else {
		$q['meta_query'] = array( array( 'key' => '_seos_img', 'compare' => 'NOT EXISTS' ) );
	}
	$r = new WP_Query( $q );
	return array( 'ids' => $r->posts, 'total' => (int) $r->found_posts );
}

add_action( 'wp_ajax_seos_img_scan', function () {
	check_ajax_referer( 'seos_img', 'nonce' );
	if ( ! current_user_can( 'upload_files' ) ) wp_send_json_error( null, 403 );
	$desde = (int) ( $_POST['desde'] ?? 0 ); // >0: volver a analizar todo lo anterior a este momento
	$t0    = microtime( true );
	$hecho = 0;
	do {
		$p = seos_img_pending( $desde, 10 );
		foreach ( $p['ids'] as $id ) {
			seos_img_analyze( $id );
			update_post_meta( $id, '_seos_img_t', time() );
			$hecho++;
		}
	} while ( $p['ids'] && ( microtime( true ) - $t0 ) < 6 );
	wp_send_json_success( array( 'hechas' => $hecho, 'quedan' => max( 0, seos_img_pending( $desde, 1 )['total'] ) ) );
} );

add_action( 'wp_ajax_seos_img_alt', function () {
	check_ajax_referer( 'seos_img', 'nonce' );
	$id = (int) ( $_POST['id'] ?? 0 );
	if ( ! $id || get_post_type( $id ) !== 'attachment' || ! current_user_can( 'edit_post', $id ) ) wp_send_json_error( null, 403 );
	$alt = sanitize_text_field( wp_unslash( $_POST['alt'] ?? '' ) );
	if ( $alt === '' ) delete_post_meta( $id, '_wp_attachment_image_alt' );
	else update_post_meta( $id, '_wp_attachment_image_alt', $alt ); // el análisis se rehace solo
	$i = (array) get_post_meta( $id, '_seos_img', true );
	wp_send_json_success( array( 'issues' => seos_img_chips( $i ) ) );
} );

/* Ajustes (umbrales). */
add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_img_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_img_nonce'] ), 'seos_img_ajustes' ) || ! current_user_can( 'manage_options' ) ) return;
	$calidad = min( 95, max( 40, (int) ( $_POST['calidad'] ?? 82 ) ) );
	update_option( 'seos_img', array(
		'kb_aviso'    => max( 20, (int) ( $_POST['kb_aviso'] ?? 200 ) ),
		'kb_error'    => max( 50, (int) ( $_POST['kb_error'] ?? 1000 ) ),
		'max_px'      => max( 500, (int) ( $_POST['max_px'] ?? 2560 ) ),
		'calidad'     => $calidad,
		'calidad_min' => min( $calidad, max( 30, (int) ( $_POST['calidad_min'] ?? 60 ) ) ),
		'auto_subida' => empty( $_POST['auto_subida'] ) ? 0 : 1,
	), false );
	wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-images&reanalizar=1' ) );
	exit;
} );

/* ── Piezas ────────────────────────────────────────────────── */

function seos_img_chips( $i ) {
	$rules = seos_img_rules();
	$out   = '';
	foreach ( (array) ( $i['issues'] ?? array() ) as $id => $msg ) {
		$nivel = $id === 'pesada' && ! empty( $i['pesada_error'] ) ? 'error' : ( $rules[ $id ][0] ?? 'aviso' );
		$out  .= '<span class="seos-img-chip is-' . esc_attr( $nivel ) . '" title="' . esc_attr( $msg ) . '">' . esc_html( $rules[ $id ][1] ?? $id ) . '</span> ';
	}
	return $out;
}

/* Cuántas imágenes tienen cada problema, y el peso total. */
function seos_img_stats() {
	global $wpdb;
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );
	$peso  = (int) $wpdb->get_var( "SELECT SUM(m.meta_value) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_seos_img_bytes' AND p.post_type = 'attachment'" );
	$hechas = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_seos_img' AND p.post_type = 'attachment'" );
	$por   = array();
	foreach ( array_keys( seos_img_rules() ) as $k ) {
		$por[ $k ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_seos_img_issues' AND p.post_type = 'attachment' AND m.meta_value LIKE %s", '% ' . $wpdb->esc_like( $k ) . ' %' ) );
	}
	return array( 'total' => $total, 'hechas' => $hechas, 'peso' => $peso, 'por' => $por );
}

/* ── Pantalla ──────────────────────────────────────────────── */

function seos_img_page() {
	if ( ! current_user_can( 'upload_files' ) ) wp_die( esc_html__( 'No autorizado', 'tidy-seo' ) );
	$tab   = in_array( $_GET['tab'] ?? '', array( 'paginas', 'optimizar' ), true ) ? $_GET['tab'] : 'biblioteca'; // phpcs:ignore -- comparado con una lista cerrada
	$base  = admin_url( 'admin.php?page=seo-suite-images' );
	?>
	<div class="wrap seos-wrap seos-img-wrap">
		<h1 class="seos-h1"><?php esc_html_e( 'Imágenes', 'tidy-seo' ); ?></h1>
		<p class="seos-lede"><?php esc_html_e( 'El peso, las dimensiones, el formato, el alt y los metadatos de cada imagen de la biblioteca, y cómo salen en las páginas.', 'tidy-seo' ); ?></p>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $base ); ?>" class="nav-tab <?php echo $tab === 'biblioteca' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Biblioteca', 'tidy-seo' ); ?></a>
			<a href="<?php echo esc_url( $base . '&tab=paginas' ); ?>" class="nav-tab <?php echo $tab === 'paginas' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'En las páginas', 'tidy-seo' ); ?></a>
			<a href="<?php echo esc_url( $base . '&tab=optimizar' ); ?>" class="nav-tab <?php echo $tab === 'optimizar' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Optimizar', 'tidy-seo' ); ?></a>
		</nav>
		<?php
		if ( $tab === 'paginas' ) seos_img_tab_paginas();
		elseif ( $tab === 'optimizar' ) seos_img_tab_optimizar();
		else seos_img_tab_biblioteca();
		seos_img_modal_squoosh();
		?>
	</div>
	<?php
}

function seos_img_tab_biblioteca() {
	$st     = seos_img_stats();
	$rules  = seos_img_rules();
	$filtro = sanitize_key( $_GET['f'] ?? '' );
	$orden  = ( $_GET['orden'] ?? '' ) === 'recientes' ? 'recientes' : 'peso';
	$buscar = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
	$pag    = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
	$base   = admin_url( 'admin.php?page=seo-suite-images' );
	$set    = seos_img_settings();
	$uso    = seos_img_pages();
	$pend   = $st['total'] - $st['hechas'];
	?>
	<div class="seos-img-analisis" data-seos-img-scan data-todas="<?php echo ! empty( $_GET['reanalizar'] ) ? (int) time() : 0; ?>">
		<?php if ( $pend > 0 || ! empty( $_GET['reanalizar'] ) ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php echo esc_html( ! empty( $_GET['reanalizar'] ) ? __( 'Has cambiado los umbrales: hay que volver a analizar la biblioteca.', 'tidy-seo' ) : sprintf( _n( '%d imagen sin analizar.', '%d imágenes sin analizar.', $pend, 'tidy-seo' ), $pend ) ); ?>
				<button type="button" class="button button-primary" data-seos-img-go><?php esc_html_e( 'Analizar ahora', 'tidy-seo' ); ?></button>
				<span class="seos-img-progreso" aria-live="polite"></span>
			</p></div>
		<?php endif; ?>
	</div>

	<div class="seos-audit-resumen seos-img-resumen">
		<div><span><?php esc_html_e( 'Imágenes', 'tidy-seo' ); ?></span><b><?php echo esc_html( number_format_i18n( $st['total'] ) ); ?></b></div>
		<div><span><?php esc_html_e( 'Pesan (originales)', 'tidy-seo' ); ?></span><b><?php echo esc_html( seos_img_kb( $st['peso'] ) ); ?></b></div>
		<div class="<?php echo $st['por']['sin_alt'] ? 'is-error' : 'is-ok'; ?>"><span><?php esc_html_e( 'Sin alt', 'tidy-seo' ); ?></span><b><?php echo (int) $st['por']['sin_alt']; ?></b></div>
		<div class="<?php echo $st['por']['pesada'] ? 'is-aviso' : 'is-ok'; ?>"><span><?php echo esc_html( sprintf( __( 'Pesadas (más de %d KB)', 'tidy-seo' ), $set['kb_aviso'] ) ); ?></span><b><?php echo (int) $st['por']['pesada']; ?></b></div>
		<div class="<?php echo $st['por']['gps'] ? 'is-error' : 'is-ok'; ?>"><span><?php esc_html_e( 'Con ubicación GPS', 'tidy-seo' ); ?></span><b><?php echo (int) $st['por']['gps']; ?></b></div>
	</div>

	<form method="get" class="seos-img-filtros">
		<input type="hidden" name="page" value="seo-suite-images">
		<select name="f">
			<option value=""><?php esc_html_e( 'Todas', 'tidy-seo' ); ?></option>
			<?php foreach ( $rules as $k => $r ) : if ( ! $st['por'][ $k ] ) continue; ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $filtro, $k ); ?>><?php echo esc_html( $r[1] . ' (' . $st['por'][ $k ] . ')' ); ?></option>
			<?php endforeach; ?>
			<?php if ( $uso['auditado'] ) : ?><option value="sin_uso" <?php selected( $filtro, 'sin_uso' ); ?>><?php esc_html_e( 'No sale en ninguna página auditada', 'tidy-seo' ); ?></option><?php endif; ?>
		</select>
		<select name="orden">
			<option value="peso" <?php selected( $orden, 'peso' ); ?>><?php esc_html_e( 'Las que más pesan primero', 'tidy-seo' ); ?></option>
			<option value="recientes" <?php selected( $orden, 'recientes' ); ?>><?php esc_html_e( 'Las más recientes primero', 'tidy-seo' ); ?></option>
		</select>
		<input type="search" name="s" value="<?php echo esc_attr( $buscar ); ?>" placeholder="<?php esc_attr_e( 'Buscar por nombre o alt…', 'tidy-seo' ); ?>">
		<button class="button"><?php esc_html_e( 'Filtrar', 'tidy-seo' ); ?></button>
	</form>

	<?php
	$q = array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => 40,
		'paged'          => $pag,
		's'              => $buscar,
	);
	$mq = array( 'relation' => 'AND' );
	if ( $orden === 'peso' ) {
		/* Con «OR NOT EXISTS» las que aún no se han analizado también salen
		 * (al final), en vez de desaparecer de la lista. */
		$mq[] = array( 'relation' => 'OR',
			'peso' => array( 'key' => '_seos_img_bytes', 'type' => 'NUMERIC', 'compare' => 'EXISTS' ),
			array( 'key' => '_seos_img_bytes', 'compare' => 'NOT EXISTS' ),
		);
		$q['orderby'] = array( 'peso' => 'DESC', 'ID' => 'DESC' );
	}
	if ( $filtro === 'sin_uso' ) {
		$q['post__not_in'] = array_keys( $uso['uso'] ) ?: array( 0 );
	} elseif ( $filtro !== '' && isset( $rules[ $filtro ] ) ) {
		$mq[] = array( 'key' => '_seos_img_issues', 'value' => ' ' . $filtro . ' ', 'compare' => 'LIKE' );
	}
	if ( count( $mq ) > 1 ) $q['meta_query'] = $mq;
	$r = new WP_Query( $q );
	?>
	<table class="widefat striped seos-img-tabla">
		<thead><tr>
			<th class="seos-img-th-img"></th>
			<th><?php esc_html_e( 'Archivo', 'tidy-seo' ); ?></th>
			<th class="num"><?php esc_html_e( 'Peso', 'tidy-seo' ); ?></th>
			<th><?php esc_html_e( 'Texto alternativo (alt)', 'tidy-seo' ); ?></th>
			<th><?php esc_html_e( 'Problemas', 'tidy-seo' ); ?></th>
			<th class="num"><?php esc_html_e( 'Sale en', 'tidy-seo' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $r->posts ) : ?>
			<tr><td colspan="6" class="seos-img-gris"><?php esc_html_e( 'Ninguna imagen con ese filtro.', 'tidy-seo' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $r->posts as $p ) :
			$i     = (array) get_post_meta( $p->ID, '_seos_img', true );
			$thumb = wp_get_attachment_image_src( $p->ID, 'thumbnail' );
			$alt   = (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true );
			$paginas = array_keys( $uso['uso'][ $p->ID ] ?? array() );
			?>
			<tr>
				<td class="seos-img-th-img"><?php if ( $thumb ) : ?><a href="<?php echo esc_url( wp_get_attachment_url( $p->ID ) ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $thumb[0] ); ?>" alt="" loading="lazy" width="60" height="60"></a><?php endif; ?></td>
				<td class="seos-img-archivo">
					<a href="<?php echo esc_url( get_edit_post_link( $p->ID ) ); ?>"><strong><?php echo esc_html( $i['file'] ?? wp_basename( (string) get_attached_file( $p->ID ) ) ); ?></strong></a>
					<div class="seos-img-gris"><?php echo esc_html( trim( ( ! empty( $i['w'] ) ? $i['w'] . ' × ' . $i['h'] . ' px · ' : '' ) . str_replace( 'image/', '', (string) ( $i['mime'] ?? $p->post_mime_type ) ) ) ); ?></div>
					<div class="seos-img-fila-acc"><?php seos_img_boton_squoosh( $p->ID, $p->post_mime_type ); ?></div>
				</td>
				<td class="num">
					<?php if ( ! empty( $i['bytes'] ) ) : ?>
						<strong><?php echo esc_html( seos_img_kb( $i['bytes'] ) ); ?></strong>
						<div class="seos-img-gris" title="<?php esc_attr_e( 'La original más todos los tamaños que genera WordPress', 'tidy-seo' ); ?>"><?php echo esc_html( sprintf( __( '%s con sus tamaños', 'tidy-seo' ), seos_img_kb( $i['total'] ) ) ); ?></div>
					<?php else : ?><span class="seos-img-gris">—</span><?php endif; ?>
				</td>
				<td class="seos-img-alt">
					<input type="text" class="widefat" value="<?php echo esc_attr( $alt ); ?>" data-seos-img-alt="<?php echo (int) $p->ID; ?>" placeholder="<?php esc_attr_e( 'Describe lo que se ve…', 'tidy-seo' ); ?>" aria-label="<?php esc_attr_e( 'Texto alternativo', 'tidy-seo' ); ?>">
					<span class="seos-img-estado" aria-live="polite"></span>
				</td>
				<td class="seos-img-problemas" data-seos-img-issues="<?php echo (int) $p->ID; ?>"><?php echo $i ? seos_img_chips( $i ) : '<span class="seos-img-gris">' . esc_html__( 'sin analizar', 'tidy-seo' ) . '</span>'; // phpcs:ignore ?></td>
				<td class="num"><?php if ( ! $uso['auditado'] ) : ?><span class="seos-img-gris">—</span><?php elseif ( $paginas ) : ?><span title="<?php echo esc_attr( implode( "\n", array_slice( $paginas, 0, 15 ) ) ); ?>"><?php echo esc_html( sprintf( _n( '%d página', '%d páginas', count( $paginas ), 'tidy-seo' ), count( $paginas ) ) ); ?></span><?php else : ?><span class="seos-img-gris"><?php esc_html_e( 'ninguna', 'tidy-seo' ); ?></span><?php endif; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	if ( $r->max_num_pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( // phpcs:ignore
			'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pag, 'total' => $r->max_num_pages,
		) ) . '</div></div>';
	}
	?>
	<?php if ( ! $uso['auditado'] ) : ?>
		<p class="description"><?php esc_html_e( 'La columna «Sale en» y el filtro de imágenes sin usar salen de la auditoría: pásala para verlos.', 'tidy-seo' ); ?></p>
	<?php endif; ?>

	<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<details class="seos-audit-ajustes seos-img-ajustes">
			<summary><?php esc_html_e( 'Umbrales', 'tidy-seo' ); ?></summary>
			<form method="post">
				<?php wp_nonce_field( 'seos_img_ajustes', 'seos_img_nonce' ); ?>
				<label><?php esc_html_e( 'Peso máximo', 'tidy-seo' ); ?> <input type="number" name="kb_aviso" class="small-text" value="<?php echo (int) $set['kb_aviso']; ?>"> KB</label>
				<label><?php esc_html_e( 'Error desde', 'tidy-seo' ); ?> <input type="number" name="kb_error" class="small-text" value="<?php echo (int) $set['kb_error']; ?>"> KB</label>
				<label><?php esc_html_e( 'Lado máximo', 'tidy-seo' ); ?> <input type="number" name="max_px" class="small-text" value="<?php echo (int) $set['max_px']; ?>"> px</label>
				<label><?php esc_html_e( 'Calidad WebP', 'tidy-seo' ); ?> <input type="number" name="calidad" class="small-text" min="40" max="95" value="<?php echo (int) $set['calidad']; ?>"></label>
				<label><?php esc_html_e( 'Calidad mínima', 'tidy-seo' ); ?> <input type="number" name="calidad_min" class="small-text" min="30" max="95" value="<?php echo (int) $set['calidad_min']; ?>"></label>
				<label><input type="checkbox" name="auto_subida" value="1" <?php checked( $set['auto_subida'], 1 ); ?>> <?php esc_html_e( 'Optimizar al subir', 'tidy-seo' ); ?></label>
				<button class="button"><?php esc_html_e( 'Guardar y volver a analizar', 'tidy-seo' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
	<?php
}

function seos_img_tab_paginas() {
	$uso = seos_img_pages();
	if ( ! $uso['auditado'] ) {
		echo '<p class="seos-lede">' . esc_html__( 'Esta pestaña sale de la auditoría, que lee cada página como Google y apunta sus imágenes. Pasa una auditoría para verla.', 'tidy-seo' );
		if ( function_exists( 'seos_audit_table' ) ) echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=seo-suite-audit' ) ) . '">' . esc_html__( 'Ir a la auditoría', 'tidy-seo' ) . '</a>';
		echo '</p>';
		return;
	}
	$filas = array();
	$tot   = array( 'imgs' => 0, 'alt' => 0, 'dim' => 0, 'fuera' => 0 );
	foreach ( $uso['paginas'] as $path => $imgs ) {
		$f = array( 'path' => $path, 'n' => count( $imgs ), 'alt' => array(), 'dim' => array(), 'fuera' => 0 );
		foreach ( $imgs as $img ) {
			$nombre = wp_basename( (string) wp_parse_url( $img['s'], PHP_URL_PATH ) );
			if ( $img['a'] === null ) $f['alt'][ $nombre ] = 1;
			if ( ! $img['d'] ) $f['dim'][ $nombre ] = 1;
			if ( ! seos_img_id_from_url( $img['s'] ) ) $f['fuera']++;
		}
		$tot['imgs']  += $f['n'];
		$tot['alt']   += count( $f['alt'] );
		$tot['dim']   += count( $f['dim'] );
		$tot['fuera'] += $f['fuera'];
		if ( $f['alt'] || $f['dim'] ) $filas[] = $f;
	}
	usort( $filas, function ( $a, $b ) { return ( count( $b['alt'] ) - count( $a['alt'] ) ) ?: ( count( $b['dim'] ) - count( $a['dim'] ) ); } );
	?>
	<p class="seos-lede"><?php esc_html_e( 'Las imágenes que de verdad salen en cada página, también las que pone el tema y no están en la biblioteca. Una imagen sin el atributo alt no se describe a Google ni a los lectores de pantalla (un alt vacío sí es válido: marca la imagen como decorativa). Sin width y height, la página salta mientras carga.', 'tidy-seo' ); ?></p>
	<div class="seos-audit-resumen seos-img-resumen">
		<div><span><?php esc_html_e( 'Páginas', 'tidy-seo' ); ?></span><b><?php echo (int) count( $uso['paginas'] ); ?></b></div>
		<div><span><?php esc_html_e( 'Imágenes en ellas', 'tidy-seo' ); ?></span><b><?php echo (int) $tot['imgs']; ?></b><small><?php echo esc_html( sprintf( __( '%d del tema o externas', 'tidy-seo' ), $tot['fuera'] ) ); ?></small></div>
		<div class="<?php echo $tot['alt'] ? 'is-error' : 'is-ok'; ?>"><span><?php esc_html_e( 'Sin atributo alt', 'tidy-seo' ); ?></span><b><?php echo (int) $tot['alt']; ?></b></div>
		<div class="<?php echo $tot['dim'] ? 'is-aviso' : 'is-ok'; ?>"><span><?php esc_html_e( 'Sin width y height', 'tidy-seo' ); ?></span><b><?php echo (int) $tot['dim']; ?></b></div>
	</div>
	<?php if ( ! $filas ) : ?>
		<p class="seos-audit-vacio is-ok">✓ <?php esc_html_e( 'Todas las imágenes de las páginas llevan alt y dimensiones.', 'tidy-seo' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped seos-img-tabla">
		<thead><tr><th><?php esc_html_e( 'Página', 'tidy-seo' ); ?></th><th class="num"><?php esc_html_e( 'Imágenes', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Sin atributo alt', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Sin width y height', 'tidy-seo' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $filas as $f ) : $url = home_url( user_trailingslashit( $f['path'] ) ); ?>
			<tr>
				<td class="seos-img-archivo"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( $f['path'] ); ?></strong></a>
					<div class="seos-img-gris"><a href="<?php echo esc_url( $url . '#seos-inspect' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Inspeccionar', 'tidy-seo' ); ?></a><?php $e = url_to_postid( $url ); if ( $e ) echo ' · <a href="' . esc_url( get_edit_post_link( $e ) ) . '">' . esc_html__( 'Editar', 'tidy-seo' ) . '</a>'; ?></div></td>
				<td class="num"><?php echo (int) $f['n']; ?></td>
				<td><?php echo $f['alt'] ? '<span class="seos-img-lista">' . esc_html( implode( ', ', array_slice( array_keys( $f['alt'] ), 0, 6 ) ) . ( count( $f['alt'] ) > 6 ? '…' : '' ) ) . '</span>' : '<span class="seos-img-gris">—</span>'; ?></td>
				<td><?php echo $f['dim'] ? '<span class="seos-img-lista">' . esc_html( implode( ', ', array_slice( array_keys( $f['dim'] ), 0, 6 ) ) . ( count( $f['dim'] ) > 6 ? '…' : '' ) ) . '</span>' : '<span class="seos-img-gris">—</span>'; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
