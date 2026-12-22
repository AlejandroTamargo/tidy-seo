<?php
/**
 * La caja del editor (entradas, páginas y tipos públicos) y los campos de
 * categorías y etiquetas.
 *
 * Los campos vacíos enseñan como marcador lo que saldría con la
 * plantilla: así se ve qué pasa si no se escribe nada, que es la
 * pregunta que de verdad se hace quien edita.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'add_meta_boxes', function () {
	foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
		if ( $pt === 'attachment' ) continue;
		add_meta_box( 'seos-meta', __( 'Tidy SEO', 'tidy-seo' ), 'seos_metabox_html', $pt, 'normal', 'high' );
	}
} );

function seos_metabox_html( $post ) {
	wp_nonce_field( 'seos_meta_save', 'seos_meta_nonce' );
	$set  = seos_get( 'titles' );
	$pt   = isset( $set['post_types'][ $post->post_type ] ) ? $set['post_types'][ $post->post_type ] : array( 'title' => '%title% %sep% %sitename%', 'desc' => '%excerpt%', 'robots' => array( 'index' ) );
	$ctx  = array( 'object' => $post );
	$v    = function ( $k ) use ( $post ) { return (string) get_post_meta( $post->ID, $k, true ); };

	$ph_title = seos_replace_vars( $pt['title'], $ctx );
	$ph_desc  = seos_replace_vars( $pt['desc'], $ctx );
	$robots   = seos_robots_normalize( get_post_meta( $post->ID, '_seos_robots', true ) );
	$def_noi  = in_array( 'noindex', (array) $pt['robots'], true );
	$cats     = get_the_terms( $post, 'category' );
	$primary  = (int) $v( '_seos_primary_category' );
	$url      = get_permalink( $post );
	?>
	<div class="seos-box">
		<div class="seos-preview" aria-live="polite">
			<div class="seos-preview-url"><?php echo esc_html( preg_replace( '#^https?://#', '', (string) $url ) ); ?></div>
			<div class="seos-preview-title" data-seos-prev-title><?php echo esc_html( $v( '_seos_title' ) !== '' ? seos_replace_vars( $v( '_seos_title' ), $ctx ) : $ph_title ); ?></div>
			<div class="seos-preview-desc" data-seos-prev-desc><?php echo esc_html( $v( '_seos_desc' ) !== '' ? seos_replace_vars( $v( '_seos_desc' ), $ctx ) : $ph_desc ); ?></div>
		</div>

		<p>
			<label for="seos_title"><strong><?php esc_html_e( 'Título SEO', 'tidy-seo' ); ?></strong></label>
			<span class="seos-count" data-seos-count="seos_title" data-max="580"></span><br>
			<input type="text" class="widefat" id="seos_title" name="seos_title" value="<?php echo esc_attr( $v( '_seos_title' ) ); ?>" placeholder="<?php echo esc_attr( $ph_title ); ?>">
			<span class="description"><?php esc_html_e( 'Vacío = plantilla del tipo de contenido. Admite %title%, %sep%, %sitename%…', 'tidy-seo' ); ?></span>
		</p>
		<p>
			<label for="seos_desc"><strong><?php esc_html_e( 'Meta description', 'tidy-seo' ); ?></strong></label>
			<span class="seos-count" data-seos-count="seos_desc" data-max="920"></span><br>
			<textarea class="widefat" rows="3" id="seos_desc" name="seos_desc" placeholder="<?php echo esc_attr( $ph_desc ); ?>"><?php echo esc_textarea( $v( '_seos_desc' ) ); ?></textarea>
		</p>
		<p>
			<label for="seos_keyword"><?php esc_html_e( 'Palabras clave', 'tidy-seo' ); ?></label><br>
			<input type="text" class="large-text" id="seos_keyword" name="seos_keyword" value="<?php echo esc_attr( $v( '_seos_keyword' ) ); ?>"
				data-seos-kw-nonce="<?php echo esc_attr( wp_create_nonce( 'seos_kw_check' ) ); ?>" data-seos-kw-post="<?php echo (int) $post->ID; ?>">
			<span class="description"><?php esc_html_e( 'Separa varias con comas; la primera es la principal. El enlazado interno las usa para proponer enlaces hacia esta página con ese texto exacto.', 'tidy-seo' ); ?></span>
		</p>
		<div class="seos-kw-conflictos" data-seos-kw-conflicts aria-live="polite"><?php seos_kw_conflicts_html( seos_keyword_conflicts( $post->ID, $v( '_seos_keyword' ) ) ); ?></div>

		<details class="seos-adv">
			<summary><?php esc_html_e( 'Avanzado: indexación, canonical, categoría principal y redes', 'tidy-seo' ); ?></summary>
			<p>
				<label><input type="checkbox" name="seos_noindex" value="1" <?php checked( in_array( 'noindex', $robots, true ) || ( ! $robots && $def_noi ) ); ?>> <?php esc_html_e( 'No indexar (noindex)', 'tidy-seo' ); ?></label>
				&nbsp; <label><input type="checkbox" name="seos_nofollow" value="1" <?php checked( in_array( 'nofollow', $robots, true ) ); ?>> <?php esc_html_e( 'No seguir enlaces (nofollow)', 'tidy-seo' ); ?></label>
				<br><span class="description"><?php echo $def_noi ? esc_html__( 'Este tipo de contenido no se indexa por defecto.', 'tidy-seo' ) : esc_html__( 'Una página con noindex sale sola del sitemap.', 'tidy-seo' ); ?></span>
			</p>
			<p>
				<label for="seos_canonical"><?php esc_html_e( 'Canonical', 'tidy-seo' ); ?></label><br>
				<input type="url" class="widefat" id="seos_canonical" name="seos_canonical" value="<?php echo esc_attr( $v( '_seos_canonical' ) ); ?>" placeholder="<?php echo esc_attr( $url ); ?>">
			</p>
			<?php if ( $cats && ! is_wp_error( $cats ) && count( $cats ) > 1 ) : ?>
				<p>
					<label for="seos_primary_category"><?php esc_html_e( 'Categoría principal', 'tidy-seo' ); ?></label><br>
					<select id="seos_primary_category" name="seos_primary_category">
						<option value=""><?php esc_html_e( '— la primera —', 'tidy-seo' ); ?></option>
						<?php foreach ( $cats as $c ) : ?>
							<option value="<?php echo (int) $c->term_id; ?>" <?php selected( $primary, $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<p>
				<label for="seos_og_title"><?php esc_html_e( 'Título para redes (Open Graph)', 'tidy-seo' ); ?></label><br>
				<input type="text" class="widefat" id="seos_og_title" name="seos_og_title" value="<?php echo esc_attr( $v( '_seos_og_title' ) ); ?>" placeholder="<?php esc_attr_e( 'Vacío = el título SEO', 'tidy-seo' ); ?>">
			</p>
			<p>
				<label for="seos_og_desc"><?php esc_html_e( 'Descripción para redes', 'tidy-seo' ); ?></label><br>
				<textarea class="widefat" rows="2" id="seos_og_desc" name="seos_og_desc" placeholder="<?php esc_attr_e( 'Vacío = la meta description', 'tidy-seo' ); ?>"><?php echo esc_textarea( $v( '_seos_og_desc' ) ); ?></textarea>
			</p>
			<p>
				<label for="seos_og_image"><?php esc_html_e( 'Imagen para redes (URL)', 'tidy-seo' ); ?></label><br>
				<input type="url" class="widefat" id="seos_og_image" name="seos_og_image" value="<?php echo esc_attr( $v( '_seos_og_image' ) ); ?>" placeholder="<?php esc_attr_e( 'Vacío = la imagen destacada', 'tidy-seo' ); ?>">
			</p>
		</details>
	</div>
	<?php
}

/* «⚠ «zapatillas running» ya es la palabra clave de: Página X». Lo mismo lo
 * pinta metabox.js mientras se escribe. */
function seos_kw_conflicts_html( $conflicts ) {
	foreach ( $conflicts as $c ) {
		$links = array();
		foreach ( $c['posts'] as $p ) {
			$links[] = '<a href="' . esc_url( $p['edit'] ) . '" target="_blank" rel="noopener">' . esc_html( $p['title'] ) . '</a>'
				. ( $p['status'] !== 'publish' ? ' <em>(' . esc_html( $p['status'] ) . ')</em>' : '' );
		}
		echo '<p class="seos-kw-conflicto">⚠ ' . sprintf(
			/* translators: 1: palabra clave, 2: lista de páginas */
			esc_html__( '«%1$s» ya es la palabra clave de %2$s. Dos páginas con la misma compiten entre sí en Google.', 'tidy-seo' ),
			esc_html( $c['kw'] ),
			implode( ', ', $links ) // phpcs:ignore -- escapado arriba
		) . '</p>';
	}
}

add_action( 'save_post', function ( $post_id, $post ) {
	if ( ! isset( $_POST['seos_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_meta_nonce'] ), 'seos_meta_save' ) ) return;
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) return;

	$txt = function ( $k ) { return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; };
	$fields = array(
		'_seos_title'     => $txt( 'seos_title' ),
		'_seos_desc'      => isset( $_POST['seos_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seos_desc'] ) ) : '',
		'_seos_keyword'   => implode( ', ', seos_kw_split( $txt( 'seos_keyword' ) ) ),
		'_seos_canonical' => isset( $_POST['seos_canonical'] ) ? esc_url_raw( wp_unslash( $_POST['seos_canonical'] ) ) : '',
		'_seos_og_title'  => $txt( 'seos_og_title' ),
		'_seos_og_desc'   => isset( $_POST['seos_og_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seos_og_desc'] ) ) : '',
		'_seos_og_image'  => isset( $_POST['seos_og_image'] ) ? esc_url_raw( wp_unslash( $_POST['seos_og_image'] ) ) : '',
		'_seos_primary_category' => isset( $_POST['seos_primary_category'] ) ? (string) absint( $_POST['seos_primary_category'] ) : '',
	);
	foreach ( $fields as $k => $val ) {
		if ( $val === '' || $val === '0' ) delete_post_meta( $post_id, $k );
		else update_post_meta( $post_id, $k, $val );
	}

	/* Robots: solo se guarda si se aparta de la plantilla, para que
	 * cambiar la plantilla siga afectando a las entradas que no se han
	 * tocado. */
	$set    = seos_get( 'titles' );
	$def    = isset( $set['post_types'][ $post->post_type ]['robots'] ) ? (array) $set['post_types'][ $post->post_type ]['robots'] : array( 'index' );
	$def_ni = in_array( 'noindex', $def, true );
	$ni     = ! empty( $_POST['seos_noindex'] );
	$nf     = ! empty( $_POST['seos_nofollow'] );
	/* La caja solo maneja index y follow: el resto de directivas que ya
	 * tuviera la entrada (noarchive, nosnippet, max-snippet…, a menudo
	 * importadas) se conservan. */
	$otros = seos_robots_otros( get_post_meta( $post_id, '_seos_robots', true ) );
	if ( $ni === $def_ni && ! $nf && ! $otros ) {
		delete_post_meta( $post_id, '_seos_robots' );
	} else {
		update_post_meta( $post_id, '_seos_robots', array_merge( array( $ni ? 'noindex' : 'index' ), $nf ? array( 'nofollow' ) : array(), $otros ) );
	}
}, 10, 2 );

/* Las directivas de robots que no son index/noindex/follow/nofollow. */
function seos_robots_otros( $robots ) {
	$out = array();
	foreach ( seos_robots_normalize( $robots ) as $k => $v ) {
		if ( is_string( $k ) ) { $out[] = $v; continue; }
		if ( ! in_array( $v, array( 'index', 'noindex', 'follow', 'nofollow' ), true ) ) $out[] = $v;
	}
	return $out;
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php', 'term.php' ), true ) ) return;
	wp_enqueue_style( 'seos-admin', SEOS_URL . 'assets/admin.css', array(), SEOS_VERSION );
	wp_enqueue_script( 'seos-metabox', SEOS_URL . 'assets/metabox.js', array(), SEOS_VERSION, true );
} );

/* ── Categorías, etiquetas y taxonomías públicas ───────────── */
add_action( 'admin_init', function () {
	foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tx ) {
		add_action( $tx . '_edit_form_fields', 'seos_term_fields', 10, 2 );
		add_action( 'edited_' . $tx, 'seos_term_save' );
	}
} );

function seos_term_fields( $term ) {
	wp_nonce_field( 'seos_term_save', 'seos_term_nonce' );
	$set = seos_get( 'titles' );
	$tx  = isset( $set['taxonomies'][ $term->taxonomy ] ) ? $set['taxonomies'][ $term->taxonomy ] : array( 'title' => '%term% %sep% %sitename%', 'desc' => '%term_description%' );
	$ctx = array( 'object' => $term );
	$g   = function ( $k ) use ( $term ) { return (string) get_term_meta( $term->term_id, $k, true ); };
	$rob = seos_robots_normalize( get_term_meta( $term->term_id, '_seos_robots', true ) );
	?>
	<tr class="form-field"><th colspan="2"><h2><?php esc_html_e( 'Tidy SEO', 'tidy-seo' ); ?></h2></th></tr>
	<tr class="form-field">
		<th><label for="seos_title"><?php esc_html_e( 'Título SEO', 'tidy-seo' ); ?></label></th>
		<td><input type="text" id="seos_title" name="seos_title" value="<?php echo esc_attr( $g( '_seos_title' ) ); ?>" placeholder="<?php echo esc_attr( seos_replace_vars( $tx['title'], $ctx ) ); ?>"></td>
	</tr>
	<tr class="form-field">
		<th><label for="seos_desc"><?php esc_html_e( 'Meta description', 'tidy-seo' ); ?></label></th>
		<td><textarea id="seos_desc" name="seos_desc" rows="3" placeholder="<?php echo esc_attr( seos_replace_vars( $tx['desc'], $ctx ) ); ?>"><?php echo esc_textarea( $g( '_seos_desc' ) ); ?></textarea></td>
	</tr>
	<tr class="form-field">
		<th><label for="seos_canonical"><?php esc_html_e( 'Canonical', 'tidy-seo' ); ?></label></th>
		<td><input type="url" id="seos_canonical" name="seos_canonical" value="<?php echo esc_attr( $g( '_seos_canonical' ) ); ?>"></td>
	</tr>
	<tr class="form-field">
		<th><?php esc_html_e( 'Indexación', 'tidy-seo' ); ?></th>
		<td><label><input type="checkbox" name="seos_noindex" value="1" <?php checked( in_array( 'noindex', $rob, true ) ); ?>> <?php esc_html_e( 'No indexar este archivo', 'tidy-seo' ); ?></label></td>
	</tr>
	<?php
}

function seos_term_save( $term_id ) {
	if ( ! isset( $_POST['seos_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['seos_term_nonce'] ), 'seos_term_save' ) ) return;
	if ( ! current_user_can( 'manage_categories' ) ) return;
	$vals = array(
		'_seos_title'     => isset( $_POST['seos_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seos_title'] ) ) : '',
		'_seos_desc'      => isset( $_POST['seos_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seos_desc'] ) ) : '',
		'_seos_canonical' => isset( $_POST['seos_canonical'] ) ? esc_url_raw( wp_unslash( $_POST['seos_canonical'] ) ) : '',
	);
	foreach ( $vals as $k => $v ) {
		if ( $v === '' ) delete_term_meta( $term_id, $k ); else update_term_meta( $term_id, $k, $v );
	}
	$otros = seos_robots_otros( get_term_meta( $term_id, '_seos_robots', true ) );
	if ( ! empty( $_POST['seos_noindex'] ) ) update_term_meta( $term_id, '_seos_robots', array_merge( array( 'noindex' ), $otros ) );
	elseif ( $otros ) update_term_meta( $term_id, '_seos_robots', $otros );
	else delete_term_meta( $term_id, '_seos_robots' );
}
