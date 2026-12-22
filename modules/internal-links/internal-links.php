<?php
/**
 * Módulo «Enlazado interno».
 *
 * Es Internal Linking Checker 0.1.0 dentro de la suite, con los prefijos
 * ILC_ → SEOS_ILC_ e ilc_ → seos_ilc_ (clases, funciones, ganchos, cron,
 * opciones y tablas), para poder convivir con el plugin original durante
 * la migración. Pendiente de pulir: ver PROYECTO.md.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SEOS_ILC_VERSION',     '0.1.0' );
define( 'SEOS_ILC_DB_VERSION',  '1' );
define( 'SEOS_ILC_PLUGIN_FILE', SEOS_FILE );
define( 'SEOS_ILC_PLUGIN_DIR',  __DIR__ . '/' );
define( 'SEOS_ILC_PLUGIN_URL',  SEOS_URL . 'modules/internal-links/' );

$seos_ilc = SEOS_ILC_PLUGIN_DIR . 'includes/';
require_once $seos_ilc . 'helpers.php';
require_once $seos_ilc . 'class-ilc-activator.php';
require_once $seos_ilc . 'Indexer/class-ilc-content-extractor.php';
require_once $seos_ilc . 'Indexer/class-ilc-tokenizer.php';
require_once $seos_ilc . 'Indexer/class-ilc-indexer.php';
require_once $seos_ilc . 'Similarity/interface-ilc-similarity-engine.php';
require_once $seos_ilc . 'Similarity/class-ilc-tfidf-engine.php';
require_once $seos_ilc . 'Similarity/class-ilc-anchor-matcher.php';
require_once $seos_ilc . 'Links/class-ilc-link-parser.php';
require_once $seos_ilc . 'Links/class-ilc-link-graph.php';
require_once $seos_ilc . 'Links/class-ilc-link-inserter.php';
require_once $seos_ilc . 'Cron/class-ilc-scheduler.php';
require_once $seos_ilc . 'Admin/class-ilc-dashboard.php';
require_once $seos_ilc . 'Admin/class-ilc-settings.php';
require_once $seos_ilc . 'Admin/class-ilc-editor-panel.php';
require_once $seos_ilc . 'class-ilc-plugin.php';
require_once $seos_ilc . 'keyword-links.php';
unset( $seos_ilc );

/* El módulo se carga en plugins_loaded (prioridad 5): el arranque va en
 * la 10, como en el plugin original. */
add_action( 'plugins_loaded', array( 'SEOS_ILC_Plugin', 'instance' ) );

function seos_ilc_module_activate() {
	/* Arrancado antes de activar: el intervalo de cron propio lo registra
	 * el planificador, y sin él wp_schedule_event no programaría nada. */
	SEOS_ILC_Plugin::instance();
	SEOS_ILC_Activator::activate();
}

function seos_ilc_module_deactivate() {
	SEOS_ILC_Activator::deactivate();
}
