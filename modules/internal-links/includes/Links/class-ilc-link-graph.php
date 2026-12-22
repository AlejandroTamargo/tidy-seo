<?php
/**
 * Read-side of the link graph: orphans, sinks, anchor report, stats.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Link_Graph {

	/**
	 * Published posts of the configured types with zero incoming internal links.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, object{ID:int, post_title:string}>
	 */
	public function get_orphans( $limit = 50 ) {
		global $wpdb;

		$post_types = seos_ilc_get_post_types();
		$in         = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$links      = seos_ilc_table_links();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title
				 FROM {$wpdb->posts} p
				 LEFT JOIN $links l ON l.target_post_id = p.ID
				 WHERE p.post_status = 'publish' AND p.post_type IN ($in) AND l.id IS NULL
				 ORDER BY p.post_date DESC
				 LIMIT %d",
				array_merge( $post_types, array( $limit ) )
			)
		);
	}

	/**
	 * Anchor texts used for a given target post (over-optimization check).
	 *
	 * @param int $post_id Target post ID.
	 * @return array<int, object{anchor_text:string, uses:int}>
	 */
	public function get_anchor_report( $post_id ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT anchor_text, COUNT(*) AS uses FROM ' . seos_ilc_table_links() . ' WHERE target_post_id = %d GROUP BY anchor_text ORDER BY uses DESC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$post_id
			)
		);
	}

	/**
	 * Headline numbers for the dashboard.
	 *
	 * @return array{indexed:int, dirty:int, links:int, orphans:int, pending_suggestions:int, avg_outlinks:float}
	 */
	public function get_stats() {
		global $wpdb;

		$index       = seos_ilc_table_index();
		$links       = seos_ilc_table_links();
		$suggestions = seos_ilc_table_suggestions();

		$indexed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $index WHERE dirty = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dirty   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $index WHERE dirty = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $links" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $suggestions WHERE status = 'pending'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'indexed'             => $indexed,
			'dirty'               => $dirty,
			'links'               => $total,
			'orphans'             => count( $this->get_orphans( 500 ) ),
			'pending_suggestions' => $pending,
			'avg_outlinks'        => $indexed > 0 ? round( $total / $indexed, 1 ) : 0.0,
		);
	}
}
