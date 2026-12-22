<?php
/* Tandas, límites de subida, rutas seguras y rutas de imagen (optimize-core.php). */

t( 'tandas respetan límite y máximo', function () {
	igual( array( array( 1, 2 ), array( 3 ) ), seos_img_tandas( array( 1 => 40, 2 => 40, 3 => 40 ), 100 ) );
	$t = seos_img_tandas( array_fill_keys( range( 1, 150 ), 1 ), 1000 );
	igual( 2, count( $t ) );
	igual( 100, count( $t[0] ) );
	igual( 50, count( $t[1] ) );
} );

t( 'imagen enorme va sola', function () {
	igual( array( array( 1 ), array( 2 ), array( 3 ) ), seos_img_tandas( array( 1 => 10, 2 => 500, 3 => 10 ), 100 ) );
} );

t( 'tandas vacías', function () {
	igual( array(), seos_img_tandas( array(), 100 ) );
} );

t( 'bytes ini', function () {
	igual( 67108864, seos_img_bytes_ini( '64M' ) );
	igual( 1073741824, seos_img_bytes_ini( '1G' ) );
	igual( 524288, seos_img_bytes_ini( '512k' ) );
	igual( PHP_INT_MAX, seos_img_bytes_ini( '0' ) );
	igual( 1500, seos_img_bytes_ini( '1500' ) );
} );

t( 'zip slip', function () {
	$base = '/srv/web/wp-content/uploads';
	foreach ( array( '../wp-config.php', '/etc/passwd', '2024/../../x.jpg', 'a\\b.jpg', '2024/05/x.php', 'C:/x.jpg', "2024/05/x.jpg\0.php", '', '2024/05/' ) as $mala ) {
		igual( null, seos_img_ruta_segura( $mala, $base ), 'debía rechazar ' . $mala );
	}
	igual( '/srv/web/wp-content/uploads/2024/05/Foto.JPG', seos_img_ruta_segura( '2024/05/Foto.JPG', $base ) );
	igual( '/srv/web/wp-content/uploads/foto.webp', seos_img_ruta_segura( 'foto.webp', $base . '/' ) );
} );

t( 'ruta de imagen', function () {
	$b = '/wp-content/uploads';
	igual( '/wp-content/uploads/2024/05/mi foto.JPG', seos_img_ruta_imagen( '/wp-content/uploads/2024/05/mi%20foto.JPG?v=2', $b ) );
	igual( null, seos_img_ruta_imagen( '/blog/foto.jpg', $b ) );
	igual( null, seos_img_ruta_imagen( '/wp-content/uploads/x.php', $b ) );
	igual( null, seos_img_ruta_imagen( '/wp-content/uploadsx/foto.jpg', $b ) );
	igual( '/wp-content/uploads/a.webp', seos_img_ruta_imagen( '/wp-content/uploads/a.webp', $b ) );
} );

t( 'nombres nuevos de tamaños', function () {
	igual( 'foto-300x200.webp', seos_img_nombre_webp( 'foto-300x200.jpg' ) );
	igual( 'foto.webp', seos_img_nombre_webp( 'foto.JPEG' ) );
	igual( 'foto.webp', seos_img_nombre_webp( 'foto-scaled.jpg' ) );
	igual( 'mi.foto.webp', seos_img_nombre_webp( 'mi.foto.png' ) );
} );

t( 'veredicto de la comprobación de 301', function () {
	igual( 'ok', seos_img_veredicto_301( 301, 'Tidy SEO' ) );
	// Una 301 que no es nuestra (http→https, www, Cloudflare, otro plugin) no prueba que la nuestra llegue.
	igual( 'desconocido', seos_img_veredicto_301( 301, '' ) );
	igual( 'desconocido', seos_img_veredicto_301( 301, 'WordPress' ) );
	igual( 'no', seos_img_veredicto_301( 404 ) ); // el servidor dice que no existe sin pasar por WordPress
	igual( 'no', seos_img_veredicto_301( 200 ) ); // sirve otra cosa: la petición no llega a la 301
	igual( 'desconocido', seos_img_veredicto_301( 302 ) ); // un inicio de sesión o un proxy por medio
	igual( 'desconocido', seos_img_veredicto_301( 403 ) );
	igual( 'desconocido', seos_img_veredicto_301( 500 ) );
	igual( 'desconocido', seos_img_veredicto_301( 0 ) );
} );

t( 'las 301 de imágenes caducan en un día en el navegador', function () {
	// Si se restaura una copia, quien vio la 301 no debe seguir pidiendo un WebP que ya no existe.
	igual( 'Cache-Control: public, max-age=86400', seos_img_cabecera_cache_301() );
} );
