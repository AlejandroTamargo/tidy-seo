<?php
/**
 * Turns a post into clean, weighted plain text ready for tokenization.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Content_Extractor {

	/**
	 * Extract the analyzable parts of a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array{title:string, headings:string[], body:string, weighted:string}
	 */
	public function extract( $post ) {
		$title = get_the_title( $post );
		$raw   = (string) $post->post_content;

		// Drop block delimiters but keep their inner HTML, then shortcodes.
		$html = preg_replace( '/<!--.*?-->/s', '', $raw );
		$html = strip_shortcodes( $html );

		$headings = $this->extract_headings( $html );
		$body     = $this->to_plain_text( $html );

		// Title x3 and headings x2: they carry the topical signal.
		$weighted = trim(
			str_repeat( ' ' . $title, 3 ) .
			str_repeat( ' ' . implode( ' ', $headings ), 2 ) .
			' ' . $body
		);

		return array(
			'title'    => $title,
			'headings' => $headings,
			'body'     => $body,
			'weighted' => $weighted,
		);
	}

	/**
	 * Plain-text body of a post, for sentence-level anchor matching.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public function plain_body( $post ) {
		$html = preg_replace( '/<!--.*?-->/s', '', (string) $post->post_content );
		$html = strip_shortcodes( $html );
		return $this->to_plain_text( $html );
	}

	/**
	 * @param string $html HTML.
	 * @return string[]
	 */
	private function extract_headings( $html ) {
		$headings = array();
		if ( preg_match_all( '/<h[23][^>]*>(.*?)<\/h[23]>/is', $html, $matches ) ) {
			foreach ( $matches[1] as $heading ) {
				$text = trim( wp_strip_all_tags( $heading ) );
				if ( '' !== $text ) {
					$headings[] = $text;
				}
			}
		}
		return $headings;
	}

	/**
	 * @param string $html HTML.
	 * @return string
	 */
	private function to_plain_text( $html ) {
		// Keep sentence boundaries: block-level closings become breaks.
		$html = preg_replace( '/<\/(p|div|li|h[1-6]|blockquote|td|figcaption)>/i', "$0\n", $html );
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/[ \t]+/', ' ', $text );
		$text = preg_replace( '/\n{2,}/', "\n", $text );
		return trim( $text );
	}
}
