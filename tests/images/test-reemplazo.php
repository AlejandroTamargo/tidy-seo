<?php
/* Mapa de rutas y reemplazo (optimize-core.php). */

function seos_test_meta_viejo() {
	return array(
		'file'           => '2024/05/foto-scaled.jpg',
		'original_image' => 'foto.jpg',
		'sizes'          => array(
			'thumbnail' => array( 'file' => 'foto-150x150.jpg' ),
			'medium'    => array( 'file' => 'foto-300x200.jpg' ),
		),
	);
}

function seos_test_meta_nuevo() {
	return array(
		'file'  => '2024/05/foto.webp',
		'sizes' => array( 'thumbnail' => array( 'file' => 'foto-150x150.webp' ) ),
	);
}

function seos_test_mapa() {
	return seos_img_mapa_rutas( '/wp-content/uploads', seos_test_meta_viejo(), seos_test_meta_nuevo() );
}

t( 'mapa principal, scaled, original y tamaños', function () {
	$b = '/wp-content/uploads/2024/05/';
	igual( array(
		$b . 'foto-scaled.jpg'  => $b . 'foto.webp',
		$b . 'foto.jpg'         => $b . 'foto.webp',
		$b . 'foto-150x150.jpg' => $b . 'foto-150x150.webp',
		$b . 'foto-300x200.jpg' => $b . 'foto.webp',
	), seos_test_mapa() );
} );

t( 'mapa incluye forma codificada', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => '2024/05/mi foto.jpg' ), array( 'file' => '2024/05/mi foto.webp' ) );
	igual( '/wp-content/uploads/2024/05/mi%20foto.webp', $m['/wp-content/uploads/2024/05/mi%20foto.jpg'] ?? null );
	igual( '/wp-content/uploads/2024/05/mi foto.webp', $m['/wp-content/uploads/2024/05/mi foto.jpg'] ?? null );
} );

t( 'mapa sin carpeta de año', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => 'foto.jpg' ), array( 'file' => 'foto.webp' ) );
	igual( array( '/wp-content/uploads/foto.jpg' => '/wp-content/uploads/foto.webp' ), $m );
} );

t( 'reemplaza http, https y relativa', function () {
	$html = '<img src="http://a.com/wp-content/uploads/2024/05/foto.jpg"> <img src="https://a.com/wp-content/uploads/2024/05/foto-150x150.jpg"> <img src="/wp-content/uploads/2024/05/foto.jpg">';
	list( $nuevo, $cambiado ) = seos_img_reemplazar_valor( $html, seos_test_mapa() );
	igual( '<img src="http://a.com/wp-content/uploads/2024/05/foto.webp"> <img src="https://a.com/wp-content/uploads/2024/05/foto-150x150.webp"> <img src="/wp-content/uploads/2024/05/foto.webp">', $nuevo );
	igual( true, $cambiado );
} );

t( 'no toca nombres parecidos', function () {
	$html = '<img src="/wp-content/uploads/2024/05/mifoto.jpg">';
	list( $nuevo, $cambiado ) = seos_img_reemplazar_valor( $html, seos_test_mapa() );
	igual( $html, $nuevo );
	igual( false, $cambiado );
} );

t( 'barras escapadas', function () {
	$json = '{"url":"https:\/\/a.com\/wp-content\/uploads\/2024\/05\/foto.jpg"}';
	list( $nuevo ) = seos_img_reemplazar_valor( $json, seos_test_mapa() );
	igual( '{"url":"https:\/\/a.com\/wp-content\/uploads\/2024\/05\/foto.webp"}', $nuevo );
} );

t( 'serializado con array', function () {
	$v = serialize( array( 'img' => '/wp-content/uploads/2024/05/foto.jpg', 'n' => 3, 'sub' => array( 'x' => 'https://a.com/wp-content/uploads/2024/05/foto-150x150.jpg' ) ) );
	list( $nuevo, $cambiado, $objeto ) = seos_img_reemplazar_valor( $v, seos_test_mapa() );
	$d = unserialize( $nuevo );
	igual( '/wp-content/uploads/2024/05/foto.webp', $d['img'] );
	igual( 'https://a.com/wp-content/uploads/2024/05/foto-150x150.webp', $d['sub']['x'] );
	igual( 3, $d['n'] );
	igual( true, $cambiado );
	igual( false, $objeto );
} );

t( 'serializado con objeto no se toca', function () {
	$o = new stdClass();
	$o->img = '/wp-content/uploads/2024/05/foto.jpg';
	$v = serialize( $o );
	list( $nuevo, $cambiado, $objeto ) = seos_img_reemplazar_valor( $v, seos_test_mapa() );
	igual( $v, $nuevo );
	igual( false, $cambiado );
	igual( true, $objeto );
} );

t( 'valores que no son texto', function () {
	list( $nuevo, $cambiado ) = seos_img_reemplazar_valor( null, seos_test_mapa() );
	igual( null, $nuevo );
	igual( false, $cambiado );
} );

t( 'patrones de búsqueda en la base de datos', function () {
	igual( array( '2024/05/foto', '2024\/05\/foto' ), seos_img_patrones( seos_test_mapa(), '/wp-content/uploads' ) );
} );

t( 'patrones con espacios', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => '2024/05/mi foto.jpg' ), array( 'file' => '2024/05/mi foto.webp' ) );
	igual( array( '2024/05/mi foto', '2024\/05\/mi foto', '2024/05/mi%20foto', '2024\/05\/mi%20foto' ), seos_img_patrones( $m, '/wp-content/uploads' ) );
} );

t( 'pares de 301 sin duplicados codificados', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => '2024/05/mi foto.jpg' ), array( 'file' => '2024/05/mi foto.webp' ) );
	igual( array( '/wp-content/uploads/2024/05/mi foto.jpg' => '/wp-content/uploads/2024/05/mi foto.webp' ), seos_img_pares_redirect( $m ) );
	igual( seos_test_mapa(), seos_img_pares_redirect( seos_test_mapa() ) );
} );
