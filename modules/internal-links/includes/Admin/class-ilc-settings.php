<?php
/**
 * Settings page: post types, batch size, suggestions per post, min score.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Settings {

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 41 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function add_menu() {
		add_submenu_page(
			'seo-suite',
			__( 'Enlazado interno · ajustes', 'tidy-seo' ),
			__( '— Ajustes de enlazado', 'tidy-seo' ),
			'manage_options',
			'seo-suite-links-settings',
			array( $this, 'render' )
		);
	}

	public function register_settings() {
		register_setting(
			'seos_ilc_settings_group',
			'seos_ilc_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
	}

	/**
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$current = seos_ilc_get_settings();
		$output  = array();

		$output['post_types'] = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $post_type ) {
				$post_type = sanitize_key( $post_type );
				if ( post_type_exists( $post_type ) ) {
					$output['post_types'][] = $post_type;
				}
			}
		}
		if ( empty( $output['post_types'] ) ) {
			$output['post_types'] = $current['post_types'];
		}

		$output['batch_size']           = max( 1, min( 200, (int) ( isset( $input['batch_size'] ) ? $input['batch_size'] : $current['batch_size'] ) ) );
		$output['suggestions_per_post'] = max( 1, min( 50, (int) ( isset( $input['suggestions_per_post'] ) ? $input['suggestions_per_post'] : $current['suggestions_per_post'] ) ) );
		$output['min_score']            = max( 0.0, min( 1.0, (float) ( isset( $input['min_score'] ) ? $input['min_score'] : $current['min_score'] ) ) );
		$output['similar']              = empty( $input['similar'] ) ? 0 : 1;

		if ( ! $output['similar'] ) {
			global $wpdb;
			$wpdb->query( 'DELETE FROM ' . seos_ilc_table_suggestions() . " WHERE status = 'pending'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return $output;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = seos_ilc_get_settings();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Internal Linking Checker — Settings', 'tidy-seo' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'seos_ilc_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types to analyze', 'tidy-seo' ); ?></th>
						<td>
							<?php foreach ( $post_types as $post_type ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="seos_ilc_settings[post_types][]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, $settings['post_types'], true ) ); ?> />
									<?php echo esc_html( $post_type->labels->name ); ?> (<code><?php echo esc_html( $post_type->name ); ?></code>)
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="seos_ilc_batch_size"><?php esc_html_e( 'Batch size per cron run', 'tidy-seo' ); ?></label></th>
						<td>
							<input type="number" id="seos_ilc_batch_size" name="seos_ilc_settings[batch_size]" value="<?php echo esc_attr( $settings['batch_size'] ); ?>" min="1" max="200" />
							<p class="description"><?php esc_html_e( 'Lower this on shared hosting if you notice load spikes.', 'tidy-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sugerencias de enlaces', 'tidy-seo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="seos_ilc_settings[similar]" value="1" <?php checked( ! empty( $settings['similar'] ) ); ?> />
								<?php esc_html_e( 'Sugerir también por parecido de contenido', 'tidy-seo' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Apagado, solo se proponen enlaces por las palabras clave de cada página (caja «Enlaces por palabra clave»). Encendido, se añade una caja con páginas de temática parecida, aunque no compartan palabra clave. Los dos ajustes de abajo solo cuentan para estas.', 'tidy-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="seos_ilc_suggestions"><?php esc_html_e( 'Suggestions per post', 'tidy-seo' ); ?></label></th>
						<td><input type="number" id="seos_ilc_suggestions" name="seos_ilc_settings[suggestions_per_post]" value="<?php echo esc_attr( $settings['suggestions_per_post'] ); ?>" min="1" max="50" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="seos_ilc_min_score"><?php esc_html_e( 'Minimum similarity score', 'tidy-seo' ); ?></label></th>
						<td>
							<input type="number" id="seos_ilc_min_score" name="seos_ilc_settings[min_score]" value="<?php echo esc_attr( $settings['min_score'] ); ?>" min="0" max="1" step="0.01" />
							<p class="description"><?php esc_html_e( '0–1. Suggestions below this cosine similarity are discarded.', 'tidy-seo' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p class="description">
				<?php esc_html_e( 'After adding new post types, deactivate and reactivate the plugin to queue their existing posts, or edit any post to queue it individually.', 'tidy-seo' ); ?>
			</p>
		</div>
		<?php
	}
}
