/**
 * SEO Suite · Imagen del blog: pestaña «Recursos». Subir varios archivos (uno
 * por petición, en fila), cambiar el nombre al salir del campo y quitar.
 */
( function () {
	'use strict';
	var cfg = window.seosBimg;
	var rejilla = document.querySelector( '[data-seos-bimg-recursos]' );
	var subir = document.querySelector( '[data-seos-bimg-recursos-subir]' );
	if ( ! cfg || ! rejilla || ! subir ) return;
	var estado = document.querySelector( '.seos-bimg-subir-recursos [data-seos-bimg-estado]' );

	function post( datos ) {
		var body = new FormData();
		body.append( 'nonce', cfg.nonce );
		Object.keys( datos ).forEach( function ( k ) { body.append( k, datos[ k ] ); } );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
	}

	function tarjeta( r ) {
		var fig = document.createElement( 'figure' );
		fig.className = 'seos-bimg-recurso';
		var marco = document.createElement( 'div' );
		marco.className = 'seos-bimg-recurso-img';
		var img = document.createElement( 'img' );
		img.src = r.url;
		img.alt = '';
		img.loading = 'lazy';
		marco.appendChild( img );
		fig.appendChild( marco );

		var nombre = document.createElement( 'input' );
		nombre.type = 'text';
		nombre.value = r.nombre;
		nombre.setAttribute( 'aria-label', r.nombre );
		var ultimo = r.nombre;
		var guardar = function () {
			if ( nombre.value.trim() === '' || nombre.value === ultimo ) { nombre.value = ultimo; return; }
			post( { action: 'seos_bimg_recurso_nombre', id: r.id, nombre: nombre.value } ).then( function ( res ) {
				if ( res && res.success ) { ultimo = res.data.nombre; nombre.value = ultimo; }
			} );
		};
		nombre.addEventListener( 'blur', guardar );
		nombre.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' ) { e.preventDefault(); nombre.blur(); } } );

		var pie = document.createElement( 'figcaption' );
		pie.appendChild( nombre );
		var medida = document.createElement( 'span' );
		medida.className = 'seos-bimg-medida';
		medida.textContent = ( r.ancho && r.alto ? r.ancho + ' × ' + r.alto + ' · ' : '' ) + r.url.split( '?' )[ 0 ].split( '.' ).pop().toUpperCase();
		pie.appendChild( medida );
		var quitar = document.createElement( 'button' );
		quitar.type = 'button';
		quitar.className = 'button-link seos-mal';
		quitar.textContent = 'Quitar';
		quitar.addEventListener( 'click', function () {
			if ( ! window.confirm( cfg.t.borrarR ) ) return;
			post( { action: 'seos_bimg_recurso_borrar', id: r.id } ).then( function ( res ) {
				if ( res && res.success ) fig.remove();
			} );
		} );
		pie.appendChild( quitar );
		fig.appendChild( pie );
		return fig;
	}

	( cfg.recursos || [] ).forEach( function ( r ) { rejilla.appendChild( tarjeta( r ) ); } );

	subir.addEventListener( 'change', function () {
		var archivos = Array.prototype.slice.call( subir.files );
		var hechos = 0, fallos = [];
		var siguiente = function () {
			if ( ! archivos.length ) {
				estado.textContent = fallos.length ? fallos.join( ' · ' ) : '';
				subir.value = '';
				return;
			}
			var f = archivos.shift();
			estado.textContent = cfg.t.subiendoR.replace( '%1$d', hechos + 1 ).replace( '%2$d', hechos + 1 + archivos.length );
			var body = new FormData();
			body.append( 'action', 'seos_bimg_recurso' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'archivo', f );
			fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( res && res.success ) rejilla.insertBefore( tarjeta( res.data ), rejilla.firstChild );
					else fallos.push( f.name + ': ' + ( res && res.data && res.data.msg || cfg.t.error ) );
				} )
				.catch( function () { fallos.push( f.name + ': ' + cfg.t.error ); } )
				.then( function () { hechos++; siguiente(); } );
		};
		siguiente();
	} );
} )();
