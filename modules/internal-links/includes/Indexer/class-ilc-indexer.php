<?php
/**
 * Indexing pipeline: extract -> tokenize -> store vector + document frequencies.
 *
 * Vectors are stored as sparse JSON maps {term: tf} limited to the top
 * MAX_TERMS terms per post, which keeps the terms table bounded.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Indexer {

	const MAX_TERMS     = 100;
	const TOP_TERMS     = 12;

	/** @var SEOS_ILC_Content_Extractor */
	private $extractor;

	/** @var SEOS_ILC_Tokenizer */
	private $tokenizer;

	public function __construct( SEOS_ILC_Content_Extractor $extractor, SEOS_ILC_Tokenizer $tokenizer ) {
		$this->extractor = $extractor;
		$this->tokenizer = $tokenizer;
	}

	/**
	 * Mark a post dirty so the queue reindexes it.
	 *
	 * @param int $post_id Post ID.
	 */
	public function mark_dirty( $post_id ) {
		global $wpdb;
		$table = seos_ilc_table_index();
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO $table (post_id, dirty) VALUES (%d, 1)
				 ON DUPLICATE KEY UPDATE dirty = 1",
				$post_id
			)
		);
	}

	/**
	 * Remove a post from the index and clean its suggestions/links.
	 *
	 * @param int $post_id Post ID.
	 */
	public function remove_post( $post_id ) {
		global $wpdb;

		$this->update_document_frequencies( $this->get_stored_terms( $post_id ), array() );

		$wpdb->delete( seos_ilc_table_index(), array( 'post_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( seos_ilc_table_links(), array( 'source_post_id' => $post_id ), array( '%d' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . seos_ilc_table_suggestions() . ' WHERE source_post_id = %d OR target_post_id = %d', $post_id, $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * IDs of posts waiting to be (re)indexed.
	 *
	 * @param int $limit Batch size.
	 * @return int[]
	 */
	public function get_dirty_posts( $limit ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT post_id FROM ' . seos_ilc_table_index() . ' WHERE dirty = 1 ORDER BY post_id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$limit
				)
			)
		);
	}

	/**
	 * Index a single post. Returns true when the vector changed (similarity
	 * should be recomputed), false when skipped or unchanged.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function index_post( $post_id ) {
		global $wpdb;

		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, seos_ilc_get_post_types(), true ) ) {
			$this->remove_post( $post_id );
			return false;
		}

		$lang      = seos_ilc_get_post_lang( $post_id );
		$extracted = $this->extractor->extract( $post );
		$hash      = md5( $lang . '|' . $extracted['title'] . '|' . $post->post_content );

		$existing_hash = $wpdb->get_var(
			$wpdb->prepare( 'SELECT content_hash FROM ' . seos_ilc_table_index() . ' WHERE post_id = %d', $post_id ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
		if ( $existing_hash === $hash ) {
			$wpdb->update( seos_ilc_table_index(), array( 'dirty' => 0 ), array( 'post_id' => $post_id ) );
			return false;
		}

		$freq = $this->tokenizer->term_frequencies( $extracted['weighted'], $lang );
		$freq = array_slice( $freq, 0, self::MAX_TERMS, true );

		$old_terms = $this->get_stored_terms( $post_id );
		$this->update_document_frequencies( $old_terms, array_keys( $freq ) );

		$table = seos_ilc_table_index();
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO $table (post_id, lang, vector, top_terms, content_hash, indexed_at, dirty)
				 VALUES (%d, %s, %s, %s, %s, %s, 0)
				 ON DUPLICATE KEY UPDATE lang = VALUES(lang), vector = VALUES(vector),
					top_terms = VALUES(top_terms), content_hash = VALUES(content_hash),
					indexed_at = VALUES(indexed_at), dirty = 0",
				$post_id,
				$lang,
				wp_json_encode( $freq ),
				wp_json_encode( array_slice( array_keys( $freq ), 0, self::TOP_TERMS ) ),
				$hash,
				current_time( 'mysql', true )
			)
		);

		return true;
	}

	/**
	 * @param int $post_id Post ID.
	 * @return string[] terms currently stored for the post.
	 */
	private function get_stored_terms( $post_id ) {
		global $wpdb;
		$vector = $wpdb->get_var(
			$wpdb->prepare( 'SELECT vector FROM ' . seos_ilc_table_index() . ' WHERE post_id = %d', $post_id ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
		if ( ! $vector ) {
			return array();
		}
		$decoded = json_decode( $vector, true );
		return is_array( $decoded ) ? array_keys( $decoded ) : array();
	}

	/**
	 * Keep the document-frequency table in sync when a post's terms change.
	 *
	 * @param string[] $old_terms Terms before reindex.
	 * @param string[] $new_terms Terms after reindex.
	 */
	private function update_document_frequencies( $old_terms, $new_terms ) {
		global $wpdb;
		$table = seos_ilc_table_terms();

		$removed = array_diff( $old_terms, $new_terms );
		$added   = array_diff( $new_terms, $old_terms );

		foreach ( $added as $term ) {
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT INTO $table (term, df) VALUES (%s, 1)
					 ON DUPLICATE KEY UPDATE df = df + 1",
					$term
				)
			);
		}

		if ( ! empty( $removed ) ) {
			$in = implode( ',', array_fill( 0, count( $removed ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET df = GREATEST(df - 1, 0) WHERE term IN ($in)", $removed ) );
		}
	}
}
