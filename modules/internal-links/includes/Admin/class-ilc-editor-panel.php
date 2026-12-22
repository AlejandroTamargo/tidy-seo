<?php
/**
 * Suggestions metabox in the post editor + AJAX endpoints for insert/dismiss.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Editor_Panel {

	/** @var SEOS_ILC_Link_Inserter */
	private $inserter;

	/** @var SEOS_ILC_Scheduler */
	private $scheduler;

	public function __construct( SEOS_ILC_Link_Inserter $inserter, SEOS_ILC_Scheduler $scheduler ) {
		$this->inserter  = $inserter;
		$this->scheduler = $scheduler;
	}

	public function register_hooks() {
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_seos_ilc_insert_link', array( $this, 'ajax_insert_link' ) );
		add_action( 'wp_ajax_seos_ilc_dismiss_suggestion', array( $this, 'ajax_dismiss_suggestion' ) );
		add_action( 'wp_ajax_seos_ilc_refresh_suggestions', array( $this, 'ajax_refresh_suggestions' ) );
	}

	public function add_metabox() {
		$settings = seos_ilc_get_settings();
		if ( empty( $settings['similar'] ) ) {
			return; // solo palabras clave: su caja es «Enlaces por palabra clave»
		}
		foreach ( seos_ilc_get_post_types() as $post_type ) {
			add_meta_box(
				'ilc-suggestions',
				__( 'Internal link suggestions', 'tidy-seo' ),
				array( $this, 'render_metabox' ),
				$post_type,
				'normal',
				'low'
			);
		}
	}

	/**
	 * @param string $hook Admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		$settings = seos_ilc_get_settings();
		if ( empty( $settings['similar'] ) || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, seos_ilc_get_post_types(), true ) ) {
			return;
		}

		wp_enqueue_style( 'ilc-admin', SEOS_ILC_PLUGIN_URL . 'assets/admin.css', array(), SEOS_ILC_VERSION );
		wp_enqueue_script( 'ilc-editor-panel', SEOS_ILC_PLUGIN_URL . 'assets/editor-panel.js', array(), SEOS_ILC_VERSION, true );
		wp_localize_script(
			'ilc-editor-panel',
			'ilcPanel',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'seos_ilc_panel' ),
				'i18n'    => array(
					'inserted'     => __( 'Link inserted. Reload the editor to see it — do not save over it with stale content.', 'tidy-seo' ),
					'dismissed'    => __( 'Suggestion dismissed.', 'tidy-seo' ),
					'refreshed'    => __( 'Suggestions refreshed. Reload the page to see them.', 'tidy-seo' ),
					'genericError' => __( 'Something went wrong.', 'tidy-seo' ),
				),
			)
		);
	}

	/**
	 * @param WP_Post $post Current post.
	 */
	public function render_metabox( $post ) {
		global $wpdb;

		$suggestions = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . seos_ilc_table_suggestions() . " WHERE source_post_id = %d AND status = 'pending' ORDER BY score DESC", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$post->ID
			)
		);
		?>
		<div class="ilc-panel" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<p class="ilc-panel-toolbar">
				<button type="button" class="button ilc-refresh"><?php esc_html_e( 'Refresh suggestions', 'tidy-seo' ); ?></button>
				<span class="ilc-panel-msg" aria-live="polite"></span>
			</p>

			<?php if ( empty( $suggestions ) ) : ?>
				<p><?php esc_html_e( 'No pending suggestions for this post. It may not be indexed yet — try "Refresh suggestions".', 'tidy-seo' ); ?></p>
			<?php else : ?>
				<ul class="ilc-suggestion-list">
					<?php foreach ( $suggestions as $suggestion ) : ?>
						<?php $target_title = get_the_title( $suggestion->target_post_id ); ?>
						<li class="ilc-suggestion" data-id="<?php echo esc_attr( $suggestion->id ); ?>">
							<div class="ilc-suggestion-head">
								<strong><?php echo esc_html( $target_title ); ?></strong>
								<span class="ilc-score"><?php echo esc_html( number_format_i18n( $suggestion->score * 100, 1 ) ); ?>%</span>
							</div>
							<?php if ( $suggestion->suggested_anchor ) : ?>
								<p class="ilc-sentence">
									<?php
									$sentence = $suggestion->suggested_sentence;
									$anchor   = $suggestion->suggested_anchor;
									$pos      = mb_stripos( $sentence, $anchor, 0, 'UTF-8' );
									if ( false !== $pos ) {
										echo esc_html( mb_substr( $sentence, 0, $pos, 'UTF-8' ) );
										echo '<mark>' . esc_html( mb_substr( $sentence, $pos, mb_strlen( $anchor, 'UTF-8' ), 'UTF-8' ) ) . '</mark>';
										echo esc_html( mb_substr( $sentence, $pos + mb_strlen( $anchor, 'UTF-8' ), null, 'UTF-8' ) );
									} else {
										echo esc_html( $sentence );
									}
									?>
								</p>
								<p class="ilc-suggestion-actions">
									<button type="button" class="button button-primary button-small ilc-insert"><?php esc_html_e( 'Insert link', 'tidy-seo' ); ?></button>
									<button type="button" class="button button-small ilc-dismiss"><?php esc_html_e( 'Dismiss', 'tidy-seo' ); ?></button>
								</p>
							<?php else : ?>
								<p class="ilc-sentence ilc-manual"><?php esc_html_e( 'No anchor sentence found — link manually if relevant.', 'tidy-seo' ); ?></p>
								<p class="ilc-suggestion-actions">
									<a class="button button-small" href="<?php echo esc_url( get_edit_post_link( $suggestion->target_post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open target', 'tidy-seo' ); ?></a>
									<button type="button" class="button button-small ilc-dismiss"><?php esc_html_e( 'Dismiss', 'tidy-seo' ); ?></button>
								</p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	public function ajax_insert_link() {
		check_ajax_referer( 'seos_ilc_panel', 'nonce' );

		$suggestion = $this->get_suggestion_for_request();
		if ( is_wp_error( $suggestion ) ) {
			wp_send_json_error( array( 'message' => $suggestion->get_error_message() ) );
		}

		$result = $this->inserter->insert(
			(int) $suggestion->source_post_id,
			(int) $suggestion->target_post_id,
			$suggestion->suggested_anchor
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		global $wpdb;
		$wpdb->update( seos_ilc_table_suggestions(), array( 'status' => 'inserted' ), array( 'id' => (int) $suggestion->id ) );

		// Keep the link graph in sync immediately.
		SEOS_ILC_Plugin::instance()->link_parser->parse_post( (int) $suggestion->source_post_id );

		wp_send_json_success();
	}

	public function ajax_dismiss_suggestion() {
		check_ajax_referer( 'seos_ilc_panel', 'nonce' );

		$suggestion = $this->get_suggestion_for_request();
		if ( is_wp_error( $suggestion ) ) {
			wp_send_json_error( array( 'message' => $suggestion->get_error_message() ) );
		}

		global $wpdb;
		$wpdb->update( seos_ilc_table_suggestions(), array( 'status' => 'dismissed' ), array( 'id' => (int) $suggestion->id ) );

		wp_send_json_success();
	}

	public function ajax_refresh_suggestions() {
		check_ajax_referer( 'seos_ilc_panel', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'tidy-seo' ) ) );
		}

		$plugin = SEOS_ILC_Plugin::instance();
		$plugin->indexer->index_post( $post_id );
		$plugin->link_parser->parse_post( $post_id );
		$this->scheduler->build_suggestions_for( $post_id );

		wp_send_json_success();
	}

	/**
	 * Load + authorize the suggestion referenced by the AJAX request.
	 *
	 * @return object|WP_Error
	 */
	private function get_suggestion_for_request() {
		global $wpdb;

		$id = isset( $_POST['suggestion_id'] ) ? (int) $_POST['suggestion_id'] : 0;
		if ( ! $id ) {
			return new WP_Error( 'seos_ilc_bad_request', __( 'Missing suggestion.', 'tidy-seo' ) );
		}

		$suggestion = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . seos_ilc_table_suggestions() . ' WHERE id = %d', $id ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
		if ( ! $suggestion ) {
			return new WP_Error( 'seos_ilc_not_found', __( 'Suggestion not found.', 'tidy-seo' ) );
		}
		if ( ! current_user_can( 'edit_post', (int) $suggestion->source_post_id ) ) {
			return new WP_Error( 'seos_ilc_forbidden', __( 'Insufficient permissions.', 'tidy-seo' ) );
		}

		return $suggestion;
	}
}
