<?php
/**
 * Schema · pantalla «Tidy SEO → Schema», caja del editor y AJAX.
 *
 * Las dos vistas comparten el mismo panel (assets/schema.js): se le da una
 * ruta y pinta sus bloques, con el editor de cada uno.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'seo-suite', __( 'Schema', 'tidy-seo' ), __( 'Schema', 'tidy-seo' ), 'manage_options', 'seo-suite-schema', 'seos_schema_page' );
}, 22 );

add_action( 'add_meta_boxes', function () {
	foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
		if ( $pt === 'attachment' ) continue;
		add_meta_box( 'seos-schema', __( 'Schema', 'tidy-seo' ), 'seos_schema_metabox', $pt, 'normal', 'default' );
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$en_pantalla = strpos( (string) $hook, 'seo-suite-schema' ) !== false;
	if ( ! $en_pantalla && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) return;

	$editor = wp_enqueue_code_editor( array( 'type' => 'application/json', 'codemirror' => array( 'lineWrapping' => true ) ) );
	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_style( 'seos-schema', SEOS_SCHEMA_URL . 'assets/schema.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-schema', SEOS_SCHEMA_URL . 'assets/schema.js', array(), SEOS_VERSION, true );
	wp_localize_script( 'seos-schema', 'seosSchema', array(
		'ajax'   => admin_url( 'admin-ajax.php' ),
		'nonce'  => wp_create_nonce( 'seos_schema' ),
		'editor' => $editor ? $editor : false,
		'page'   => admin_url( 'admin.php?page=seo-suite-schema' ),
		't'      => seos_schema_js_strings(),
	) );
} );

function seos_schema_js_strings() {
	return array(
		'cargando'     => __( 'Leyendo la página como la ve Google…', 'tidy-seo' ),
		'error'        => __( 'No se ha podido leer el schema', 'tidy-seo' ),
		'reintentar'   => __( 'Volver a escanear', 'tidy-seo' ),
		'ninguno'      => __( 'Esta página no tiene ningún bloque de schema.', 'tidy-seo' ),
		'plantilla'    => __( 'Plantilla', 'tidy-seo' ),
		'verPagina'    => __( 'Ver la página', 'tidy-seo' ),
		'google'       => __( 'Prueba de Google', 'tidy-seo' ),
		'validador'    => __( 'Validador de schema.org', 'tidy-seo' ),
		'enHead'       => __( 'en el <head>', 'tidy-seo' ),
		'enBody'       => __( 'en el cuerpo', 'tidy-seo' ),
		'fuente'       => __( 'Sale de', 'tidy-seo' ),
		'tema'         => __( 'Del tema', 'tidy-seo' ),
		'editado'      => __( 'Editado', 'tidy-seo' ),
		'desactivado'  => __( 'Desactivado', 'tidy-seo' ),
		'añadido'      => __( 'Añadido', 'tidy-seo' ),
		'huerfano'     => __( 'Sin bloque', 'tidy-seo' ),
		'huerfanoTxt'  => __( 'Guardaste un cambio para este bloque, pero la página ya no lo imprime. El cambio no se aplica.', 'tidy-seo' ),
		'desfasado'    => __( 'El tema ha cambiado este bloque desde que lo editaste. Se sigue sirviendo tu versión; revisa si quieres traer algo del original.', 'tidy-seo' ),
		'sinProblemas' => __( 'Sin problemas', 'tidy-seo' ),
		'editar'       => __( 'Editar', 'tidy-seo' ),
		'desactivar'   => __( 'Desactivar', 'tidy-seo' ),
		'reactivar'    => __( 'Volver a activar', 'tidy-seo' ),
		'restaurar'    => __( 'Volver al original', 'tidy-seo' ),
		'borrar'       => __( 'Borrar', 'tidy-seo' ),
		'olvidar'      => __( 'Olvidar el cambio', 'tidy-seo' ),
		'guardar'      => __( 'Guardar mi versión', 'tidy-seo' ),
		'añadir'       => __( 'Añadir bloque', 'tidy-seo' ),
		'guardarNuevo' => __( 'Añadir a la página', 'tidy-seo' ),
		'formatear'    => __( 'Formatear', 'tidy-seo' ),
		'cancelar'     => __( 'Cancelar', 'tidy-seo' ),
		'guardando'    => __( 'Guardando…', 'tidy-seo' ),
		'jsonOk'       => __( 'JSON válido', 'tidy-seo' ),
		'jsonMal'      => __( 'JSON no válido', 'tidy-seo' ),
		'verOriginal'  => __( 'Lo que imprime el tema', 'tidy-seo' ),
		'traerOriginal'=> __( 'Empezar desde el original', 'tidy-seo' ),
		'tuVersion'    => __( 'Tu versión (es la que se sirve)', 'tidy-seo' ),
		'editaAqui'    => __( 'Edita el JSON. Al guardar, la suite sirve tu versión en lugar de la del tema; el archivo del tema no se toca.', 'tidy-seo' ),
		'nuevoAqui'    => __( 'Escribe el bloque completo, con su @context. Se añade al final del <head>.', 'tidy-seo' ),
		'confirmaDes'  => __( '¿Quitar este bloque de la página? Podrás volver a activarlo.', 'tidy-seo' ),
		'confirmaRes'  => __( '¿Descartar tu versión y volver a servir la del tema?', 'tidy-seo' ),
		'confirmaBor'  => __( '¿Borrar este bloque añadido?', 'tidy-seo' ),
		'avisosPagina' => __( 'En la página', 'tidy-seo' ),
		'errores'      => __( 'errores', 'tidy-seo' ),
		'avisos'       => __( 'avisos', 'tidy-seo' ),
		'sinEscanear'  => __( 'sin escanear', 'tidy-seo' ),
		'escaneando'   => __( 'Escaneando', 'tidy-seo' ),
		'escanearTodo' => __( 'Escanear todas', 'tidy-seo' ),
		'hecho'        => __( 'Hecho', 'tidy-seo' ),
		'revisar'      => __( 'Revisar', 'tidy-seo' ),
		'ahora'        => __( 'ahora', 'tidy-seo' ),
		'abrirPanel'   => __( 'Abrir en la pantalla de Schema', 'tidy-seo' ),
		'guardado'     => __( 'Guardado. Ya se sirve en la página.', 'tidy-seo' ),
		'enPaginas'    => __( 'Global · en %d páginas', 'tidy-seo' ),
		'soloPagina'   => __( 'De esta página', 'tidy-seo' ),
		'alcance'      => __( 'Aplicar el cambio en:', 'tidy-seo' ),
		'aquiSolo'     => __( 'solo esta página', 'tidy-seo' ),
		'enTodas'      => __( 'todas las páginas donde sale este bloque (%d)', 'tidy-seo' ),
		'editado-global'     => __( 'Editado en todas', 'tidy-seo' ),
		'desactivado-global' => __( 'Desactivado en todas', 'tidy-seo' ),
		'global'       => __( 'Global del plugin', 'tidy-seo' ),
		'globalTxt'    => __( 'Lo añade el plugin a: %s. Se edita en la pestaña «Globales».', 'tidy-seo' ),
		'irGlobales'   => __( 'Ir a Globales', 'tidy-seo' ),
		'editadoTodasTxt' => __( 'Este cambio vale para todas las páginas que imprimen este bloque.', 'tidy-seo' ),
		'desactivarAqui'  => __( 'Desactivar aquí', 'tidy-seo' ),
		'desactivarTodas' => __( 'Desactivar en todas', 'tidy-seo' ),
		'confirmaDesTodas'=> __( '¿Quitar este bloque de TODAS las páginas donde sale? Podrás volver a activarlo.', 'tidy-seo' ),
		'restaurarTodas'  => __( 'Volver al original en todas', 'tidy-seo' ),
		'confirmaResTodas'=> __( '¿Descartar el cambio y volver a servir el bloque del tema en todas las páginas?', 'tidy-seo' ),
		'reactivarTodas'  => __( 'Volver a activar en todas', 'tidy-seo' ),
		'nuevoGlobal'     => __( 'Escribe el bloque completo, con su @context. Puedes usar las variables de arriba.', 'tidy-seo' ),
		'dondeSale'       => __( 'Dónde sale:', 'tidy-seo' ),
		'confirmaBorGlobal' => __( '¿Borrar este schema global? Dejará de salir en todas las páginas.', 'tidy-seo' ),
	);
}

/* ── AJAX ──────────────────────────────────────────────────── */

/* La ruta pedida, si quien la pide puede tocarla. Si no, corta. Solo se
 * aceptan rutas o URLs de esta misma web. */
function seos_schema_ajax_path() {
	check_ajax_referer( 'seos_schema', 'nonce' );
	$url = trim( (string) wp_unslash( $_POST['url'] ?? '' ) );
	if ( preg_match( '#^https?://#i', $url ) && strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		wp_send_json_error( array( 'msg' => __( 'Solo se pueden revisar URLs de esta web.', 'tidy-seo' ) ) );
	}
	$path = seos_schema_path( $url );
	if ( current_user_can( 'manage_options' ) ) return $path;
	$post_id = (int) ( $_POST['post_id'] ?? 0 );
	if ( $post_id && current_user_can( 'edit_post', $post_id ) && seos_schema_path( (string) get_permalink( $post_id ) ) === $path ) return $path;
	wp_send_json_error( array( 'msg' => __( 'No tienes permiso para revisar esta página.', 'tidy-seo' ) ), 403 );
}

function seos_schema_send_scan( $path, $extra = array() ) {
	$r = seos_schema_scan( $path );
	if ( is_wp_error( $r ) ) wp_send_json_error( array( 'msg' => $r->get_error_message() ) );
	$all          = (array) get_option( 'seos_schema_scans', array() );
	$r['resumen'] = $all[ $path ] ?? null;
	wp_send_json_success( $r + $extra );
}

add_action( 'wp_ajax_seos_schema_scan', function () {
	seos_schema_send_scan( seos_schema_ajax_path() );
} );

add_action( 'wp_ajax_seos_schema_save', function () {
	$path = seos_schema_ajax_path();
	$key  = sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) );
	$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$json = trim( (string) wp_unslash( $_POST['json'] ?? '' ) );
	$hash = preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_POST['hash'] ?? '' ) );

	if ( in_array( $do, array( 'replace', 'add' ), true ) ) {
		$d = json_decode( $json, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $d ) ) {
			wp_send_json_error( array( 'msg' => sprintf( __( 'El JSON no es válido (%s). No se ha guardado nada.', 'tidy-seo' ), json_last_error_msg() ) ) );
		}
	}
	$es_nuevo = strpos( $key, 'add:' ) === 0;

	/* Alcance «todas las páginas»: el cambio va contra la huella del bloque
	 * y vale en toda la web. Solo para quien administra la web. */
	if ( ! empty( $_POST['global'] ) && in_array( $do, array( 'replace', 'remove', 'reset' ), true ) ) {
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'msg' => __( 'Solo un administrador puede cambiar un bloque en toda la web.', 'tidy-seo' ) ), 403 );
		if ( strlen( $hash ) !== 32 ) wp_send_json_error( array( 'msg' => 'hash' ) );
		$gkey = 'hash:' . $hash;
		if ( $do === 'reset' ) seos_schema_delete_edit( SEOS_SCHEMA_GLOBAL, $gkey );
		else seos_schema_save_edit( SEOS_SCHEMA_GLOBAL, $gkey, $do, $do === 'replace' ? $json : '', $hash );
		/* Si esta página tenía su propio cambio del mismo bloque, lo global
		 * no se vería aquí: se quita para que mande lo global. */
		if ( $do !== 'reset' && $key !== '' && ! $es_nuevo ) seos_schema_delete_edit( $path, $key );
		seos_schema_purge( SEOS_SCHEMA_GLOBAL ); // un cambio global se ve en toda la web
		seos_schema_send_scan( $path, array( 'saved' => $gkey ) );
	}

	switch ( $do ) {
		case 'replace':
			if ( $key === '' || $es_nuevo ) wp_send_json_error( array( 'msg' => 'key' ) );
			seos_schema_save_edit( $path, $key, 'replace', $json, $hash );
			break;
		case 'remove':
			if ( $es_nuevo ) seos_schema_delete_edit( $path, $key );
			else             seos_schema_save_edit( $path, $key, 'remove', '', $hash );
			break;
		case 'reset':
			seos_schema_delete_edit( $path, $key );
			break;
		case 'add':
			if ( ! $es_nuevo ) $key = 'add:' . strtolower( wp_generate_password( 8, false, false ) );
			seos_schema_save_edit( $path, $key, 'add', $json, '' );
			break;
		default:
			wp_send_json_error( array( 'msg' => 'do' ) );
	}
	seos_schema_purge( $path );
	seos_schema_send_scan( $path, array( 'saved' => $key ) );
} );

/* ── Pantalla ──────────────────────────────────────────────── */

/* Las rutas de la web: las del sitemap (con las del tema), más las que ya
 * tienen cambios o se revisaron a mano. */
function seos_schema_site_paths() {
	$urls = array( home_url( '/' ) );
	if ( function_exists( 'seos_sitemap_parts' ) ) {
		foreach ( seos_sitemap_parts() as $entries ) {
			foreach ( (array) $entries as $e ) {
				$loc = is_array( $e ) ? ( $e['loc'] ?? ( $e[0] ?? '' ) ) : '';
				if ( $loc ) $urls[] = $loc;
			}
		}
	} else {
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids' ) ) as $id ) {
			$urls[] = get_permalink( $id );
		}
	}
	$paths = array();
	foreach ( $urls as $u ) $paths[ seos_schema_path( $u ) ] = 1;

	global $wpdb;
	foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT path FROM ' . seos_schema_table() ) as $p ) $paths[ $p ] = 1;
	foreach ( array_keys( (array) get_option( 'seos_schema_scans', array() ) ) as $p ) $paths[ $p ] = 1;
	return array_keys( $paths );
}

function seos_schema_page() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'No autorizado', 'tidy-seo' ) );
	$sel   = isset( $_GET['url'] ) ? seos_schema_path( (string) wp_unslash( $_GET['url'] ) ) : '';
	$scans = (array) get_option( 'seos_schema_scans', array() );
	?>
	<div class="wrap seos-wrap seos-schema-wrap">
		<h1 class="seos-h1"><?php esc_html_e( 'Schema', 'tidy-seo' ); ?></h1>
		<p class="seos-lede"><?php esc_html_e( 'Lee cada página como la ve Google y enseña sus bloques JSON-LD, los imprima el tema o un plugin. Lo que edites aquí sustituye al bloque del tema al servir la página: el archivo del tema no se toca, y siempre puedes volver al original.', 'tidy-seo' ); ?></p>

		<?php $tab = ( $_GET['tab'] ?? '' ) === 'globales' ? 'globales' : 'paginas'; ?>
		<nav class="nav-tab-wrapper seos-schema-tabs">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-schema' ) ); ?>" class="nav-tab <?php echo $tab === 'paginas' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Por página', 'tidy-seo' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-schema&tab=globales' ) ); ?>" class="nav-tab <?php echo $tab === 'globales' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Globales', 'tidy-seo' ); ?></a>
		</nav>
		<?php if ( $tab === 'globales' ) { seos_schema_globales_page(); echo '</div>'; return; } ?>

		<form method="get" class="seos-schema-buscar">
			<input type="hidden" name="page" value="seo-suite-schema">
			<label class="screen-reader-text" for="seos-schema-url"><?php esc_html_e( 'URL o ruta', 'tidy-seo' ); ?></label>
			<input type="text" id="seos-schema-url" name="url" class="regular-text" value="<?php echo esc_attr( $sel ); ?>" placeholder="<?php esc_attr_e( '/ruta/ o URL de esta web', 'tidy-seo' ); ?>">
			<button class="button button-primary"><?php esc_html_e( 'Revisar', 'tidy-seo' ); ?></button>
			<?php if ( $sel !== '' ) : ?>
				<a class="seos-schema-volver" href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-schema' ) ); ?>">&larr; <?php esc_html_e( 'Todas las URLs', 'tidy-seo' ); ?></a>
			<?php endif; ?>
		</form>

		<?php if ( $sel !== '' ) : ?>
			<div class="seos-schema-app" data-url="<?php echo esc_attr( $sel ); ?>"></div>
		<?php else :
			$paths  = seos_schema_site_paths();
			$con    = 0;
			global $wpdb;
			$edits  = array();
			foreach ( (array) $wpdb->get_results( 'SELECT path, COUNT(*) n FROM ' . seos_schema_table() . ' GROUP BY path' ) as $r ) $edits[ $r->path ] = (int) $r->n;
			?>
			<div class="seos-schema-barra">
				<button type="button" class="button" data-seos-scan-all><?php esc_html_e( 'Escanear todas', 'tidy-seo' ); ?></button>
				<span class="seos-schema-progreso" aria-live="polite"></span>
				<input type="search" class="seos-schema-filtro" placeholder="<?php esc_attr_e( 'Filtrar por ruta o tipo…', 'tidy-seo' ); ?>" aria-label="<?php esc_attr_e( 'Filtrar', 'tidy-seo' ); ?>">
				<span class="seos-schema-cuenta"><?php echo esc_html( sprintf( _n( '%d URL', '%d URLs', count( $paths ), 'tidy-seo' ), count( $paths ) ) ); ?><?php if ( $edits ) echo ' · ' . esc_html( sprintf( _n( '%d con cambios tuyos', '%d con cambios tuyos', count( $edits ), 'tidy-seo' ), count( $edits ) ) ); ?></span>
			</div>
			<table class="widefat striped seos-schema-tabla">
				<thead><tr>
					<th><?php esc_html_e( 'URL', 'tidy-seo' ); ?></th>
					<th><?php esc_html_e( 'Bloques', 'tidy-seo' ); ?></th>
					<th><?php esc_html_e( 'Problemas', 'tidy-seo' ); ?></th>
					<th class="num"><?php esc_html_e( 'Cambios tuyos', 'tidy-seo' ); ?></th>
					<th><?php esc_html_e( 'Escaneada', 'tidy-seo' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $paths as $p ) :
					$s = isset( $scans[ $p ]['t'] ) ? $scans[ $p ] : null; // solo huellas (de la auditoría) = sin escanear aquí
					$link = admin_url( 'admin.php?page=seo-suite-schema&url=' . rawurlencode( $p ) );
					?>
					<tr data-path="<?php echo esc_attr( $p ); ?>">
						<td class="seos-schema-ruta"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $p ); ?></a></td>
						<td data-col="types"><?php if ( $s ) foreach ( $s['types'] as $t ) echo '<span class="seos-schema-chip">' . esc_html( $t ) . '</span> '; else echo '<span class="seos-schema-gris">' . esc_html__( 'sin escanear', 'tidy-seo' ) . '</span>'; ?></td>
						<td data-col="issues"><?php echo $s ? seos_schema_issues_cell( $s ) : '<span class="seos-schema-gris">—</span>'; // phpcs:ignore ?></td>
						<td class="num" data-col="edits"><?php echo ! empty( $edits[ $p ] ) ? (int) $edits[ $p ] : '<span class="seos-schema-gris">—</span>'; ?></td>
						<td data-col="when"><?php echo $s ? esc_html( sprintf( __( 'hace %s', 'tidy-seo' ), human_time_diff( $s['t'] ) ) ) : '<span class="seos-schema-gris">—</span>'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/* Pestaña «Globales». */
function seos_schema_globales_page() {
	$adds    = seos_schema_global_adds();
	$edits   = seos_schema_global_edits();
	$idx     = seos_schema_global_index();
	$scopes  = seos_schema_scopes();
	$prueba  = array_fill_keys( array_keys( seos_schema_var_names() ), 'x' );
	?>
	<h2><?php esc_html_e( 'Schemas globales de la web', 'tidy-seo' ); ?></h2>
	<p class="seos-lede"><?php esc_html_e( 'Bloques JSON-LD que el plugin añade él solo, sin tocar el tema: a todas las páginas, solo a la portada o a un tipo de contenido. Para lo que cambia en cada página, usa las variables.', 'tidy-seo' ); ?></p>
	<p class="seos-schema-vars"><?php esc_html_e( 'Variables:', 'tidy-seo' ); ?>
		<?php foreach ( seos_schema_var_names() as $v => $txt ) echo ' <code title="' . esc_attr( $txt ) . '">' . esc_html( $v ) . '</code>'; ?>
		<span class="seos-schema-gris"><?php esc_html_e( '(pasa el ratón por encima para ver qué es cada una)', 'tidy-seo' ); ?></span></p>

	<div class="seos-schema-globales" data-seos-globales>
		<?php if ( ! $adds ) : ?><p class="seos-schema-gris"><?php esc_html_e( 'Todavía no hay ninguno.', 'tidy-seo' ); ?></p><?php endif; ?>
		<?php foreach ( $adds as $key => $e ) :
			$d = json_decode( seos_schema_fill_vars( (string) $e['json'], $prueba ), true ); ?>
			<div class="seos-schema-bloque is-global" data-seos-global data-key="<?php echo esc_attr( $key ); ?>" data-scope="<?php echo esc_attr( $e['scope'] ?: 'all' ); ?>">
				<div class="seos-schema-bloque-cab">
					<div class="seos-schema-tipos"><?php foreach ( seos_schema_types( is_array( $d ) ? $d : null ) as $t ) echo '<span class="seos-schema-chip">' . esc_html( $t ) . '</span> '; ?></div>
					<span class="seos-schema-estado is-global"><?php echo esc_html( $scopes[ $e['scope'] ] ?? $e['scope'] ); ?></span>
				</div>
				<textarea hidden data-seos-global-json><?php echo esc_textarea( $e['json'] ); ?></textarea>
				<div class="seos-schema-acciones">
					<button type="button" class="button button-primary" data-seos-global-editar><?php esc_html_e( 'Editar', 'tidy-seo' ); ?></button>
					<button type="button" class="button" data-seos-global-borrar><?php esc_html_e( 'Borrar', 'tidy-seo' ); ?></button>
				</div>
				<div class="seos-schema-zona"></div>
			</div>
		<?php endforeach; ?>
		<div class="seos-schema-nuevo" data-seos-global-nuevo>
			<button type="button" class="button button-primary" data-seos-global-crear>+ <?php esc_html_e( 'Nuevo schema global', 'tidy-seo' ); ?></button>
		</div>
		<script type="application/json" data-seos-scopes><?php echo wp_json_encode( $scopes, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ); ?></script>
	</div>

	<h2><?php esc_html_e( 'Bloques del tema que salen en varias páginas', 'tidy-seo' ); ?></h2>
	<p class="seos-lede"><?php esc_html_e( 'Bloques idénticos en dos páginas o más: casi siempre los imprime el tema para toda la web (functions.php o un include). Ábrelos en una de sus páginas para editarlos o desactivarlos en todas a la vez.', 'tidy-seo' ); ?></p>
	<?php if ( empty( $idx['bloques'] ) ) : ?>
		<p class="seos-schema-gris"><?php printf( esc_html__( 'Aún no se ha detectado ninguno. Se detectan al escanear las páginas (%1$s) o al pasar la %2$s.', 'tidy-seo' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-schema' ) ) . '">' . esc_html__( 'Por página → Escanear todas', 'tidy-seo' ) . '</a>',
			function_exists( 'seos_audit_table' ) ? '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-audit' ) ) . '">' . esc_html__( 'auditoría', 'tidy-seo' ) . '</a>' : esc_html__( 'auditoría', 'tidy-seo' ) ); ?></p>
	<?php else : ?>
		<table class="widefat striped seos-schema-tabla">
			<thead><tr><th><?php esc_html_e( 'Bloque', 'tidy-seo' ); ?></th><th class="num"><?php esc_html_e( 'Páginas', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Estado', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Por ejemplo en', 'tidy-seo' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $idx['bloques'] as $h => $b ) : $e = $edits[ $h ] ?? null; ?>
				<tr>
					<td><?php foreach ( array_filter( explode( ', ', $b['types'] ) ) as $t ) echo '<span class="seos-schema-chip">' . esc_html( $t ) . '</span> '; ?></td>
					<td class="num"><?php echo esc_html( sprintf( __( '%1$d de %2$d', 'tidy-seo' ), $b['n'], $idx['total'] ) ); ?></td>
					<td><?php echo $e ? '<span class="seos-schema-estado is-editado">' . esc_html( $e['action'] === 'remove' ? __( 'Desactivado en todas', 'tidy-seo' ) : __( 'Editado en todas', 'tidy-seo' ) ) . '</span>' : '<span class="seos-schema-gris">' . esc_html__( 'Del tema', 'tidy-seo' ) . '</span>'; ?></td>
					<td><?php foreach ( array_slice( $b['paths'], 0, 3 ) as $p ) echo '<a href="' . esc_url( admin_url( 'admin.php?page=seo-suite-schema&url=' . rawurlencode( $p ) ) ) . '">' . esc_html( $p ) . '</a> '; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php $huerfanos = array_diff_key( $edits, $idx['bloques'] ?? array() ); if ( $huerfanos ) : ?>
		<h2><?php esc_html_e( 'Cambios globales sin bloque', 'tidy-seo' ); ?></h2>
		<p class="seos-lede"><?php esc_html_e( 'Cambiaste estos bloques en todas las páginas, pero el tema ya no los imprime así (los ha cambiado o quitado). El cambio no se aplica: revisa el bloque nuevo en alguna página y vuelve a editarlo si hace falta.', 'tidy-seo' ); ?></p>
		<ul class="seos-schema-huerfanos">
			<?php foreach ( $huerfanos as $h => $e ) : ?>
				<li><code><?php echo esc_html( substr( $h, 0, 10 ) ); ?>…</code> · <?php echo esc_html( $e['action'] === 'remove' ? __( 'desactivado', 'tidy-seo' ) : __( 'editado', 'tidy-seo' ) ); ?> · <?php echo esc_html( sprintf( __( 'hace %s', 'tidy-seo' ), human_time_diff( strtotime( $e['updated_at'] . ' UTC' ) ) ) ); ?>
					<button type="button" class="button-link" data-seos-global-olvidar="<?php echo esc_attr( $h ); ?>"><?php esc_html_e( 'Olvidar', 'tidy-seo' ); ?></button></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
}

function seos_schema_issues_cell( $s ) {
	if ( (int) $s['code'] !== 200 ) return '<span class="seos-schema-err">' . esc_html( sprintf( __( 'responde %d', 'tidy-seo' ), $s['code'] ) ) . '</span>';
	if ( ! $s['err'] && ! $s['warn'] ) return '<span class="seos-schema-ok">' . esc_html__( 'Sin problemas', 'tidy-seo' ) . '</span>';
	$o = array();
	if ( $s['err'] )  $o[] = '<span class="seos-schema-err">' . esc_html( sprintf( _n( '%d error', '%d errores', $s['err'], 'tidy-seo' ), $s['err'] ) ) . '</span>';
	if ( $s['warn'] ) $o[] = '<span class="seos-schema-warn">' . esc_html( sprintf( _n( '%d aviso', '%d avisos', $s['warn'], 'tidy-seo' ), $s['warn'] ) ) . '</span>';
	return implode( ' · ', $o );
}

/* ── Caja del editor ───────────────────────────────────────── */

function seos_schema_metabox( $post ) {
	if ( $post->post_status !== 'publish' ) {
		echo '<p class="description">' . esc_html__( 'Se podrá revisar cuando esté publicada: el schema se lee de la página ya generada.', 'tidy-seo' ) . '</p>';
		return;
	}
	$path = seos_schema_path( (string) get_permalink( $post ) );
	echo '<div class="seos-schema-app is-box" data-url="' . esc_attr( $path ) . '" data-post="' . (int) $post->ID . '"></div>';
}
