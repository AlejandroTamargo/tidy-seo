<?php
/**
 * Plugin orchestrator: wires services together and registers hooks.
 *
 * @package InternalLinkingChecker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEOS_ILC_Plugin {

	/** @var SEOS_ILC_Plugin|null */
	private static $instance = null;

	/** @var SEOS_ILC_Indexer */
	public $indexer;

	/** @var SEOS_ILC_Similarity_Engine */
	public $engine;

	/** @var SEOS_ILC_Anchor_Matcher */
	public $matcher;

	/** @var SEOS_ILC_Link_Parser */
	public $link_parser;

	/** @var SEOS_ILC_Link_Graph */
	public $link_graph;

	/** @var SEOS_ILC_Link_Inserter */
	public $link_inserter;

	/** @var SEOS_ILC_Scheduler */
	public $scheduler;

	/**
	 * @return SEOS_ILC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	private function boot() {
		$extractor = new SEOS_ILC_Content_Extractor();
		$tokenizer = new SEOS_ILC_Tokenizer();

		$this->indexer     = new SEOS_ILC_Indexer( $extractor, $tokenizer );
		$this->matcher     = new SEOS_ILC_Anchor_Matcher( $extractor, $tokenizer );
		$this->link_parser = new SEOS_ILC_Link_Parser();
		$this->link_graph  = new SEOS_ILC_Link_Graph();
		$this->link_inserter = new SEOS_ILC_Link_Inserter();

		/**
		 * The similarity engine is swappable: return any SEOS_ILC_Similarity_Engine
		 * implementation here (e.g. a future embeddings engine).
		 *
		 * @param SEOS_ILC_Similarity_Engine $engine Engine instance.
		 */
		$this->engine = apply_filters( 'seos_ilc_similarity_engine', new SEOS_ILC_TFIDF_Engine() );

		$this->scheduler = new SEOS_ILC_Scheduler( $this->indexer, $this->engine, $this->matcher, $this->link_parser );
		$this->scheduler->register_hooks();

		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'on_deleted_post' ) );

		if ( is_admin() ) {
			$dashboard = new SEOS_ILC_Dashboard( $this->link_graph, $this->scheduler );
			$dashboard->register_hooks();

			$settings = new SEOS_ILC_Settings();
			$settings->register_hooks();

			$editor_panel = new SEOS_ILC_Editor_Panel( $this->link_inserter, $this->scheduler );
			$editor_panel->register_hooks();
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'tidy-seo', false, dirname( plugin_basename( SEOS_ILC_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Keep the index and the link graph fresh on save. The (cheap) link
	 * parse runs inline; the (expensive) reindex is deferred to the queue.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, seos_ilc_get_post_types(), true ) ) {
			return;
		}

		if ( 'publish' === $post->post_status ) {
			$this->indexer->mark_dirty( $post_id );
			$this->link_parser->parse_post( $post_id );
		} else {
			$this->indexer->remove_post( $post_id );
		}
	}

	/**
	 * @param int $post_id Post ID.
	 */
	public function on_deleted_post( $post_id ) {
		$this->indexer->remove_post( $post_id );
	}
}
