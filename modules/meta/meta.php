<?php
/**
 * Módulo «Títulos y metas» (siempre activo).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/vars.php';
require_once __DIR__ . '/resolver.php';
require_once __DIR__ . '/head.php';

if ( is_admin() ) {
	require_once __DIR__ . '/metabox.php';
	require_once __DIR__ . '/settings.php';
}
