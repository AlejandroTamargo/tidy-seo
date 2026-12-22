<?php
/**
 * Pruebas de Tidy SEO sin WordPress: lógica pura.
 *   php tests/run.php
 * Ejecuta todos los test-*.php de tests/ y sus carpetas. Sale con código 1 si alguna falla.
 */
require __DIR__ . '/bootstrap.php';

$GLOBALS['seos_tests'] = array();

function t( $nombre, $fn ) {
	$GLOBALS['seos_tests'][] = array( $nombre, $fn );
}

function igual( $esperado, $real, $msg = '' ) {
	if ( $esperado !== $real ) {
		throw new Exception( ( $msg ? $msg . ': ' : '' ) . 'esperaba ' . var_export( $esperado, true ) . ', llegó ' . var_export( $real, true ) );
	}
}

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( __DIR__, FilesystemIterator::SKIP_DOTS ) );
$archivos = array();
foreach ( $it as $f ) {
	if ( preg_match( '/^test-.*\.php$/', $f->getFilename() ) ) $archivos[] = $f->getPathname();
}
sort( $archivos );
foreach ( $archivos as $a ) require $a;

$fallos = 0;
foreach ( $GLOBALS['seos_tests'] as $test ) {
	list( $nombre, $fn ) = $test;
	$GLOBALS['seos_test_options'] = array();
	try {
		$fn();
		echo "OK     $nombre\n";
	} catch ( Throwable $e ) {
		$fallos++;
		echo "FALLA  $nombre\n       " . $e->getMessage() . "\n";
	}
}
echo "\n" . ( count( $GLOBALS['seos_tests'] ) - $fallos ) . '/' . count( $GLOBALS['seos_tests'] ) . " correctas\n";
exit( $fallos ? 1 : 0 );
