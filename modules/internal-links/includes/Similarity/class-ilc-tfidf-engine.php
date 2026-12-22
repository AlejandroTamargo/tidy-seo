<?php
/**
 * TF-IDF similarity engine: cosine over sparse vectors, same-language only,
 * taxonomy boost for cluster-aware ranking.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_TFIDF_Engine implements SEOS_ILC_Similarity_Engine {

	const TAXONOMY_BOOST   = 1.15;
	const RERANK_POOL_SIZE = 30;

	/** @var array<string,float>|null term => idf cache for the request. */
	private $idf_cache = null;

	/**
	 * {@inheritDoc}
	 */
	public function get_candidates( $post_id, $limit ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT lang, vector FROM ' . seos_ilc_table_index() . ' WHERE post_id = %d AND dirty = 0', $post_id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);
		if ( ! $row || empty( $row['vector'] ) ) {
			return array();
		}

		$source_vector = $this->weight_vector( json_decode( $row['vector'], true ), $row['lang'] );
		if ( empty( $source_vector ) ) {
			return array();
		}

		$others = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_id, vector FROM ' . seos_ilc_table_index() . ' WHERE lang = %s AND dirty = 0 AND post_id != %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$row['lang'],
				$post_id
			),
			ARRAY_A
		);

		$scored = array();
		foreach ( $others as $other ) {
			$vector = json_decode( $other['vector'], true );
			if ( ! is_array( $vector ) || empty( $vector ) ) {
				continue;
			}
			$score = $this->cosine( $source_vector, $this->weight_vector( $vector, $row['lang'] ) );
			if ( $score > 0 ) {
				$scored[ (int) $other['post_id'] ] = $score;
			}
		}
		arsort( $scored );

		// Taxonomy boost only on the head of the ranking: term lookups are
		// the expensive part, the tail can't win anyway.
		$pool = array_slice( $scored, 0, max( self::RERANK_POOL_SIZE, $limit ), true );
		$pool = $this->apply_taxonomy_boost( $post_id, $pool );
		arsort( $pool );

		$candidates = array();
		foreach ( array_slice( $pool, 0, $limit, true ) as $candidate_id => $score ) {
			$candidates[] = array(
				'post_id' => $candidate_id,
				'score'   => round( $score, 6 ),
			);
		}
		return $candidates;
	}

	/**
	 * Convert a raw {term: tf} map into a normalized {term: tf*idf} map.
	 *
	 * @param array<string,int> $tf   Raw term frequencies.
	 * @param string            $lang Language (for corpus size).
	 * @return array<string,float>
	 */
	private function weight_vector( $tf, $lang ) {
		if ( ! is_array( $tf ) || empty( $tf ) ) {
			return array();
		}

		$idf      = $this->get_idf_map( array_keys( $tf ), $lang );
		$weighted = array();
		$norm     = 0.0;
		foreach ( $tf as $term => $count ) {
			$weight = $count * ( isset( $idf[ $term ] ) ? $idf[ $term ] : 0.0 );
			if ( $weight > 0 ) {
				$weighted[ $term ] = $weight;
				$norm             += $weight * $weight;
			}
		}
		if ( $norm <= 0 ) {
			return array();
		}
		$norm = sqrt( $norm );
		foreach ( $weighted as $term => $weight ) {
			$weighted[ $term ] = $weight / $norm;
		}
		return $weighted;
	}

	/**
	 * Dot product of two already-normalized sparse vectors.
	 *
	 * @param array<string,float> $a Vector A.
	 * @param array<string,float> $b Vector B.
	 * @return float
	 */
	private function cosine( $a, $b ) {
		if ( count( $b ) < count( $a ) ) {
			list( $a, $b ) = array( $b, $a );
		}
		$dot = 0.0;
		foreach ( $a as $term => $weight ) {
			if ( isset( $b[ $term ] ) ) {
				$dot += $weight * $b[ $term ];
			}
		}
		return $dot;
	}

	/**
	 * IDF values for a set of terms, cached per request.
	 *
	 * @param string[] $terms Terms.
	 * @param string   $lang  Language (corpus size scope).
	 * @return array<string,float>
	 */
	private function get_idf_map( $terms, $lang ) {
		global $wpdb;

		if ( null === $this->idf_cache ) {
			$this->idf_cache = array();
		}

		$missing = array();
		foreach ( $terms as $term ) {
			if ( ! isset( $this->idf_cache[ $term ] ) ) {
				$missing[] = $term;
			}
		}

		if ( ! empty( $missing ) ) {
			$corpus_size = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . seos_ilc_table_index() . ' WHERE lang = %s AND dirty = 0', $lang ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			);
			$corpus_size = max( $corpus_size, 1 );

			$in = implode( ',', array_fill( 0, count( $missing ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT term, df FROM ' . seos_ilc_table_terms() . " WHERE term IN ($in)", $missing ), ARRAY_A );

			$df_map = array();
			foreach ( $rows as $df_row ) {
				$df_map[ $df_row['term'] ] = (int) $df_row['df'];
			}
			foreach ( $missing as $term ) {
				$df = isset( $df_map[ $term ] ) ? max( 1, $df_map[ $term ] ) : 1;
				// Smoothed IDF, never negative.
				$this->idf_cache[ $term ] = log( 1 + ( $corpus_size / $df ) );
			}
		}

		return array_intersect_key( $this->idf_cache, array_fill_keys( $terms, true ) );
	}

	/**
	 * Boost candidates sharing taxonomy terms (categories act as clusters).
	 *
	 * @param int                $post_id Source post.
	 * @param array<int,float>   $scored  candidate_id => score.
	 * @return array<int,float>
	 */
	private function apply_taxonomy_boost( $post_id, $scored ) {
		$taxonomies = get_object_taxonomies( get_post_type( $post_id ) );
		$taxonomies = array_intersect( $taxonomies, apply_filters( 'seos_ilc_cluster_taxonomies', array( 'category', 'post_tag' ) ) );
		if ( empty( $taxonomies ) ) {
			return $scored;
		}

		$source_terms = wp_get_object_terms( $post_id, $taxonomies, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $source_terms ) || empty( $source_terms ) ) {
			return $scored;
		}

		foreach ( $scored as $candidate_id => $score ) {
			$candidate_terms = wp_get_object_terms( $candidate_id, $taxonomies, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $candidate_terms ) && array_intersect( $source_terms, $candidate_terms ) ) {
				$scored[ $candidate_id ] = $score * self::TAXONOMY_BOOST;
			}
		}
		return $scored;
	}
}
