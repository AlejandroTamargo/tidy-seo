/**
 * Tidy SEO · Imágenes: analizar la biblioteca por tandas y guardar el alt
 * al salir del campo (o con Intro).
 */
( function () {
	'use strict';
	var cfg = window.seosImg;
	if ( ! cfg ) return;

	function post( data ) {
		var body = new FormData();
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) { body.append( k, data[ k ] ); } );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
	}

	/* Analizar: una tanda por petición hasta que no quede ninguna. */
	var caja = document.querySelector( '[data-seos-img-scan]' );
	var go   = caja && caja.querySelector( '[data-seos-img-go]' );
	if ( go ) {
		var prog  = caja.querySelector( '.seos-img-progreso' );
		var desde = caja.getAttribute( 'data-todas' );
		var hechas = 0;
		var paso = function () {
			post( { action: 'seos_img_scan', desde: desde } ).then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error();
				hechas += res.data.hechas;
				prog.textContent = cfg.t.analizando.replace( '%1$d', hechas ).replace( '%2$d', hechas + res.data.quedan );
				if ( res.data.quedan > 0 && res.data.hechas > 0 ) return paso();
				prog.textContent = cfg.t.hecho;
				window.location.href = window.location.href.replace( /&reanalizar=1/, '' );
			} ).catch( function () { go.disabled = false; } );
		};
		go.addEventListener( 'click', function () { go.disabled = true; paso(); } );
	}

	/* El alt, en su sitio: se guarda al salir del campo o con Intro. */
	document.querySelectorAll( '[data-seos-img-alt]' ).forEach( function ( input ) {
		var ultimo = input.value;
		var estado = input.parentNode.querySelector( '.seos-img-estado' );
		var guardar = function () {
			if ( input.value === ultimo ) return;
			var id = input.getAttribute( 'data-seos-img-alt' );
			estado.textContent = '…';
			estado.className = 'seos-img-estado';
			post( { action: 'seos_img_alt', id: id, alt: input.value } ).then( function ( res ) {
				if ( ! res || ! res.success ) throw new Error();
				ultimo = input.value;
				estado.textContent = '✓ ' + cfg.t.guardado;
				estado.className = 'seos-img-estado is-ok';
				/* Los problemas se recalculan en el servidor; el HTML que
				 * devuelve ya va escapado. */
				var celda = document.querySelector( '[data-seos-img-issues="' + id + '"]' );
				if ( celda ) celda.innerHTML = res.data.issues;
			} ).catch( function () {
				estado.textContent = cfg.t.error;
				estado.className = 'seos-img-estado is-mal';
			} );
		};
		input.addEventListener( 'blur', guardar );
		input.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); guardar(); } } );
	} );
}() );
