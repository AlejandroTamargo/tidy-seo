<?php
/**
 * Unicode-aware tokenizer with per-language stopwords (ES, EN, KO).
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Tokenizer {

	/** @var array<string, array<string,true>> */
	private $stopwords = array();

	/**
	 * Tokenize text and return term frequencies.
	 *
	 * @param string $text Plain text.
	 * @param string $lang Language slug ('es', 'en', 'ko', ...).
	 * @return array<string,int> term => count, sorted by count desc.
	 */
	public function term_frequencies( $text, $lang ) {
		$tokens = $this->tokenize( $text, $lang );
		$freq   = array();
		foreach ( $tokens as $token ) {
			$freq[ $token ] = isset( $freq[ $token ] ) ? $freq[ $token ] + 1 : 1;
		}
		arsort( $freq );
		return $freq;
	}

	/**
	 * @param string $text Plain text.
	 * @param string $lang Language slug.
	 * @return string[]
	 */
	public function tokenize( $text, $lang ) {
		$text = mb_strtolower( $text, 'UTF-8' );

		// Split on anything that is not a letter or a number (unicode-aware).
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		$stop   = $this->get_stopwords( $lang );
		$tokens = array();
		foreach ( $parts as $part ) {
			if ( mb_strlen( $part, 'UTF-8' ) < 2 ) {
				continue;
			}
			if ( is_numeric( $part ) ) {
				continue;
			}
			if ( isset( $stop[ $part ] ) ) {
				continue;
			}
			$tokens[] = $part;
		}
		return $tokens;
	}

	/**
	 * @param string $lang Language slug.
	 * @return array<string,true>
	 */
	private function get_stopwords( $lang ) {
		$lang = substr( $lang, 0, 2 );
		if ( isset( $this->stopwords[ $lang ] ) ) {
			return $this->stopwords[ $lang ];
		}

		$lists = array(
			'es' => 'el la los las un una unos unas de del al a ante bajo cabe con contra desde durante en entre hacia hasta mediante para por segun sin sobre tras y e ni o u pero aunque sino que como cuando donde quien cual cuyo si no mas menos muy mucho mucha muchos muchas poco poca pocos pocas tan tanto tanta este esta estos estas ese esa esos esas aquel aquella aquellos aquellas mi tu su mis tus sus nuestro nuestra nuestros nuestras vuestro vuestra lo le les se me te nos os yo el ella ellos ellas nosotros vosotros usted ustedes es son era eran fue fueron ser estar esta estan estaba estaban estuvo hay habia han ha he hemos has hablar tiene tienen tenia tener hace hacen hacia hecho puede pueden podia poder debe deben ya tambien solo asi entonces ademas despues antes ahora aqui alli alla algo alguien nada nadie cada todo toda todos todas otro otra otros otras mismo misma vez veces ejemplo parte forma manera caso',
			'en' => 'the a an and or but if then else when where who whom whose which that this these those of in on at by for with about against between into through during before after above below to from up down out off over under again further once here there all any both each few more most other some such no nor not only own same so than too very can will just should now is are was were be been being have has had having do does did doing would could may might must shall it its it\'s im i you he she we they them their your my his her our us me',
			'ko' => '있다 없다 하다 되다 이다 아니다 것 수 등 및 또는 그리고 하지만 그러나 그래서 때문 위해 대해 통해 부터 까지 에서 에게 으로 로 은 는 이 가 을 를 의 에 와 과 도 만 요 죠 니다 습니다 입니다 합니다 있습니다 없습니다 됩니다 그 이 저 우리 저희 당신 여기 거기 저기 오늘 지금 매우 아주 좀 더 덜 잘 못 안 왜 어떻게 무엇 누구 언제 어디',
		);

		$words = isset( $lists[ $lang ] ) ? $lists[ $lang ] : '';
		/**
		 * Filter the stopword list for a language.
		 *
		 * @param string[] $words Stopwords.
		 * @param string   $lang  Language slug.
		 */
		$words = apply_filters( 'seos_ilc_stopwords', preg_split( '/\s+/', $words, -1, PREG_SPLIT_NO_EMPTY ), $lang );

		$this->stopwords[ $lang ] = array_fill_keys( $words, true );
		return $this->stopwords[ $lang ];
	}
}
