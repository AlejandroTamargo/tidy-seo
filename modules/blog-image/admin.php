<?php
/**
 * Imagen del blog · pantalla «SEO Suite → Imagen del blog» (lista y editor
 * de plantillas), caja en el editor de posts y AJAX (subir el fondo, guardar
 * la plantilla, subir la imagen generada).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'seo-suite', __( 'Imagen del blog', 'tidy-seo' ), __( 'Imagen del blog', 'tidy-seo' ), 'manage_options', 'seo-suite-blog-image', 'seos_bimg_page' );
}, 25 );

/* Lo que necesitan los dos scripts: AJAX, nonce, tipografías y textos. */
function seos_bimg_datos_js( $extra = array() ) {
	return array_merge( array(
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'seos_bimg' ),
		'fuentes' => seos_bimg_fuentes(),
		'base'    => seos_bimg_capa_base(),
		'recursos'=> seos_bimg_recursos_js(),
		't'       => array(
			'guardando'  => __( 'Guardando…', 'tidy-seo' ),
			'guardada'   => __( 'Plantilla guardada', 'tidy-seo' ),
			'subiendo'   => __( 'Subiendo el fondo…', 'tidy-seo' ),
			'generando'  => __( 'Generando la imagen…', 'tidy-seo' ),
			'lista'      => __( 'Imagen guardada en Medios.', 'tidy-seo' ),
			'destacada'  => __( 'Imagen guardada en Medios y puesta como destacada.', 'tidy-seo' ),
			'ver'        => __( 'Ver en Medios', 'tidy-seo' ),
			'error'      => __( 'No se ha podido hacer. Vuelve a intentarlo.', 'tidy-seo' ),
			'sinFondo'   => __( 'Sube primero el fondo de la plantilla.', 'tidy-seo' ),
			'borrarCapa' => __( '¿Quitar esta capa?', 'tidy-seo' ),
			'texto'      => __( 'Texto', 'tidy-seo' ),
			'imagen'     => __( 'Imagen', 'tidy-seo' ),
			'sinRecurso' => __( 'Sin imagen', 'tidy-seo' ),
			'subiendoR'  => __( 'Subiendo %1$d de %2$d…', 'tidy-seo' ),
			'borrarR'    => __( '¿Quitar este recurso? Las imágenes ya generadas no cambian; las plantillas que lo usen se quedan sin esa imagen.', 'tidy-seo' ),
			'ejemplo'    => __( 'Título de ejemplo para ver cómo corta en varias líneas', 'tidy-seo' ),
			'cambios'    => __( 'Hay cambios sin guardar.', 'tidy-seo' ),
		),
	), $extra );
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$pantalla  = get_current_screen();
	$en_pagina = strpos( (string) $hook, 'seo-suite-blog-image' ) !== false;
	$en_post   = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $pantalla && in_array( $pantalla->post_type, seos_bimg_tipos(), true );
	if ( ! $en_pagina && ! $en_post ) return;

	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_style( 'seos-bimg', SEOS_BIMG_URL . 'assets/blog-image.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-bimg-render', SEOS_BIMG_URL . 'assets/render.js', array(), SEOS_VERSION, true );

	if ( $en_pagina && ! empty( $_GET['editar'] ) ) {
		$id = sanitize_key( wp_unslash( $_GET['editar'] ) );
		$p  = $id === 'nueva' ? null : seos_bimg_plantilla( $id );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'seos-bimg-editor', SEOS_BIMG_URL . 'assets/editor.css', array( 'seos-bimg' ), SEOS_VERSION );
		wp_enqueue_script( 'seos-bimg-editor', SEOS_BIMG_URL . 'assets/editor.js', array( 'seos-bimg-render' ), SEOS_VERSION, true );
		wp_localize_script( 'seos-bimg-editor', 'seosBimg', seos_bimg_datos_js( array( 'plantilla' => $p, 'volver' => admin_url( 'admin.php?page=seo-suite-blog-image' ) ) ) );
	}
	if ( $en_pagina && empty( $_GET['editar'] ) && ( $_GET['tab'] ?? '' ) === 'recursos' ) {
		wp_enqueue_script( 'seos-bimg-recursos', SEOS_BIMG_URL . 'assets/recursos.js', array(), SEOS_VERSION, true );
		wp_localize_script( 'seos-bimg-recursos', 'seosBimg', seos_bimg_datos_js() );
	} elseif ( $en_pagina && empty( $_GET['editar'] ) ) {
		/* Miniaturas de la lista: se dibujan con el texto de ejemplo. */
		wp_enqueue_script( 'seos-bimg-lista', SEOS_BIMG_URL . 'assets/lista.js', array( 'seos-bimg-render' ), SEOS_VERSION, true );
		wp_localize_script( 'seos-bimg-lista', 'seosBimg', seos_bimg_datos_js( array( 'plantillas' => array_values( seos_bimg_plantillas() ) ) ) );
	}
	if ( $en_post ) {
		global $post;
		$guardado = $post ? get_post_meta( $post->ID, '_seos_bimg', true ) : array();
		wp_enqueue_script( 'seos-bimg-metabox', SEOS_BIMG_URL . 'assets/metabox.js', array( 'seos-bimg-render' ), SEOS_VERSION, true );
		wp_localize_script( 'seos-bimg-metabox', 'seosBimg', seos_bimg_datos_js( array(
			'plantillas' => array_values( seos_bimg_plantillas() ),
			'post'       => $post ? (int) $post->ID : 0,
			'guardado'   => is_array( $guardado ) ? $guardado : array(),
			'editar'     => admin_url( 'admin.php?page=seo-suite-blog-image' ),
		) ) );
	}
} );

/* El editor ocupa la pantalla entera, con el menú de WordPress plegado. */
add_filter( 'admin_body_class', function ( $clases ) {
	if ( ( $_GET['page'] ?? '' ) === 'seo-suite-blog-image' && ! empty( $_GET['editar'] ) ) $clases .= ' seos-bimg-modo-editor folded';
	return $clases;
} );

/* ── AJAX ──────────────────────────────────────────────────── */

/* Fondo de la plantilla. SVG: se limpia y va a uploads/seo-suite/plantillas.
 * PNG, JPG o WebP: a la biblioteca de medios, como cualquier imagen. */
add_action( 'wp_ajax_seos_bimg_fondo', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) wp_send_json_error( null, 403 );
	if ( empty( $_FILES['archivo']['tmp_name'] ) || ! is_uploaded_file( $_FILES['archivo']['tmp_name'] ) ) wp_send_json_error( array( 'msg' => __( 'No ha llegado ningún archivo.', 'tidy-seo' ) ) );

	$f    = $_FILES['archivo'];
	$ext  = strtolower( pathinfo( (string) $f['name'], PATHINFO_EXTENSION ) );
	if ( $f['size'] > 8 * MB_IN_BYTES ) wp_send_json_error( array( 'msg' => __( 'El archivo pasa de 8 MB.', 'tidy-seo' ) ) );

	if ( $ext === 'svg' ) {
		$svg = seos_bimg_limpiar_svg( (string) file_get_contents( $f['tmp_name'] ) );
		if ( $svg === '' ) wp_send_json_error( array( 'msg' => __( 'El SVG no es válido.', 'tidy-seo' ) ) );
		$d = seos_bimg_dir();
		if ( ! wp_mkdir_p( $d['dir'] ) ) wp_send_json_error( array( 'msg' => __( 'No se puede escribir en la carpeta de uploads.', 'tidy-seo' ) ) );
		$nombre = wp_unique_filename( $d['dir'], sanitize_file_name( pathinfo( $f['name'], PATHINFO_FILENAME ) ) . '.svg' );
		file_put_contents( $d['dir'] . $nombre, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg );
		list( $w, $h ) = seos_bimg_medidas_svg( $svg );
		wp_send_json_success( array( 'url' => $d['url'] . $nombre, 'id' => 0, 'tipo' => 'svg', 'ancho' => $w, 'alto' => $h ) );
	}

	if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp' ), true ) ) wp_send_json_error( array( 'msg' => __( 'Usa SVG, PNG, JPG o WebP.', 'tidy-seo' ) ) );
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload( 'archivo', 0 );
	if ( is_wp_error( $id ) ) wp_send_json_error( array( 'msg' => $id->get_error_message() ) );
	$src = wp_get_attachment_image_src( $id, 'full' );
	wp_send_json_success( array( 'url' => $src[0], 'id' => $id, 'tipo' => 'imagen', 'ancho' => (int) $src[1], 'alto' => (int) $src[2] ) );
} );

/* Recursos: subir (uno por petición; el navegador los manda en fila),
 * renombrar y quitar. */
add_action( 'wp_ajax_seos_bimg_recurso', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) wp_send_json_error( null, 403 );
	if ( empty( $_FILES['archivo']['tmp_name'] ) || ! is_uploaded_file( $_FILES['archivo']['tmp_name'] ) ) wp_send_json_error( array( 'msg' => __( 'No ha llegado ningún archivo.', 'tidy-seo' ) ) );
	if ( $_FILES['archivo']['size'] > 8 * MB_IN_BYTES ) wp_send_json_error( array( 'msg' => __( 'El archivo pasa de 8 MB.', 'tidy-seo' ) ) );
	$r = seos_bimg_anadir_recurso( $_FILES['archivo']['tmp_name'], (string) $_FILES['archivo']['name'] );
	if ( is_wp_error( $r ) ) wp_send_json_error( array( 'msg' => $r->get_error_message() ) );
	wp_send_json_success( $r );
} );

add_action( 'wp_ajax_seos_bimg_recurso_nombre', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
	$id    = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
	$todos = seos_bimg_recursos();
	if ( ! isset( $todos[ $id ] ) ) wp_send_json_error( null, 404 );
	$todos[ $id ]['nombre'] = sanitize_text_field( wp_unslash( $_POST['nombre'] ?? '' ) ) ?: $todos[ $id ]['nombre'];
	seos_bimg_guardar_recursos( $todos );
	wp_send_json_success( $todos[ $id ] );
} );

add_action( 'wp_ajax_seos_bimg_recurso_borrar', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
	$id    = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
	$todos = seos_bimg_recursos();
	if ( ! isset( $todos[ $id ] ) ) wp_send_json_error( null, 404 );
	/* El archivo, solo si está dentro de la carpeta de recursos. */
	$d       = seos_bimg_dir_recursos();
	$archivo = basename( (string) ( $todos[ $id ]['archivo'] ?? '' ) );
	if ( $archivo !== '' && is_file( $d['dir'] . $archivo ) ) wp_delete_file( $d['dir'] . $archivo );
	unset( $todos[ $id ] );
	seos_bimg_guardar_recursos( $todos );
	wp_send_json_success();
} );

/* Guardar una plantilla (llega entera como JSON desde el editor). */
add_action( 'wp_ajax_seos_bimg_guardar', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );
	$p = json_decode( wp_unslash( $_POST['plantilla'] ?? '' ), true );
	if ( ! is_array( $p ) ) wp_send_json_error( array( 'msg' => __( 'Datos no válidos.', 'tidy-seo' ) ) );
	$p = seos_bimg_limpiar_plantilla( $p );
	$todas = seos_bimg_plantillas();
	if ( $p['id'] === '' || ! isset( $todas[ $p['id'] ] ) ) $p['id'] = 'p' . strtolower( wp_generate_password( 8, false ) );
	$todas[ $p['id'] ] = $p;
	seos_bimg_guardar_plantillas( $todas );
	wp_send_json_success( array( 'plantilla' => $p ) );
} );

/* Subir la imagen generada a Medios y, si se pide, ponerla como destacada. */
add_action( 'wp_ajax_seos_bimg_subir', function () {
	check_ajax_referer( 'seos_bimg', 'nonce' );
	$post_id = (int) ( $_POST['post'] ?? 0 );
	if ( ! current_user_can( 'upload_files' ) || ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) ) wp_send_json_error( null, 403 );
	if ( empty( $_FILES['imagen']['tmp_name'] ) || ! is_uploaded_file( $_FILES['imagen']['tmp_name'] ) ) wp_send_json_error( array( 'msg' => __( 'No ha llegado la imagen.', 'tidy-seo' ) ) );
	if ( $_FILES['imagen']['size'] > 10 * MB_IN_BYTES ) wp_send_json_error( array( 'msg' => __( 'La imagen pasa de 10 MB.', 'tidy-seo' ) ) );

	/* Solo imágenes de verdad, sea cual sea el nombre que traigan. */
	$info  = @getimagesize( $_FILES['imagen']['tmp_name'] );
	$exts  = array( 'image/webp' => 'webp', 'image/jpeg' => 'jpg', 'image/png' => 'png' );
	if ( ! $info || empty( $exts[ $info['mime'] ] ) ) wp_send_json_error( array( 'msg' => __( 'El archivo no es una imagen WebP, JPG o PNG.', 'tidy-seo' ) ) );

	$alt    = sanitize_text_field( wp_unslash( $_POST['alt'] ?? '' ) );
	$nombre = sanitize_title( wp_unslash( $_POST['nombre'] ?? '' ) ) ?: 'imagen-blog';
	$_FILES['imagen']['name'] = substr( $nombre, 0, 80 ) . '.' . $exts[ $info['mime'] ];

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload( 'imagen', $post_id, array( 'post_title' => $alt ?: $nombre ) );
	if ( is_wp_error( $id ) ) wp_send_json_error( array( 'msg' => $id->get_error_message() ) );
	if ( $alt !== '' ) update_post_meta( $id, '_wp_attachment_image_alt', $alt );

	$res = array( 'id' => $id, 'url' => wp_get_attachment_url( $id ), 'editar' => get_edit_post_link( $id, 'raw' ) );
	if ( $post_id ) {
		seos_bimg_guardar_post( $post_id, wp_unslash( $_POST['plantilla'] ?? '' ), wp_unslash( $_POST['valores'] ?? '' ) );
		if ( ! empty( $_POST['destacar'] ) ) {
			set_post_thumbnail( $post_id, $id );
			$res['caja'] = _wp_post_thumbnail_html( $id, $post_id );
		}
	}
	wp_send_json_success( $res );
} );

/* Plantilla y textos elegidos en un post. */
function seos_bimg_guardar_post( $post_id, $plantilla, $valores ) {
	$plantilla = sanitize_key( $plantilla );
	$valores   = is_array( $valores ) ? $valores : json_decode( (string) $valores, true );
	$limpios   = array();
	foreach ( (array) $valores as $k => $v ) $limpios[ sanitize_key( $k ) ] = sanitize_textarea_field( (string) $v );
	if ( $plantilla === '' && ! $limpios ) {
		delete_post_meta( $post_id, '_seos_bimg' );
		return;
	}
	update_post_meta( $post_id, '_seos_bimg', array( 'plantilla' => $plantilla, 'valores' => $limpios ) );
}

/* Importar una plantilla (.json exportado desde otra web). */
add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_bimg_importar_nonce'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_key( $_POST['seos_bimg_importar_nonce'] ), 'seos_bimg_importar' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) return;
	$base = admin_url( 'admin.php?page=seo-suite-blog-image' );
	$f    = $_FILES['plantilla'] ?? null;
	if ( ! $f || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] > 20 * MB_IN_BYTES ) {
		wp_safe_redirect( add_query_arg( 'importada', 'error', $base ) );
		exit;
	}
	$r = seos_bimg_importar( json_decode( (string) file_get_contents( $f['tmp_name'] ), true ) );
	wp_safe_redirect( is_wp_error( $r ) ? add_query_arg( 'importada', 'error', $base ) : add_query_arg( array( 'editar' => $r['id'], 'importada' => 1 ), $base ) );
	exit;
} );

/* Borrar, duplicar o exportar una plantilla (enlaces de la lista, con nonce). */
add_action( 'admin_init', function () {
	if ( ( $_GET['page'] ?? '' ) !== 'seo-suite-blog-image' || empty( $_GET['accion'] ) ) return;
	$id = sanitize_key( wp_unslash( $_GET['id'] ?? '' ) );
	if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'seos_bimg_' . $id ) ) return;
	if ( $_GET['accion'] === 'exportar' ) {
		$paquete = seos_bimg_exportar( $id );
		if ( $paquete ) {
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="plantilla-' . sanitize_file_name( sanitize_title( $paquete['plantilla']['nombre'] ) ) . '.json"' );
			echo wp_json_encode( $paquete, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			exit;
		}
	}
	$todas = seos_bimg_plantillas();
	if ( isset( $todas[ $id ] ) ) {
		if ( $_GET['accion'] === 'borrar' ) {
			unset( $todas[ $id ] );
		} elseif ( $_GET['accion'] === 'duplicar' ) {
			$copia           = $todas[ $id ];
			$copia['id']     = 'p' . strtolower( wp_generate_password( 8, false ) );
			$copia['nombre'] = sprintf( __( '%s (copia)', 'tidy-seo' ), $copia['nombre'] );
			$todas[ $copia['id'] ] = $copia;
		}
		seos_bimg_guardar_plantillas( $todas );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-blog-image' ) );
	exit;
} );

/* ── Caja en el editor de posts ────────────────────────────── */

add_action( 'add_meta_boxes', function () {
	foreach ( seos_bimg_tipos() as $pt ) {
		add_meta_box( 'seos-bimg', __( 'Imagen del blog', 'tidy-seo' ), 'seos_bimg_metabox', $pt, 'normal', 'default' );
	}
} );

function seos_bimg_metabox( $post ) {
	wp_nonce_field( 'seos_bimg_post', 'seos_bimg_post_nonce' );
	if ( ! seos_bimg_plantillas() ) {
		echo '<p>' . esc_html__( 'Todavía no hay plantillas.', 'tidy-seo' ) . ' ';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-blog-image&editar=nueva' ) ) . '">' . esc_html__( 'Crear la primera', 'tidy-seo' ) . '</a>';
		}
		echo '</p>';
		return;
	}
	?>
	<div class="seos-bimg-caja" data-seos-bimg-caja>
		<div class="seos-bimg-caja-campos">
			<p>
				<label for="seos-bimg-plantilla"><strong><?php esc_html_e( 'Plantilla', 'tidy-seo' ); ?></strong></label><br>
				<select id="seos-bimg-plantilla" name="seos_bimg_plantilla" data-seos-bimg-sel></select>
			</p>
			<div data-seos-bimg-textos></div>
			<input type="hidden" name="seos_bimg_valores" data-seos-bimg-valores>
			<p class="description"><?php esc_html_e( 'Un salto de línea fuerza el corte; lo que va entre *asteriscos* sale resaltado.', 'tidy-seo' ); ?></p>
			<p class="seos-bimg-acciones">
				<button type="button" class="button button-primary" data-seos-bimg-generar="1"><?php esc_html_e( 'Generar y poner como destacada', 'tidy-seo' ); ?></button>
				<button type="button" class="button" data-seos-bimg-generar="0"><?php esc_html_e( 'Solo guardar en Medios', 'tidy-seo' ); ?></button>
			</p>
			<p class="seos-bimg-estado" data-seos-bimg-estado aria-live="polite"></p>
		</div>
		<div class="seos-bimg-caja-vista"><canvas data-seos-bimg-canvas></canvas></div>
	</div>
	<?php
}

add_action( 'save_post', function ( $post_id ) {
	if ( empty( $_POST['seos_bimg_post_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_bimg_post_nonce'] ), 'seos_bimg_post' ) ) return;
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) return;
	seos_bimg_guardar_post( $post_id, wp_unslash( $_POST['seos_bimg_plantilla'] ?? '' ), wp_unslash( $_POST['seos_bimg_valores'] ?? '' ) );
} );

/* ── Pantalla ──────────────────────────────────────────────── */

function seos_bimg_page() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'No autorizado', 'tidy-seo' ) );
	$base = admin_url( 'admin.php?page=seo-suite-blog-image' );
	if ( ! empty( $_GET['editar'] ) ) {
		seos_bimg_page_editor( $base );
		return;
	}
	$plantillas = seos_bimg_plantillas();
	$tab        = ( $_GET['tab'] ?? '' ) === 'recursos' ? 'recursos' : 'plantillas';
	?>
	<div class="wrap seos-wrap seos-bimg-wrap">
		<h1 class="seos-h1"><?php esc_html_e( 'Imagen del blog', 'tidy-seo' ); ?>
			<a href="<?php echo esc_url( $base . '&editar=nueva' ); ?>" class="page-title-action"><?php esc_html_e( 'Nueva plantilla', 'tidy-seo' ); ?></a></h1>
		<p class="seos-lede"><?php esc_html_e( 'Sube el diseño sin texto (SVG, PNG, JPG o WebP), coloca encima textos e imágenes y en cada post solo cambias lo que dicen y qué imagen llevan. Se genera al momento, se guarda en Medios y puede quedar como imagen destacada.', 'tidy-seo' ); ?></p>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $base ); ?>" class="nav-tab <?php echo $tab === 'plantillas' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Plantillas', 'tidy-seo' ); ?></a>
			<a href="<?php echo esc_url( $base . '&tab=recursos' ); ?>" class="nav-tab <?php echo $tab === 'recursos' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( sprintf( __( 'Recursos (%d)', 'tidy-seo' ), count( seos_bimg_recursos() ) ) ); ?></a>
		</nav>
		<?php if ( isset( $_GET['importada'] ) && $_GET['importada'] === 'error' ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'No se ha podido importar: el archivo no es una plantilla de SEO Suite.', 'tidy-seo' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $tab === 'plantillas' ) : ?>
			<form method="post" enctype="multipart/form-data" class="seos-bimg-importar">
				<?php wp_nonce_field( 'seos_bimg_importar', 'seos_bimg_importar_nonce' ); ?>
				<label for="seos-bimg-importar"><?php esc_html_e( 'Importar plantilla (.json exportado de otra web):', 'tidy-seo' ); ?></label>
				<input type="file" id="seos-bimg-importar" name="plantilla" accept=".json,application/json" required>
				<button type="submit" class="button"><?php esc_html_e( 'Importar', 'tidy-seo' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( $tab === 'recursos' ) : seos_bimg_tab_recursos(); ?>
		<?php elseif ( ! $plantillas ) : ?>
			<div class="seos-panel"><p><?php esc_html_e( 'Todavía no hay plantillas.', 'tidy-seo' ); ?> <a href="<?php echo esc_url( $base . '&editar=nueva' ); ?>"><?php esc_html_e( 'Crea la primera', 'tidy-seo' ); ?></a>.</p></div>
		<?php else : ?>
			<div class="seos-bimg-lista">
				<?php foreach ( $plantillas as $p ) :
					$n = wp_create_nonce( 'seos_bimg_' . $p['id'] ); ?>
					<div class="seos-bimg-tarjeta">
						<a href="<?php echo esc_url( $base . '&editar=' . $p['id'] ); ?>" class="seos-bimg-mini"><canvas data-seos-bimg-mini="<?php echo esc_attr( $p['id'] ); ?>"></canvas></a>
						<div class="seos-bimg-tarjeta-pie">
							<strong><?php echo esc_html( $p['nombre'] ); ?></strong>
							<span class="seos-bimg-medida"><?php echo esc_html( $p['ancho'] . ' × ' . $p['alto'] . ' · ' . sprintf( _n( '%d capa', '%d capas', count( $p['capas'] ), 'tidy-seo' ), count( $p['capas'] ) ) ); ?></span>
							<span class="seos-bimg-tarjeta-acc">
								<a href="<?php echo esc_url( $base . '&editar=' . $p['id'] ); ?>"><?php esc_html_e( 'Editar', 'tidy-seo' ); ?></a> ·
								<a href="<?php echo esc_url( $base . '&accion=duplicar&id=' . $p['id'] . '&_wpnonce=' . $n ); ?>"><?php esc_html_e( 'Duplicar', 'tidy-seo' ); ?></a> ·
								<a href="<?php echo esc_url( $base . '&accion=exportar&id=' . $p['id'] . '&_wpnonce=' . $n ); ?>"><?php esc_html_e( 'Exportar', 'tidy-seo' ); ?></a> ·
								<a href="<?php echo esc_url( $base . '&accion=borrar&id=' . $p['id'] . '&_wpnonce=' . $n ); ?>" class="seos-mal" onclick="return confirm('<?php echo esc_js( __( '¿Borrar esta plantilla? Las imágenes ya generadas no se tocan.', 'tidy-seo' ) ); ?>');"><?php esc_html_e( 'Borrar', 'tidy-seo' ); ?></a>
							</span>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/* Pestaña «Recursos»: subir varios a la vez, renombrarlos y quitarlos. */
function seos_bimg_tab_recursos() {
	?>
	<div class="seos-panel seos-bimg-subir-recursos">
		<p><?php esc_html_e( 'Ilustraciones, logos, iconos o capas enteras para poner encima del fondo. SVG o PNG con transparencia, JPG o WebP. Puedes subir varios a la vez; los SVG se limpian al subirlos.', 'tidy-seo' ); ?></p>
		<label class="button button-primary" for="seos-bimg-recursos-subir"><?php esc_html_e( 'Subir recursos', 'tidy-seo' ); ?></label>
		<input type="file" id="seos-bimg-recursos-subir" multiple accept=".svg,image/svg+xml,image/png,image/jpeg,image/webp,image/gif" class="screen-reader-text" data-seos-bimg-recursos-subir>
		<span class="seos-bimg-estado" data-seos-bimg-estado aria-live="polite"></span>
	</div>
	<div class="seos-bimg-recursos" data-seos-bimg-recursos></div>
	<?php
}

function seos_bimg_page_editor( $base ) {
	$familias = wp_list_pluck( seos_bimg_fuentes(), 'familia' );
	$familias = array_unique( array_merge( $familias, array( 'Arial', 'Georgia', 'Verdana', 'Trebuchet MS', 'Times New Roman' ) ) );
	$seg = function ( $clave, $opciones ) {
		echo '<div class="sbe-seg" role="radiogroup">';
		foreach ( $opciones as $valor => $o ) {
			echo '<label title="' . esc_attr( $o[1] ) . '"><input type="radio" name="sbe-' . esc_attr( $clave ) . '" value="' . esc_attr( $valor ) . '" data-c="' . esc_attr( $clave ) . '">';
			echo strpos( $o[0], 'dashicons' ) === 0 ? '<span class="dashicons ' . esc_attr( $o[0] ) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $o[1] ) . '</span>' : '<span>' . esc_html( $o[0] ) . '</span>';
			echo '</label>';
		}
		echo '</div>';
	};
	$campo = function ( $prefijo, $clave, $attrs = '', $titulo = '' ) {
		echo '<label class="sbe-campo" title="' . esc_attr( $titulo ) . '"><span>' . esc_html( $prefijo ) . '</span><input type="number" data-c="' . esc_attr( $clave ) . '" ' . $attrs . '></label>';
	};
	$color = function ( $attr ) {
		echo '<label class="sbe-color"><input type="color" ' . $attr . '><output></output></label>';
	};
	$interruptor = function ( $attr, $texto ) {
		echo '<label class="sbe-interruptor"><input type="checkbox" ' . $attr . '><span class="sbe-interruptor-pista" aria-hidden="true"></span><span>' . esc_html( $texto ) . '</span></label>';
	};
	?>
	<div class="seos-bimg-app" data-seos-bimg-editor>

		<header class="sbe-barra">
			<a class="sbe-volver" href="<?php echo esc_url( $base ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'Plantillas', 'tidy-seo' ); ?></a>
			<input type="text" class="sbe-nombre" data-p="nombre" aria-label="<?php esc_attr_e( 'Nombre de la plantilla', 'tidy-seo' ); ?>" placeholder="<?php esc_attr_e( 'Plantilla sin nombre', 'tidy-seo' ); ?>">
			<span class="sbe-medida" data-sbe-medida></span>
			<div class="sbe-barra-acc">
				<span class="sbe-estado" data-seos-bimg-estado aria-live="polite"></span>
				<button type="button" class="sbe-btn" data-seos-bimg-probar><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Descargar prueba', 'tidy-seo' ); ?></button>
				<button type="button" class="sbe-btn sbe-btn--principal" data-seos-bimg-guardar><?php esc_html_e( 'Guardar', 'tidy-seo' ); ?></button>
			</div>
		</header>

		<aside class="sbe-capas" aria-label="<?php esc_attr_e( 'Capas', 'tidy-seo' ); ?>">
			<div class="sbe-capas-cab">
				<h2><?php esc_html_e( 'Capas', 'tidy-seo' ); ?></h2>
				<div class="sbe-anadir">
					<button type="button" class="sbe-btn sbe-btn--peq" data-seos-bimg-nueva-capa="texto"><span class="dashicons dashicons-editor-textcolor" aria-hidden="true"></span><?php esc_html_e( 'Texto', 'tidy-seo' ); ?></button>
					<button type="button" class="sbe-btn sbe-btn--peq" data-seos-bimg-nueva-capa="imagen"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php esc_html_e( 'Imagen', 'tidy-seo' ); ?></button>
				</div>
			</div>
			<ol class="sbe-lista" data-seos-bimg-lista-capas></ol>
			<p class="sbe-nota"><?php esc_html_e( 'Arriba, lo que queda delante.', 'tidy-seo' ); ?></p>
		</aside>

		<main class="sbe-mesa" data-sbe-mesa>
			<div class="seos-bimg-lienzo" data-seos-bimg-lienzo>
				<canvas data-seos-bimg-canvas></canvas>
				<div class="seos-bimg-capas-ui" data-seos-bimg-ui></div>
			</div>
			<div class="sbe-mesa-pie">
				<span class="sbe-zoom" data-sbe-zoom></span>
				<span><?php esc_html_e( 'Arrastra para mover. El tirador cambia el ancho. Flechas para afinar (Mayús: de 10 en 10). Esc suelta la capa.', 'tidy-seo' ); ?></span>
			</div>
		</main>

		<aside class="sbe-inspector" aria-label="<?php esc_attr_e( 'Propiedades', 'tidy-seo' ); ?>">

			<!-- Sin capa elegida: la plantilla -->
			<div data-seos-bimg-plantilla-panel>
				<section class="sbe-grupo">
					<h3><?php esc_html_e( 'Lienzo', 'tidy-seo' ); ?></h3>
					<div class="sbe-fila sbe-fila--2">
						<label class="sbe-campo"><span>W</span><input type="number" min="100" max="4000" data-p="ancho" aria-label="<?php esc_attr_e( 'Ancho en píxeles', 'tidy-seo' ); ?>"></label>
						<label class="sbe-campo"><span>H</span><input type="number" min="100" max="4000" data-p="alto" aria-label="<?php esc_attr_e( 'Alto en píxeles', 'tidy-seo' ); ?>"></label>
					</div>
					<div class="sbe-chips">
						<?php foreach ( array( '1200×630' => 'Open Graph', '1200×612' => __( 'Blog', 'tidy-seo' ), '1200×675' => '16:9', '1080×1080' => '1:1' ) as $m => $txt ) : ?>
							<button type="button" data-medida="<?php echo esc_attr( $m ); ?>"><?php echo esc_html( $txt ); ?><small><?php echo esc_html( str_replace( '×', ' × ', $m ) ); ?></small></button>
						<?php endforeach; ?>
					</div>
					<div class="sbe-etq"><?php esc_html_e( 'Se guarda como', 'tidy-seo' ); ?></div>
					<div class="sbe-seg" role="radiogroup">
						<?php foreach ( array( 'webp' => 'WebP', 'jpeg' => 'JPG', 'png' => 'PNG' ) as $v => $t ) : ?>
							<label><input type="radio" name="sbe-formato" value="<?php echo esc_attr( $v ); ?>" data-p-radio="formato"><span><?php echo esc_html( $t ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</section>
				<section class="sbe-grupo">
					<h3><?php esc_html_e( 'Fondo', 'tidy-seo' ); ?></h3>
					<div class="sbe-fondo">
						<div class="sbe-fondo-mini" data-sbe-fondo-mini></div>
						<div class="sbe-fondo-info">
							<span class="sbe-fondo-nombre" data-seos-bimg-fondo-estado><?php esc_html_e( 'Sin imagen de fondo', 'tidy-seo' ); ?></span>
							<span class="sbe-fondo-acc">
								<label class="sbe-enlace" for="seos-bimg-fondo"><?php esc_html_e( 'Subir', 'tidy-seo' ); ?></label>
								<input type="file" id="seos-bimg-fondo" accept=".svg,image/svg+xml,image/png,image/jpeg,image/webp" class="screen-reader-text" data-seos-bimg-fondo>
								<button type="button" class="sbe-enlace sbe-enlace--peligro" data-seos-bimg-quitar-fondo hidden><?php esc_html_e( 'Quitar', 'tidy-seo' ); ?></button>
							</span>
						</div>
					</div>
					<p class="sbe-ayuda"><?php esc_html_e( 'SVG, PNG, JPG o WebP, sin textos. Cubre todo el lienzo.', 'tidy-seo' ); ?></p>
					<div class="sbe-fila sbe-fila--entre">
						<?php $interruptor( 'data-sbe-color-fondo-on', __( 'Color de fondo', 'tidy-seo' ) ); ?>
						<?php $color( 'data-seos-bimg-color-fondo' ); ?>
					</div>
				</section>
				<p class="sbe-vacio"><?php esc_html_e( 'Elige una capa en el lienzo o en la lista para cambiarla.', 'tidy-seo' ); ?></p>
			</div>

			<!-- Con capa elegida -->
			<div data-seos-bimg-props hidden>
				<div class="sbe-capa-cab">
					<span class="sbe-capa-tipo dashicons" data-sbe-capa-icono aria-hidden="true"></span>
					<input type="text" class="sbe-capa-nombre" data-c="nombre" aria-label="<?php esc_attr_e( 'Nombre de la capa', 'tidy-seo' ); ?>">
					<button type="button" class="sbe-icono sbe-icono--peligro" data-seos-bimg-borrar-capa title="<?php esc_attr_e( 'Quitar la capa', 'tidy-seo' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Quitar la capa', 'tidy-seo' ); ?></span></button>
				</div>

				<div data-solo="imagen">
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Imagen', 'tidy-seo' ); ?></h3>
						<select class="sbe-select" data-c="origen" aria-label="<?php esc_attr_e( 'De dónde sale la imagen', 'tidy-seo' ); ?>">
							<option value="manual"><?php esc_html_e( 'Se elige en cada post', 'tidy-seo' ); ?></option>
							<option value="fijo"><?php esc_html_e( 'Siempre la misma', 'tidy-seo' ); ?></option>
						</select>
						<div class="sbe-recurso">
							<img alt="" data-sbe-recurso-mini>
							<div>
								<div class="sbe-etq" data-etq-recurso><?php esc_html_e( 'Imagen', 'tidy-seo' ); ?></div>
								<select class="sbe-select" data-c="recurso"></select>
							</div>
						</div>
					</section>
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Posición y tamaño', 'tidy-seo' ); ?></h3>
						<div class="sbe-fila sbe-fila--2">
							<?php $campo( 'X', 'x' ); $campo( 'Y', 'y' ); $campo( 'W', 'ancho', 'min="10"' ); $campo( 'H', 'alto', 'min="10"' ); ?>
						</div>
						<div class="sbe-etq"><?php esc_html_e( 'Encaje', 'tidy-seo' ); ?></div>
						<?php $seg( 'ajuste', array( 'contain' => array( __( 'Entera', 'tidy-seo' ), __( 'Se ve entera dentro de la caja', 'tidy-seo' ) ), 'cover' => array( __( 'Llenar', 'tidy-seo' ), __( 'Llena la caja y recorta lo que sobra', 'tidy-seo' ) ), 'stretch' => array( __( 'Estirar', 'tidy-seo' ), __( 'Se estira hasta la caja', 'tidy-seo' ) ) ) ); ?>
					</section>
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Aspecto', 'tidy-seo' ); ?></h3>
						<div class="sbe-fila sbe-fila--entre">
							<?php $interruptor( 'data-sbe-placa-on', __( 'Placa detrás', 'tidy-seo' ) ); ?>
							<?php $color( 'data-placa-color' ); ?>
						</div>
						<div class="sbe-fila sbe-fila--2">
							<?php $campo( __( 'Margen', 'tidy-seo' ), 'relleno', 'min="0" max="300"', __( 'Margen entre la placa y la imagen', 'tidy-seo' ) ); ?>
							<?php $campo( __( 'Esquinas', 'tidy-seo' ), 'radio', 'min="0" max="500"' ); ?>
						</div>
						<div class="sbe-fila sbe-fila--entre">
							<label class="sbe-rango"><span><?php esc_html_e( 'Opacidad', 'tidy-seo' ); ?></span><input type="range" min="0" max="1" step="0.05" data-c="opacidad"><output data-sbe-opacidad></output></label>
						</div>
						<?php $interruptor( 'data-c="sombra"', __( 'Sombra', 'tidy-seo' ) ); ?>
					</section>
				</div>

				<div data-solo="texto">
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Contenido', 'tidy-seo' ); ?></h3>
						<select class="sbe-select" data-c="origen" aria-label="<?php esc_attr_e( 'De dónde sale el texto', 'tidy-seo' ); ?>">
							<option value="titulo"><?php esc_html_e( 'El título del post', 'tidy-seo' ); ?></option>
							<option value="manual"><?php esc_html_e( 'Se escribe en cada post', 'tidy-seo' ); ?></option>
							<option value="fijo"><?php esc_html_e( 'Texto fijo', 'tidy-seo' ); ?></option>
						</select>
						<label class="sbe-texto"><span class="sbe-etq" data-etq-texto><?php esc_html_e( 'Texto', 'tidy-seo' ); ?></span><textarea rows="2" data-c="texto"></textarea></label>
						<p class="sbe-ayuda"><?php esc_html_e( 'Intro fuerza el salto de línea. Entre *asteriscos*, en el color de resaltado.', 'tidy-seo' ); ?></p>
					</section>
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Tipografía', 'tidy-seo' ); ?></h3>
						<select class="sbe-select" data-c="familia" aria-label="<?php esc_attr_e( 'Tipografía', 'tidy-seo' ); ?>"><?php foreach ( $familias as $f ) echo '<option value="' . esc_attr( $f ) . '">' . esc_html( $f ) . '</option>'; ?></select>
						<div class="sbe-fila sbe-fila--2">
							<label class="sbe-campo sbe-campo--select"><span><?php esc_html_e( 'Peso', 'tidy-seo' ); ?></span><select data-c="peso"><?php foreach ( range( 100, 900, 100 ) as $w ) echo '<option value="' . $w . '">' . $w . '</option>'; ?></select></label>
							<?php $campo( __( 'Tamaño', 'tidy-seo' ), 'tam', 'min="6" max="400"' ); ?>
							<?php $campo( __( 'Mínimo', 'tidy-seo' ), 'tam_min', 'min="6" max="400"', __( 'Si no cabe en las líneas máximas, baja hasta este tamaño', 'tidy-seo' ) ); ?>
							<?php $campo( __( 'Líneas', 'tidy-seo' ), 'lineas_max', 'min="1" max="12"', __( 'Líneas máximas', 'tidy-seo' ) ); ?>
							<?php $campo( __( 'Interl.', 'tidy-seo' ), 'interlineado', 'min="0.7" max="3" step="0.05"', __( 'Interlineado', 'tidy-seo' ) ); ?>
							<?php $campo( __( 'Espac.', 'tidy-seo' ), 'espaciado', 'min="-10" max="40" step="0.5"', __( 'Espaciado entre letras, en píxeles', 'tidy-seo' ) ); ?>
						</div>
						<?php $seg( 'alin', array( 'left' => array( 'dashicons-editor-alignleft', __( 'Alinear a la izquierda', 'tidy-seo' ) ), 'center' => array( 'dashicons-editor-aligncenter', __( 'Centrar', 'tidy-seo' ) ), 'right' => array( 'dashicons-editor-alignright', __( 'Alinear a la derecha', 'tidy-seo' ) ) ) ); ?>
						<?php $interruptor( 'data-c="mayus"', __( 'En mayúsculas', 'tidy-seo' ) ); ?>
						<?php $interruptor( 'data-c="equilibrar"', __( 'Equilibrar las líneas', 'tidy-seo' ) ); ?>
					</section>
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Color', 'tidy-seo' ); ?></h3>
						<div class="sbe-fila sbe-fila--entre"><span><?php esc_html_e( 'Texto', 'tidy-seo' ); ?></span><?php $color( 'data-c="color"' ); ?></div>
						<div class="sbe-fila sbe-fila--entre"><span><?php esc_html_e( 'Resaltado', 'tidy-seo' ); ?></span><?php $color( 'data-c="color_resalt"' ); ?></div>
					</section>
					<section class="sbe-grupo">
						<h3><?php esc_html_e( 'Posición', 'tidy-seo' ); ?></h3>
						<div class="sbe-fila sbe-fila--2">
							<?php $campo( 'X', 'x' ); $campo( 'Y', 'y' ); ?>
						</div>
						<?php $campo( __( 'Ancho', 'tidy-seo' ), 'ancho', 'min="20"', __( 'Donde corta la línea', 'tidy-seo' ) ); ?>
						<div class="sbe-etq"><?php esc_html_e( 'La Y marca', 'tidy-seo' ); ?></div>
						<?php $seg( 'ancla', array( 'arriba' => array( __( 'Arriba', 'tidy-seo' ), __( 'El borde de arriba', 'tidy-seo' ) ), 'centro' => array( __( 'Centro', 'tidy-seo' ), __( 'El centro', 'tidy-seo' ) ), 'abajo' => array( __( 'Abajo', 'tidy-seo' ), __( 'El borde de abajo', 'tidy-seo' ) ) ) ); ?>
						<div class="sbe-etq"><?php esc_html_e( 'Va debajo de', 'tidy-seo' ); ?></div>
						<div class="sbe-fila sbe-fila--2">
							<select class="sbe-select" data-c="tras" aria-label="<?php esc_attr_e( 'Va debajo de', 'tidy-seo' ); ?>"></select>
							<?php $campo( __( 'Sep.', 'tidy-seo' ), 'separacion', 'min="0" max="400"', __( 'Separación con la capa de encima', 'tidy-seo' ) ); ?>
						</div>
					</section>
				</div>
			</div>
		</aside>
	</div>
	<?php
}
