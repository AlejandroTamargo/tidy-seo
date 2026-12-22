<?php
/**
 * Tidy SEO → Títulos y metas: plantillas y valores por defecto.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function () {
	add_submenu_page( 'seo-suite', __( 'Títulos y metas', 'tidy-seo' ), __( 'Títulos y metas', 'tidy-seo' ), 'manage_options', 'seo-suite-meta', 'seos_meta_settings_page' );
}, 20 );

/* Se guarda en admin_init, antes de imprimir nada, para poder redirigir
 * después (y que recargar la página no vuelva a enviar el formulario). */
add_action( 'admin_init', function () {
	if ( empty( $_POST['seos_meta_settings_nonce'] ) ) return;
	if ( seos_meta_settings_save() ) {
		wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-meta&guardado=1' ) );
		exit;
	}
} );

function seos_meta_settings_save() {
	if ( empty( $_POST['seos_meta_settings_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_meta_settings_nonce'] ), 'seos_meta_settings' ) ) return false;
	if ( ! current_user_can( 'manage_options' ) ) return false;

	$p   = wp_unslash( $_POST );
	$txt = function ( $k ) use ( $p ) { return isset( $p[ $k ] ) ? sanitize_text_field( $p[ $k ] ) : ''; };
	$chk = function ( $k ) use ( $p ) { return empty( $p[ $k ] ) ? 0 : 1; };

	$t = array(
		'separator'           => $txt( 'separator' ),
		'site_name'           => $txt( 'site_name' ),
		'home_title'          => $txt( 'home_title' ),
		'home_desc'           => isset( $p['home_desc'] ) ? sanitize_textarea_field( $p['home_desc'] ) : '',
		'author_title'        => $txt( 'author_title' ),
		'author_robots'       => $chk( 'author_noindex' ) ? array( 'noindex' ) : array( 'index' ),
		'disable_author'      => $chk( 'disable_author' ),
		'date_title'          => $txt( 'date_title' ),
		'date_robots'         => $chk( 'date_noindex' ) ? array( 'noindex' ) : array( 'index' ),
		'disable_date'        => $chk( 'disable_date' ),
		'search_title'        => $txt( 'search_title' ),
		'noindex_search'      => $chk( 'noindex_search' ),
		'404_title'           => $txt( '404_title' ),
		'noindex_empty_tax'   => $chk( 'noindex_empty_tax' ),
		'attachment_redirect' => $chk( 'attachment_redirect' ),
		'og_default_image'    => isset( $p['og_default_image'] ) ? esc_url_raw( $p['og_default_image'] ) : '',
		'twitter_card'        => in_array( $p['twitter_card'] ?? '', array( 'summary', 'summary_large_image' ), true ) ? $p['twitter_card'] : 'summary_large_image',
		'twitter_site'        => $txt( 'twitter_site' ),
		'verify_google'       => $txt( 'verify_google' ),
		'verify_bing'         => $txt( 'verify_bing' ),
		'verify_yandex'       => $txt( 'verify_yandex' ),
		'post_types'          => array(),
		'taxonomies'          => array(),
	);
	foreach ( (array) ( $p['pt'] ?? array() ) as $pt => $vals ) {
		$t['post_types'][ sanitize_key( $pt ) ] = array(
			'title'  => sanitize_text_field( $vals['title'] ?? '' ),
			'desc'   => sanitize_text_field( $vals['desc'] ?? '' ),
			'robots' => ! empty( $vals['noindex'] ) ? array( 'noindex' ) : array( 'index' ),
		);
	}
	foreach ( (array) ( $p['tx'] ?? array() ) as $tx => $vals ) {
		$t['taxonomies'][ sanitize_key( $tx ) ] = array(
			'title'  => sanitize_text_field( $vals['title'] ?? '' ),
			'desc'   => sanitize_text_field( $vals['desc'] ?? '' ),
			'robots' => ! empty( $vals['noindex'] ) ? array( 'noindex' ) : array( 'index' ),
		);
	}
	seos_set( 'titles', $t );
	seos_set( 'general', array(
		'rankmath_filters' => $chk( 'rankmath_filters' ),
		'takeover'         => $chk( 'takeover' ),
	) );
	return true;
}

function seos_meta_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$s = seos_get( 'titles' );
	$g = seos_get( 'general' );
	$in = function ( $name, $val, $cls = 'regular-text' ) {
		echo '<input type="text" class="' . esc_attr( $cls ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '">';
	};
	$cb = function ( $name, $on, $label ) {
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label>';
	};
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Títulos y metas', 'tidy-seo' ); ?></h1>
		<?php if ( ! empty( $_GET['guardado'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Guardado.', 'tidy-seo' ); ?></p></div><?php endif; ?>
		<p class="description"><?php esc_html_e( 'Variables: %title% %sep% %sitename% %sitedesc% %excerpt% %term% %term_description% %name% %date% %search_query% %page% %category% %currentyear%. Son las mismas que en Rank Math.', 'tidy-seo' ); ?></p>

		<form method="post">
			<?php wp_nonce_field( 'seos_meta_settings', 'seos_meta_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'General', 'tidy-seo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Separador (%sep%)', 'tidy-seo' ); ?></th><td><?php $in( 'separator', $s['separator'], 'small-text' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Nombre del sitio (%sitename%)', 'tidy-seo' ); ?></th><td><?php $in( 'site_name', $s['site_name'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Título de la portada', 'tidy-seo' ); ?></th><td><?php $in( 'home_title', $s['home_title'], 'large-text' ); ?><p class="description"><?php esc_html_e( 'Si la portada es una página estática con título propio, manda el de la página.', 'tidy-seo' ); ?></p></td></tr>
				<tr><th><?php esc_html_e( 'Descripción de la portada', 'tidy-seo' ); ?></th><td><textarea class="large-text" rows="2" name="home_desc"><?php echo esc_textarea( $s['home_desc'] ); ?></textarea></td></tr>
				<tr><th><?php esc_html_e( 'Adjuntos', 'tidy-seo' ); ?></th><td><?php $cb( 'attachment_redirect', $s['attachment_redirect'], __( 'Redirigir la página de cada adjunto a su entrada (o a la portada)', 'tidy-seo' ) ); ?></td></tr>
			</table>

			<h2><?php esc_html_e( 'Tipos de contenido', 'tidy-seo' ); ?></h2>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr><th><?php esc_html_e( 'Tipo', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Plantilla de título', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Plantilla de descripción', 'tidy-seo' ); ?></th><th>noindex</th></tr></thead>
				<tbody>
				<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt => $o ) :
					$v = $s['post_types'][ $pt ] ?? array( 'title' => '%title% %sep% %sitename%', 'desc' => '%excerpt%', 'robots' => array( 'index' ) ); ?>
					<tr>
						<td><strong><?php echo esc_html( $o->labels->name ); ?></strong><br><code><?php echo esc_html( $pt ); ?></code></td>
						<td><?php $in( "pt[$pt][title]", $v['title'], 'widefat' ); ?></td>
						<td><?php $in( "pt[$pt][desc]", $v['desc'], 'widefat' ); ?></td>
						<td><input type="checkbox" name="pt[<?php echo esc_attr( $pt ); ?>][noindex]" value="1" <?php checked( in_array( 'noindex', (array) $v['robots'], true ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Taxonomías', 'tidy-seo' ); ?></h2>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr><th><?php esc_html_e( 'Taxonomía', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Plantilla de título', 'tidy-seo' ); ?></th><th><?php esc_html_e( 'Plantilla de descripción', 'tidy-seo' ); ?></th><th>noindex</th></tr></thead>
				<tbody>
				<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tx => $o ) :
					$v = $s['taxonomies'][ $tx ] ?? array( 'title' => '%term% %sep% %sitename%', 'desc' => '%term_description%', 'robots' => array( 'index' ) ); ?>
					<tr>
						<td><strong><?php echo esc_html( $o->labels->name ); ?></strong><br><code><?php echo esc_html( $tx ); ?></code></td>
						<td><?php $in( "tx[$tx][title]", $v['title'], 'widefat' ); ?></td>
						<td><?php $in( "tx[$tx][desc]", $v['desc'], 'widefat' ); ?></td>
						<td><input type="checkbox" name="tx[<?php echo esc_attr( $tx ); ?>][noindex]" value="1" <?php checked( in_array( 'noindex', (array) $v['robots'], true ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php $cb( 'noindex_empty_tax', $s['noindex_empty_tax'], __( 'No indexar categorías y etiquetas vacías', 'tidy-seo' ) ); ?></p>

			<h2><?php esc_html_e( 'Otros archivos', 'tidy-seo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Autores', 'tidy-seo' ); ?></th><td><?php $in( 'author_title', $s['author_title'], 'large-text' ); ?><br><?php $cb( 'author_noindex', in_array( 'noindex', (array) $s['author_robots'], true ), __( 'noindex', 'tidy-seo' ) ); ?> &nbsp; <?php $cb( 'disable_author', $s['disable_author'], __( 'Desactivar (redirigir a la portada)', 'tidy-seo' ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Fechas', 'tidy-seo' ); ?></th><td><?php $in( 'date_title', $s['date_title'], 'large-text' ); ?><br><?php $cb( 'date_noindex', in_array( 'noindex', (array) $s['date_robots'], true ), __( 'noindex', 'tidy-seo' ) ); ?> &nbsp; <?php $cb( 'disable_date', $s['disable_date'], __( 'Desactivar (redirigir a la portada)', 'tidy-seo' ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Búsquedas', 'tidy-seo' ); ?></th><td><?php $in( 'search_title', $s['search_title'], 'large-text' ); ?><br><?php $cb( 'noindex_search', $s['noindex_search'], __( 'noindex', 'tidy-seo' ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Página 404', 'tidy-seo' ); ?></th><td><?php $in( '404_title', $s['404_title'], 'large-text' ); ?></td></tr>
			</table>

			<h2><?php esc_html_e( 'Redes sociales', 'tidy-seo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Imagen por defecto (URL)', 'tidy-seo' ); ?></th><td><?php $in( 'og_default_image', $s['og_default_image'], 'large-text' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Tarjeta de Twitter/X', 'tidy-seo' ); ?></th><td><select name="twitter_card"><option value="summary_large_image" <?php selected( $s['twitter_card'], 'summary_large_image' ); ?>>summary_large_image</option><option value="summary" <?php selected( $s['twitter_card'], 'summary' ); ?>>summary</option></select></td></tr>
				<tr><th><?php esc_html_e( 'Usuario de Twitter/X', 'tidy-seo' ); ?></th><td><?php $in( 'twitter_site', $s['twitter_site'] ); ?></td></tr>
			</table>

			<h2><?php esc_html_e( 'Verificación de buscadores', 'tidy-seo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th>Google</th><td><?php $in( 'verify_google', $s['verify_google'] ); ?></td></tr>
				<tr><th>Bing</th><td><?php $in( 'verify_bing', $s['verify_bing'] ); ?></td></tr>
				<tr><th>Yandex</th><td><?php $in( 'verify_yandex', $s['verify_yandex'] ); ?></td></tr>
			</table>

			<h2><?php esc_html_e( 'Compatibilidad', 'tidy-seo' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Filtros de Rank Math', 'tidy-seo' ); ?></th><td><?php $cb( 'rankmath_filters', $g['rankmath_filters'], __( 'Aplicar los filtros rank_math/* que use el tema o algún plugin', 'tidy-seo' ) ); ?><p class="description"><?php esc_html_e( 'Si el tema ajusta títulos, canonicals o robots con filtros de Rank Math, se siguen respetando al quitar Rank Math.', 'tidy-seo' ); ?></p></td></tr>
				<tr><th><?php esc_html_e( 'Tomar el control', 'tidy-seo' ); ?></th><td><?php $cb( 'takeover', $g['takeover'], __( 'Con Rank Math activo, imprimir las metas, el sitemap y el robots.txt de Tidy SEO y silenciar los de Rank Math', 'tidy-seo' ) ); ?><p class="description"><?php esc_html_e( 'Para probar el cambio con vuelta atrás inmediata: se desmarca y vuelve a mandar Rank Math.', 'tidy-seo' ); ?></p></td></tr>
			</table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
