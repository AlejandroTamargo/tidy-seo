<?php
/**
 * Admin dashboard: stats, orphan posts, queue controls.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Dashboard {

	/** @var SEOS_ILC_Link_Graph */
	private $link_graph;

	/** @var SEOS_ILC_Scheduler */
	private $scheduler;

	public function __construct( SEOS_ILC_Link_Graph $link_graph, SEOS_ILC_Scheduler $scheduler ) {
		$this->link_graph = $link_graph;
		$this->scheduler  = $scheduler;
	}

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 40 );
		add_action( 'admin_post_seos_ilc_process_now', array( $this, 'handle_process_now' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function add_menu() {
		add_submenu_page(
			'seo-suite',
			__( 'Enlazado interno', 'tidy-seo' ),
			__( 'Enlazado interno', 'tidy-seo' ),
			'manage_options',
			'seo-suite-links',
			array( $this, 'render' )
		);
	}

	/**
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'seo-suite-links' ) ) {
			return;
		}
		wp_enqueue_style( 'ilc-admin', SEOS_ILC_PLUGIN_URL . 'assets/admin.css', array(), SEOS_ILC_VERSION );
	}

	public function handle_process_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'tidy-seo' ) );
		}
		check_admin_referer( 'seos_ilc_process_now' );

		$processed = $this->scheduler->process_queue();

		wp_safe_redirect( add_query_arg( array( 'page' => 'seo-suite-links', 'seos_ilc_processed' => (int) $processed ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render() {
		$stats   = $this->link_graph->get_stats();
		$orphans = $this->link_graph->get_orphans( 20 );
		?>
		<div class="wrap ilc-wrap">
			<h1><?php esc_html_e( 'Enlazado interno', 'tidy-seo' ); ?></h1>
			<?php $tab = ( $_GET['tab'] ?? '' ) === 'kw' ? 'kw' : 'resumen'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-links' ) ); ?>" class="nav-tab <?php echo $tab === 'resumen' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Resumen', 'tidy-seo' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=seo-suite-links&tab=kw' ) ); ?>" class="nav-tab <?php echo $tab === 'kw' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Palabras clave', 'tidy-seo' ); ?></a>
			</nav>
			<?php if ( $tab === 'kw' ) : ?>
				<?php seos_ilc_kw_dashboard(); ?>
				</div>
				<?php return; ?>
			<?php endif; ?>

			<?php if ( isset( $_GET['seos_ilc_processed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p>
					<?php
					printf(
						/* translators: %d: number of posts processed. */
						esc_html__( 'Queue processed: %d posts indexed.', 'tidy-seo' ),
						(int) $_GET['seos_ilc_processed'] // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
					</p>
				</div>
			<?php endif; ?>

			<div class="ilc-stats">
				<div class="ilc-stat"><span class="ilc-stat-number"><?php echo esc_html( $stats['indexed'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Posts indexed', 'tidy-seo' ); ?></span></div>
				<div class="ilc-stat"><span class="ilc-stat-number"><?php echo esc_html( $stats['dirty'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Pending reindex', 'tidy-seo' ); ?></span></div>
				<div class="ilc-stat"><span class="ilc-stat-number"><?php echo esc_html( $stats['links'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Internal links', 'tidy-seo' ); ?></span></div>
				<div class="ilc-stat"><span class="ilc-stat-number"><?php echo esc_html( $stats['avg_outlinks'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Avg. links / post', 'tidy-seo' ); ?></span></div>
				<div class="ilc-stat ilc-stat-warning"><span class="ilc-stat-number"><?php echo esc_html( $stats['orphans'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Orphan posts', 'tidy-seo' ); ?></span></div>
				<?php if ( ! empty( seos_ilc_get_settings()['similar'] ) ) : ?><div class="ilc-stat"><span class="ilc-stat-number"><?php echo esc_html( $stats['pending_suggestions'] ); ?></span><span class="ilc-stat-label"><?php esc_html_e( 'Pending suggestions', 'tidy-seo' ); ?></span></div><?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ilc-actions">
				<input type="hidden" name="action" value="seos_ilc_process_now" />
				<?php wp_nonce_field( 'seos_ilc_process_now' ); ?>
				<?php submit_button( __( 'Process queue now', 'tidy-seo' ), 'primary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'The queue also runs automatically every 15 minutes via WP-Cron.', 'tidy-seo' ); ?></p>
			</form>

			<h2><?php esc_html_e( 'Orphan posts (no incoming internal links)', 'tidy-seo' ); ?></h2>
			<?php if ( empty( $orphans ) ) : ?>
				<p><?php esc_html_e( 'No orphan posts. Nice work.', 'tidy-seo' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Post', 'tidy-seo' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'tidy-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $orphans as $orphan ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( get_permalink( $orphan->ID ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $orphan->post_title ); ?></a></td>
								<td><a href="<?php echo esc_url( get_edit_post_link( $orphan->ID ) ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'tidy-seo' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
