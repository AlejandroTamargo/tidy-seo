<?php
/**
 * Cron pipeline: batched indexing with a lock + time budget, suggestion
 * building, and the daily full audit. Designed for shared hosting: short
 * batches, resumable cursors, never more than ~20s per run.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Scheduler {

	const LOCK_KEY     = 'seos_ilc_queue_lock';
	const LOCK_TTL     = 300; // 5 min safety net if PHP dies mid-batch.
	const TIME_BUDGET  = 20;  // Seconds per cron run.

	/** @var SEOS_ILC_Indexer */
	private $indexer;

	/** @var SEOS_ILC_Similarity_Engine */
	private $engine;

	/** @var SEOS_ILC_Anchor_Matcher */
	private $matcher;

	/** @var SEOS_ILC_Link_Parser */
	private $link_parser;

	public function __construct( SEOS_ILC_Indexer $indexer, SEOS_ILC_Similarity_Engine $engine, SEOS_ILC_Anchor_Matcher $matcher, SEOS_ILC_Link_Parser $link_parser ) {
		$this->indexer     = $indexer;
		$this->engine      = $engine;
		$this->matcher     = $matcher;
		$this->link_parser = $link_parser;
	}

	public function register_hooks() {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( 'seos_ilc_process_queue', array( $this, 'process_queue' ) );
		add_action( 'seos_ilc_full_audit', array( $this, 'full_audit' ) );
	}

	/**
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public function add_schedule( $schedules ) {
		$schedules['seos_ilc_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (Internal Linking Checker)', 'tidy-seo' ),
		);
		return $schedules;
	}

	/**
	 * Process a batch of dirty posts: reindex, re-parse links, rebuild
	 * suggestions. Respects the time budget and a lock transient.
	 *
	 * @return int Number of posts processed.
	 */
	public function process_queue() {
		if ( get_transient( self::LOCK_KEY ) ) {
			return 0;
		}
		set_transient( self::LOCK_KEY, 1, self::LOCK_TTL );

		$settings  = seos_ilc_get_settings();
		$started   = time();
		$processed = 0;

		try {
			$dirty = $this->indexer->get_dirty_posts( (int) $settings['batch_size'] );
			foreach ( $dirty as $post_id ) {
				$changed = $this->indexer->index_post( $post_id );
				if ( $changed ) {
					$this->link_parser->parse_post( $post_id );
					$this->build_suggestions_for( $post_id );
				}
				$processed++;
				if ( ( time() - $started ) >= self::TIME_BUDGET ) {
					break;
				}
			}
		} finally {
			delete_transient( self::LOCK_KEY );
		}

		return $processed;
	}

	/**
	 * Compute similarity candidates for a post and upsert its suggestions.
	 * Dismissed/inserted suggestions keep their status.
	 *
	 * @param int $post_id Source post ID.
	 */
	public function build_suggestions_for( $post_id ) {
		global $wpdb;

		$settings   = seos_ilc_get_settings();
		if ( empty( $settings['similar'] ) ) {
			/* Solo palabras clave: fuera las sugerencias por parecido que quedaran. */
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . seos_ilc_table_suggestions() . " WHERE source_post_id = %d AND status = 'pending'", $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return;
		}
		$candidates = $this->engine->get_candidates( $post_id, (int) $settings['suggestions_per_post'] );

		$already_linked = $this->link_parser->get_linked_targets( $post_id );
		$source_post    = get_post( $post_id );
		if ( ! $source_post ) {
			return;
		}

		$table = seos_ilc_table_suggestions();
		$kept  = array();

		foreach ( $candidates as $candidate ) {
			$target_id = $candidate['post_id'];
			if ( in_array( $target_id, $already_linked, true ) || $candidate['score'] < (float) $settings['min_score'] ) {
				continue;
			}

			$target_post = get_post( $target_id );
			if ( ! $target_post ) {
				continue;
			}

			$top_terms = $wpdb->get_var(
				$wpdb->prepare( 'SELECT top_terms FROM ' . seos_ilc_table_index() . ' WHERE post_id = %d', $target_id ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			);
			$top_terms = $top_terms ? (array) json_decode( $top_terms, true ) : array();

			$match    = $this->matcher->find( $source_post, $target_post, $top_terms );
			$sentence = $match ? $match['sentence'] : '';
			$anchor   = $match ? $match['anchor'] : '';

			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT INTO $table (source_post_id, target_post_id, score, suggested_sentence, suggested_anchor, status)
					 VALUES (%d, %d, %f, %s, %s, 'pending')
					 ON DUPLICATE KEY UPDATE score = VALUES(score),
						suggested_sentence = IF(status = 'pending', VALUES(suggested_sentence), suggested_sentence),
						suggested_anchor = IF(status = 'pending', VALUES(suggested_anchor), suggested_anchor)",
					$post_id,
					$target_id,
					$candidate['score'],
					$sentence,
					mb_substr( $anchor, 0, 512 )
				)
			);
			$kept[] = $target_id;
		}

		// Drop stale pending suggestions that fell out of the ranking.
		if ( ! empty( $kept ) ) {
			$in = implode( ',', array_map( 'intval', $kept ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE source_post_id = %d AND status = 'pending' AND target_post_id NOT IN ($in)", $post_id ) );
		}
	}

	/**
	 * Daily audit: re-parse the link graph in batches (cursor-based) and
	 * clean rows pointing at deleted posts.
	 */
	public function full_audit() {
		global $wpdb;

		// Clean suggestions/links whose posts no longer exist or are unpublished.
		$suggestions = seos_ilc_table_suggestions();
		$links       = seos_ilc_table_links();
		$index       = seos_ilc_table_index();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE s FROM $suggestions s LEFT JOIN {$wpdb->posts} p ON p.ID = s.target_post_id AND p.post_status = 'publish' WHERE p.ID IS NULL" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE i FROM $index i LEFT JOIN {$wpdb->posts} p ON p.ID = i.post_id AND p.post_status = 'publish' WHERE p.ID IS NULL" );

		// Re-parse outgoing links for all published posts, cursor-resumable.
		$cursor     = (int) get_option( 'seos_ilc_audit_cursor', 0 );
		$post_types = seos_ilc_get_post_types();
		$in         = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$started    = time();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID ASC LIMIT 200",
				array_merge( $post_types, array( $cursor ) )
			)
		);

		foreach ( $post_ids as $post_id ) {
			$this->link_parser->parse_post( (int) $post_id );
			update_option( 'seos_ilc_audit_cursor', (int) $post_id, false );
			if ( ( time() - $started ) >= self::TIME_BUDGET ) {
				// Not finished: reschedule a follow-up run in 5 minutes.
				wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'seos_ilc_full_audit' );
				return;
			}
		}

		// Finished the sweep: reset cursor for tomorrow.
		update_option( 'seos_ilc_audit_cursor', 0, false );
	}
}
