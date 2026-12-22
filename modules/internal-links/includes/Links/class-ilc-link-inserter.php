<?php
/**
 * Inserts a suggested link into post content without breaking it.
 *
 * Safety rules (non-negotiable):
 *  - Never regex over HTML: DOMDocument for markup, parse_blocks for Gutenberg.
 *  - Gutenberg: only touch core/paragraph blocks; round-trip check first —
 *    if serialize(parse(content)) !== content we abort and flag as manual.
 *  - The anchor must sit in a text node NOT inside an <a>, a heading, code,
 *    a button or a shortcode, and must be a whole word or phrase («red»
 *    never matches inside «pared»).
 *  - wp_update_post creates a revision, so every insertion is reversible.
 *
 * Las palabras clave necesitan enlazar UNA aparición concreta (la que no
 * forma parte de otra palabra clave más larga): segments() da el texto en
 * el mismo orden en que lo recorre insert(), y $nth dice cuántas
 * apariciones válidas saltarse antes de enlazar.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Link_Inserter {

	/**
	 * Insert a link into a post.
	 *
	 * @param int    $source_post_id Source post.
	 * @param int    $target_post_id Target post (href = its permalink).
	 * @param string $anchor         Anchor text to wrap (case-insensitive, whole words).
	 * @param int    $nth            Valid occurrences to skip before linking (0 = first).
	 * @return true|WP_Error
	 */
	public function insert( $source_post_id, $target_post_id, $anchor, $nth = 0 ) {
		$post = get_post( $source_post_id );
		if ( ! $post ) {
			return new WP_Error( 'seos_ilc_no_post', __( 'No se encuentra la entrada de origen.', 'tidy-seo' ) );
		}

		$href = get_permalink( $target_post_id );
		if ( ! $href ) {
			return new WP_Error( 'seos_ilc_no_target', __( 'No se encuentra la página de destino.', 'tidy-seo' ) );
		}

		$content = $post->post_content;
		$skip    = max( 0, (int) $nth );

		if ( has_blocks( $content ) ) {
			$new_content = $this->insert_into_blocks( $content, $anchor, $href, $skip );
		} else {
			$new_content = $this->insert_into_html( $content, $anchor, $href, $skip );
		}

		if ( is_wp_error( $new_content ) ) {
			return $new_content;
		}

		$result = wp_update_post(
			array(
				'ID'           => $source_post_id,
				// wp_update_post() hace wp_unslash(): sin esto se pierden las
				// barras de los atributos de bloque (las comillas escapadas
				// en unicode) y del código.
				'post_content' => wp_slash( $new_content ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Texto donde se puede poner un enlace, en el orden en que lo recorre
	 * insert(). Cada elemento es el texto de un nodo.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	public function segments( $content ) {
		$out = array();
		if ( has_blocks( $content ) ) {
			$this->collect_block_segments( parse_blocks( $content ), $out );
		} else {
			$this->collect_html_segments( $content, $out );
		}
		return $out;
	}

	/**
	 * Apariciones válidas de $anchor en un texto: palabra o frase entera, sin
	 * mirar mayúsculas, y fuera de un shortcode. Devuelve los desplazamientos
	 * en BYTES de cada una.
	 *
	 * @param string $text   Text node value.
	 * @param string $anchor Anchor.
	 * @return int[]
	 */
	public static function matches( $text, $anchor ) {
		$anchor = trim( (string) $anchor );
		if ( '' === $anchor || ! preg_match_all( self::pattern( $anchor ), (string) $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $hit ) {
			if ( ! self::in_shortcode( $text, $hit[1] ) ) {
				$out[] = $hit[1];
			}
		}
		return $out;
	}

	/**
	 * @param string $anchor Anchor.
	 * @return string
	 */
	public static function pattern( $anchor ) {
		return '/(?<![\p{L}\p{N}_])' . preg_quote( trim( $anchor ), '/' ) . '(?![\p{L}\p{N}_])/iu';
	}

	/**
	 * ¿Cae la posición dentro de [shortcode …]? Un enlace ahí lo rompería.
	 *
	 * @param string $text Text.
	 * @param int    $pos  Byte offset.
	 * @return bool
	 */
	public static function in_shortcode( $text, $pos ) {
		$before = substr( $text, 0, $pos );
		$open   = strrpos( $before, '[' );
		return false !== $open && ( false === strrpos( $before, ']' ) || strrpos( $before, ']' ) < $open );
	}

	/**
	 * @param array $blocks Blocks.
	 * @param array $out    Segments (by reference).
	 */
	private function collect_block_segments( $blocks, &$out ) {
		foreach ( $blocks as $block ) {
			if ( 'core/paragraph' === $block['blockName'] && ! empty( $block['innerHTML'] ) ) {
				$this->collect_html_segments( $block['innerHTML'], $out );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->collect_block_segments( $block['innerBlocks'], $out );
			}
		}
	}

	/**
	 * @param string $html HTML.
	 * @param array  $out  Segments (by reference).
	 */
	private function collect_html_segments( $html, &$out ) {
		$dom = seos_ilc_dom_from_fragment( $html );
		if ( ! $dom ) {
			return;
		}
		foreach ( $this->text_nodes( $dom ) as $node ) {
			$out[] = $node->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		}
	}

	/**
	 * Nodos de texto donde se puede enlazar.
	 *
	 * @param DOMDocument $dom Document.
	 * @return DOMNodeList|array
	 */
	private function text_nodes( $dom ) {
		$fuera = array( 'a', 'script', 'style', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'button', 'textarea', 'select', 'figcaption' );
		$cond  = implode( ' and ', array_map( function ( $t ) { return 'not(ancestor::' . $t . ')'; }, $fuera ) );
		$nodes = ( new DOMXPath( $dom ) )->query( '//text()[' . $cond . ']' );
		return false === $nodes ? array() : $nodes;
	}

	/**
	 * @param string $content Block content.
	 * @param string $anchor  Anchor text.
	 * @param string $href    Link URL.
	 * @param int    $skip    Valid occurrences still to skip (by reference).
	 * @return string|WP_Error
	 */
	private function insert_into_blocks( $content, $anchor, $href, &$skip ) {
		$blocks = parse_blocks( $content );

		// Round-trip check: refuse to touch content we can't re-serialize
		// byte-identical. Anything else risks corrupting the post.
		if ( serialize_blocks( $blocks ) !== $content ) {
			return new WP_Error(
				'seos_ilc_roundtrip',
				__( 'Este contenido no se puede modificar automáticamente sin riesgo. Pon el enlace a mano.', 'tidy-seo' )
			);
		}

		$inserted = $this->walk_blocks( $blocks, $anchor, $href, $skip );
		if ( ! $inserted ) {
			return new WP_Error(
				'seos_ilc_anchor_not_found',
				__( 'El texto del enlace no está en ningún párrafo editable. Pon el enlace a mano.', 'tidy-seo' )
			);
		}

		return serialize_blocks( $blocks );
	}

	/**
	 * Depth-first walk; modifies $blocks in place. Returns true after the
	 * first successful insertion.
	 *
	 * @param array  $blocks Blocks (by reference).
	 * @param string $anchor Anchor text.
	 * @param string $href   Link URL.
	 * @param int    $skip   Valid occurrences still to skip (by reference).
	 * @return bool
	 */
	private function walk_blocks( &$blocks, $anchor, $href, &$skip ) {
		foreach ( $blocks as &$block ) {
			if ( 'core/paragraph' === $block['blockName'] && ! empty( $block['innerHTML'] ) ) {
				$new_html = $this->insert_into_html( $block['innerHTML'], $anchor, $href, $skip );
				if ( ! is_wp_error( $new_html ) ) {
					$block['innerHTML']    = $new_html;
					$block['innerContent'] = array( $new_html );
					return true;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && $this->walk_blocks( $block['innerBlocks'], $anchor, $href, $skip ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * DOM-based insertion into an HTML fragment: finds the occurrence of the
	 * anchor (after skipping $skip valid ones) in an eligible text node,
	 * splits the node and wraps the match.
	 *
	 * @param string $html   HTML fragment.
	 * @param string $anchor Anchor text.
	 * @param string $href   Link URL.
	 * @param int    $skip   Valid occurrences still to skip (by reference).
	 * @return string|WP_Error
	 */
	private function insert_into_html( $html, $anchor, $href, &$skip ) {
		$dom = seos_ilc_dom_from_fragment( $html );
		if ( ! $dom ) {
			return new WP_Error( 'seos_ilc_dom', __( 'No se ha podido leer el contenido.', 'tidy-seo' ) );
		}

		foreach ( $this->text_nodes( $dom ) as $node ) {
			$text = $node->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			foreach ( self::matches( $text, $anchor ) as $pos ) {
				if ( $skip > 0 ) {
					$skip--;
					continue;
				}
				preg_match( self::pattern( $anchor ), $text, $m, 0, $pos );
				$len    = strlen( $m[0] );
				$before = substr( $text, 0, $pos );
				$match  = substr( $text, $pos, $len );
				$after  = substr( $text, $pos + $len );

				$link = $dom->createElement( 'a' );
				$link->setAttribute( 'href', esc_url_raw( $href ) );
				$link->appendChild( $dom->createTextNode( $match ) );

				$parent = $node->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				$parent->insertBefore( $dom->createTextNode( $before ), $node );
				$parent->insertBefore( $link, $node );
				$node->nodeValue = $after; // phpcs:ignore WordPress.NamingConventions.ValidVariableName

				return seos_ilc_dom_to_fragment( $dom );
			}
		}

		return new WP_Error(
			'seos_ilc_anchor_not_found',
			__( 'El texto del enlace no está fuera de otro enlace, título o código.', 'tidy-seo' )
		);
	}
}
