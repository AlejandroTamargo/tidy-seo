<?php
/**
 * Contract every similarity engine must fulfil. The rest of the plugin only
 * talks to this interface, so swapping TF-IDF for embeddings is a new class,
 * not a rewrite.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface SEOS_ILC_Similarity_Engine {

	/**
	 * Candidate link targets for a post, best first.
	 *
	 * @param int $post_id Source post ID (must be indexed).
	 * @param int $limit   Max candidates.
	 * @return array<int, array{post_id:int, score:float}>
	 */
	public function get_candidates( $post_id, $limit );
}
