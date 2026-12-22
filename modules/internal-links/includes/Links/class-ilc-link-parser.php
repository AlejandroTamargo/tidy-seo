<?php
/**
 * Extracts the internal links a post already contains and stores them in the
 * links table (source -> target -> anchor).
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Link_Parser {

	/**
	 * Re-parse a post's outgoing internal links and refresh its rows.
	 *
	 * @param int $post_id Post ID.
	 */
	public function parse_post( $post_id ) {
		global $wpdb;

		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$links = $this->extract_links( $post->post_content );

		$wpdb->delete( seos_ilc_table_links(), array( 'source_post_id' => $post_id ), array( '%d' ) );
		$table = seos_ilc_table_links();
		foreach ( $links as $link ) {
			if ( null === $link['target_post_id'] ) {
				$wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"INSERT INTO $table (source_post_id, target_post_id, target_url, anchor_text) VALUES (%d, NULL, %s, %s)",
						$post_id,
						$link['url'],
						mb_substr( $link['anchor'], 0, 512 )
					)
				);
			} else {
				$wpdb->insert(
					$table,
					array(
						'source_post_id' => $post_id,
						'target_post_id' => $link['target_post_id'],
						'target_url'     => $link['url'],
						'anchor_text'    => mb_substr( $link['anchor'], 0, 512 ),
					),
					array( '%d', '%d', '%s', '%s' )
				);
			}
		}
	}

	/**
	 * @param string $content Raw post content.
	 * @return array<int, array{url:string, anchor:string, target_post_id:int|null}>
	 */
	public function extract_links( $content ) {
		$dom = seos_ilc_dom_from_fragment( $content );
		if ( ! $dom ) {
			return array();
		}

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$links     = array();

		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( $a->getAttribute( 'href' ) );
			if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) ) {
				continue;
			}

			$is_internal = false;
			if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
				$is_internal = true;
				$href        = home_url( $href );
			} else {
				$host = wp_parse_url( $href, PHP_URL_HOST );
				if ( $host && strtolower( $host ) === strtolower( (string) $home_host ) ) {
					$is_internal = true;
				}
			}
			if ( ! $is_internal ) {
				continue;
			}

			$target_id = url_to_postid( $href );

			$links[] = array(
				'url'            => $href,
				'anchor'         => trim( $a->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				'target_post_id' => $target_id > 0 ? $target_id : null,
			);
		}

		return $links;
	}

	/**
	 * Target post IDs already linked from a source post.
	 *
	 * @param int $post_id Source post ID.
	 * @return int[]
	 */
	public function get_linked_targets( $post_id ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT target_post_id FROM ' . seos_ilc_table_links() . ' WHERE source_post_id = %d AND target_post_id IS NOT NULL', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$post_id
				)
			)
		);
	}
}
