/**
 * SEO Suite · Imagen del blog: miniaturas de la lista de plantillas, con el
 * texto de ejemplo y las imágenes por defecto de cada capa.
 */
( function () {
	'use strict';
	var cfg = window.seosBimg;
	if ( ! cfg || ! window.SeosBimg ) return;
	var R = window.SeosBimg;

	R.cargarFuentes( cfg.fuentes ).then( function () {
		( cfg.plantillas || [] ).forEach( function ( p ) {
			var canvas = document.querySelector( '[data-seos-bimg-mini="' + p.id + '"]' );
			if ( ! canvas ) return;
			Promise.all( [ R.cargarFondo( p.fondo_url ), R.imagenesDe( p, {}, cfg.recursos ), R.asegurarFuentes( p ) ] )
				.then( function ( r ) { R.dibujar( canvas, p, R.textosDe( p, {}, cfg.t.ejemplo ), r[ 0 ], r[ 1 ] ); } );
		} );
	} );
} )();
