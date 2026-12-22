<?php
/**
 * Activation / deactivation: tables, cron schedules, initial queue.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Activator {

	public static function activate() {
		self::create_tables();
		self::schedule_events();
		self::seed_queue();
		update_option( 'seos_ilc_db_version', SEOS_ILC_DB_VERSION );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'seos_ilc_process_queue' );
		wp_clear_scheduled_hook( 'seos_ilc_full_audit' );
		delete_transient( 'seos_ilc_queue_lock' );
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$sql = array();

		$sql[] = 'CREATE TABLE ' . seos_ilc_table_index() . " (
			post_id BIGINT(20) UNSIGNED NOT NULL,
			lang VARCHAR(10) NOT NULL DEFAULT '',
			vector LONGTEXT NULL,
			top_terms TEXT NULL,
			content_hash CHAR(32) NOT NULL DEFAULT '',
			indexed_at DATETIME NULL,
			dirty TINYINT(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (post_id),
			KEY lang (lang),
			KEY dirty (dirty)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . seos_ilc_table_links() . " (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			target_post_id BIGINT(20) UNSIGNED NULL,
			target_url VARCHAR(2048) NOT NULL DEFAULT '',
			anchor_text VARCHAR(512) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY source_post_id (source_post_id),
			KEY target_post_id (target_post_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . seos_ilc_table_suggestions() . " (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			target_post_id BIGINT(20) UNSIGNED NOT NULL,
			score FLOAT NOT NULL DEFAULT 0,
			suggested_sentence TEXT NULL,
			suggested_anchor VARCHAR(512) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			PRIMARY KEY  (id),
			UNIQUE KEY source_target (source_post_id,target_post_id),
			KEY status (status)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . seos_ilc_table_terms() . " (
			term VARCHAR(191) NOT NULL,
			df INT(11) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (term)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	private static function schedule_events() {
		if ( ! wp_next_scheduled( 'seos_ilc_process_queue' ) ) {
			wp_schedule_event( time() + 60, 'seos_ilc_15min', 'seos_ilc_process_queue' );
		}
		if ( ! wp_next_scheduled( 'seos_ilc_full_audit' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'seos_ilc_full_audit' );
		}
	}

	/**
	 * Mark every published post of the configured types as dirty so the
	 * cron picks them up in batches. Insert-only, cheap even on big sites.
	 */
	private static function seed_queue() {
		global $wpdb;

		$post_types = seos_ilc_get_post_types();
		$in         = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)",
				$post_types
			)
		);

		$table = seos_ilc_table_index();
		foreach ( $post_ids as $post_id ) {
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT INTO $table (post_id, dirty) VALUES (%d, 1)
					 ON DUPLICATE KEY UPDATE dirty = 1",
					$post_id
				)
			);
		}
	}
}
