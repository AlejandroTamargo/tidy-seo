<?php
/**
 * Módulo «robots.txt».
 *
 * El robots.txt virtual de WordPress, editable, más tres comprobaciones
 * que habrían ahorrado sustos:
 *   · un robots.txt FÍSICO en la raíz tapa el virtual (WordPress ni se
 *     entera, y lo que escribas aquí no sale);
 *   · bloquear /wp-content/ o los .css/.js impide a Google renderizar;
 *   · falta la línea Sitemap.
 *
 * Vacío = el de WordPress más la línea del sitemap.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'robots_txt', function ( $out, $public ) {
	if ( ! seos_should_output() ) return $out;
	$custom = trim( (string) get_option( 'seos_robots_txt', '' ) );
	if ( $custom !== '' ) $out = $custom . "\n";
	if ( seos_module_active( 'sitemap' ) && stripos( $out, home_url( '/sitemap_index.xml' ) ) === false ) {
		$out = rtrim( $out ) . "\n\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n";
	}
	return $out;
}, 999, 2 );

/* Lo que se sirve ahora mismo, tal cual. */
function seos_robots_actual() {
	ob_start();
	$public = get_option( 'blog_public' );
	$out    = "User-agent: *\n";
	if ( '0' === (string) $public ) {
		$out .= "Disallow: /\n";
	} else {
		$site  = wp_parse_url( site_url() );
		$path  = ! empty( $site['path'] ) ? $site['path'] : '';
		$out  .= "Disallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
	}
	echo apply_filters( 'robots_txt', $out, $public ); // phpcs:ignore
	return ob_get_clean();
}

function seos_robots_checks( $txt ) {
	$c = array();
	if ( file_exists( ABSPATH . 'robots.txt' ) ) {
		$c[] = array( false, __( 'Hay un robots.txt físico en la raíz de WordPress. Tapa al virtual: lo que se sirve es ese archivo y no lo de aquí. Bórralo o renómbralo.', 'tidy-seo' ) );
	}
	if ( preg_match( '#^\s*Disallow:\s*/wp-content/?\s*$#mi', $txt ) ) {
		$c[] = array( false, __( 'Bloquea /wp-content/: Google no podrá cargar las imágenes, el CSS ni el JS del tema, y verá la página rota.', 'tidy-seo' ) );
	}
	if ( preg_match( '#^\s*Disallow:.*\.(css|js)#mi', $txt ) ) {
		$c[] = array( false, __( 'Bloquea archivos .css o .js: Google los necesita para ver la página como un usuario.', 'tidy-seo' ) );
	}
	if ( preg_match( '#^\s*Disallow:\s*/\s*$#mi', $txt ) && get_option( 'blog_public' ) ) {
		$c[] = array( false, __( 'Hay un «Disallow: /» que bloquea toda la web.', 'tidy-seo' ) );
	}
	if ( stripos( $txt, 'sitemap:' ) === false ) {
		$c[] = array( false, __( 'No hay ninguna línea Sitemap.', 'tidy-seo' ) );
	}
	if ( ! $c ) $c[] = array( true, __( 'Sin problemas.', 'tidy-seo' ) );
	return $c;
}

if ( is_admin() ) {
	add_action( 'admin_menu', function () {
		add_submenu_page( 'seo-suite', 'robots.txt', 'robots.txt', 'manage_options', 'seo-suite-robots', 'seos_robots_page' );
	}, 22 );

	add_action( 'admin_init', function () {
		if ( empty( $_POST['seos_robots_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_robots_nonce'] ), 'seos_robots' ) || ! current_user_can( 'manage_options' ) ) return;
		$txt = isset( $_POST['robots_txt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['robots_txt'] ) ) : '';
		update_option( 'seos_robots_txt', $txt );
		wp_safe_redirect( admin_url( 'admin.php?page=seo-suite-robots&guardado=1' ) );
		exit;
	} );
}

function seos_robots_page() {
	$actual = seos_robots_actual();
	?>
	<div class="wrap">
		<h1>robots.txt</h1>
		<?php if ( ! empty( $_GET['guardado'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Guardado.', 'tidy-seo' ); ?></p></div><?php endif; ?>
		<?php if ( ! seos_should_output() ) : ?><div class="notice notice-info"><p><?php esc_html_e( 'En espera: ahora el robots.txt lo genera Rank Math.', 'tidy-seo' ); ?></p></div><?php endif; ?>

		<div class="seos-panel">
			<h2><?php esc_html_e( 'Comprobación', 'tidy-seo' ); ?></h2>
			<ul><?php foreach ( seos_robots_checks( $actual ) as $c ) echo '<li class="' . ( $c[0] ? 'seos-ok' : 'seos-mal' ) . '">' . ( $c[0] ? '✓ ' : '✗ ' ) . esc_html( $c[1] ) . '</li>'; ?></ul>
		</div>

		<form method="post">
			<?php wp_nonce_field( 'seos_robots', 'seos_robots_nonce' ); ?>
			<p><label for="robots_txt"><strong><?php esc_html_e( 'Contenido', 'tidy-seo' ); ?></strong></label><br>
			<span class="description"><?php esc_html_e( 'Vacío = el de WordPress. La línea del sitemap se añade sola.', 'tidy-seo' ); ?></span></p>
			<textarea id="robots_txt" name="robots_txt" rows="12" class="large-text code"><?php echo esc_textarea( get_option( 'seos_robots_txt', '' ) ); ?></textarea>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Lo que se sirve ahora', 'tidy-seo' ); ?> · <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank">/robots.txt</a></h2>
		<pre style="background:#fff;border:1px solid #dcdcde;padding:12px;max-width:900px;white-space:pre-wrap"><?php echo esc_html( $actual ); ?></pre>
	</div>
	<?php
}
