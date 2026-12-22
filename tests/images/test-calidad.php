<?php
/* Qué se toca y búsqueda de calidad (optimize-core.php). */

function seos_test_set() {
	return array( 'kb_aviso' => 200, 'max_px' => 2560, 'calidad' => 82, 'calidad_min' => 60 );
}

/* Codificador falso: los bytes salen de una fórmula y cada llamada se anota. */
function seos_test_codificador( $formula, &$llamadas ) {
	return function ( $calidad, $lado, $sin_perdida ) use ( $formula, &$llamadas ) {
		$llamadas[] = array( $calidad, $lado, $sin_perdida );
		$bytes = $formula( $calidad, $lado, $sin_perdida );
		if ( $bytes === null ) return null;
		return array( 'ruta' => 'tmp-' . count( $llamadas ), 'bytes' => $bytes );
	};
}

function seos_test_p( $extra = array() ) {
	return array_merge( array(
		'calidad' => 82, 'calidad_min' => 60, 'kb_max' => 300, 'lado' => 2000, 'lado_max' => 2560,
		'lado_min' => 1200, 'png' => false, 'bytes_original' => 2000000,
	), $extra );
}

t( 'webp dentro de límites no se toca', function () {
	igual( 'no', seos_img_debe_tocar( 'image/webp', 150 * 1024, 2000, 1000, seos_test_set() ) );
} );

t( 'webp pesado o enorme se recomprime', function () {
	igual( 'recomprimir', seos_img_debe_tocar( 'image/webp', 250 * 1024, 2000, 1000, seos_test_set() ) );
	igual( 'recomprimir', seos_img_debe_tocar( 'image/webp', 50 * 1024, 3000, 1000, seos_test_set() ) );
} );

t( 'gif y svg nunca', function () {
	igual( 'no', seos_img_debe_tocar( 'image/gif', 5000000, 3000, 3000, seos_test_set() ) );
	igual( 'no', seos_img_debe_tocar( 'image/svg+xml', 5000000, 3000, 3000, seos_test_set() ) );
} );

t( 'jpg y png siempre se convierten', function () {
	igual( 'convertir', seos_img_debe_tocar( 'image/jpeg', 50 * 1024, 800, 600, seos_test_set() ) );
	igual( 'convertir', seos_img_debe_tocar( 'image/png', 50 * 1024, 800, 600, seos_test_set() ) );
} );

t( 'baja calidad de 5 en 5 hasta llegar', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function ( $q ) { return $q * 4000; }, $ll ), seos_test_p() );
	igual( 72, $r['calidad'], 'calidad' );
	igual( 2000, $r['lado'], 'lado' );
	igual( true, $r['llega'], 'llega' );
	igual( 3, count( $ll ), 'llamadas' );
	igual( array( 'tmp-1', 'tmp-2' ), $r['descartes'], 'descartes' );
} );

t( 'si no llega, reduce lado con suelo 1200', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function ( $q, $lado ) { return 900000 + $lado; }, $ll ), seos_test_p() );
	igual( 1200, $r['lado'], 'lado' );
	igual( false, $r['llega'], 'llega' );
	igual( true, $r['mejora'], 'mejora' );
	$ultima = end( $ll );
	igual( 60, $ultima[0], 'las reducciones van con la calidad mínima' );
	igual( count( $ll ) - 1, count( $r['descartes'] ), 'todas menos la elegida' );
	igual( false, in_array( $r['ruta'], $r['descartes'], true ), 'la elegida no se descarta' );
} );

t( 'el lado empieza en el máximo permitido', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function () { return 1000; }, $ll ), seos_test_p( array( 'lado' => 4000 ) ) );
	igual( 2560, $ll[0][1], 'primera llamada' );
	igual( 2560, $r['lado'] );
} );

t( 'png prueba primero sin pérdida', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function ( $q, $l, $sp ) { return $sp ? 100000 : 50000; }, $ll ), seos_test_p( array( 'png' => true ) ) );
	igual( true, $r['sin_perdida'] );
	igual( 1, count( $ll ) );
} );

t( 'png sin soporte sin pérdida sigue con pérdida', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function ( $q, $l, $sp ) { return $sp ? null : 100000; }, $ll ), seos_test_p( array( 'png' => true ) ) );
	igual( false, $r['sin_perdida'] );
	igual( 82, $r['calidad'] );
	igual( array(), $r['descartes'] );
} );

t( 'sin mejora se marca', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function () { return 60000; }, $ll ), seos_test_p( array( 'bytes_original' => 50000 ) ) );
	igual( false, $r['mejora'] );
	igual( true, $r['llega'] );
} );

t( 'calidad forzada codifica una sola vez', function () {
	$ll = array();
	$r  = seos_img_buscar_calidad( seos_test_codificador( function () { return 900000; }, $ll ), seos_test_p( array( 'fija' => true, 'calidad' => 50 ) ) );
	igual( 1, count( $ll ) );
	igual( 50, $r['calidad'] );
	igual( false, $r['llega'] );
} );
