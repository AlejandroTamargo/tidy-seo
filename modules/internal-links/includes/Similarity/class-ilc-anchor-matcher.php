<?php
/**
 * Finds the concrete sentence + anchor text inside a source post where a
 * link to the target post would make sense.
 *
 * Strategy: split the source into sentences, score each sentence by how many
 * of the target's top terms it contains, then pick the anchor inside the best
 * sentence — preferring an n-gram from the target's title over a lone term.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Anchor_Matcher {

	/** @var SEOS_ILC_Content_Extractor */
	private $extractor;

	/** @var SEOS_ILC_Tokenizer */
	private $tokenizer;

	public function __construct( SEOS_ILC_Content_Extractor $extractor, SEOS_ILC_Tokenizer $tokenizer ) {
		$this->extractor = $extractor;
		$this->tokenizer = $tokenizer;
	}

	/**
	 * @param WP_Post  $source       Source post.
	 * @param WP_Post  $target       Target post.
	 * @param string[] $target_terms Target's top TF-IDF terms.
	 * @return array{sentence:string, anchor:string}|null Null when nothing usable.
	 */
	public function find( $source, $target, $target_terms ) {
		$lang      = seos_ilc_get_post_lang( $source->ID );
		$sentences = $this->split_sentences( $this->extractor->plain_body( $source ) );
		if ( empty( $sentences ) || empty( $target_terms ) ) {
			return null;
		}

		$term_set = array_fill_keys( $target_terms, true );

		$best_sentence = '';
		$best_score    = 0;
		foreach ( $sentences as $sentence ) {
			if ( mb_strlen( $sentence, 'UTF-8' ) < 25 || mb_strlen( $sentence, 'UTF-8' ) > 400 ) {
				continue;
			}
			$tokens = $this->tokenizer->tokenize( $sentence, $lang );
			$hits   = 0;
			foreach ( array_unique( $tokens ) as $token ) {
				if ( isset( $term_set[ $token ] ) ) {
					$hits++;
				}
			}
			if ( $hits > $best_score ) {
				$best_score    = $hits;
				$best_sentence = $sentence;
			}
		}

		if ( $best_score < 1 ) {
			return null;
		}

		$anchor = $this->pick_anchor( $best_sentence, $target, $target_terms, $lang );
		if ( null === $anchor ) {
			return null;
		}

		return array(
			'sentence' => $best_sentence,
			'anchor'   => $anchor,
		);
	}

	/**
	 * Prefer the longest n-gram (3→1 words) from the target title that
	 * appears verbatim in the sentence; fall back to the best single term.
	 *
	 * @param string   $sentence     Candidate sentence.
	 * @param WP_Post  $target       Target post.
	 * @param string[] $target_terms Target top terms.
	 * @param string   $lang         Language slug.
	 * @return string|null
	 */
	private function pick_anchor( $sentence, $target, $target_terms, $lang ) {
		$sentence_lower = mb_strtolower( $sentence, 'UTF-8' );
		$title_tokens   = $this->tokenizer->tokenize( get_the_title( $target ), $lang );

		for ( $len = min( 3, count( $title_tokens ) ); $len >= 2; $len-- ) {
			$max_start = count( $title_tokens ) - $len;
			for ( $start = 0; $start <= $max_start; $start++ ) {
				$ngram = implode( ' ', array_slice( $title_tokens, $start, $len ) );
				$pos   = mb_strpos( $sentence_lower, $ngram );
				if ( false !== $pos ) {
					// Return with the original casing from the sentence.
					return mb_substr( $sentence, $pos, mb_strlen( $ngram, 'UTF-8' ) );
				}
			}
		}

		foreach ( $target_terms as $term ) {
			$pos = mb_strpos( $sentence_lower, $term );
			if ( false !== $pos ) {
				return mb_substr( $sentence, $pos, mb_strlen( $term, 'UTF-8' ) );
			}
		}

		return null;
	}

	/**
	 * @param string $text Plain text with newlines at block boundaries.
	 * @return string[]
	 */
	private function split_sentences( $text ) {
		$parts = preg_split( '/(?<=[.!?。…])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		return array_map( 'trim', $parts );
	}
}
