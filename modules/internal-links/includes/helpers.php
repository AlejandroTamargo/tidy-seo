<?php
/**
 * Shared helper functions.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings with defaults.
 *
 * @return array
 */
function seos_ilc_get_settings() {
	$defaults = array(
		'post_types'           => array( 'post' ),
		'batch_size'           => 20,
		'suggestions_per_post' => 10,
		'min_score'            => 0.05,
		/* Sugerencias por parecido de contenido (TF-IDF). Apagadas: el
		 * enlazado se guía solo por las palabras clave de cada página. */
		'similar'              => 0,
	);
	$settings = get_option( 'seos_ilc_settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	return wp_parse_args( $settings, $defaults );
}

/**
 * Post types the plugin operates on.
 *
 * @return string[]
 */
function seos_ilc_get_post_types() {
	$settings   = seos_ilc_get_settings();
	$post_types = (array) $settings['post_types'];
	$post_types = array_filter( $post_types, 'post_type_exists' );
	return empty( $post_types ) ? array( 'post' ) : array_values( $post_types );
}

/**
 * Language of a post as a 2-letter-ish slug. Similarity is only computed
 * within the same language, so this must be stable per post.
 *
 * Supports Polylang and WPML, falls back to the site locale.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function seos_ilc_get_post_lang( $post_id ) {
	if ( function_exists( 'pll_get_post_language' ) ) {
		$lang = pll_get_post_language( $post_id, 'slug' );
		if ( $lang ) {
			return $lang;
		}
	}

	$wpml = apply_filters( 'wpml_post_language_details', null, $post_id );
	if ( is_array( $wpml ) && ! empty( $wpml['language_code'] ) ) {
		return $wpml['language_code'];
	}

	return substr( get_locale(), 0, 2 );
}

/**
 * Table name helpers.
 */
function seos_ilc_table_index() {
	global $wpdb;
	return $wpdb->prefix . 'seos_ilc_index';
}

function seos_ilc_table_links() {
	global $wpdb;
	return $wpdb->prefix . 'seos_ilc_links';
}

function seos_ilc_table_suggestions() {
	global $wpdb;
	return $wpdb->prefix . 'seos_ilc_suggestions';
}

function seos_ilc_table_terms() {
	global $wpdb;
	return $wpdb->prefix . 'seos_ilc_terms';
}

/**
 * Load an HTML fragment into a DOMDocument reliably (UTF-8 safe).
 *
 * @param string $html HTML fragment (no <html>/<body> wrapper needed).
 * @return DOMDocument|null
 */
function seos_ilc_dom_from_fragment( $html ) {
	if ( '' === trim( $html ) ) {
		return null;
	}
	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$loaded   = $dom->loadHTML(
		'<?xml encoding="utf-8"?><div id="ilc-root">' . $html . '</div>',
		LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
	);
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	return $loaded ? $dom : null;
}

/**
 * Serialize back the children of the #ilc-root wrapper created by
 * seos_ilc_dom_from_fragment().
 *
 * @param DOMDocument $dom Document created by seos_ilc_dom_from_fragment().
 * @return string
 */
function seos_ilc_dom_to_fragment( $dom ) {
	$root = $dom->getElementById( 'ilc-root' );
	if ( ! $root ) {
		return '';
	}
	$html = '';
	foreach ( $root->childNodes as $child ) {
		$html .= $dom->saveHTML( $child );
	}
	return $html;
}
