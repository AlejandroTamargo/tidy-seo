<?php
/* Pruebas de los fallos que encontró la revisión final. */

t( 'la comprobación de 301 aparta el archivo de la URL que pide', function () {
	$base = '/wp-content/uploads';
	$dir  = '/srv/web/wp-content/uploads';
	// WebP recomprimido en su sitio: el principal no cambia de nombre y sale del mapa,
	// así que el primer par es el original guardado aparte, que sigue existiendo.
	$pares = array(
		'/wp-content/uploads/2024/05/foto.webp'         => '/wp-content/uploads/2024/05/foto-scaled.webp',
		'/wp-content/uploads/2024/05/foto-1536x1024.webp' => '/wp-content/uploads/2024/05/foto-scaled.webp',
	);
	$viejos  = array( $dir . '/2024/05/foto-scaled.webp', $dir . '/2024/05/foto.webp', $dir . '/2024/05/foto-1536x1024.webp' );
	$creados = array( $dir . '/2024/05/foto-scaled.webp', $dir . '/2024/05/foto.webp' );
	igual(
		array( '/wp-content/uploads/2024/05/foto-1536x1024.webp', $dir . '/2024/05/foto-1536x1024.webp' ),
		seos_img_par_a_comprobar( $pares, $base, $dir, $viejos, $creados )
	);
	// Conversión normal: el principal viejo.
	$pares = array( '/wp-content/uploads/2024/05/a b.jpg' => '/wp-content/uploads/2024/05/a b.webp' );
	igual(
		array( '/wp-content/uploads/2024/05/a b.jpg', $dir . '/2024/05/a b.jpg' ),
		seos_img_par_a_comprobar( $pares, $base, $dir, array( $dir . '/2024/05/a b.jpg' ), array( $dir . '/2024/05/a b.webp' ) )
	);
	// Nada que se vaya a borrar: no hay nada que comprobar.
	igual( null, seos_img_par_a_comprobar( $pares, $base, $dir, array(), array() ) );
} );

t( 'nombres con espacios codificados y tildes sin codificar (esc_url)', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => '2024/05/Mi Foto ñ.jpg' ), array( 'file' => '2024/05/Mi Foto ñ.webp' ) );
	igual( '/wp-content/uploads/2024/05/Mi%20Foto%20ñ.webp', $m['/wp-content/uploads/2024/05/Mi%20Foto%20ñ.jpg'] ?? null );
	list( $v, $c ) = seos_img_reemplazar_valor( '<img src="https://x.es/wp-content/uploads/2024/05/Mi%20Foto%20ñ.jpg">', $m );
	igual( '<img src="https://x.es/wp-content/uploads/2024/05/Mi%20Foto%20ñ.webp">', $v );
	igual( true, $c );
	// Solo las formas reales van a la tabla de 301.
	igual( array( '/wp-content/uploads/2024/05/Mi Foto ñ.jpg' ), array_keys( seos_img_pares_redirect( $m ) ) );
} );

t( 'JSON con tildes escapadas (ñ), como guarda Elementor', function () {
	$m = seos_img_mapa_rutas( '/wp-content/uploads', array( 'file' => '2024/05/niño.jpg' ), array( 'file' => '2024/05/niño.webp' ) );
	// json_encode sin JSON_UNESCAPED_UNICODE: barras «\/» y la eñe como «ñ».
	$json = json_encode( array( 'url' => 'https://x.es/wp-content/uploads/2024/05/niño.jpg' ) );
	igual( false, strpos( $json, 'ñ' ) !== false ); // la prueba de verdad lleva la forma escapada
	list( $v, $c ) = seos_img_reemplazar_valor( $json, $m );
	igual( json_encode( array( 'url' => 'https://x.es/wp-content/uploads/2024/05/niño.webp' ) ), $v );
	igual( true, $c );
	igual( true, seos_img_contiene_ruta( $json, $m ) );
	igual( true, in_array( substr( json_encode( '2024/05/niño' ), 1, -1 ), seos_img_patrones( $m, '/wp-content/uploads' ), true ) );
} );

t( 'restaurar en orden: qué hacer con cada imagen de la copia', function () {
	// Su último cambio es de esta copia: se restaura.
	igual( '', seos_img_motivo_restaurar( 'b', 'b', 'a' ) );
	// Nunca se cambió, o en esta tanda se omitió y sigue con la marca de la anterior.
	igual( 'sin_cambio', seos_img_motivo_restaurar( '', 'b', '' ) );
	igual( 'sin_cambio', seos_img_motivo_restaurar( 'a', 'b', 'a' ) );
	// Después se cambió en otra tanda: hay que restaurar antes esa.
	igual( 'otra', seos_img_motivo_restaurar( 'c', 'b', 'a' ) );
	// Copias anteriores a este campo (sin tanda_anterior).
	igual( 'otra', seos_img_motivo_restaurar( 'a', 'b', null ) );
	igual( '', seos_img_motivo_restaurar( 'b', 'b', null ) );
} );
